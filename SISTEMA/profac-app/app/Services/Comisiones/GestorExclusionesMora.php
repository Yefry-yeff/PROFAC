<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionMoraExclusion;
use App\Models\Comisiones\ModelComisionMoraExclusionFactura;
use App\Models\Comisiones\ModelComisionMoraExclusionLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class GestorExclusionesMora
{
    public function crearFacturaGlobal(
        int $facturaId,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        return $this->crear(
            ModelComisionMoraExclusion::ALCANCE_GLOBAL,
            ModelComisionMoraExclusion::TIPO_FACTURA,
            $facturaId,
            null,
            null,
            false,
            $usuarioId,
            $motivo
        );
    }

    public function crearClienteGlobal(
        int $clienteId,
        bool $aplicaFacturasFuturas,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        return $this->crear(
            ModelComisionMoraExclusion::ALCANCE_GLOBAL,
            ModelComisionMoraExclusion::TIPO_CLIENTE,
            null,
            $clienteId,
            null,
            $aplicaFacturasFuturas,
            $usuarioId,
            $motivo
        );
    }

    public function crearFacturaPeriodo(
        int $facturaId,
        string $periodo,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        return $this->crear(
            ModelComisionMoraExclusion::ALCANCE_PERIODO,
            ModelComisionMoraExclusion::TIPO_FACTURA,
            $facturaId,
            null,
            $this->periodo($periodo),
            false,
            $usuarioId,
            $motivo
        );
    }

    public function crearClientePeriodo(
        int $clienteId,
        string $periodo,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        return $this->crear(
            ModelComisionMoraExclusion::ALCANCE_PERIODO,
            ModelComisionMoraExclusion::TIPO_CLIENTE,
            null,
            $clienteId,
            $this->periodo($periodo),
            false,
            $usuarioId,
            $motivo
        );
    }

    public function revocar(
        int $exclusionId,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        $usuarioNombre = $this->usuario($usuarioId);
        $this->motivo($motivo, 'revocación');

        return DB::transaction(function () use (
            $exclusionId,
            $usuarioId,
            $usuarioNombre,
            $motivo
        ) {
            $exclusion = ModelComisionMoraExclusion::query()
                ->lockForUpdate()
                ->findOrFail($exclusionId);

            if ($exclusion->estado !== ModelComisionMoraExclusion::ESTADO_ACTIVA) {
                throw new RuntimeException('La exclusión ya fue revocada.');
            }
            if ($exclusion->alcance === ModelComisionMoraExclusion::ALCANCE_PERIODO) {
                $this->asegurarPeriodoAbierto($exclusion->periodo->format('Y-m'));
            }

            $exclusion->update([
                'estado' => ModelComisionMoraExclusion::ESTADO_REVOCADA,
                'clave_activa' => null,
                'usuario_revocador' => $usuarioId,
                'usuario_revocador_nombre' => $usuarioNombre,
                'fecha_revocacion' => now(),
                'motivo_revocacion' => trim($motivo),
            ]);
            $this->registrarLog(
                $exclusion,
                ModelComisionMoraExclusionLog::EVENTO_REVOCACION,
                $usuarioId,
                $usuarioNombre,
                $motivo
            );

            return $exclusion->fresh(['facturasCongeladas', 'logs']);
        }, 3);
    }

    public function aplicar(array $calculo, string $periodo): array
    {
        $periodoFecha = $this->periodo($periodo);
        $fechaCorte = (string) data_get($calculo, 'parametros.fecha_corte');
        if (substr($fechaCorte, 0, 7) !== $periodo) {
            throw new InvalidArgumentException(
                'El período de exclusiones debe coincidir con el mes de la fecha de corte.'
            );
        }

        $exclusiones = ModelComisionMoraExclusion::query()
            ->where('estado', ModelComisionMoraExclusion::ESTADO_ACTIVA)
            ->where(function ($query) use ($periodoFecha) {
                $query->where('alcance', ModelComisionMoraExclusion::ALCANCE_GLOBAL)
                    ->orWhere(function ($periodoQuery) use ($periodoFecha) {
                        $periodoQuery
                            ->where('alcance', ModelComisionMoraExclusion::ALCANCE_PERIODO)
                            ->whereDate('periodo', $periodoFecha);
                    });
            })
            ->with('facturasCongeladas:id,comision_mora_exclusion_id,factura_id')
            ->get();

        [$porFactura, $porCliente] = $this->indicesAplicacion($exclusiones);
        $detalle = collect($calculo['detalle'] ?? [])
            ->map(function (array $fila) use ($porFactura, $porCliente) {
                $coincidencias = collect([
                    ...($porFactura[$fila['factura_id']] ?? []),
                    ...($porCliente[$fila['cliente_id']] ?? []),
                ])->unique('id')->values();
                $excluida = $coincidencias->isNotEmpty();
                $penalizacion = round((float) $fila['penalizacion'], 2);

                return [
                    ...$fila,
                    'excluida' => $excluida,
                    'exclusion_ids' => $coincidencias->pluck('id')->all(),
                    'exclusiones' => $coincidencias->all(),
                    'penalizacion_excluida' => $excluida ? $penalizacion : 0.0,
                    'penalizacion_autorizada' => $excluida ? 0.0 : $penalizacion,
                ];
            })
            ->values();

        $resultado = $calculo;
        $resultado['detalle'] = $detalle->all();
        $resultado['resumen']['facturas_excluidas'] = $detalle->where('excluida', true)->count();
        $resultado['resumen']['saldo_excluido'] = $this->sumar(
            $detalle->where('excluida', true),
            'saldo'
        );
        $resultado['resumen']['penalizacion_excluida'] = $this->sumar(
            $detalle,
            'penalizacion_excluida'
        );
        $resultado['resumen']['penalizacion_autorizada'] = $this->sumar(
            $detalle,
            'penalizacion_autorizada'
        );
        $resultado['por_asesor'] = $this->enriquecerAgrupados(
            collect($calculo['por_asesor'] ?? []),
            $detalle,
            fn (array $fila) => (string) $fila['asesor_id'],
            fn (array $fila) => (string) $fila['asesor_id']
        );
        $resultado['por_cliente'] = $this->enriquecerAgrupados(
            collect($calculo['por_cliente'] ?? []),
            $detalle,
            fn (array $fila) => $fila['asesor_id'] . '|' . $fila['cliente_id'],
            fn (array $fila) => $fila['asesor_id'] . '|' . $fila['cliente_id']
        );
        $resultado['control_exclusiones'] = [
            'periodo' => $periodoFecha,
            'exclusiones_activas_consideradas' => $exclusiones->count(),
            'exclusion_ids' => $exclusiones->pluck('id')->all(),
        ];

        return $resultado;
    }

    private function crear(
        string $alcance,
        string $tipo,
        ?int $facturaId,
        ?int $clienteId,
        ?string $periodo,
        bool $aplicaFacturasFuturas,
        int $usuarioId,
        string $motivo
    ): ModelComisionMoraExclusion {
        $usuarioNombre = $this->usuario($usuarioId);
        $this->motivo($motivo, 'exclusión');

        if ($alcance === ModelComisionMoraExclusion::ALCANCE_PERIODO) {
            $this->asegurarPeriodoAbierto(substr((string) $periodo, 0, 7));
        }

        if ($tipo === ModelComisionMoraExclusion::TIPO_FACTURA) {
            $factura = DB::table('factura')->where('id', $facturaId)->first(['id', 'cliente_id']);
            if (!$factura) {
                throw new InvalidArgumentException('No se encontró la factura que se desea excluir.');
            }
            $clienteId = (int) $factura->cliente_id;
            $aplicaFacturasFuturas = false;
        } elseif (!DB::table('cliente')->where('id', $clienteId)->exists()) {
            throw new InvalidArgumentException('No se encontró el cliente que se desea excluir.');
        }

        return DB::transaction(function () use (
            $alcance,
            $tipo,
            $facturaId,
            $clienteId,
            $periodo,
            $aplicaFacturasFuturas,
            $usuarioId,
            $usuarioNombre,
            $motivo
        ) {
            $duplicada = ModelComisionMoraExclusion::query()
                ->where('estado', ModelComisionMoraExclusion::ESTADO_ACTIVA)
                ->where('alcance', $alcance)
                ->where('tipo_objeto', $tipo)
                ->when(
                    $alcance === ModelComisionMoraExclusion::ALCANCE_PERIODO,
                    fn ($query) => $query->whereDate('periodo', $periodo),
                    fn ($query) => $query->whereNull('periodo')
                )
                ->when(
                    $tipo === ModelComisionMoraExclusion::TIPO_FACTURA,
                    fn ($query) => $query->where('factura_id', $facturaId),
                    fn ($query) => $query->where('cliente_id', $clienteId)
                )
                ->lockForUpdate()
                ->exists();

            if ($duplicada) {
                throw new RuntimeException('Ya existe una exclusión activa con el mismo alcance.');
            }

            $facturasCongeladas = $alcance === ModelComisionMoraExclusion::ALCANCE_GLOBAL
                && $tipo === ModelComisionMoraExclusion::TIPO_CLIENTE
                && !$aplicaFacturasFuturas
                    ? DB::table('factura')
                        ->where('cliente_id', $clienteId)
                        ->orderBy('id')
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all()
                    : [];
            $objetoId = $tipo === ModelComisionMoraExclusion::TIPO_FACTURA
                ? $facturaId
                : $clienteId;
            $claveActiva = implode('|', array_filter([
                $alcance,
                $tipo,
                $periodo,
                $objetoId,
            ], fn ($valor) => $valor !== null && $valor !== ''));

            $exclusion = ModelComisionMoraExclusion::create([
                'alcance' => $alcance,
                'tipo_objeto' => $tipo,
                'periodo' => $periodo,
                'factura_id' => $facturaId,
                'cliente_id' => $clienteId,
                'aplica_facturas_futuras' => $aplicaFacturasFuturas,
                'cantidad_facturas_congeladas' => count($facturasCongeladas),
                'estado' => ModelComisionMoraExclusion::ESTADO_ACTIVA,
                'clave_activa' => $claveActiva,
                'motivo' => trim($motivo),
                'usuario_creador' => $usuarioId,
                'usuario_creador_nombre' => $usuarioNombre,
            ]);

            $ahora = now();
            foreach (array_chunk($facturasCongeladas, 500) as $bloque) {
                ModelComisionMoraExclusionFactura::insert(array_map(
                    fn (int $id) => [
                        'comision_mora_exclusion_id' => $exclusion->id,
                        'factura_id' => $id,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ],
                    $bloque
                ));
            }

            $this->registrarLog(
                $exclusion,
                ModelComisionMoraExclusionLog::EVENTO_CREACION,
                $usuarioId,
                $usuarioNombre,
                $motivo
            );

            return $exclusion->load(['facturasCongeladas', 'logs']);
        }, 3);
    }

    private function indicesAplicacion(Collection $exclusiones): array
    {
        $porFactura = [];
        $porCliente = [];

        foreach ($exclusiones as $exclusion) {
            $referencia = [
                'id' => $exclusion->id,
                'alcance' => $exclusion->alcance,
                'tipo_objeto' => $exclusion->tipo_objeto,
                'motivo' => $exclusion->motivo,
            ];

            if ($exclusion->tipo_objeto === ModelComisionMoraExclusion::TIPO_FACTURA) {
                $porFactura[$exclusion->factura_id][] = $referencia;
            } elseif ($exclusion->alcance === ModelComisionMoraExclusion::ALCANCE_GLOBAL
                && !$exclusion->aplica_facturas_futuras) {
                foreach ($exclusion->facturasCongeladas as $factura) {
                    $porFactura[$factura->factura_id][] = $referencia;
                }
            } else {
                $porCliente[$exclusion->cliente_id][] = $referencia;
            }
        }

        return [$porFactura, $porCliente];
    }

    private function enriquecerAgrupados(
        Collection $agrupados,
        Collection $detalle,
        callable $claveAgrupado,
        callable $claveDetalle
    ): array {
        $detallePorClave = $detalle->groupBy($claveDetalle);

        return $agrupados->map(function (array $fila) use ($detallePorClave, $claveAgrupado) {
            $facturas = $detallePorClave->get($claveAgrupado($fila), collect());

            return [
                ...$fila,
                'facturas_excluidas' => $facturas->where('excluida', true)->count(),
                'penalizacion_excluida' => $this->sumar($facturas, 'penalizacion_excluida'),
                'penalizacion_autorizada' => $this->sumar($facturas, 'penalizacion_autorizada'),
            ];
        })->values()->all();
    }

    private function registrarLog(
        ModelComisionMoraExclusion $exclusion,
        string $evento,
        int $usuarioId,
        string $usuarioNombre,
        string $motivo
    ): void {
        ModelComisionMoraExclusionLog::create([
            'comision_mora_exclusion_id' => $exclusion->id,
            'evento' => $evento,
            'usuario_id' => $usuarioId,
            'usuario_nombre' => $usuarioNombre,
            'motivo' => trim($motivo),
            'payload' => $exclusion->fresh()->toArray(),
        ]);
    }

    private function asegurarPeriodoAbierto(string $periodo): void
    {
        if (Schema::hasTable('comision_proyeccion_periodo')
            && DB::table('comision_proyeccion_periodo')
                ->whereDate('periodo', $this->periodo($periodo))
                ->where('estado', 'cerrada')
                ->exists()) {
            throw new RuntimeException('No se permiten cambios de exclusión sobre un período cerrado.');
        }
    }

    private function periodo(string $periodo): string
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            throw new InvalidArgumentException('El período debe tener formato Y-m.');
        }

        [$anio, $mes] = array_map('intval', explode('-', $periodo));
        if (!checkdate($mes, 1, $anio)) {
            throw new InvalidArgumentException('El período no es válido.');
        }

        return CarbonImmutable::create($anio, $mes, 1)->toDateString();
    }

    private function usuario(int $usuarioId): string
    {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario es requerido.');
        }

        $nombre = DB::table('users')->where('id', $usuarioId)->value('name');
        if (!$nombre) {
            throw new InvalidArgumentException('No se encontró el usuario que ejecuta la exclusión.');
        }

        return (string) $nombre;
    }

    private function motivo(string $motivo, string $operacion): void
    {
        if (trim($motivo) === '') {
            throw new InvalidArgumentException("El motivo de la {$operacion} es requerido.");
        }
    }

    private function sumar(Collection $filas, string $campo): float
    {
        return round($filas->sum(fn ($fila) => (float) data_get($fila, $campo, 0)), 2);
    }
}
