<?php

namespace App\Services\Comisiones;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FechaEfectivaComision
{
    public const ORIGEN_PAGO_NO_IDENTIFICADO = 'pago_no_identificado';
    public const ORIGEN_RETENCION_GOBIERNO = 'retencion_gobierno';
    public const ORIGEN_NOTA_CREDITO = 'nota_credito';

    public function resolver(string|Carbon $fechaEvento): array
    {
        $evento = $fechaEvento instanceof Carbon
            ? $fechaEvento->copy()
            : Carbon::parse($fechaEvento);
        $periodoOriginal = $evento->copy()->startOfMonth();
        $periodoAsignado = $periodoOriginal->copy();

        for ($intento = 0; $intento < 24; $intento++) {
            $conciliado = DB::table('comision_periodo')
                ->where('periodo', $periodoAsignado->toDateString())
                ->where('estado', 1)
                ->exists();

            if (!$conciliado) {
                $desviado = !$periodoOriginal->equalTo($periodoAsignado);

                return [
                    'evento' => $evento,
                    'original' => $periodoOriginal,
                    'asignado' => $periodoAsignado,
                    'efectiva' => $desviado ? $periodoAsignado->copy() : $evento->copy(),
                    'desviado' => $desviado,
                ];
            }

            $periodoAsignado->addMonth();
        }

        throw new \RuntimeException('No se encontró un período abierto para registrar la comisión.');
    }

    public function marcarCierre(
        int $aplicacionPagoId,
        string $origen,
        string|Carbon $fechaEvento
    ): array {
        $periodo = $this->resolver($fechaEvento);

        DB::table('aplicacion_pagos')
            ->where('id', $aplicacionPagoId)
            ->update([
                'fecha_evento_comision' => $periodo['evento'],
                'fecha_comision_efectiva' => $periodo['efectiva'],
                'origen_fecha_comision' => $origen,
                'updated_at' => now(),
            ]);

        return $periodo;
    }
}
