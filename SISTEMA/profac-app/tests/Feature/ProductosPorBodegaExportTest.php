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
            $table->integer('estado_id')->default(1);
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
            ['id' => 1, 'nombre' => 'Bodega A1', 'estado_id' => 1],
            ['id' => 2, 'nombre' => 'Bodega Comayagua', 'estado_id' => 1],
            ['id' => 3, 'nombre' => 'Bodega sin existencia', 'estado_id' => 1],
            ['id' => 4, 'nombre' => 'Bodega inactiva', 'estado_id' => 2],
        ]);
        DB::table('segmento')->insert([
            ['id' => 1, 'bodega_id' => 1],
            ['id' => 2, 'bodega_id' => 2],
            ['id' => 3, 'bodega_id' => 4],
        ]);
        DB::table('seccion')->insert([
            ['id' => 1, 'segmento_id' => 1],
            ['id' => 2, 'segmento_id' => 2],
            ['id' => 3, 'segmento_id' => 3],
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
            ['producto_id' => 10, 'seccion_id' => 3, 'compra_id' => 1, 'cantidad_disponible' => 25],
            ['producto_id' => 20, 'seccion_id' => 1, 'compra_id' => 1, 'cantidad_disponible' => 40],
        ]);
    }

    public function test_pivots_selected_products_into_active_warehouse_columns(): void
    {
        $export = new ProductosPorBodegaExport([10]);
        $rows = $export->query()->get();

        $this->assertCount(1, $rows);
        $this->assertSame([
            'CODIGO',
            'CODIGO DE BARRA',
            'PRODUCTO',
            'MARCA',
            'ISV',
            'CATEGORIA',
            'SUBCATEGORIA',
            'Bodega A1',
            'Bodega Comayagua',
            'Bodega sin existencia',
            'EXISTENCIA TOTAL',
            'PRECIO BASE',
        ], $export->headings());
        $this->assertEquals(8.0, (float) $rows[0]->bodega_0);
        $this->assertEquals(5.0, (float) $rows[0]->bodega_1);
        $this->assertEquals(0.0, (float) $rows[0]->bodega_2);
        $this->assertEquals(13.0, (float) $rows[0]->existencia_total);
        $this->assertSame(10, (int) $rows[0]->codigo);
        $fila = $export->map($rows[0]);
        $this->assertEquals([8.0, 5.0, 0.0, 13.0], array_slice($fila, 7, 4));
        $this->assertIsInt($fila[0]);
        $this->assertIsFloat($fila[7]);
        $this->assertIsFloat($fila[8]);
        $this->assertIsFloat($fila[9]);
        $this->assertIsFloat($fila[10]);
        $this->assertIsFloat($fila[11]);
        $this->assertSame([
            'A' => '0',
            'B' => '@',
            'H' => '#,##0',
            'I' => '#,##0',
            'J' => '#,##0',
            'K' => '#,##0',
            'L' => 'L. #,##0.00',
        ], $export->columnFormats());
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
        $this->assertEquals(38.0, (float) $rows[0]->{'EXISTENCIA TOTAL'});
    }
}
