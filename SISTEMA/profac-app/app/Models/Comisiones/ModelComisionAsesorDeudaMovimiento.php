<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionAsesorDeudaMovimiento extends Model
{
    public const TIPO_PENALIZACION = 'penalizacion';
    public const TIPO_PENALIZACION_MORA_APLICADA = 'penalizacion_mora_aplicada';
    public const TIPO_AJUSTE = 'ajuste';
    public const TIPO_REVERSION = 'reversion';
    public const TIPO_PAGO_ADMINISTRATIVO = 'pago_administrativo';

    public const NATURALEZA_CARGO = 'cargo';
    public const NATURALEZA_ABONO = 'abono';

    protected $table = 'comision_asesor_deuda_movimiento';

    protected $fillable = [
        'asesor_id',
        'asesor_nombre',
        'asesor_estado_id',
        'periodo',
        'tipo',
        'naturaleza',
        'monto',
        'saldo_anterior',
        'saldo_posterior',
        'referencia_tipo',
        'referencia_id',
        'clave_idempotencia',
        'movimiento_origen_id',
        'usuario_registro',
        'usuario_nombre',
        'motivo',
        'fecha_movimiento',
    ];

    protected $casts = [
        'asesor_id' => 'integer',
        'asesor_estado_id' => 'integer',
        'periodo' => 'date',
        'monto' => 'decimal:2',
        'saldo_anterior' => 'decimal:2',
        'saldo_posterior' => 'decimal:2',
        'movimiento_origen_id' => 'integer',
        'usuario_registro' => 'integer',
        'fecha_movimiento' => 'datetime',
    ];

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'movimiento_origen_id');
    }
}
