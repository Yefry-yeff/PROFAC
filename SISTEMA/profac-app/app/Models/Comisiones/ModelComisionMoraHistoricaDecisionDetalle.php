<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionMoraHistoricaDecisionDetalle extends Model
{
    protected $table = 'comision_mora_historica_decision_detalle';

    protected $fillable = [
        'comision_mora_historica_decision_id',
        'secuencia',
        'factura_id',
        'factura_referencia',
        'cliente_id',
        'cliente_nombre',
        'asesor_id',
        'asesor_nombre',
        'estado_asesor',
        'fecha_emision',
        'fecha_vencimiento',
        'dias_mora',
        'saldo',
        'porcentaje',
        'penalizacion',
        'incorporada',
        'requiere_revision',
        'payload_snapshot',
    ];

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
        'incorporada' => 'boolean',
        'requiere_revision' => 'boolean',
        'payload_snapshot' => 'array',
    ];

    public function decision(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionMoraHistoricaDecision::class,
            'comision_mora_historica_decision_id'
        );
    }
}
