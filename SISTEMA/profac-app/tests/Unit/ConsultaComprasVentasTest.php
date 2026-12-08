<?php

namespace Tests\Unit;

use App\Services\Auditoria\ConsultaComprasVentas;
use PHPUnit\Framework\TestCase;

class ConsultaComprasVentasTest extends TestCase
{
    public function test_universo_incluye_productos_requeridos_y_no_tiene_duplicados(): void
    {
        $productos = ConsultaComprasVentas::PRODUCTOS_AUDITADOS;

        $this->assertContains(1944, $productos);
        $this->assertContains(4358, $productos);
        $this->assertContains(4359, $productos);
        $this->assertContains(5523, $productos);
        $this->assertContains(5819, $productos);
        $this->assertContains(7922, $productos);
        $this->assertContains(2901, $productos);
        $this->assertContains(3417, $productos);
        $this->assertContains(5168, $productos);
        $this->assertContains(8070, $productos);
        $this->assertContains(8069, $productos);
        $this->assertContains(5144, $productos);
        $this->assertContains(5145, $productos);
        $this->assertContains(3704, $productos);
        $this->assertContains(5591, $productos);
        $this->assertCount(97, $productos);
        $this->assertCount(97, array_unique($productos));
    }

    public function test_normaliza_filtros_permitidos(): void
    {
        $filtros = (new ConsultaComprasVentas)->filtros([
            'desde' => '2022-09-01',
            'hasta' => '2026-11-19',
            'tipo' => 'ANULACION_AJUSTE',
            'clasificacion' => 'B',
            'estado' => 'ANULADO',
            'producto' => '  Papel bond  ',
            'documento' => ' 000-001-01-00012345 ',
            'lote' => ' 456 ',
        ]);

        $this->assertSame([
            'desde' => '2022-09-01',
            'hasta' => '2026-11-19',
            'tipo' => 'ANULACION_AJUSTE',
            'clasificacion' => 'B',
            'estado' => 'ANULADO',
            'producto' => 'Papel bond',
            'documento' => '000-001-01-00012345',
            'lote' => '456',
        ], $filtros);
    }

    public function test_descarta_opciones_y_fechas_invalidas(): void
    {
        $filtros = (new ConsultaComprasVentas)->filtros([
            'desde' => '01/09/2022',
            'hasta' => 'todo',
            'tipo' => 'TRASLADO',
            'clasificacion' => 'C',
            'estado' => 'PENDIENTE',
        ]);

        $this->assertNull($filtros['desde']);
        $this->assertNull($filtros['hasta']);
        $this->assertNull($filtros['tipo']);
        $this->assertNull($filtros['clasificacion']);
        $this->assertNull($filtros['estado']);
    }
}
