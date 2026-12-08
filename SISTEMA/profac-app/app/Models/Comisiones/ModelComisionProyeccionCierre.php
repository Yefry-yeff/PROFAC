<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelComisionProyeccionCierre extends Model
{
    public const ESTADO_PRESENTADA = 'presentada';
    public const ESTADO_PAGADA = 'pagada';
    public const ESTADO_SOLICITUD_REAPERTURA = 'solicitud_reapertura';
    public const ESTADO_REABIERTA = 'reabierta';

    protected $table = 'comision_proyeccion_cierre';

    protected $guarded = [];

    protected $casts = [
        'periodo' => 'date',
        'cantidad_asesores' => 'integer',
        'cantidad_facturas' => 'integer',
        'comision_base_oficial' => 'decimal:4',
        'penalizacion_autorizada' => 'decimal:2',
        'descuento_aplicado' => 'decimal:4',
        'comision_final' => 'decimal:4',
        'deuda_siguiente' => 'decimal:2',
        'credito_siguiente' => 'decimal:2',
        'fecha_cierre' => 'datetime',
        'fecha_pago' => 'datetime',
        'fecha_solicitud_reapertura' => 'datetime',
        'fecha_reapertura' => 'datetime',
    ];

    public function proyeccion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionProyeccionPeriodo::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function periodoConciliado(): BelongsTo
    {
        return $this->belongsTo(ModelComisionPeriodo::class, 'comision_periodo_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionCierreDetalle::class,
            'comision_proyeccion_cierre_id'
        );
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionAjuste::class,
            'comision_proyeccion_cierre_id'
        );
    }
}
