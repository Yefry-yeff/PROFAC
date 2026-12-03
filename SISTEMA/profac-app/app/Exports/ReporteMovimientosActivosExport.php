<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReporteMovimientosActivosExport implements FromArray, WithColumnWidths, WithEvents, WithStrictNullComparison, WithStyles
{
    public function __construct(
        private array $movimientos,
        private string $fechaDesde,
        private string $fechaHasta,
        private string $generadoPor
    ) {
    }

    public function array(): array
    {
        $rows = [
            ['DISTRIBUCIONES VALENCIA | RTN: 08011986138652', '', '', '', '', '', '', '', '', ''],
            ['REPORTE DE MOVIMIENTOS ACTIVOS', '', '', '', '', '', '', '', '', ''],
            [
                'Facturas emitidas del ' . $this->fechaDesde . ' al ' . $this->fechaHasta
                . ' | Generado: ' . now()->format('d/m/Y H:i')
                . ' | Descargado por: ' . $this->generadoPor,
                '', '', '', '', '', '', '', '', '',
            ],
            [
                '#MOV', '#PAGO', 'FACTURA', 'MONTO', 'TIPO', 'COMENTARIO',
                'ESTADO', 'REGISTRADO POR', 'FECHA CREACIÓN', 'FECHA REGISTRO',
            ],
        ];

        foreach ($this->movimientos as $movimiento) {
            $rows[] = [
                (string) $movimiento->codigo_movimiento,
                (int) $movimiento->codigo_pago,
                (string) $movimiento->factura,
                (float) $movimiento->monto,
                (string) $movimiento->tipo,
                (string) $movimiento->comentario,
                (string) $movimiento->estado,
                (string) $movimiento->registrado_por,
                (string) $movimiento->fecha_creacion,
                (string) $movimiento->fecha_registro,
            ];
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 16,
            'B' => 14,
            'C' => 28,
            'D' => 16,
            'E' => 14,
            'F' => 55,
            'G' => 14,
            'H' => 28,
            'I' => 18,
            'J' => 22,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $sheet->mergeCells('A1:J1');
        $sheet->mergeCells('A2:J2');
        $sheet->mergeCells('A3:J3');
        $sheet->getStyle('A1:A3')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('1F3864');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('E07000');
        $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('555555');
        $sheet->getStyle('A4:J4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E07000']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();

                $sheet->setAutoFilter("A4:J{$lastRow}");
                $sheet->freezePane('A5');
                $sheet->setShowGridlines(false);
                $sheet->getStyle("D5:D{$lastRow}")->getNumberFormat()->setFormatCode('"L. " #,##0.00');
                $sheet->getStyle("A4:J{$lastRow}")->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('E6C49F');
                $sheet->getStyle("A5:J{$lastRow}")->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                for ($row = 5; $row <= $lastRow; $row++) {
                    $sheet->getStyle("A{$row}:J{$row}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB($row % 2 === 0 ? 'FFF4E8' : 'FFFFFF');
                    $sheet->getStyle("E{$row}:G{$row}")->getFont()->setBold(true);
                }

                $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
            },
        ];
    }
}
