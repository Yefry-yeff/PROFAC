<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionAjuste extends Model
{
    protected $table = 'comision_proyeccion_ajuste';

    protected $guarded = [];

    protected $casts = [
        'asesor_id' => 'integer',
        'periodo_origen' => 'date',
        'periodo_aplicacion' => 'date',
        'monto' => 'decimal:2',
        'movimiento_id' => 'integer',
        'usuario_registro' => 'integer',
    ];

    public function cierre(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionCierre::class,
            'comision_proyeccion_cierre_id'
        );
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionAsesorDeudaMovimiento::class,
            'movimiento_id'
        );
    }
}
