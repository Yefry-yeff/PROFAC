<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionMoraDetalle extends Model
{
    protected $table = 'comision_proyeccion_mora_detalle';

    protected $guarded = [];

    protected $casts = [
        'secuencia' => 'integer',
        'factura_id' => 'integer',
        'cliente_id' => 'integer',
        'asesor_id' => 'integer',
        'fecha_emision' => 'date',
        'fecha_vencimiento' => 'date',
        'dias_mora' => 'integer',
        'saldo' => 'decimal:2',
        'porcentaje' => 'decimal:4',
        'penalizacion' => 'decimal:2',
        'excluida' => 'boolean',
        'exclusion_ids' => 'array',
        'penalizacion_excluida' => 'decimal:2',
        'penalizacion_autorizada' => 'decimal:2',
        'requiere_revision' => 'boolean',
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
