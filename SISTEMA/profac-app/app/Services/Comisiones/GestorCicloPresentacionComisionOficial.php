<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionAsesorDeudaMovimiento;
use App\Models\Comisiones\ModelComisionProyeccionAjuste;
use App\Models\Comisiones\ModelComisionProyeccionCierre;
use App\Models\Comisiones\ModelComisionProyeccionEstadoLog;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GestorCicloPresentacionComisionOficial
{
    public function solicitarReapertura(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionCierre {
        $this->validarOperacion($usuarioId, $observacion);

        return DB::transaction(function () use ($proyeccionId, $usuarioId, $observacion) {
            $cierre = $this->cierreBloqueado($proyeccionId);
            if ($cierre->fecha_solicitud_reapertura !== null) {
                return $cierre->load(['detalles', 'ajustes']);
            }
            if (!$cierre->activo || $cierre->fecha_pago !== null) {
                throw new RuntimeException(
                    'Solo una comisión cerrada y no pagada puede solicitar reapertura.'
                );
            }

            $usuarioNombre = $this->usuarioNombre($usuarioId);
            $cierre->update([
                'usuario_solicito_reapertura' => $usuarioId,
                'usuario_solicito_reapertura_nombre' => $usuarioNombre,
                'observacion_solicitud_reapertura' => trim($observacion),
                'fecha_solicitud_reapertura' => now(),
            ]);

            return $cierre->fresh(['detalles', 'ajustes']);
        }, 3);
    }

    public function marcarPagada(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionCierre {
        $this->validarOperacion($usuarioId, $observacion);

        return DB::transaction(function () use ($proyeccionId, $usuarioId, $observacion) {
            $cierre = $this->cierreBloqueado($proyeccionId);
            if ($cierre->fecha_pago !== null) {
                return $cierre->load(['detalles', 'ajustes']);
            }
            if (!$cierre->activo) {
                throw new RuntimeException(
                    'Solo una comisión cerrada activa puede marcarse como pagada.'
                );
            }

            $usuarioNombre = $this->usuarioNombre($usuarioId);
            $cierre->update([
                'usuario_pago' => $usuarioId,
                'usuario_pago_nombre' => $usuarioNombre,
                'observacion_pago' => trim($observacion),
                'fecha_pago' => now(),
            ]);

            return $cierre->fresh(['detalles', 'ajustes']);
        }, 3);
    }

    public function reabrir(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionCierre {
        $this->validarOperacion($usuarioId, $observacion);

        return DB::transaction(function () use ($proyeccionId, $usuarioId, $observacion) {
            $cierre = $this->cierreBloqueado($proyeccionId);
            if (!$cierre->activo && $cierre->fecha_reapertura !== null) {
                return $cierre->load(['detalles', 'ajustes']);
            }
            if ($cierre->fecha_pago !== null) {
                throw new RuntimeException(
                    'Una comisión pagada no puede reabrirse; registre un ajuste posterior.'
                );
            }
            if ($cierre->fecha_solicitud_reapertura === null) {
                throw new RuntimeException(
                    'La reapertura debe solicitarse antes de ser autorizada.'
                );
            }

            $proyeccion = ModelComisionProyeccionPeriodo::query()
                ->lockForUpdate()
                ->findOrFail($proyeccionId);
            $detalles = $cierre->detalles()->orderBy('id')->lockForUpdate()->get();
            $cuenta = app(CuentaCorrienteAsesor::class);
            $motivo = 'Reapertura de la presentación oficial: ' . trim($observacion);
            $periodoMovimiento = $cierre->periodo->format('Y-m');

            foreach ($detalles as $detalle) {
                foreach ([
                    $detalle->movimiento_penalizacion_id,
                    $detalle->movimiento_descuento_id,
                ] as $movimientoId) {
                    if ($movimientoId) {
                        $cuenta->revertir(
                            (int) $movimientoId,
                            $periodoMovimiento,
                            $usuarioId,
                            $motivo
                        );
                    }
                }
            }

            $usuarioNombre = $this->usuarioNombre($usuarioId);
            $cierre->update([
                'activo' => false,
                'usuario_reabrio' => $usuarioId,
                'usuario_reabrio_nombre' => $usuarioNombre,
                'observacion_reapertura' => trim($observacion),
                'fecha_reapertura' => now(),
            ]);
            $proyeccion->update([
                'estado' => ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR,
            ]);
            ModelComisionProyeccionEstadoLog::create([
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'estado_anterior' => ModelComisionProyeccionPeriodo::ESTADO_CERRADA,
                'estado_nuevo' => ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR,
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'observacion' => trim($observacion),
            ]);

            return $cierre->fresh(['detalles', 'ajustes']);
        }, 3);
    }

    public function registrarAjuste(
        int $proyeccionId,
        int $asesorId,
        string $naturaleza,
        float $monto,
        int $usuarioId,
        string $motivo,
        string $claveIdempotencia
    ): ModelComisionProyeccionAjuste {
        $this->validarOperacion($usuarioId, $motivo);
        $claveIdempotencia = trim($claveIdempotencia);
        if ($claveIdempotencia === '' || mb_strlen($claveIdempotencia) > 191) {
            throw new InvalidArgumentException('La clave idempotente del ajuste es requerida.');
        }
        if (!in_array($naturaleza, [
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO,
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
        ], true)) {
            throw new InvalidArgumentException('La naturaleza del ajuste no es válida.');
        }
        if (!is_finite($monto) || $monto <= 0) {
            throw new InvalidArgumentException('El monto del ajuste debe ser mayor que cero.');
        }

        return DB::transaction(function () use (
            $proyeccionId,
            $asesorId,
            $naturaleza,
            $monto,
            $usuarioId,
            $motivo,
            $claveIdempotencia
        ) {
            $cierre = $this->cierreBloqueado($proyeccionId);
            if (!$cierre->activo || $cierre->fecha_pago === null) {
                throw new RuntimeException(
                    'Los ajustes posteriores solo aplican a una comisión pagada.'
                );
            }
            $existente = ModelComisionProyeccionAjuste::query()
                ->where('clave_idempotencia', $claveIdempotencia)
                ->lockForUpdate()
                ->first();
            if ($existente) {
                if ((int) $existente->comision_proyeccion_cierre_id !== (int) $cierre->id
                    || (int) $existente->asesor_id !== $asesorId
                    || $existente->naturaleza !== $naturaleza
                    || abs((float) $existente->monto - round($monto, 2)) > 0.001
                    || (int) $existente->usuario_registro !== $usuarioId
                    || $existente->motivo !== trim($motivo)) {
                    throw new RuntimeException(
                        'La clave idempotente ya fue utilizada por otro ajuste.'
                    );
                }

                return $existente;
            }
            $detalle = $cierre->detalles()
                ->where('asesor_id', $asesorId)
                ->lockForUpdate()
                ->first();
            if (!$detalle) {
                throw new InvalidArgumentException(
                    'El asesor no forma parte de la presentación pagada.'
                );
            }

            $periodoAplicacion = app(AjustadorComisionNotaCredito::class)
                ->siguientePeriodoAbierto(
                    Carbon::parse($cierre->periodo)->startOfMonth()->addMonth()
                );
            $usuarioNombre = $this->usuarioNombre($usuarioId);
            $ajuste = ModelComisionProyeccionAjuste::create([
                'comision_proyeccion_cierre_id' => $cierre->id,
                'asesor_id' => $detalle->asesor_id,
                'asesor_nombre' => $detalle->asesor_nombre,
                'periodo_origen' => $cierre->periodo->toDateString(),
                'periodo_aplicacion' => $periodoAplicacion->toDateString(),
                'naturaleza' => $naturaleza,
                'monto' => round($monto, 2),
                'clave_idempotencia' => $claveIdempotencia,
                'usuario_registro' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'motivo' => trim($motivo),
            ]);
            $movimiento = app(CuentaCorrienteAsesor::class)->registrarAjuste(
                $asesorId,
                $periodoAplicacion->format('Y-m'),
                $naturaleza,
                $monto,
                'ajuste_cierre_oficial',
                (string) $ajuste->id,
                $usuarioId,
                trim($motivo),
                'ajuste-cierre-oficial-' . $claveIdempotencia
            );
            $ajuste->update(['movimiento_id' => $movimiento->id]);

            return $ajuste->fresh('movimiento');
        }, 3);
    }

    private function cierreBloqueado(int $proyeccionId): ModelComisionProyeccionCierre
    {
        return ModelComisionProyeccionCierre::query()
            ->where('comision_proyeccion_periodo_id', $proyeccionId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function validarOperacion(int $usuarioId, string $observacion): void
    {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario que realiza la operación es requerido.');
        }
        if (trim($observacion) === '') {
            throw new InvalidArgumentException('La observación es requerida.');
        }
    }

    private function usuarioNombre(int $usuarioId): string
    {
        $nombre = DB::table('users')->where('id', $usuarioId)->value('name');
        if (!$nombre) {
            throw new InvalidArgumentException('No se encontró el usuario que realiza la operación.');
        }

        return $nombre;
    }
}
