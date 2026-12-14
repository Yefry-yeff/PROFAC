<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionProyeccionCierreDetalle extends Model
{
    protected $table = 'comision_proyeccion_cierre_detalle';

    protected $guarded = [];

    protected $casts = [
        'asesor_id' => 'integer',
        'comision_base_oficial' => 'decimal:4',
        'saldo_cuenta_anterior' => 'decimal:2',
        'penalizacion_nueva_autorizada' => 'decimal:2',
        'descuento_aplicado' => 'decimal:4',
        'comision_final' => 'decimal:4',
        'deuda_siguiente' => 'decimal:2',
        'credito_siguiente' => 'decimal:2',
        'movimiento_penalizacion_id' => 'integer',
        'movimiento_descuento_id' => 'integer',
    ];

    public function cierre(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionCierre::class,
            'comision_proyeccion_cierre_id'
        );
    }
}
