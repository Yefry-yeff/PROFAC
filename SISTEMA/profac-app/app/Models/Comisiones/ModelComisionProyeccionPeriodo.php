<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelComisionProyeccionPeriodo extends Model
{
    public const ESTADO_PRELIMINAR = 'preliminar';
    public const ESTADO_CERRADA = 'cerrada';

    protected $table = 'comision_proyeccion_periodo';

    protected $fillable = [
        'periodo',
        'asesor_id',
        'fecha_inicio',
        'fecha_fin',
        'version',
        'es_version_activa',
        'version_anterior_id',
        'estado',
        'contrato_version',
        'filtros',
        'resumen_oficial',
        'hash_snapshot',
        'cantidad_usuarios',
        'cantidad_facturas',
        'cantidad_registros',
        'comision_escala_bruta',
        'retencion_pago_tardio',
        'comision_escala_neta',
        'comision_politica_anterior',
        'comision_base_oficial',
        'usuario_creador',
        'usuario_autorizador',
        'usuario_cerro',
        'fecha_autorizacion',
        'fecha_cierre',
        'observacion',
    ];

    protected $casts = [
        'periodo' => 'date',
        'asesor_id' => 'integer',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'version' => 'integer',
        'es_version_activa' => 'boolean',
        'version_anterior_id' => 'integer',
        'contrato_version' => 'integer',
        'filtros' => 'array',
        'resumen_oficial' => 'array',
        'cantidad_usuarios' => 'integer',
        'cantidad_facturas' => 'integer',
        'cantidad_registros' => 'integer',
        'comision_escala_bruta' => 'decimal:4',
        'retencion_pago_tardio' => 'decimal:4',
        'comision_escala_neta' => 'decimal:4',
        'comision_politica_anterior' => 'decimal:4',
        'comision_base_oficial' => 'decimal:4',
        'fecha_autorizacion' => 'datetime',
        'fecha_cierre' => 'datetime',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionDetalle::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function estadosLog(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionEstadoLog::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function snapshotCompleto(): HasOne
    {
        return $this->hasOne(
            ModelComisionProyeccionSnapshotCompleto::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function moraDetalles(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionMoraDetalle::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function asesoresResumen(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionAsesorResumen::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function verificaciones(): HasMany
    {
        return $this->hasMany(
            ModelComisionProyeccionVerificacion::class,
            'comision_proyeccion_periodo_id'
        );
    }

    public function ultimaVerificacion(): HasOne
    {
        return $this->hasOne(
            ModelComisionProyeccionVerificacion::class,
            'comision_proyeccion_periodo_id'
        )->latestOfMany();
    }

    public function cierre(): HasOne
    {
        return $this->hasOne(
            ModelComisionProyeccionCierre::class,
            'comision_proyeccion_periodo_id'
        );
    }
}
