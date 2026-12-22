<?php

namespace Tests\Unit;

use App\Services\Expo\GestorAumentoExpo;
use PHPUnit\Framework\TestCase;

class GestorAumentoExpoTest extends TestCase
{
    public function test_calcula_el_diez_por_ciento_del_cargo_de_cada_factura(): void
    {
        $distribucion = (new GestorAumentoExpo())->distribuir([
            ['id' => 101, 'cargo' => 1000.00],
            ['id' => 102, 'cargo' => 35935.20],
        ]);

        $this->assertSame([
            ['factura_id' => 101, 'monto' => 100.00],
            ['factura_id' => 102, 'monto' => 3593.52],
        ], $distribucion);
    }

    public function test_redondea_el_aumento_individualmente_por_factura(): void
    {
        $distribucion = (new GestorAumentoExpo())->distribuir([
            ['id' => 201, 'cargo' => 33.34],
            ['id' => 202, 'cargo' => 33.35],
            ['id' => 203, 'cargo' => 33.36],
        ]);

        $this->assertSame([3.33, 3.34, 3.34], array_column($distribucion, 'monto'));
    }

    public function test_no_genera_movimientos_cuando_no_hay_cargo(): void
    {
        $this->assertSame([], (new GestorAumentoExpo())->distribuir([
            ['id' => 301, 'cargo' => 0.00],
        ]));
    }

    public function test_excluir_factura_no_redistribuye_su_cargo_a_las_demas(): void
    {
        $resultado = (new GestorAumentoExpo())->prepararDistribucion([
            ['id' => 401, 'cargo' => 1000.00],
            ['id' => 402, 'cargo' => 2000.00],
        ], 300.00, [401]);

        $this->assertSame([['factura_id' => 402, 'monto' => 200.00]], $resultado['movimientos']);
        $this->assertSame([['factura_id' => 401, 'monto' => 100.00]], $resultado['exclusiones']);
    }
}