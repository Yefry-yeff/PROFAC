<?php

namespace Tests\Feature;

use App\Livewire\Reportes\ReporteVentasCobros;
use App\Exports\ReporteVentasCobrosHoja;
use App\Services\Reportes\VentasCobrosPdf;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VentasCobrosPdfTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
        return $app;
    }

    private function row(array $overrides = []): object
    {
        return (object) array_merge([
            'mes' => 'Octubre', 'anio' => 2026, 'factura_id' => 1,
            'cliente' => 'Cliente de prueba', 'numero_secuencia_cai' => 45300,
            'saldo_pendiente' => 150, 'isv' => 150, 'credito' => 1150,
            'abonos' => 1000, 'estado_f01' => 'ACTIVA', 'fecha_pago' => '2026-10-17',
            'fecha_venta' => '2026-10-15', 'fecha_vencimiento' => '2026-11-15',
            'total' => 1150, 'observacion' => 'Observación de prueba',
        ], $overrides);
    }

    public function test_exporta_pdf_sin_filtros_con_papel_legal_y_token_legacy(): void
    {
        DB::shouldReceive('select')->once()->withArgs(
            fn ($sql, $bindings) => str_contains($sql, 'ORDER BY f.fecha_emision ASC, f.id ASC') && $bindings === []
        )->andReturn([$this->row()]);

        $request = Request::create('/', 'POST', ['download_token' => 'pdf_test']);
        $response = app(ReporteVentasCobros::class)->exportarPdf($request, 'null', 'null', 'null', 'null');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[0\.000 0\.000 1008\.000 612\.000\]/', $response->getContent());
        $this->assertSame('pdf_test', $response->headers->getCookies()[0]->getValue());
    }

    public function test_conserva_todos_los_filtros_de_exportacion(): void
    {
        DB::shouldReceive('select')->once()->withArgs(function ($sql, $bindings) {
            return $bindings === [
                2, 3, 4, 10, 2026, '%45300%', '%45300%', '2026-10-01', '2026-10-31',
                'ACTIVA', 2, 5, '%1234%', '2026-10-01', '2026-10-31',
            ];
        })->andReturn([$this->row()]);
        $request = Request::create('/', 'POST', [
            'vendedor' => 2, 'teleasesor' => 3, 'cliente' => 4, 'factura' => '45300',
            'fecha_desde' => '2026-10-01', 'fecha_hasta' => '2026-10-31',
            'estado_cobro' => 'Parcialmente Pagada', 'estado_f01' => 'ACTIVA',
            'modo_pago' => 2, 'banco' => 5, 'cuenta' => '1234',
            'fecha_pago_desde' => '2026-10-01', 'fecha_pago_hasta' => '2026-10-31',
        ]);
        $response = app(ReporteVentasCobros::class)->exportarPdf($request, null, null, 10, 2026);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_no_exporta_filas_excluidas_por_estado_de_cobro(): void
    {
        DB::shouldReceive('select')->once()->andReturn([$this->row()]);
        $renderer = $this->mock(VentasCobrosPdf::class);
        $renderer->shouldReceive('generar')->once()->with([])->andReturn('%PDF-test');
        $request = Request::create('/', 'POST', ['estado_cobro' => 'Pagada']);
        $response = app(ReporteVentasCobros::class)->exportarPdf($request);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_genera_pdf_sin_resultados_y_admite_exportaciones_repetidas(): void
    {
        foreach ([[], [$this->row()]] as $rows) {
            $this->assertStringStartsWith('%PDF-', app(VentasCobrosPdf::class)->generar($rows));
        }
    }

    public function test_tabla_marca_retencion_pendiente_o_saldo_igual_al_isv_una_sola_vez(): void
    {
        $rows = [
            $this->row(['saldo_pendiente' => 250, 'retencion_marcada_pendiente' => 1]),
            $this->row(['saldo_pendiente' => 150, 'retencion_marcada_pendiente' => 0]),
            $this->row(['saldo_pendiente' => 150, 'retencion_marcada_pendiente' => 1]),
            $this->row(['saldo_pendiente' => 250, 'retencion_marcada_pendiente' => 0]),
            $this->row(['saldo_pendiente' => 250, 'retencion_marcada_pendiente' => 1, 'estado_f01' => 'ANULADA']),
        ];
        DB::shouldReceive('selectOne')->once()->andReturn((object) ['cnt' => count($rows)]);
        DB::shouldReceive('select')->once()->withArgs(function ($sql) {
            return str_contains($sql, "frs.estado = 'pendiente'")
                && str_contains($sql, 'AS retencion_marcada_pendiente')
                && str_contains($sql, 'END AS isv');
        })->andReturn($rows);

        $response = app(ReporteVentasCobros::class)->consultaDatos(Request::create('/'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([true, true, true, false, false], array_column($response->getData(true)['data'], 'falta_retencion'));
    }

    public function test_pdf_y_excel_muestran_marca_sin_modificar_los_importes(): void
    {
        $value = new \ReflectionMethod(VentasCobrosPdf::class, 'value');
        $cases = [
            [250, 1, 'ACTIVA', 'X'],
            [150, 0, 'ACTIVA', 'X'],
            [150, 1, 'ACTIVA', 'X'],
            [250, 0, 'ACTIVA', ''],
            [250, 1, 'ANULADA', ''],
        ];
        foreach ($cases as [$saldo, $marcada, $estado, $esperado]) {
            $row = $this->row([
                'saldo_pendiente' => $saldo, 'retencion_marcada_pendiente' => $marcada,
                'estado_f01' => $estado, 'pagos_directos' => 1150 - $saldo, 'monto_retencion' => 0,
            ]);
            $this->assertSame($esperado, $value->invoke(app(VentasCobrosPdf::class), $row, 'fatal_retencion', 'text'));
            $linea = (new ReporteVentasCobrosHoja([$row]))->array()[4];
            $this->assertSame($esperado, $linea[23]);
            $this->assertSame('', $linea[19]);
            if ($estado === 'ACTIVA') {
                $this->assertSame((float) $saldo, $linea[22]);
            }
        }
    }

    public function test_consultas_de_pdf_y_excel_obtienen_solo_el_seguimiento_pendiente(): void
    {
        DB::shouldReceive('select')->twice()->withArgs(function ($sql) {
            return str_contains($sql, "frs.estado = 'pendiente'")
                && str_contains($sql, 'AS retencion_marcada_pendiente');
        })->andReturn([]);
        $reporte = app(ReporteVentasCobros::class);
        $metodo = new \ReflectionMethod($reporte, 'sqlReporte');
        $this->assertSame([], $metodo->invoke($reporte));
        $this->assertSame([], $reporte->buildExcelRowsFromPayload([]));
    }

    public function test_expediente_no_duplica_la_nota_aplicada_a_su_factura_origen(): void
    {
        DB::shouldReceive('selectOne')->twice()->andReturn(
            (object) ['total_factura' => 49933],
            null
        );
        DB::shouldReceive('select')->once()->withArgs(function ($sql, $bindings) {
            return str_contains($sql, 'AND nc.factura_id <> m.factura_id')
                && str_contains($sql, "THEN 'NOTA_CREDITO_APLICACION_MISMA_FACTURA'")
                && $bindings === array_fill(0, 9, 28491);
        })->andReturn([
            (object) ['tipo' => 'VENTA', 'monto' => 49933],
            (object) [
                'tipo' => 'NOTA_CREDITO_EMISION',
                'monto' => 49933,
                'descripcion' => 'Nota emitida',
                'comentario_nota_credito' => 'Cliente solicitó cambiar la fecha',
            ],
            (object) ['tipo' => 'NOTA_CREDITO_APLICACION_MISMA_FACTURA', 'monto' => 49933],
        ]);

        $response = app(ReporteVentasCobros::class)->expediente(Request::create('/'), 28491);
        $data = $response->getData(true);

        $this->assertSame([
            'VENTA',
            'NOTA_CREDITO_EMISION',
            'NOTA_CREDITO_APLICACION_MISMA_FACTURA',
        ], array_column($data['movimientos'], 'tipo'));
        $this->assertStringContainsString(
            'Comentario: Cliente solicitó cambiar la fecha',
            $data['movimientos'][1]['descripcion']
        );
        $this->assertSame(0.0, (float) $data['movimientos'][2]['saldo_resultante']);
        $this->assertSame(0.0, (float) $data['saldo_final']);
    }

    public function test_kpis_no_cuentan_dos_veces_la_nota_aplicada_a_su_factura_origen(): void
    {
        DB::shouldReceive('selectOne')->once()->withArgs(function ($sql) {
            return str_contains($sql, 'nc.factura_id <> ncm.factura_id')
                && str_contains($sql, 'AS total_disminucion_factura');
        })->andReturn((object) [
            'total_facturas' => 1,
            'total_facturado' => 49933,
            'total_aumento_factura' => 0,
            'total_disminucion_factura' => 49933,
            'total_cobrado' => 0,
            'total_pendiente' => 0,
            'total_vencido' => 0,
            'facturas_pagadas' => 1,
            'facturas_pendientes' => 0,
            'facturas_vencidas' => 0,
        ]);

        $response = app(ReporteVentasCobros::class)->kpis(Request::create('/?factura=43407'));
        $kpis = $response->getData(true)['kpis'];

        $this->assertSame(49933.0, (float) $kpis['total_disminucion_factura']);
        $this->assertSame(0.0, (float) $kpis['total_cobrado']);
        $this->assertSame(0.0, (float) $kpis['total_pendiente']);
    }

    public function test_fila_del_reporte_muestra_solo_abonos_en_total_pagado(): void
    {
        DB::shouldReceive('selectOne')->once()->andReturn((object) ['cnt' => 1]);
        DB::shouldReceive('select')->once()->withArgs(function ($sql) {
            return str_contains($sql, 'SUM(acp.monto_abonado)')
                && !str_contains($sql, 'THEN GREATEST(COALESCE(f.total,0) - COALESCE(apc.saldo,0), 0)');
        })->andReturn([
            (object) [
                'factura_id' => 28491,
                'numero_secuencia_cai' => 43407,
                'total' => 49933,
                'monto_pagado' => 0,
                'saldo_pendiente' => 0,
                'estado_f01' => 'ACTIVA',
                'isv' => 6513,
                'retencion_marcada_pendiente' => 0,
            ],
        ]);

        $response = app(ReporteVentasCobros::class)->consultaDatos(
            Request::create('/?draw=1&start=0&length=25&factura=43407')
        );
        $row = $response->getData(true)['data'][0];

        $this->assertSame(0.0, (float) $row['monto_pagado']);
        $this->assertSame(0.0, (float) $row['saldo_pendiente']);
    }

    public function test_consultas_de_movimientos_excel_distinguen_aplicacion_en_factura_origen(): void
    {
        $validarSql = function ($sql) {
            return str_contains($sql, 'nc.factura_id <> m.factura_id')
                && str_contains($sql, "THEN 'NOTA_CREDITO_APLICACION_MISMA_FACTURA'")
                && str_contains($sql, "ELSE 'NOTA_CREDITO_APLICACION'")
                && !str_contains($sql, 'comentario_nota_credito');
        };
        DB::shouldReceive('select')->once()->withArgs(function ($sql, $bindings) use ($validarSql) {
            return $validarSql($sql) && $bindings === [];
        })->andReturn([
            (object) [
                'tipo' => 'NOTA_CREDITO_EMISION',
                'factura_id' => 28491,
                'descripcion' => 'Nota emitida',
            ],
        ]);
        DB::shouldReceive('select')->once()->withArgs(function ($sql) use ($validarSql) {
            return $validarSql($sql);
        })->andReturn([
            (object) [
                'tipo' => 'NOTA_CREDITO',
                'factura_id' => 28491,
                'descripcion' => 'Recibida de la factura origen',
            ],
        ]);

        $reporte = app(ReporteVentasCobros::class);
        $porPayload = $reporte->buildExcelMovimientosFromPayload([]);
        $porIds = $reporte->buildExcelMovimientosFromFacturaIds([28491]);

        $this->assertSame('Nota emitida', $porPayload[28491][0]->descripcion);
        $this->assertSame('Recibida de la factura origen', $porIds[28491][0]->descripcion);
    }

    public function test_comentario_json_de_nota_se_agrega_al_movimiento_visual(): void
    {
        $movimiento = (object) [
            'tipo' => 'NOTA_CREDITO_EMISION',
            'descripcion' => 'Nota emitida',
            'comentario_nota_credito' => json_encode([
                'descripcion' => 'Anulación',
                'notas' => 'Cambio de fecha solicitado',
            ]),
        ];
        $agregarComentario = new \ReflectionMethod(
            ReporteVentasCobros::class,
            'agregarComentarioNotaCreditoMovimiento'
        );
        $agregarComentario->invoke(app(ReporteVentasCobros::class), $movimiento);

        $this->assertSame(
            'Nota emitida | Comentario: Anulación - Cambio de fecha solicitado',
            $movimiento->descripcion
        );
        $this->assertFalse(property_exists($movimiento, 'comentario_nota_credito'));
    }

    public function test_aplicacion_a_la_misma_factura_no_duplica_el_saldo_en_excel(): void
    {
        $movimientos = [
            1 => [
                (object) [
                    'tipo' => 'NOTA_CREDITO_EMISION', 'monto' => 49933,
                    'fecha' => '2026-08-14', 'documento' => 'NC-1',
                    'descripcion' => 'Nota emitida',
                ],
                (object) [
                    'tipo' => 'NOTA_CREDITO_APLICACION_MISMA_FACTURA', 'monto' => 49933,
                    'fecha' => '2026-08-14', 'documento' => 'NC-1',
                    'descripcion' => 'Aplicada automáticamente a esta factura',
                ],
            ],
        ];
        $row = $this->row([
            'factura_id' => 1,
            'total' => 49933,
            'pagos_directos' => 0,
            'saldo_pendiente' => 0,
        ]);

        $rows = (new ReporteVentasCobrosHoja([$row], 'Sistema', $movimientos))->array();
        $this->assertSame(-49933.0, (float) $rows[4][19]);
        $this->assertSame('', $rows[4][20]);
        $this->assertSame(0.0, (float) $rows[4][22]);

        $aplicaciones = array_values(array_filter($rows, function ($row) {
            return ($row[7] ?? '') === 'Aplicacion de Nota de Credito en la misma factura';
        }));
        $this->assertCount(1, $aplicaciones);
        $this->assertSame('', $aplicaciones[0][19]);
        $this->assertSame('', $aplicaciones[0][20]);
        $this->assertStringContainsString('49,933.00', $aplicaciones[0][9]);
    }

    public function test_logo_conserva_proporcion_y_no_se_superpone_al_encabezado(): void
    {
        $dompdf = app(Dompdf::class);
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $bold = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $canvas = \Mockery::mock(Canvas::class)->shouldIgnoreMissing();
        $logoRight = 0;
        $canvas->shouldReceive('image')->once()->withArgs(function ($path, $x, $y, $width, $height) use (&$logoRight) {
            [$originalWidth, $originalHeight] = getimagesize($path);
            $this->assertEqualsWithDelta($originalWidth / $originalHeight, $width / $height, 0.001);
            $this->assertGreaterThan(300, $width);
            $this->assertLessThan(63, $y + $height);
            $logoRight = $x + $width;
            return true;
        });
        $canvas->shouldReceive('get_text_width')->andReturn(1);
        $canvas->shouldReceive('text')->withArgs(function ($x, $y, $text, $font, $size, ...$options) use (&$logoRight, $dompdf) {
            if ($y < 63) {
                $this->assertGreaterThan($logoRight, $x);
                $this->assertLessThanOrEqual(990, $x + $dompdf->getCanvas()->get_text_width($text, $font, $size));
            }
            return true;
        });
        $method = new \ReflectionMethod(VentasCobrosPdf::class, 'header');
        $method->invoke(app(VentasCobrosPdf::class), $canvas, $font, $bold, array_fill(0, 31, 30), 'OCTUBRE 2026', '23/10/2026 01:22');
    }

    public function test_pagina_por_mes_y_conserva_textos_que_superan_una_pagina(): void
    {
        $dompdf = app(Dompdf::class);
        $this->app->instance('dompdf', $dompdf);
        $rows = [
            $this->row(['mes' => 'Septiembre']),
            $this->row(['detalle_abonos' => str_repeat('Referencia de abono extensa ', 600)]),
        ];
        $pdf = app(VentasCobrosPdf::class)->generar($rows);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(2, $dompdf->getCanvas()->get_page_count());
        $this->assertSame(1, $rows[0]->item);
        $this->assertSame(2, $rows[1]->item);
    }

    public function test_divide_texto_y_referencias_largas_sin_perder_contenido_ni_rebasar_columnas(): void
    {
        $dompdf = app(Dompdf::class);
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $method = new \ReflectionMethod(VentasCobrosPdf::class, 'wrap');
        $text = 'Observación con acentos y referencia ' . str_repeat('1234567890', 12);
        $lines = $method->invoke(app(VentasCobrosPdf::class), $canvas, $font, $text, 30);
        $this->assertSame(preg_replace('/\s+/u', '', $text), preg_replace('/\s+/u', '', implode('', $lines)));
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(30, $canvas->get_text_width($line, $font, 4.5));
        }
    }
}
