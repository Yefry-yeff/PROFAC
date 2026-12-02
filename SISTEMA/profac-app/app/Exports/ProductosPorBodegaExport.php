<?php

namespace App\Exports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductosPorBodegaExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    public function __construct(private readonly array $productoIds)
    {
    }

    public function query(): Builder
    {
        $totales = DB::table('recibido_bodega as rb_total')
            ->leftJoin('compra as c_total', 'c_total.id', '=', 'rb_total.compra_id')
            ->where(function (Builder $query) {
                $this->aplicarReglaExistencia($query, 'rb_total', 'c_total');
            })
            ->groupBy('rb_total.producto_id')
            ->selectRaw('rb_total.producto_id, SUM(rb_total.cantidad_disponible) as existencia_total');

        return DB::table('producto as p')
            ->join('sub_categoria as sc', 'sc.id', '=', 'p.sub_categoria_id')
            ->join('categoria_producto as cp', 'cp.id', '=', 'sc.categoria_producto_id')
            ->join('marca as m', 'm.id', '=', 'p.marca_id')
            ->join('recibido_bodega as rb', 'rb.producto_id', '=', 'p.id')
            ->leftJoin('compra as c', 'c.id', '=', 'rb.compra_id')
            ->leftJoin('seccion as s', 's.id', '=', 'rb.seccion_id')
            ->leftJoin('segmento as sg', 'sg.id', '=', 's.segmento_id')
            ->leftJoin('bodega as b', 'b.id', '=', 'sg.bodega_id')
            ->joinSub($totales, 'stock_total', function ($join) {
                $join->on('stock_total.producto_id', '=', 'p.id');
            })
            ->whereIn('p.id', $this->productoIds)
            ->where(function (Builder $query) {
                $this->aplicarReglaExistencia($query, 'rb', 'c');
            })
            ->groupBy(
                'p.id',
                'p.codigo_barra',
                'p.nombre',
                'm.nombre',
                'p.isv',
                'cp.descripcion',
                'sc.descripcion',
                'b.id',
                'b.nombre',
                'stock_total.existencia_total',
                'p.precio_base'
            )
            ->havingRaw('ABS(SUM(rb.cantidad_disponible)) > 0.0001')
            ->orderByRaw("COALESCE(b.nombre, 'SIN BODEGA')")
            ->orderBy('p.nombre')
            ->selectRaw("
                p.id as codigo,
                p.codigo_barra,
                p.nombre as producto,
                m.nombre as marca,
                CASE WHEN p.isv = 0 THEN 'NO' ELSE 'SI' END as isv,
                cp.descripcion as categoria,
                sc.descripcion as subcategoria,
                COALESCE(b.nombre, 'SIN BODEGA') as bodega,
                SUM(rb.cantidad_disponible) as existencia_bodega,
                stock_total.existencia_total,
                p.precio_base
            ");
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
            'BODEGA',
            'EXISTENCIA EN BODEGA',
            'EXISTENCIA TOTAL',
            'PRECIO BASE',
        ];
    }

    public function map($row): array
    {
        return [
            (int) $row->codigo,
            (string) ($row->codigo_barra ?? ''),
            (string) $row->producto,
            (string) $row->marca,
            (string) $row->isv,
            (string) $row->categoria,
            (string) $row->subcategoria,
            (string) $row->bodega,
            (float) $row->existencia_bodega,
            (float) $row->existencia_total,
            (float) $row->precio_base,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'I' => '#,##0.00',
            'J' => '#,##0.00',
            'K' => 'L. #,##0.00',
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

    private function aplicarReglaExistencia(Builder $query, string $recibido, string $compra): void
    {
        $query
            ->where(function (Builder $compras) use ($recibido, $compra) {
                $compras
                    ->whereNotNull("{$recibido}.compra_id")
                    ->where("{$compra}.estado_compra_id", 1);
            })
            ->orWhere(function (Builder $ajustes) use ($recibido) {
                $ajustes
                    ->whereNull("{$recibido}.compra_id")
                    ->where("{$recibido}.cantidad_disponible", '<>', 0);
            });
    }
}
