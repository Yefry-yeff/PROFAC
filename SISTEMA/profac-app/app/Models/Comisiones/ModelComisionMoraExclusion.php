<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelComisionMoraExclusion extends Model
{
    public const ALCANCE_GLOBAL = 'global';
    public const ALCANCE_PERIODO = 'periodo';
    public const TIPO_FACTURA = 'factura';
    public const TIPO_CLIENTE = 'cliente';
    public const ESTADO_ACTIVA = 'activa';
    public const ESTADO_REVOCADA = 'revocada';

    protected $table = 'comision_mora_exclusion';

    protected $fillable = [
        'alcance',
        'tipo_objeto',
        'periodo',
        'factura_id',
        'cliente_id',
        'aplica_facturas_futuras',
        'cantidad_facturas_congeladas',
        'estado',
        'clave_activa',
        'motivo',
        'usuario_creador',
        'usuario_creador_nombre',
        'usuario_revocador',
        'usuario_revocador_nombre',
        'fecha_revocacion',
        'motivo_revocacion',
    ];

    protected $casts = [
        'periodo' => 'date',
        'factura_id' => 'integer',
        'cliente_id' => 'integer',
        'aplica_facturas_futuras' => 'boolean',
        'cantidad_facturas_congeladas' => 'integer',
        'fecha_revocacion' => 'datetime',
    ];

    public function facturasCongeladas(): HasMany
    {
        return $this->hasMany(
            ModelComisionMoraExclusionFactura::class,
            'comision_mora_exclusion_id'
        );
    }

    public function logs(): HasMany
    {
        return $this->hasMany(
            ModelComisionMoraExclusionLog::class,
            'comision_mora_exclusion_id'
        );
    }
}
