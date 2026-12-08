<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionLiberacionHito;
use App\Models\Comisiones\ModelComisionProyeccionCierre;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GestorLiberacionGradualComision
{
    public function registrar(
        string $periodo,
        string $hito,
        int $usuarioId,
        string $observacion,
        array $metadata = []
    ): ModelComisionLiberacionHito {
        if (!in_array($hito, ModelComisionLiberacionHito::SECUENCIA, true)) {
            throw new InvalidArgumentException('El hito de liberación gradual no es válido.');
        }
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario que confirma el hito es requerido.');
        }
        if (trim($observacion) === '') {
            throw new InvalidArgumentException('La observación del hito es requerida.');
        }

        $periodoNormalizado = Carbon::createFromFormat('Y-m-d', $periodo)
            ->startOfMonth()
            ->toDateString();

        return DB::transaction(function () use (
            $periodoNormalizado,
            $hito,
            $usuarioId,
            $observacion,
            $metadata
        ) {
            $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');
            if (!$usuarioNombre) {
                throw new InvalidArgumentException(
                    'No se encontró el usuario que confirma el hito.'
                );
            }

            $registrados = ModelComisionLiberacionHito::query()
                ->whereDate('periodo', $periodoNormalizado)
                ->lockForUpdate()
                ->get()
                ->keyBy('hito');
            $existente = $registrados->get($hito);
            if ($existente) {
                if ((int) $existente->usuario_id === $usuarioId
                    && $existente->observacion === trim($observacion)
                    && ($existente->metadata ?? []) === $metadata) {
                    return $existente;
                }

                throw new RuntimeException(
                    'El hito ya fue confirmado y su evidencia es inmutable.'
                );
            }

            $posicion = array_search($hito, ModelComisionLiberacionHito::SECUENCIA, true);
            $requeridos = array_slice(ModelComisionLiberacionHito::SECUENCIA, 0, $posicion);
            $faltantes = array_values(array_filter(
                $requeridos,
                fn (string $requerido) => !$registrados->has($requerido)
            ));
            if ($faltantes) {
                throw new RuntimeException(
                    'Debe completar primero: ' . implode(', ', $faltantes) . '.'
                );
            }

            return ModelComisionLiberacionHito::create([
                'periodo' => $periodoNormalizado,
                'hito' => $hito,
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'observacion' => trim($observacion),
                'metadata' => $metadata ?: null,
            ]);
        }, 3);
    }

    public function estado(string $periodo): array
    {
        $periodoNormalizado = Carbon::createFromFormat('Y-m-d', $periodo)
            ->startOfMonth()
            ->toDateString();
        $registros = ModelComisionLiberacionHito::query()
            ->whereDate('periodo', $periodoNormalizado)
            ->orderBy('id')
            ->get()
            ->keyBy('hito');

        return [
            'periodo' => $periodoNormalizado,
            'primer_cierre_pendiente' => !ModelComisionProyeccionCierre::query()->exists(),
            'lista_para_primer_cierre' => collect(ModelComisionLiberacionHito::SECUENCIA)
                ->every(fn (string $hito) => $registros->has($hito)),
            'hitos' => collect(ModelComisionLiberacionHito::SECUENCIA)
                ->map(fn (string $hito) => [
                    'hito' => $hito,
                    'completado' => $registros->has($hito),
                    'usuario_nombre' => $registros->get($hito)?->usuario_nombre,
                    'observacion' => $registros->get($hito)?->observacion,
                    'created_at' => $registros->get($hito)?->created_at?->toDateTimeString(),
                ])
                ->values()
                ->all(),
        ];
    }

    public function exigirPrimerCierreControlado(string $periodo): void
    {
        if (ModelComisionProyeccionCierre::query()->exists()) {
            return;
        }

        $estado = $this->estado($periodo);
        if (!$estado['lista_para_primer_cierre']) {
            $faltantes = collect($estado['hitos'])
                ->where('completado', false)
                ->pluck('hito')
                ->implode(', ');

            throw new RuntimeException(
                'El primer cierre está bloqueado. Complete la liberación gradual: '
                . $faltantes . '.'
            );
        }
    }
}
