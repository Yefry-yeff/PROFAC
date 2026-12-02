<?php

namespace Tests\Feature;

use App\Livewire\Flujo\ModalFlujoPedido;
use Illuminate\Contracts\Console\Kernel;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentosComercialesFlujoTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.documentos_testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        $app['config']->set('database.default', 'documentos_testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');

        return $app;
    }

    public function test_los_documentos_del_flujo_aparecen_en_la_oferta_y_la_factura(): void
    {
        $datos = [
            'id' => 1, 'estado' => 'activo', 'cliente' => 'Cliente',
            'created_at' => '2026-01-01', 'total_ofertas' => 1, 'has_ganadora' => 1,
            'archivo_orden_compra' => 'adjuntos_oferta/orden.pdf',
            'archivo_forma_f01' => 'adjuntos_oferta/f01.png',
        ];

        $modal = Livewire::test(ModalFlujoPedido::class)
            ->set('pedidoData', $datos)
            ->set('ofertaSeleccionada', [
                'id' => 1, 'nombre_cliente' => 'Cliente',
                'productos' => [['nombre_producto' => 'Producto', 'cantidad' => 1, 'total' => 10]],
            ])
            ->set('pasoActivo', 'ofertas')
            ->set('showModal', true)
            ->assertSee('Ver Orden de compra')
            ->assertSee('Ver Formulario F01')
            ->assertSee('adjuntos_oferta/orden.pdf')
            ->assertSee('adjuntos_oferta/f01.png');

        $modal->set('facturasData', [['id' => 2, 'created_at' => '2026-01-01', 'estado_venta_id' => 1]])
            ->set('pasoActivo', 'factura')
            ->assertSee('Ver Orden de compra')
            ->assertSee('Ver Formulario F01')
            ->assertSee('adjuntos_oferta/orden.pdf')
            ->assertSee('adjuntos_oferta/f01.png');

        $datos['archivo_forma_f01'] = null;
        $modal->set('pedidoData', $datos)
            ->assertSee('Ver Orden de compra')
            ->assertDontSee('Ver Formulario F01');
    }
}
