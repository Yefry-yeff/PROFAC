<?php

namespace Tests\Unit;

use App\Exports\Comisiones\ProyeccionNominaSheet;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class ProyeccionNominaSheetTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_nomina_projection_preserves_its_current_layout_and_values(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');

        $sheet = new ProyeccionNominaSheet(
            'Ana Pérez',
            '01/12/2026 - 31/12/2026',
            3,
            10000.50,
            100.25,
            50.50,
            25.75,
            2000.00,
            80.00,
            [
                ['mes_label' => 'noviembre 2026', 'cantidad' => 1, 'total' => 4000.00],
                ['mes_label' => 'diciembre 2026', 'cantidad' => 2, 'total' => 8000.00],
            ],
            12000.00,
            'Usuario Prueba'
        );

        $rows = $sheet->array();

        $this->assertCount(25, $rows);
        foreach ($rows as $row) {
            $this->assertCount(5, $row);
        }

        $this->assertSame('DISTRIBUCIONES VALENCIA', $rows[0][0]);
        $this->assertSame('NOMBRE: ANA PÉREZ', $rows[6][0]);
        $this->assertSame('PERIODO: 01/12/2026 - 31/12/2026', $rows[7][0]);
        $this->assertSame('BASE COMISIONABLE ESCALA 01/12/2026 - 31/12/2026', $rows[9][0]);
        $this->assertSame(10000.50, $rows[9][2]);
        $this->assertSame('Comisión Asesor Comercial', $rows[10][0]);
        $this->assertSame(100.25, $rows[10][2]);
        $this->assertSame('Comisión Teleasesor', $rows[11][0]);
        $this->assertSame(50.50, $rows[11][2]);
        $this->assertSame('Comisión Gestor de Entrega', $rows[12][0]);
        $this->assertSame(25.75, $rows[12][2]);
        $this->assertSame('TOTAL ESCALA', $rows[13][0]);
        $this->assertSame('BASE COMISIONABLE POLÍTICA ANTERIOR 01/12/2026 - 31/12/2026', $rows[14][0]);
        $this->assertSame(2000.00, $rows[14][2]);
        $this->assertSame('Comisión Política Anterior', $rows[15][0]);
        $this->assertSame(80.00, $rows[15][2]);
        $this->assertSame('TOTAL COMISIÓN (ESCALA + POLÍTICA ANTERIOR)', $rows[16][0]);
        $this->assertSame('DEDUCCION RETENCION EN LA FUENTE', $rows[17][0]);
        $this->assertSame('TOTAL PROYECTADO NETO', $rows[18][0]);
        $this->assertSame('Generado por: Usuario Prueba', $rows[19][0]);
        $this->assertSame('Fecha generacion: 08/12/2026 10:00', $rows[19][2]);
        $this->assertSame('Mes cobrado', $rows[21][0]);
        $this->assertSame('Facturas de noviembre 2026 cobradas', $rows[22][0]);
        $this->assertSame(['TOTAL COBROS', 3, 12000.00, '', ''], $rows[24]);
    }

    public function test_nomina_projection_keeps_excel_safe_sheet_title(): void
    {
        $sheet = new ProyeccionNominaSheet(
            'Empleado / con : caracteres [inválidos] y nombre demasiado largo',
            'diciembre 2026',
            0,
            0,
            0,
            0,
            0,
            0,
            0,
            [],
            0,
            'Usuario'
        );

        $title = $sheet->title();

        $this->assertLessThanOrEqual(31, mb_strlen($title));
        $this->assertSame(0, preg_match('/[\\\\\/\*\?:\[\]]/', $title));
    }
}
