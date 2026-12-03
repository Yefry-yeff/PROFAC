<?php

namespace App\Services\Reportes;

class RetencionPendiente
{
    public static function falta(float $saldo, float $isv, bool $marcada, float $tolerancia = 0.10): bool
    {
        $saldo = round($saldo, 2);
        $isv = round($isv, 2);

        return $marcada || ($saldo > 0 && $isv > 0 && abs($saldo - $isv) <= $tolerancia);
    }
}
