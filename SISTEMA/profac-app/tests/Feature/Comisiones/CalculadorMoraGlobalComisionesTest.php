<?php

namespace Tests\Feature\Comisiones;

use App\Services\Comisiones\CalculadorMoraGlobalComisiones;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class CalculadorMoraGlobalComisionesTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.mora_global_testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('database.default', 'mora_global_testing');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('rol_id');
            $table->integer('estado_id');
        });
        Schema::create('pago_venta', function (Blueprint $table) {
            $table->id();
            $table->integer('factura_id');
            $table->integer('estado_venta_id');
            $table->decimal('monto', 12, 2);
        });
        Schema::create('factura', function (Blueprint $table) {
            $table->id();
            $table->integer('cliente_id');
            $table->string('nombre_cliente')->nullable();
            $table->string('cai')->nullable();
            $table->integer('numero_secuencia_cai')->nullable();
            $table->date('fecha_emision')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->integer('vendedor')->nullable();
            $table->integer('users_id')->nullable();
            $table->integer('gestor_entrega')->nullable();
            $table->integer('estado_venta_id')->default(1);
            $table->integer('tipo_venta_id')->default(1);
            $table->decimal('total', 12, 2)->default(100);
            $table->decimal('sub_total', 12, 2)->default(100);
        });
        Schema::create('aplicacion_pagos', function (Blueprint $table) {
            $table->id();
            $table->integer('factura_id');
            $table->integer('estado')->default(1);
            $table->integer('estado_cerrado')->nullable();
            $table->decimal('saldo', 12, 2);
            $table->decimal('total_factura_cargo', 12, 2)->nullable();
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Ana Activa', 'rol_id' => 2, 'estado_id' => 1],
            ['id' => 2, 'name' => 'Brenda Inactiva', 'rol_id' => 2, 'estado_id' => 2],
        ]);
    }

    public function test_calculates_overdue_balance_by_invoice_client_and_historical_seller_without_writes(): void
    {
        $this->factura(1, ['fecha_emision' => '2026-11-30', 'fecha_vencimiento' => '2026-12-01'], 100);
        $this->factura(2, ['fecha_emision' => '2026-12-01', 'fecha_vencimiento' => '2026-12-30'], 50);
        $this->factura(3, ['fecha_vencimiento' => '2026-12-31'], 100);
        $this->factura(4, [
            'cliente_id' => 2,
            'nombre_cliente' => 'Cliente B',
            'vendedor' => 2,
            'fecha_emision' => '2026-10-01',
            'fecha_vencimiento' => '2026-11-01',
        ], 200);
        $this->factura(5, ['fecha_vencimiento' => null], 60);
        $this->factura(6, [
            'cliente_id' => 2,
            'nombre_cliente' => 'Cliente B',
            'vendedor' => 999,
            'fecha_emision' => null,
            'fecha_vencimiento' => '2026-11-15',
        ], 80);
        $this->factura(7, [], 0);
        $this->factura(8, [
            'cliente_id' => 2,
            'nombre_cliente' => 'Cliente B',
            'vendedor' => 2,
            'fecha_emision' => '2026-12-15',
            'fecha_vencimiento' => '2026-12-20',
            'total' => 100,
        ], null);
        DB::table('pago_venta')->insert([
            'factura_id' => 8,
            'estado_venta_id' => 1,
            'monto' => 25,
        ]);
        $this->factura(9, ['estado_venta_id' => 0], 500);
        $this->factura(10, [
            'vendedor' => null,
            'fecha_emision' => '2026-12-05',
            'fecha_vencimiento' => '2026-12-10',
        ], 40);

        $conteosAntes = $this->conteos();

        $resultado = app(CalculadorMoraGlobalComisiones::class)->calcular(
            '2026-12-31',
            1,
            '2026-12-01'
        );

        $this->assertSame('lectura', $resultado['modo']);
        $this->assertSame(6, $resultado['resumen']['facturas_vencidas']);
        $this->assertSame(2, $resultado['resumen']['clientes']);
        $this->assertSame(4, $resultado['resumen']['asesores']);
        $this->assertEquals(545.0, $resultado['resumen']['saldo_mora_total']);
        $this->assertEquals(5.45, $resultado['resumen']['penalizacion_total']);
        $this->assertSame(
            ['facturas' => 2, 'saldo' => 300.0, 'penalizacion' => 3.0],
            $resultado['resumen']['historica']
        );
        $this->assertSame(
            ['facturas' => 3, 'saldo' => 165.0, 'penalizacion' => 1.65],
            $resultado['resumen']['corriente']
        );
        $this->assertSame(
            ['facturas' => 1, 'saldo' => 80.0, 'penalizacion' => 0.8],
            $resultado['resumen']['sin_clasificar']
        );
        $this->assertSame(1, $resultado['resumen']['asesores_activos']);
        $this->assertSame(1, $resultado['resumen']['asesores_inactivos']);
        $this->assertSame(2, $resultado['resumen']['asesores_no_encontrados']);

        $asesores = collect($resultado['por_asesor'])->keyBy('asesor_id');
        $this->assertEquals(150.0, $asesores[1]['saldo_mora']);
        $this->assertSame('activo', $asesores[1]['estado_asesor']);
        $this->assertEquals(275.0, $asesores[2]['saldo_mora']);
        $this->assertSame('inactivo', $asesores[2]['estado_asesor']);
        $this->assertTrue($asesores[999]['requiere_revision']);
        $this->assertTrue($asesores[0]['requiere_revision']);

        $this->assertSame(
            ['facturas' => 1, 'saldo' => 60.0],
            $resultado['incidencias']['sin_fecha_vencimiento']
        );
        $this->assertSame(
            ['facturas' => 1, 'saldo' => 80.0],
            $resultado['incidencias']['sin_fecha_emision']
        );
        $this->assertSame(
            ['facturas' => 1, 'saldo' => 40.0],
            $resultado['incidencias']['sin_asesor']
        );
        $this->assertSame(
            ['facturas' => 2, 'saldo' => 120.0],
            $resultado['incidencias']['asesor_no_encontrado']
        );

        $detalle = collect($resultado['detalle'])->keyBy('factura_id');
        $this->assertFalse($detalle->has(3));
        $this->assertFalse($detalle->has(5));
        $this->assertFalse($detalle->has(7));
        $this->assertFalse($detalle->has(9));
        $this->assertSame('historica', $detalle[1]['cartera']);
        $this->assertSame('corriente', $detalle[2]['cartera']);
        $this->assertSame('inactivo', $detalle[4]['estado_asesor']);
        $this->assertEquals(75.0, $detalle[8]['saldo']);
        $this->assertSame($conteosAntes, $this->conteos());
    }

    public function test_rounds_penalty_per_invoice_before_aggregating(): void
    {
        $this->factura(1, [], 0.50);
        $this->factura(2, [], 0.50);

        $resultado = app(CalculadorMoraGlobalComisiones::class)->calcular(
            '2026-12-31',
            1,
            '2026-12-01'
        );

        $this->assertSame([0.01, 0.01], array_column($resultado['detalle'], 'penalizacion'));
        $this->assertEquals(0.02, $resultado['resumen']['penalizacion_total']);
    }

    public function test_filters_the_entire_mora_contract_by_selected_advisor(): void
    {
        $this->factura(1, [
            'vendedor' => 1,
            'cliente_id' => 10,
            'fecha_vencimiento' => '2026-12-01',
        ], 100);
        $this->factura(2, [
            'vendedor' => 2,
            'cliente_id' => 20,
            'nombre_cliente' => 'Cliente B',
            'fecha_vencimiento' => '2026-11-01',
        ], 200);
        $this->factura(3, [
            'vendedor' => 1,
            'fecha_vencimiento' => null,
        ], 50);

        $resultado = app(CalculadorMoraGlobalComisiones::class)->calcular(
            '2026-12-31',
            1,
            '2026-12-01',
            2
        );

        $this->assertSame(2, $resultado['parametros']['asesor_id']);
        $this->assertSame(1, $resultado['resumen']['facturas_vencidas']);
        $this->assertSame(1, $resultado['resumen']['clientes']);
        $this->assertSame(1, $resultado['resumen']['asesores']);
        $this->assertEquals(200.0, $resultado['resumen']['saldo_mora_total']);
        $this->assertEquals(2.0, $resultado['resumen']['penalizacion_total']);
        $this->assertSame([2], array_column($resultado['por_asesor'], 'asesor_id'));
        $this->assertSame([2], array_column($resultado['por_cliente'], 'asesor_id'));
        $this->assertSame([2], array_column($resultado['detalle'], 'asesor_id'));
        $this->assertSame(
            ['facturas' => 0, 'saldo' => 0.0],
            $resultado['incidencias']['sin_fecha_vencimiento']
        );
    }

    public function test_rejects_invalid_dates_and_percentages(): void
    {
        $servicio = app(CalculadorMoraGlobalComisiones::class);

        try {
            $servicio->calcular('2026-02-30', 1, '2026-12-01');
            $this->fail('Se esperaba rechazo de fecha inválida.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('fecha de corte', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('porcentaje');
        $servicio->calcular('2026-12-31', 0, '2026-12-01');
    }

    public function test_tracks_the_same_overdue_invoice_until_its_balance_is_paid(): void
    {
        $this->factura(20, [
            'fecha_emision' => '2026-12-01',
            'fecha_vencimiento' => '2026-12-15',
        ], 100);
        $servicio = app(CalculadorMoraGlobalComisiones::class);

        $diciembre = $servicio->calcular('2026-12-31', 1, '2026-12-01');
        $detalleDiciembre = collect($diciembre['detalle'])->firstWhere('factura_id', 20);
        $this->assertNotNull($detalleDiciembre);
        $this->assertEquals(100.0, $detalleDiciembre['saldo']);
        $this->assertEquals(1.0, $detalleDiciembre['penalizacion']);

        DB::table('aplicacion_pagos')->where('factura_id', 20)->update(['saldo' => 40]);
        $enero = $servicio->calcular('2027-01-31', 1, '2026-12-01');
        $detalleEnero = collect($enero['detalle'])->firstWhere('factura_id', 20);
        $this->assertNotNull($detalleEnero);
        $this->assertEquals(40.0, $detalleEnero['saldo']);
        $this->assertEquals(0.4, $detalleEnero['penalizacion']);
        $this->assertSame(
            1,
            collect($enero['detalle'])->where('factura_id', 20)->count()
        );

        DB::table('aplicacion_pagos')->where('factura_id', 20)->update([
            'saldo' => 0,
            'estado_cerrado' => 2,
        ]);
        $febrero = $servicio->calcular('2027-02-28', 1, '2026-12-01');
        $this->assertNull(
            collect($febrero['detalle'])->firstWhere('factura_id', 20)
        );
    }

    private function factura(int $id, array $valores = [], ?float $saldo = 100): void
    {
        DB::table('factura')->insert(array_merge([
            'id' => $id,
            'cliente_id' => 1,
            'nombre_cliente' => 'Cliente A',
            'cai' => 'FAC-' . $id,
            'numero_secuencia_cai' => $id,
            'fecha_emision' => '2026-12-01',
            'fecha_vencimiento' => '2026-12-15',
            'vendedor' => 1,
            'users_id' => 1,
            'gestor_entrega' => 1,
            'estado_venta_id' => 1,
            'tipo_venta_id' => 1,
            'total' => 100,
            'sub_total' => 100,
        ], $valores));

        if ($saldo !== null) {
            DB::table('aplicacion_pagos')->insert([
                'factura_id' => $id,
                'estado' => 1,
                'estado_cerrado' => null,
                'saldo' => $saldo,
                'total_factura_cargo' => $valores['total'] ?? 100,
            ]);
        }
    }

    private function conteos(): array
    {
        return [
            'factura' => DB::table('factura')->count(),
            'aplicacion_pagos' => DB::table('aplicacion_pagos')->count(),
            'pago_venta' => DB::table('pago_venta')->count(),
        ];
    }
}
