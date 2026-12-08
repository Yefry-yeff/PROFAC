<?php

namespace Tests\Feature\Comisiones;

use App\Exports\Comisiones\AnexoMoraCierreExport;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Services\Comisiones\DetectorCambiosProyeccionOficial;
use App\Services\Comisiones\CuentaCorrienteAsesor;
use App\Services\Comisiones\GestorBorradorComisionCompleto;
use App\Services\Comisiones\GestorCicloPresentacionComisionOficial;
use App\Services\Comisiones\GestorCierreProyeccionOficial;
use App\Services\Comisiones\GestorLiberacionGradualComision;
use App\Services\Comisiones\GestorProyeccionOficial;
use App\Models\Comisiones\ModelComisionLiberacionHito;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class BorradorComisionCompletoTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_borrador_completo_' . bin2hex(random_bytes(4));

        DB::statement(
            "CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->unsignedInteger('rol_id');
            $table->unsignedInteger('estado_id');
        });

        if (!class_exists(\CreateComisionPeriodoTable::class)) {
            require_once database_path(
                'migrations/2026_06_04_000001_create_comision_periodo_table.php'
            );
        }
        (new \CreateComisionPeriodoTable())->up();
        if (!class_exists(\CreateComisionPeriodoLogTable::class)) {
            require_once database_path(
                'migrations/2026_06_04_000002_create_comision_periodo_log_table.php'
            );
        }
        (new \CreateComisionPeriodoLogTable())->up();
        (require database_path(
            'migrations/2026_07_08_000004_add_totales_politica_anterior_to_comision_periodo.php'
        ))->up();

        foreach ([
            '2026_12_08_000001_create_comision_proyeccion_oficial_tables.php',
            '2026_12_08_000002_create_comision_mora_historica_decision_tables.php',
            '2026_12_08_000004_create_comision_asesor_deuda_movimiento_table.php',
            '2026_12_08_000005_create_comision_proyeccion_snapshot_completo_tables.php',
            '2026_12_08_000006_create_comision_proyeccion_verificacion_table.php',
            '2026_12_08_000008_create_comision_proyeccion_cierre_tables.php',
            '2026_12_08_000009_add_presentacion_pago_reapertura_ajustes.php',
            '2026_12_08_000010_separate_comision_workflow_permissions.php',
            '2026_12_08_000011_create_comision_liberacion_hito_table.php',
        ] as $archivo) {
            $migration = require database_path('migrations/' . $archivo);
            $migration->up();
        }

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador', 'rol_id' => 1, 'estado_id' => 1],
            ['id' => 2, 'name' => 'Ana', 'rol_id' => 2, 'estado_id' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('mysql');
        config()->set('database.connections.mysql.database', $this->originalDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::statement("DROP DATABASE IF EXISTS `{$this->tempDatabase}`");

        parent::tearDown();
    }

    public function test_guarda_snapshot_completo_idempotente_sin_mover_la_cuenta_corriente(): void
    {
        $servicio = app(GestorBorradorComisionCompleto::class);
        $argumentos = [
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            ['usuario_id' => 2],
            $this->mora(),
            1,
            'Borrador completo',
            [2 => 'activo'],
        ];

        $primero = $servicio->crear(...$argumentos);
        $segundo = $servicio->crear(...$argumentos);

        $this->assertSame($primero->id, $segundo->id);
        $this->assertSame(1, ModelComisionProyeccionPeriodo::count());
        $this->assertSame(1, $primero->version);
        $this->assertSame(ModelComisionProyeccionPeriodo::ESTADO_BORRADOR, $primero->estado);
        $this->assertNotNull($primero->snapshotCompleto);
        $this->assertSame($primero->hash_snapshot, $primero->snapshotCompleto->hash_snapshot_completo);
        $this->assertCount(2, $primero->moraDetalles);
        $this->assertCount(1, $primero->asesoresResumen);
        $this->assertEquals(110.0, (float) $primero->comision_base_oficial);
        $this->assertEquals(108.0, (float) $primero->snapshotCompleto->comision_final);
        $this->assertEquals(2.0, (float) $primero->snapshotCompleto->penalizacion_autorizada);
        $this->assertEquals(1.0, (float) $primero->snapshotCompleto->penalizacion_excluida);
        $this->assertEquals(0.0, (float) $primero->snapshotCompleto->deuda_siguiente);
        $this->assertEquals(
            [77],
            $primero->moraDetalles->firstWhere('factura_id', 102)->exclusion_ids
        );
        $this->assertEquals(108.0, (float) $primero->asesoresResumen->first()->comision_final);
        $this->assertSame(0, DB::table('comision_asesor_deuda_movimiento')->count());
    }

    public function test_un_cambio_real_del_snapshot_crea_una_nueva_version(): void
    {
        $servicio = app(GestorBorradorComisionCompleto::class);
        $primero = $servicio->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            1
        );
        $moraModificada = $this->mora();
        $moraModificada['detalle'][0]['saldo'] = 300;
        $moraModificada['detalle'][0]['penalizacion'] = 3;
        $moraModificada['detalle'][0]['penalizacion_autorizada'] = 3;
        $moraModificada['resumen']['saldo_mora_total'] = 400;
        $moraModificada['resumen']['penalizacion_total'] = 4;
        $moraModificada['resumen']['penalizacion_autorizada'] = 3;

        $segundo = $servicio->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $moraModificada,
            1
        );

        $this->assertNotSame($primero->id, $segundo->id);
        $this->assertSame(2, $segundo->version);
        $this->assertNotSame($primero->hash_snapshot, $segundo->hash_snapshot);
        $this->assertEquals(107.0, (float) $segundo->snapshotCompleto->comision_final);
        $this->assertSame(0, DB::table('comision_asesor_deuda_movimiento')->count());
    }

    public function test_detecta_componentes_modificados_y_conserva_auditoria(): void
    {
        $gestor = app(GestorBorradorComisionCompleto::class);
        $proyeccion = $gestor->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            1,
            null,
            [2 => 'activo']
        );
        $preparadoVigente = $gestor->preparar(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            [2 => 'activo']
        );
        $detector = app(DetectorCambiosProyeccionOficial::class);
        $vigente = $detector->verificar($proyeccion->id, $preparadoVigente, 1);

        $this->assertTrue($vigente->vigente);
        $this->assertSame([], $vigente->componentes_cambiados);

        $moraModificada = $this->mora();
        $moraModificada['detalle'][0]['saldo'] = 300;
        $moraModificada['detalle'][0]['penalizacion'] = 3;
        $moraModificada['detalle'][0]['penalizacion_autorizada'] = 3;
        $preparadoModificado = $gestor->preparar(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $moraModificada,
            [2 => 'activo']
        );
        $desactualizada = $detector->verificar(
            $proyeccion->id,
            $preparadoModificado,
            1
        );

        $this->assertFalse($desactualizada->vigente);
        $this->assertContains('mora', $desactualizada->componentes_cambiados);
        $this->assertContains('consolidado', $desactualizada->componentes_cambiados);
        $this->assertSame(2, $proyeccion->verificaciones()->count());
        $this->assertSame(0, DB::table('comision_asesor_deuda_movimiento')->count());
    }

    public function test_bloquea_lista_para_cierre_hasta_verificar_la_version(): void
    {
        $gestorBorrador = app(GestorBorradorComisionCompleto::class);
        $proyeccion = $gestorBorrador->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            1,
            null,
            [2 => 'activo']
        );
        $gestorEstados = app(GestorProyeccionOficial::class);
        $gestorEstados->enviarRevision($proyeccion->id, 1);

        try {
            $gestorEstados->marcarListaParaCierre(
                $proyeccion->id,
                1,
                'Autorización de prueba.'
            );
            $this->fail('Se esperaba el bloqueo de una versión no verificada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('verificarse', $exception->getMessage());
        }

        $preparado = $gestorBorrador->preparar(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            [2 => 'activo']
        );
        app(DetectorCambiosProyeccionOficial::class)->verificar(
            $proyeccion->id,
            $preparado,
            1
        );
        $lista = $gestorEstados->marcarListaParaCierre(
            $proyeccion->id,
            1,
            'Revisión completa y vigente.'
        );

        $this->assertSame(ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE, $lista->estado);
        $this->assertSame(1, (int) $lista->usuario_autorizador);
        $this->assertNotNull($lista->fecha_autorizacion);
        $this->assertSame(
            'Revisión completa y vigente.',
            $lista->estadosLog->last()->observacion
        );
        $this->assertSame(0, DB::table('comision_asesor_deuda_movimiento')->count());

        $this->completarLiberacionGradual();
        $cierre = app(GestorCierreProyeccionOficial::class)->cerrar(
            $lista->id,
            1,
            'Cierre oficial aprobado.'
        );
        $reintento = app(GestorCierreProyeccionOficial::class)->cerrar(
            $lista->id,
            1,
            'Reintento idempotente.'
        );

        $this->assertSame($cierre->id, $reintento->id);
        $this->assertCount(1, $cierre->detalles);
        $this->assertEquals(108.0, (float) $cierre->comision_final);
        $this->assertSame(
            ModelComisionProyeccionPeriodo::ESTADO_CERRADA,
            $lista->fresh()->estado
        );
        $this->assertSame(2, DB::table('comision_asesor_deuda_movimiento')->count());
        $this->assertEquals(
            0.0,
            (float) DB::table('comision_asesor_deuda_movimiento')
                ->latest('id')
                ->value('saldo_posterior')
        );
        $this->assertSame(
            1,
            (int) DB::table('comision_periodo')
                ->whereDate('periodo', '2026-12-01')
                ->value('estado')
        );
        $this->assertEquals(
            108.0,
            (float) DB::table('comision_periodo')
                ->whereDate('periodo', '2026-12-01')
                ->value('total_comision_final')
        );
        $this->assertSame(1, DB::table('comision_periodo_log')->count());

        $export = new AnexoMoraCierreExport(
            $cierre->fresh(['detalles', 'proyeccion.moraDetalles']),
            'Administrador'
        );
        $hojas = $export->sheets();
        $this->assertCount(2, $hojas);
        $this->assertSame('Resumen aplicado', $hojas[0]->title());
        $this->assertSame('Mora por factura', $hojas[1]->title());
        $this->assertContains(
            ['Comisión final', 108.0],
            $hojas[0]->array()
        );
        $filasFacturas = $hojas[1]->array();
        $this->assertSame('FAC-101', $filasFacturas[1][1]);
        $this->assertSame('No', $filasFacturas[1][12]);
        $this->assertSame('FAC-102', $filasFacturas[2][1]);
        $this->assertSame('Sí', $filasFacturas[2][12]);
        $this->assertSame('77', $filasFacturas[2][13]);
        $archivo = \Maatwebsite\Excel\Facades\Excel::raw(
            $export,
            \Maatwebsite\Excel\Excel::XLSX
        );
        $this->assertSame('PK', substr($archivo, 0, 2));
    }

    public function test_exige_observacion_para_autorizar_o_devolver_a_borrador(): void
    {
        $gestor = app(GestorBorradorComisionCompleto::class);
        $proyeccion = $gestor->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            [],
            $this->mora(),
            1,
            null,
            [2 => 'activo']
        );
        $estados = app(GestorProyeccionOficial::class);
        $estados->enviarRevision($proyeccion->id, 1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('observación es requerida');

        $estados->marcarListaParaCierre($proyeccion->id, 1, ' ');
    }

    public function test_reabre_antes_del_pago_con_contramovimientos_y_nueva_version(): void
    {
        [$proyeccion, $cierre] = $this->crearPresentacion();
        $ciclo = app(GestorCicloPresentacionComisionOficial::class);

        try {
            $ciclo->reabrir(
                $proyeccion->id,
                1,
                'Intento sin solicitud.'
            );
            $this->fail('Se esperaba el bloqueo de una reapertura no solicitada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('debe solicitarse', $exception->getMessage());
        }

        $solicitud = $ciclo->solicitarReapertura(
            $proyeccion->id,
            1,
            'Se detectó una corrección antes del pago.'
        );
        $this->assertSame('solicitud_reapertura', $solicitud->estado);
        $this->assertSame(2, DB::table('comision_asesor_deuda_movimiento')->count());

        $reabierta = $ciclo->reabrir(
            $proyeccion->id,
            1,
            'Reapertura autorizada.'
        );
        $reintento = $ciclo->reabrir(
            $proyeccion->id,
            1,
            'Reintento idempotente.'
        );

        $this->assertSame($cierre->id, $reabierta->id);
        $this->assertSame($reabierta->id, $reintento->id);
        $this->assertSame('reabierta', $reabierta->estado);
        $this->assertSame(
            ModelComisionProyeccionPeriodo::ESTADO_REABIERTA,
            $proyeccion->fresh()->estado
        );
        $this->assertSame(4, DB::table('comision_asesor_deuda_movimiento')->count());
        $this->assertSame(
            2,
            DB::table('comision_asesor_deuda_movimiento')
                ->where('tipo', 'reversion')
                ->count()
        );
        $this->assertSame(
            0,
            (int) DB::table('comision_periodo')
                ->whereDate('periodo', '2026-12-01')
                ->value('estado')
        );
        $this->assertNull(
            DB::table('comision_periodo')
                ->whereDate('periodo', '2026-12-01')
                ->value('comision_proyeccion_periodo_id')
        );

        $nueva = app(GestorBorradorComisionCompleto::class)->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            ['usuario_id' => 2],
            $this->mora(),
            1,
            'Nueva versión después de la reapertura.',
            [2 => 'activo']
        );

        $this->assertNotSame($proyeccion->id, $nueva->id);
        $this->assertSame(2, $nueva->version);
        $this->assertSame($proyeccion->hash_snapshot, $nueva->hash_snapshot);
        $this->assertSame(1, DB::table('comision_proyeccion_cierre')->count());
    }

    public function test_pago_bloquea_reapertura_y_permite_ajustes_posteriores(): void
    {
        [$proyeccion, $cierre] = $this->crearPresentacion();
        $ciclo = app(GestorCicloPresentacionComisionOficial::class);
        $pagada = $ciclo->marcarPagada(
            $proyeccion->id,
            1,
            'Pago confirmado por administración.'
        );

        $this->assertSame('pagada', $pagada->estado);
        $this->assertNotNull($pagada->fecha_pago);

        try {
            $ciclo->reabrir($proyeccion->id, 1, 'Intento posterior al pago.');
            $this->fail('Se esperaba el bloqueo de la reapertura pagada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no puede reabrirse', $exception->getMessage());
        }

        $cargo = $ciclo->registrarAjuste(
            $proyeccion->id,
            2,
            'cargo',
            7.5,
            1,
            'Cargo detectado después del pago.',
            'ajuste-cargo-prueba'
        );
        $reintentoCargo = $ciclo->registrarAjuste(
            $proyeccion->id,
            2,
            'cargo',
            7.5,
            1,
            'Cargo detectado después del pago.',
            'ajuste-cargo-prueba'
        );
        $abono = $ciclo->registrarAjuste(
            $proyeccion->id,
            2,
            'abono',
            2.5,
            1,
            'Crédito reconocido después del pago.',
            'ajuste-abono-prueba'
        );

        $this->assertSame($cargo->id, $reintentoCargo->id);
        $this->assertSame('2027-01', $cargo->periodo_aplicacion->format('Y-m'));
        $this->assertSame('cargo', $cargo->naturaleza);
        $this->assertSame('abono', $abono->naturaleza);
        $this->assertSame(2, DB::table('comision_proyeccion_ajuste')->count());
        $this->assertSame(4, DB::table('comision_asesor_deuda_movimiento')->count());
        $this->assertEquals(
            5.0,
            (float) DB::table('comision_asesor_deuda_movimiento')
                ->latest('id')
                ->value('saldo_posterior')
        );
        $this->assertSame('presentada', $cierre->estado);
        $this->assertSame(1, DB::table('comision_proyeccion_cierre')->count());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('clave idempotente');
        $ciclo->registrarAjuste(
            $proyeccion->id,
            2,
            'cargo',
            8.5,
            1,
            'Otro ajuste.',
            'ajuste-cargo-prueba'
        );
    }

    public function test_cierre_con_comision_insuficiente_traslada_la_deuda_restante(): void
    {
        $filas = $this->filasProyeccion();
        $filas[0]['porcentaje_promedio'] = 0.1;
        $filas[0]['comision_bruta'] = 1;
        $filas[0]['comision_proyectada'] = 1;
        $borradores = app(GestorBorradorComisionCompleto::class);
        $proyeccion = $borradores->crear(
            '2026-12-01',
            '2026-12-31',
            $filas,
            [],
            [2 => 0],
            ['usuario_id' => 2],
            $this->mora(),
            1,
            'Comisión insuficiente.',
            [2 => 'activo']
        );
        $preparado = $borradores->preparar(
            '2026-12-01',
            '2026-12-31',
            $filas,
            [],
            [2 => 0],
            ['usuario_id' => 2],
            $this->mora(),
            [2 => 'activo']
        );
        app(DetectorCambiosProyeccionOficial::class)->verificar(
            $proyeccion->id,
            $preparado,
            1
        );
        $estados = app(GestorProyeccionOficial::class);
        $estados->enviarRevision($proyeccion->id, 1);
        $estados->marcarListaParaCierre(
            $proyeccion->id,
            1,
            'Deuda trasladada revisada.'
        );
        $this->completarLiberacionGradual();
        $cierre = app(GestorCierreProyeccionOficial::class)->cerrar(
            $proyeccion->id,
            1,
            'Presentación con deuda trasladada.'
        );

        $detalle = $cierre->detalles->first();
        $this->assertEquals(1.0, (float) $cierre->comision_base_oficial);
        $this->assertEquals(0.0, (float) $cierre->comision_final);
        $this->assertEquals(1.0, (float) $cierre->deuda_siguiente);
        $this->assertEquals(1.0, (float) $detalle->descuento_aplicado);
        $this->assertEquals(1.0, (float) $detalle->deuda_siguiente);
        $this->assertEquals(1.0, app(CuentaCorrienteAsesor::class)->saldoActual(2));
        $this->assertSame(2, DB::table('comision_asesor_deuda_movimiento')->count());
    }

    private function crearPresentacion(): array
    {
        $borradores = app(GestorBorradorComisionCompleto::class);
        $proyeccion = $borradores->crear(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            ['usuario_id' => 2],
            $this->mora(),
            1,
            null,
            [2 => 'activo']
        );
        $preparado = $borradores->preparar(
            '2026-12-01',
            '2026-12-31',
            $this->filasProyeccion(),
            [],
            [2 => 10],
            ['usuario_id' => 2],
            $this->mora(),
            [2 => 'activo']
        );
        app(DetectorCambiosProyeccionOficial::class)->verificar(
            $proyeccion->id,
            $preparado,
            1
        );
        $estados = app(GestorProyeccionOficial::class);
        $estados->enviarRevision($proyeccion->id, 1);
        $estados->marcarListaParaCierre(
            $proyeccion->id,
            1,
            'Versión verificada para presentación.'
        );
        $this->completarLiberacionGradual();
        $cierre = app(GestorCierreProyeccionOficial::class)->cerrar(
            $proyeccion->id,
            1,
            'Presentación oficial.'
        );

        return [$proyeccion->fresh(), $cierre];
    }

    private function completarLiberacionGradual(): void
    {
        $gestor = app(GestorLiberacionGradualComision::class);
        foreach (ModelComisionLiberacionHito::SECUENCIA as $hito) {
            $gestor->registrar(
                '2026-12-01',
                $hito,
                1,
                'Evidencia integral de ' . $hito . '.'
            );
        }
    }

    private function filasProyeccion(): array
    {
        return [[
            'usuario_id' => 2,
            'usuario' => 'Ana',
            'rol_id' => 2,
            'rol_nombre' => 'Asesor Comercial',
            'capacidad' => 'ASESOR',
            'factura_id' => 9001,
            'factura' => 'FAC-9001',
            'producto_id' => 501,
            'producto' => 'Producto A',
            'cliente_id' => 10,
            'cliente' => 'Cliente A',
            'linea_key' => '9001|501',
            'cantidad' => 1,
            'base_comisionable' => 1000,
            'porcentaje_promedio' => 10,
            'comision_bruta' => 100,
            'retencion_mora' => 0,
            'comision_proyectada' => 100,
        ]];
    }

    private function mora(): array
    {
        $detalle = [
            [
                'factura_id' => 101,
                'cai' => 'FAC-101',
                'cliente_id' => 10,
                'cliente_nombre' => 'Cliente A',
                'asesor_id' => 2,
                'asesor_nombre' => 'Ana',
                'asesor_rol_id' => 2,
                'estado_asesor' => 'activo',
                'fecha_emision' => '2026-12-01',
                'fecha_vencimiento' => '2026-12-02',
                'dias_mora' => 29,
                'cartera' => 'corriente',
                'saldo' => 200.0,
                'porcentaje' => 1.0,
                'penalizacion' => 2.0,
                'requiere_revision' => false,
                'excluida' => false,
                'exclusion_ids' => [],
                'exclusiones' => [],
                'penalizacion_excluida' => 0.0,
                'penalizacion_autorizada' => 2.0,
            ],
            [
                'factura_id' => 102,
                'cai' => 'FAC-102',
                'cliente_id' => 10,
                'cliente_nombre' => 'Cliente A',
                'asesor_id' => 2,
                'asesor_nombre' => 'Ana',
                'asesor_rol_id' => 2,
                'estado_asesor' => 'activo',
                'fecha_emision' => '2026-12-01',
                'fecha_vencimiento' => '2026-12-03',
                'dias_mora' => 28,
                'cartera' => 'corriente',
                'saldo' => 100.0,
                'porcentaje' => 1.0,
                'penalizacion' => 1.0,
                'requiere_revision' => false,
                'excluida' => true,
                'exclusion_ids' => [77],
                'exclusiones' => [['id' => 77, 'alcance' => 'periodo']],
                'penalizacion_excluida' => 1.0,
                'penalizacion_autorizada' => 0.0,
            ],
        ];

        return [
            'contrato_version' => 1,
            'modo' => 'lectura',
            'parametros' => [
                'fecha_corte' => '2026-12-31',
                'porcentaje' => 1.0,
                'fecha_corte_historico' => '2026-12-01',
            ],
            'resumen' => [
                'facturas_vencidas' => 2,
                'clientes' => 1,
                'asesores' => 1,
                'saldo_mora_total' => 300.0,
                'penalizacion_total' => 3.0,
                'facturas_excluidas' => 1,
                'saldo_excluido' => 100.0,
                'penalizacion_excluida' => 1.0,
                'penalizacion_autorizada' => 2.0,
            ],
            'incidencias' => [],
            'por_asesor' => [],
            'por_cliente' => [],
            'detalle' => $detalle,
            'control_exclusiones' => [
                'periodo' => '2026-12-01',
                'exclusiones_activas_consideradas' => 1,
                'exclusion_ids' => [77],
            ],
        ];
    }
}
