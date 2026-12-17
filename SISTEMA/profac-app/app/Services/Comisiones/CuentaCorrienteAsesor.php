<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionAsesorDeudaMovimiento;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class CuentaCorrienteAsesor
{
    public function registrarPenalizacion(
        int $asesorId,
        string $periodo,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionAsesorDeudaMovimiento {
        return $this->registrar(
            $asesorId,
            $periodo,
            ModelComisionAsesorDeudaMovimiento::TIPO_PENALIZACION,
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        );
    }

    public function registrarPenalizacionMoraAplicada(
        int $asesorId,
        string $periodo,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionAsesorDeudaMovimiento {
        return $this->registrar(
            $asesorId,
            $periodo,
            ModelComisionAsesorDeudaMovimiento::TIPO_PENALIZACION_MORA_APLICADA,
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        );
    }

    public function registrarDescuentoAplicado(
        int $asesorId,
        string $periodo,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionAsesorDeudaMovimiento {
        return $this->registrarPenalizacionMoraAplicada(
            $asesorId,
            $periodo,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        );
    }

    public function registrarPagoAdministrativo(
        int $asesorId,
        string $periodo,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionAsesorDeudaMovimiento {
        return $this->registrar(
            $asesorId,
            $periodo,
            ModelComisionAsesorDeudaMovimiento::TIPO_PAGO_ADMINISTRATIVO,
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        );
    }

    public function registrarAjuste(
        int $asesorId,
        string $periodo,
        string $naturaleza,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionAsesorDeudaMovimiento {
        return $this->registrar(
            $asesorId,
            $periodo,
            ModelComisionAsesorDeudaMovimiento::TIPO_AJUSTE,
            $naturaleza,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        );
    }

    public function revertir(
        int $movimientoId,
        string $periodo,
        int $usuarioId,
        string $motivo
    ): ModelComisionAsesorDeudaMovimiento {
        $this->validarMotivo($motivo);

        return DB::transaction(function () use ($movimientoId, $periodo, $usuarioId, $motivo) {
            $origen = ModelComisionAsesorDeudaMovimiento::query()
                ->lockForUpdate()
                ->findOrFail($movimientoId);
            $existente = ModelComisionAsesorDeudaMovimiento::query()
                ->where('movimiento_origen_id', $origen->id)
                ->first();

            if ($existente) {
                return $existente;
            }
            if ($origen->tipo === ModelComisionAsesorDeudaMovimiento::TIPO_REVERSION) {
                throw new RuntimeException('No se puede revertir un movimiento de reversión.');
            }

            $naturaleza = $origen->naturaleza === ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO
                ? ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO
                : ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO;

            return $this->registrar(
                $origen->asesor_id,
                $periodo,
                ModelComisionAsesorDeudaMovimiento::TIPO_REVERSION,
                $naturaleza,
                (float) $origen->monto,
                'movimiento_deuda',
                (string) $origen->id,
                $usuarioId,
                $motivo,
                'reversion-movimiento-' . $origen->id,
                $origen->id
            );
        }, 3);
    }

    public function saldoActual(int $asesorId): float
    {
        return round((float) DB::table('comision_asesor_deuda_movimiento')
            ->where('asesor_id', $asesorId)
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN naturaleza = 'cargo' THEN monto ELSE -monto END), 0) as saldo"
            )
            ->value('saldo'), 2);
    }

    public function saldosActuales(): array
    {
        return DB::table('comision_asesor_deuda_movimiento')
            ->select('asesor_id')
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN naturaleza = 'cargo' THEN monto ELSE -monto END), 0) as saldo"
            )
            ->groupBy('asesor_id')
            ->get()
            ->mapWithKeys(fn ($fila) => [(int) $fila->asesor_id => round((float) $fila->saldo, 2)])
            ->all();
    }

    public function estadoCuenta(int $asesorId): array
    {
        $asesor = DB::table('users')->where('id', $asesorId)->first(['id', 'name', 'estado_id']);
        if (!$asesor) {
            throw new InvalidArgumentException('No se encontró el asesor solicitado.');
        }

        return [
            'asesor_id' => (int) $asesor->id,
            'asesor_nombre' => (string) $asesor->name,
            'estado_asesor' => (int) $asesor->estado_id === 1 ? 'activo' : 'inactivo',
            'saldo' => $this->saldoActual($asesorId),
            'movimientos' => ModelComisionAsesorDeudaMovimiento::query()
                ->where('asesor_id', $asesorId)
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function registrar(
        int $asesorId,
        string $periodo,
        string $tipo,
        string $naturaleza,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia,
        ?int $movimientoOrigenId = null
    ): ModelComisionAsesorDeudaMovimiento {
        $periodoNormalizado = $this->periodo($periodo);
        $monto = $this->monto($monto);
        $this->validarNaturaleza($naturaleza);
        $this->validarReferencia($referenciaTipo, $referenciaId);
        $this->validarMotivo($motivo);
        $claveIdempotencia = trim($claveIdempotencia);
        if ($claveIdempotencia === '' || mb_strlen($claveIdempotencia) > 191) {
            throw new InvalidArgumentException(
                'La clave de idempotencia es requerida y no puede superar 191 caracteres.'
            );
        }

        return DB::transaction(function () use (
            $asesorId,
            $periodoNormalizado,
            $tipo,
            $naturaleza,
            $monto,
            $referenciaTipo,
            $referenciaId,
            $usuarioId,
            $motivo,
            $claveIdempotencia,
            $movimientoOrigenId
        ) {
            $asesor = DB::table('users')
                ->where('id', $asesorId)
                ->lockForUpdate()
                ->first(['id', 'name', 'estado_id']);
            if (!$asesor) {
                throw new InvalidArgumentException('No se encontró el asesor de la cuenta corriente.');
            }

            $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');
            if (!$usuarioNombre) {
                throw new InvalidArgumentException('No se encontró el usuario que registra el movimiento.');
            }

            $existente = ModelComisionAsesorDeudaMovimiento::query()
                ->where('clave_idempotencia', $claveIdempotencia)
                ->first();
            if ($existente) {
                if ($this->mismoMovimiento(
                    $existente,
                    $asesorId,
                    $periodoNormalizado,
                    $tipo,
                    $naturaleza,
                    $monto,
                    $referenciaTipo,
                    $referenciaId,
                    $usuarioId,
                    $motivo,
                    $movimientoOrigenId
                )) {
                    return $existente;
                }

                throw new RuntimeException(
                    'La clave de idempotencia ya fue utilizada por otro movimiento.'
                );
            }

            $saldoAnterior = $this->saldoActual($asesorId);
            if (in_array($tipo, [
                ModelComisionAsesorDeudaMovimiento::TIPO_PENALIZACION_MORA_APLICADA,
                ModelComisionAsesorDeudaMovimiento::TIPO_PAGO_ADMINISTRATIVO,
            ], true) && $monto > max(0, $saldoAnterior)) {
                throw new InvalidArgumentException(
                    'El abono no puede superar la deuda actual del asesor.'
                );
            }

            $saldoPosterior = round(
                $saldoAnterior + (
                    $naturaleza === ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO
                        ? $monto
                        : -$monto
                ),
                2
            );

            return ModelComisionAsesorDeudaMovimiento::create([
                'asesor_id' => $asesorId,
                'asesor_nombre' => $asesor->name,
                'asesor_estado_id' => $asesor->estado_id,
                'periodo' => $periodoNormalizado,
                'tipo' => $tipo,
                'naturaleza' => $naturaleza,
                'monto' => $monto,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => $saldoPosterior,
                'referencia_tipo' => trim($referenciaTipo),
                'referencia_id' => trim($referenciaId),
                'clave_idempotencia' => $claveIdempotencia,
                'movimiento_origen_id' => $movimientoOrigenId,
                'usuario_registro' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'motivo' => trim($motivo),
                'fecha_movimiento' => now(),
            ]);
        }, 3);
    }

    private function mismoMovimiento(
        ModelComisionAsesorDeudaMovimiento $movimiento,
        int $asesorId,
        string $periodo,
        string $tipo,
        string $naturaleza,
        float $monto,
        string $referenciaTipo,
        string $referenciaId,
        int $usuarioId,
        string $motivo,
        ?int $movimientoOrigenId
    ): bool {
        return $movimiento->asesor_id === $asesorId
            && $movimiento->periodo->toDateString() === $periodo
            && $movimiento->tipo === $tipo
            && $movimiento->naturaleza === $naturaleza
            && round((float) $movimiento->monto, 2) === $monto
            && $movimiento->referencia_tipo === trim($referenciaTipo)
            && $movimiento->referencia_id === trim($referenciaId)
            && $movimiento->usuario_registro === $usuarioId
            && $movimiento->motivo === trim($motivo)
            && $movimiento->movimiento_origen_id === $movimientoOrigenId;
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

        return sprintf('%04d-%02d-01', $anio, $mes);
    }

    private function monto(float $monto): float
    {
        if (!is_finite($monto) || $monto <= 0) {
            throw new InvalidArgumentException('El monto debe ser mayor que cero.');
        }

        return round($monto, 2);
    }

    private function validarNaturaleza(string $naturaleza): void
    {
        if (!in_array($naturaleza, [
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO,
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
        ], true)) {
            throw new InvalidArgumentException('La naturaleza del movimiento no es válida.');
        }
    }

    private function validarReferencia(string $tipo, string $id): void
    {
        if (trim($tipo) === '' || trim($id) === '') {
            throw new InvalidArgumentException('La referencia del movimiento es requerida.');
        }
    }

    private function validarMotivo(string $motivo): void
    {
        if (trim($motivo) === '') {
            throw new InvalidArgumentException('El motivo del movimiento es requerido.');
        }
    }
}
