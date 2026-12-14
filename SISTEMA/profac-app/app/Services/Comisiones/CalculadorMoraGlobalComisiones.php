<?php

namespace App\Services\Comisiones;

use App\Services\SaldoCobro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class CalculadorMoraGlobalComisiones
{
    public const VERSION_CONTRATO = 1;

    public function calcular(
        string $fechaCorte,
        float $porcentaje,
        string $fechaCorteHistorico,
        ?int $asesorId = null
    ): array {
        $corte = $this->fecha($fechaCorte, 'fecha de corte');
        $corteHistorico = $this->fecha($fechaCorteHistorico, 'fecha de corte histórico');

        if (!is_finite($porcentaje) || $porcentaje <= 0 || $porcentaje > 100) {
            throw new InvalidArgumentException('El porcentaje debe ser mayor que 0 y menor o igual que 100.');
        }

        $pendientes = app(SaldoCobro::class)
            ->pendientes()
            ->leftJoin('users as asesor_mora', 'asesor_mora.id', '=', 'f.vendedor')
            ->addSelect(
                'asesor_mora.name as asesor_nombre',
                'asesor_mora.estado_id as asesor_estado_id',
                'asesor_mora.rol_id as asesor_rol_id'
            )
            ->get();
        if ($asesorId !== null) {
            $pendientes = $pendientes
                ->where('asesor_id', $asesorId)
                ->values();
        }

        $sinVencimiento = $pendientes->filter(
            fn ($fila) => $this->fechaFactura($fila->fecha_vencimiento) === null
        );

        $vencidas = $pendientes
            ->filter(function ($fila) use ($corte) {
                $vencimiento = $this->fechaFactura($fila->fecha_vencimiento);

                return $vencimiento !== null && $vencimiento->lt($corte);
            })
            ->map(fn ($fila) => $this->detalleFactura(
                $fila,
                $corte,
                $corteHistorico,
                $porcentaje
            ))
            ->sortBy([
                ['asesor_nombre', 'asc'],
                ['cliente_nombre', 'asc'],
                ['fecha_vencimiento', 'asc'],
                ['factura_id', 'asc'],
            ])
            ->values();

        $porAsesor = $this->agruparPorAsesor($vencidas);
        $porCliente = $this->agruparPorCliente($vencidas);

        return [
            'contrato_version' => self::VERSION_CONTRATO,
            'modo' => 'lectura',
            'parametros' => [
                'fecha_corte' => $corte->toDateString(),
                'porcentaje' => round($porcentaje, 4),
                'fecha_corte_historico' => $corteHistorico->toDateString(),
                'asesor_id' => $asesorId,
            ],
            'resumen' => [
                'facturas_vencidas' => $vencidas->count(),
                'clientes' => $vencidas->pluck('cliente_id')->filter()->unique()->count(),
                'asesores' => $porAsesor->count(),
                'saldo_mora_total' => $this->sumar($vencidas, 'saldo'),
                'penalizacion_total' => $this->sumar($vencidas, 'penalizacion'),
                'historica' => $this->resumenCartera($vencidas, 'historica'),
                'corriente' => $this->resumenCartera($vencidas, 'corriente'),
                'sin_clasificar' => $this->resumenCartera($vencidas, 'sin_clasificar'),
                'asesores_activos' => $porAsesor->where('estado_asesor', 'activo')->count(),
                'asesores_inactivos' => $porAsesor->where('estado_asesor', 'inactivo')->count(),
                'asesores_no_encontrados' => $porAsesor->where('estado_asesor', 'no_encontrado')->count(),
            ],
            'incidencias' => [
                'sin_fecha_vencimiento' => $this->resumenIncidencia($sinVencimiento),
                'sin_fecha_emision' => $this->resumenIncidencia(
                    $vencidas->where('cartera', 'sin_clasificar')
                ),
                'sin_asesor' => $this->resumenIncidencia(
                    $vencidas->where('asesor_id', 0)
                ),
                'asesor_no_encontrado' => $this->resumenIncidencia(
                    $vencidas->where('estado_asesor', 'no_encontrado')
                ),
            ],
            'por_asesor' => $porAsesor->values()->all(),
            'por_cliente' => $porCliente->values()->all(),
            'detalle' => $vencidas->all(),
        ];
    }

    private function detalleFactura(
        object $fila,
        CarbonImmutable $corte,
        CarbonImmutable $corteHistorico,
        float $porcentaje
    ): array {
        $emision = $this->fechaFactura($fila->fecha_emision);
        $vencimiento = $this->fechaFactura($fila->fecha_vencimiento);
        $asesorId = (int) ($fila->asesor_id ?? 0);
        $asesorExiste = $fila->asesor_nombre !== null;
        $estadoAsesor = !$asesorExiste
            ? 'no_encontrado'
            : ((int) $fila->asesor_estado_id === 1 ? 'activo' : 'inactivo');
        $saldo = round((float) $fila->saldo, 2);

        return [
            'factura_id' => (int) $fila->id,
            'cai' => (string) ($fila->cai ?? ''),
            'numero_secuencia_cai' => $fila->numero_secuencia_cai !== null
                ? (int) $fila->numero_secuencia_cai
                : null,
            'cliente_id' => (int) ($fila->cliente_id ?? 0),
            'cliente_nombre' => (string) ($fila->nombre_cliente ?: ('Cliente #' . (int) $fila->cliente_id)),
            'asesor_id' => $asesorId,
            'asesor_nombre' => $asesorExiste
                ? (string) $fila->asesor_nombre
                : ($asesorId > 0 ? 'Usuario no encontrado #' . $asesorId : 'Sin asesor registrado'),
            'asesor_rol_id' => $fila->asesor_rol_id !== null ? (int) $fila->asesor_rol_id : null,
            'estado_asesor' => $estadoAsesor,
            'fecha_emision' => $emision?->toDateString(),
            'fecha_vencimiento' => $vencimiento->toDateString(),
            'dias_mora' => (int) $vencimiento->diffInDays($corte, false),
            'cartera' => $emision === null
                ? 'sin_clasificar'
                : ($emision->lt($corteHistorico) ? 'historica' : 'corriente'),
            'saldo' => $saldo,
            'porcentaje' => round($porcentaje, 4),
            'penalizacion' => round($saldo * ($porcentaje / 100), 2),
            'requiere_revision' => !$asesorExiste || $asesorId <= 0 || $emision === null,
        ];
    }

    private function agruparPorAsesor(Collection $detalle): Collection
    {
        return $detalle
            ->groupBy('asesor_id')
            ->map(function (Collection $facturas) {
                $primera = $facturas->first();

                return [
                    'asesor_id' => $primera['asesor_id'],
                    'asesor_nombre' => $primera['asesor_nombre'],
                    'asesor_rol_id' => $primera['asesor_rol_id'],
                    'estado_asesor' => $primera['estado_asesor'],
                    'facturas' => $facturas->count(),
                    'clientes' => $facturas->pluck('cliente_id')->filter()->unique()->count(),
                    'saldo_mora' => $this->sumar($facturas, 'saldo'),
                    'penalizacion' => $this->sumar($facturas, 'penalizacion'),
                    'requiere_revision' => $facturas->contains('requiere_revision', true),
                ];
            })
            ->sortBy([
                ['asesor_nombre', 'asc'],
                ['asesor_id', 'asc'],
            ]);
    }

    private function agruparPorCliente(Collection $detalle): Collection
    {
        return $detalle
            ->groupBy(fn (array $fila) => $fila['asesor_id'] . '|' . $fila['cliente_id'])
            ->map(function (Collection $facturas) {
                $primera = $facturas->first();

                return [
                    'asesor_id' => $primera['asesor_id'],
                    'asesor_nombre' => $primera['asesor_nombre'],
                    'estado_asesor' => $primera['estado_asesor'],
                    'cliente_id' => $primera['cliente_id'],
                    'cliente_nombre' => $primera['cliente_nombre'],
                    'facturas' => $facturas->count(),
                    'saldo_mora' => $this->sumar($facturas, 'saldo'),
                    'penalizacion' => $this->sumar($facturas, 'penalizacion'),
                    'requiere_revision' => $facturas->contains('requiere_revision', true),
                ];
            })
            ->sortBy([
                ['asesor_nombre', 'asc'],
                ['cliente_nombre', 'asc'],
                ['cliente_id', 'asc'],
            ]);
    }

    private function resumenCartera(Collection $detalle, string $cartera): array
    {
        $filas = $detalle->where('cartera', $cartera);

        return [
            'facturas' => $filas->count(),
            'saldo' => $this->sumar($filas, 'saldo'),
            'penalizacion' => $this->sumar($filas, 'penalizacion'),
        ];
    }

    private function resumenIncidencia(Collection $filas): array
    {
        return [
            'facturas' => $filas->count(),
            'saldo' => $this->sumar($filas, 'saldo'),
        ];
    }

    private function sumar(Collection $filas, string $campo): float
    {
        return round($filas->sum(fn ($fila) => (float) data_get($fila, $campo, 0)), 2);
    }

    private function fecha(string $valor, string $campo): CarbonImmutable
    {
        $fecha = $this->fechaFactura($valor);
        if ($fecha === null) {
            throw new InvalidArgumentException("La {$campo} debe tener formato Y-m-d y ser válida.");
        }

        return $fecha;
    }

    private function fechaFactura(?string $valor): ?CarbonImmutable
    {
        $fecha = substr(trim((string) $valor), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return null;
        }

        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
        if (!checkdate($mes, $dia, $anio)) {
            return null;
        }

        return CarbonImmutable::create($anio, $mes, $dia)->startOfDay();
    }
}
