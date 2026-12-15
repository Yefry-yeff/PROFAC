<?php

namespace App\Support\Comisiones;

use Illuminate\Support\Facades\DB;

class CategoriasExpoFactura
{
    public static function cargar(iterable $facturaIds): array
    {
        $ids = collect($facturaIds)
            ->map(fn($facturaId) => (int) $facturaId)
            ->filter(fn($facturaId) => $facturaId > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return [];
        }

        return DB::table('prefactura_auditoria as pa')
            ->join('prefactura as pf', 'pf.id', '=', 'pa.prefactura_id')
            ->join('expo_cotizacion as ec', 'ec.cotizacion_id', '=', 'pf.cotizacion_id')
            ->join('expo_escala as ee', 'ee.expo_id', '=', 'ec.expo_id')
            ->whereIn('pa.factura_id', $ids)
            ->select('pa.factura_id', 'ee.escala_id')
            ->distinct()
            ->get()
            ->concat(
                DB::table('venta_has_producto as vhp')
                    ->join('cotizacion_has_producto as chp', 'chp.id', '=', 'vhp.cotizacion_has_producto_id')
                    ->join('expo_cotizacion as ec', 'ec.cotizacion_id', '=', 'chp.cotizacion_id')
                    ->join('expo_escala as ee', 'ee.expo_id', '=', 'ec.expo_id')
                    ->whereIn('vhp.factura_id', $ids)
                    ->select('vhp.factura_id', 'ee.escala_id')
                    ->distinct()
                    ->get()
            )
            ->mapWithKeys(fn($fila) => [
                (int) $fila->factura_id . '|' . (int) $fila->escala_id => true,
            ])
            ->all();
    }

    public static function contiene(array $categorias, int $facturaId, int $categoriaPrecioId): bool
    {
        return isset($categorias[$facturaId . '|' . $categoriaPrecioId]);
    }
}
