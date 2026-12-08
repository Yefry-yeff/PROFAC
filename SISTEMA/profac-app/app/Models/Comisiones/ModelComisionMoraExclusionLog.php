<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionMoraExclusionLog extends Model
{
    public const EVENTO_CREACION = 'creacion';
    public const EVENTO_REVOCACION = 'revocacion';

    protected $table = 'comision_mora_exclusion_log';

    protected $fillable = [
        'comision_mora_exclusion_id',
        'evento',
        'usuario_id',
        'usuario_nombre',
        'motivo',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function exclusion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionMoraExclusion::class,
            'comision_mora_exclusion_id'
        );
    }
}
