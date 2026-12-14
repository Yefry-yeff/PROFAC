<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionEstadoLog extends Model
{
    protected $table = 'comision_proyeccion_estado_log';

    protected $fillable = [
        'comision_proyeccion_periodo_id',
        'estado_anterior',
        'estado_nuevo',
        'usuario_id',
        'usuario_nombre',
        'observacion',
    ];

    public function proyeccion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionPeriodo::class,
            'comision_proyeccion_periodo_id'
        );
    }
}
