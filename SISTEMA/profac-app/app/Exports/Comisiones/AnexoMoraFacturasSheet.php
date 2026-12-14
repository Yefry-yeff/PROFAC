<?php

namespace App\Exports\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionCierre;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class AnexoMoraFacturasSheet implements
    FromArray,
    WithTitle,
    WithEvents,
    WithStrictNullComparison,
    ShouldAutoSize
{
    public function __construct(
        private readonly ModelComisionProyeccionCierre $cierre
    ) {
    }

    public function title(): string
    {
        return 'Mora por factura';
    }

    public function array(): array
    {
        $rows = [[
            'Factura ID',
            'Factura',
            'Cliente',
            'Asesor histórico',
            'Estado asesor',
            'Fecha emisión',
            'Fecha vencimiento',
            'Días mora',
            'Cartera',
            'Saldo congelado',
            'Porcentaje',
            'Penalización potencial',
            'Excluida',
            'Exclusión IDs',
            'Penalización excluida',
            'Penalización autorizada',
            'Requiere revisión',
        ]];

        foreach ($this->cierre->proyeccion->moraDetalles->sortBy('secuencia') as $detalle) {
            $rows[] = [
                $detalle->factura_id,
                $detalle->factura_referencia,
                $detalle->cliente_nombre,
                $detalle->asesor_nombre,
                $detalle->estado_asesor,
                $detalle->fecha_emision?->format('Y-m-d'),
                $detalle->fecha_vencimiento?->format('Y-m-d'),
                $detalle->dias_mora,
                $detalle->cartera,
                (float) $detalle->saldo,
                (float) $detalle->porcentaje,
                (float) $detalle->penalizacion,
                $detalle->excluida ? 'Sí' : 'No',
                implode(', ', $detalle->exclusion_ids ?? []),
                (float) $detalle->penalizacion_excluida,
                (float) $detalle->penalizacion_autorizada,
                $detalle->requiere_revision ? 'Sí' : 'No',
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();
                $sheet->getStyle('A1:Q1')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '7C2D12'],
                    ],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ],
                ]);
                if ($lastRow >= 2) {
                    $sheet->getStyle("J2:J{$lastRow}")
                        ->getNumberFormat()
                        ->setFormatCode('"L" #,##0.00');
                    $sheet->getStyle("L2:L{$lastRow}")
                        ->getNumberFormat()
                        ->setFormatCode('"L" #,##0.00');
                    $sheet->getStyle("O2:P{$lastRow}")
                        ->getNumberFormat()
                        ->setFormatCode('"L" #,##0.00');
                    $sheet->getStyle("A2:Q{$lastRow}")->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(Border::BORDER_HAIR);
                }
                $sheet->freezePane('A2');
                $sheet->setAutoFilter("A1:Q{$lastRow}");
            },
        ];
    }
}
