<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionAsesorResumen extends Model
{
    protected $table = 'comision_proyeccion_asesor_resumen';

    protected $guarded = [];

    protected $casts = [
        'asesor_id' => 'integer',
        'roles' => 'array',
        'comision_base_oficial' => 'decimal:4',
        'saldo_cuenta_anterior' => 'decimal:2',
        'deuda_anterior' => 'decimal:2',
        'credito_anterior' => 'decimal:2',
        'penalizacion_historica_potencial' => 'decimal:2',
        'penalizacion_historica_autorizada' => 'decimal:2',
        'penalizacion_corriente' => 'decimal:2',
        'penalizacion_sin_clasificar' => 'decimal:2',
        'penalizacion_nueva_autorizada' => 'decimal:2',
        'penalizacion_excluida' => 'decimal:2',
        'credito_aplicado_mora' => 'decimal:2',
        'penalizacion_despues_credito' => 'decimal:2',
        'total_por_descontar' => 'decimal:2',
        'descuento_aplicado' => 'decimal:4',
        'comision_final' => 'decimal:4',
        'deuda_siguiente' => 'decimal:2',
        'credito_siguiente' => 'decimal:2',
        'facturas_mora' => 'integer',
        'facturas_excluidas' => 'integer',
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
