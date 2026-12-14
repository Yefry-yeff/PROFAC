<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelComisionMoraHistoricaDecision extends Model
{
    public const DECISION_INCORPORAR = 'incorporar';
    public const DECISION_NO_INCORPORAR = 'no_incorporar';

    protected $table = 'comision_mora_historica_decision';

    protected $fillable = [
        'fecha_corte_calculo',
        'fecha_corte_historico',
        'porcentaje',
        'version',
        'decision',
        'hash_snapshot',
        'cantidad_facturas',
        'cantidad_clientes',
        'cantidad_asesores',
        'saldo_total',
        'penalizacion_potencial',
        'penalizacion_incorporada',
        'usuario_decisor',
        'usuario_nombre',
        'motivo',
    ];

    protected $casts = [
        'fecha_corte_calculo' => 'date',
        'fecha_corte_historico' => 'date',
        'porcentaje' => 'decimal:4',
        'version' => 'integer',
        'cantidad_facturas' => 'integer',
        'cantidad_clientes' => 'integer',
        'cantidad_asesores' => 'integer',
        'saldo_total' => 'decimal:2',
        'penalizacion_potencial' => 'decimal:2',
        'penalizacion_incorporada' => 'decimal:2',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(
            ModelComisionMoraHistoricaDecisionDetalle::class,
            'comision_mora_historica_decision_id'
        );
    }
}
