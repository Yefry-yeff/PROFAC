<?php

namespace Tests\Feature;

use App\Livewire\Reportes\DashboardVentas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DashboardVentasProductosEscalasTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.dashboard_testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]);
        $app['config']->set('database.default', 'dashboard_testing');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('factura', function (Blueprint $t) {
            $t->id(); $t->integer('vendedor'); $t->integer('users_id');
            $t->integer('estado_venta_id'); $t->dateTime('fecha_emision');
        });
        Schema::create('producto', function (Blueprint $t) { $t->id(); $t->string('nombre'); });
        Schema::create('categoria_precios', function (Blueprint $t) { $t->id(); $t->string('nombre'); });
        Schema::create('precios_producto_carga', function (Blueprint $t) { $t->id(); $t->integer('categoria_precios_id'); });
        Schema::create('venta_has_producto', function (Blueprint $t) {
            $t->id(); $t->integer('factura_id'); $t->integer('producto_id');
            $t->integer('precios_producto_carga_id')->nullable();
            $t->decimal('cantidad_s', 14, 4)->nullable(); $t->decimal('cantidad', 14, 4)->nullable();
        });
        DB::table('factura')->insert([
            ['id' => 1, 'vendedor' => 1, 'users_id' => 10, 'estado_venta_id' => 1, 'fecha_emision' => '2026-03-01 00:00:00'],
            ['id' => 2, 'vendedor' => 1, 'users_id' => 11, 'estado_venta_id' => 1, 'fecha_emision' => '2026-03-31 23:59:59'],
            ['id' => 3, 'vendedor' => 1, 'users_id' => 10, 'estado_venta_id' => 2, 'fecha_emision' => '2026-03-15'],
            ['id' => 4, 'vendedor' => 2, 'users_id' => 10, 'estado_venta_id' => 1, 'fecha_emision' => '2026-03-15'],
            ['id' => 5, 'vendedor' => 1, 'users_id' => 10, 'estado_venta_id' => 1, 'fecha_emision' => '2026-04-01 00:00:00'],
        ]);
        DB::table('categoria_precios')->insert([['id' => 1, 'nombre' => 'Mayorista'], ['id' => 2, 'nombre' => 'Minorista']]);
        DB::table('precios_producto_carga')->insert([['id' => 1, 'categoria_precios_id' => 1], ['id' => 2, 'categoria_precios_id' => 2]]);
        DB::table('producto')->insert([['id' => 1, 'nombre' => 'Mismo nombre'], ['id' => 2, 'nombre' => 'Mismo nombre']]);
        DB::table('venta_has_producto')->insert([
            ['factura_id' => 1, 'producto_id' => 1, 'precios_producto_carga_id' => 1, 'cantidad_s' => 1.25, 'cantidad' => 50],
            ['factura_id' => 2, 'producto_id' => 1, 'precios_producto_carga_id' => 1, 'cantidad_s' => 2.5, 'cantidad' => 50],
            ['factura_id' => 1, 'producto_id' => 1, 'precios_producto_carga_id' => 2, 'cantidad_s' => 4, 'cantidad' => 4],
            ['factura_id' => 1, 'producto_id' => 2, 'precios_producto_carga_id' => null, 'cantidad_s' => null, 'cantidad' => 7],
            ['factura_id' => 3, 'producto_id' => 1, 'precios_producto_carga_id' => 1, 'cantidad_s' => 100, 'cantidad' => 100],
            ['factura_id' => 4, 'producto_id' => 1, 'precios_producto_carga_id' => 1, 'cantidad_s' => 8, 'cantidad' => 8],
            ['factura_id' => 5, 'producto_id' => 1, 'precios_producto_carga_id' => 1, 'cantidad_s' => 100, 'cantidad' => 100],
        ]);
    }

    private function consultar(array $parametros): array
    {
        $request = Request::create('/reporte/dashboard/productos-escalas-comparacion', 'GET', array_merge([
            'fecha_inicio' => '2026-03-01', 'fecha_final' => '2026-03-31',
            'tipo' => 'asesor', 'vendedores' => [1],
        ], $parametros));
        return app(DashboardVentas::class)->productosEscalasComparacion($request)->getData(true);
    }

    public function test_asesores_aggregate_all_products_and_historical_scales_without_a_limit(): void
    {
        for ($id = 3; $id <= 63; $id++) {
            DB::table('producto')->insert(['id' => $id, 'nombre' => "Producto $id"]);
            DB::table('venta_has_producto')->insert([
                'factura_id' => 1, 'producto_id' => $id, 'precios_producto_carga_id' => 1,
                'cantidad_s' => 1, 'cantidad' => 1,
            ]);
        }
        $rows = collect($this->consultar([]));
        $this->assertCount(64, $rows);
        $this->assertEquals(3.75, $rows->first(fn ($r) => $r['producto_id'] === 1 && $r['escala_id'] === 1)['cantidad']);
        $this->assertEquals(4, $rows->first(fn ($r) => $r['producto_id'] === 1 && $r['escala_id'] === 2)['cantidad']);
        $sinEscala = $rows->first(fn ($r) => $r['producto_id'] === 2);
        $this->assertSame('Sin categoría', $sinEscala['escala']);
        $this->assertEquals(7, $sinEscala['cantidad']);
        $this->assertNotNull($rows->first(fn ($r) => $r['producto_id'] === 63));
        $todos = collect($this->consultar(['vendedores' => [1, 2]]));
        $this->assertEquals(11.75, $todos->first(fn ($r) => $r['producto_id'] === 1 && $r['escala_id'] === 1)['cantidad']);
    }

    public function test_teleasesor_filters_invoice_user_instead_of_salesperson(): void
    {
        $rows = collect($this->consultar(['tipo' => 'teleasesor', 'vendedores' => [10]]));
        $this->assertEquals(9.25, $rows->first(fn ($r) => $r['producto_id'] === 1 && $r['escala_id'] === 1)['cantidad']);
        $this->assertEquals(4, $rows->first(fn ($r) => $r['producto_id'] === 1 && $r['escala_id'] === 2)['cantidad']);
        $this->assertCount(0, $this->consultar(['tipo' => 'teleasesor', 'vendedores' => [99]]));
    }

    public function test_invalid_parameters_are_rejected(): void
    {
        foreach ([
            ['tipo' => 'f.vendedor'],
            ['vendedores' => ['1 OR 1=1']],
            ['vendedores' => []],
            ['fecha_inicio' => '2026-04-01'],
            ['fecha_final' => "2026-03-31' OR 1=1"],
        ] as $invalidos) {
            try {
                $this->consultar($invalidos);
                $this->fail('Se esperaba un error de validación.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }
}
