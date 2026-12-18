<?php

namespace App\Services\Comisiones;

use App\Services\ComisionDepositoPromerica;
use Illuminate\Support\Facades\DB;

class TotalCobradoNomina
{
    public static function porFactura(array $facturaIds, string $fechaInicio, string $fechaFinal): array
    {
        $ids = collect($facturaIds)
            ->map(fn($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return [];
        }

        $primerasAplicaciones = DB::table('pni_aplicaciones as pa')
            ->join('abonos_creditos as aplicado', function ($join) {
                $join->on('aplicado.id', '=', 'pa.abono_id')
                    ->where('aplicado.estado_abono', '=', 1);
            })
            ->selectRaw('pa.pago_id, MIN(pa.id) AS id')
            ->groupBy('pa.pago_id');

        $abonos = DB::table('abonos_creditos as ac')
            ->join('banco as b', 'b.id', '=', 'ac.banco_id')
            ->leftJoin('pni_aplicaciones as pnia', 'pnia.abono_id', '=', 'ac.id')
            ->leftJoin('pagos_no_identificados as pni', 'pni.id', '=', 'pnia.pago_id')
            ->leftJoinSub($primerasAplicaciones, 'primera', fn($join) => $join->on('primera.pago_id', '=', 'pni.id'))
            ->whereIn('ac.factura_id', $ids)
            ->where('ac.estado_abono', 1)
            ->whereBetween(DB::raw('DATE(ac.fecha_pago)'), [$fechaInicio, $fechaFinal])
            ->get([
                'ac.factura_id',
                'ac.monto_abonado',
                'b.nombre as banco',
                'pnia.id as aplicacion_pni_id',
                'primera.id as primera_aplicacion_pni_id',
                'pni.monto_original as monto_original_pni',
            ]);

        $totales = [];
        foreach ($abonos as $abono) {
            $facturaId = (int) $abono->factura_id;
            $totales[$facturaId] = ($totales[$facturaId] ?? 0) + self::montoMovimiento($abono);
        }

        return array_map(fn($total) => round($total, 2), $totales);
    }

    public static function montoMovimiento(object|array $abono): float
    {
        $fila = (array) $abono;
        $montoAbonado = (float) ($fila['monto_abonado'] ?? 0);
        $banco = (string) ($fila['banco'] ?? '');

        if (!ComisionDepositoPromerica::esPromerica($banco)) {
            return $montoAbonado;
        }

        $aplicacionPniId = isset($fila['aplicacion_pni_id']) ? (int) $fila['aplicacion_pni_id'] : 0;
        if ($aplicacionPniId > 0) {
            $primeraAplicacionId = isset($fila['primera_aplicacion_pni_id'])
                ? (int) $fila['primera_aplicacion_pni_id']
                : 0;

            if ($aplicacionPniId !== $primeraAplicacionId) {
                return 0.0;
            }

            $montoAbonado = (float) ($fila['monto_original_pni'] ?? 0);
        }

        $centavos = (int) round($montoAbonado * 100);

        return ComisionDepositoPromerica::desgloseLibroCobros($centavos, false)['monto_movimiento'] / 100;
    }
}
