<?php

namespace App\Exports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductosPorBodegaExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithColumnFormatting, WithStyles, WithStrictNullComparison
{
    private ?Collection $bodegasActivas = null;
    private ?bool $incluyeSinBodega = null;

    public function __construct(private readonly array $productoIds)
    {
    }

    public function query(): Builder
    {
        $consulta = DB::table('producto as p')
            ->join('sub_categoria as sc', 'sc.id', '=', 'p.sub_categoria_id')
            ->join('categoria_producto as cp', 'cp.id', '=', 'sc.categoria_producto_id')
            ->join('marca as m', 'm.id', '=', 'p.marca_id')
            ->join('recibido_bodega as rb', 'rb.producto_id', '=', 'p.id')
            ->leftJoin('compra as c', 'c.id', '=', 'rb.compra_id')
            ->leftJoin('seccion as s', 's.id', '=', 'rb.seccion_id')
            ->leftJoin('segmento as sg', 'sg.id', '=', 's.segmento_id')
            ->leftJoin('bodega as b', 'b.id', '=', 'sg.bodega_id')
            ->whereIn('p.id', $this->productoIds)
            ->where(function (Builder $query) {
                $this->aplicarReglaExistencia($query, 'rb', 'c');
            })
            ->where(function (Builder $query) {
                $query->where('b.estado_id', 1)->orWhereNull('b.id');
            })
            ->groupBy(
                'p.id',
                'p.codigo_barra',
                'p.nombre',
                'm.nombre',
                'p.isv',
                'cp.descripcion',
                'sc.descripcion',
                'p.precio_base'
            )
            ->orderBy('p.nombre')
            ->selectRaw("
                p.id as codigo,
                p.codigo_barra,
                p.nombre as producto,
                m.nombre as marca,
                CASE WHEN p.isv = 0 THEN 'NO' ELSE 'SI' END as isv,
                cp.descripcion as categoria,
                sc.descripcion as subcategoria
            ");

        $condicionesExistencia = [];

        foreach ($this->bodegasActivas() as $indice => $bodega) {
            $expresion = 'SUM(CASE WHEN b.id = ? THEN rb.cantidad_disponible ELSE 0 END)';
            $consulta->selectRaw("{$expresion} as bodega_{$indice}", [$bodega->id]);
            $condicionesExistencia[] = "ABS({$expresion}) > 0.0001";
        }

        if ($this->incluyeSinBodega()) {
            $expresion = 'SUM(CASE WHEN b.id IS NULL THEN rb.cantidad_disponible ELSE 0 END)';
            $consulta->selectRaw("{$expresion} as sin_bodega");
            $condicionesExistencia[] = "ABS({$expresion}) > 0.0001";
        }

        $bindingsHaving = $this->bodegasActivas()
            ->pluck('id')
            ->values()
            ->all();

        $consulta->selectRaw('SUM(rb.cantidad_disponible) as existencia_total, p.precio_base');

        return $condicionesExistencia === []
            ? $consulta->havingRaw('1 = 0')
            : $consulta->havingRaw(implode(' OR ', $condicionesExistencia), $bindingsHaving);
    }

    public function headings(): array
    {
        $encabezados = [
            'CODIGO',
            'CODIGO DE BARRA',
            'PRODUCTO',
            'MARCA',
            'ISV',
            'CATEGORIA',
            'SUBCATEGORIA',
        ];

        foreach ($this->bodegasActivas() as $bodega) {
            $encabezados[] = (string) $bodega->nombre;
        }

        if ($this->incluyeSinBodega()) {
            $encabezados[] = 'SIN BODEGA';
        }

        return [
            ...$encabezados,
            'EXISTENCIA TOTAL',
            'PRECIO BASE',
        ];
    }

    public function map($row): array
    {
        $fila = [
            (int) $row->codigo,
            (string) ($row->codigo_barra ?? ''),
            (string) $row->producto,
            (string) $row->marca,
            (string) $row->isv,
            (string) $row->categoria,
            (string) $row->subcategoria,
        ];

        foreach ($this->bodegasActivas() as $indice => $bodega) {
            $fila[] = (float) $row->{"bodega_{$indice}"};
        }

        if ($this->incluyeSinBodega()) {
            $fila[] = (float) $row->sin_bodega;
        }

        return [
            ...$fila,
            (float) $row->existencia_total,
            (float) $row->precio_base,
        ];
    }

    public function columnFormats(): array
    {
        $formatos = [
            'A' => '0',
            'B' => NumberFormat::FORMAT_TEXT,
        ];

        $cantidadColumnasBodega = $this->bodegasActivas()->count() + ($this->incluyeSinBodega() ? 1 : 0);
        $primeraColumnaBodega = 8;

        for ($indice = 0; $indice < $cantidadColumnasBodega; $indice++) {
            $formatos[Coordinate::stringFromColumnIndex($primeraColumnaBodega + $indice)] = '#,##0';
        }

        $columnaTotal = $primeraColumnaBodega + $cantidadColumnasBodega;
        $formatos[Coordinate::stringFromColumnIndex($columnaTotal)] = '#,##0';
        $formatos[Coordinate::stringFromColumnIndex($columnaTotal + 1)] = 'L. #,##0.00';

        return $formatos;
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

    private function bodegasActivas(): Collection
    {
        return $this->bodegasActivas ??= DB::table('bodega')
            ->where('estado_id', 1)
            ->orderBy('nombre')
            ->orderBy('id')
            ->get(['id', 'nombre']);
    }

    private function incluyeSinBodega(): bool
    {
        if ($this->incluyeSinBodega !== null) {
            return $this->incluyeSinBodega;
        }

        $productoSinBodega = DB::table('recibido_bodega as rb')
            ->leftJoin('compra as c', 'c.id', '=', 'rb.compra_id')
            ->leftJoin('seccion as s', 's.id', '=', 'rb.seccion_id')
            ->leftJoin('segmento as sg', 'sg.id', '=', 's.segmento_id')
            ->leftJoin('bodega as b', 'b.id', '=', 'sg.bodega_id')
            ->whereIn('rb.producto_id', $this->productoIds)
            ->whereNull('b.id')
            ->where(function (Builder $query) {
                $this->aplicarReglaExistencia($query, 'rb', 'c');
            })
            ->groupBy('rb.producto_id')
            ->havingRaw('ABS(SUM(rb.cantidad_disponible)) > 0.0001')
            ->select('rb.producto_id')
            ->first();

        return $this->incluyeSinBodega = $productoSinBodega !== null;
    }
}
