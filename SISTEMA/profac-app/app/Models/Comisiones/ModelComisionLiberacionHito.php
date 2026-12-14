<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;

class ModelComisionLiberacionHito extends Model
{
    public const HITO_SIMULACION = 'simulacion_validada';
    public const HITO_COMPARACION = 'comparacion_manual_validada';
    public const HITO_RESPALDO = 'respaldo_confirmado';
    public const HITO_REVISION_RRHH = 'revision_rrhh';
    public const HITO_REVISION_CONTABLE = 'revision_contable';

    public const SECUENCIA = [
        self::HITO_SIMULACION,
        self::HITO_COMPARACION,
        self::HITO_RESPALDO,
        self::HITO_REVISION_RRHH,
        self::HITO_REVISION_CONTABLE,
    ];

    protected $table = 'comision_liberacion_hito';

    protected $fillable = [
        'periodo',
        'hito',
        'usuario_id',
        'usuario_nombre',
        'observacion',
        'metadata',
    ];

    protected $casts = [
        'periodo' => 'date',
        'metadata' => 'array',
    ];
}
