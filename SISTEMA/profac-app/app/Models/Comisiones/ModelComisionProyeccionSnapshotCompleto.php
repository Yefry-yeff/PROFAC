<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionSnapshotCompleto extends Model
{
    protected $table = 'comision_proyeccion_snapshot_completo';

    protected $guarded = [];

    protected $casts = [
        'periodo' => 'date',
        'contrato_mora_version' => 'integer',
        'contrato_consolidado_version' => 'integer',
        'parametros_mora' => 'array',
        'resumen_mora' => 'array',
        'incidencias_mora' => 'array',
        'control_exclusiones' => 'array',
        'decision_historica' => 'array',
        'huellas_componentes' => 'array',
        'resumen_consolidado' => 'array',
        'cantidad_facturas_mora' => 'integer',
        'cantidad_exclusiones' => 'integer',
        'cantidad_asesores' => 'integer',
        'saldo_mora_total' => 'decimal:2',
        'penalizacion_total' => 'decimal:2',
        'penalizacion_autorizada' => 'decimal:2',
        'penalizacion_excluida' => 'decimal:2',
        'comision_final' => 'decimal:4',
        'deuda_siguiente' => 'decimal:2',
        'credito_siguiente' => 'decimal:2',
    ];

    public function proyeccion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionPeriodo::class,
            'comision_proyeccion_periodo_id'
        );
    }
}
