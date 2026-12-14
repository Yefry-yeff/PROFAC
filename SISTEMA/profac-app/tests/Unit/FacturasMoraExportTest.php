<?php

namespace Tests\Unit;

use App\Exports\Comisiones\FacturasMoraExport;
use PHPUnit\Framework\TestCase;

class FacturasMoraExportTest extends TestCase
{
    public function test_exports_fiscal_overdue_invoice_detail_and_totals(): void
    {
        $export = new FacturasMoraExport([
            [
                'factura_id' => 101,
                'cai' => '000-001-01',
                'correlativo' => '00000101',
                'cliente' => 'Cliente A',
                'vendedor' => 'Asesora A',
                'cantidad_productos' => 3,
                'gravado' => 100,
                'exento' => 20,
                'exonerado' => 30,
                'subtotal' => 150,
                'isv' => 15,
                'total' => 165,
                'saldo' => 65,
                'fecha_emision' => '2026-10-01',
                'fecha_vencimiento' => '2026-11-01',
                'dias_mora' => 29,
                'cartera' => 'historica',
                'nota_credito_ids' => '7, 9',
            ],
            [
                'factura_id' => 102,
                'cai' => '000-001-01',
                'correlativo' => '00000102',
                'cliente' => 'Cliente B',
                'vendedor' => 'Asesora A',
                'cantidad_productos' => 2,
                'gravado' => 50,
                'exento' => 0,
                'exonerado' => 0,
                'subtotal' => 50,
                'isv' => 7.5,
                'total' => 57.5,
                'saldo' => 57.5,
                'fecha_emision' => '2026-11-02',
                'fecha_vencimiento' => '2026-11-15',
                'dias_mora' => 15,
                'cartera' => 'corriente',
                'nota_credito_ids' => '',
            ],
        ], '30/11/2026', 'Asesora A', 'Administrador');

        $rows = $export->array();

        $this->assertCount(18, $rows[3]);
        $this->assertSame('NOTA DE CRÉDITO ID', $rows[3][17]);
        $this->assertSame('7, 9', $rows[4][17]);
        $this->assertSame('', $rows[5][17]);
        $this->assertSame(5.0, $rows[6][5]);
        $this->assertSame(150.0, $rows[6][6]);
        $this->assertSame(222.5, $rows[6][11]);
        $this->assertSame(122.5, $rows[6][12]);
    }
}
