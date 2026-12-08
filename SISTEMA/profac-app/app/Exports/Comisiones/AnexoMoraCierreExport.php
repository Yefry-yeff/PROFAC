<?php

namespace App\Exports\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionCierre;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AnexoMoraCierreExport implements Export, WithMultipleSheets
{
    use Exportable;

    public function __construct(
        private readonly ModelComisionProyeccionCierre $cierre,
        private readonly string $generadoPor
    ) {
        $this->cierre->loadMissing([
            'detalles',
            'proyeccion.snapshotCompleto',
            'proyeccion.moraDetalles',
        ]);
    }

    public function sheets(): array
    {
        return [
            new AnexoMoraResumenSheet($this->cierre, $this->generadoPor),
            new AnexoMoraFacturasSheet($this->cierre),
        ];
    }
}
