<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionVerificacion extends Model
{
    protected $table = 'comision_proyeccion_verificacion';

    protected $guarded = [];

    protected $casts = [
        'vigente' => 'boolean',
        'componentes_cambiados' => 'array',
        'huellas_actuales' => 'array',
        'resumen_actual' => 'array',
        'usuario_id' => 'integer',
    ];

    public function proyeccion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionPeriodo::class,
            'comision_proyeccion_periodo_id'
        );
    }
}
