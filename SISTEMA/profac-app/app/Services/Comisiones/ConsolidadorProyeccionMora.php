<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionMoraHistoricaDecision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ConsolidadorProyeccionMora
{
    public const VERSION_CONTRATO = 1;

    public function consolidar(
        array $proyeccionOficial,
        array $moraConExclusiones,
        string $periodo,
        ?int $asesorIdSeleccionado = null
    ): array {
        $this->validarEntradas($proyeccionOficial, $moraConExclusiones, $periodo);

        $corteHistorico = (string) data_get(
            $moraConExclusiones,
            'parametros.fecha_corte_historico'
        );
        $decisionHistorica = ModelComisionMoraHistoricaDecision::query()
            ->whereDate('fecha_corte_historico', $corteHistorico)
            ->orderByDesc('version')
            ->first();
        $historicas = collect($moraConExclusiones['detalle'])
            ->where('cartera', 'historica');

        if ($historicas->isNotEmpty() && !$decisionHistorica) {
            throw new RuntimeException(
                'La cartera histórica debe tener una decisión vigente antes de consolidar.'
            );
        }

        $incorporarHistorica = $decisionHistorica?->decision
            === ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR;
        $oficialPorUsuario = collect($proyeccionOficial['por_usuario'])
            ->keyBy(fn (array $fila) => (int) $fila['usuario_id']);
        $moraPorAsesor = collect($moraConExclusiones['detalle'])
            ->groupBy(fn (array $fila) => (int) $fila['asesor_id']);
        $saldosCuenta = app(CuentaCorrienteAsesor::class)->saldosActuales();
        $asesorIds = $asesorIdSeleccionado !== null
            ? collect([$asesorIdSeleccionado])
            : collect([
                ...$oficialPorUsuario->keys()->all(),
                ...$moraPorAsesor->keys()->all(),
                ...array_keys($saldosCuenta),
            ])->map(fn ($id) => (int) $id)->unique()->values();
        $usuarios = DB::table('users')
            ->whereIn('id', $asesorIds->filter(fn (int $id) => $id > 0))
            ->get(['id', 'name', 'estado_id'])
            ->keyBy('id');

        $porAsesor = $asesorIds
            ->map(function (int $asesorId) use (
                $oficialPorUsuario,
                $moraPorAsesor,
                $saldosCuenta,
                $usuarios,
                $incorporarHistorica
            ) {
                $oficial = $oficialPorUsuario->get($asesorId, []);
                $filasMora = $moraPorAsesor->get($asesorId, collect());
                $usuario = $usuarios->get($asesorId);
                $penalizacionHistoricaPotencial = $this->sumar(
                    $filasMora->where('cartera', 'historica'),
                    'penalizacion_autorizada'
                );
                $penalizacionHistoricaAutorizada = $incorporarHistorica
                    ? $penalizacionHistoricaPotencial
                    : 0.0;
                $penalizacionCorriente = $this->sumar(
                    $filasMora->where('cartera', 'corriente'),
                    'penalizacion_autorizada'
                );
                $penalizacionSinClasificar = $this->sumar(
                    $filasMora->where('cartera', 'sin_clasificar'),
                    'penalizacion_autorizada'
                );
                $penalizacionNueva = round(
                    $penalizacionHistoricaAutorizada
                    + $penalizacionCorriente
                    + $penalizacionSinClasificar,
                    2
                );

                if ($asesorId <= 0 && $penalizacionNueva > 0) {
                    throw new RuntimeException(
                        'Existen penalizaciones autorizadas sin asesor histórico identificado.'
                    );
                }

                $comisionBase = round((float) ($oficial['comision_base_oficial'] ?? 0), 4);
                if ($comisionBase < 0) {
                    throw new RuntimeException('La comisión base oficial no puede ser negativa.');
                }

                $saldoCuenta = round((float) ($saldosCuenta[$asesorId] ?? 0), 2);
                $deudaAnterior = max($saldoCuenta, 0);
                $creditoAnterior = max(-$saldoCuenta, 0);
                $creditoAplicado = min($creditoAnterior, $penalizacionNueva);
                $penalizacionDespuesCredito = round(
                    $penalizacionNueva - $creditoAplicado,
                    2
                );
                $totalPorDescontar = round($deudaAnterior + $penalizacionDespuesCredito, 2);
                $descuentoAplicado = round(min($comisionBase, $totalPorDescontar), 4);
                $comisionFinal = round($comisionBase - $descuentoAplicado, 4);
                $deudaSiguiente = round($totalPorDescontar - $descuentoAplicado, 2);
                $creditoSiguiente = round($creditoAnterior - $creditoAplicado, 2);
                $primeraMora = $filasMora->first();

                return [
                    'asesor_id' => $asesorId,
                    'asesor_nombre' => (string) (
                        $oficial['usuario']
                        ?? $primeraMora['asesor_nombre']
                        ?? $usuario?->name
                        ?? ($asesorId > 0 ? 'Usuario #' . $asesorId : 'Sin asesor registrado')
                    ),
                    'estado_asesor' => $primeraMora['estado_asesor']
                        ?? ($usuario
                            ? ((int) $usuario->estado_id === 1 ? 'activo' : 'inactivo')
                            : ($oficial['estado_usuario'] ?? 'no_encontrado')),
                    'roles' => $oficial['roles'] ?? [],
                    'comision_base_oficial' => $comisionBase,
                    'saldo_cuenta_anterior' => $saldoCuenta,
                    'deuda_anterior' => round($deudaAnterior, 2),
                    'credito_anterior' => round($creditoAnterior, 2),
                    'penalizacion_historica_potencial' => $penalizacionHistoricaPotencial,
                    'penalizacion_historica_autorizada' => $penalizacionHistoricaAutorizada,
                    'penalizacion_corriente' => $penalizacionCorriente,
                    'penalizacion_sin_clasificar' => $penalizacionSinClasificar,
                    'penalizacion_nueva_autorizada' => $penalizacionNueva,
                    'penalizacion_excluida' => $this->sumar(
                        $filasMora,
                        'penalizacion_excluida'
                    ),
                    'credito_aplicado_mora' => round($creditoAplicado, 2),
                    'penalizacion_despues_credito' => $penalizacionDespuesCredito,
                    'total_por_descontar' => $totalPorDescontar,
                    'descuento_aplicado' => $descuentoAplicado,
                    'comision_final' => $comisionFinal,
                    'deuda_siguiente' => $deudaSiguiente,
                    'credito_siguiente' => $creditoSiguiente,
                    'facturas_mora' => $filasMora->count(),
                    'facturas_excluidas' => $filasMora->where('excluida', true)->count(),
                    'requiere_revision' => $filasMora->contains('requiere_revision', true)
                        || $asesorId <= 0,
                ];
            })
            ->sortBy([
                ['asesor_nombre', 'asc'],
                ['asesor_id', 'asc'],
            ])
            ->values();

        return [
            'contrato_version' => self::VERSION_CONTRATO,
            'estado' => 'completo',
            'periodo' => $periodo,
            'fuente_comision' => 'proyeccion_oficial',
            'decision_historica' => $decisionHistorica ? [
                'id' => $decisionHistorica->id,
                'version' => $decisionHistorica->version,
                'decision' => $decisionHistorica->decision,
                'fecha_corte_historico' => $decisionHistorica
                    ->fecha_corte_historico
                    ->toDateString(),
            ] : null,
            'resumen' => [
                'asesores' => $porAsesor->count(),
                'comision_base_oficial' => $this->sumar($porAsesor, 'comision_base_oficial', 4),
                'deuda_anterior' => $this->sumar($porAsesor, 'deuda_anterior'),
                'credito_anterior' => $this->sumar($porAsesor, 'credito_anterior'),
                'penalizacion_nueva_autorizada' => $this->sumar(
                    $porAsesor,
                    'penalizacion_nueva_autorizada'
                ),
                'penalizacion_excluida' => $this->sumar(
                    $porAsesor,
                    'penalizacion_excluida'
                ),
                'credito_aplicado_mora' => $this->sumar(
                    $porAsesor,
                    'credito_aplicado_mora'
                ),
                'total_por_descontar' => $this->sumar($porAsesor, 'total_por_descontar'),
                'descuento_aplicado' => $this->sumar($porAsesor, 'descuento_aplicado', 4),
                'comision_final' => $this->sumar($porAsesor, 'comision_final', 4),
                'deuda_siguiente' => $this->sumar($porAsesor, 'deuda_siguiente'),
                'credito_siguiente' => $this->sumar($porAsesor, 'credito_siguiente'),
            ],
            'por_asesor' => $porAsesor->all(),
        ];
    }

    private function validarEntradas(
        array $proyeccionOficial,
        array $moraConExclusiones,
        string $periodo
    ): void {
        if (($proyeccionOficial['estado'] ?? null) !== 'completo'
            || ($proyeccionOficial['totales']['comision_base_oficial'] ?? null) === null) {
            throw new InvalidArgumentException(
                'La Proyección Oficial debe estar completa antes de consolidar.'
            );
        }
        if (!isset($moraConExclusiones['control_exclusiones'])) {
            throw new InvalidArgumentException(
                'La mora debe procesarse por el control de exclusiones antes de consolidar.'
            );
        }
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            throw new InvalidArgumentException('El período debe tener formato Y-m.');
        }
        if (substr((string) data_get($moraConExclusiones, 'parametros.fecha_corte'), 0, 7)
            !== $periodo) {
            throw new InvalidArgumentException(
                'El período debe coincidir con la fecha de corte de la mora.'
            );
        }
    }

    private function sumar(Collection $filas, string $campo, int $decimales = 2): float
    {
        return round(
            $filas->sum(fn ($fila) => (float) data_get($fila, $campo, 0)),
            $decimales
        );
    }
}
