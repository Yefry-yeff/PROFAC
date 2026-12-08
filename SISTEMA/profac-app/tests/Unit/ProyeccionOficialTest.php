<?php

namespace Tests\Unit;

use App\Support\Comisiones\ProyeccionOficial;
use PHPUnit\Framework\TestCase;

class ProyeccionOficialTest extends TestCase
{
    public function test_consolidado_marks_official_total_as_pending_until_previous_policy_is_resolved(): void
    {
        $resultado = ProyeccionOficial::consolidar($this->filas());

        $this->assertSame(1, $resultado['contrato_version']);
        $this->assertSame('proyecciones', $resultado['fuente']);
        $this->assertSame('pendiente_politica_anterior', $resultado['estado']);
        $this->assertFalse($resultado['incluye_politica_anterior']);
        $this->assertNull($resultado['totales']['comision_politica_anterior']);
        $this->assertNull($resultado['totales']['comision_base_oficial']);

        $ana = $resultado['por_usuario'][0];
        $this->assertSame(10, $ana['usuario_id']);
        $this->assertSame(2, $ana['facturas_incluidas']);
        $this->assertSame(2, $ana['registros_incluidos']);
        $this->assertEquals(180.0, $ana['comision_escala_bruta']);
        $this->assertEquals(30.0, $ana['retencion_pago_tardio']);
        $this->assertEquals(150.0, $ana['comision_escala_neta']);
        $this->assertNull($ana['comision_base_oficial']);
    }

    public function test_consolidado_uses_projection_net_plus_previous_policy_as_official_base(): void
    {
        $resultado = ProyeccionOficial::consolidar(
            $this->filas(),
            [10 => 25.50, 20 => 40.00, 30 => 15.00],
            [10 => 'activo', 20 => 'inactivo', 30 => 'inactivo']
        );

        $this->assertSame('completo', $resultado['estado']);
        $this->assertTrue($resultado['incluye_politica_anterior']);
        $this->assertCount(3, $resultado['por_usuario']);

        $usuarios = collect($resultado['por_usuario'])->keyBy('usuario_id');
        $this->assertSame('activo', $usuarios[10]['estado_usuario']);
        $this->assertEquals(175.50, $usuarios[10]['comision_base_oficial']);
        $this->assertSame('inactivo', $usuarios[20]['estado_usuario']);
        $this->assertEquals(110.00, $usuarios[20]['comision_base_oficial']);
        $this->assertSame('Usuario #30', $usuarios[30]['usuario']);
        $this->assertEquals(15.00, $usuarios[30]['comision_base_oficial']);

        $this->assertEquals(300.0, $resultado['totales']['comision_escala_bruta']);
        $this->assertEquals(80.0, $resultado['totales']['retencion_pago_tardio']);
        $this->assertEquals(220.0, $resultado['totales']['comision_escala_neta']);
        $this->assertEquals(80.50, $resultado['totales']['comision_politica_anterior']);
        $this->assertEquals(300.50, $resultado['totales']['comision_base_oficial']);
    }

    public function test_consolidado_is_stable_when_input_order_changes(): void
    {
        $filas = [
            [
                'usuario_id' => 20,
                'usuario' => 'Mismo Nombre',
                'rol_id' => 3,
                'rol_nombre' => 'Teleasesor',
                'capacidad' => 'TELEASESOR',
                'factura_id' => 1002,
                'comision_bruta' => 60,
                'retencion_mora' => 10,
                'comision_proyectada' => 50,
            ],
            [
                'usuario_id' => 10,
                'usuario' => 'Mismo Nombre',
                'rol_id' => 3,
                'rol_nombre' => 'Teleasesor',
                'capacidad' => 'TELEASESOR',
                'factura_id' => 1001,
                'comision_bruta' => 30,
                'retencion_mora' => 5,
                'comision_proyectada' => 25,
            ],
            [
                'usuario_id' => 10,
                'usuario' => 'Mismo Nombre',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 1003,
                'comision_bruta' => 90,
                'retencion_mora' => 15,
                'comision_proyectada' => 75,
            ],
        ];

        $resultado = ProyeccionOficial::consolidar($filas, []);
        $resultadoInvertido = ProyeccionOficial::consolidar(array_reverse($filas), []);

        $this->assertSame($resultado, $resultadoInvertido);
        $this->assertSame([10, 20], array_column($resultado['por_usuario'], 'usuario_id'));
        $this->assertSame(
            [2, 3],
            array_column($resultado['por_usuario'][0]['roles'], 'rol_id')
        );
    }

    private function filas(): array
    {
        return [
            [
                'usuario_id' => 10,
                'usuario' => 'Ana',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 1001,
                'comision_bruta' => 120,
                'retencion_mora' => 20,
                'comision_proyectada' => 100,
            ],
            [
                'usuario_id' => 10,
                'usuario' => 'Ana',
                'rol_id' => 3,
                'rol_nombre' => 'Teleasesor',
                'capacidad' => 'TELEASESOR',
                'factura_id' => 1002,
                'comision_bruta' => 60,
                'retencion_mora' => 10,
                'comision_proyectada' => 50,
            ],
            [
                'usuario_id' => 20,
                'usuario' => 'Brenda',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 1003,
                'comision_bruta' => 120,
                'retencion_mora' => 50,
                'comision_proyectada' => 70,
            ],
        ];
    }
}
