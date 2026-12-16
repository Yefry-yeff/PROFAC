<?php

namespace Tests\Unit;

use App\Exports\LibroCobrosExport;
use App\Services\ComisionDepositoPromerica;
use PHPUnit\Framework\TestCase;

class ComisionDepositoPromericaTest extends TestCase
{
    public function test_promerica_commission_is_rounded_to_cents_and_other_banks_are_unchanged(): void
    {
        $promerica = ComisionDepositoPromerica::desgloseCentavos(30000, true);
        $otraCuenta = ComisionDepositoPromerica::desgloseCentavos(30000, false);

        $this->assertSame(['monto_recibido' => 30000, 'comision_cobrada' => 900, 'monto_aplicado' => 29100], $promerica);
        $this->assertSame(['monto_recibido' => 30000, 'comision_cobrada' => 0, 'monto_aplicado' => 30000], $otraCuenta);
        $this->assertSame(780, ComisionDepositoPromerica::comisionBancoCentavos(30000));
    }

    public function test_direct_promerica_payment_adds_commission_to_the_amount_applied_to_debt(): void
    {
        $promerica = ComisionDepositoPromerica::desgloseMontoAplicadoCentavos(117299, true);
        $otraCuenta = ComisionDepositoPromerica::desgloseMontoAplicadoCentavos(117299, false);

        $this->assertSame([
            'monto_recibido' => 120818,
            'comision_cobrada' => 3519,
            'monto_aplicado' => 117299,
        ], $promerica);
        $this->assertSame([
            'monto_recibido' => 117299,
            'comision_cobrada' => 0,
            'monto_aplicado' => 117299,
        ], $otraCuenta);
    }

    public function test_payroll_uses_the_same_movement_as_the_collections_book(): void
    {
        $this->assertSame(
            '936.38',
            ComisionDepositoPromerica::montoMovimientoLibroCobros(
                '932.65',
                '960.63',
                '27.98',
                true
            )
        );
        $this->assertSame(
            '974.78',
            ComisionDepositoPromerica::montoMovimientoLibroCobros(
                '970.00',
                null,
                null,
                true
            )
        );
        $this->assertSame(
            '292.20',
            ComisionDepositoPromerica::montoMovimientoLibroCobros(
                '291.00',
                '300.00',
                '9.00',
                true,
                '300.00'
            )
        );
        $this->assertSame(
            '74508.50',
            ComisionDepositoPromerica::montoMovimientoLibroCobros(
                '74508.50',
                null,
                null,
                false
            )
        );
    }

    public function test_excel_adds_promerica_sheet_and_other_column_to_all_sheet(): void
    {
        $export = new LibroCobrosExport([
            [
                'banco' => 'Promerica',
                'cuenta_banco' => '80000000578176',
                'monto_recibido' => '1172.99',
                'comision_cobrada' => '35.19',
                'comision_banco' => '30.50',
                'monto_cobrado' => '1172.99',
                'monto_movimiento' => '1177.68',
                'retencion_sin_aplicar' => '26420.43',
                'retencion_pendiente' => 1,
                'otro' => '4.69',
                'gestor_entrega' => 'Gestor Uno',
                'fecha_retencion_aplicada' => '2026-12-14',
                'tiene_nota_credito' => 'SI',
                'monto_nota_credito_aplicado' => '125.50',
                'fechas_nota_credito_aplicada' => '2026-11-10, 2026-11-15',
                '_factura_id' => 1,
                'es_expo' => 'SI',
            ],
            [
                'banco' => 'PROMERICA PAPERLAND',
                'cuenta_banco' => '10000001211337',
                'monto_recibido' => '100.00',
                'comision_cobrada' => '0.00',
                'monto_cobrado' => '100.00',
                'otro' => '0.00',
                '_factura_id' => 2,
                'es_expo' => 'NO',
            ],
        ], '2026-01-01', '2026-01-31');
        $sheets = $export->sheets();

        $this->assertSame('Todos', $sheets[0]->title());
        $todosRows = $sheets[0]->array();
        $this->assertCount(27, $todosRows[3]);
        $this->assertSame('GESTOR DE ENTREGAS', $todosRows[3][6]);
        $this->assertSame('Gestor Uno', $todosRows[4][6]);
        $this->assertSame('EXPO', $todosRows[3][8]);
        $this->assertSame('SI', $todosRows[4][8]);
        $this->assertSame('NO', $todosRows[5][8]);
        $this->assertSame('MONTO RETENCIÓN', $todosRows[3][10]);
        $this->assertEquals(26420.43, $todosRows[4][10]);
        $this->assertNull($todosRows[5][10]);
        $this->assertSame('RETENCIÓN', $todosRows[3][11]);
        $this->assertSame('X', $todosRows[4][11]);
        $this->assertSame('FECHA APLICACIÓN RETENCIÓN', $todosRows[3][12]);
        $this->assertSame('2026-12-14', $todosRows[4][12]);
        $this->assertSame('NOTA DE CRÉDITO', $todosRows[3][13]);
        $this->assertSame('SI', $todosRows[4][13]);
        $this->assertSame('NO', $todosRows[5][13]);
        $this->assertSame('MONTO NOTA DE CRÉDITO', $todosRows[3][14]);
        $this->assertEquals(125.50, $todosRows[4][14]);
        $this->assertNull($todosRows[5][14]);
        $this->assertSame('FECHA APLICACIÓN NOTA DE CRÉDITO', $todosRows[3][15]);
        $this->assertSame('2026-11-10, 2026-11-15', $todosRows[4][15]);
        $this->assertSame('ESTADO', $todosRows[3][16]);
        $this->assertSame('BANCO', $todosRows[3][17]);
        $this->assertSame('CUENTA', $todosRows[3][18]);
        $this->assertSame('OBSERVACIONES', $todosRows[3][19]);
        $this->assertCount(27, $todosRows[count($todosRows) - 1]);
        $this->assertSame('OTRO', $todosRows[3][26]);
        $this->assertEquals(4.69, $todosRows[4][26]);
        $this->assertEquals(4.69, $todosRows[count($todosRows) - 1][26]);
        $this->assertEquals(125.50, $todosRows[count($todosRows) - 1][14]);
        $this->assertCount(3, $sheets);
        $this->assertSame('Promerica - 80000000578176', $sheets[1]->title());
        $this->assertSame('PROMERICA PAPERLAND - 100000012', $sheets[2]->title());
        $promericaRows = $sheets[1]->array();
        $this->assertCount(30, $promericaRows[3]);
        $this->assertSame('N° FACTURA', $promericaRows[3][7]);
        $this->assertSame('EXPO', $promericaRows[3][8]);
        $this->assertSame('SI', $promericaRows[4][8]);
        $this->assertSame('MOVIMIENTO', $promericaRows[3][9]);
        $this->assertSame('COMISIÓN COBRADA (3%)', $promericaRows[3][10]);
        $this->assertSame('COMISIÓN DEL BANCO (2.6%)', $promericaRows[3][11]);
        $this->assertSame('MONTO MOVIMIENTO', $promericaRows[3][12]);
        $this->assertSame('MONTO RETENCIÓN', $promericaRows[3][13]);
        $this->assertSame('RETENCIÓN', $promericaRows[3][14]);
        $this->assertSame('FECHA APLICACIÓN RETENCIÓN', $promericaRows[3][15]);
        $this->assertSame('NOTA DE CRÉDITO', $promericaRows[3][16]);
        $this->assertSame('SI', $promericaRows[4][16]);
        $this->assertSame('MONTO NOTA DE CRÉDITO', $promericaRows[3][17]);
        $this->assertEquals(125.50, $promericaRows[4][17]);
        $this->assertSame('FECHA APLICACIÓN NOTA DE CRÉDITO', $promericaRows[3][18]);
        $this->assertSame('2026-11-10, 2026-11-15', $promericaRows[4][18]);
        $this->assertSame('ESTADO', $promericaRows[3][19]);
        $this->assertEquals(1172.99, $promericaRows[4][9]);
        $this->assertEquals(35.19, $promericaRows[4][10]);
        $this->assertEquals(30.5, $promericaRows[4][11]);
        $this->assertEquals(1177.68, $promericaRows[4][12]);
        $this->assertSame('X', $promericaRows[4][14]);
        $this->assertSame('2026-12-14', $promericaRows[4][15]);
        $this->assertEquals(4.69, $promericaRows[4][29]);
        $this->assertEquals(1177.68, $sheets[0]->array()[4][9]);
        $this->assertSame(31, count($sheets[2]->array()[3]));

        $dedupeRows = (new LibroCobrosExport([
            [
                'factura' => 'FACTURA-1',
                '_factura_id' => 1,
                'monto_nota_credito_aplicado' => '125.50',
                'tiene_nota_credito' => 'SI',
            ],
            [
                'factura' => 'FACTURA-1',
                '_factura_id' => 1,
                'monto_nota_credito_aplicado' => '125.50',
                'tiene_nota_credito' => 'SI',
            ],
        ], '2026-01-01', '2026-01-31'))->sheets()[0]->array();
        $this->assertEquals(125.50, $dedupeRows[count($dedupeRows) - 1][14]);

        $worksheet = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet();
        $accountCell = $worksheet->getCell('V5');
        $sheets[1]->bindValue($accountCell, '80000000578176');
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $accountCell->getDataType());
        $this->assertSame('80000000578176', $accountCell->getValue());
        $todosAccountCell = $worksheet->getCell('S5');
        $sheets[0]->bindValue($todosAccountCell, '80000000578176');
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $todosAccountCell->getDataType());
        $this->assertSame('80000000578176', $todosAccountCell->getValue());
    }

    public function test_promerica_net_movement_uses_principal_plus_three_percent_less_bank_fee(): void
    {
        $principal = ComisionDepositoPromerica::centavos('1172.99');
        $commission = ComisionDepositoPromerica::centavos('35.19');
        $bankFee = ComisionDepositoPromerica::comisionBancoCentavos($principal);

        $this->assertSame(3050, $bankFee);
        $this->assertSame(117768, $principal + $commission - $bankFee);
    }

    public function test_signed_customer_credit_can_be_increased_without_blocking_payment_closure(): void
    {
        $creditoActual = ComisionDepositoPromerica::centavosConSigno('-44706.60');
        $abonoAplicado = ComisionDepositoPromerica::centavos('16050.00');

        $this->assertSame(-4470660, $creditoActual);
        $this->assertSame('-28656.60', ComisionDepositoPromerica::decimal($creditoActual + $abonoAplicado));
        $this->assertSame(6500000, ComisionDepositoPromerica::centavosConSigno('65000.00'));
    }

    public function test_payment_amount_conversion_remains_strictly_unsigned(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ComisionDepositoPromerica::centavos('-1.00');
    }
}
