<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetencionFactura
{
    public function calcular(int $facturaId, bool $bloquear = false): int
    {
        $facturas = DB::table('factura')->where('id', $facturaId);
        $notas = DB::table('nota_credito')
            ->where('factura_id', $facturaId)
            ->where('estado_nota_id', 1)
            ->whereIn('estado_rebajado', [1, 3]);
        if ($bloquear) {
            $facturas->lockForUpdate();
            $notas->lockForUpdate();
        }
        $factura = $facturas->first(['isv', 'tipo_venta_id']);
        if (!$factura || $factura->isv === null) {
            throw ValidationException::withMessages(['retencion' => 'No se encontró el impuesto de la factura.']);
        }
        $impuesto = (int) round((float) $factura->isv * 100);
        if ((int) $factura->tipo_venta_id === 3) {
            $impuesto = 0;
        }
        $descuento = 0;
        $movimientosAjenos = DB::table('nota_credito_movimientos as m')
            ->join('nota_credito_creditos as c', 'c.id', '=', 'm.credito_id')
            ->join('nota_credito as n', 'n.id', '=', 'c.nota_credito_id')
            ->where('m.tipo', 'aplicacion')->where('m.factura_id', $facturaId)
            ->where('n.estado_nota_id', 1)->where('n.factura_id', '<>', $facturaId)->exists();
        if ($movimientosAjenos) {
            throw ValidationException::withMessages(['retencion' => 'Hay notas de otras facturas aplicadas a este saldo. Solicite revisión del impuesto.']);
        }
        foreach ($notas->get(['id', 'isv', 'total', 'estado_rebajado']) as $nota) {
            if ($nota->isv === null || (float) $nota->isv < 0) {
                throw ValidationException::withMessages(['retencion' => 'El impuesto de una nota de crédito requiere revisión.']);
            }
            $credito = DB::table('nota_credito_creditos')->where('nota_credito_id', $nota->id)->first();
            if ((int) $nota->estado_rebajado === 3 || ($credito && (
                (float) $credito->monto_reembolsado > 0.005
                || abs((float) $credito->monto_aplicado - (float) $nota->total) > 0.005
                || DB::table('nota_credito_movimientos')->where('credito_id', $credito->id)
                    ->where('tipo', 'aplicacion')->where('factura_id', '<>', $facturaId)->exists()
            ))) {
                throw ValidationException::withMessages(['retencion' => 'La nota de crédito tiene una aplicación parcial o distinta a la factura. Solicite revisión del impuesto.']);
            }
            $descuento += (int) round((float) $nota->isv * 100);
        }
        if ($impuesto < 0 || $descuento > $impuesto) {
            throw ValidationException::withMessages(['retencion' => 'El impuesto de las notas supera el impuesto de la factura. Solicite revisión.']);
        }

        return $impuesto - $descuento;
    }
}
