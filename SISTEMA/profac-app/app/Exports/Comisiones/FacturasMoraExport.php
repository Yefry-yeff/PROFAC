<?php

namespace App\Exports\Comisiones;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class FacturasMoraExport implements
    FromArray,
    WithEvents,
    WithStrictNullComparison,
    ShouldAutoSize
{
    public function __construct(
        private readonly array $facturas,
        private readonly string $periodo,
        private readonly string $filtroUsuario,
        private readonly string $generadoPor
    ) {
    }

    public function array(): array
    {
        $rows = [
            ['DISTRIBUCIONES VALENCIA | RTN: 08011986138652'],
            ['FACTURAS VENCIDAS - SIMULACIÓN DE MORA'],
            [
                'Corte: ' . $this->periodo
                . ' | Filtro: ' . $this->filtroUsuario
                . ' | Generado por: ' . $this->generadoPor,
            ],
            [
                'ID FACTURA',
                'CAI',
                'CORRELATIVO',
                'CLIENTE',
                'VENDEDOR',
                'CANTIDAD PRODUCTOS',
                'IMPORTE GRAVADO',
                'IMPORTE EXENTO',
                'IMPORTE EXONERADO',
                'SUBTOTAL',
                'ISV',
                'TOTAL',
                'SALDO VENCIDO',
                'FECHA EMISIÓN',
                'FECHA VENCIMIENTO',
                'DÍAS MORA',
                'CARTERA',
                'NOTA DE CRÉDITO ID',
            ],
        ];

        $totales = [
            'cantidad_productos' => 0.0,
            'gravado' => 0.0,
            'exento' => 0.0,
            'exonerado' => 0.0,
            'subtotal' => 0.0,
            'isv' => 0.0,
            'total' => 0.0,
            'saldo' => 0.0,
        ];

        foreach ($this->facturas as $factura) {
            foreach ($totales as $campo => $total) {
                $totales[$campo] += (float) $factura[$campo];
            }
            $rows[] = [
                (int) $factura['factura_id'],
                $factura['cai'],
                $factura['correlativo'],
                $factura['cliente'],
                $factura['vendedor'],
                (float) $factura['cantidad_productos'],
                (float) $factura['gravado'],
                (float) $factura['exento'],
                (float) $factura['exonerado'],
                (float) $factura['subtotal'],
                (float) $factura['isv'],
                (float) $factura['total'],
                (float) $factura['saldo'],
                $factura['fecha_emision'],
                $factura['fecha_vencimiento'],
                (int) $factura['dias_mora'],
                $factura['cartera'],
                $factura['nota_credito_ids'],
            ];
        }

        $rows[] = [
            'TOTALES',
            '',
            '',
            '',
            '',
            round($totales['cantidad_productos'], 4),
            round($totales['gravado'], 2),
            round($totales['exento'], 2),
            round($totales['exonerado'], 2),
            round($totales['subtotal'], 2),
            round($totales['isv'], 2),
            round($totales['total'], 2),
            round($totales['saldo'], 2),
            '',
            '',
            '',
            '',
            '',
        ];

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();
                $sheet->mergeCells('A1:R1');
                $sheet->mergeCells('A2:R2');
                $sheet->mergeCells('A3:R3');
                $sheet->getStyle('A1:A3')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12)
                    ->getColor()->setRGB('7C3AED');
                $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9);
                $sheet->getStyle('A4:R4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '7C3AED'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'wrapText' => true,
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ],
                ]);
                if ($lastRow >= 5) {
                    $sheet->getStyle("G5:M{$lastRow}")
                        ->getNumberFormat()
                        ->setFormatCode('"L" #,##0.00');
                    $sheet->getStyle("A5:R{$lastRow}")->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(Border::BORDER_HAIR);
                    $sheet->getStyle("A{$lastRow}:R{$lastRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'EDE9FE'],
                        ],
                    ]);
                }
                $sheet->freezePane('A5');
                $sheet->setAutoFilter("A4:R{$lastRow}");
            },
        ];
    }
}
