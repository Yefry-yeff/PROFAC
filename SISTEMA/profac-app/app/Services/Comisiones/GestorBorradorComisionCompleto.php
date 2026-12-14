<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionAsesorResumen;
use App\Models\Comisiones\ModelComisionProyeccionMoraDetalle;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Models\Comisiones\ModelComisionProyeccionSnapshotCompleto;
use App\Support\Comisiones\ProyeccionOficial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GestorBorradorComisionCompleto
{
    public function crear(
        string $fechaInicio,
        string $fechaFin,
        array $filas,
        array $excluidasTecnicas,
        array $politicaAnteriorPorUsuario,
        array $filtros,
        array $moraConExclusiones,
        int $usuarioId,
        ?string $observacion = null,
        array $estadosUsuario = []
    ): ModelComisionProyeccionPeriodo {
        $preparado = $this->preparar(
            $fechaInicio,
            $fechaFin,
            $filas,
            $excluidasTecnicas,
            $politicaAnteriorPorUsuario,
            $filtros,
            $moraConExclusiones,
            $estadosUsuario
        );
        $consolidado = $preparado['consolidado'];
        $hash = $preparado['hash_snapshot'];
        $huellas = $preparado['huellas_componentes'];
        $periodoFecha = $preparado['periodo_fecha'];
        $asesorId = (int) ($filtros['usuario_id'] ?? 0);

        if ($asesorId <= 0) {
            throw new InvalidArgumentException(
                'La comisión preliminar debe guardarse para una persona específica.'
            );
        }

        return DB::transaction(function () use (
            $fechaInicio,
            $fechaFin,
            $filas,
            $excluidasTecnicas,
            $politicaAnteriorPorUsuario,
            $filtros,
            $moraConExclusiones,
            $usuarioId,
            $observacion,
            $estadosUsuario,
            $consolidado,
            $hash,
            $huellas,
            $periodoFecha,
            $asesorId
        ) {
            $versionesActivas = ModelComisionProyeccionPeriodo::query()
                ->where('es_version_activa', true)
                ->where('asesor_id', $asesorId)
                ->whereDate('fecha_inicio', '<=', $fechaFin)
                ->whereDate('fecha_fin', '>=', $fechaInicio)
                ->lockForUpdate()
                ->get();

            $otroRango = $versionesActivas->first(fn ($version) => (
                $version->fecha_inicio->toDateString() !== $fechaInicio
                || $version->fecha_fin->toDateString() !== $fechaFin
            ));
            if ($otroRango) {
                throw new RuntimeException(
                    'La persona ya tiene una comisión preliminar o cerrada en un rango solapado.'
                );
            }
            if ($versionesActivas->contains(
                'estado',
                ModelComisionProyeccionPeriodo::ESTADO_CERRADA
            )) {
                throw new RuntimeException(
                    'La comisión de esta persona y rango ya fue cerrada.'
                );
            }

            $existente = ModelComisionProyeccionSnapshotCompleto::query()
                ->whereDate('periodo', $periodoFecha)
                ->where('hash_snapshot_completo', $hash)
                ->first();

            if (
                $existente
                && $existente->proyeccion->es_version_activa
                && $existente->proyeccion->estado
                    === ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR
                && !$existente->proyeccion->cierre()->exists()
            ) {
                $this->asegurarReservas($existente->proyeccion, $asesorId);

                return $existente->proyeccion->load($this->relaciones());
            }

            $proyeccion = app(GestorProyeccionOficial::class)->crearBorrador(
                $fechaInicio,
                $fechaFin,
                $filas,
                $excluidasTecnicas,
                $politicaAnteriorPorUsuario,
                $filtros,
                $usuarioId,
                $observacion,
                $estadosUsuario
            );
            $proyeccion->update(['hash_snapshot' => $hash]);

            $this->guardarCabecera(
                $proyeccion,
                $periodoFecha,
                $moraConExclusiones,
                $consolidado,
                $hash,
                $huellas
            );
            $this->guardarMora($proyeccion, $moraConExclusiones['detalle'] ?? []);
            $this->guardarAsesores($proyeccion, $consolidado['por_asesor'] ?? []);
            $versionAnterior = $versionesActivas->sortByDesc('version')->first();
            if ($versionAnterior && (int) $versionAnterior->id !== (int) $proyeccion->id) {
                $versionAnterior->update(['es_version_activa' => false]);
                DB::table('comision_proyeccion_reserva')
                    ->where('comision_proyeccion_periodo_id', $versionAnterior->id)
                    ->where('activa', true)
                    ->update([
                        'activa' => false,
                        'clave_activa' => null,
                        'updated_at' => now(),
                    ]);
                $proyeccion->update(['version_anterior_id' => $versionAnterior->id]);
            }
            $this->asegurarReservas($proyeccion, $asesorId);

            return $proyeccion->fresh($this->relaciones());
        }, 3);
    }

    private function asegurarReservas(
        ModelComisionProyeccionPeriodo $proyeccion,
        int $asesorId
    ): void {
        $detalles = $proyeccion->detalles()
            ->where('usuario_id', $asesorId)
            ->whereNotNull('factura_id')
            ->get(['factura_id', 'rol_id', 'capacidad']);
        $ahora = now();

        foreach ($detalles->unique(fn ($detalle) => implode('|', [
            $detalle->factura_id,
            (int) ($detalle->rol_id ?? 0),
            (string) ($detalle->capacidad ?? ''),
        ])) as $detalle) {
            $clave = hash('sha256', implode('|', [
                $asesorId,
                (int) $detalle->factura_id,
                (int) ($detalle->rol_id ?? 0),
                (string) ($detalle->capacidad ?? ''),
            ]));
            $conflicto = DB::table('comision_proyeccion_reserva')
                ->where('clave_activa', $clave)
                ->where('comision_proyeccion_periodo_id', '!=', $proyeccion->id)
                ->exists();
            if ($conflicto) {
                throw new RuntimeException(
                    "La factura {$detalle->factura_id} ya está reservada para esta persona y participación."
                );
            }

            DB::table('comision_proyeccion_reserva')->updateOrInsert(
                [
                    'comision_proyeccion_periodo_id' => $proyeccion->id,
                    'clave_participacion' => $clave,
                ],
                [
                    'asesor_id' => $asesorId,
                    'factura_id' => (int) $detalle->factura_id,
                    'rol_id' => (int) ($detalle->rol_id ?? 0),
                    'capacidad' => (string) ($detalle->capacidad ?? ''),
                    'fecha_inicio' => $proyeccion->fecha_inicio->toDateString(),
                    'fecha_fin' => $proyeccion->fecha_fin->toDateString(),
                    'clave_activa' => $clave,
                    'activa' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]
            );
        }
    }

    public function preparar(
        string $fechaInicio,
        string $fechaFin,
        array $filas,
        array $excluidasTecnicas,
        array $politicaAnteriorPorUsuario,
        array $filtros,
        array $moraConExclusiones,
        array $estadosUsuario = []
    ): array {
        $inicio = CarbonImmutable::parse($fechaInicio)->startOfDay();
        $fin = CarbonImmutable::parse($fechaFin)->startOfDay();
        $periodo = $inicio->format('Y-m');

        if ($fin->lt($inicio) || $fin->format('Y-m') !== $periodo) {
            throw new InvalidArgumentException(
                'El borrador oficial debe corresponder a un único período mensual.'
            );
        }

        $oficial = ProyeccionOficial::consolidar(
            $filas,
            $politicaAnteriorPorUsuario,
            $estadosUsuario
        );
        $consolidado = app(ConsolidadorProyeccionMora::class)->consolidar(
            $oficial,
            $moraConExclusiones,
            $periodo,
            ($asesorId = (int) ($filtros['usuario_id'] ?? 0)) > 0
                ? $asesorId
                : null
        );
        $snapshot = $this->normalizar([
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'filtros' => $filtros,
            'filas' => $filas,
            'excluidas_tecnicas' => $excluidasTecnicas,
            'politica_anterior_por_usuario' => $politicaAnteriorPorUsuario,
            'estados_usuario' => $estadosUsuario,
            'proyeccion_oficial' => $oficial,
            'mora_con_exclusiones' => $moraConExclusiones,
            'consolidado' => $consolidado,
        ]);
        $hash = hash('sha256', json_encode(
            $snapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));

        return [
            'periodo_fecha' => $inicio->startOfMonth()->toDateString(),
            'oficial' => $oficial,
            'consolidado' => $consolidado,
            'hash_snapshot' => $hash,
            'huellas_componentes' => $this->huellasComponentes(
                $filas,
                $excluidasTecnicas,
                $politicaAnteriorPorUsuario,
                $estadosUsuario,
                $oficial,
                $moraConExclusiones,
                $consolidado
            ),
        ];
    }

    private function guardarCabecera(
        ModelComisionProyeccionPeriodo $proyeccion,
        string $periodo,
        array $mora,
        array $consolidado,
        string $hash,
        array $huellas
    ): void {
        $resumenMora = $mora['resumen'] ?? [];
        $resumenConsolidado = $consolidado['resumen'] ?? [];

        ModelComisionProyeccionSnapshotCompleto::create([
            'comision_proyeccion_periodo_id' => $proyeccion->id,
            'periodo' => $periodo,
            'contrato_mora_version' => (int) ($mora['contrato_version'] ?? 0),
            'contrato_consolidado_version' => (int) ($consolidado['contrato_version'] ?? 0),
            'hash_snapshot_completo' => $hash,
            'parametros_mora' => $mora['parametros'] ?? [],
            'resumen_mora' => $resumenMora,
            'incidencias_mora' => $mora['incidencias'] ?? [],
            'control_exclusiones' => $mora['control_exclusiones'] ?? [],
            'decision_historica' => $consolidado['decision_historica'] ?? null,
            'huellas_componentes' => $huellas,
            'resumen_consolidado' => $resumenConsolidado,
            'cantidad_facturas_mora' => (int) ($resumenMora['facturas_vencidas'] ?? 0),
            'cantidad_exclusiones' => count($mora['control_exclusiones']['exclusion_ids'] ?? []),
            'cantidad_asesores' => (int) ($resumenConsolidado['asesores'] ?? 0),
            'saldo_mora_total' => (float) ($resumenMora['saldo_mora_total'] ?? 0),
            'penalizacion_total' => (float) ($resumenMora['penalizacion_total'] ?? 0),
            'penalizacion_autorizada' => (float) ($resumenMora['penalizacion_autorizada'] ?? 0),
            'penalizacion_excluida' => (float) ($resumenMora['penalizacion_excluida'] ?? 0),
            'comision_final' => (float) ($resumenConsolidado['comision_final'] ?? 0),
            'deuda_siguiente' => (float) ($resumenConsolidado['deuda_siguiente'] ?? 0),
            'credito_siguiente' => (float) ($resumenConsolidado['credito_siguiente'] ?? 0),
        ]);
    }

    private function guardarMora(
        ModelComisionProyeccionPeriodo $proyeccion,
        array $detalle
    ): void {
        $ahora = now();
        $filas = [];

        foreach (array_values($detalle) as $indice => $fila) {
            $fila = (array) $fila;
            $filas[] = [
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'secuencia' => $indice + 1,
                'factura_id' => (int) ($fila['factura_id'] ?? 0),
                'factura_referencia' => $fila['cai'] ?? null,
                'cliente_id' => ($fila['cliente_id'] ?? null) ?: null,
                'cliente_nombre' => $fila['cliente_nombre'] ?? null,
                'asesor_id' => ($fila['asesor_id'] ?? null) ?: null,
                'asesor_nombre' => $fila['asesor_nombre'] ?? null,
                'estado_asesor' => (string) ($fila['estado_asesor'] ?? 'no_encontrado'),
                'fecha_emision' => $fila['fecha_emision'] ?? null,
                'fecha_vencimiento' => $fila['fecha_vencimiento'],
                'dias_mora' => (int) ($fila['dias_mora'] ?? 0),
                'cartera' => (string) ($fila['cartera'] ?? 'sin_clasificar'),
                'saldo' => round((float) ($fila['saldo'] ?? 0), 2),
                'porcentaje' => round((float) ($fila['porcentaje'] ?? 0), 4),
                'penalizacion' => round((float) ($fila['penalizacion'] ?? 0), 2),
                'excluida' => (bool) ($fila['excluida'] ?? false),
                'exclusion_ids' => json_encode(array_values($fila['exclusion_ids'] ?? [])),
                'penalizacion_excluida' => round(
                    (float) ($fila['penalizacion_excluida'] ?? 0),
                    2
                ),
                'penalizacion_autorizada' => round(
                    (float) ($fila['penalizacion_autorizada'] ?? 0),
                    2
                ),
                'requiere_revision' => (bool) ($fila['requiere_revision'] ?? false),
                'payload_snapshot' => json_encode(
                    $fila,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        foreach (array_chunk($filas, 500) as $bloque) {
            ModelComisionProyeccionMoraDetalle::insert($bloque);
        }
    }

    private function guardarAsesores(
        ModelComisionProyeccionPeriodo $proyeccion,
        array $asesores
    ): void {
        $ahora = now();
        $filas = array_map(function ($fila) use ($proyeccion, $ahora) {
            $fila = (array) $fila;

            return [
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'asesor_id' => (int) $fila['asesor_id'],
                'asesor_nombre' => (string) $fila['asesor_nombre'],
                'estado_asesor' => (string) $fila['estado_asesor'],
                'roles' => json_encode(
                    $fila['roles'] ?? [],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'comision_base_oficial' => round((float) $fila['comision_base_oficial'], 4),
                'saldo_cuenta_anterior' => round((float) $fila['saldo_cuenta_anterior'], 2),
                'deuda_anterior' => round((float) $fila['deuda_anterior'], 2),
                'credito_anterior' => round((float) $fila['credito_anterior'], 2),
                'penalizacion_historica_potencial' => round(
                    (float) $fila['penalizacion_historica_potencial'],
                    2
                ),
                'penalizacion_historica_autorizada' => round(
                    (float) $fila['penalizacion_historica_autorizada'],
                    2
                ),
                'penalizacion_corriente' => round((float) $fila['penalizacion_corriente'], 2),
                'penalizacion_sin_clasificar' => round(
                    (float) $fila['penalizacion_sin_clasificar'],
                    2
                ),
                'penalizacion_nueva_autorizada' => round(
                    (float) $fila['penalizacion_nueva_autorizada'],
                    2
                ),
                'penalizacion_excluida' => round((float) $fila['penalizacion_excluida'], 2),
                'credito_aplicado_mora' => round((float) $fila['credito_aplicado_mora'], 2),
                'penalizacion_despues_credito' => round(
                    (float) $fila['penalizacion_despues_credito'],
                    2
                ),
                'total_por_descontar' => round((float) $fila['total_por_descontar'], 2),
                'descuento_aplicado' => round((float) $fila['descuento_aplicado'], 4),
                'comision_final' => round((float) $fila['comision_final'], 4),
                'deuda_siguiente' => round((float) $fila['deuda_siguiente'], 2),
                'credito_siguiente' => round((float) $fila['credito_siguiente'], 2),
                'facturas_mora' => (int) $fila['facturas_mora'],
                'facturas_excluidas' => (int) $fila['facturas_excluidas'],
                'requiere_revision' => (bool) $fila['requiere_revision'],
                'payload_snapshot' => json_encode(
                    $fila,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }, array_values($asesores));

        foreach (array_chunk($filas, 500) as $bloque) {
            ModelComisionProyeccionAsesorResumen::insert($bloque);
        }
    }

    private function relaciones(): array
    {
        return [
            'detalles',
            'estadosLog',
            'snapshotCompleto',
            'moraDetalles',
            'asesoresResumen',
            'ultimaVerificacion',
        ];
    }

    private function huellasComponentes(
        array $filas,
        array $excluidasTecnicas,
        array $politicaAnteriorPorUsuario,
        array $estadosUsuario,
        array $oficial,
        array $mora,
        array $consolidado
    ): array {
        $detalleMora = collect($mora['detalle'] ?? []);
        $moraBase = $detalleMora->map(fn (array $fila) => collect($fila)->except([
            'excluida',
            'exclusion_ids',
            'exclusiones',
            'penalizacion_excluida',
            'penalizacion_autorizada',
        ])->all())->all();
        $exclusiones = $detalleMora->map(fn (array $fila) => [
            'factura_id' => (int) ($fila['factura_id'] ?? 0),
            'excluida' => (bool) ($fila['excluida'] ?? false),
            'exclusion_ids' => $fila['exclusion_ids'] ?? [],
            'penalizacion_excluida' => (float) ($fila['penalizacion_excluida'] ?? 0),
            'penalizacion_autorizada' => (float) ($fila['penalizacion_autorizada'] ?? 0),
        ])->all();
        $cuenta = collect($consolidado['por_asesor'] ?? [])->map(fn (array $fila) => [
            'asesor_id' => (int) $fila['asesor_id'],
            'saldo_cuenta_anterior' => (float) $fila['saldo_cuenta_anterior'],
            'deuda_anterior' => (float) $fila['deuda_anterior'],
            'credito_anterior' => (float) $fila['credito_anterior'],
        ])->all();

        return [
            'proyeccion' => $this->huella([
                $filas,
                $excluidasTecnicas,
                $politicaAnteriorPorUsuario,
                $estadosUsuario,
                $oficial,
            ]),
            'mora' => $this->huella([
                $mora['parametros'] ?? [],
                $mora['incidencias'] ?? [],
                $moraBase,
            ]),
            'exclusiones' => $this->huella([
                $mora['control_exclusiones'] ?? [],
                $exclusiones,
            ]),
            'cuenta_corriente' => $this->huella($cuenta),
            'decision_historica' => $this->huella(
                $consolidado['decision_historica'] ?? []
            ),
            'consolidado' => $this->huella($consolidado),
        ];
    }

    private function huella(array $datos): string
    {
        return hash('sha256', json_encode(
            $this->normalizar($datos),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));
    }

    private function normalizar(mixed $valor): mixed
    {
        if (!is_array($valor)) {
            return $valor;
        }

        $normalizado = array_map(fn ($item) => $this->normalizar($item), $valor);

        if (array_is_list($normalizado)) {
            usort($normalizado, fn ($a, $b) => strcmp(
                json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ));

            return $normalizado;
        }

        ksort($normalizado);

        return $normalizado;
    }
}
