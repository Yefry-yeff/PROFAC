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

    public function test_fase_once_expone_el_borrador_pero_mantiene_el_cierre_real_bloqueado(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue(
            $rutas->contains(
                fn ($route) => $route->uri() === 'comision/reporte/proyecciones/borrador'
                    && in_array('POST', $route->methods(), true)
            )
        );

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('id="btnProyGuardarBorrador"', $blade);
        $this->assertStringContainsString('id="btnProyPrepararCierre"', $blade);
        $this->assertStringContainsString('Cierre real no habilitado', $blade);
        $this->assertStringContainsString(
            "url:'/comision/reporte/proyecciones/borrador'",
            $javascript
        );
    }

    public function test_fase_doce_expone_la_verificacion_de_cambios(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue(
            $rutas->contains(
                fn ($route) => $route->uri()
                        === 'comision/reporte/proyecciones/{proyeccionId}/verificar-cambios'
                    && in_array('POST', $route->methods(), true)
            )
        );

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('id="btnProyVerificarCambios"', $blade);
        $this->assertStringContainsString('id="proyVerificacionEstado"', $blade);
        $this->assertStringContainsString(
            "url:'/comision/reporte/proyecciones/'+proyeccion.id+'/verificar-cambios'",
            $javascript
        );
    }
}
