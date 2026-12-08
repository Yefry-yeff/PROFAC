<?php

namespace App\Services\Comisiones;

use App\Models\Comisiones\ModelComisionPeriodo;
use App\Models\Comisiones\ModelComisionPeriodoLog;
use App\Models\Comisiones\ModelComisionProyeccionCierre;
use App\Models\Comisiones\ModelComisionProyeccionCierreDetalle;
use App\Models\Comisiones\ModelComisionProyeccionEstadoLog;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Models\Comisiones\ModelComisionProyeccionVerificacion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class GestorCierreProyeccionOficial
{
    public function cerrar(
        int $proyeccionId,
        int $usuarioId,
        string $observacion
    ): ModelComisionProyeccionCierre {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException('El usuario que realiza el cierre es requerido.');
        }
        if (trim($observacion) === '') {
            throw new InvalidArgumentException('La observación es requerida para cerrar el período.');
        }

        return DB::transaction(function () use ($proyeccionId, $usuarioId, $observacion) {
            $proyeccion = ModelComisionProyeccionPeriodo::query()
                ->lockForUpdate()
                ->findOrFail($proyeccionId);
            $cierreExistente = ModelComisionProyeccionCierre::query()
                ->where('comision_proyeccion_periodo_id', $proyeccion->id)
                ->lockForUpdate()
                ->first();

            if ($cierreExistente) {
                return $cierreExistente->load('detalles');
            }
            if ($proyeccion->estado !== ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE) {
                throw new RuntimeException(
                    'Solo una versión lista para cierre puede cerrar el período.'
                );
            }
            app(GestorLiberacionGradualComision::class)
                ->exigirPrimerCierreControlado($proyeccion->periodo->toDateString());

            $snapshot = $proyeccion->snapshotCompleto()->lockForUpdate()->first();
            if (!$snapshot) {
                throw new RuntimeException('La versión no contiene un snapshot completo.');
            }

            $verificacion = ModelComisionProyeccionVerificacion::query()
                ->where('comision_proyeccion_periodo_id', $proyeccion->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();
            if (!$verificacion
                || !$verificacion->vigente
                || !hash_equals(
                    (string) $proyeccion->hash_snapshot,
                    (string) $verificacion->hash_snapshot_actual
                )) {
                throw new RuntimeException(
                    'La versión debe verificarse sin cambios inmediatamente antes del cierre.'
                );
            }

            $usuarioNombre = DB::table('users')->where('id', $usuarioId)->value('name');
            if (!$usuarioNombre) {
                throw new InvalidArgumentException('No se encontró el usuario que realiza el cierre.');
            }

            $periodo = $proyeccion->periodo->toDateString();
            $otroCierre = ModelComisionProyeccionCierre::query()
                ->whereDate('periodo', $periodo)
                ->whereIn('estado', [
                    ModelComisionProyeccionCierre::ESTADO_PRESENTADA,
                    ModelComisionProyeccionCierre::ESTADO_PAGADA,
                ])
                ->lockForUpdate()
                ->first();
            if ($otroCierre) {
                throw new RuntimeException('El período ya fue cerrado por otra versión oficial.');
            }

            DB::table('comision_periodo')->insertOrIgnore([
                'periodo' => $periodo,
                'estado' => ModelComisionPeriodo::ESTADO_ABIERTO,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $periodoConciliado = ModelComisionPeriodo::query()
                ->whereDate('periodo', $periodo)
                ->lockForUpdate()
                ->firstOrFail();
            if ($periodoConciliado->esConciliado()) {
                throw new RuntimeException(
                    'El período ya fue conciliado fuera de la Proyección Oficial.'
                );
            }

            $asesores = $proyeccion->asesoresResumen()
                ->orderBy('asesor_id')
                ->lockForUpdate()
                ->get();
            if ($asesores->isEmpty()) {
                throw new RuntimeException('La versión no contiene asesores para cerrar.');
            }

            $cierre = ModelComisionProyeccionCierre::create([
                'estado' => ModelComisionProyeccionCierre::ESTADO_PRESENTADA,
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'comision_periodo_id' => $periodoConciliado->id,
                'periodo' => $periodo,
                'hash_snapshot' => $proyeccion->hash_snapshot,
                'cantidad_asesores' => $asesores->count(),
                'cantidad_facturas' => $proyeccion->cantidad_facturas,
                'comision_base_oficial' => $proyeccion->comision_base_oficial,
                'penalizacion_autorizada' => $snapshot->penalizacion_autorizada,
                'descuento_aplicado' => $asesores->sum('descuento_aplicado'),
                'comision_final' => $snapshot->comision_final,
                'deuda_siguiente' => $snapshot->deuda_siguiente,
                'credito_siguiente' => $snapshot->credito_siguiente,
                'usuario_cerro' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'observacion' => trim($observacion),
                'fecha_cierre' => now(),
            ]);

            $cuenta = app(CuentaCorrienteAsesor::class);
            foreach ($asesores as $asesor) {
                $saldoActual = $cuenta->saldoActual($asesor->asesor_id);
                if (abs($saldoActual - (float) $asesor->saldo_cuenta_anterior) > 0.005) {
                    throw new RuntimeException(
                        "La cuenta corriente de {$asesor->asesor_nombre} cambió después del snapshot."
                    );
                }

                $referenciaId = (string) $proyeccion->id;
                $prefijoClave = "cierre-proyeccion-{$proyeccion->id}-asesor-{$asesor->asesor_id}";
                $movimientoPenalizacion = null;
                $movimientoDescuento = null;

                if ((float) $asesor->penalizacion_nueva_autorizada > 0) {
                    $movimientoPenalizacion = $cuenta->registrarPenalizacion(
                        $asesor->asesor_id,
                        $proyeccion->periodo->format('Y-m'),
                        (float) $asesor->penalizacion_nueva_autorizada,
                        'proyeccion_oficial',
                        $referenciaId,
                        $usuarioId,
                        'Penalización autorizada en el cierre oficial del período.',
                        $prefijoClave . '-penalizacion'
                    );
                }

                if ((float) $asesor->descuento_aplicado > 0) {
                    $movimientoDescuento = $cuenta->registrarDescuentoAplicado(
                        $asesor->asesor_id,
                        $proyeccion->periodo->format('Y-m'),
                        (float) $asesor->descuento_aplicado,
                        'proyeccion_oficial',
                        $referenciaId,
                        $usuarioId,
                        'Descuento aplicado contra la comisión oficial del período.',
                        $prefijoClave . '-descuento'
                    );
                }

                $saldoEsperado = round(
                    (float) $asesor->deuda_siguiente - (float) $asesor->credito_siguiente,
                    2
                );
                if (abs($cuenta->saldoActual($asesor->asesor_id) - $saldoEsperado) > 0.01) {
                    throw new RuntimeException(
                        "El saldo final de {$asesor->asesor_nombre} no coincide con el snapshot."
                    );
                }

                ModelComisionProyeccionCierreDetalle::create([
                    'comision_proyeccion_cierre_id' => $cierre->id,
                    'asesor_id' => $asesor->asesor_id,
                    'asesor_nombre' => $asesor->asesor_nombre,
                    'estado_asesor' => $asesor->estado_asesor,
                    'comision_base_oficial' => $asesor->comision_base_oficial,
                    'saldo_cuenta_anterior' => $asesor->saldo_cuenta_anterior,
                    'penalizacion_nueva_autorizada' => $asesor
                        ->penalizacion_nueva_autorizada,
                    'descuento_aplicado' => $asesor->descuento_aplicado,
                    'comision_final' => $asesor->comision_final,
                    'deuda_siguiente' => $asesor->deuda_siguiente,
                    'credito_siguiente' => $asesor->credito_siguiente,
                    'movimiento_penalizacion_id' => $movimientoPenalizacion?->id,
                    'movimiento_descuento_id' => $movimientoDescuento?->id,
                ]);
            }

            $periodoConciliado->update([
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'estado' => ModelComisionPeriodo::ESTADO_CONCILIADO,
                'total_comision' => round((float) $snapshot->comision_final, 2),
                'total_comision_final' => $snapshot->comision_final,
                'total_comision_escala' => $proyeccion->comision_escala_neta,
                'total_comision_politica_anterior' => $proyeccion
                    ->comision_politica_anterior,
                'total_comision_global' => $snapshot->comision_final,
                'cantidad_empleados' => $asesores->count(),
                'cantidad_facturas' => $proyeccion->cantidad_facturas,
                'observacion_conciliacion' => trim($observacion),
                'usuario_concilio' => $usuarioId,
                'fecha_conciliacion' => now(),
            ]);

            ModelComisionPeriodoLog::create([
                'periodo' => $periodo,
                'comision_periodo_id' => $periodoConciliado->id,
                'accion' => ModelComisionPeriodoLog::ACCION_CONCILIACION,
                'estado_anterior' => ModelComisionPeriodo::ESTADO_ABIERTO,
                'estado_nuevo' => ModelComisionPeriodo::ESTADO_CONCILIADO,
                'snapshot_total_comision' => round((float) $snapshot->comision_final, 2),
                'snapshot_cantidad_empleados' => $asesores->count(),
                'snapshot_cantidad_facturas' => $proyeccion->cantidad_facturas,
                'snapshot_detalle_empleados' => $asesores->map(fn ($asesor) => [
                    'user_id' => $asesor->asesor_id,
                    'nombre' => $asesor->asesor_nombre,
                    'comision_base_oficial' => (float) $asesor->comision_base_oficial,
                    'descuento_aplicado' => (float) $asesor->descuento_aplicado,
                    'comision_final' => (float) $asesor->comision_final,
                    'deuda_siguiente' => (float) $asesor->deuda_siguiente,
                    'credito_siguiente' => (float) $asesor->credito_siguiente,
                ])->values()->all(),
                'snapshot_detalle_facturas' => [],
                'observacion' => trim($observacion),
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
            ]);

            if (DB::getSchemaBuilder()->hasTable('comision_politica_anterior_factura')) {
                DB::table('comision_politica_anterior_factura')
                    ->whereDate('periodo', $periodo)
                    ->update([
                        'estado' => 1,
                        'comision_periodo_id' => $periodoConciliado->id,
                        'usuario_concilio_id' => $usuarioId,
                        'fecha_conciliacion' => now(),
                        'updated_at' => now(),
                    ]);
            }

            $proyeccion->update([
                'estado' => ModelComisionProyeccionPeriodo::ESTADO_CERRADA,
                'usuario_cerro' => $usuarioId,
                'fecha_cierre' => now(),
            ]);
            ModelComisionProyeccionEstadoLog::create([
                'comision_proyeccion_periodo_id' => $proyeccion->id,
                'estado_anterior' => ModelComisionProyeccionPeriodo::ESTADO_LISTA_CIERRE,
                'estado_nuevo' => ModelComisionProyeccionPeriodo::ESTADO_CERRADA,
                'usuario_id' => $usuarioId,
                'usuario_nombre' => $usuarioNombre,
                'observacion' => trim($observacion),
            ]);

            return $cierre->load('detalles');
        }, 3);
    }
}
