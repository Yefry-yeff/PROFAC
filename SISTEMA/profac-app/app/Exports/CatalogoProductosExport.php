<?php

namespace App\Exports;

use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CatalogoProductosExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    public function __construct(private readonly Builder $catalogo)
    {
    }

    public function query(): Builder
    {
        return $this->catalogo->orderByDesc('catalogo.CODIGO');
    }

    public function headings(): array
    {
        return [
            'CODIGO',
            'CODIGO DE BARRA',
            'PRODUCTO',
            'MARCA',
            'ISV',
            'CATEGORIA',
            'SUBCATEGORIA',
            'EXISTENCIA TOTAL',
            'PRECIO BASE',
        ];
    }

    public function map($row): array
    {
        return [
            (int) $row->{'CODIGO'},
            (string) ($row->{'CODIGO DE BARRA'} ?? ''),
            (string) $row->{'PRODUCTO'},
            (string) $row->{'MARCA'},
            (string) $row->{'ISV'},
            (string) $row->{'CATEGORIA'},
            (string) $row->{'SUB CATEGORIA'},
            (float) $row->{'EXISTENCIA TOTAL'},
            (float) $row->{'PRECIO BASE'},
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'H' => '#,##0.00',
            'I' => 'L. #,##0.00',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->freezePane('A2');

        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
