<?php

namespace Tests\Unit;

use App\Exports\ReporteClientesHoja1;
use Illuminate\Container\Container;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class ReporteClientesHoja1Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Container();
        $app->instance('date', new DateFactory());
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_separa_referencias_json_en_filas_y_normaliza_limites(): void
    {
        $cliente = $this->cliente([
            'ref_referencias' => json_encode([
                [
                    'comentario' => 'ACOSA',
                    'tiempo_relacion' => '2 AÑOS',
                    'tiempo_credito' => '30 DIAS',
                    'limite_credito' => '50000.00',
                    'observaciones' => 'MUY BUEN CLIENTE',
                ],
                [
                    'comentario' => 'LARACH Y COMPAÑÍA',
                    'tiempo_relacion' => '7 AÑOS',
                    'tiempo_credito' => '30 DIAS',
                    'limite_credito' => '240.000.00',
                    'observaciones' => 'PAGA POR TRANSFERENCIA',
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $filas = (new ReporteClientesHoja1([$cliente]))->array();

        $this->assertCount(6, $filas);
        $this->assertSame('ACOSA', $filas[4][15]);
        $this->assertSame('2 AÑOS', $filas[4][16]);
        $this->assertSame('30 DIAS', $filas[4][17]);
        $this->assertSame(50000.0, $filas[4][18]);
        $this->assertSame('MUY BUEN CLIENTE', $filas[4][21]);
        $this->assertSame('LARACH Y COMPAÑÍA', $filas[5][15]);
        $this->assertSame(240000.0, $filas[5][18]);
        $this->assertSame('PAGA POR TRANSFERENCIA', $filas[5][21]);
    }

    public function test_conserva_referencias_del_formato_anterior(): void
    {
        $cliente = $this->cliente([
            'ref_referencias' => 'REFERENCIA ANTERIOR',
            'ref_tiempo_relacion' => '5 AÑOS',
            'ref_tiempo_credito' => '60 DIAS',
            'ref_limite_credito' => 'L. 100000.0',
            'obs_referencias' => 'SIN OBSERVACIONES',
        ]);

        $filas = (new ReporteClientesHoja1([$cliente]))->array();

        $this->assertCount(5, $filas);
        $this->assertSame('REFERENCIA ANTERIOR', $filas[4][15]);
        $this->assertSame('5 AÑOS', $filas[4][16]);
        $this->assertSame('60 DIAS', $filas[4][17]);
        $this->assertSame(100000.0, $filas[4][18]);
        $this->assertSame('SIN OBSERVACIONES', $filas[4][21]);
    }

    public function test_no_imprime_json_cuando_el_cliente_no_tiene_referencias(): void
    {
        $filas = (new ReporteClientesHoja1([
            $this->cliente(['ref_referencias' => '[]']),
        ]))->array();

        $this->assertCount(5, $filas);
        $this->assertSame('', $filas[4][15]);
        $this->assertSame('', $filas[4][16]);
        $this->assertSame('', $filas[4][17]);
        $this->assertSame('', $filas[4][18]);
        $this->assertSame('', $filas[4][21]);
    }

    private function cliente(array $cambios = []): object
    {
        return (object) array_merge([
            'item' => 1,
            'anio_ingreso' => 2026,
            'vendedor' => 'VENDEDOR',
            'cliente' => 'CLIENTE',
            'codigo' => 1,
            'solicitud_credito' => 'X',
            'condiciones_credito' => 'X',
            'doc_escritura' => 'X',
            'doc_dni' => 'X',
            'doc_rtn' => 'X',
            'doc_permiso' => 'X',
            'anio_operacion' => 2020,
            'doc_croquis' => 'X',
            'ref_bancarias' => 'X',
            'ref_comerciales' => 'X',
            'ref_referencias' => '',
            'ref_tiempo_relacion' => '',
            'ref_tiempo_credito' => '',
            'ref_limite_credito' => null,
            'metodo_pago' => 'TRANSFERENCIA',
            'confirmacion' => 'USUARIO',
            'obs_referencias' => '',
            'fecha_validacion_ref' => null,
            'realizo' => 'USUARIO',
            'letra_cambio' => 'X',
            'aval_solidario' => 'X',
            'doc_contrato' => 'X',
            'doc_fotos' => 'X',
            'estado_cliente' => 'ACTIVO',
            'monto_credito' => 0,
            'plazo_credito' => 0,
            'observaciones' => '',
            'autorizado_gerencia' => '',
            'fecha_notif_limite' => null,
        ], $cambios);
    }
}
