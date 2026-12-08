<?php

namespace Tests\Feature\Comisiones;

use Tests\TestCase;

class ProyeccionesWorkflowViewTest extends TestCase
{
    public function test_proyecciones_es_la_unica_pestana_principal_visible(): void
    {
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));

        preg_match(
            '/<ul class="rrhh-nav-tabs nav" id="rrhhTabs".*?<\/ul>/s',
            $blade,
            $navegacion
        );

        $this->assertNotEmpty($navegacion);
        $this->assertSame(1, substr_count($navegacion[0], 'class="nav-item"'));
        $this->assertStringContainsString('href="#tab-proyecciones"', $navegacion[0]);
    }

    public function test_el_flujo_contiene_las_cinco_subpestanas_requeridas(): void
    {
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));

        foreach ([
            'proy-sub-resumen',
            'proy-sub-comisiones',
            'proy-sub-mora',
            'proy-sub-exclusiones',
            'proy-sub-cierre',
        ] as $id) {
            $this->assertSame(2, substr_count($blade, $id));
        }

        foreach ([
            'proyFechaInicio',
            'proyFechaFin',
            'proyUsuario',
            'proyRol',
            'btnProyGenerar',
            'dtProyecciones',
        ] as $idExistente) {
            $this->assertSame(1, substr_count($blade, 'id="' . $idExistente . '"'));
        }
    }

    public function test_la_simulacion_visual_es_de_lectura_y_tiene_su_ruta(): void
    {
        $this->assertTrue(
            app('router')->getRoutes()->hasNamedRoute('comision.reporte.proyecciones.mora')
                || collect(app('router')->getRoutes()->getRoutes())
                    ->contains(fn ($route) => $route->uri() === 'comision/reporte/proyecciones/mora')
        );

        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString(
            "$.getJSON('/comision/reporte/proyecciones/mora'",
            $javascript
        );
        $this->assertStringContainsString(
            'esta pantalla no crea cierres, deuda ni descuentos',
            strtolower(file_get_contents(resource_path(
                'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
            )))
        );
    }
}
