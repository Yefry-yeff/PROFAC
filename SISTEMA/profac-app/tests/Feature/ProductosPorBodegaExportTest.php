<?php

namespace Tests\Feature;

use App\Exports\ProductosPorBodegaExport;
use App\Services\Reportes\CatalogoProductosService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductosPorBodegaExportTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.productos_bodega_testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('database.default', 'productos_bodega_testing');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('categoria_producto', function (Blueprint $table) {
            $table->id();
            $table->string('descripcion');
        });
        Schema::create('sub_categoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_producto_id');
            $table->string('descripcion');
        });
        Schema::create('marca', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('producto', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_barra')->nullable();
            $table->string('nombre');
            $table->foreignId('marca_id');
            $table->foreignId('sub_categoria_id');
            $table->integer('isv')->default(0);
            $table->decimal('precio_base', 12, 2);
        });
        Schema::create('bodega', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('segmento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bodega_id');
        });
        Schema::create('seccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segmento_id');
        });
        Schema::create('compra', function (Blueprint $table) {
            $table->id();
            $table->integer('estado_compra_id');
        });
        Schema::create('recibido_bodega', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id');
            $table->foreignId('seccion_id')->nullable();
            $table->foreignId('compra_id')->nullable();
            $table->decimal('cantidad_disponible', 12, 2);
        });

        DB::table('categoria_producto')->insert(['id' => 1, 'descripcion' => 'Escolar']);
        DB::table('sub_categoria')->insert(['id' => 1, 'categoria_producto_id' => 1, 'descripcion' => 'Lonchera']);
        DB::table('marca')->insert(['id' => 1, 'nombre' => 'YOLO']);
        DB::table('producto')->insert([
            ['id' => 10, 'codigo_barra' => '001234567890', 'nombre' => 'Lonchera', 'marca_id' => 1, 'sub_categoria_id' => 1, 'isv' => 15, 'precio_base' => 100],
            ['id' => 20, 'codigo_barra' => '009999999999', 'nombre' => 'Producto filtrado', 'marca_id' => 1, 'sub_categoria_id' => 1, 'isv' => 0, 'precio_base' => 50],
        ]);
        DB::table('bodega')->insert([
            ['id' => 1, 'nombre' => 'Bodega A1'],
            ['id' => 2, 'nombre' => 'Bodega Comayagua'],
        ]);
        DB::table('segmento')->insert([
            ['id' => 1, 'bodega_id' => 1],
            ['id' => 2, 'bodega_id' => 2],
        ]);
        DB::table('seccion')->insert([
            ['id' => 1, 'segmento_id' => 1],
            ['id' => 2, 'segmento_id' => 2],
        ]);
        DB::table('compra')->insert([
            ['id' => 1, 'estado_compra_id' => 1],
            ['id' => 2, 'estado_compra_id' => 2],
        ]);
        DB::table('recibido_bodega')->insert([
            ['producto_id' => 10, 'seccion_id' => 1, 'compra_id' => 1, 'cantidad_disponible' => 10],
            ['producto_id' => 10, 'seccion_id' => 1, 'compra_id' => null, 'cantidad_disponible' => -2],
            ['producto_id' => 10, 'seccion_id' => 2, 'compra_id' => 1, 'cantidad_disponible' => 5],
            ['producto_id' => 10, 'seccion_id' => 2, 'compra_id' => 2, 'cantidad_disponible' => 99],
            ['producto_id' => 10, 'seccion_id' => 2, 'compra_id' => null, 'cantidad_disponible' => 0],
            ['producto_id' => 20, 'seccion_id' => 1, 'compra_id' => 1, 'cantidad_disponible' => 40],
        ]);
    }

    public function test_groups_selected_products_by_warehouse_using_catalog_stock_rules(): void
    {
        $rows = (new ProductosPorBodegaExport([10]))->query()->get();

        $this->assertCount(2, $rows);
        $this->assertSame(['Bodega A1', 'Bodega Comayagua'], $rows->pluck('bodega')->all());
        $this->assertEquals([8.0, 5.0], $rows->pluck('existencia_bodega')->map(fn ($value) => (float) $value)->all());
        $this->assertEquals([13.0, 13.0], $rows->pluck('existencia_total')->map(fn ($value) => (float) $value)->all());
        $this->assertSame([10, 10], $rows->pluck('codigo')->map(fn ($value) => (int) $value)->all());
    }

    public function test_catalog_query_aggregates_inventory_once_and_applies_the_same_filters(): void
    {
        $servicio = app(CatalogoProductosService::class);
        $catalogo = $servicio->query();
        $servicio->aplicarBusquedaGlobal($catalogo, '001234');
        $servicio->aplicarFiltrosColumnas($catalogo, ['', '', '', 'YOLO']);

        $rows = $catalogo->get();

        $this->assertCount(1, $rows);
        $this->assertSame(10, (int) $rows[0]->{'CODIGO'});
        $this->assertSame('001234567890', $rows[0]->{'CODIGO DE BARRA'});
        $this->assertEquals(13.0, (float) $rows[0]->{'EXISTENCIA TOTAL'});
    }
}
