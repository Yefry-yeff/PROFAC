<?php

namespace App\Models\Comisiones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelComisionMoraExclusionFactura extends Model
{
    protected $table = 'comision_mora_exclusion_factura';

    protected $fillable = [
        'comision_mora_exclusion_id',
        'factura_id',
    ];

    protected $casts = [
        'factura_id' => 'integer',
    ];

    public function exclusion(): BelongsTo
    {
        return $this->belongsTo(
            ModelComisionMoraExclusion::class,
            'comision_mora_exclusion_id'
        );
    }
}
