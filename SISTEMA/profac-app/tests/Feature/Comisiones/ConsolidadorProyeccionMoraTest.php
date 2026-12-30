<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionAsesorDeudaMovimiento;
use App\Models\Comisiones\ModelComisionMoraHistoricaDecision;
use App\Services\Comisiones\CalculadorMoraGlobalComisiones;
use App\Services\Comisiones\ConsolidadorProyeccionMora;
use App\Services\Comisiones\CuentaCorrienteAsesor;
use App\Services\Comisiones\GestorDecisionMoraHistorica;
use App\Services\Comisiones\GestorExclusionesMora;
use App\Support\Comisiones\ProyeccionOficial;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ConsolidadorProyeccionMoraTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_consolidado_' . bin2hex(random_bytes(4));

        DB::statement("CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        $this->crearEsquema();
        foreach ([
            '2026_12_08_000002_create_comision_mora_historica_decision_tables.php',
            '2026_12_08_000003_create_comision_mora_exclusion_tables.php',
            '2026_12_08_000004_create_comision_asesor_deuda_movimiento_table.php',
        ] as $archivo) {
            $migration = require database_path('migrations/' . $archivo);
            $migration->up();
        }

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador', 'rol_id' => 1, 'estado_id' => 1],
            ['id' => 2, 'name' => 'Ana', 'rol_id' => 2, 'estado_id' => 1],
            ['id' => 3, 'name' => 'Brenda', 'rol_id' => 2, 'estado_id' => 2],
            ['id' => 4, 'name' => 'Carlos', 'rol_id' => 2, 'estado_id' => 1],
            ['id' => 5, 'name' => 'Dana', 'rol_id' => 2, 'estado_id' => 1],
        ]);
        DB::table('cliente')->insert([
            ['id' => 10, 'nombre' => 'Cliente A'],
            ['id' => 20, 'nombre' => 'Cliente B'],
            ['id' => 30, 'nombre' => 'Cliente C'],
        ]);
        $this->factura(101, 10, 2, '2026-11-30', '2026-12-01', 100);
        $this->factura(102, 10, 2, '2026-12-01', '2026-12-02', 200);
        $this->factura(201, 20, 3, '2026-12-01', '2026-12-03', 200);
        $this->factura(301, 30, 4, '2026-12-01', '2026-12-04', 100);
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

    public function test_consolidates_projection_authorized_mora_debt_and_credit_by_advisor(): void
    {
        $this->registrarDecision(ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR);
        app(GestorExclusionesMora::class)->crearFacturaPeriodo(
            102,
            '2026-12',
            1,
            'Factura excluida únicamente en diciembre.'
        );
        $this->cargarSaldosAnteriores();
        $conteosAntes = $this->conteos();

        $resultado = app(ConsolidadorProyeccionMora::class)->consolidar(
            $this->proyeccionOficial(),
            $this->moraConExclusiones(),
            '2026-12'
        );

        $this->assertSame('completo', $resultado['estado']);
        $this->assertSame('incorporar', $resultado['decision_historica']['decision']);
        $this->assertSame(4, $resultado['resumen']['asesores']);
        $this->assertEquals(190.0, $resultado['resumen']['comision_base_oficial']);
        $this->assertEquals(90.0, $resultado['resumen']['deuda_anterior']);
        $this->assertEquals(15.0, $resultado['resumen']['credito_anterior']);
        $this->assertEquals(4.0, $resultado['resumen']['penalizacion_nueva_autorizada']);
        $this->assertEquals(2.0, $resultado['resumen']['penalizacion_excluida']);
        $this->assertEquals(1.0, $resultado['resumen']['credito_aplicado_mora']);
        $this->assertEquals(93.0, $resultado['resumen']['total_por_descontar']);
        $this->assertEquals(71.0, $resultado['resumen']['descuento_aplicado']);
        $this->assertEquals(119.0, $resultado['resumen']['comision_final']);
        $this->assertEquals(22.0, $resultado['resumen']['deuda_siguiente']);
        $this->assertEquals(14.0, $resultado['resumen']['credito_siguiente']);

        $asesores = collect($resultado['por_asesor'])->keyBy('asesor_id');
        $this->assertEquals(69.0, $asesores[2]['comision_final']);
        $this->assertEquals(0.0, $asesores[2]['deuda_siguiente']);
        $this->assertEquals(1.0, $asesores[2]['penalizacion_historica_autorizada']);
        $this->assertEquals(2.0, $asesores[2]['penalizacion_excluida']);

        $this->assertSame('inactivo', $asesores[3]['estado_asesor']);
        $this->assertEquals(0.0, $asesores[3]['comision_base_oficial']);
        $this->assertEquals(12.0, $asesores[3]['deuda_siguiente']);

        $this->assertEquals(50.0, $asesores[4]['comision_final']);
        $this->assertEquals(1.0, $asesores[4]['credito_aplicado_mora']);
        $this->assertEquals(14.0, $asesores[4]['credito_siguiente']);

        $this->assertEquals(40.0, $asesores[5]['descuento_aplicado']);
        $this->assertEquals(0.0, $asesores[5]['comision_final']);
        $this->assertEquals(10.0, $asesores[5]['deuda_siguiente']);
        $this->assertSame($conteosAntes, $this->conteos());
    }

    public function test_historical_rejection_keeps_current_mora_but_omits_historical_penalty(): void
    {
        $this->registrarDecision(ModelComisionMoraHistoricaDecision::DECISION_NO_INCORPORAR);
        app(GestorExclusionesMora::class)->crearFacturaPeriodo(
            102,
            '2026-12',
            1,
            'Excluir mora corriente de Ana.'
        );

        $resultado = app(ConsolidadorProyeccionMora::class)->consolidar(
            $this->proyeccionOficial(),
            $this->moraConExclusiones(),
            '2026-12'
        );
        $asesores = collect($resultado['por_asesor'])->keyBy('asesor_id');

        $this->assertSame('no_incorporar', $resultado['decision_historica']['decision']);
        $this->assertEquals(1.0, $asesores[2]['penalizacion_historica_potencial']);
        $this->assertEquals(0.0, $asesores[2]['penalizacion_historica_autorizada']);
        $this->assertEquals(100.0, $asesores[2]['comision_final']);
        $this->assertEquals(3.0, $resultado['resumen']['penalizacion_nueva_autorizada']);
    }

    public function test_selected_advisor_scope_excludes_other_advisors_and_balances(): void
    {
        $this->registrarDecision(ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR);
        $this->cargarSaldosAnteriores();

        $resultado = app(ConsolidadorProyeccionMora::class)->consolidar(
            $this->proyeccionOficial(),
            $this->moraConExclusiones(),
            '2026-12',
            2
        );

        $this->assertSame(1, $resultado['resumen']['asesores']);
        $this->assertSame([2], collect($resultado['por_asesor'])->pluck('asesor_id')->all());
        $this->assertEquals(100.0, $resultado['resumen']['comision_base_oficial']);
        $this->assertEquals(67.0, $resultado['resumen']['comision_final']);
    }

    public function test_blocks_missing_historical_decision_and_incomplete_inputs(): void
    {
        app(GestorDecisionMoraHistorica::class)->registrar(
            '2026-11-30',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_NO_INCORPORAR,
            1,
            'La decisión de noviembre no debe heredarse a diciembre.'
        );
        $moraProcesada = $this->moraConExclusiones();
        $servicio = app(ConsolidadorProyeccionMora::class);

        try {
            $servicio->consolidar($this->proyeccionOficial(), $moraProcesada, '2026-12');
            $this->fail('Se esperaba decisión histórica obligatoria.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('decisión vigente', $exception->getMessage());
        }

        try {
            $servicio->consolidar(
                ProyeccionOficial::consolidar([]),
                $moraProcesada,
                '2026-12'
            );
            $this->fail('Se esperaba Proyección Oficial completa.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Proyección Oficial', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exclusiones');
        $servicio->consolidar(
            $this->proyeccionOficial(),
            app(CalculadorMoraGlobalComisiones::class)->calcular(
                '2026-12-31',
                1,
                '2026-12-01'
            ),
            '2026-12'
        );
    }

    private function proyeccionOficial(): array
    {
        return ProyeccionOficial::consolidar([
            [
                'usuario_id' => 2,
                'usuario' => 'Ana',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 9001,
                'comision_bruta' => 80,
                'retencion_mora' => 0,
                'comision_proyectada' => 80,
            ],
            [
                'usuario_id' => 4,
                'usuario' => 'Carlos',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 9002,
                'comision_bruta' => 50,
                'retencion_mora' => 0,
                'comision_proyectada' => 50,
            ],
            [
                'usuario_id' => 5,
                'usuario' => 'Dana',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 9003,
                'comision_bruta' => 40,
                'retencion_mora' => 0,
                'comision_proyectada' => 40,
            ],
        ], [
            2 => 20,
            4 => 0,
            5 => 0,
        ], [
            2 => 'activo',
            4 => 'activo',
            5 => 'activo',
        ]);
    }

    private function moraConExclusiones(): array
    {
        $mora = app(CalculadorMoraGlobalComisiones::class)->calcular(
            '2026-12-31',
            1,
            '2026-12-01'
        );

        return app(GestorExclusionesMora::class)->aplicar($mora, '2026-12');
    }

    private function registrarDecision(string $decision): void
    {
        app(GestorDecisionMoraHistorica::class)->registrar(
            '2026-12-31',
            1,
            '2026-12-01',
            $decision,
            1,
            'Decisión histórica para prueba de consolidación.'
        );
    }

    private function cargarSaldosAnteriores(): void
    {
        $cuenta = app(CuentaCorrienteAsesor::class);
        $cuenta->registrarPenalizacion(
            2, '2026-11', 30, 'cierre', '2026-11', 1, 'Deuda anterior Ana.', 'deuda-ana'
        );
        $cuenta->registrarPenalizacion(
            3, '2026-11', 10, 'cierre', '2026-11', 1, 'Deuda anterior Brenda.', 'deuda-brenda'
        );
        $cuenta->registrarAjuste(
            4,
            '2026-11',
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
            15,
            'ajuste',
            'credito-carlos',
            1,
            'Crédito anterior Carlos.',
            'credito-carlos'
        );
        $cuenta->registrarPenalizacion(
            5, '2026-11', 50, 'cierre', '2026-11', 1, 'Deuda anterior Dana.', 'deuda-dana'
        );
    }

    private function conteos(): array
    {
        return [
            'decisiones' => DB::table('comision_mora_historica_decision')->count(),
            'exclusiones' => DB::table('comision_mora_exclusion')->count(),
            'movimientos' => DB::table('comision_asesor_deuda_movimiento')->count(),
        ];
    }

    private function factura(
        int $id,
        int $clienteId,
        int $asesorId,
        string $emision,
        string $vencimiento,
        float $saldo
    ): void {
        DB::table('factura')->insert([
            'id' => $id,
            'cliente_id' => $clienteId,
            'nombre_cliente' => 'Cliente ' . $clienteId,
            'cai' => 'FAC-' . $id,
            'numero_secuencia_cai' => $id,
            'fecha_emision' => $emision,
            'fecha_vencimiento' => $vencimiento,
            'vendedor' => $asesorId,
            'users_id' => $asesorId,
            'gestor_entrega' => $asesorId,
            'estado_venta_id' => 1,
            'tipo_venta_id' => 1,
            'total' => $saldo,
            'sub_total' => $saldo,
        ]);
        DB::table('aplicacion_pagos')->insert([
            'factura_id' => $id,
            'estado' => 1,
            'saldo' => $saldo,
            'total_factura_cargo' => $saldo,
        ]);
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->unsignedInteger('rol_id');
            $table->unsignedInteger('estado_id');
        });
        Schema::create('cliente', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('nombre');
        });
        Schema::create('pago_venta', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factura_id');
            $table->unsignedInteger('estado_venta_id');
            $table->decimal('monto', 12, 2);
        });
        Schema::create('factura', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('cliente_id');
            $table->string('nombre_cliente');
            $table->string('cai');
            $table->unsignedInteger('numero_secuencia_cai');
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento');
            $table->unsignedBigInteger('vendedor');
            $table->unsignedBigInteger('users_id');
            $table->unsignedBigInteger('gestor_entrega');
            $table->unsignedInteger('estado_venta_id');
            $table->unsignedInteger('tipo_venta_id');
            $table->decimal('total', 12, 2);
            $table->decimal('sub_total', 12, 2);
        });
        Schema::create('aplicacion_pagos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factura_id');
            $table->unsignedInteger('estado');
            $table->unsignedInteger('estado_cerrado')->nullable();
            $table->decimal('saldo', 12, 2);
            $table->decimal('total_factura_cargo', 12, 2);
        });
        Schema::create('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->id();
            $table->date('periodo');
            $table->string('estado');
        });
    }
}
