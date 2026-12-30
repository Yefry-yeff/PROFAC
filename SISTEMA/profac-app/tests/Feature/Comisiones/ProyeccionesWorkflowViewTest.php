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
            'la comisión preliminar congela toda la evidencia',
            strtolower(file_get_contents(resource_path(
                'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
            )))
        );
    }

    public function test_fase_once_expone_el_borrador_y_el_control_de_cierre(): void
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

    public function test_flujo_oficial_expone_solo_preliminar_y_cierre(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        foreach ([
            'enviar-revision',
            'autorizar',
            'devolver-borrador',
        ] as $accion) {
            $this->assertFalse($rutas->contains(
                fn ($route) => $route->uri()
                        === "comision/reporte/proyecciones/{proyeccionId}/{$accion}"
                    && in_array('POST', $route->methods(), true)
            ));
        }

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        foreach ([
            'proyRevisionSnapshot',
            'proyRevisionDiferencias',
            'proyRevisionInactivos',
            'proyRevisionExclusiones',
            'proyRevisionHistorial',
        ] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $blade);
        }

        $this->assertStringNotContainsString('id="btnProyEnviarRevision"', $blade);
        $this->assertStringNotContainsString('id="btnProyAutorizar"', $blade);
        $this->assertStringNotContainsString('id="btnProyDevolverBorrador"', $blade);
        $this->assertStringContainsString('Guardar comisión preliminar', $blade);
        $this->assertStringContainsString('Cerrar comisión', $blade);
        $this->assertStringContainsString(
            "var estaCerrada = estado === 'cerrada';",
            $javascript
        );
        $this->assertStringContainsString(
            '!puedeVerificar || !permisos.revisar || estaCerrada',
            $javascript
        );
    }

    public function test_revision_oficial_se_limita_al_asesor_proyectado(): void
    {
        $controlador = file_get_contents(app_path(
            'Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php'
        ));
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));

        $this->assertStringContainsString(
            "\$proyeccion->asesoresResumen->where('asesor_id', \$asesorId)",
            $controlador
        );
        $this->assertStringContainsString(
            "\$proyeccion->moraDetalles->where('asesor_id', \$asesorId)",
            $controlador
        );
        $this->assertStringContainsString('Estado del asesor proyectado', $blade);
    }

    public function test_fase_catorce_expone_el_cierre_oficial_transaccional(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue($rutas->contains(
            fn ($route) => $route->uri()
                    === 'comision/reporte/proyecciones/{proyeccionId}/cerrar'
                && in_array('POST', $route->methods(), true)
        ));

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('Cerrar comisión', $blade);
        $this->assertStringContainsString('id="proyCierreEstado"', $blade);
        $this->assertStringContainsString("+'/cerrar'", $javascript);
        $this->assertStringContainsString(
            'La evidencia y sus reservas permanecerán congeladas',
            $javascript
        );
    }

    public function test_fase_quince_agrega_un_anexo_separado_sin_reemplazar_la_nomina(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue($rutas->contains(
            fn ($route) => $route->uri()
                    === 'comision/reporte/proyecciones/{proyeccionId}/anexo-mora'
                && in_array('GET', $route->methods(), true)
        ));

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('Descargar Nómina Proyectada', $blade);
        $this->assertStringContainsString('id="btnProyDescargarAnexoMora"', $blade);
        $this->assertStringContainsString('Descargar anexo de aplicación de mora', $blade);
        $this->assertStringContainsString("+'/anexo-mora'", $javascript);
    }

    public function test_fase_dieciseis_expone_presentacion_pago_reapertura_y_ajustes(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        foreach (['marcar-pagada', 'reabrir', 'ajustes'] as $accion) {
            $this->assertTrue($rutas->contains(
                fn ($route) => $route->uri()
                        === "comision/reporte/proyecciones/{proyeccionId}/{$accion}"
                    && in_array('POST', $route->methods(), true)
            ));
        }

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        foreach ([
            'btnProyMarcarPagada',
            'btnProySolicitarReapertura',
            'btnProyAutorizarReapertura',
            'btnProyRegistrarAjuste',
        ] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $blade);
        }
        $this->assertStringContainsString("'marcar-pagada'", $javascript);
        $this->assertStringContainsString("'reabrir'", $javascript);
        $this->assertStringContainsString("+'/ajustes'", $javascript);
    }

    public function test_fase_diecisiete_separa_permisos_y_reapertura_en_dos_pasos(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue($rutas->contains(
            fn ($route) => $route->uri()
                    === 'comision/reporte/proyecciones/{proyeccionId}/solicitar-reapertura'
                && in_array('POST', $route->methods(), true)
        ));

        $submenu = file_get_contents(app_path('Models/SubMenu.php'));
        foreach ([
            'OPCION_COMISIONES_VER_PROYECCIONES',
            'OPCION_COMISIONES_SIMULAR_PROYECCION',
            'OPCION_COMISIONES_CREAR_BORRADOR',
            'OPCION_COMISIONES_EXCLUSIONES_PERIODO',
            'OPCION_COMISIONES_EXCLUSIONES_GLOBALES',
            'OPCION_COMISIONES_DECIDIR_MORA_HISTORICA',
            'OPCION_COMISIONES_REVISAR_PROYECCION',
            'OPCION_COMISIONES_AUTORIZAR_PROYECCION',
            'OPCION_COMISIONES_CERRAR_PROYECCION',
            'OPCION_COMISIONES_PAGAR_PROYECCION',
            'OPCION_COMISIONES_SOLICITAR_REAPERTURA',
            'OPCION_COMISIONES_REABRIR_PROYECCION',
            'OPCION_COMISIONES_AJUSTAR_PROYECCION',
            'OPCION_COMISIONES_VER_AUDITORIA',
        ] as $permiso) {
            $this->assertStringContainsString($permiso, $submenu);
        }

        $controlador = file_get_contents(app_path(
            'Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php'
        ));
        foreach ([
            "'ver'",
            "'simular'",
            "'crear_borrador'",
            "'exclusiones_periodo'",
            "'exclusiones_globales'",
            "'decidir_historica'",
            "'revisar'",
            "'autorizar'",
            "'cerrar'",
            "'pagar'",
            "'solicitar_reapertura'",
            "'reabrir'",
            "'ajustar'",
            "'auditoria'",
        ] as $capacidad) {
            $this->assertStringContainsString($capacidad, $controlador);
        }

        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));
        $this->assertStringContainsString("'solicitar-reapertura'", $javascript);
        $this->assertStringContainsString('permisos.crear_borrador', $javascript);
        $this->assertStringContainsString('permisos.solicitar_reapertura', $javascript);

        $conciliacion = file_get_contents(app_path(
            'Livewire/Comisiones/Escalado/Conciliacion.php'
        ));
        $this->assertStringContainsString(
            'OPCION_COMISIONES_VER_AUDITORIA',
            $conciliacion
        );
    }

    public function test_migracion_garantiza_todos_los_permisos_de_comisiones_al_administrador(): void
    {
        $migracion = file_get_contents(database_path(
            'migrations/2026_12_30_124800_ensure_admin_commission_permissions.php'
        ));

        foreach ([
            'OPCION_COMISIONES_VER_PROYECCIONES',
            'OPCION_COMISIONES_SIMULAR_PROYECCION',
            'OPCION_COMISIONES_CREAR_BORRADOR',
            'OPCION_COMISIONES_EXCLUSIONES_PERIODO',
            'OPCION_COMISIONES_EXCLUSIONES_GLOBALES',
            'OPCION_COMISIONES_DECIDIR_MORA_HISTORICA',
            'OPCION_COMISIONES_REVISAR_PROYECCION',
            'OPCION_COMISIONES_AUTORIZAR_PROYECCION',
            'OPCION_COMISIONES_CERRAR_PROYECCION',
            'OPCION_COMISIONES_PAGAR_PROYECCION',
            'OPCION_COMISIONES_SOLICITAR_REAPERTURA',
            'OPCION_COMISIONES_REABRIR_PROYECCION',
            'OPCION_COMISIONES_AJUSTAR_PROYECCION',
            'OPCION_COMISIONES_VER_AUDITORIA',
        ] as $permiso) {
            $this->assertStringContainsString($permiso, $migracion);
        }

        $this->assertStringContainsString("where('nombre', 'Administrador')", $migracion);
        $this->assertStringContainsString("'rol_submenu'", $migracion);
        $this->assertStringContainsString('SubMenu::URL_COMISIONES_GENERAL', $migracion);
    }

    public function test_decision_historica_permanece_sin_bloquear_el_cierre_directo(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        foreach (['decision-historica', 'liberacion-hito'] as $accion) {
            $this->assertTrue($rutas->contains(
                fn ($route) => $route->uri()
                        === "comision/reporte/proyecciones/{$accion}"
                    && in_array('POST', $route->methods(), true)
            ));
        }

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));
        $cierre = file_get_contents(app_path(
            'Services/Comisiones/GestorCierreProyeccionOficial.php'
        ));

        $this->assertStringContainsString('id="btnProyDecisionHistorica"', $blade);
        $this->assertStringNotContainsString('id="proyLiberacionChecklist"', $blade);
        $this->assertStringContainsString('/decision-historica', $javascript);
        $this->assertStringNotContainsString('exigirPrimerCierreControlado', $cierre);

        $controlador = file_get_contents(app_path(
            'Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php'
        ));
        $this->assertStringNotContainsString(
            "'before_or_equal:fecha_corte'",
            $controlador
        );
    }

    public function test_mora_permite_descargar_el_detalle_fiscal_de_facturas_vencidas(): void
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes());
        $this->assertTrue($rutas->contains(
            fn ($route) => $route->uri()
                    === 'comision/reporte/proyecciones/mora/exportar-facturas'
                && in_array('POST', $route->methods(), true)
        ));

        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('id="btnProyDescargarFacturasMora"', $blade);
        $this->assertStringContainsString(
            '/comision/reporte/proyecciones/mora/exportar-facturas',
            $javascript
        );
        $this->assertStringContainsString('function descargarFacturasMora(){', $javascript);
        $this->assertStringContainsString(
            "fetch('/comision/reporte/proyecciones/mora/exportar-facturas'",
            $javascript
        );
        $this->assertStringContainsString('response.blob()', $javascript);
        $this->assertLessThan(
            strpos($javascript, 'function actualizarResumenFase10()'),
            strpos($javascript, 'function descargarFacturasMora(){')
        );
    }

    public function test_mora_explica_cortes_y_muestra_evolucion_de_deuda_del_asesor(): void
    {
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));
        $controlador = file_get_contents(app_path(
            'Livewire/Comisiones/Escalado/ReportesComisionesGenerales.php'
        ));

        foreach ([
            'Día hasta el que se revisan saldos',
            'Emitidas antes de esta fecha son históricas',
            'id="proyDecisionHistoricaAccion"',
            'id="proyDecisionHistoricaTexto"',
            'No elimina las facturas vencidas',
            'id="proyDeudaAcumulada"',
            'id="proyDeudaProyectada"',
            'id="proyHistorialDeudaBody"',
        ] as $contenido) {
            $this->assertStringContainsString($contenido, $blade);
        }
        $this->assertStringContainsString('historial_deuda_usuario', $controlador);
        $this->assertStringContainsString('deuda_proyectada_antes_comision', $javascript);
        $this->assertStringContainsString(
            "decision ? 'Cambiar decisión sobre mora' : 'Decidir si aplicar la mora'",
            $javascript
        );
        $this->assertStringContainsString(
            "vigente.decision === 'incorporar'",
            $javascript
        );
        $this->assertStringNotContainsString(
            "!decision && !!(resp.simulacion || {}).bloqueada_por_historico",
            $javascript
        );
    }

    public function test_resumen_y_cierre_distinguen_decision_historica_de_exclusiones(): void
    {
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        foreach ([
            'Penalización potencial este corte',
            'Antes de la decisión sobre la cartera histórica',
            'id="proyExclusionesDecision"',
            'id="proyEstadoComisionBanner"',
            'id="proyEstadoComisionResumen"',
            'id="proyDecisionHistoricaDetalle"',
            'Decisión aplicada sobre la cartera histórica',
            'id="proyCierreMoraHistoricaPotencial"',
            'id="proyCierreMoraHistoricaAplicada"',
            'id="proyCierreMoraCorriente"',
            'id="proyFlujoDescuentoMora"',
            'Total deuda + mora aplicada',
        ] as $contenido) {
            $this->assertStringContainsString($contenido, $blade);
        }

        foreach ([
            'No hay exclusiones globales ni del período',
            'Esta decisión no es una exclusión',
            'function renderEstadoOficialComision(proyeccion)',
            'ESTADO: SIN GESTIONAR',
            'ESTADO: PRELIMINAR GUARDADA',
            'ESTADO: CERRADA',
            'ESTADO: PAGADA',
            'No aplicar la cartera histórica en este corte',
            'La mora corriente del período sí se aplicará',
            "simulacionUsuario.penalizacion_corriente_autorizada",
            "decision.decision === 'incorporar'",
            "addInput('fecha_corte'",
            "addInput('fecha_corte_historico'",
            "addInput('porcentaje'",
        ] as $contenido) {
            $this->assertStringContainsString($contenido, $javascript);
        }
    }

    public function test_generacion_muestra_progreso_real_y_paraleliza_calculos_independientes(): void
    {
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        foreach ([
            'Consultando facturas cerradas y saldos',
            'Aplicando escala, categoría de precio y roles',
            'Aplicando reglas de Política Anterior',
            'Calculando mora, exclusiones y deuda previa',
            'Consolidando totales y resultado preliminar',
        ] as $etapa) {
            $this->assertStringContainsString($etapa, $javascript);
        }
        $this->assertStringContainsString(
            'Los cálculos independientes se ejecutarán en paralelo',
            $javascript
        );
        $this->assertStringContainsString(
            "var politica = autoCalcularPoliticaAnterior();",
            $javascript
        );
        $this->assertStringContainsString(
            "var mora = cargarMoraProyeccion({silencioso:true});",
            $javascript
        );
        $this->assertStringContainsString('if(!fallos.length)', $javascript);
        $this->assertStringContainsString('Swal.close()', $javascript);
    }

    public function test_filtros_inician_con_el_ultimo_mes_calendario_completo(): void
    {
        $javascript = file_get_contents(public_path(
            'js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js'
        ));

        $this->assertStringContainsString('function ultimoMesCompleto', $javascript);
        $this->assertStringContainsString(
            'new Date(referencia.getFullYear(), referencia.getMonth() - 1, 1)',
            $javascript
        );
        $this->assertStringContainsString(
            'new Date(referencia.getFullYear(), referencia.getMonth(), 0)',
            $javascript
        );
        $this->assertStringContainsString(
            "\$('#proyFechaInicio').val(fmtDate(mesCompleto.inicio))",
            $javascript
        );
        $this->assertStringContainsString(
            "\$('#proyFechaFin').val(fmtDate(mesCompleto.fin))",
            $javascript
        );
    }

    public function test_filtros_de_proyeccion_usan_una_cuadricula_responsive(): void
    {
        $blade = file_get_contents(resource_path(
            'views/livewire/comisiones/escalado/reportes-comisiones-generales.blade.php'
        ));

        $this->assertStringContainsString('class="filter-panel proy-filter-panel', $blade);
        $this->assertStringContainsString('class="proy-filter-grid"', $blade);
        $this->assertStringContainsString('class="proy-filter-actions"', $blade);
        $this->assertStringContainsString('@media (max-width: 1199.98px)', $blade);
        $this->assertStringContainsString('@media (max-width: 767.98px)', $blade);
    }
}
