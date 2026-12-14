<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Models\Comisiones\ModelComisionProyeccionVerificacion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class DetectorCambiosProyeccionOficial
{
    public function verificar(
        int $proyeccionId,
        array $preparadoActual,
        int $usuarioId
    ): ModelComisionProyeccionVerificacion {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario que verifica la versión es requerido.');
        }

        return DB::transaction(function () use ($proyeccionId, $preparadoActual, $usuarioId) {
            $proyeccion = ModelComisionProyeccionPeriodo::query()
                ->with('snapshotCompleto')
                ->lockForUpdate()
                ->findOrFail($proyeccionId);
            $snapshot = $proyeccion->snapshotCompleto;

            if (!$snapshot) {
                throw new RuntimeException(
                    'La versión no contiene un snapshot completo y no puede verificarse.'
                );
            }

            $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');
            if (!$usuarioNombre) {
                throw new InvalidArgumentException('No se encontró el usuario que verifica la versión.');
            }

            $huellasOficiales = $snapshot->huellas_componentes ?? [];
            $huellasActuales = $preparadoActual['huellas_componentes'] ?? [];
            $componentes = collect(array_unique([
                ...array_keys($huellasOficiales),
                ...array_keys($huellasActuales),
            ]))
                ->filter(fn (string $componente) => ($huellasOficiales[$componente] ?? null)
                    !== ($huellasActuales[$componente] ?? null))
                ->values()
                ->all();
            $hashActual = (string) ($preparadoActual['hash_snapshot'] ?? '');
            $vigente = $hashActual !== ''
                && hash_equals((string) $proyeccion->hash_snapshot, $hashActual);

            if ($vigente) {
                $componentes = [];
            } elseif (empty($componentes)) {
                $componentes = ['snapshot_completo'];
            }

            return ModelComisionProyeccionVerificacion::create([
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'hash_snapshot_oficial' => $proyeccion->hash_snapshot,
                'hash_snapshot_actual' => $hashActual,
                'vigente' => $vigente,
                'componentes_cambiados' => $componentes,
                'huellas_actuales' => $huellasActuales,
                'resumen_actual' => [
                    'proyeccion' => $preparadoActual['oficial']['totales'] ?? [],
                    'consolidado' => $preparadoActual['consolidado']['resumen'] ?? [],
                ],
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
            ]);
        }, 3);
    }
}
