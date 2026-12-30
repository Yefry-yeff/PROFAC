<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionMoraHistoricaDecision;
use App\Models\Comisiones\ModelComisionMoraHistoricaDecisionDetalle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GestorDecisionMoraHistorica
{
    public function registrar(
        string $fechaCorteCalculo,
        float $porcentaje,
        string $fechaCorteHistorico,
        string $decision,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraHistoricaDecision {
        $decisionesValidas = [
            ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR,
            ModelComisionMoraHistoricaDecision::DECISION_NO_INCORPORAR,
        ];

        if (!in_array($decision, $decisionesValidas, true)) {
            throw new InvalidArgumentException('La decisión histórica no es válida.');
        }
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario decisor es requerido.');
        }
        if (trim($motivo) === '') {
            throw new InvalidArgumentException('El motivo de la decisión histórica es requerido.');
        }

        $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');
        if (!$usuarioNombre) {
            throw new InvalidArgumentException('No se encontró el usuario que registra la decisión histórica.');
        }

        $calculo = app(CalculadorMoraGlobalComisiones::class)->calcular(
            $fechaCorteCalculo,
            $porcentaje,
            $fechaCorteHistorico
        );
        $detalleHistorico = collect($calculo['detalle'])
            ->where('cartera', 'historica')
            ->sortBy('factura_id')
            ->values()
            ->all();
        $resumenHistorico = $calculo['resumen']['historica'];
        $snapshot = [
            'parametros' => $calculo['parametros'],
            'decision' => $decision,
            'resumen_historico' => $resumenHistorico,
            'detalle_historico' => $detalleHistorico,
        ];
        $hash = hash('sha256', json_encode(
            $snapshot,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));

        return DB::transaction(function () use (
            $calculo,
            $detalleHistorico,
            $resumenHistorico,
            $decision,
            $usuarioId,
            $usuarioNombre,
            $motivo,
            $hash
        ) {
            $fechaCorteHistorico = $calculo['parametros']['fecha_corte_historico'];
            $periodo = substr($calculo['parametros']['fecha_corte'], 0, 7);
            $ultimaDelPeriodo = $this->consultaPeriodo(
                $periodo,
                $fechaCorteHistorico
            )
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();
            $ultimaDelCorte = ModelComisionMoraHistoricaDecision::query()
                ->whereDate('fecha_corte_historico', $fechaCorteHistorico)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            if ($ultimaDelPeriodo?->hash_snapshot === $hash) {
                throw new RuntimeException(
                    'Ya existe una versión idéntica de la decisión histórica.'
                );
            }

            $incorporar = $decision === ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR;
            $version = ($ultimaDelCorte?->version ?? 0) + 1;
            $asesores = collect($detalleHistorico)
                ->pluck('asesor_id')
                ->unique()
                ->count();

            $registro = ModelComisionMoraHistoricaDecision::create([
                'fecha_corte_calculo' => $calculo['parametros']['fecha_corte'],
                'fecha_corte_historico' => $fechaCorteHistorico,
                'porcentaje' => $calculo['parametros']['porcentaje'],
                'version' => $version,
                'decision' => $decision,
                'hash_snapshot' => $hash,
                'cantidad_facturas' => $resumenHistorico['facturas'],
                'cantidad_clientes' => collect($detalleHistorico)
                    ->pluck('cliente_id')
                    ->filter()
                    ->unique()
                    ->count(),
                'cantidad_asesores' => $asesores,
                'saldo_total' => $resumenHistorico['saldo'],
                'penalizacion_potencial' => $resumenHistorico['penalizacion'],
                'penalizacion_incorporada' => $incorporar
                    ? $resumenHistorico['penalizacion']
                    : 0,
                'usuario_decisor' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'motivo' => trim($motivo),
            ]);

            $ahora = now();
            $detalles = collect($detalleHistorico)
                ->values()
                ->map(fn (array $fila, int $indice) => [
                    'comision_mora_historica_decision_id' => $registro->id,
                    'secuencia' => $indice + 1,
                    'factura_id' => $fila['factura_id'],
                    'factura_referencia' => $fila['cai'] ?: null,
                    'cliente_id' => $fila['cliente_id'] ?: null,
                    'cliente_nombre' => $fila['cliente_nombre'],
                    'asesor_id' => $fila['asesor_id'] ?: null,
                    'asesor_nombre' => $fila['asesor_nombre'],
                    'estado_asesor' => $fila['estado_asesor'],
                    'fecha_emision' => $fila['fecha_emision'],
                    'fecha_vencimiento' => $fila['fecha_vencimiento'],
                    'dias_mora' => $fila['dias_mora'],
                    'saldo' => $fila['saldo'],
                    'porcentaje' => $fila['porcentaje'],
                    'penalizacion' => $fila['penalizacion'],
                    'incorporada' => $incorporar,
                    'requiere_revision' => $fila['requiere_revision'],
                    'payload_snapshot' => json_encode(
                        $fila,
                        JSON_THROW_ON_ERROR
                            | JSON_UNESCAPED_UNICODE
                            | JSON_UNESCAPED_SLASHES
                            | JSON_PRESERVE_ZERO_FRACTION
                    ),
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ])
                ->all();

            foreach (array_chunk($detalles, 500) as $bloque) {
                ModelComisionMoraHistoricaDecisionDetalle::insert($bloque);
            }

            return $registro->load('detalles');
        }, 3);
    }

    public function vigente(
        string $periodo,
        string $fechaCorteHistorico
    ): ?ModelComisionMoraHistoricaDecision
    {
        return $this->consultaPeriodo($periodo, $fechaCorteHistorico)
            ->orderByDesc('version')
            ->first();
    }

    private function consultaPeriodo(string $periodo, string $fechaCorteHistorico)
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            throw new InvalidArgumentException('El período debe tener formato Y-m.');
        }

        $inicio = CarbonImmutable::createFromFormat('!Y-m', $periodo);
        if (!$inicio || $inicio->format('Y-m') !== $periodo) {
            throw new InvalidArgumentException('El período no es válido.');
        }

        return ModelComisionMoraHistoricaDecision::query()
            ->whereBetween('fecha_corte_calculo', [
                $inicio->startOfMonth()->toDateString(),
                $inicio->endOfMonth()->toDateString(),
            ])
            ->whereDate('fecha_corte_historico', $fechaCorteHistorico);
    }
}
