<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Services\Comisiones\DetectorCambiosProyeccionOficial;
use App\Services\Comisiones\GestorBorradorComisionCompleto;
use App\Services\Comisiones\GestorProyeccionOficial;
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

        foreach ([
            '2026_12_08_000001_create_comision_proyeccion_oficial_tables.php',
            '2026_12_08_000002_create_comision_mora_historica_decision_tables.php',
            '2026_12_08_000004_create_comision_asesor_deuda_movimiento_table.php',
            '2026_12_08_000005_create_comision_proyeccion_snapshot_completo_tables.php',
            '2026_12_08_000006_create_comision_proyeccion_verificacion_table.php',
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
            $gestorEstados->marcarListaParaCierre($proyeccion->id, 1);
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
        $lista = $gestorEstados->marcarListaParaCierre($proyeccion->id, 1);

        $this->assertSame(ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE, $lista->estado);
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
