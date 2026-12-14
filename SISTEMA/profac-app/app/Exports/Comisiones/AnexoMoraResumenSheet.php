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

class AnexoMoraResumenSheet implements
    FromArray,
    WithTitle,
    WithEvents,
    WithStrictNullComparison,
    ShouldAutoSize
{
    public function __construct(
        private readonly ModelComisionProyeccionCierre $cierre,
        private readonly string $generadoPor
    ) {
    }

    public function title(): string
    {
        return 'Resumen aplicado';
    }

    public function array(): array
    {
        $proyeccion = $this->cierre->proyeccion;
        $rows = [
            ['ANEXO OFICIAL DE APLICACIÓN DE MORA'],
            ['Período', $this->cierre->periodo->format('Y-m')],
            ['Versión oficial', $proyeccion->version],
            ['Hash del snapshot', $this->cierre->hash_snapshot],
            ['Cerrado por', $this->cierre->usuario_nombre],
            ['Fecha de cierre', $this->cierre->fecha_cierre?->format('d/m/Y H:i:s')],
            ['Observación', $this->cierre->observacion],
            ['Generado por', $this->generadoPor],
            ['Fecha de generación', now()->format('d/m/Y H:i:s')],
            [],
            ['TOTALES OFICIALES'],
            ['Comisión base oficial', (float) $this->cierre->comision_base_oficial],
            ['Penalización por mora autorizada', (float) $this->cierre->penalizacion_autorizada],
            ['Penalización por mora aplicada', (float) $this->cierre->descuento_aplicado],
            ['Comisión final', (float) $this->cierre->comision_final],
            ['Deuda siguiente', (float) $this->cierre->deuda_siguiente],
            ['Crédito siguiente', (float) $this->cierre->credito_siguiente],
            [],
            [
                'Asesor ID',
                'Asesor',
                'Estado',
                'Comisión base',
                'Saldo anterior',
                'Penalización por mora autorizada',
                'Penalización por mora aplicada',
                'Comisión final',
                'Deuda siguiente',
                'Crédito siguiente',
                'Movimiento penalización',
                'Movimiento penalización aplicada',
            ],
        ];

        foreach ($this->cierre->detalles->sortBy('asesor_nombre') as $detalle) {
            $rows[] = [
                $detalle->asesor_id,
                $detalle->asesor_nombre,
                $detalle->estado_asesor,
                (float) $detalle->comision_base_oficial,
                (float) $detalle->saldo_cuenta_anterior,
                (float) $detalle->penalizacion_nueva_autorizada,
                (float) $detalle->descuento_aplicado,
                (float) $detalle->comision_final,
                (float) $detalle->deuda_siguiente,
                (float) $detalle->credito_siguiente,
                $detalle->movimiento_penalizacion_id,
                $detalle->movimiento_descuento_id,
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
                $sheet->mergeCells('A1:L1');
                $sheet->getStyle('A1:L1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '7C2D12'],
                    ],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                $sheet->getStyle('A11:L11')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'C2410C'],
                    ],
                ]);
                $sheet->getStyle('A19:L19')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '1E293B'],
                    ],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ],
                ]);
                if ($lastRow >= 20) {
                    $sheet->getStyle("D20:J{$lastRow}")
                        ->getNumberFormat()
                        ->setFormatCode('"L" #,##0.00');
                    $sheet->getStyle("A20:L{$lastRow}")->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(Border::BORDER_HAIR);
                }
                $sheet->getStyle('B12:B17')
                    ->getNumberFormat()
                    ->setFormatCode('"L" #,##0.00');
                $sheet->freezePane('A20');
                $sheet->setAutoFilter("A19:L{$lastRow}");
            },
        ];
    }
}
