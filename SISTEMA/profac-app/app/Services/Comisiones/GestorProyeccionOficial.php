<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionDetalle;
use App\Models\Comisiones\ModelComisionProyeccionEstadoLog;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Support\Comisiones\ProyeccionOficial;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class GestorProyeccionOficial
{
    public function crearBorrador(
        string $fechaInicio,
        string $fechaFin,
        array $filas,
        array $excluidas,
        array $politicaAnteriorPorUsuario,
        array $filtros,
        int $usuarioId,
        ?string $observacion = null,
        array $estadosUsuario = []
    ): ModelComisionProyeccionPeriodo {
        $inicio = Carbon::parse($fechaInicio)->startOfDay();
        $fin = Carbon::parse($fechaFin)->startOfDay();

        if ($fin->lt($inicio)) {
            throw new InvalidArgumentException('La fecha final no puede ser anterior a la fecha inicial.');
        }

        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario creador es requerido.');
        }

        $oficial = ProyeccionOficial::consolidar(
            $filas,
            $politicaAnteriorPorUsuario,
            $estadosUsuario
        );

        if (($oficial['estado'] ?? null) !== 'completo'
            || ($oficial['totales']['comision_base_oficial'] ?? null) === null) {
            throw new InvalidArgumentException(
                'La Proyección Oficial requiere resolver Política Anterior antes de guardar el borrador.'
            );
        }

        $periodo = $inicio->copy()->startOfMonth()->toDateString();
        $snapshot = $this->normalizarSnapshot(
            $fechaInicio,
            $fechaFin,
            $filas,
            $excluidas,
            $politicaAnteriorPorUsuario,
            $filtros,
            $oficial
        );
        $hash = hash('sha256', json_encode(
            $snapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));

        return DB::transaction(function () use (
            $inicio,
            $fin,
            $periodo,
            $filas,
            $excluidas,
            $politicaAnteriorPorUsuario,
            $filtros,
            $usuarioId,
            $observacion,
            $oficial,
            $hash
        ) {
            $version = ((int) DB::table('comision_proyeccion_periodo')
                ->where('periodo', $periodo)
                ->lockForUpdate()
                ->max('version')) + 1;

            $totales = $oficial['totales'];
            $proyeccion = ModelComisionProyeccionPeriodo::create([
                'periodo' => $periodo,
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => $fin->toDateString(),
                'version' => $version,
                'estado' => ModelComisionProyeccionPeriodo::ESTADO_BORRADOR,
                'contrato_version' => $oficial['contrato_version'],
                'filtros' => $filtros,
                'resumen_oficial' => $oficial,
                'hash_snapshot' => $hash,
                'cantidad_usuarios' => count($oficial['por_usuario']),
                'cantidad_facturas' => collect($filas)
                    ->pluck('factura_id')
                    ->map(fn($id) => (int) $id)
                    ->filter(fn($id) => $id > 0)
                    ->unique()
                    ->count(),
                'cantidad_registros' => count($filas),
                'comision_escala_bruta' => $totales['comision_escala_bruta'],
                'retencion_pago_tardio' => $totales['retencion_pago_tardio'],
                'comision_escala_neta' => $totales['comision_escala_neta'],
                'comision_politica_anterior' => $totales['comision_politica_anterior'],
                'comision_base_oficial' => $totales['comision_base_oficial'],
                'usuario_creador' => $usuarioId,
                'observacion' => $observacion,
            ]);

            $this->guardarDetalles(
                $proyeccion,
                $filas,
                $excluidas,
                $politicaAnteriorPorUsuario,
                $oficial
            );

            $this->registrarEstado(
                $proyeccion,
                null,
                ModelComisionProyeccionPeriodo::ESTADO_BORRADOR,
                $usuarioId,
                $observacion
            );

            return $proyeccion->load(['detalles', 'estadosLog']);
        }, 3);
    }

    public function enviarRevision(
        int $proyeccionId,
        int $usuarioId,
        ?string $observacion = null
    ): ModelComisionProyeccionPeriodo {
        return $this->transicionar(
            $proyeccionId,
            ModelComisionProyeccionPeriodo::ESTADO_EN_REVISION,
            $usuarioId,
            $observacion
        );
    }

    public function marcarListaParaCierre(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionPeriodo {
        if (trim($observacion) === '') {
            throw new InvalidArgumentException('La observación es requerida para autorizar la versión.');
        }

        return $this->transicionar(
            $proyeccionId,
            ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE,
            $usuarioId,
            $observacion
        );
    }

    public function devolverABorrador(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionPeriodo {
        if (trim($observacion) === '') {
            throw new InvalidArgumentException('La observación es requerida para devolver a borrador.');
        }

        return $this->transicionar(
            $proyeccionId,
            ModelComisionProyeccionPeriodo::ESTADO_BORRADOR,
            $usuarioId,
            $observacion
        );
    }

    private function transicionar(
        int $proyeccionId,
        string $estadoNuevo,
        int $usuarioId,
        ?string $observacion
    ): ModelComisionProyeccionPeriodo {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario que realiza la transición es requerido.');
        }

        return DB::transaction(function () use (
            $proyeccionId,
            $estadoNuevo,
            $usuarioId,
            $observacion
        ) {
            $proyeccion = ModelComisionProyeccionPeriodo::query()
                ->lockForUpdate()
                ->findOrFail($proyeccionId);
            $estadoAnterior = $proyeccion->estado;

            $permitidas = [
                ModelComisionProyeccionPeriodo::ESTADO_BORRADOR => [
                    ModelComisionProyeccionPeriodo::ESTADO_EN_REVISION,
                ],
                ModelComisionProyeccionPeriodo::ESTADO_EN_REVISION => [
                    ModelComisionProyeccionPeriodo::ESTADO_BORRADOR,
                    ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE,
                ],
                ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE => [
                    ModelComisionProyeccionPeriodo::ESTADO_EN_REVISION,
                ],
            ];

            if (!in_array($estadoNuevo, $permitidas[$estadoAnterior] ?? [], true)) {
                throw new RuntimeException(
                    "No se permite cambiar la proyección de {$estadoAnterior} a {$estadoNuevo}."
                );
            }

            if ($estadoNuevo === ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE
                && Schema::hasTable('comision_proyeccion_snapshot_completo')
                && $proyeccion->snapshotCompleto()->exists()) {
                $verificacion = $proyeccion->ultimaVerificacion()->first();

                if (!$verificacion
                    || !$verificacion->vigente
                    || !hash_equals(
                        (string) $proyeccion->hash_snapshot,
                        (string) $verificacion->hash_snapshot_actual
                    )) {
                    throw new RuntimeException(
                        'La versión debe verificarse sin cambios antes de quedar lista para cierre.'
                    );
                }
            }

            $cambios = ['estado' => $estadoNuevo];
            if ($estadoNuevo === ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE) {
                $cambios['usuario_autorizador'] = $usuarioId;
                $cambios['fecha_autorizacion'] = now();
            } elseif ($estadoAnterior === ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE) {
                $cambios['usuario_autorizador'] = null;
                $cambios['fecha_autorizacion'] = null;
            }

            $proyeccion->update($cambios);
            $this->registrarEstado(
                $proyeccion,
                $estadoAnterior,
                $estadoNuevo,
                $usuarioId,
                $observacion
            );

            return $proyeccion->fresh(['detalles', 'estadosLog']);
        }, 3);
    }

    private function guardarDetalles(
        ModelComisionProyeccionPeriodo $proyeccion,
        array $filas,
        array $excluidas,
        array $politicaAnteriorPorUsuario,
        array $oficial
    ): void {
        $secuencia = 1;
        $detalles = [];

        foreach ($filas as $fila) {
            $detalles[] = $this->mapearDetalle(
                $proyeccion->id,
                $secuencia++,
                (array) $fila,
                ModelComisionProyeccionDetalle::FUENTE_ESCALA,
                ModelComisionProyeccionDetalle::INCLUIDA
            );
        }

        foreach ($excluidas as $fila) {
            $detalles[] = $this->mapearDetalle(
                $proyeccion->id,
                $secuencia++,
                (array) $fila,
                ModelComisionProyeccionDetalle::FUENTE_EXCLUSION_TECNICA,
                ModelComisionProyeccionDetalle::EXCLUIDA_TECNICA
            );
        }

        $usuarios = collect($oficial['por_usuario'])->keyBy('usuario_id');
        foreach ($politicaAnteriorPorUsuario as $usuarioId => $monto) {
            $usuarioId = (int) $usuarioId;
            $usuario = $usuarios->get($usuarioId, []);
            $fila = [
                'usuario_id' => $usuarioId,
                'usuario' => $usuario['usuario'] ?? ('Usuario #' . $usuarioId),
                'comision_bruta' => (float) $monto,
                'comision_proyectada' => (float) $monto,
                'fuente' => ModelComisionProyeccionDetalle::FUENTE_POLITICA_ANTERIOR,
            ];
            $detalles[] = $this->mapearDetalle(
                $proyeccion->id,
                $secuencia++,
                $fila,
                ModelComisionProyeccionDetalle::FUENTE_POLITICA_ANTERIOR,
                ModelComisionProyeccionDetalle::INCLUIDA
            );
        }

        foreach (array_chunk($detalles, 500) as $bloque) {
            ModelComisionProyeccionDetalle::insert($bloque);
        }
    }

    private function mapearDetalle(
        int $proyeccionId,
        int $secuencia,
        array $fila,
        string $fuente,
        string $estado
    ): array {
        $payloadJson = json_encode(
            $fila,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        $motivo = $fila['razon_no_comisionable']
            ?? $fila['motivo_exclusion']
            ?? null;

        return [
            'comision_proyeccion_periodo_id' => $proyeccionId,
            'secuencia' => $secuencia,
            'linea_uid' => hash('sha256', $fuente . '|' . $secuencia . '|' . $payloadJson),
            'tipo_fuente' => $fuente,
            'estado_inclusion' => $estado,
            'usuario_id' => ($fila['usuario_id'] ?? null) ?: null,
            'usuario_nombre' => $fila['usuario'] ?? null,
            'rol_id' => ($fila['rol_id'] ?? null) ?: null,
            'rol_nombre' => $fila['rol_nombre'] ?? null,
            'capacidad' => $fila['capacidad'] ?? null,
            'factura_id' => ($fila['factura_id'] ?? null) ?: null,
            'factura_referencia' => $fila['factura'] ?? null,
            'producto_id' => ($fila['producto_id'] ?? null) ?: null,
            'producto_nombre' => $fila['producto'] ?? null,
            'cliente_id' => ($fila['cliente_id'] ?? null) ?: null,
            'cliente_nombre' => $fila['cliente'] ?? null,
            'linea_key' => $fila['linea_key'] ?? null,
            'cantidad' => round((float) ($fila['cantidad'] ?? 0), 4),
            'base_comisionable' => round((float) ($fila['base_comisionable'] ?? 0), 4),
            'porcentaje_comision' => round((float) ($fila['porcentaje_promedio'] ?? 0), 4),
            'comision_bruta' => round((float) ($fila['comision_bruta'] ?? 0), 4),
            'retencion_pago_tardio' => round((float) ($fila['retencion_mora'] ?? 0), 4),
            'comision_neta' => round((float) ($fila['comision_proyectada'] ?? 0), 4),
            'motivo_exclusion' => $motivo,
            'payload_snapshot' => $payloadJson,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function registrarEstado(
        ModelComisionProyeccionPeriodo $proyeccion,
        ?string $estadoAnterior,
        string $estadoNuevo,
        int $usuarioId,
        ?string $observacion
    ): void {
        $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');

        if (!$usuarioNombre) {
            throw new InvalidArgumentException('No se encontró el usuario que ejecuta la operación.');
        }

        ModelComisionProyeccionEstadoLog::create([
            'comision_proyeccion_periodo_id' => $proyeccion->id,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'usuario_id' => $usuarioId,
            'usuario_nombre' => $usuarioNombre,
            'observacion' => $observacion,
        ]);
    }

    private function normalizarSnapshot(
        string $fechaInicio,
        string $fechaFin,
        array $filas,
        array $excluidas,
        array $politicaAnteriorPorUsuario,
        array $filtros,
        array $oficial
    ): array {
        return [
            'fecha_inicio' => Carbon::parse($fechaInicio)->toDateString(),
            'fecha_fin' => Carbon::parse($fechaFin)->toDateString(),
            'filtros' => $this->ordenarRecursivo($filtros),
            'filas' => $this->ordenarFilas($filas),
            'excluidas' => $this->ordenarFilas($excluidas),
            'politica_anterior' => $this->ordenarRecursivo($politicaAnteriorPorUsuario),
            'oficial' => $this->ordenarRecursivo($oficial),
        ];
    }

    private function ordenarFilas(array $filas): array
    {
        $normalizadas = array_map(
            fn($fila) => $this->ordenarRecursivo((array) $fila),
            $filas
        );

        usort($normalizadas, fn(array $a, array $b) => strcmp(
            json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ));

        return $normalizadas;
    }

    private function ordenarRecursivo(array $datos): array
    {
        foreach ($datos as &$valor) {
            if (is_array($valor)) {
                $valor = $this->ordenarRecursivo($valor);
            }
        }
        unset($valor);

        if (!array_is_list($datos)) {
            ksort($datos);
        }

        return $datos;
    }
}
