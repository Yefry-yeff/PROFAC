<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionDetalle extends Model
{
    public const FUENTE_ESCALA = 'escala';
    public const FUENTE_POLITICA_ANTERIOR = 'politica_anterior';
    public const FUENTE_EXCLUSION_TECNICA = 'exclusion_tecnica';

    public const INCLUIDA = 'incluida';
    public const EXCLUIDA_TECNICA = 'excluida_tecnica';

    protected $table = 'comision_proyeccion_detalle';

    protected $fillable = [
        'comision_proyeccion_periodo_id',
        'secuencia',
        'linea_uid',
        'tipo_fuente',
        'estado_inclusion',
        'usuario_id',
        'usuario_nombre',
        'rol_id',
        'rol_nombre',
        'capacidad',
        'factura_id',
        'factura_referencia',
        'producto_id',
        'producto_nombre',
        'cliente_id',
        'cliente_nombre',
        'linea_key',
        'cantidad',
        'base_comisionable',
        'porcentaje_comision',
        'comision_bruta',
        'retencion_pago_tardio',
        'comision_neta',
        'motivo_exclusion',
        'payload_snapshot',
    ];

    protected $casts = [
        'secuencia' => 'integer',
        'usuario_id' => 'integer',
        'rol_id' => 'integer',
        'factura_id' => 'integer',
        'producto_id' => 'integer',
        'cliente_id' => 'integer',
        'cantidad' => 'decimal:4',
        'base_comisionable' => 'decimal:4',
        'porcentaje_comision' => 'decimal:4',
        'comision_bruta' => 'decimal:4',
        'retencion_pago_tardio' => 'decimal:4',
        'comision_neta' => 'decimal:4',
        'payload_snapshot' => 'array',
    ];

    public function proyeccion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionPeriodo::class,
            'comision_proyeccion_periodo_id'
        );
    }
}
