<?php

namespace App\Services\Reportes;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CatalogoProductosService
{
    public const COLUMNAS = [
        'CODIGO',
        'CODIGO DE BARRA',
        'PRODUCTO',
        'MARCA',
        'ISV',
        'CATEGORIA',
        'SUB CATEGORIA',
        'EXISTENCIA TOTAL',
        'PRECIO BASE',
    ];

    public function query(): Builder
    {
        $existencias = DB::table('recibido_bodega as rb')
            ->leftJoin('compra as c', 'c.id', '=', 'rb.compra_id')
            ->groupBy('rb.producto_id')
            ->selectRaw("
                rb.producto_id,
                SUM(
                    CASE
                        WHEN rb.compra_id IS NOT NULL AND c.estado_compra_id = 1
                            THEN rb.cantidad_disponible
                        WHEN rb.compra_id IS NULL AND rb.cantidad_disponible <> 0
                            THEN rb.cantidad_disponible
                        ELSE 0
                    END
                ) as existencia_total
            ");

        $catalogo = DB::table('producto as p')
            ->join('sub_categoria as sc', 'sc.id', '=', 'p.sub_categoria_id')
            ->join('categoria_producto as cp', 'cp.id', '=', 'sc.categoria_producto_id')
            ->join('marca as m', 'm.id', '=', 'p.marca_id')
            ->leftJoinSub($existencias, 'stock', function ($join) {
                $join->on('stock.producto_id', '=', 'p.id');
            })
            ->selectRaw("
                p.id as `CODIGO`,
                p.codigo_barra as `CODIGO DE BARRA`,
                p.nombre as `PRODUCTO`,
                m.nombre as `MARCA`,
                CASE WHEN p.isv = 0 THEN 'NO' ELSE 'SI' END as `ISV`,
                cp.descripcion as `CATEGORIA`,
                sc.descripcion as `SUB CATEGORIA`,
                COALESCE(stock.existencia_total, 0) as `EXISTENCIA TOTAL`,
                p.precio_base as `PRECIO BASE`
            ");

        return DB::query()->fromSub($catalogo, 'catalogo')->select('catalogo.*');
    }

    public function aplicarBusquedaGlobal(Builder $query, ?string $busqueda): void
    {
        $busqueda = trim((string) $busqueda);
        if ($busqueda === '') {
            return;
        }

        $query->where(function (Builder $filtro) use ($busqueda) {
            foreach (array_keys(self::COLUMNAS) as $indice) {
                $this->agregarCoincidencia($filtro, $indice, $busqueda, true);
            }
        });
    }

    public function aplicarFiltrosColumnas(Builder $query, array $filtros): void
    {
        foreach (self::COLUMNAS as $indice => $columna) {
            $valor = trim((string) ($filtros[$indice] ?? ''));
            if ($valor !== '') {
                $this->agregarCoincidencia($query, $indice, $valor);
            }
        }
    }

    public function aplicarFiltroColumna(Builder $query, int $indice, string $valor): void
    {
        $valor = trim($valor);
        if ($valor !== '' && isset(self::COLUMNAS[$indice])) {
            $this->agregarCoincidencia($query, $indice, $valor);
        }
    }

    private function agregarCoincidencia(Builder $query, int $indice, string $valor, bool $or = false): void
    {
        $columna = self::COLUMNAS[$indice];
        $metodo = $or ? 'orWhereRaw' : 'whereRaw';
        $busqueda = in_array($indice, [7, 8], true)
            ? str_replace([',', 'L.', 'L '], '', $valor)
            : $valor;
        $identificador = '`catalogo`.`' . str_replace('`', '``', $columna) . '`';

        $query->{$metodo}("CAST({$identificador} AS CHAR) LIKE ?", ['%' . $busqueda . '%']);
    }
}
