<?php

namespace App\Services\Expo;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestorAumentoExpo
{
    private const TOLERANCIA = 0.005;
    private const PORCENTAJE_CARGO = 10;

    /**
     * @param array<int, array{id:int, cargo:float}> $facturas
     */
    public function aplicar(int $expoCotizacionId, array $facturas, float $monto, int $usuarioId, array $facturasExcluidas = []): array
    {
        $existentes = DB::table('expo_cotizacion_aumento')
            ->where('expo_cotizacion_id', $expoCotizacionId)
            ->whereNull('disminucion_movimiento_id')
            ->get(['otros_movimientos_id', 'factura_id', 'monto']);

        if ($existentes->isNotEmpty()) {
            return $existentes->map(fn ($movimiento) => [
                'movimiento_id' => (int) $movimiento->otros_movimientos_id,
                'factura_id' => (int) $movimiento->factura_id,
                'monto' => (float) $movimiento->monto,
            ])->all();
        }

        $distribucion = $this->prepararDistribucion($facturas, $monto, $facturasExcluidas);
        foreach ($distribucion['exclusiones'] as $asignacion) {
            DB::table('expo_cotizacion_aumento_exclusion')->updateOrInsert(
                [
                    'expo_cotizacion_id' => $expoCotizacionId,
                    'factura_id' => $asignacion['factura_id'],
                ],
                [
                    'monto_exonerado' => $asignacion['monto'],
                    'excluido_por' => $usuarioId,
                    'created_at' => now(),
                    'anulada_at' => null,
                ]
            );
        }
        $movimientos = [];

        foreach ($distribucion['movimientos'] as $asignacion) {
            $cuenta = DB::table('aplicacion_pagos')
                ->where('factura_id', $asignacion['factura_id'])
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first(['id']);

            if (!$cuenta) {
                throw ValidationException::withMessages([
                    'factura' => "La factura {$asignacion['factura_id']} no tiene una cuenta por cobrar para aplicar el aumento.",
                ]);
            }

            $comentario = "Aumento Expo del 10% sobre el cargo CxC. Oferta #{$expoCotizacionId}.";
            $movimientoId = DB::table('otros_movimientos')->insertGetId([
                'aplicacion_pagos_id' => $cuenta->id,
                'factura_id' => $asignacion['factura_id'],
                'monto' => $asignacion['monto'],
                'comentario' => $comentario,
                'usr_registro' => $usuarioId,
                'estado' => 1,
                'tipo_movimiento' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $resultado = DB::select(
                'CALL sp_aplicacion_pagos(?, ?, ?, ?, ?, ?, ?, ?, @estado, @msjResultado)',
                [7, 0, $usuarioId, $asignacion['factura_id'], $comentario, $cuenta->id, 1, $asignacion['monto']]
            );

            if ((int) ($resultado[0]->estado ?? -1) === -1) {
                throw ValidationException::withMessages([
                    'aumento' => "No se pudo aplicar el aumento a la factura {$asignacion['factura_id']}.",
                ]);
            }

            DB::table('expo_cotizacion_aumento')->insert([
                'expo_cotizacion_id' => $expoCotizacionId,
                'otros_movimientos_id' => $movimientoId,
                'factura_id' => $asignacion['factura_id'],
                'monto' => $asignacion['monto'],
                'created_at' => now(),
            ]);

            $movimientos[] = [
                'movimiento_id' => (int) $movimientoId,
                'factura_id' => $asignacion['factura_id'],
                'monto' => $asignacion['monto'],
            ];
        }

        return $movimientos;
    }

    public function revertir(int $expoCotizacionId, int $usuarioId): array
    {
        DB::table('expo_cotizacion_aumento_exclusion')
            ->where('expo_cotizacion_id', $expoCotizacionId)
            ->whereNull('anulada_at')
            ->update(['anulada_at' => now()]);

        $aumentos = DB::table('expo_cotizacion_aumento')
            ->where('expo_cotizacion_id', $expoCotizacionId)
            ->whereNull('disminucion_movimiento_id')
            ->lockForUpdate()
            ->get();
        $disminuciones = [];

        foreach ($aumentos as $aumento) {
            $movimientoAumento = DB::table('otros_movimientos')
                ->where('id', $aumento->otros_movimientos_id)
                ->first(['aplicacion_pagos_id']);
            if (!$movimientoAumento) {
                throw ValidationException::withMessages([
                    'disminucion' => "No se encontró el aumento Expo {$aumento->otros_movimientos_id} que debe revertirse.",
                ]);
            }

            $comentario = "Disminución por reapertura de Oferta Expo #{$expoCotizacionId}. Revierte aumento #{$aumento->otros_movimientos_id}.";
            $movimientoId = DB::table('otros_movimientos')->insertGetId([
                'aplicacion_pagos_id' => $movimientoAumento->aplicacion_pagos_id,
                'factura_id' => $aumento->factura_id,
                'monto' => $aumento->monto,
                'comentario' => $comentario,
                'usr_registro' => $usuarioId,
                'estado' => 1,
                'tipo_movimiento' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $resultado = DB::select(
                'CALL sp_aplicacion_pagos(?, ?, ?, ?, ?, ?, ?, ?, @estado, @msjResultado)',
                [7, 0, $usuarioId, $aumento->factura_id, $comentario, $movimientoAumento->aplicacion_pagos_id, 2, $aumento->monto]
            );
            if ((int) ($resultado[0]->estado ?? -1) === -1) {
                throw ValidationException::withMessages([
                    'disminucion' => "No se pudo aplicar la disminución a la factura {$aumento->factura_id}.",
                ]);
            }

            DB::table('expo_cotizacion_aumento')->where('id', $aumento->id)->update([
                'disminucion_movimiento_id' => $movimientoId,
                'revertido_por' => $usuarioId,
                'revertido_at' => now(),
            ]);
            $disminuciones[] = [
                'movimiento_id' => (int) $movimientoId,
                'factura_id' => (int) $aumento->factura_id,
                'monto' => (float) $aumento->monto,
            ];
        }

        return $disminuciones;
    }

    /**
     * @param array<int, array{id:int, cargo:float}> $facturas
     * @return array<int, array{factura_id:int, monto:float}>
     */
    public function distribuir(array $facturas): array
    {
        $facturas = array_values(array_filter(
            $facturas,
            fn (array $factura) => (int) ($factura['id'] ?? 0) > 0
                && (float) ($factura['cargo'] ?? 0) > self::TOLERANCIA
        ));

        return array_values(array_filter(array_map(function (array $factura) {
            $monto = round((float) $factura['cargo'] * self::PORCENTAJE_CARGO / 100, 2);

            return $monto > self::TOLERANCIA ? [
                'factura_id' => (int) $factura['id'],
                'monto' => $monto,
            ] : null;
        }, $facturas)));
    }

    /**
     * @param array<int, array{id:int, cargo:float}> $facturas
     */
    public function prepararDistribucion(array $facturas, float $monto, array $facturasExcluidas): array
    {
        $distribucion = $this->distribuir($facturas);
        $montoCalculado = round(array_sum(array_column($distribucion, 'monto')), 2);
        if (abs($montoCalculado - round($monto, 2)) > 0.01) {
            throw ValidationException::withMessages([
                'aumento' => 'El aumento calculado no coincide con el 10% de los cargos de las facturas.',
            ]);
        }

        $facturasExcluidas = array_map('intval', $facturasExcluidas);

        return [
            'movimientos' => array_values(array_filter(
                $distribucion,
                fn (array $asignacion) => !in_array($asignacion['factura_id'], $facturasExcluidas, true)
            )),
            'exclusiones' => array_values(array_filter(
                $distribucion,
                fn (array $asignacion) => in_array($asignacion['factura_id'], $facturasExcluidas, true)
            )),
        ];
    }
}