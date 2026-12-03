<?php

namespace App\Support;

use App\Models\CreditoRevision;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RevisionOferta
{
    public static function excluirRetiradas(Builder $query, string $flujo, string $cotizacion, bool $incluirQuitadas = true): void
    {
        $query->whereNotExists(function (Builder $oferta) use ($flujo, $cotizacion, $incluirQuitadas) {
            $oferta->selectRaw('1')
                ->from('historico_flujo as oferta_retirada')
                ->whereColumn('oferta_retirada.flujo_id', $flujo)
                ->where('oferta_retirada.tipo_tramite_id', 2)
                ->where(function (Builder $ids) use ($cotizacion) {
                    $ids->whereColumn('oferta_retirada.tramite_id', $cotizacion)
                        ->orWhereExists(function (Builder $seccion) use ($cotizacion) {
                            $seccion->selectRaw('1')
                                ->from('expo_oferta_seccion as seccion_retirada')
                                ->whereColumn('seccion_retirada.flujo_id', 'oferta_retirada.flujo_id')
                                ->whereColumn('seccion_retirada.cotizacion_origen_id', 'oferta_retirada.tramite_id')
                                ->whereColumn('seccion_retirada.cotizacion_id', $cotizacion);
                        });
                })
                ->where(function (Builder $estado) use ($incluirQuitadas) {
                    $estado->where('oferta_retirada.observaciones', 'like', 'Anulado:%');
                    if ($incluirQuitadas) {
                        $estado->orWhere('oferta_retirada.observaciones', 'like', 'QuitadaGanadora:%');
                    }
                });
        });
    }

    public static function cerrar(int $flujoId, int $cotizacionId, string $motivo): void
    {
        $cotizaciones = DB::table('expo_oferta_seccion')
            ->where('flujo_id', $flujoId)
            ->where('cotizacion_origen_id', $cotizacionId)
            ->pluck('cotizacion_id')
            ->push($cotizacionId)
            ->all();

        DB::table('historico_flujo')
            ->where('flujo_id', $flujoId)
            ->whereIn('tipo_tramite_id', [9, 10, 11])
            ->whereIn('tramite_id', $cotizaciones)
            ->where('estado_id', 5)
            ->update([
                'estado_id' => 7,
                'observaciones' => 'Ciclo cerrado por oferta retirada: ' . $motivo,
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ]);

        $revisiones = CreditoRevision::where('flujo_id', $flujoId)
            ->whereIn('cotizacion_id', $cotizaciones)
            ->where('estado', CreditoRevision::PENDIENTE)
            ->lockForUpdate()
            ->get();

        foreach ($revisiones as $revision) {
            $revision->update([
                'estado' => CreditoRevision::CANCELADO,
                'observaciones' => 'Revisión cancelada por oferta retirada: ' . $motivo,
                'usuario_revision' => Auth::id(),
                'ip_revision' => request()->ip(),
            ]);
            $revision->registrarHistorial(
                'oferta_retirada',
                CreditoRevision::PENDIENTE,
                CreditoRevision::CANCELADO,
                'Revisión cancelada por oferta retirada: ' . $motivo
            );
        }
    }

    public static function verificarActiva(int $flujoId, int $cotizacionId, int $tipo): void
    {
        DB::table('flujo')->where('id', $flujoId)->lockForUpdate()->first();
        $revision = DB::table('historico_flujo as revision_activa')
            ->where('revision_activa.flujo_id', $flujoId)
            ->where('revision_activa.tramite_id', $cotizacionId)
            ->where('revision_activa.tipo_tramite_id', $tipo)
            ->where('revision_activa.estado_id', 5);
        self::excluirRetiradas($revision, 'revision_activa.flujo_id', 'revision_activa.tramite_id');

        if (!$revision->exists()) {
            throw new \RuntimeException('La revisión ya no está disponible. Recargue la bandeja.');
        }
    }
}
