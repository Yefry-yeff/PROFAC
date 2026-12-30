<?php

namespace App\Livewire\Comisiones\Escalado;

use Livewire\Component;
use App\Models\Escalas\modelCategoriaCliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Carbon\Carbon;
use DataTables;
use Auth;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ProyeccionComisionesExport;
use App\Exports\ProyeccionComisiones15Export;
use App\Exports\Comisiones\ProyeccionNominaSheet;
use App\Exports\Comisiones\ProyeccionEspecial15NominaSheet;
use App\Exports\Comisiones\PoliticaAnteriorDetalleSheet;
use App\Exports\Comisiones\FacturasProyectadasExport;
use App\Exports\Comisiones\FacturasMoraExport;
use App\Exports\Comisiones\AnexoMoraCierreExport;
use App\Livewire\Reportes\ComisionPoliticaAnterior;
use App\Models\Comisiones\ModelComisionPeriodo;
use App\Services\Comisiones\GeneradorFacturasComision;
use App\Services\Comisiones\AplicadorRetencionesMora;
use App\Services\Comisiones\CalculadorMoraGlobalComisiones;
use App\Services\Comisiones\ConsolidadorProyeccionMora;
use App\Services\Comisiones\CuentaCorrienteAsesor;
use App\Services\Comisiones\DetectorCambiosProyeccionOficial;
use App\Services\Comisiones\GestorBorradorComisionCompleto;
use App\Services\Comisiones\GestorCicloPresentacionComisionOficial;
use App\Services\Comisiones\GestorCierreProyeccionOficial;
use App\Services\Comisiones\GestorExclusionesMora;
use App\Services\Comisiones\GestorDecisionMoraHistorica;
use App\Services\Comisiones\GestorLiberacionGradualComision;
use App\Services\Comisiones\ProcesadorComisiones;
use App\Services\Comisiones\TotalCobradoNomina;
use App\Models\Comisiones\ModelComisionMoraExclusion;
use App\Models\Comisiones\ModelComisionMoraHistoricaDecision;
use App\Models\Comisiones\ModelComisionLiberacionHito;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Models\Comisiones\ModelComisionProyeccionCierre;
use App\Models\SubMenu;
use App\Support\Comisiones\CategoriaComisionPorPrecio;
use App\Support\Comisiones\CategoriasExpoFactura;
use App\Support\Comisiones\PrecioComisionProyeccion;
use App\Support\Comisiones\ProyeccionOficial;
use App\Support\Comisiones\ProyeccionEspecial15;

class ReportesComisionesGenerales extends Component
{
    private const FACTURAS_PAGO_NETO_NOTA_CREDITO = [
        29949 => [
            'cai' => '000-001-01-00044864',
            'aplicacion_pagos_id' => 37322,
            'abono_id' => 29485,
            'nota_credito_id' => 507,
            'nota_credito_movimiento_id' => 53,
            'otro_movimiento_id' => 256,
            'fecha_pago_efectiva' => '2026-09-24',
        ],
    ];

    private const FACTURAS_AJUSTE_CENTAVOS_FECHA_PAGO = [
        29372 => [
            'cai' => '000-001-01-00044288',
            'aplicacion_pagos_id' => 37004,
            'abono_id' => 29001,
            'otro_movimiento_id' => 248,
            'fecha_pago_efectiva' => '2026-08-26',
        ],
    ];

    private const FACTURAS_POLITICA_ANTERIOR_EXCLUSIVA = [
        27811 => [
            'cai' => '000-001-01-00042727',
            'periodo' => '2026-08-01',
            'fecha_efectiva' => '2026-08-01',
        ],
    ];

    private const FACTURAS_POLITICA_ANTERIOR_PARCIAL = [
        27926 => [
            'cai' => '000-001-01-00042842',
            'periodo' => '2026-08-01',
            'fecha_efectiva' => '2026-08-01',
            'usuario_id' => 87,
            'producto_ids' => [2610, 2703],
        ],
    ];

    private function expresionFechaCierreHistorica(): string
    {
        return "CASE
                    WHEN DATE(MAX(ap.fecha_cierre_factura)) > COALESCE(MAX(DATE(ac.fecha_pago)), '1000-01-01')
                     AND (
                         (
                             COALESCE(MAX(ap.total_notas_credito), 0) > 0
                             AND EXISTS (
                                 SELECT 1
                                 FROM nota_credito nc_cierre
                                 WHERE nc_cierre.factura_id = ap.factura_id
                                   AND nc_cierre.estado_nota_id = 1
                                   AND nc_cierre.estado_rebajado IN (1, 3)
                                   AND DATE(nc_cierre.fecha_rebajado) = DATE(MAX(ap.fecha_cierre_factura))
                             )
                         )
                         OR EXISTS (
                             SELECT 1
                             FROM otros_movimientos om_cierre
                             WHERE om_cierre.factura_id = ap.factura_id
                               AND om_cierre.estado = 1
                               AND om_cierre.tipo_movimiento = 2
                               AND DATE(om_cierre.created_at) = DATE(MAX(ap.fecha_cierre_factura))
                         )
                     )
                        THEN DATE(MAX(ap.fecha_cierre_factura))
                    ELSE COALESCE(MAX(DATE(ac.fecha_pago)), DATE(MAX(ap.fecha_cierre_factura)))
                END";
    }

    private function expresionFechaCierreHistoricaDetalle(): string
    {
        return "CASE
                    WHEN DATE(MAX(ap.fecha_cierre_factura)) > COALESCE(MAX(DATE(ac.fecha_pago)), '1000-01-01')
                     AND COALESCE(MAX(ap.total_notas_credito), 0) > 0
                     AND EXISTS (
                         SELECT 1
                         FROM nota_credito nc_cierre
                         WHERE nc_cierre.factura_id = ap.factura_id
                           AND nc_cierre.estado_nota_id = 1
                           AND nc_cierre.estado_rebajado IN (1, 3)
                           AND DATE(nc_cierre.fecha_rebajado) = DATE(MAX(ap.fecha_cierre_factura))
                     )
                        THEN DATE(MAX(ap.fecha_cierre_factura))
                    ELSE COALESCE(MAX(DATE(ac.fecha_pago)), DATE(MAX(ap.fecha_cierre_factura)))
                END";
    }

    private function unirSeguimientoRetencionCierre($query)
    {
        return $query->leftJoin('factura_retencion_seguimiento as frs_cierre', function ($join) {
            $join->on('frs_cierre.factura_id', '=', 'ap.factura_id')
                ->on('frs_cierre.aplicacion_pagos_id', '=', 'ap.id')
                ->where('frs_cierre.estado', '=', 'aplicada')
                ->where('frs_cierre.fecha_resolucion', '>=', '2026-12-01 00:00:00')
                ->whereRaw('DATE(frs_cierre.fecha_resolucion) = DATE(ap.fecha_cierre_factura)');
        });
    }

    private function expresionFechaCierreProyeccion(string $fechaHistorica): string
    {
        return "COALESCE(
                    MAX(DATE(frs_cierre.fecha_resolucion)),
                    DATE(MAX(ap.fecha_comision_efectiva)),
                    {$fechaHistorica}
                )";
    }

    private function queryCierresProyeccion()
    {
        $fechaHistorica = $this->expresionFechaCierreHistorica();
        $fechaCierre = $this->expresionFechaCierreProyeccion($fechaHistorica);

        $query = DB::table('aplicacion_pagos as ap')
            ->leftJoin('abonos_creditos as ac', function ($join) {
                $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                    ->where('ac.estado_abono', '=', 1);
            });

        return $this->unirSeguimientoRetencionCierre($query)
            ->where('ap.estado', 1)
            ->where('ap.estado_cerrado', 2)
            ->where('ap.saldo', '<=', 0.0001)
            ->groupBy('ap.factura_id')
            ->selectRaw("MIN(ap.id) as aplicacion_pagos_id,
                         ap.factura_id,
                         {$fechaCierre} as fecha_pago_cierre,
                         COALESCE(DATE(MAX(ap.fecha_evento_comision)), {$fechaHistorica}) as fecha_pago_real");
    }

    private function cierresPagoNetoNotaCredito(string $fechaInicio, string $fechaFin)
    {
        return collect(self::FACTURAS_PAGO_NETO_NOTA_CREDITO)
            ->filter(function (array $config) use ($fechaInicio, $fechaFin) {
                return $config['fecha_pago_efectiva'] >= $fechaInicio
                    && $config['fecha_pago_efectiva'] <= $fechaFin;
            })
            ->map(function (array $config, int $facturaId) {
                $cierre = DB::table('factura as f')
                    ->join('aplicacion_pagos as ap', function ($join) use ($config) {
                        $join->on('ap.factura_id', '=', 'f.id')
                            ->where('ap.id', '=', $config['aplicacion_pagos_id'])
                            ->where('ap.estado', '=', 1)
                            ->where('ap.saldo', '<=', 0.0001);
                    })
                    ->join('abonos_creditos as ac', function ($join) use ($config) {
                        $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                            ->where('ac.id', '=', $config['abono_id'])
                            ->where('ac.estado_abono', '=', 1)
                            ->whereDate('ac.fecha_pago', '=', $config['fecha_pago_efectiva']);
                    })
                    ->join('nota_credito as nc', function ($join) use ($config) {
                        $join->on('nc.factura_id', '=', 'f.id')
                            ->where('nc.id', '=', $config['nota_credito_id'])
                            ->where('nc.estado_nota_id', '=', 1)
                            ->whereIn('nc.estado_rebajado', [1, 3]);
                    })
                    ->join('nota_credito_creditos as ncc', 'ncc.nota_credito_id', '=', 'nc.id')
                    ->join('nota_credito_movimientos as ncm', function ($join) use ($config) {
                        $join->on('ncm.credito_id', '=', 'ncc.id')
                            ->where('ncm.id', '=', $config['nota_credito_movimiento_id'])
                            ->where('ncm.tipo', '=', 'aplicacion')
                            ->whereColumn('ncm.aplicacion_pagos_id', 'ap.id')
                            ->whereColumn('ncm.factura_id', 'f.id');
                    })
                    ->join('otros_movimientos as om', function ($join) use ($config) {
                        $join->on('om.aplicacion_pagos_id', '=', 'ap.id')
                            ->where('om.id', '=', $config['otro_movimiento_id'])
                            ->where('om.estado', '=', 1)
                            ->where('om.tipo_movimiento', '=', 2)
                            ->whereColumn('om.factura_id', 'f.id');
                    })
                    ->where('f.id', $facturaId)
                    ->where('f.cai', $config['cai'])
                    ->select('f.id as factura_id')
                    ->first();

                if (!$cierre) {
                    return null;
                }

                $cierre->fecha_pago_cierre = $config['fecha_pago_efectiva'];
                $cierre->fecha_pago_real = $config['fecha_pago_efectiva'];
                $cierre->pago_neto_nota_credito = true;

                return $cierre;
            })
            ->filter()
            ->values();
    }

    private function cierresAjusteCentavosFechaPago(string $fechaInicio, string $fechaFin)
    {
        return collect(self::FACTURAS_AJUSTE_CENTAVOS_FECHA_PAGO)
            ->filter(function (array $config) use ($fechaInicio, $fechaFin) {
                return $config['fecha_pago_efectiva'] >= $fechaInicio
                    && $config['fecha_pago_efectiva'] <= $fechaFin;
            })
            ->map(function (array $config, int $facturaId) {
                $cierre = DB::table('factura as f')
                    ->join('aplicacion_pagos as ap', function ($join) use ($config) {
                        $join->on('ap.factura_id', '=', 'f.id')
                            ->where('ap.id', '=', $config['aplicacion_pagos_id'])
                            ->where('ap.estado', '=', 1)
                            ->where('ap.saldo', '<=', 0.0001);
                    })
                    ->join('abonos_creditos as ac', function ($join) use ($config) {
                        $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                            ->where('ac.id', '=', $config['abono_id'])
                            ->where('ac.estado_abono', '=', 1)
                            ->whereDate('ac.fecha_pago', '=', $config['fecha_pago_efectiva']);
                    })
                    ->join('otros_movimientos as om', function ($join) use ($config) {
                        $join->on('om.aplicacion_pagos_id', '=', 'ap.id')
                            ->where('om.id', '=', $config['otro_movimiento_id'])
                            ->where('om.estado', '=', 1)
                            ->where('om.tipo_movimiento', '=', 2)
                            ->whereColumn('om.factura_id', 'f.id');
                    })
                    ->where('f.id', $facturaId)
                    ->where('f.cai', $config['cai'])
                    ->select('f.id as factura_id')
                    ->first();

                if (!$cierre) {
                    return null;
                }

                $cierre->fecha_pago_cierre = $config['fecha_pago_efectiva'];
                $cierre->fecha_pago_real = $config['fecha_pago_efectiva'];
                $cierre->ajuste_centavos_fecha_pago = true;

                return $cierre;
            })
            ->filter()
            ->values();
    }

    private function esRangoExcepcionalPoliticaAnterior(string $fechaInicio, string $fechaFin): bool
    {
        return $fechaInicio === '2026-08-01' && $fechaFin === '2026-08-31';
    }

    private function configuracionPoliticaAnteriorExclusiva(int $facturaId, ?string $cai = null): ?array
    {
        $config = self::FACTURAS_POLITICA_ANTERIOR_EXCLUSIVA[$facturaId] ?? null;
        if (!$config || ($cai !== null && $cai !== $config['cai'])) {
            return null;
        }

        return $config;
    }

    private function configuracionPoliticaAnteriorParcial(int $facturaId, ?string $cai = null): ?array
    {
        $config = self::FACTURAS_POLITICA_ANTERIOR_PARCIAL[$facturaId] ?? null;
        if (!$config || ($cai !== null && $cai !== $config['cai'])) {
            return null;
        }

        return $config;
    }

    private function totalNominaComisionPorRango(string $fechaInicio, string $fechaFin, int $usuarioId = 0, int $rolId = 0): float
    {
        $fi = $fechaInicio . ' 00:00:00';
        $ff = $fechaFin . ' 23:59:59';

        $query = DB::table('facturas_comision as fc')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->whereBetween('fc.fecha_cierre_factura', [$fi, $ff])
            ->where('fc.estado_id', 1)
            ->whereNotIn('fc.factura_id', array_keys(self::FACTURAS_POLITICA_ANTERIOR_EXCLUSIVA))
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('aplicacion_pagos as ap')
                    ->whereColumn('ap.id', 'fc.aplicacion_pagos_id')
                    ->where('ap.estado', 1)
                    ->where('ap.estado_cerrado', 2)
                    ->where('ap.saldo', '<=', 0.0001);
            })
            ->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END IS NOT NULL"
            )
            ->when($usuarioId > 0, function ($q) use ($usuarioId) {
                $q->whereRaw(
                    "CASE fc.tipo_comision
                        WHEN 1 THEN f.users_id
                        WHEN 2 THEN f.users_id
                        WHEN 3 THEN f.vendedor
                        WHEN 4 THEN f.gestor_entrega
                        ELSE NULL
                    END = ?",
                    [$usuarioId]
                );
            })
            ->when($rolId > 0, function ($q) use ($rolId) {
                $q->where('fc.rol_id', $rolId);
            });

        return (float) $query->sum('fc.monto_rol');
    }

    private function resolveDetalleProductoMode(float $esperado, float $sumaRaw, float $sumaWeighted): string
    {
        $tolerance = 0.05;

        if ($esperado > 0) {
            $diffRaw = abs($sumaRaw - $esperado);
            $diffWeighted = abs($sumaWeighted - $esperado);

            if ($diffWeighted + $tolerance < $diffRaw) {
                return 'unitario';
            }

            if ($diffRaw + $tolerance < $diffWeighted) {
                return 'linea';
            }
        }

        if ($sumaWeighted > $sumaRaw + $tolerance) {
            return 'unitario';
        }

        return 'linea';
    }

    private function normalizeDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'm/d/Y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $value);
                if ($dt !== false) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // Intentar siguiente formato
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function resolveDateRange(Request $request): array
    {
        $fi = $this->normalizeDate($request->input('fechaInicio'));
        $ff = $this->normalizeDate($request->input('fechaFin'));

        if (!$fi || !$ff) {
            $today = Carbon::today()->format('Y-m-d');
            $fi = $fi ?: $today;
            $ff = $ff ?: $today;
        }

        return [$fi, $ff];
    }

    public function render()
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_PROYECCIONES);

        return view('livewire.comisiones.escalado.reportes-comisiones-generales', [
            'permisosProyeccion' => $this->permisosFlujoProyeccion(),
        ]);
    }

    /**
     * Lista de empleados para selector
     */
    public function listarEmpleados(Request $request)
    {
        $search = trim((string) $request->input('q', ''));

        $empleados = DB::table('users as u')
            ->leftJoin('rol as r', 'r.id', '=', 'u.rol_id')
            ->select('u.id', 'u.name')
            ->where('u.estado_id', 1)
            ->where(function ($q) {
                $q->whereNull('u.rol_id')
                    ->orWhere('r.estado_id', 1);
            })
            ->orderBy('u.name');

        if ($search !== '') {
            $empleados->where('u.name', 'LIKE', "%{$search}%");
        }

        return response()->json(
            $empleados
                ->distinct()
                ->limit(50)
                ->get()
        );
    }

    /**
     * Lista todos los usuarios (activos e inactivos) con su rol y estado,
     * para el selector de proyecciones donde se necesita visibilidad completa.
     */
    public function listarEmpleadosTodos(Request $request)
    {
        $search = trim((string) $request->input('q', ''));

        $query = DB::table('users as u')
            ->leftJoin('rol as r', 'r.id', '=', 'u.rol_id')
            ->selectRaw("u.id,
                         u.name,
                         COALESCE(r.nombre, 'Sin rol') AS rol_nombre,
                         CASE WHEN u.estado_id = 1 THEN 'Activo' ELSE 'Inactivo' END AS estado_label,
                         u.estado_id")
            ->orderByRaw("u.estado_id ASC, u.name ASC");

        if ($search !== '') {
            $query->where('u.name', 'LIKE', "%{$search}%");
        }

        return response()->json($query->limit(100)->get());
    }

    /**
     * Lista de roles para selector
     */
    public function listarRoles(Request $request)
    {
        $search = $request->input('q', '');

        $roles = DB::table('rol')
            ->select('id', 'nombre as name')
            ->where('nombre', 'LIKE', "%{$search}%")
            ->where('estado_id', 1)
            ->limit(20)
            ->get();

        return response()->json($roles);
    }

    /**
     * Lista de roles con parametrización activa de comisiones y habilitados para calcular.
     */
    public function listarRolesComisionables(Request $request)
    {
        $search = $request->input('q', '');

        $roles = DB::table('rol as r')
            ->join('comision_escala as ce', function ($join) {
                $join->on('ce.rol_id', '=', 'r.id')
                    ->where('ce.estado_id', 1);
            })
            ->leftJoin('comision_rol_config as crc', 'crc.rol_id', '=', 'r.id')
            ->where('r.estado_id', 1)
            ->where(function ($q) {
                $q->whereNull('crc.calcular')
                    ->orWhere('crc.calcular', 1);
            })
            ->where('r.nombre', 'LIKE', "%{$search}%")
            ->select('r.id', 'r.nombre as name')
            ->distinct()
            ->orderBy('r.nombre')
            ->limit(20)
            ->get();

        return response()->json($roles);
    }

    /**
     * Reporte de comisiones por empleado
     * Filtra comisiones ENTRE las fechas especificadas
     */
    public function reporteEmpleado(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';
        $empleadoId = $request->input('filtroEspecifico');
        $rolId = (int) $request->input('rol_id', 0);

        // Empleado es OBLIGATORIO
        if (!$empleadoId) {
            return response()->json([
                'draw' => 0,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'error' => 'Debe seleccionar un empleado'
            ]);
        }

        $query = DB::table('producto_comision as pc')
            ->join('facturas_comision as fc', 'fc.id', '=', 'pc.facturas_comision_id')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->join('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->join('producto as p', 'p.id', '=', 'pc.producto_id')
            ->leftJoin('rol as r', 'r.id', '=', 'fc.rol_id')
            ->join('users as u', function ($join) use ($empleadoId) {
                $join->where('u.id', '=', $empleadoId);
            })
            ->whereBetween('fc.fecha_cierre_factura', [$fechaInicio, $fechaFin])
            ->where('fc.estado_id', 1)
            ->where('pc.monto_comision', '>', 0)
            ->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END = ?",
                [$empleadoId]
            )
            ->select(
                'pc.id',
                'pc.id as registro_id',
                'u.id as empleado_id',
                'u.name as empleado',
                'f.cai as factura',
                'cl.nombre as cliente',
                'p.nombre as producto',
                'r.nombre as rol_comisionado',
                'pc.cantidad',
                'pc.monto_comision',
                DB::raw('DATE_FORMAT(fc.fecha_cierre_factura, "%Y-%m-%d") as fecha')
            )
            ->orderByDesc('fc.fecha_cierre_factura')
            ->orderBy('f.cai')
            ->orderBy('p.nombre');

        if ($rolId > 0) {
            $query->where('fc.rol_id', $rolId);
        }

        return DataTables::of($query)->make(true);
    }

    /**
     * Reporte de comisiones por rol
     * Filtra comisiones ENTRE las fechas especificadas
     */
    public function reporteRol(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';
        $rolId = $request->input('filtroEspecifico');
        $empleadoId = (int) $request->input('empleado_id', 0);

        $subquery = DB::table('facturas_comision as fc')
            ->join('rol as r', 'r.id', '=', 'fc.rol_id')
            ->joinSub(
                DB::table('comision_empleado as ce2')
                    ->select('ce2.*')
                    ->whereRaw('ce2.id = (
                        SELECT MAX(ce3.id)
                        FROM comision_empleado ce3
                        WHERE ce3.rol_id = ce2.rol_id
                          AND ce3.estado_id = 1
                          AND YEAR(ce3.mes_comision) = YEAR(ce2.mes_comision)
                          AND MONTH(ce3.mes_comision) = MONTH(ce2.mes_comision)
                    )'),
                'ce',
                function($join) {
                    $join->on('ce.rol_id', '=', 'fc.rol_id')
                         ->whereRaw('YEAR(ce.mes_comision) = YEAR(fc.fecha_cierre_factura)')
                         ->whereRaw('MONTH(ce.mes_comision) = MONTH(fc.fecha_cierre_factura)')
                         ->where('ce.estado_id', '=', 1);
                }
            )
            ->join('users as u', 'u.id', '=', 'ce.users_comision')
            ->whereBetween('fc.fecha_cierre_factura', [$fechaInicio, $fechaFin])
            ->where('fc.estado_id', 1)
            ->where('r.estado_id', 1)
            ->select(
                'r.id as rol_id',
                'r.nombre as rol',
                'u.id as user_id',
                'u.name as empleado',
                'fc.id as factura_id',
                'fc.monto_rol'
            );

        if ($rolId) {
            $subquery->where('r.id', $rolId);
        }
        if ($empleadoId > 0) {
            $subquery->where('u.id', $empleadoId);
        }

        $query = DB::table(DB::raw("({$subquery->toSql()}) as sub"))
            ->mergeBindings($subquery)
            ->select(
                DB::raw('CONCAT(sub.rol_id, "-", sub.user_id) as id'),
                'sub.rol',
                'sub.empleado',
                DB::raw('SUM(sub.monto_rol) as total_comisiones'),
                DB::raw('COUNT(DISTINCT sub.factura_id) as num_facturas')
            )
            ->groupBy('sub.rol_id', 'sub.rol', 'sub.user_id', 'sub.empleado');

        return DataTables::of($query)->make(true);
    }

    /**
     * Reporte general de comisiones por usuario
     * Filtra comisiones ENTRE las fechas especificadas
     */
    public function reporteUsuarios(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';

        $subquery = DB::table('facturas_comision as fc')
            ->join('rol as r', 'r.id', '=', 'fc.rol_id')
            ->joinSub(
                DB::table('comision_empleado as ce2')
                    ->select('ce2.*')
                    ->whereRaw('ce2.id = (
                        SELECT MAX(ce3.id)
                        FROM comision_empleado ce3
                        WHERE ce3.rol_id = ce2.rol_id
                          AND ce3.estado_id = 1
                          AND YEAR(ce3.mes_comision) = YEAR(ce2.mes_comision)
                          AND MONTH(ce3.mes_comision) = MONTH(ce2.mes_comision)
                    )'),
                'ce',
                function($join) {
                    $join->on('ce.rol_id', '=', 'fc.rol_id')
                         ->whereRaw('YEAR(ce.mes_comision) = YEAR(fc.fecha_cierre_factura)')
                         ->whereRaw('MONTH(ce.mes_comision) = MONTH(fc.fecha_cierre_factura)')
                         ->where('ce.estado_id', '=', 1);
                }
            )
            ->join('users as u', 'u.id', '=', 'ce.users_comision')
            ->join('producto_comision as pc', 'pc.facturas_comision_id', '=', 'fc.id')
            ->whereBetween('fc.fecha_cierre_factura', [$fechaInicio, $fechaFin])
            ->where('fc.estado_id', 1)
            ->where('r.estado_id', 1)
            ->select(
                'u.id as user_id',
                'u.name as usuario',
                'r.id as rol_id',
                'r.nombre as rol',
                'fc.id as factura_id',
                'fc.monto_rol',
                'pc.producto_id'
            );

        $query = DB::table(DB::raw("({$subquery->toSql()}) as sub"))
            ->mergeBindings($subquery)
            ->select(
                'sub.user_id as id',
                'sub.usuario',
                'sub.rol',
                DB::raw('SUM(sub.monto_rol) as total_comisiones'),
                DB::raw('COUNT(DISTINCT sub.factura_id) as num_facturas'),
                DB::raw('COUNT(DISTINCT sub.producto_id) as num_productos')
            )
            ->groupBy('sub.user_id', 'sub.usuario', 'sub.rol_id', 'sub.rol');

        return DataTables::of($query)->make(true);
    }

    /**
     * Reporte general de comisiones por producto
     * Filtra comisiones ENTRE las fechas especificadas
     */
    public function reporteProductos(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $query = DB::table('producto_comision as pc')
            ->join('facturas_comision as fc', 'fc.id', '=', 'pc.facturas_comision_id')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->join('producto as p', 'p.id', '=', 'pc.producto_id')
            ->whereBetween('fc.fecha_cierre_factura', [$fechaInicio, $fechaFin])
            ->where('fc.estado_id', 1)
            ->select(
                'p.id',
                'p.nombre as producto',
                'p.codigo_barra',
                DB::raw('MAX(pc.cantidad) as cantidad_vendida'),
                DB::raw('SUM(pc.cantidad * pc.monto_comision) as total_comisiones')
            )
            ->groupBy('p.id', 'p.nombre', 'p.codigo_barra');

        if ($rolId > 0) {
            $query->where('fc.rol_id', $rolId);
        }
        if ($empleadoId > 0) {
            $query->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END = ?",
                [$empleadoId]
            );
        }

        return DataTables::of($query)->make(true);
    }

    /**
     * Reporte general de comisiones por factura
     * Filtra comisiones ENTRE las fechas especificadas
     */
    public function reporteFacturas(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $query = DB::table('facturas_comision as fc')
            ->joinSub(
                DB::table('comision_empleado as ce2')
                    ->select('ce2.*')
                    ->whereRaw('ce2.id = (
                        SELECT MAX(ce3.id)
                        FROM comision_empleado ce3
                        WHERE ce3.rol_id = ce2.rol_id
                          AND ce3.estado_id = 1
                          AND YEAR(ce3.mes_comision) = YEAR(ce2.mes_comision)
                          AND MONTH(ce3.mes_comision) = MONTH(ce2.mes_comision)
                    )'),
                'ce',
                function($join) {
                    $join->on('ce.rol_id', '=', 'fc.rol_id')
                         ->whereRaw('YEAR(ce.mes_comision) = YEAR(fc.fecha_cierre_factura)')
                         ->whereRaw('MONTH(ce.mes_comision) = MONTH(fc.fecha_cierre_factura)')
                         ->where('ce.estado_id', '=', 1);
                }
            )
            ->join('users as u', 'u.id', '=', 'ce.users_comision')
            ->join('factura as v', 'v.id', '=', 'fc.factura_id')
            ->join('cliente as cl', 'cl.id', '=', 'v.cliente_id')
            ->whereBetween('fc.fecha_cierre_factura', [$fechaInicio, $fechaFin])
            ->where('fc.estado_id', 1)
            ->select(
                DB::raw('CONCAT(fc.id, "-", u.id) as id'),
                'v.cai as factura',
                'cl.nombre as cliente',
                'u.name as empleado',
                'v.total as total_venta',
                'fc.monto_rol as total_comision',
                DB::raw('DATE_FORMAT(fc.fecha_cierre_factura, "%Y-%m-%d") as fecha')
            );

        if ($rolId > 0) {
            $query->where('fc.rol_id', $rolId);
        }
        if ($empleadoId > 0) {
            $query->where('u.id', $empleadoId);
        }

        return DataTables::of($query)->make(true);
    }

    /**
     * KPIs del dashboard para el período seleccionado
     */
    public function stats(Request $request)
    {
        [$fiDate, $ffDate] = $this->resolveDateRange($request);
        $fi    = $fiDate . ' 00:00:00';
        $ff    = $ffDate . ' 23:59:59';
        $fiMes = date('Y-m-01', strtotime($fiDate));
        $ffMes = date('Y-m-01', strtotime($ffDate));
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $baseCE = DB::table('comision_empleado as ce')
            ->whereBetween('ce.mes_comision', [$fiMes, $ffMes])
            ->where('ce.estado_id', 1);
        if ($empleadoId > 0) {
            $baseCE->where('ce.users_comision', $empleadoId);
        }
        if ($rolId > 0) {
            $baseCE->where('ce.rol_id', $rolId);
        }

        $totalComision = (float) (clone $baseCE)->sum('ce.comision_acumulada');

        $totalEmpleados = (clone $baseCE)
            ->distinct('ce.users_comision')
            ->count('ce.users_comision');

        $fcMap = DB::table('facturas_comision as fc')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->whereBetween('fc.fecha_cierre_factura', [$fi, $ff])
            ->where('fc.estado_id', 1)
            ->selectRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END as user_id,
                 fc.factura_id"
            );

        if ($empleadoId > 0) {
            $fcMap->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END = ?",
                [$empleadoId]
            );
        }
        if ($rolId > 0) {
            $fcMap->where('fc.rol_id', $rolId);
        }

        $totalFacturas = DB::table(DB::raw("({$fcMap->toSql()}) as fm"))
            ->mergeBindings($fcMap)
            ->whereNotNull('fm.user_id')
            ->distinct('fm.factura_id')
            ->count('fm.factura_id');

        $retencionQuery = DB::table('retencion_mora_log')
            ->whereBetween('fecha_aplicacion', [date('Y-m-d', strtotime($fi)), date('Y-m-d', strtotime($ff))]);
        if ($empleadoId > 0) {
            $retencionQuery->where('user_id', $empleadoId);
        }
        if ($rolId > 0) {
            $retencionQuery->where('rol_id', $rolId);
        }
        $totalRetenido = (float) $retencionQuery->sum('monto_retenido');

        $revRows = DB::table('comision_reversiones')
            ->whereBetween('created_at', [$fi, $ff])
            ->select('comisiones_revertidas')
            ->get();

        $totalRevertido = 0.0;
        foreach ($revRows as $row) {
            if (empty($row->comisiones_revertidas)) {
                continue;
            }
            $items = json_decode($row->comisiones_revertidas, true);
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $it) {
                if ($empleadoId > 0 && (int) ($it['usuario_id'] ?? 0) !== $empleadoId) {
                    continue;
                }
                if ($rolId > 0 && (int) ($it['rol_id'] ?? 0) !== $rolId) {
                    continue;
                }
                $totalRevertido += (float) ($it['monto_revertido'] ?? 0);
            }
        }

        $totalRevertido = round($totalRevertido, 2);

        return response()->json([
            'total_comision'   => number_format($totalComision, 2),
            'total_facturas'   => $totalFacturas,
            'total_empleados'  => $totalEmpleados,
            'total_retenido'   => number_format($totalRetenido, 2),
            'total_revertido'  => number_format($totalRevertido, 2),
        ]);
    }

    /**
     * Nómina consolidada: un registro por empleado + mes.
     */
    public function reporteNomina(Request $request)
    {
        [$fiDate, $ffDate] = $this->resolveDateRange($request);
        $fiFecha = $fiDate . ' 00:00:00';
        $ffFecha = $ffDate . ' 23:59:59';
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId      = (int) $request->input('rol_id', 0);

        $nominaBase = DB::table('facturas_comision as fc')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->leftJoin('rol as r', 'r.id', '=', 'fc.rol_id')
            ->whereBetween('fc.fecha_cierre_factura', [$fiFecha, $ffFecha])
            ->where('fc.estado_id', 1)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('aplicacion_pagos as ap')
                    ->whereColumn('ap.id', 'fc.aplicacion_pagos_id')
                    ->where('ap.estado', 1)
                    ->where('ap.estado_cerrado', 2)
                    ->where('ap.saldo', '<=', 0.0001);
            })
            ->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END IS NOT NULL"
            )
            ->when($empleadoId > 0, function ($q) use ($empleadoId) {
                $q->whereRaw(
                    "CASE fc.tipo_comision
                        WHEN 1 THEN f.users_id
                        WHEN 2 THEN f.users_id
                        WHEN 3 THEN f.vendedor
                        WHEN 4 THEN f.gestor_entrega
                        ELSE NULL
                    END = ?",
                    [$empleadoId]
                );
            })
            ->when($rolId > 0, function ($q) use ($rolId) {
                $q->where('fc.rol_id', $rolId);
            })
            ->groupByRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END,
                 DATE_FORMAT(fc.fecha_cierre_factura, '%Y-%m-01')"
            )
            ->selectRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END as users_comision,
                 DATE_FORMAT(fc.fecha_cierre_factura, '%Y-%m-01') as mes_comision,
                 COUNT(DISTINCT fc.rol_id) as roles_cantidad,
                 GROUP_CONCAT(DISTINCT r.nombre ORDER BY r.nombre SEPARATOR ', ') as roles_nombres,
                 COUNT(DISTINCT fc.factura_id) as facturas_comisionadas,
                 ROUND(SUM(fc.monto_rol), 2) as comision_total"
            );

        $query = DB::query()
            ->fromSub($nominaBase, 'n')
            ->join('users as u', 'u.id', '=', 'n.users_comision')
            ->selectRaw(
                "CONCAT(n.users_comision, '-', DATE_FORMAT(n.mes_comision, '%Y-%m')) as id,
                 n.users_comision as empleado_id,
                 u.name as empleado,
                 DATE_FORMAT(n.mes_comision, '%Y-%m') as mes_clave,
                 CONCAT(
                    ELT(MONTH(n.mes_comision), 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'),
                    ' ', YEAR(n.mes_comision)
                 ) as mes,
                 n.roles_cantidad,
                 COALESCE(n.roles_nombres, '') as roles_nombres,
                 COALESCE(n.facturas_comisionadas, 0) as facturas_comisionadas,
                 COALESCE(n.comision_total, 0) as comision_total"
            )
            ->orderByDesc('n.mes_comision')
            ->orderBy('u.name');

        $rows = $query->get()->map(function ($row) {
            return [
                'id'                    => (string) $row->id,
                'empleado_id'           => (int) $row->empleado_id,
                'empleado'              => (string) $row->empleado,
                'mes_clave'             => (string) $row->mes_clave,
                'mes'                   => (string) $row->mes,
                'roles_cantidad'        => (int) $row->roles_cantidad,
                'roles_nombres'         => (string) ($row->roles_nombres ?? ''),
                'facturas_comisionadas' => (int) $row->facturas_comisionadas,
                'comision_total'        => (float) $row->comision_total,
            ];
        })->values();

        $recordsTotal = $rows->count();

        $search = trim((string) $request->input('search.value', ''));
        if ($search !== '') {
            $needle = mb_strtolower($search, 'UTF-8');
            $rows = $rows->filter(function (array $row) use ($needle) {
                $haystack = mb_strtolower(implode(' ', [
                    $row['empleado'],
                    $row['mes_clave'],
                    $row['mes'],
                    $row['roles_nombres'],
                    (string) $row['facturas_comisionadas'],
                    number_format((float) $row['comision_total'], 2, '.', ''),
                ]), 'UTF-8');

                return str_contains($haystack, $needle);
            })->values();
        }

        $recordsFiltered = $rows->count();

        $orderCol = (int) $request->input('order.0.column', 3);
        $orderDir = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $orderMap = [
            1 => 'empleado',
            2 => 'roles_cantidad',
            3 => 'mes_clave',
            4 => 'facturas_comisionadas',
            5 => 'comision_total',
        ];

        $sortKey = $orderMap[$orderCol] ?? 'mes_clave';
        $rows = $rows->sort(function (array $a, array $b) use ($sortKey, $orderDir) {
            $va = $a[$sortKey] ?? null;
            $vb = $b[$sortKey] ?? null;

            if (is_numeric($va) && is_numeric($vb)) {
                $cmp = ((float) $va <=> (float) $vb);
            } else {
                $cmp = strnatcasecmp((string) $va, (string) $vb);
            }

            return $orderDir === 'asc' ? $cmp : -$cmp;
        })->values();

        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);
        if ($length < 0) {
            $length = $recordsFiltered;
        }

        $data = $rows->slice($start, $length)->values()->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    /**
     * Detalle de nómina por empleado + mes.
     * Incluye activas y revertidas para trazabilidad de estado.
     */
    public function detalleNomina(Request $request)
    {
        $empleadoId = (int) $request->input('empleado_id', 0);
        $mesClave   = trim((string) $request->input('mes_clave', '')); // YYYY-MM

        if ($empleadoId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $mesClave)) {
            return response()->json(['data' => []]);
        }

        [$fi, $ff] = $this->resolveDateRange($request);

        $mesInicioDt = Carbon::parse($mesClave . '-01 00:00:00');
        $mesFinDt    = Carbon::parse($mesClave . '-01')->endOfMonth()->setTime(23, 59, 59);
        $filtroInicioDt = Carbon::parse($fi . ' 00:00:00');
        $filtroFinDt    = Carbon::parse($ff . ' 23:59:59');

        // Intersección: detalle del mes seleccionado respetando el rango global filtrado.
        $inicioConsultaDt = $mesInicioDt->greaterThan($filtroInicioDt) ? $mesInicioDt : $filtroInicioDt;
        $finConsultaDt    = $mesFinDt->lessThan($filtroFinDt) ? $mesFinDt : $filtroFinDt;

        if ($inicioConsultaDt->greaterThan($finConsultaDt)) {
            return response()->json(['data' => []]);
        }

        $mesInicio = $inicioConsultaDt->format('Y-m-d H:i:s');
        $mesFin    = $finConsultaDt->format('Y-m-d H:i:s');
        $mesBase   = $mesClave . '-01';

        // Nota: el consolidado de nómina se arma desde facturas_comision.
        // No filtrar por comision_empleado aquí, porque las filas con comisión final 0
        // (por retención total) pueden no tener acumulado y aun así deben verse en detalle.

        $detalles = DB::table('facturas_comision as fc')
            ->join('factura as f', 'f.id', '=', 'fc.factura_id')
            ->join('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('rol as r', 'r.id', '=', 'fc.rol_id')
            ->whereBetween('fc.fecha_cierre_factura', [$mesInicio, $mesFin])
            ->where('fc.estado_id', 1)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('aplicacion_pagos as ap')
                    ->whereColumn('ap.id', 'fc.aplicacion_pagos_id')
                    ->where('ap.estado', 1)
                    ->where('ap.estado_cerrado', 2)
                    ->where('ap.saldo', '<=', 0.0001);
            })
            ->whereRaw(
                "CASE fc.tipo_comision
                    WHEN 1 THEN f.users_id
                    WHEN 2 THEN f.users_id
                    WHEN 3 THEN f.vendedor
                    WHEN 4 THEN f.gestor_entrega
                    ELSE NULL
                 END = ?",
                [$empleadoId]
            )
            ->selectRaw(
                "fc.id,
                 f.cai as factura,
                 cl.nombre as cliente,
                 DATE_FORMAT(fc.fecha_cierre_factura, '%Y-%m-%d') as fecha_cierre,
                 r.nombre as rol_comisionado,
                 fc.estado_id,
                 COALESCE(fc.retencion_mora_monto, 0) as retencion_aplicada,
                 COALESCE(fc.monto_rol, 0) as comision_final,
                 ROUND(COALESCE(fc.monto_rol, 0) + COALESCE(fc.retencion_mora_monto, 0), 4) as comision_original"
            )
            ->orderByDesc('fc.fecha_cierre_factura')
            ->get();

        $facturaIds = $detalles->pluck('id')->all();

        $observacionesPorFc = [];
        if (!empty($facturaIds)) {
            $reversiones = DB::table('comision_reversiones')
                ->whereRaw("DATE_FORMAT(created_at, '%Y-%m') = ?", [$mesClave])
                ->whereNotNull('comisiones_revertidas')
                ->get(['motivo', 'comisiones_revertidas']);

            foreach ($reversiones as $rev) {
                $items = json_decode($rev->comisiones_revertidas, true);
                if (!is_array($items)) {
                    continue;
                }
                foreach ($items as $it) {
                    $fcId = (int) ($it['facturas_comision_id'] ?? 0);
                    if ($fcId <= 0) {
                        continue;
                    }
                    if (!isset($observacionesPorFc[$fcId])) {
                        $observacionesPorFc[$fcId] = [];
                    }
                    if (!empty($rev->motivo)) {
                        $observacionesPorFc[$fcId][] = $rev->motivo;
                    }
                }
            }
        }

        $resumenProductosPorFc = [];
        $detalleProductosPorFc = [];
        if (!empty($facturaIds)) {
            $comisionOriginalEsperadaPorFc = $detalles
                ->mapWithKeys(fn($row) => [(int) $row->id => (float) $row->comision_original])
                ->all();

            $lineas = DB::table('producto_comision as pc')
                ->join('facturas_comision as fc', 'fc.id', '=', 'pc.facturas_comision_id')
                ->join('factura as f', 'f.id', '=', 'fc.factura_id')
                ->join('cliente as cl', 'cl.id', '=', 'f.cliente_id')
                ->leftJoin('producto as p', 'p.id', '=', 'pc.producto_id')
                ->leftJoin('precios_producto_carga as ppc', 'ppc.id', '=', 'pc.precios_producto_carga_id')
                ->leftJoin('categoria_precios as cp', 'cp.id', '=', 'ppc.categoria_precios_id')
                ->leftJoin('cliente_categoria_escala as cce', 'cce.id', '=', 'cl.cliente_categoria_escala_id')
                ->whereIn('pc.facturas_comision_id', $facturaIds)
                ->selectRaw(
                    "pc.facturas_comision_id as fc_id,
                     pc.producto_id,
                     p.nombre as producto_nombre,
                     cp.nombre as escala_precio_nombre,
                     cce.nombre_categoria as categoria_cliente_escala_nombre,
                     ppc.categoria_precios_id,
                     COALESCE(pc.cantidad, 0) as cantidad,
                     COALESCE(pc.precio_venta, 0) as precio_unitario,
                     COALESCE(pc.precio_venta, 0) as precio_venta,
                     COALESCE(pc.monto_comision, 0) as monto_comision"
                )
                ->orderBy('pc.facturas_comision_id')
                ->orderBy('p.nombre')
                ->get();

            foreach ($lineas->groupBy('fc_id') as $fcId => $lineasFactura) {
                $fcId = (int) $fcId;
                if (!isset($resumenProductosPorFc[$fcId])) {
                    $resumenProductosPorFc[$fcId] = [];
                }

                // Consolidar duplicados históricos por producto+precio+escala dentro de la misma factura_comision.
                // Esto evita mostrar renglones repetidos cuando existen múltiples inserts idénticos en producto_comision.
                $lineasConsolidadas = collect($lineasFactura)
                    ->groupBy(function ($ln) {
                        return implode('|', [
                            (int) ($ln->producto_id ?? 0),
                            (int) ($ln->categoria_precios_id ?? 0),
                            (string) ($ln->precio_venta ?? '0'),
                            (string) ($ln->monto_comision ?? '0'),
                        ]);
                    })
                    ->map(function ($grupo) {
                        $base = clone $grupo->first();
                        $base->cantidad = $grupo->sum(function ($item) {
                            return (float) ($item->cantidad ?? 0);
                        });
                        return $base;
                    })
                    ->values();

                $sumaRaw = 0.0;
                $sumaWeighted = 0.0;

                foreach ($lineasConsolidadas as $lineaFactura) {
                    $cantidad = (float) $lineaFactura->cantidad;
                    $montoRaw = (float) $lineaFactura->monto_comision;
                    $sumaRaw += $montoRaw;
                    $sumaWeighted += $montoRaw * $cantidad;
                }

                $modoMonto = $this->resolveDetalleProductoMode(
                    (float) ($comisionOriginalEsperadaPorFc[$fcId] ?? 0),
                    $sumaRaw,
                    $sumaWeighted
                );

                foreach ($lineasConsolidadas as $ln) {
                    $cantidad = (float) $ln->cantidad;
                    $precioUnitario = (float) $ln->precio_unitario;
                    $precioVenta = (float) $ln->precio_venta;
                    $montoRaw = (float) $ln->monto_comision;
                    $baseComisionable = round($cantidad * $precioVenta, 2);
                    $montoNormalizado = $modoMonto === 'unitario'
                        ? round($montoRaw * $cantidad, 2)
                        : round($montoRaw, 2);
                    $porcentajeHistorico = $baseComisionable > 0
                        ? round(($montoNormalizado / $baseComisionable) * 100, 2)
                        : 0.0;

                    $cantidadFmt = rtrim(rtrim(number_format($cantidad, 2, '.', ''), '0'), '.');
                    if ($cantidadFmt === '') {
                        $cantidadFmt = '0';
                    }

                    $productoNombre = $ln->producto_nombre;
                    if (empty($productoNombre)) {
                        $productoNombre = 'Producto #' . (int) $ln->producto_id;
                    }

                    $escalaNombre = $ln->escala_precio_nombre;
                    if (empty($escalaNombre)) {
                        $catId = (int) ($ln->categoria_precios_id ?? 0);
                        $escalaNombre = $catId > 0 ? ('Categoria #' . $catId) : 'Sin categoria';
                    }

                    $categoriaClienteEscala = $ln->categoria_cliente_escala_nombre;
                    if (empty($categoriaClienteEscala)) {
                        $categoriaClienteEscala = 'Sin categoria cliente';
                    }

                    if (!isset($detalleProductosPorFc[$fcId])) {
                        $detalleProductosPorFc[$fcId] = [];
                    }

                    $detalleProductosPorFc[$fcId][] = [
                        'producto' => $productoNombre,
                        'categoria_cliente_escala' => $categoriaClienteEscala,
                        'categoria_precio_vendida' => $escalaNombre,
                        'porcentaje_comision' => $porcentajeHistorico,
                        'cantidad' => $cantidad,
                        'precio_unitario' => round($precioUnitario, 2),
                        'precio_venta' => round($precioVenta, 2),
                        'base_comisionable' => $baseComisionable,
                        'fuente_base_comisionable' => 'Cantidad x Precio venta (producto_comision)',
                        'comision' => $montoNormalizado,
                    ];

                    $resumenProductosPorFc[$fcId][] =
                        $productoNombre
                        . ' | Escala: ' . $escalaNombre
                        . ' | %: ' . number_format($porcentajeHistorico, 2)
                        . ' | Cant: ' . $cantidadFmt
                        . ' | Precio Escala: L. ' . number_format($precioVenta, 2)
                        . ' | Base: L. ' . number_format($baseComisionable, 2)
                        . ' | Comisión: L. ' . number_format($montoNormalizado, 2);
                }
            }
        }

        $baseComisionablePorFc = [];
        foreach ($detalleProductosPorFc as $fcId => $items) {
            $baseComisionablePorFc[(int) $fcId] = (float) collect($items)->sum(function ($item) {
                return (float) ($item['base_comisionable'] ?? 0);
            });
        }

        $data = $detalles->map(function ($row) use ($observacionesPorFc, $resumenProductosPorFc, $detalleProductosPorFc, $baseComisionablePorFc) {
            $obs = $observacionesPorFc[(int) $row->id] ?? [];
            $obs = array_values(array_unique($obs));
            $resumenProductos = $resumenProductosPorFc[(int) $row->id] ?? [];
            $detalleProductos = $detalleProductosPorFc[(int) $row->id] ?? [];

            return [
                'id'                 => (int) $row->id,
                'factura'            => $row->factura,
                'cliente'            => $row->cliente,
                'fecha_cierre'       => $row->fecha_cierre,
                'rol_comisionado'    => $row->rol_comisionado,
                'comision_original'  => (float) $row->comision_original,
                'retencion_aplicada' => (float) $row->retencion_aplicada,
                'comision_final'     => (float) $row->comision_final,
                'base_comisionable'  => (float) ($baseComisionablePorFc[(int) $row->id] ?? 0),
                'fuente_base_comisionable' => !empty($detalleProductos)
                    ? 'Suma de (Cantidad x Precio venta) de líneas en producto_comision'
                    : 'Sin líneas de detalle para calcular base',
                'resumen_productos'  => !empty($resumenProductos) ? implode("\n", $resumenProductos) : null,
                'detalle_productos'  => $detalleProductos,
                'estado'             => (int) $row->estado_id === 1 ? 'ACTIVA' : 'REVERTIDA',
                'observacion_reversa'=> !empty($obs) ? implode(' | ', $obs) : null,
            ];
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Proyección unificada de comisiones (Asesor, Teleasesor y Gestor de Entrega).
     *
     * Reglas:
     * - Facturas con pago/cierre registrado en CxC dentro del rango solicitado.
     * - Facturas cerradas: estado_cerrado = 2 o saldo <= 0.
     * - Base comisionable unitaria: cantidad * precio_unidad.
     * - Base comisionable: cantidad * COALESCE(precioSeleccionado, precio_unidad).
     * - Excluir y reportar facturas no aplicables por faltantes de escala o líneas inválidas.
     */
    private function indexarCantidadesDevueltas($lineas): array
    {
        $cantidades = ['exactas' => [], 'por_precio' => []];

        foreach ($lineas as $linea) {
            $base = $linea->producto_id . '|' . $linea->seccion_id . '|' . $linea->unidad_medida_venta_id;
            if (!empty($linea->precios_producto_carga_id)) {
                $clave = $base . '|' . $linea->precios_producto_carga_id;
                $cantidades['exactas'][$clave] = ($cantidades['exactas'][$clave] ?? 0) + (float) $linea->cantidad;
                continue;
            }

            $clave = $base . '|' . number_format((float) $linea->precio_unidad, 4, '.', '');
            $cantidades['por_precio'][$clave] = ($cantidades['por_precio'][$clave] ?? 0) + (float) $linea->cantidad;
        }

        return $cantidades;
    }

    private function cantidadComisionableTrasDevoluciones(object $linea, array &$cantidades): float
    {
        $cantidadVendida = max((float) ($linea->cantidad ?? 0), 0);
        $base = $linea->producto_id . '|' . $linea->seccion_id . '|' . $linea->unidad_medida_venta_id;
        $claveExacta = $base . '|' . $linea->precios_producto_carga_id;
        $clavePrecio = $base . '|' . number_format((float) $linea->precio_unidad, 4, '.', '');

        $devueltaExacta = min($cantidadVendida, (float) ($cantidades['exactas'][$claveExacta] ?? 0));
        $cantidades['exactas'][$claveExacta] = max(
            0,
            (float) ($cantidades['exactas'][$claveExacta] ?? 0) - $devueltaExacta
        );

        $pendiente = $cantidadVendida - $devueltaExacta;
        $devueltaPorPrecio = min($pendiente, (float) ($cantidades['por_precio'][$clavePrecio] ?? 0));
        $cantidades['por_precio'][$clavePrecio] = max(
            0,
            (float) ($cantidades['por_precio'][$clavePrecio] ?? 0) - $devueltaPorPrecio
        );

        return max($cantidadVendida - $devueltaExacta - $devueltaPorPrecio, 0);
    }

    private function consolidarFilasPoliticaAnterior($filasExcluidas, int $usuarioId)
    {
        return collect($filasExcluidas)
            ->filter(function ($row) use ($usuarioId) {
                $capacidad = mb_strtoupper(trim((string) ($row['capacidad'] ?? '')), 'UTF-8');
                $rolId = (int) ($row['rol_id'] ?? 0);

                return ($row['elegible_politica_anterior'] ?? true) !== false
                    && (int) ($row['usuario_id'] ?? 0) === $usuarioId
                    && ($rolId === 2 || in_array($capacidad, ['ASESOR', 'VENDEDOR', 'VENTAS'], true));
            })
            ->groupBy(fn($row) => (int) ($row['factura_id'] ?? 0))
            ->map(function ($lineas) {
                $fila = $lineas->first();
                $productoIds = $lineas
                    ->flatMap(function ($linea) {
                        $ids = collect($linea['producto_ids_politica_anterior'] ?? []);
                        $productoId = (int) ($linea['producto_id'] ?? 0);

                        return $productoId > 0 ? $ids->push($productoId) : $ids;
                    })
                    ->map(fn($id) => (int) $id)
                    ->filter(fn($id) => $id > 0)
                    ->unique()
                    ->values()
                    ->all();

                $fila['producto_ids_politica_anterior'] = $productoIds;

                return $fila;
            })
            ->filter(fn($row, $facturaId) => (int) $facturaId > 0)
            ->values();
    }

    public function reporteProyecciones(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION);
        [$fi, $ff] = $this->resolveDateRange($request);
        $usuarioId = (int) $request->input('usuario_id', 0);
        $rolIdFiltro = (int) $request->input('rol_id', 0);
        $totalNomina = round($this->totalNominaComisionPorRango($fi, $ff, $usuarioId, $rolIdFiltro), 4);

        $facturaIdsExcepcion = array_keys(self::FACTURAS_POLITICA_ANTERIOR_EXCLUSIVA);
        $facturaIdsExcepcionAgosto = array_values(array_unique(array_merge(
            $facturaIdsExcepcion,
            array_keys(self::FACTURAS_POLITICA_ANTERIOR_PARCIAL)
        )));
        $facturaIdsFechaEfectivaExcepcional = array_values(array_unique(array_merge(
            array_keys(self::FACTURAS_PAGO_NETO_NOTA_CREDITO),
            array_keys(self::FACTURAS_AJUSTE_CENTAVOS_FECHA_PAGO)
        )));
        $cierres = $this->queryCierresProyeccion()
            ->whereNotIn('ap.factura_id', array_values(array_unique(array_merge(
                $facturaIdsExcepcion,
                $facturaIdsFechaEfectivaExcepcional
            ))))
            ->havingRaw('fecha_pago_cierre IS NOT NULL')
            ->havingBetween('fecha_pago_cierre', [$fi, $ff])
            ->get();

        $cierres = $cierres
            ->concat($this->cierresPagoNetoNotaCredito($fi, $ff))
            ->concat($this->cierresAjusteCentavosFechaPago($fi, $ff))
            ->unique('factura_id')
            ->values();

        if ($this->esRangoExcepcionalPoliticaAnterior($fi, $ff)) {
            $cierresExcepcionales = $this->queryCierresProyeccion()
                ->whereIn('ap.factura_id', $facturaIdsExcepcionAgosto)
                ->havingRaw('fecha_pago_cierre IS NOT NULL')
                ->get()
                ->map(function ($cierre) {
                    $facturaId = (int) $cierre->factura_id;
                    $config = $this->configuracionPoliticaAnteriorExclusiva($facturaId)
                        ?? $this->configuracionPoliticaAnteriorParcial($facturaId);
                    $cierre->fecha_pago_real = (string) $cierre->fecha_pago_cierre;
                    $cierre->fecha_pago_cierre = (string) $config['fecha_efectiva'];
                    $cierre->periodo_politica_anterior = (string) $config['periodo'];
                    if (isset(self::FACTURAS_POLITICA_ANTERIOR_EXCLUSIVA[$facturaId])) {
                        $cierre->politica_anterior_exclusiva = true;
                    } else {
                        $cierre->politica_anterior_parcial = true;
                        $cierre->producto_ids_politica_anterior = $config['producto_ids'];
                    }

                    return $cierre;
                });

            $cierres = $cierres->concat($cierresExcepcionales)->unique('factura_id')->values();
        }

        if ($cierres->isEmpty()) {
            return response()->json([
                'data' => [],
                'excluidas' => [],
                'oficial' => ProyeccionOficial::consolidar([]),
                'totales' => [
                    'facturas_proyectadas' => 0,
                    'registros_proyectados' => 0,
                    'base_unitaria_total' => 0,
                    'base_comisionable_total' => 0,
                    'comision_proyectada_total' => $totalNomina,
                    'comision_recalculada_total' => 0,
                    'facturas_excluidas' => 0,
                    'registros_excluidos' => 0,
                ],
            ]);
        }

        $cierresPorFactura = $cierres->keyBy('factura_id');
        $facturaIds = $cierres->pluck('factura_id')->map(fn($v) => (int) $v)->all();

        $facturas = DB::table('factura as f')
            ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('cliente_categoria_escala as cce', 'cce.id', '=', 'cl.cliente_categoria_escala_id')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as ug', 'ug.id', '=', 'f.gestor_entrega')
            ->leftJoin('tipo_factura as tf', 'tf.id', '=', 'f.tipo_factura_id')
            ->whereIn('f.id', $facturaIds)
            ->selectRaw("f.id,
                         f.cai,
                         COALESCE(f.sub_total, 0) as sub_total_factura,
                         DATE_FORMAT(f.created_at, '%Y-%m-%d %H:%i:%s') as fecha_creacion_factura,
                         f.users_id as facturador_id,
                         uf.name as facturador_nombre,
                         f.vendedor as vendedor_id,
                         uv.name as vendedor_nombre,
                         f.gestor_entrega as gestor_id,
                         ug.name as gestor_nombre,
                         cl.nombre as cliente,
                         cl.cliente_categoria_escala_id,
                         cce.nombre_categoria as escala_cliente,
                         f.tipo_pago_id,
                         DATE(f.fecha_emision) as fecha_emision,
                         DATE(f.fecha_vencimiento) as fecha_vencimiento,
                         tf.codigo as tipo_factura_codigo")
            ->get();

        if ($facturas->isEmpty()) {
            return response()->json([
                'data' => [],
                'excluidas' => [],
                'oficial' => ProyeccionOficial::consolidar([]),
                'totales' => [
                    'facturas_proyectadas' => 0,
                    'registros_proyectados' => 0,
                    'base_unitaria_total' => 0,
                    'base_comisionable_total' => 0,
                    'comision_proyectada_total' => $totalNomina,
                    'comision_recalculada_total' => 0,
                    'facturas_excluidas' => 0,
                    'registros_excluidos' => 0,
                ],
            ]);
        }

        $lineasFactura = DB::table('venta_has_producto as vhp')
            ->leftJoin('precios_producto_carga as ppc', 'ppc.id', '=', 'vhp.precios_producto_carga_id')
            ->leftJoin('categoria_precios as cp', 'cp.id', '=', 'ppc.categoria_precios_id')
            ->leftJoin('producto as p', 'p.id', '=', 'vhp.producto_id')
            ->whereIn('vhp.factura_id', $facturaIds)
            ->groupBy('vhp.factura_id', 'vhp.producto_id', 'vhp.seccion_id', 'vhp.unidad_medida_venta_id', 'vhp.precios_producto_carga_id', 'vhp.precio_unidad', 'vhp.precioSeleccionado', 'vhp.idPrecioSeleccionado', 'ppc.categoria_precios_id', 'p.nombre', 'cp.nombre', 'cp.cliente_categoria_escala_id')
            ->selectRaw("vhp.factura_id,
                         vhp.producto_id,
                         vhp.seccion_id,
                         vhp.unidad_medida_venta_id,
                         p.nombre as producto,
                         COALESCE(SUM(vhp.cantidad_s), SUM(vhp.cantidad)) as cantidad,
                         SUM(vhp.sub_total_s) as subtotal_facturado,
                         vhp.precio_unidad,
                         vhp.precioSeleccionado,
                         vhp.idPrecioSeleccionado,
                         vhp.precios_producto_carga_id,
                         ppc.categoria_precios_id,
                         cp.nombre as categoria_precio,
                         cp.cliente_categoria_escala_id as categoria_cliente_precio_id")
            ->get();

        $categoriasExpoPorFactura = CategoriasExpoFactura::cargar($facturaIds);

        $lineasFactura->each(function ($linea) use ($categoriasExpoPorFactura) {
            $linea->es_categoria_expo = $categoriasExpoPorFactura->contiene(
                (int) $linea->factura_id,
                (int) $linea->categoria_precios_id
            );
            $cantidadFacturada = (float) ($linea->cantidad ?? 0);
            $linea->precio_facturado_unitario = $cantidadFacturada > 0 && $linea->subtotal_facturado !== null
                ? (float) $linea->subtotal_facturado / $cantidadFacturada
                : null;
        });
        $lineasFactura = $lineasFactura->groupBy('factura_id');

        $cantidadesDevueltas = DB::table('nota_credito_has_producto as ncp')
            ->join('nota_credito as nc', 'nc.id', '=', 'ncp.nota_credito_id')
            ->whereIn('nc.factura_id', $facturaIds)
            ->where('nc.estado_nota_id', 1)
            ->whereIn('nc.estado_rebajado', [1, 3])
            ->groupBy('nc.id', 'nc.numero_nota', 'nc.factura_id', 'ncp.producto_id', 'ncp.seccion_id', 'ncp.unidad_medida_venta_id', 'ncp.precios_producto_carga_id', 'ncp.precio_unidad')
            ->selectRaw('nc.factura_id,
                         nc.id as nota_credito_id,
                         nc.numero_nota,
                         ncp.producto_id,
                         ncp.seccion_id,
                         ncp.unidad_medida_venta_id,
                         ncp.precios_producto_carga_id,
                         ncp.precio_unidad,
                         SUM(ncp.cantidad) as cantidad')
            ->get()
            ->groupBy('factura_id');

        $clienteEscalaIds = $facturas
            ->pluck('cliente_categoria_escala_id')
            ->filter(fn($v) => (int) $v > 0)
            ->map(fn($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        $categoriaIds = $lineasFactura
            ->flatten(1)
            ->pluck('categoria_precios_id')
            ->filter(fn($v) => (int) $v > 0)
            ->map(fn($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
        $resolverCategoriaComision = CategoriaComisionPorPrecio::cargar(
            $lineasFactura->flatten(1)->pluck('producto_id'),
            $clienteEscalaIds
        );
        $categoriaIds = array_values(array_unique(array_merge(
            $categoriaIds,
            $resolverCategoriaComision->categoriaIds()
        )));

        $escalaMap = [];
        if (!empty($clienteEscalaIds) && !empty($categoriaIds)) {
            $escalaRows = DB::table('comision_escala')
                ->where('estado_id', 1)
                ->whereIn('rol_id', [2, 3, 16])
                ->whereIn('cliente_categoria_escala_id', $clienteEscalaIds)
                ->whereIn('categoria_precios_id', $categoriaIds)
                ->select('id', 'rol_id', 'cliente_categoria_escala_id', 'categoria_precios_id', 'porcentaje_comision')
                ->get();

            foreach ($escalaRows as $esc) {
                $key = (int) $esc->rol_id . '|' . (int) $esc->cliente_categoria_escala_id . '|' . (int) $esc->categoria_precios_id;
                $escalaMap[$key] = $esc;
            }
        }

        // ── Mapas para regla SR ────────────────────────────────────────────
        // Para facturas SR: la categoría más baja solo aplica si precioSeleccionado
        // es estrictamente mayor al precio_a de esa categoría para el producto.
        $tiposSR = ['sin_restriccion_gobierno', 'sin_restriccion_precio'];

        // escala_id → categoria_precio_mas_baja_id
        $escalaMasBajaMap = [];
        $escalaIdsConSR = $facturas
            ->filter(fn($f) => in_array((string) ($f->tipo_factura_codigo ?? ''), $tiposSR, true))
            ->pluck('cliente_categoria_escala_id')
            ->filter(fn($v) => (int) $v > 0)
            ->map(fn($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        if (!empty($escalaIdsConSR)) {
            $catMasBajas = DB::table('categoria_precios')
                ->whereIn('cliente_categoria_escala_id', $escalaIdsConSR)
                ->where('estado_id', 1)
                ->orderByRaw('CASE WHEN porc_precio_a IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('porc_precio_a', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'cliente_categoria_escala_id']);

            foreach ($catMasBajas as $row) {
                $eid = (int) $row->cliente_categoria_escala_id;
                if (!isset($escalaMasBajaMap[$eid])) {
                    $escalaMasBajaMap[$eid] = (int) $row->id;
                }
            }
        }

        // (producto_id, categoria_forzada_id) → precio_a de referencia
        $precioRefSRMap = [];
        if (!empty($escalaMasBajaMap)) {
            $catForzadasIds = array_unique(array_values($escalaMasBajaMap));
            $productoIdsSR  = $lineasFactura->flatten(1)
                ->pluck('producto_id')
                ->filter(fn($v) => (int) $v > 0)
                ->map(fn($v) => (int) $v)
                ->unique()
                ->values()
                ->all();

            if (!empty($productoIdsSR)) {
                $refs = DB::table('precios_producto_carga')
                    ->whereIn('categoria_precios_id', $catForzadasIds)
                    ->whereIn('producto_id', $productoIdsSR)
                    ->select('categoria_precios_id', 'producto_id', 'precio_a')
                    ->get();

                foreach ($refs as $ref) {
                    $precioRefSRMap[(int) $ref->producto_id . '_' . (int) $ref->categoria_precios_id] = (float) $ref->precio_a;
                }
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        $rolesDesactivados = DB::table('comision_rol_config')
            ->whereIn('rol_id', [2, 3, 16])
            ->where('calcular', 0)
            ->pluck('rol_id')
            ->map(fn($rolId) => (int) $rolId)
            ->flip()
            ->all();

        // Cargar configuración de mora aplicada por el generador definitivo.
        $diasGraciaMap = DB::table('dias_gracia_comision')
            ->whereIn('rol_id', [2, 3, 16])
            ->whereIn('tipo_factura', ['contado', 'credito'])
            ->where('dias_gracia', '>', 0)
            ->get()
            ->keyBy(fn($config) => (int) $config->rol_id . '|' . (string) $config->tipo_factura);

        $filas = [];
        $excluidas = [];
        $facturasProyectadas = [];
        $facturasExcluidas = [];

        foreach ($facturas as $factura) {
            $facturaId = (int) $factura->id;
            $cierre = $cierresPorFactura->get($facturaId);
            $configPoliticaExclusiva = $this->configuracionPoliticaAnteriorExclusiva(
                $facturaId,
                (string) ($factura->cai ?? '')
            );
            $configPoliticaParcial = $this->configuracionPoliticaAnteriorParcial(
                $facturaId,
                (string) ($factura->cai ?? '')
            );
            $esPoliticaAnteriorExclusiva = $configPoliticaExclusiva !== null
                && !empty($cierre->politica_anterior_exclusiva);
            $esPoliticaAnteriorParcial = $configPoliticaParcial !== null
                && !empty($cierre->politica_anterior_parcial);
            $lineas = collect($lineasFactura->get($facturaId, collect([])))->values();
            $devolucionesFactura = collect($cantidadesDevueltas->get($facturaId, collect([])));
            $notasCreditoPorProducto = $devolucionesFactura->groupBy(
                fn($devolucion) => (int) $devolucion->producto_id
            );
            $devueltasFactura = $this->indexarCantidadesDevueltas($devolucionesFactura);
            $lineasDevueltasTotalmente = collect();
            $lineas = $lineas
                ->map(function ($linea) use (&$devueltasFactura, $notasCreditoPorProducto, $lineasDevueltasTotalmente) {
                    $cantidadVendida = max((float) ($linea->cantidad ?? 0), 0);
                    $cantidadNeta = $this->cantidadComisionableTrasDevoluciones($linea, $devueltasFactura);
                    $cantidadDevuelta = max($cantidadVendida - $cantidadNeta, 0);

                    if ($cantidadVendida > 0.005
                        && $cantidadDevuelta > 0.005
                        && $cantidadNeta <= 0.005) {
                        $lineaDevuelta = clone $linea;
                        $lineaDevuelta->cantidad_vendida = $cantidadVendida;
                        $lineaDevuelta->cantidad_devuelta = $cantidadDevuelta;
                        $lineaDevuelta->cantidad = 0.0;
                        $lineaDevuelta->notas_credito = collect(
                            $notasCreditoPorProducto->get((int) $linea->producto_id, collect())
                        )
                            ->map(fn($nota) => [
                                'id' => (int) $nota->nota_credito_id,
                                'numero' => trim((string) ($nota->numero_nota ?? '')),
                            ])
                            ->unique('id')
                            ->values()
                            ->all();
                        $lineasDevueltasTotalmente->push($lineaDevuelta);
                    }

                    $linea->cantidad = $cantidadNeta;
                    return $linea;
                })
                ->filter(fn($linea) => (float) $linea->cantidad > 0.005)
                ->values();

            $targets = [
                [
                    'capacidad' => 'TELEASESOR',
                    'rol_id' => 3,
                    'rol_nombre' => 'Televendedor',
                    'user_id' => (int) ($factura->facturador_id ?? 0),
                    'usuario' => (string) ($factura->facturador_nombre ?? ''),
                ],
                [
                    'capacidad' => 'ASESOR',
                    'rol_id' => 2,
                    'rol_nombre' => 'Asesor Comercial',
                    'user_id' => (int) ($factura->vendedor_id ?? 0),
                    'usuario' => (string) ($factura->vendedor_nombre ?? ''),
                ],
                [
                    'capacidad' => 'GESTOR_ENTREGA',
                    'rol_id' => 16,
                    'rol_nombre' => 'Gestor de Entrega',
                    'user_id' => (int) ($factura->gestor_id ?? 0),
                    'usuario' => (string) ($factura->gestor_nombre ?? ''),
                ],
            ];

            if ($esPoliticaAnteriorExclusiva || $esPoliticaAnteriorParcial) {
                $targets = array_values(array_filter(
                    $targets,
                    fn($target) => (int) $target['rol_id'] === 2
                        && (!$esPoliticaAnteriorParcial
                            || (int) $target['user_id'] === (int) $configPoliticaParcial['usuario_id'])
                ));
            }

            foreach ($targets as $target) {
                if (isset($rolesDesactivados[(int) $target['rol_id']])) {
                    continue;
                }

                if ((int) $target['user_id'] <= 0) {
                    continue;
                }

                if ($rolIdFiltro > 0 && (int) $target['rol_id'] !== $rolIdFiltro) {
                    continue;
                }

                if ($usuarioId > 0 && (int) $target['user_id'] !== $usuarioId) {
                    continue;
                }

                if ($esPoliticaAnteriorExclusiva || $esPoliticaAnteriorParcial) {
                    $motivo = $esPoliticaAnteriorParcial
                        ? 'Lineas omitidas asignadas a Politica Anterior para agosto 2026'
                        : 'Factura asignada exclusivamente a Politica Anterior para agosto 2026';
                    $excluidas[] = [
                        'factura_id' => $facturaId,
                        'factura' => (string) $factura->cai,
                        'fecha_pago' => (string) $cierre->fecha_pago_cierre,
                        'fecha_pago_real' => (string) ($cierre->fecha_pago_real ?? ''),
                        'periodo_politica_anterior' => (string) $cierre->periodo_politica_anterior,
                        'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                        'cliente' => (string) ($factura->cliente ?? 'N/A'),
                        'producto' => $esPoliticaAnteriorParcial ? 'Lineas omitidas' : 'Factura completa',
                        'categoria_precio' => 'POLITICA ANTERIOR',
                        'capacidad' => (string) $target['capacidad'],
                        'rol_id' => (int) $target['rol_id'],
                        'rol_nombre' => (string) $target['rol_nombre'],
                        'usuario_id' => (int) $target['user_id'],
                        'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                        'razon_no_comisionable' => $motivo,
                        'motivos' => [$motivo],
                        'elegible_politica_anterior' => true,
                        'producto_ids_politica_anterior' => $esPoliticaAnteriorParcial
                            ? array_values($configPoliticaParcial['producto_ids'])
                            : [],
                        'cantidad' => 0.0,
                        'precio_unidad' => 0.0,
                        'precio_seleccionado' => 0.0,
                        'base_unitaria' => 0.0,
                        'base_comisionable' => 0.0,
                        'porcentaje_promedio' => 0.0,
                        'comision_proyectada' => 0.0,
                        'detalle_lineas' => [],
                    ];
                    $facturasExcluidas[$facturaId] = true;
                    continue;
                }

                foreach ($lineasDevueltasTotalmente as $lineaDevuelta) {
                    $precioUnitario = (float) ($lineaDevuelta->precio_unidad ?? 0);
                    $precioSeleccionado = (float) ($lineaDevuelta->precioSeleccionado ?? 0);
                    $cantidadVendida = (float) ($lineaDevuelta->cantidad_vendida ?? 0);
                    $notas = collect($lineaDevuelta->notas_credito ?? []);
                    $referenciasNotas = $notas
                        ->map(function ($nota) {
                            $referencia = '#' . (int) ($nota['id'] ?? 0);
                            $numero = trim((string) ($nota['numero'] ?? ''));

                            return $numero !== '' ? $referencia . ' (documento ' . $numero . ')' : $referencia;
                        })
                        ->filter()
                        ->values()
                        ->all();
                    $motivo = count($referenciasNotas) === 1
                        ? 'Devolución total por nota de crédito ' . $referenciasNotas[0]
                        : 'Devolución total por notas de crédito ' . implode(', ', $referenciasNotas);

                    $excluidas[] = [
                        'factura_id' => $facturaId,
                        'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                        'fecha_pago' => (string) ($cierre->fecha_pago_cierre ?? ''),
                        'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                        'cliente' => (string) ($factura->cliente ?? 'N/A'),
                        'producto_id' => (int) $lineaDevuelta->producto_id,
                        'producto' => (string) ($lineaDevuelta->producto ?? ('Producto #' . (int) $lineaDevuelta->producto_id)),
                        'categoria_precio' => (string) ($lineaDevuelta->categoria_precio ?? 'N/A'),
                        'capacidad' => (string) $target['capacidad'],
                        'rol_id' => (int) $target['rol_id'],
                        'rol_nombre' => (string) $target['rol_nombre'],
                        'usuario_id' => (int) $target['user_id'],
                        'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                        'razon_no_comisionable' => $motivo,
                        'motivos' => [$motivo],
                        'elegible_politica_anterior' => false,
                        'producto_ids_politica_anterior' => [],
                        'notas_credito' => $lineaDevuelta->notas_credito,
                        'cantidad_vendida' => round($cantidadVendida, 4),
                        'cantidad_devuelta' => round((float) $lineaDevuelta->cantidad_devuelta, 4),
                        'cantidad_neta' => 0.0,
                        'cantidad' => 0.0,
                        'precio_unidad' => round($precioUnitario, 4),
                        'precio_seleccionado' => round($precioSeleccionado, 4),
                        'base_original' => round(
                            $cantidadVendida * ($precioSeleccionado > 0 ? $precioSeleccionado : $precioUnitario),
                            4
                        ),
                        'base_unitaria' => 0.0,
                        'base_comisionable' => 0.0,
                        'porcentaje_promedio' => 0.0,
                        'comision_proyectada' => 0.0,
                        'detalle_lineas' => [
                            [
                                'producto' => (string) ($lineaDevuelta->producto ?? ('Producto #' . (int) $lineaDevuelta->producto_id)),
                                'categoria_precio' => (string) ($lineaDevuelta->categoria_precio ?? 'N/A'),
                                'cantidad_vendida' => $cantidadVendida,
                                'cantidad_devuelta' => (float) $lineaDevuelta->cantidad_devuelta,
                                'cantidad_neta' => 0.0,
                                'precio_unitario' => round($precioUnitario, 4),
                                'precio_para_comision' => round(
                                    $precioSeleccionado > 0 ? $precioSeleccionado : $precioUnitario,
                                    4
                                ),
                                'base_unitaria' => 0.0,
                                'base_comisionable' => 0.0,
                                'porcentaje' => 0.0,
                                'comision_linea' => 0.0,
                                'motivo' => $motivo,
                            ],
                        ],
                    ];
                    $facturasExcluidas[$facturaId] = true;
                }

                if ($lineas->isEmpty()) {
                    if ($lineasDevueltasTotalmente->isNotEmpty()) {
                        continue;
                    }

                    $excluidas[] = [
                        'factura_id' => $facturaId,
                        'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                        'fecha_pago' => (string) ($cierre->fecha_pago_cierre ?? ''),
                        'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                        'cliente' => (string) ($factura->cliente ?? 'N/A'),
                        'producto' => 'Sin producto',
                        'categoria_precio' => 'N/A',
                        'capacidad' => (string) $target['capacidad'],
                        'rol_nombre' => (string) $target['rol_nombre'],
                        'usuario_id' => (int) $target['user_id'],
                        'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                        'razon_no_comisionable' => 'Factura sin lineas de productos para comision',
                        'motivos' => ['Factura sin lineas de productos para comision'],
                        'elegible_politica_anterior' => false,
                        'producto_ids_politica_anterior' => [],
                        'cantidad' => 0.0,
                        'precio_unidad' => 0.0,
                        'precio_seleccionado' => 0.0,
                        'base_unitaria' => 0.0,
                        'base_comisionable' => 0.0,
                        'porcentaje_promedio' => 0.0,
                        'comision_proyectada' => 0.0,
                        'detalle_lineas' => [],
                    ];
                    $facturasExcluidas[$facturaId] = true;
                    continue;
                }

                foreach ($lineas as $linea) {
                    $cantidad = (float) ($linea->cantidad ?? 0);
                    $precioUnitarioOriginal = (float) ($linea->precio_unidad ?? 0);
                    $precioSeleccionado = (float) ($linea->precioSeleccionado ?? 0);
                    $precioResuelto = PrecioComisionProyeccion::resolver(
                        $cantidad,
                        $precioUnitarioOriginal,
                        $precioSeleccionado,
                        $linea->precio_facturado_unitario !== null
                            ? (float) $linea->precio_facturado_unitario
                            : null,
                        (bool) ($linea->es_categoria_expo ?? false)
                    );
                    $precioUnitario = $precioResuelto['precio_unitario'];
                    $precioParaComision = $precioResuelto['precio_comision'];
                    $precioParaCategoria = $precioResuelto['precio_categoria'];
                    $fuenteBaseComisionable = $precioResuelto['fuente'];

                    $baseUnitaria = round(
                        $cantidad * ((bool) ($linea->es_categoria_expo ?? false)
                            ? $precioParaComision
                            : $precioUnitario),
                        4
                    );
                    $baseComisionable = round($cantidad * $precioParaComision, 4);
                    $categoriaAjustada = $resolverCategoriaComision->resolver(
                        (int) ($factura->cliente_categoria_escala_id ?? 0),
                        (int) ($linea->producto_id ?? 0),
                        (int) ($linea->categoria_precios_id ?? 0),
                        (int) ($linea->categoria_cliente_precio_id ?? 0),
                        (string) ($linea->categoria_precio ?? 'N/A'),
                        (string) ($linea->idPrecioSeleccionado ?? ''),
                        $precioParaCategoria
                    );
                    $categoriaPrecioId = $categoriaAjustada['categoria_precios_id'];
                    $categoriaPrecioNombre = $categoriaAjustada['categoria_precio'];
                    $lineaKey = implode('|', [
                        $facturaId,
                        (int) ($linea->producto_id ?? 0),
                        (int) ($linea->precios_producto_carga_id ?? 0),
                        number_format($precioUnitario, 4, '.', ''),
                        number_format($precioSeleccionado, 4, '.', ''),
                    ]);

                    // ── Regla SR: solo forzar categoría más baja si precio vendido > precio_a de esa categoría ──
                    $esSR = in_array((string) ($factura->tipo_factura_codigo ?? ''), $tiposSR, true);
                    $escalaId = (int) ($factura->cliente_categoria_escala_id ?? 0);
                    if ($esSR && $escalaId > 0 && isset($escalaMasBajaMap[$escalaId])) {
                        $catForzada = $escalaMasBajaMap[$escalaId];
                        $productoId = (int) ($linea->producto_id ?? 0);
                        $precioRefKey = $productoId . '_' . $catForzada;
                        $precioRef = $precioRefSRMap[$precioRefKey] ?? null;
                        // Penalizar con categoría más baja SOLO si vendió por DEBAJO del precio de esa categoría.
                        if ($precioRef !== null && $precioParaCategoria < $precioRef) {
                            $categoriaPrecioId = $catForzada;
                        }
                        // Si vendió igual o por encima, comisiona por la categoría real
                    }
                    // ────────────────────────────────────────────────────────────────────────────

                    $productoNombre = (string) ($linea->producto ?? ('Producto #' . (int) $linea->producto_id));

                    $motivos = [];
                    if (empty($linea->precios_producto_carga_id)) {
                        $motivos[] = 'Linea sin precios_producto_carga_id';
                    }
                    if ($categoriaPrecioId <= 0) {
                        $motivos[] = 'Linea sin categoria de precio (categoria_precios_id)';
                    }
                    if ((int) ($factura->cliente_categoria_escala_id ?? 0) <= 0) {
                        $motivos[] = 'Cliente sin categoria de escala configurada';
                    }

                    $escalaKey = $categoriaPrecioId > 0
                        ? ((int) $target['rol_id'] . '|' . (int) $factura->cliente_categoria_escala_id . '|' . $categoriaPrecioId)
                        : null;

                    if ($escalaKey && !isset($escalaMap[$escalaKey])) {
                        $motivos[] = 'Sin escala activa para rol/categoria cliente/categoria precio';
                    }

                    if (!empty($motivos)) {
                        $excluidas[] = [
                            'factura_id' => $facturaId,
                            'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                            'fecha_pago' => (string) ($cierre->fecha_pago_cierre ?? ''),
                            'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                            'cliente' => (string) ($factura->cliente ?? 'N/A'),
                            'producto' => $productoNombre,
                            'categoria_precio' => $categoriaPrecioNombre,
                            'capacidad' => (string) $target['capacidad'],
                            'rol_nombre' => (string) $target['rol_nombre'],
                            'usuario_id' => (int) $target['user_id'],
                            'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                            'razon_no_comisionable' => (string) ($motivos[0] ?? 'No aplica para comision'),
                            'motivos' => array_values(array_unique($motivos)),
                            'producto_id' => (int) $linea->producto_id,
                            'elegible_politica_anterior' => true,
                            'producto_ids_politica_anterior' => [(int) $linea->producto_id],
                            'cantidad' => round($cantidad, 4),
                            'precio_unidad' => round($precioUnitario, 4),
                            'precio_seleccionado' => round($precioSeleccionado, 4),
                            'base_unitaria' => round($baseUnitaria, 4),
                            'base_comisionable' => round($baseComisionable, 4),
                            'porcentaje_promedio' => 0.0,
                            'comision_proyectada' => 0.0,
                            'detalle_lineas' => [
                                [
                                    'producto' => $productoNombre,
                                    'categoria_precio' => $categoriaPrecioNombre,
                                    'cantidad' => $cantidad,
                                    'precio_unitario' => round($precioUnitario, 4),
                                    'precio_para_comision' => round($precioParaComision, 4),
                                    'base_unitaria' => round($baseUnitaria, 4),
                                    'base_comisionable' => round($baseComisionable, 4),
                                    'porcentaje' => 0.0,
                                    'comision_linea' => 0.0,
                                    'fuente_base_comisionable' => $fuenteBaseComisionable,
                                ],
                            ],
                        ];
                        $facturasExcluidas[$facturaId] = true;
                        continue;
                    }

                    $porcentaje = (float) ($escalaMap[$escalaKey]->porcentaje_comision ?? 0);
                    $comisionLinea = round($baseComisionable * ($porcentaje / 100), 4);

                    // ── Retención por mora: contado pierde todo; crédito es acumulativo ──
                    $retencionMoraAplicada  = 0.0;
                    $periodosVencidosMora   = 0;
                    $diasGracia             = 0;
                    if ($comisionLinea > 0) {
                        $tipoPagoId = (int) ($factura->tipo_pago_id ?? 0);
                        $tipoMora = $tipoPagoId === 1 ? 'contado' : ($tipoPagoId === 2 ? 'credito' : null);
                        $fechaReferencia = $tipoPagoId === 1
                            ? ($factura->fecha_emision ?? null)
                            : ($factura->fecha_vencimiento ?? null);

                        $fechaEventoComision = $cierre->fecha_pago_real ?? $cierre->fecha_pago_cierre;
                        if ($tipoMora && !empty($fechaReferencia) && !empty($fechaEventoComision)) {
                            $fechaVenc  = \Carbon\Carbon::parse($fechaReferencia)->startOfDay();
                            $fechaPago  = \Carbon\Carbon::parse($fechaEventoComision)->startOfDay();
                            $diasTransc = (int) $fechaVenc->diffInDays($fechaPago, false);
                            $confGracia = $diasGraciaMap->get((int) $target['rol_id'] . '|' . $tipoMora);
                            if ($confGracia && $diasTransc > 0) {
                                $diasGracia = (int) $confGracia->dias_gracia;
                                if ($diasTransc > $diasGracia) {
                                    if ($tipoMora === 'contado') {
                                        $periodosVencidosMora = 1;
                                        $retencionMoraAplicada = $comisionLinea;
                                        $comisionLinea = 0.0;
                                    } else {
                                        $pct = (float) $confGracia->porcentaje_retencion;
                                        $periodosVencidosMora = (int) ceil(($diasTransc - $diasGracia) / $diasGracia);
                                        $montoPorPeriodo = $comisionLinea * ($pct / 100);
                                        $retencionMoraAplicada = min($comisionLinea, round($periodosVencidosMora * $montoPorPeriodo, 4));
                                        $comisionLinea = round(max(0, $comisionLinea - $retencionMoraAplicada), 4);
                                    }
                                }
                            }
                        }
                    }
                    // ─────────────────────────────────────────────────────────────

                    if (($comisionLinea + $retencionMoraAplicada) <= 0) {
                        $excluidas[] = [
                            'factura_id' => $facturaId,
                            'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                            'fecha_pago' => (string) ($cierre->fecha_pago_cierre ?? ''),
                            'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                            'cliente' => (string) ($factura->cliente ?? 'N/A'),
                            'producto' => $productoNombre,
                            'categoria_precio' => $categoriaPrecioNombre,
                            'capacidad' => (string) $target['capacidad'],
                            'rol_nombre' => (string) $target['rol_nombre'],
                            'usuario_id' => (int) $target['user_id'],
                            'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                            'razon_no_comisionable' => 'Comision proyectada igual a 0',
                            'motivos' => ['Comision proyectada igual a 0'],
                            'producto_id' => (int) $linea->producto_id,
                            'elegible_politica_anterior' => true,
                            'producto_ids_politica_anterior' => [(int) $linea->producto_id],
                            'cantidad' => round($cantidad, 4),
                            'precio_unidad' => round($precioUnitario, 4),
                            'precio_seleccionado' => round($precioSeleccionado, 4),
                            'base_unitaria' => round($baseUnitaria, 4),
                            'base_comisionable' => round($baseComisionable, 4),
                            'porcentaje_promedio' => round($porcentaje, 4),
                            'comision_proyectada' => 0.0,
                            'detalle_lineas' => [
                                [
                                    'producto' => $productoNombre,
                                    'categoria_precio' => $categoriaPrecioNombre,
                                    'cantidad' => $cantidad,
                                    'precio_unitario' => round($precioUnitario, 4),
                                    'precio_para_comision' => round($precioParaComision, 4),
                                    'base_unitaria' => round($baseUnitaria, 4),
                                    'base_comisionable' => round($baseComisionable, 4),
                                    'porcentaje' => round($porcentaje, 4),
                                    'comision_linea' => 0.0,
                                    'fuente_base_comisionable' => $fuenteBaseComisionable,
                                ],
                            ],
                        ];
                        $facturasExcluidas[$facturaId] = true;
                        continue;
                    }

                    $filas[] = [
                        'linea_key' => $lineaKey,
                        'factura_id' => $facturaId,
                        'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                        'fecha_pago' => (string) ($cierre->fecha_pago_cierre ?? ''),
                        'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                        'cliente' => (string) ($factura->cliente ?? 'N/A'),
                        'producto' => $productoNombre,
                        'escala_cliente' => (string) ($factura->escala_cliente ?? 'N/A'),
                        'escala_precio_vendida' => $categoriaPrecioNombre,
                        'cantidad' => round($cantidad, 4),
                        'precio_unitario' => round($precioUnitario, 4),
                        'precio_seleccionado' => round($precioSeleccionado, 4),
                        'capacidad' => (string) $target['capacidad'],
                        'rol_id' => (int) $target['rol_id'],
                        'rol_nombre' => (string) $target['rol_nombre'],
                        'usuario_id' => (int) $target['user_id'],
                        'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . (int) $target['user_id'])),
                        'base_comisionable_unitaria' => round($baseUnitaria, 4),
                        'base_comisionable' => round($baseComisionable, 4),
                        'comision_bruta' => round($comisionLinea + $retencionMoraAplicada, 4),
                        'comision_proyectada' => round($comisionLinea, 4),
                        'porcentaje_promedio' => round($porcentaje, 4),
                        'retencion_mora' => round($retencionMoraAplicada, 4),
                        'periodos_vencidos_mora' => $periodosVencidosMora,
                        'dias_gracia_mora' => $diasGracia,
                        'detalle_lineas' => [
                            [
                                'producto' => $productoNombre,
                                'categoria_precio' => $categoriaPrecioNombre,
                                'cantidad' => $cantidad,
                                'precio_unitario' => round($precioUnitario, 4),
                                'precio_para_comision' => round($precioParaComision, 4),
                                'base_unitaria' => round($baseUnitaria, 4),
                                'base_comisionable' => round($baseComisionable, 4),
                                'porcentaje' => round($porcentaje, 4),
                                'comision_linea' => round($comisionLinea, 4),
                                'retencion_mora' => round($retencionMoraAplicada, 4),
                                'fuente_base_comisionable' => $fuenteBaseComisionable,
                            ],
                        ],
                    ];

                    $facturasProyectadas[$facturaId] = true;
                }
            }
        }

        [$filas, $excluidas] = $this->excluirParticipacionesReservadas(
            $filas,
            $excluidas,
            (int) ($request->input('usuario_id') ?? 0),
            $fi,
            $ff
        );

        $filas = collect($filas)
            ->sortBy([
                ['fecha_pago', 'asc'],
                ['factura', 'asc'],
                ['producto', 'asc'],
                ['escala_precio_vendida', 'asc'],
                ['capacidad', 'asc'],
            ])
            ->values()
            ->all();

        $excluidas = collect($excluidas)
            ->sortBy([
                ['fecha_pago', 'asc'],
                ['factura', 'asc'],
                ['producto', 'asc'],
                ['capacidad', 'asc'],
            ])
            ->values()
            ->all();

        $comisionRecalculadaTotal = round(array_sum(array_map(fn($r) => (float) $r['comision_proyectada'], $filas)), 4);
        $retencionMoraTotal        = round(array_sum(array_map(fn($r) => (float) $r['retencion_mora'], $filas)), 4);
        $comisionBrutaTotal        = round(array_sum(array_map(fn($r) => (float) $r['comision_bruta'], $filas)), 4);

        // Base comisionable y base unitaria deduplicadas:
        // cada línea de producto puede aparecer una vez por rol en $filas,
        // pero la base es la misma → contar cada línea (factura+producto+escala) solo una vez.
        $baseUnitariaUnica     = 0.0;
        $baseComisionableUnica = 0.0;
        $lineasContadas        = [];
        foreach ($filas as $fila) {
            $lineaKey = (string) ($fila['linea_key'] ?? '');
            if (!isset($lineasContadas[$lineaKey])) {
                $lineasContadas[$lineaKey] = true;
                $baseUnitariaUnica     += (float) ($fila['base_comisionable_unitaria'] ?? 0);
                $baseComisionableUnica += (float) ($fila['base_comisionable'] ?? 0);
            }
        }

        $totales = [
            'facturas_proyectadas' => count($facturasProyectadas),
            'registros_proyectados' => count($filas),
            'base_unitaria_total' => round($baseUnitariaUnica, 4),
            'base_comisionable_total' => round($baseComisionableUnica, 4),
            'comision_proyectada_total' => $totalNomina,
            'comision_recalculada_total' => $comisionRecalculadaTotal,
            'retencion_mora_total' => $retencionMoraTotal,
            'comision_bruta_total' => $comisionBrutaTotal,
            'facturas_excluidas' => count($facturasExcluidas),
            'registros_excluidos' => count($excluidas),
        ];

        return response()->json([
            'data' => $filas,
            'excluidas' => $excluidas,
            'oficial' => ProyeccionOficial::consolidar($filas),
            'totales' => $totales,
        ]);
    }

    public function reporteMoraProyecciones(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION);
        $datos = $request->validate([
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
            'fecha_corte_historico' => ['required', 'date_format:Y-m-d'],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $periodo = substr($datos['fecha_corte'], 0, 7);
        $usuarioId = (int) ($datos['usuario_id'] ?? 0);
        $mora = app(CalculadorMoraGlobalComisiones::class)->calcular(
            $datos['fecha_corte'],
            (float) $datos['porcentaje'],
            $datos['fecha_corte_historico'],
            $usuarioId > 0 ? $usuarioId : null
        );
        $mora = app(GestorExclusionesMora::class)->aplicar($mora, $periodo);
        $decision = app(GestorDecisionMoraHistorica::class)->vigente(
            $periodo,
            $datos['fecha_corte_historico']
        );
        $exclusiones = ModelComisionMoraExclusion::query()
            ->where(function ($query) use ($periodo) {
                $query->where('alcance', ModelComisionMoraExclusion::ALCANCE_GLOBAL)
                    ->orWhere(function ($periodoQuery) use ($periodo) {
                        $periodoQuery
                            ->where('alcance', ModelComisionMoraExclusion::ALCANCE_PERIODO)
                            ->whereDate('periodo', $periodo . '-01');
                    });
            })
            ->orderByDesc('id')
            ->get();
        $proyeccion = ModelComisionProyeccionPeriodo::query()
            ->whereDate('periodo', $periodo . '-01')
            ->where('es_version_activa', true)
            ->with([
                'snapshotCompleto',
                'ultimaVerificacion',
                'asesoresResumen',
                'moraDetalles',
                'estadosLog',
            ])
            ->orderByDesc('version')
            ->get()
            ->first(fn ($item) => (int) data_get(
                $item->filtros,
                'usuario_id',
                0
            ) === $usuarioId);
        $detalle = collect($mora['detalle']);
        $historicaAutorizable = round((float) $detalle
            ->where('cartera', 'historica')
            ->sum('penalizacion_autorizada'), 2);
        $corrienteAutorizada = round((float) $detalle
            ->where('cartera', 'corriente')
            ->sum('penalizacion_autorizada'), 2);
        $sinClasificar = round((float) $detalle
            ->where('cartera', 'sin_clasificar')
            ->sum('penalizacion_autorizada'), 2);
        $historicaIncorporada = $decision?->decision
            === ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR;
        $penalizacionConsiderada = $decision
            ? round(
                ($historicaIncorporada ? $historicaAutorizable : 0)
                + $corrienteAutorizada
                + $sinClasificar,
                2
            )
            : null;
        $moraUsuario = $usuarioId > 0
            ? $detalle->where('asesor_id', $usuarioId)
            : collect();
        $saldoCuenta = $usuarioId > 0
            ? app(CuentaCorrienteAsesor::class)->saldoActual($usuarioId)
            : 0.0;
        $historicaUsuario = round((float) $moraUsuario
            ->where('cartera', 'historica')
            ->sum('penalizacion_autorizada'), 2);
        $corrienteUsuario = round((float) $moraUsuario
            ->where('cartera', 'corriente')
            ->sum('penalizacion_autorizada'), 2);
        $sinClasificarUsuario = round((float) $moraUsuario
            ->where('cartera', 'sin_clasificar')
            ->sum('penalizacion_autorizada'), 2);
        $penalizacionConsideradaUsuario = $decision
            ? round(
                ($historicaIncorporada ? $historicaUsuario : 0)
                + $corrienteUsuario
                + $sinClasificarUsuario,
                2
            )
            : null;
        $historialDeuda = $usuarioId > 0
            ? DB::table('comision_asesor_deuda_movimiento')
                ->where('asesor_id', $usuarioId)
                ->orderBy('periodo')
                ->orderBy('id')
                ->get()
                ->groupBy(fn ($movimiento) => substr((string) $movimiento->periodo, 0, 7))
                ->map(function ($movimientos, string $periodo) {
                    $primero = $movimientos->first();
                    $ultimo = $movimientos->last();

                    return [
                        'periodo' => $periodo,
                        'saldo_inicial' => (float) $primero->saldo_anterior,
                        'penalizacion_generada' => round((float) $movimientos
                            ->where('tipo', 'penalizacion')
                            ->where('naturaleza', 'cargo')
                            ->sum('monto'), 2),
                        'penalizacion_mora_aplicada' => round((float) $movimientos
                            ->whereIn('tipo', [
                                'penalizacion_mora_aplicada',
                                'descuento_aplicado',
                            ])
                            ->where('naturaleza', 'abono')
                            ->sum('monto'), 2),
                        'ajustes_netos' => round(
                            (float) $movimientos
                                ->where('tipo', 'ajuste')
                                ->where('naturaleza', 'cargo')
                                ->sum('monto')
                            - (float) $movimientos
                                ->where('tipo', 'ajuste')
                                ->where('naturaleza', 'abono')
                                ->sum('monto'),
                            2
                        ),
                        'saldo_final' => (float) $ultimo->saldo_posterior,
                    ];
                })
                ->sortKeysDesc()
                ->take(12)
                ->sortKeys()
                ->values()
                ->all()
            : [];

        return response()->json([
            'mora' => $mora,
            'decision_historica' => $decision ? [
                'id' => $decision->id,
                'version' => $decision->version,
                'decision' => $decision->decision,
                'fecha_corte_historico' => $decision->fecha_corte_historico->toDateString(),
                'usuario_nombre' => $decision->usuario_nombre,
                'motivo' => $decision->motivo,
                'created_at' => $decision->created_at?->toDateTimeString(),
            ] : null,
            'simulacion' => [
                'penalizacion_historica_autorizable' => $historicaAutorizable,
                'penalizacion_corriente_autorizada' => $corrienteAutorizada,
                'penalizacion_sin_clasificar' => $sinClasificar,
                'penalizacion_considerada' => $penalizacionConsiderada,
                'bloqueada_por_historico' => $detalle->where('cartera', 'historica')->isNotEmpty()
                    && !$decision,
            ],
            'simulacion_usuario' => [
                'usuario_id' => $usuarioId ?: null,
                'saldo_cuenta' => $saldoCuenta,
                'deuda_anterior' => max($saldoCuenta, 0),
                'credito_anterior' => max(-$saldoCuenta, 0),
                'penalizacion_historica_autorizable' => $historicaUsuario,
                'penalizacion_corriente_autorizada' => $corrienteUsuario,
                'penalizacion_sin_clasificar' => $sinClasificarUsuario,
                'penalizacion_considerada' => $penalizacionConsideradaUsuario,
                'deuda_proyectada_antes_comision' => $penalizacionConsideradaUsuario !== null
                    ? round(
                        max($saldoCuenta, 0)
                        + max($penalizacionConsideradaUsuario - max(-$saldoCuenta, 0), 0),
                        2
                    )
                    : null,
            ],
            'historial_deuda_usuario' => $historialDeuda,
            'exclusiones' => $exclusiones,
            'liberacion_gradual' => app(GestorLiberacionGradualComision::class)
                ->estado($datos['fecha_corte']),
            'permisos_flujo' => $this->permisosFlujoProyeccion(),
            'proyeccion_oficial' => $proyeccion
                ? $this->serializarProyeccionRevision($proyeccion)
                : null,
        ]);
    }

    public function exportarFacturasMoraProyecciones(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION);
        $datos = $request->validate([
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
            'fecha_corte_historico' => ['required', 'date_format:Y-m-d'],
            'usuario_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
        ]);
        $usuarioId = (int) ($datos['usuario_id'] ?? 0);
        $periodo = substr($datos['fecha_corte'], 0, 7);
        $mora = app(CalculadorMoraGlobalComisiones::class)->calcular(
            $datos['fecha_corte'],
            (float) $datos['porcentaje'],
            $datos['fecha_corte_historico'],
            $usuarioId > 0 ? $usuarioId : null
        );
        $mora = app(GestorExclusionesMora::class)->aplicar($mora, $periodo);
        $detalle = collect($mora['detalle'] ?? [])->keyBy('factura_id');
        $facturaIds = $detalle->keys()
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        if (!$facturaIds) {
            abort(422, 'No hay facturas vencidas para los filtros seleccionados.');
        }

        $productos = DB::table('venta_has_producto')
            ->whereIn('factura_id', $facturaIds)
            ->groupBy('factura_id')
            ->selectRaw(
                'factura_id,
                SUM(COALESCE(NULLIF(cantidad_s, 0), cantidad, 0)) as cantidad_productos'
            );
        $notasCredito = DB::table('nota_credito')
            ->whereIn('factura_id', $facturaIds)
            ->where('estado_nota_id', 1)
            ->orderBy('id')
            ->get(['id', 'factura_id'])
            ->groupBy('factura_id')
            ->map(fn ($notas) => $notas->pluck('id')->implode(', '));
        $facturas = DB::table('factura as f')
            ->leftJoin('users as vendedor', 'vendedor.id', '=', 'f.vendedor')
            ->leftJoinSub($productos, 'productos', 'productos.factura_id', '=', 'f.id')
            ->whereIn('f.id', $facturaIds)
            ->get([
                'f.id',
                'f.cai',
                'f.numero_secuencia_cai',
                'f.nombre_cliente',
                'f.sub_total',
                'f.sub_total_grabado',
                'f.sub_total_excento',
                'f.isv',
                'f.total',
                'f.fecha_emision',
                'f.fecha_vencimiento',
                'vendedor.name as vendedor_nombre',
                'productos.cantidad_productos',
            ])
            ->map(function ($factura) use ($detalle, $notasCredito) {
                $moraFactura = $detalle->get((int) $factura->id, []);
                $subtotal = round((float) $factura->sub_total, 2);
                $gravado = round((float) $factura->sub_total_grabado, 2);
                $exento = round((float) $factura->sub_total_excento, 2);

                return [
                    'factura_id' => (int) $factura->id,
                    'cai' => (string) ($factura->cai ?? ''),
                    'correlativo' => $factura->numero_secuencia_cai !== null
                        ? (string) $factura->numero_secuencia_cai
                        : '',
                    'cliente' => (string) ($factura->nombre_cliente ?? ''),
                    'vendedor' => (string) (
                        $factura->vendedor_nombre
                        ?? ($moraFactura['asesor_nombre'] ?? '')
                    ),
                    'cantidad_productos' => round(
                        (float) ($factura->cantidad_productos ?? 0),
                        4
                    ),
                    'gravado' => $gravado,
                    'exento' => $exento,
                    'exonerado' => round(max($subtotal - $gravado - $exento, 0), 2),
                    'subtotal' => $subtotal,
                    'isv' => round((float) $factura->isv, 2),
                    'total' => round((float) $factura->total, 2),
                    'saldo' => round((float) ($moraFactura['saldo'] ?? 0), 2),
                    'fecha_emision' => (string) $factura->fecha_emision,
                    'fecha_vencimiento' => (string) $factura->fecha_vencimiento,
                    'dias_mora' => (int) ($moraFactura['dias_mora'] ?? 0),
                    'cartera' => (string) ($moraFactura['cartera'] ?? ''),
                    'nota_credito_ids' => (string) (
                        $notasCredito->get((int) $factura->id) ?? ''
                    ),
                ];
            })
            ->sortBy('factura_id')
            ->values()
            ->all();
        $filtroUsuario = $usuarioId > 0
            ? (string) DB::table('users')->where('id', $usuarioId)->value('name')
            : 'Todos los asesores';

        return Excel::download(
            new FacturasMoraExport(
                $facturas,
                Carbon::parse($datos['fecha_corte'])->format('d/m/Y'),
                $filtroUsuario,
                Auth::user()->name ?? 'Sistema'
            ),
            'facturas_mora_' . $datos['fecha_corte'] . '_' . now()->format('His') . '.xlsx'
        );
    }

    public function registrarDecisionHistoricaProyecciones(Request $request)
    {
        $this->exigirPermisoProyeccion(
            SubMenu::OPCION_COMISIONES_DECIDIR_MORA_HISTORICA
        );
        $datos = $request->validate([
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
            'fecha_corte_historico' => [
                'required',
                'date_format:Y-m-d',
            ],
            'decision' => ['required', 'in:incorporar,no_incorporar'],
            'motivo' => ['required', 'string', 'max:2000'],
        ]);

        $decision = app(GestorDecisionMoraHistorica::class)->registrar(
            $datos['fecha_corte'],
            (float) $datos['porcentaje'],
            $datos['fecha_corte_historico'],
            $datos['decision'],
            (int) Auth::id(),
            $datos['motivo']
        );

        return response()->json([
            'message' => 'La decisión sobre la cartera histórica fue registrada.',
            'decision' => [
                'id' => $decision->id,
                'version' => $decision->version,
                'decision' => $decision->decision,
                'cantidad_facturas' => $decision->cantidad_facturas,
                'saldo_total' => (float) $decision->saldo_total,
                'penalizacion_incorporada' => (float) $decision->penalizacion_incorporada,
                'usuario_nombre' => $decision->usuario_nombre,
                'motivo' => $decision->motivo,
                'created_at' => $decision->created_at?->toDateTimeString(),
            ],
        ]);
    }

    public function registrarHitoLiberacionProyecciones(Request $request)
    {
        $datos = $request->validate([
            'periodo' => ['required', 'date_format:Y-m-d'],
            'hito' => [
                'required',
                'in:' . implode(',', ModelComisionLiberacionHito::SECUENCIA),
            ],
            'observacion' => ['required', 'string', 'max:2000'],
            'metadata' => ['nullable', 'array'],
        ]);
        $permisos = [
            ModelComisionLiberacionHito::HITO_SIMULACION
                => SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION,
            ModelComisionLiberacionHito::HITO_COMPARACION
                => SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION,
            ModelComisionLiberacionHito::HITO_RESPALDO
                => SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION,
            ModelComisionLiberacionHito::HITO_REVISION_RRHH
                => SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION,
            ModelComisionLiberacionHito::HITO_REVISION_CONTABLE
                => SubMenu::OPCION_COMISIONES_AUTORIZAR_PROYECCION,
        ];
        $this->exigirPermisoProyeccion($permisos[$datos['hito']]);

        app(GestorLiberacionGradualComision::class)->registrar(
            $datos['periodo'],
            $datos['hito'],
            (int) Auth::id(),
            $datos['observacion'],
            $datos['metadata'] ?? []
        );

        return response()->json([
            'message' => 'El hito de liberación gradual fue confirmado.',
            'liberacion_gradual' => app(GestorLiberacionGradualComision::class)
                ->estado($datos['periodo']),
        ]);
    }

    public function guardarBorradorProyecciones(Request $request)
    {
        $datos = $request->validate([
            'fechaInicio' => ['required', 'date_format:Y-m-d'],
            'fechaFin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fechaInicio'],
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
            'fecha_corte_historico' => ['required', 'date_format:Y-m-d'],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'rol_id' => ['nullable', 'integer', 'min:1'],
            'observacion' => ['nullable', 'string', 'max:2000'],
        ]);
        $usuarioCreador = (int) Auth::id();

        if ($usuarioCreador <= 0) {
            abort(401, 'Debe iniciar sesión para guardar el borrador oficial.');
        }
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_CREAR_BORRADOR);

        $entrada = $this->construirEntradaBorrador($datos);
        $proyeccion = app(GestorBorradorComisionCompleto::class)->crear(
            $datos['fechaInicio'],
            $datos['fechaFin'],
            $entrada['filas'],
            $entrada['excluidas'],
            $entrada['politica_anterior'],
            $entrada['filtros'],
            $entrada['mora'],
            $usuarioCreador,
            $datos['observacion'] ?? null,
            $entrada['estados_usuario']
        );

        return response()->json([
            'message' => 'Comisión preliminar guardada con toda su evidencia y reservas.',
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function verificarCambiosProyecciones(
        Request $request,
        int $proyeccionId
    ) {
        $usuarioId = (int) Auth::id();
        if ($usuarioId <= 0) {
            abort(401, 'Debe iniciar sesión para verificar la versión oficial.');
        }
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION);

        $proyeccion = ModelComisionProyeccionPeriodo::query()
            ->with('snapshotCompleto')
            ->findOrFail($proyeccionId);
        if (!$proyeccion->snapshotCompleto) {
            abort(409, 'La versión seleccionada no contiene un snapshot completo.');
        }
        if ($proyeccion->estado === ModelComisionProyeccionPeriodo::ESTADO_CERRADA) {
            abort(409, 'Una comisión cerrada ya no puede volver a verificarse.');
        }

        $verificacion = $this->verificarProyeccionActual($proyeccion, $usuarioId);

        return response()->json([
            'message' => $verificacion->vigente
                ? 'La versión oficial continúa vigente.'
                : 'La versión oficial está desactualizada y debe regenerarse.',
            'verificacion' => [
                'vigente' => $verificacion->vigente,
                'componentes_cambiados' => $verificacion->componentes_cambiados,
                'usuario_nombre' => $verificacion->usuario_nombre,
                'created_at' => $verificacion->created_at?->toDateTimeString(),
            ],
        ]);
    }

    public function cerrarProyecciones(Request $request, int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION);
        $datos = $request->validate([
            'observacion' => ['required', 'string', 'max:2000'],
        ]);
        $usuarioId = (int) Auth::id();
        $proyeccion = ModelComisionProyeccionPeriodo::query()
            ->with('snapshotCompleto')
            ->findOrFail($proyeccionId);

        if ($proyeccion->estado !== ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR) {
            abort(409, 'La comisión debe estar en estado preliminar.');
        }

        $verificacion = $this->verificarProyeccionActual($proyeccion, $usuarioId);
        if (!$verificacion->vigente) {
            abort(409, 'La versión cambió y el cierre fue bloqueado.');
        }

        $cierre = app(GestorCierreProyeccionOficial::class)->cerrar(
            $proyeccion->id,
            $usuarioId,
            $datos['observacion']
        );
        $proyeccion = $proyeccion->fresh();

        return response()->json([
            'message' => 'La comisión preliminar fue cerrada correctamente.',
            'cierre' => [
                'id' => $cierre->id,
                'periodo' => $cierre->periodo->format('Y-m'),
                'comision_final' => (float) $cierre->comision_final,
                'cantidad_asesores' => $cierre->cantidad_asesores,
                'fecha_cierre' => $cierre->fecha_cierre?->toDateTimeString(),
            ],
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function marcarPagadaProyecciones(Request $request, int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_PAGAR_PROYECCION);
        $datos = $request->validate([
            'observacion' => ['required', 'string', 'max:2000'],
        ]);
        app(GestorCicloPresentacionComisionOficial::class)->marcarPagada(
            $proyeccionId,
            (int) Auth::id(),
            $datos['observacion']
        );
        $proyeccion = ModelComisionProyeccionPeriodo::findOrFail($proyeccionId);

        return response()->json([
            'message' => 'La comisión presentada fue marcada como pagada.',
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function reabrirProyecciones(Request $request, int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_REABRIR_PROYECCION);
        $datos = $request->validate([
            'observacion' => ['required', 'string', 'max:2000'],
        ]);
        app(GestorCicloPresentacionComisionOficial::class)->reabrir(
            $proyeccionId,
            (int) Auth::id(),
            $datos['observacion']
        );
        $proyeccion = ModelComisionProyeccionPeriodo::findOrFail($proyeccionId);

        return response()->json([
            'message' => 'La presentación fue reabierta. Ya puede generar una nueva versión.',
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function solicitarReaperturaProyecciones(Request $request, int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(
            SubMenu::OPCION_COMISIONES_SOLICITAR_REAPERTURA
        );
        $datos = $request->validate([
            'observacion' => ['required', 'string', 'max:2000'],
        ]);
        app(GestorCicloPresentacionComisionOficial::class)->solicitarReapertura(
            $proyeccionId,
            (int) Auth::id(),
            $datos['observacion']
        );
        $proyeccion = ModelComisionProyeccionPeriodo::findOrFail($proyeccionId);

        return response()->json([
            'message' => 'La solicitud de reapertura fue registrada para autorización.',
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function ajustarProyecciones(Request $request, int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_AJUSTAR_PROYECCION);
        $datos = $request->validate([
            'asesor_id' => ['required', 'integer', 'min:1'],
            'naturaleza' => ['required', 'in:cargo,abono'],
            'monto' => ['required', 'numeric', 'gt:0'],
            'motivo' => ['required', 'string', 'max:2000'],
            'clave_idempotencia' => ['required', 'string', 'max:191'],
        ]);
        $ajuste = app(GestorCicloPresentacionComisionOficial::class)->registrarAjuste(
            $proyeccionId,
            (int) $datos['asesor_id'],
            $datos['naturaleza'],
            (float) $datos['monto'],
            (int) Auth::id(),
            $datos['motivo'],
            $datos['clave_idempotencia']
        );
        $proyeccion = ModelComisionProyeccionPeriodo::findOrFail($proyeccionId);

        return response()->json([
            'message' => 'El ajuste fue registrado en el siguiente período abierto.',
            'ajuste' => [
                'id' => $ajuste->id,
                'periodo_aplicacion' => $ajuste->periodo_aplicacion->format('Y-m'),
                'naturaleza' => $ajuste->naturaleza,
                'monto' => (float) $ajuste->monto,
            ],
            'proyeccion' => $this->serializarProyeccionRevision($proyeccion),
        ]);
    }

    public function descargarAnexoMoraProyecciones(int $proyeccionId)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION);
        $cierre = ModelComisionProyeccionCierre::query()
            ->where('comision_proyeccion_periodo_id', $proyeccionId)
            ->with([
                'detalles',
                'proyeccion.snapshotCompleto',
                'proyeccion.moraDetalles',
            ])
            ->firstOrFail();
        $periodo = $cierre->periodo->format('Y_m');
        $version = $cierre->proyeccion->version;

        return Excel::download(
            new AnexoMoraCierreExport(
                $cierre,
                Auth::user()->name ?? 'Sistema'
            ),
            "Anexo_Mora_{$periodo}_v{$version}.xlsx"
        );
    }

    private function verificarProyeccionActual(
        ModelComisionProyeccionPeriodo $proyeccion,
        int $usuarioId
    ) {
        $filtros = $proyeccion->filtros ?? [];
        $datos = [
            'fechaInicio' => $filtros['fechaInicio']
                ?? $proyeccion->fecha_inicio->toDateString(),
            'fechaFin' => $filtros['fechaFin']
                ?? $proyeccion->fecha_fin->toDateString(),
            'fecha_corte' => $filtros['fecha_corte'] ?? null,
            'fecha_corte_historico' => $filtros['fecha_corte_historico'] ?? null,
            'porcentaje' => $filtros['porcentaje'] ?? null,
            'usuario_id' => $filtros['usuario_id'] ?? null,
            'rol_id' => $filtros['rol_id'] ?? null,
        ];

        validator($datos, [
            'fechaInicio' => ['required', 'date_format:Y-m-d'],
            'fechaFin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fechaInicio'],
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'fecha_corte_historico' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'rol_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $entrada = $this->construirEntradaBorrador($datos);
        $preparado = app(GestorBorradorComisionCompleto::class)->preparar(
            $datos['fechaInicio'],
            $datos['fechaFin'],
            $entrada['filas'],
            $entrada['excluidas'],
            $entrada['politica_anterior'],
            $entrada['filtros'],
            $entrada['mora'],
            $entrada['estados_usuario']
        );

        return app(DetectorCambiosProyeccionOficial::class)->verificar(
            $proyeccion->id,
            $preparado,
            $usuarioId
        );
    }

    private function serializarProyeccionRevision(
        ModelComisionProyeccionPeriodo $proyeccion
    ): array {
        $proyeccion->loadMissing([
            'snapshotCompleto',
            'ultimaVerificacion',
            'asesoresResumen',
            'moraDetalles',
            'estadosLog',
            'cierre.detalles',
            'cierre.ajustes',
        ]);
        $snapshot = $proyeccion->snapshotCompleto;
        $verificacion = $proyeccion->ultimaVerificacion;
        $asesorId = (int) data_get($proyeccion->filtros, 'usuario_id', 0);
        $asesores = $asesorId > 0
            ? $proyeccion->asesoresResumen->where('asesor_id', $asesorId)->values()
            : $proyeccion->asesoresResumen;
        $moraDetalles = $asesorId > 0
            ? $proyeccion->moraDetalles->where('asesor_id', $asesorId)->values()
            : $proyeccion->moraDetalles;
        $asesor = $asesores->first();
        $resumenMora = $asesorId > 0
            ? [
                'saldo_mora_total' => round((float) $moraDetalles->sum('saldo'), 2),
                'penalizacion_total' => round((float) $moraDetalles->sum('penalizacion'), 2),
                'penalizacion_autorizada' => round(
                    (float) $moraDetalles->sum('penalizacion_autorizada'),
                    2
                ),
                'penalizacion_excluida' => round(
                    (float) $moraDetalles->sum('penalizacion_excluida'),
                    2
                ),
            ]
            : $snapshot?->resumen_mora;
        $resumenConsolidado = $asesorId > 0 && $asesor
            ? [
                'asesores' => 1,
                'comision_base_oficial' => (float) $asesor->comision_base_oficial,
                'comision_final' => (float) $asesor->comision_final,
                'deuda_siguiente' => (float) $asesor->deuda_siguiente,
                'credito_siguiente' => (float) $asesor->credito_siguiente,
            ]
            : $snapshot?->resumen_consolidado;
        $detallesCierre = $proyeccion->cierre?->detalles ?? collect();
        $ajustesCierre = $proyeccion->cierre?->ajustes ?? collect();
        if ($asesorId > 0) {
            $detallesCierre = $detallesCierre->where('asesor_id', $asesorId)->values();
            $ajustesCierre = $ajustesCierre->where('asesor_id', $asesorId)->values();
        }

        return [
            'id' => $proyeccion->id,
            'periodo' => $proyeccion->periodo->format('Y-m'),
            'version' => $proyeccion->version,
            'estado' => $proyeccion->estado,
            'hash_snapshot' => $proyeccion->hash_snapshot,
            'asesor_id' => $asesorId ?: null,
            'asesor_nombre' => $asesor?->asesor_nombre,
            'comision_base_oficial' => $asesor
                ? (float) $asesor->comision_base_oficial
                : (float) $proyeccion->comision_base_oficial,
            'snapshot_completo' => $snapshot !== null,
            'verificacion' => $verificacion ? [
                'vigente' => $verificacion->vigente,
                'componentes_cambiados' => $verificacion->componentes_cambiados,
                'usuario_nombre' => $verificacion->usuario_nombre,
                'created_at' => $verificacion->created_at?->toDateTimeString(),
            ] : null,
            'revision' => $snapshot ? [
                'snapshot' => [
                    'resumen_mora' => $resumenMora,
                    'decision_historica' => $snapshot->decision_historica,
                    'resumen_consolidado' => $resumenConsolidado,
                    'comision_final' => $asesor
                        ? (float) $asesor->comision_final
                        : (float) $snapshot->comision_final,
                    'deuda_siguiente' => $asesor
                        ? (float) $asesor->deuda_siguiente
                        : (float) $snapshot->deuda_siguiente,
                    'credito_siguiente' => $asesor
                        ? (float) $asesor->credito_siguiente
                        : (float) $snapshot->credito_siguiente,
                ],
                'diferencias' => $verificacion?->componentes_cambiados ?? [],
                'asesores_inactivos' => ($asesorId > 0
                    ? $asesores
                    : $asesores->where('estado_asesor', '!=', 'activo'))
                    ->values()
                    ->map(fn ($asesor) => [
                        'asesor_nombre' => $asesor->asesor_nombre,
                        'estado_asesor' => $asesor->estado_asesor,
                        'comision_final' => (float) $asesor->comision_final,
                        'deuda_siguiente' => (float) $asesor->deuda_siguiente,
                        'requiere_revision' => $asesor->requiere_revision,
                    ])->all(),
                'exclusiones' => $moraDetalles
                    ->where('excluida', true)
                    ->values()
                    ->map(fn ($detalle) => [
                        'factura' => $detalle->factura_referencia,
                        'cliente' => $detalle->cliente_nombre,
                        'asesor' => $detalle->asesor_nombre,
                        'penalizacion_excluida' => (float) $detalle->penalizacion_excluida,
                        'exclusion_ids' => $detalle->exclusion_ids,
                    ])->all(),
                'historial' => $proyeccion->estadosLog
                    ->sortByDesc('id')
                    ->values()
                    ->map(fn ($log) => [
                        'estado_anterior' => $log->estado_anterior,
                        'estado_nuevo' => $log->estado_nuevo,
                        'usuario_nombre' => $log->usuario_nombre,
                        'observacion' => $log->observacion,
                        'created_at' => $log->created_at?->toDateTimeString(),
                    ])->all(),
            ] : null,
            'permisos' => $this->permisosFlujoProyeccion(),
            'usuario_autorizador' => $proyeccion->usuario_autorizador,
            'fecha_autorizacion' => $proyeccion->fecha_autorizacion?->toDateTimeString(),
            'cierre' => $proyeccion->cierre ? [
                'id' => $proyeccion->cierre->id,
                'estado' => $proyeccion->cierre->estado,
                'activo' => $proyeccion->cierre->activo,
                'comision_final' => $asesorId > 0
                    ? round((float) $detallesCierre->sum('comision_final'), 4)
                    : (float) $proyeccion->cierre->comision_final,
                'cantidad_asesores' => $asesorId > 0
                    ? $detallesCierre->count()
                    : $proyeccion->cierre->cantidad_asesores,
                'usuario_nombre' => $proyeccion->cierre->usuario_nombre,
                'observacion' => $proyeccion->cierre->observacion,
                'fecha_cierre' => $proyeccion->cierre->fecha_cierre?->toDateTimeString(),
                'usuario_pago_nombre' => $proyeccion->cierre->usuario_pago_nombre,
                'observacion_pago' => $proyeccion->cierre->observacion_pago,
                'fecha_pago' => $proyeccion->cierre->fecha_pago?->toDateTimeString(),
                'usuario_solicito_reapertura_nombre' => $proyeccion->cierre
                    ->usuario_solicito_reapertura_nombre,
                'observacion_solicitud_reapertura' => $proyeccion->cierre
                    ->observacion_solicitud_reapertura,
                'fecha_solicitud_reapertura' => $proyeccion->cierre
                    ->fecha_solicitud_reapertura?->toDateTimeString(),
                'usuario_reabrio_nombre' => $proyeccion->cierre->usuario_reabrio_nombre,
                'observacion_reapertura' => $proyeccion->cierre->observacion_reapertura,
                'fecha_reapertura' => $proyeccion->cierre
                    ->fecha_reapertura?->toDateTimeString(),
                'detalles' => $detallesCierre->map(fn ($detalle) => [
                    'asesor_id' => $detalle->asesor_id,
                    'asesor_nombre' => $detalle->asesor_nombre,
                ])->values()->all(),
                'ajustes' => $ajustesCierre->map(fn ($ajuste) => [
                    'id' => $ajuste->id,
                    'asesor_nombre' => $ajuste->asesor_nombre,
                    'periodo_aplicacion' => $ajuste->periodo_aplicacion->format('Y-m'),
                    'naturaleza' => $ajuste->naturaleza,
                    'monto' => (float) $ajuste->monto,
                    'motivo' => $ajuste->motivo,
                ])->values()->all(),
            ] : null,
            'created_at' => $proyeccion->created_at?->toDateTimeString(),
        ];
    }

    private function permisosFlujoProyeccion(): array
    {
        $usuario = Auth::user();

        return [
            'ver' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_VER_PROYECCIONES
            ) ?? false,
            'simular' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION
            ) ?? false,
            'crear_borrador' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_CREAR_BORRADOR
            ) ?? false,
            'exclusiones_periodo' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_EXCLUSIONES_PERIODO
            ) ?? false,
            'exclusiones_globales' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_EXCLUSIONES_GLOBALES
            ) ?? false,
            'decidir_historica' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_DECIDIR_MORA_HISTORICA
            ) ?? false,
            'revisar' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION
            ) ?? false,
            'autorizar' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_AUTORIZAR_PROYECCION
            ) ?? false,
            'cerrar' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION
            ) ?? false,
            'pagar' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_PAGAR_PROYECCION
            ) ?? false,
            'solicitar_reapertura' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_SOLICITAR_REAPERTURA
            ) ?? false,
            'reabrir' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_REABRIR_PROYECCION
            ) ?? false,
            'ajustar' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_AJUSTAR_PROYECCION
            ) ?? false,
            'auditoria' => $usuario?->tienePermiso(
                SubMenu::OPCION_COMISIONES_VER_AUDITORIA
            ) ?? false,
        ];
    }

    private function exigirPermisoProyeccion(string $permiso): void
    {
        $usuario = Auth::user();
        abort_unless($usuario, 401, 'Debe iniciar sesión para realizar esta operación.');
        abort_unless(
            $usuario->tienePermiso($permiso),
            403,
            'No tiene permiso para realizar esta operación.'
        );
    }

    private function construirEntradaBorrador(array $datos): array
    {
        $requestReporte = Request::create(
            '/comision/reporte/proyecciones',
            'GET',
            $datos
        );
        $payload = json_decode($this->reporteProyecciones($requestReporte)->getContent(), true);
        $filas = array_values($payload['data'] ?? []);
        $excluidas = array_values($payload['excluidas'] ?? []);
        $usuarios = collect($filas)
            ->merge($excluidas)
            ->pluck('usuario_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        $politicaAnterior = $usuarios->mapWithKeys(fn (int $id) => [$id => 0.0])->all();

        foreach ($usuarios as $usuarioId) {
            $filasPolitica = $this->consolidarFilasPoliticaAnterior($excluidas, $usuarioId);
            if ($filasPolitica->isEmpty()) {
                continue;
            }

            $requestPolitica = Request::create(
                '/comision/politica-anterior/calcular-comisiones',
                'POST',
                [
                    'factura_ids' => $filasPolitica->pluck('factura_id')->all(),
                    'filas' => $filasPolitica->all(),
                    'usuario_id' => $usuarioId,
                    'fecha_inicio' => $datos['fechaInicio'],
                    'fecha_final' => $datos['fechaFin'],
                ]
            );
            $respuestaPolitica = app(ComisionPoliticaAnterior::class)
                ->calcularComisionesFacturas($requestPolitica);
            $payloadPolitica = json_decode($respuestaPolitica->getContent(), true);

            if ($respuestaPolitica->getStatusCode() !== 200) {
                abort(
                    409,
                    $payloadPolitica['message']
                        ?? "No fue posible resolver la Política Anterior del usuario #{$usuarioId}."
                );
            }

            $politicaAnterior[$usuarioId] = round(
                (float) data_get($payloadPolitica, 'totales.total_comision', 0),
                4
            );
        }

        $estadosUsuario = DB::table('users')
            ->whereIn('id', $usuarios)
            ->pluck('estado_id', 'id')
            ->map(fn ($estado) => (int) $estado === 1 ? 'activo' : 'inactivo')
            ->all();
        $periodo = substr($datos['fecha_corte'], 0, 7);
        $mora = app(CalculadorMoraGlobalComisiones::class)->calcular(
            $datos['fecha_corte'],
            (float) $datos['porcentaje'],
            $datos['fecha_corte_historico'],
            ($asesorId = (int) ($datos['usuario_id'] ?? 0)) > 0
                ? $asesorId
                : null
        );
        $mora = app(GestorExclusionesMora::class)->aplicar($mora, $periodo);
        $filtros = [
            'fechaInicio' => $datos['fechaInicio'],
            'fechaFin' => $datos['fechaFin'],
            'usuario_id' => $datos['usuario_id'] ?? null,
            'rol_id' => $datos['rol_id'] ?? null,
            'fecha_corte' => $datos['fecha_corte'],
            'fecha_corte_historico' => $datos['fecha_corte_historico'],
            'porcentaje' => (float) $datos['porcentaje'],
        ];

        return [
            'filas' => $filas,
            'excluidas' => $excluidas,
            'politica_anterior' => $politicaAnterior,
            'estados_usuario' => $estadosUsuario,
            'mora' => $mora,
            'filtros' => $filtros,
        ];
    }

    private function excluirParticipacionesReservadas(
        array $filas,
        array $excluidas,
        int $asesorId,
        string $fechaInicio,
        string $fechaFin
    ): array {
        if (
            $asesorId <= 0
            || !DB::getSchemaBuilder()->hasTable('comision_proyeccion_reserva')
        ) {
            return [$filas, $excluidas];
        }

        $reservadas = DB::table('comision_proyeccion_reserva')
            ->where('asesor_id', $asesorId)
            ->where('activa', true)
            ->where(function ($query) use ($fechaInicio, $fechaFin) {
                $query->whereDate('fecha_inicio', '!=', $fechaInicio)
                    ->orWhereDate('fecha_fin', '!=', $fechaFin);
            })
            ->pluck('clave_participacion')
            ->flip();
        if ($reservadas->isEmpty()) {
            return [$filas, $excluidas];
        }

        $filtrar = function (array $fila) use ($asesorId, $reservadas): bool {
            if (
                (int) ($fila['usuario_id'] ?? 0) !== $asesorId
                || (int) ($fila['factura_id'] ?? 0) <= 0
            ) {
                return true;
            }

            $clave = hash('sha256', implode('|', [
                $asesorId,
                (int) $fila['factura_id'],
                (int) ($fila['rol_id'] ?? 0),
                (string) ($fila['capacidad'] ?? ''),
            ]));

            return !$reservadas->has($clave);
        };

        return [
            array_values(array_filter($filas, $filtrar)),
            array_values(array_filter($excluidas, $filtrar)),
        ];
    }

    /**
     * Auditoría de brecha AP vs FC:
     * - Base AP: facturas cerradas/pagadas por aplicación de pagos.
     * - Base FC: facturas con comisión generada en facturas_comision.
     *
     * Retorna facturas pagadas con brecha:
     * - sin_comision: no existe FC activa para la factura.
     * - desfase_mes: existe FC activa pero no en el mes del pago/cierre AP.
     */
    public function reporteBrechaApFc(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_AUDITORIA);
        [$fi, $ff] = $this->resolveDateRange($request);
        $tipoBrecha = trim((string) $request->input('tipo_brecha', 'all')); // all|sin_comision|desfase_mes

        if (!in_array($tipoBrecha, ['all', 'sin_comision', 'desfase_mes'], true)) {
            $tipoBrecha = 'all';
        }

        $cierresAp = DB::table('aplicacion_pagos as ap')
            ->leftJoin('abonos_creditos as ac', function ($join) {
                $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                    ->where('ac.estado_abono', '=', 1);
            })
            ->where('ap.estado', 1)
            ->where(function ($q) {
                $q->where('ap.estado_cerrado', 2)
                    ->orWhere('ap.saldo', '<=', 0.0001);
            })
            ->groupBy('ap.factura_id')
            ->selectRaw("ap.factura_id,
                         COALESCE(MAX(DATE(ac.fecha_pago)), MAX(DATE(ap.fecha_cierre_factura))) as fecha_pago_cierre")
            ->havingRaw('fecha_pago_cierre IS NOT NULL')
            ->havingBetween('fecha_pago_cierre', [$fi, $ff])
            ->get();

        if ($cierresAp->isEmpty()) {
            return response()->json([
                'data' => [],
                'totales' => [
                    'facturas_pagadas_ap' => 0,
                    'facturas_con_brecha' => 0,
                    'sin_comision' => 0,
                    'desfase_mes' => 0,
                ],
                'meta' => [
                    'fecha_inicio' => $fi,
                    'fecha_fin' => $ff,
                    'tipo_brecha' => $tipoBrecha,
                ],
            ]);
        }

        $cierresPorFactura = $cierresAp->keyBy('factura_id');
        $facturaIds = $cierresAp->pluck('factura_id')->map(fn($v) => (int) $v)->values()->all();

        $facturasInfo = DB::table('factura as f')
            ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as ug', 'ug.id', '=', 'f.gestor_entrega')
            ->whereIn('f.id', $facturaIds)
            ->selectRaw("f.id,
                         f.cai,
                         COALESCE(f.sub_total, 0) as sub_total_factura,
                         cl.nombre as cliente,
                         uf.name as facturador,
                         uv.name as vendedor,
                         ug.name as gestor_entrega")
            ->get()
            ->keyBy('id');

        $fcRows = DB::table('facturas_comision')
            ->where('estado_id', 1)
            ->whereIn('factura_id', $facturaIds)
            ->selectRaw("factura_id,
                         DATE_FORMAT(fecha_cierre_factura, '%Y-%m-01') as mes_fc,
                         COUNT(*) as registros_fc,
                         SUM(monto_rol) as total_comision_fc")
            ->groupBy('factura_id', 'mes_fc')
            ->get();

        $fcByFactura = [];
        foreach ($fcRows as $row) {
            $fid = (int) $row->factura_id;
            if (!isset($fcByFactura[$fid])) {
                $fcByFactura[$fid] = [
                    'meses' => [],
                    'registros' => 0,
                    'total_comision' => 0.0,
                ];
            }

            $fcByFactura[$fid]['meses'][] = (string) $row->mes_fc;
            $fcByFactura[$fid]['registros'] += (int) $row->registros_fc;
            $fcByFactura[$fid]['total_comision'] += (float) $row->total_comision_fc;
        }

        $data = [];
        $sinComision = 0;
        $desfaseMes = 0;

        foreach ($facturaIds as $facturaId) {
            $cierre = $cierresPorFactura->get($facturaId);
            if (!$cierre || empty($cierre->fecha_pago_cierre)) {
                continue;
            }

            $mesAp = Carbon::parse($cierre->fecha_pago_cierre)->startOfMonth()->format('Y-m-01');
            $fcMeta = $fcByFactura[$facturaId] ?? null;
            $tieneFc = !empty($fcMeta) && ($fcMeta['registros'] ?? 0) > 0;
            $tieneFcMismoMes = $tieneFc && in_array($mesAp, $fcMeta['meses'], true);

            if ($tieneFcMismoMes) {
                continue;
            }

            $tipo = $tieneFc ? 'desfase_mes' : 'sin_comision';

            if ($tipoBrecha !== 'all' && $tipoBrecha !== $tipo) {
                continue;
            }

            if ($tipo === 'sin_comision') {
                $sinComision++;
            } else {
                $desfaseMes++;
            }

            $info = $facturasInfo->get($facturaId);

            $data[] = [
                'factura_id' => (int) $facturaId,
                'factura' => (string) ($info->cai ?? ('#' . $facturaId)),
                'fecha_pago_cierre_ap' => (string) $cierre->fecha_pago_cierre,
                'mes_ap' => $mesAp,
                'tipo_brecha' => $tipo,
                'cliente' => (string) ($info->cliente ?? 'N/A'),
                'facturador' => (string) ($info->facturador ?? 'N/A'),
                'vendedor' => (string) ($info->vendedor ?? 'N/A'),
                'gestor_entrega' => (string) ($info->gestor_entrega ?? 'N/A'),
                'sub_total_factura' => round((float) ($info->sub_total_factura ?? 0), 4),
                'fc_registros' => (int) ($fcMeta['registros'] ?? 0),
                'fc_meses' => !empty($fcMeta['meses']) ? array_values(array_unique($fcMeta['meses'])) : [],
                'fc_total_comision' => round((float) ($fcMeta['total_comision'] ?? 0), 4),
            ];
        }

        $data = collect($data)
            ->sortBy([
                ['fecha_pago_cierre_ap', 'asc'],
                ['factura', 'asc'],
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => $data,
            'totales' => [
                'facturas_pagadas_ap' => count($facturaIds),
                'facturas_con_brecha' => count($data),
                'sin_comision' => $sinComision,
                'desfase_mes' => $desfaseMes,
            ],
            'meta' => [
                'fecha_inicio' => $fi,
                'fecha_fin' => $ff,
                'tipo_brecha' => $tipoBrecha,
            ],
        ]);
    }

    /**
     * Reprocesa facturas marcadas como sin_comision (AP cerrada/pagada sin FC activa).
     */
    public function reprocesarBrechaApFc(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION);
        $facturaIds = collect($request->input('factura_ids', []))
            ->map(fn($v) => (int) $v)
            ->filter(fn($v) => $v > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($facturaIds)) {
            return response()->json([
                'error' => 'Debe enviar al menos una factura para reprocesar.'
            ], 422);
        }

        $generador = app(GeneradorFacturasComision::class);
        $aplicadorRetencion = app(AplicadorRetencionesMora::class);
        $procesador = app(ProcesadorComisiones::class);

        $resultados = [];
        $creadas = 0;
        $omitidas = 0;
        $errores = 0;

        foreach ($facturaIds as $facturaId) {
            DB::beginTransaction();
            try {
                // Si ya existe comisión activa, ya no es sin_comision; omitir.
                if (DB::table('facturas_comision')->where('factura_id', $facturaId)->where('estado_id', 1)->exists()) {
                    $omitidas++;
                    $resultados[] = [
                        'factura_id' => $facturaId,
                        'estado' => 'omitida',
                        'motivo' => 'La factura ya tiene comisión activa.',
                    ];
                    DB::commit();
                    continue;
                }

                $apCierre = DB::table('aplicacion_pagos as ap')
                    ->leftJoin('abonos_creditos as ac', function ($join) {
                        $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                            ->where('ac.estado_abono', '=', 1);
                    })
                    ->where('ap.estado', 1)
                    ->where('ap.factura_id', $facturaId)
                    ->where(function ($q) {
                        $q->where('ap.estado_cerrado', 2)
                            ->orWhere('ap.saldo', '<=', 0.0001);
                    })
                    ->groupBy('ap.id', 'ap.factura_id', 'ap.fecha_cierre_factura')
                    ->selectRaw("ap.id as aplicacion_pagos_id,
                                 COALESCE(MAX(DATE(ac.fecha_pago)), DATE(ap.fecha_cierre_factura)) as fecha_pago_cierre")
                    ->havingRaw('fecha_pago_cierre IS NOT NULL')
                    ->orderByDesc('fecha_pago_cierre')
                    ->first();

                if (!$apCierre) {
                    $omitidas++;
                    $resultados[] = [
                        'factura_id' => $facturaId,
                        'estado' => 'omitida',
                        'motivo' => 'No se encontró cierre/pago válido en aplicación de pagos.',
                    ];
                    DB::commit();
                    continue;
                }

                $arrayFacturasComision = $generador->generar(
                    $facturaId,
                    (int) $apCierre->aplicacion_pagos_id,
                    (string) $apCierre->fecha_pago_cierre
                );

                if (empty($arrayFacturasComision)) {
                    $omitidas++;
                    $resultados[] = [
                        'factura_id' => $facturaId,
                        'estado' => 'omitida',
                        'motivo' => 'No fue posible generar comisión (escala/configuración no aplicable).',
                    ];
                    DB::commit();
                    continue;
                }

                $arrayFacturasComision = $aplicadorRetencion->aplicar($arrayFacturasComision, $facturaId);

                $montoTotal = 0.0;
                foreach ($arrayFacturasComision as $factura) {
                    $montoTotal += (float) ($factura['monto_rol'] ?? 0);
                    $procesador->procesar($factura);
                }

                $creadas++;
                $resultados[] = [
                    'factura_id' => $facturaId,
                    'estado' => 'creada',
                    'motivo' => 'Comisión generada y procesada correctamente.',
                    'registros_fc' => count($arrayFacturasComision),
                    'monto_total' => round($montoTotal, 4),
                ];

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                $errores++;
                $resultados[] = [
                    'factura_id' => $facturaId,
                    'estado' => 'error',
                    'motivo' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'resultados' => $resultados,
            'totales' => [
                'solicitadas' => count($facturaIds),
                'creadas' => $creadas,
                'omitidas' => $omitidas,
                'errores' => $errores,
            ],
        ]);
    }

    /**
     * Ranking de empleados por comisión total en el período
     */
    public function reporteRanking(Request $request)
    {
        [$fiDate, $ffDate] = $this->resolveDateRange($request);
        $fiMes = date('Y-m-01', strtotime($fiDate));
        $ffMes = date('Y-m-01', strtotime($ffDate));
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $query = DB::table('comision_empleado as ce')
            ->join('users as u', 'u.id', '=', 'ce.users_comision')
            ->join('rol as r',   'r.id', '=', 'ce.rol_id')
            ->whereBetween('ce.mes_comision', [$fiMes, $ffMes])
            ->where('ce.estado_id', 1)
            ->groupBy('u.id', 'u.name', 'r.id', 'r.nombre')
            ->select(
                DB::raw('CONCAT(u.id,"-",r.id) as id'),
                'u.name as empleado',
                'r.nombre as rol',
                DB::raw('SUM(ce.comision_acumulada) as total_comision'),
                DB::raw('COUNT(ce.id)               as meses_activos'),
                DB::raw('MAX(ce.comision_acumulada)  as mejor_mes'),
                DB::raw('AVG(ce.comision_acumulada)  as promedio_mes')
            )
            ->orderByRaw('SUM(ce.comision_acumulada) DESC');

        if ($empleadoId > 0) {
            $query->where('ce.users_comision', $empleadoId);
        }
        if ($rolId > 0) {
            $query->where('ce.rol_id', $rolId);
        }

        return DataTables::of($query)->make(true);
    }

    /**
     * Comparativo mensual de comisiones
     */
    public function reporteComparativo(Request $request)
    {
        [$fiDate, $ffDate] = $this->resolveDateRange($request);
        $fiMes = date('Y-m-01', strtotime($fiDate));
        $ffMes = date('Y-m-01', strtotime($ffDate));
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $query = DB::table('comision_empleado as ce')
            ->whereBetween('ce.mes_comision', [$fiMes, $ffMes])
            ->where('ce.estado_id', 1)
            ->groupByRaw('YEAR(ce.mes_comision), MONTH(ce.mes_comision), ce.mes_comision')
            ->select(
                DB::raw("DATE_FORMAT(ce.mes_comision,'%Y-%m')  as mes_clave"),
                DB::raw("DATE_FORMAT(ce.mes_comision,'%M %Y')  as mes"),
                DB::raw('SUM(ce.comision_acumulada)           as total_comisiones'),
                DB::raw('COUNT(DISTINCT ce.users_comision)  as empleados'),
                DB::raw('COUNT(DISTINCT ce.rol_id)          as roles'),
                DB::raw('MAX(ce.comision_acumulada)          as mayor_comision'),
                DB::raw('MIN(ce.comision_acumulada)          as menor_comision')
            )
            ->orderBy('mes_clave');

        if ($empleadoId > 0) {
            $query->where('ce.users_comision', $empleadoId);
        }
        if ($rolId > 0) {
            $query->where('ce.rol_id', $rolId);
        }

        return DataTables::of($query)->make(true);
    }

    /**
     * Reporte de comisiones reversadas (anulación de pagos)
     */
    public function reporteReversiones(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $fechaInicio = $fi . ' 00:00:00';
        $fechaFin = $ff . ' 23:59:59';
        $empleadoId = (int) $request->input('empleado_id', 0);
        $rolId = (int) $request->input('rol_id', 0);

        $query = DB::table('comision_reversiones as cr')
            ->leftJoin('factura as f', 'f.id', '=', 'cr.factura_id')
            ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('users as ua', 'ua.id', '=', 'cr.usr_anulo')
            ->leftJoin('facturas_comision as fc', 'fc.factura_id', '=', 'cr.factura_id')
            ->whereBetween('cr.created_at', [$fechaInicio, $fechaFin])
            ->when($rolId > 0, function ($q) use ($rolId) {
                $q->where('fc.rol_id', $rolId);
            })
            ->when($empleadoId > 0, function ($q) use ($empleadoId) {
                $q->whereRaw(
                    "CASE fc.tipo_comision
                        WHEN 1 THEN f.users_id
                        WHEN 2 THEN f.users_id
                        WHEN 3 THEN f.vendedor
                        WHEN 4 THEN f.gestor_entrega
                        ELSE NULL
                    END = ?",
                    [$empleadoId]
                );
            })
            ->select(
                'cr.id',
                'cr.abono_id',
                'cr.factura_id',
                'cr.aplicacion_pagos_id',
                'cr.monto_abono_anulado',
                'cr.tenia_comisiones',
                'cr.comisiones_revertidas',
                'cr.motivo',
                'cr.factura_reabierta',
                'cr.created_at',
                'f.cai as factura',
                'cl.nombre as cliente',
                'ua.name as usuario_anulo'
            )
            ->groupBy(
                'cr.id',
                'cr.abono_id',
                'cr.factura_id',
                'cr.aplicacion_pagos_id',
                'cr.monto_abono_anulado',
                'cr.tenia_comisiones',
                'cr.comisiones_revertidas',
                'cr.motivo',
                'cr.factura_reabierta',
                'cr.created_at',
                'f.cai',
                'cl.nombre',
                'ua.name'
            );

        return DataTables::of($query)
            ->addColumn('total_revertido', function ($row) {
                $items = [];
                if (!empty($row->comisiones_revertidas)) {
                    $tmp = json_decode($row->comisiones_revertidas, true);
                    if (is_array($tmp)) {
                        $items = $tmp;
                    }
                }

                $total = 0;
                foreach ($items as $it) {
                    $total += (float) ($it['monto_revertido'] ?? 0);
                }

                return round($total, 2);
            })
            ->addColumn('comisiones_afectadas', function ($row) {
                $items = [];
                if (!empty($row->comisiones_revertidas)) {
                    $tmp = json_decode($row->comisiones_revertidas, true);
                    if (is_array($tmp)) {
                        $items = $tmp;
                    }
                }
                return count($items);
            })
            ->make(true);
    }

    private function obtenerRolesComisionablesActivos(): array
    {
        return DB::table('rol as r')
            ->join('comision_escala as ce', function ($join) {
                $join->on('ce.rol_id', '=', 'r.id')
                    ->where('ce.estado_id', 1);
            })
            ->leftJoin('comision_rol_config as crc', 'crc.rol_id', '=', 'r.id')
            ->where('r.estado_id', 1)
            ->where(function ($q) {
                $q->whereNull('crc.calcular')
                    ->orWhere('crc.calcular', 1);
            })
            ->distinct()
            ->pluck('r.id')
            ->map(fn($v) => (int) $v)
            ->values()
            ->all();
    }

    private function construirFilasRevisionFacturas(string $fi, string $ff, int $usuarioId, int $rolIdFiltro): array
    {
        $rolesComisionables = $this->obtenerRolesComisionablesActivos();
        $rolesComisionablesSet = array_flip($rolesComisionables);

        $apRows = DB::table('aplicacion_pagos as ap')
            ->leftJoin('abonos_creditos as ac', function ($join) {
                $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                    ->where('ac.estado_abono', '=', 1);
            })
            ->where('ap.estado', 1)
            ->where('ap.estado_cerrado', 2)
            ->groupBy('ap.id', 'ap.factura_id', 'ap.estado_cerrado', 'ap.saldo', 'ap.fecha_cierre_factura')
            ->selectRaw("ap.id as aplicacion_pagos_id,
                         ap.factura_id,
                         ap.estado_cerrado,
                         COALESCE(ap.saldo, 0) as saldo,
                         COALESCE(MAX(DATE(ac.fecha_pago)), DATE(ap.fecha_cierre_factura)) as fecha_pago_revision,
                         COALESCE(SUM(ac.monto_abonado), 0) as monto_abonado_total,
                         COUNT(ac.id) as cantidad_abonos,
                         MAX(DATE(ac.fecha_pago)) as fecha_ultimo_abono")
            ->havingRaw('fecha_pago_revision IS NOT NULL')
            ->havingBetween('fecha_pago_revision', [$fi, $ff])
            ->get();

        if ($apRows->isEmpty()) {
            return [];
        }

        $facturaIds = $apRows->pluck('factura_id')->map(fn($v) => (int) $v)->unique()->values()->all();

        $facturas = DB::table('factura as f')
            ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as ug', 'ug.id', '=', 'f.gestor_entrega')
            ->leftJoin('cliente_categoria_escala as cce', 'cce.id', '=', 'cl.cliente_categoria_escala_id')
            ->whereIn('f.id', $facturaIds)
            ->selectRaw("f.id,
                         f.cai,
                         COALESCE(f.sub_total, 0) as sub_total,
                         COALESCE(f.total, 0) as total_factura,
                         DATE_FORMAT(f.created_at, '%Y-%m-%d %H:%i:%s') as fecha_creacion_factura,
                         f.users_id as facturador_id,
                         uf.name as facturador,
                         f.vendedor as vendedor_id,
                         uv.name as vendedor,
                         f.gestor_entrega as gestor_id,
                         ug.name as gestor_entrega,
                         cl.nombre as cliente,
                         cl.cliente_categoria_escala_id,
                         cce.nombre_categoria as escala_cliente")
            ->get()
            ->keyBy('id');

        $rolesNombre = DB::table('rol')
            ->whereIn('id', $rolesComisionables)
            ->pluck('nombre', 'id')
            ->mapWithKeys(fn($v, $k) => [(int) $k => (string) $v])
            ->all();

        $rows = [];

        foreach ($apRows as $ap) {
            $facturaId = (int) $ap->factura_id;
            $factura = $facturas->get($facturaId);
            if (!$factura) {
                continue;
            }

            $targets = [
                [
                    'capacidad' => 'TELEASESOR',
                    'rol_id' => 3,
                    'user_id' => (int) ($factura->facturador_id ?? 0),
                    'usuario' => (string) ($factura->facturador ?? ''),
                ],
                [
                    'capacidad' => 'ASESOR',
                    'rol_id' => 2,
                    'user_id' => (int) ($factura->vendedor_id ?? 0),
                    'usuario' => (string) ($factura->vendedor ?? ''),
                ],
                [
                    'capacidad' => 'GESTOR_ENTREGA',
                    'rol_id' => 16,
                    'user_id' => (int) ($factura->gestor_id ?? 0),
                    'usuario' => (string) ($factura->gestor_entrega ?? ''),
                ],
            ];

            foreach ($targets as $target) {
                $targetRolId = (int) $target['rol_id'];
                $targetUserId = (int) $target['user_id'];

                if ($targetUserId <= 0) {
                    continue;
                }

                if (!isset($rolesComisionablesSet[$targetRolId])) {
                    continue;
                }

                if ($rolIdFiltro > 0 && $targetRolId !== $rolIdFiltro) {
                    continue;
                }

                if ($usuarioId > 0 && $targetUserId !== $usuarioId) {
                    continue;
                }

                $rows[] = [
                    'aplicacion_pagos_id' => (int) $ap->aplicacion_pagos_id,
                    'factura_id' => $facturaId,
                    'factura' => (string) ($factura->cai ?? ('#' . $facturaId)),
                    'fecha_pago_revision' => (string) ($ap->fecha_pago_revision ?? ''),
                    'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                    'estado_cerrado' => (int) ($ap->estado_cerrado ?? 0),
                    'saldo' => round((float) ($ap->saldo ?? 0), 4),
                    'monto_abonado_total' => round((float) ($ap->monto_abonado_total ?? 0), 4),
                    'cantidad_abonos' => (int) ($ap->cantidad_abonos ?? 0),
                    'fecha_ultimo_abono' => (string) ($ap->fecha_ultimo_abono ?? ''),
                    'cliente' => (string) ($factura->cliente ?? 'N/A'),
                    'escala_cliente' => (string) ($factura->escala_cliente ?? 'N/A'),
                    'facturador' => (string) ($factura->facturador ?? 'N/A'),
                    'vendedor' => (string) ($factura->vendedor ?? 'N/A'),
                    'gestor_entrega' => (string) ($factura->gestor_entrega ?? 'N/A'),
                    'capacidad' => (string) $target['capacidad'],
                    'rol_id' => $targetRolId,
                    'rol_nombre' => (string) ($rolesNombre[$targetRolId] ?? ('Rol #' . $targetRolId)),
                    'usuario_id' => $targetUserId,
                    'usuario' => (string) ($target['usuario'] ?: ('Usuario #' . $targetUserId)),
                    'sub_total_factura' => round((float) ($factura->sub_total ?? 0), 4),
                    'total_factura' => round((float) ($factura->total_factura ?? 0), 4),
                    'cliente_categoria_escala_id' => (int) ($factura->cliente_categoria_escala_id ?? 0),
                ];
            }
        }

        return collect($rows)
            ->sortBy([
                ['fecha_pago_revision', 'asc'],
                ['factura', 'asc'],
                ['capacidad', 'asc'],
            ])
            ->values()
            ->all();
    }

    public function reporteRevisionFacturasFactura(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $usuarioId = (int) $request->input('usuario_id', 0);
        $rolIdFiltro = (int) $request->input('rol_id', 0);

        $rows = $this->construirFilasRevisionFacturas($fi, $ff, $usuarioId, $rolIdFiltro);

        $totales = [
            'facturas' => count(array_unique(array_map(fn($r) => (int) $r['factura_id'], $rows))),
            'registros' => count($rows),
            'monto_abonado_total' => round(array_sum(
                array_map(fn($r) => (float) $r['monto_abonado_total'],
                    array_values(array_reduce($rows, function ($carry, $r) {
                        $id = (int) $r['factura_id'];
                        if (!isset($carry[$id])) { $carry[$id] = $r; }
                        return $carry;
                    }, []))
                )
            ), 4),
            'sub_total_total' => round(array_sum(
                array_map(fn($r) => (float) $r['sub_total_factura'],
                    array_values(array_reduce($rows, function ($carry, $r) {
                        $id = (int) $r['factura_id'];
                        if (!isset($carry[$id])) { $carry[$id] = $r; }
                        return $carry;
                    }, []))
                )
            ), 4),
            'total_factura_total' => round(array_sum(
                array_map(fn($r) => (float) $r['total_factura'],
                    array_values(array_reduce($rows, function ($carry, $r) {
                        $id = (int) $r['factura_id'];
                        if (!isset($carry[$id])) { $carry[$id] = $r; }
                        return $carry;
                    }, []))
                )
            ), 4),
        ];

        return response()->json([
            'data' => $rows,
            'totales' => $totales,
            'meta' => [
                'fecha_inicio' => $fi,
                'fecha_fin' => $ff,
            ],
        ]);
    }

    public function reporteRevisionFacturasProductos(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $usuarioId = (int) $request->input('usuario_id', 0);
        $rolIdFiltro = (int) $request->input('rol_id', 0);

        $filasFactura = $this->construirFilasRevisionFacturas($fi, $ff, $usuarioId, $rolIdFiltro);

        if (empty($filasFactura)) {
            return response()->json([
                'data' => [],
                'totales' => [
                    'facturas' => 0,
                    'registros' => 0,
                    'cantidad_total' => 0,
                    'base_unitaria_total' => 0,
                    'base_precio_seleccionado_total' => 0,
                ],
                'meta' => [
                    'fecha_inicio' => $fi,
                    'fecha_fin' => $ff,
                ],
            ]);
        }

        $facturaIds = array_values(array_unique(array_map(fn($r) => (int) $r['factura_id'], $filasFactura)));

        $lineasFactura = DB::table('venta_has_producto as vhp')
            ->leftJoin('producto as p', 'p.id', '=', 'vhp.producto_id')
            ->leftJoin('precios_producto_carga as ppc', 'ppc.id', '=', 'vhp.precios_producto_carga_id')
            ->leftJoin('categoria_precios as cp', 'cp.id', '=', 'ppc.categoria_precios_id')
            ->whereIn('vhp.factura_id', $facturaIds)
            ->selectRaw("vhp.factura_id,
                         vhp.producto_id,
                         p.nombre as producto,
                         COALESCE(vhp.cantidad, 0) as cantidad,
                         COALESCE(vhp.precio_unidad, 0) as precio_unidad,
                         COALESCE(vhp.precioSeleccionado, 0) as precio_seleccionado,
                         vhp.idPrecioSeleccionado,
                         vhp.precios_producto_carga_id,
                         ppc.categoria_precios_id,
                         cp.nombre as categoria_precio,
                         cp.cliente_categoria_escala_id as categoria_cliente_precio_id")
            ->get()
            ->groupBy('factura_id');

        $clienteEscalaIds = collect($filasFactura)
            ->pluck('cliente_categoria_escala_id')
            ->filter(fn($v) => (int) $v > 0)
            ->map(fn($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        $categoriaIds = $lineasFactura
            ->flatten(1)
            ->pluck('categoria_precios_id')
            ->filter(fn($v) => (int) $v > 0)
            ->map(fn($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
        $resolverCategoriaComision = CategoriaComisionPorPrecio::cargar(
            $lineasFactura->flatten(1)->pluck('producto_id'),
            $clienteEscalaIds
        );
        $categoriaIds = array_values(array_unique(array_merge(
            $categoriaIds,
            $resolverCategoriaComision->categoriaIds()
        )));

        $escalaMap = [];
        if (!empty($clienteEscalaIds) && !empty($categoriaIds)) {
            $escalaRows = DB::table('comision_escala')
                ->where('estado_id', 1)
                ->whereIn('cliente_categoria_escala_id', $clienteEscalaIds)
                ->whereIn('categoria_precios_id', $categoriaIds)
                ->select('rol_id', 'cliente_categoria_escala_id', 'categoria_precios_id', 'porcentaje_comision')
                ->get();

            foreach ($escalaRows as $esc) {
                $key = (int) $esc->rol_id . '|' . (int) $esc->cliente_categoria_escala_id . '|' . (int) $esc->categoria_precios_id;
                $escalaMap[$key] = (float) $esc->porcentaje_comision;
            }
        }

        $rows = [];
        foreach ($filasFactura as $filaFactura) {
            $facturaId = (int) $filaFactura['factura_id'];
            $lineas = collect($lineasFactura->get($facturaId, collect([])))->values();

            foreach ($lineas as $linea) {
                $cantidad = (float) ($linea->cantidad ?? 0);
                $precioUnidad = (float) ($linea->precio_unidad ?? 0);
                $precioSeleccionado = (float) ($linea->precio_seleccionado ?? 0);
                $precioParaBase = $precioSeleccionado > 0 ? $precioSeleccionado : $precioUnidad;

                $baseUnitaria = round($cantidad * $precioUnidad, 4);
                $basePrecioSeleccionado = round($cantidad * $precioParaBase, 4);

                $categoriaAjustada = $resolverCategoriaComision->resolver(
                    (int) $filaFactura['cliente_categoria_escala_id'],
                    (int) ($linea->producto_id ?? 0),
                    (int) ($linea->categoria_precios_id ?? 0),
                    (int) ($linea->categoria_cliente_precio_id ?? 0),
                    (string) ($linea->categoria_precio ?? 'N/A'),
                    (string) ($linea->idPrecioSeleccionado ?? ''),
                    $precioParaBase
                );
                $categoriaPrecioId = $categoriaAjustada['categoria_precios_id'];
                $escalaKey = (int) $filaFactura['rol_id'] . '|' . (int) $filaFactura['cliente_categoria_escala_id'] . '|' . $categoriaPrecioId;
                $porcentaje = isset($escalaMap[$escalaKey]) ? (float) $escalaMap[$escalaKey] : null;
                $comisionProyectada = $porcentaje !== null
                    ? round($basePrecioSeleccionado * ($porcentaje / 100), 4)
                    : null;

                $rows[] = [
                    'aplicacion_pagos_id' => (int) $filaFactura['aplicacion_pagos_id'],
                    'factura_id' => $facturaId,
                    'factura' => (string) $filaFactura['factura'],
                    'fecha_pago_revision' => (string) $filaFactura['fecha_pago_revision'],
                    'cliente' => (string) $filaFactura['cliente'],
                    'escala_cliente' => (string) $filaFactura['escala_cliente'],
                    'capacidad' => (string) $filaFactura['capacidad'],
                    'rol_id' => (int) $filaFactura['rol_id'],
                    'rol_nombre' => (string) $filaFactura['rol_nombre'],
                    'usuario_id' => (int) $filaFactura['usuario_id'],
                    'usuario' => (string) $filaFactura['usuario'],
                    'producto_id' => (int) ($linea->producto_id ?? 0),
                    'producto' => (string) ($linea->producto ?? ('Producto #' . (int) ($linea->producto_id ?? 0))),
                    'cantidad' => round($cantidad, 4),
                    'precio_unidad' => round($precioUnidad, 4),
                    'precio_seleccionado' => round($precioSeleccionado, 4),
                    'categoria_precio' => $categoriaAjustada['categoria_precio'],
                    'base_unitaria' => $baseUnitaria,
                    'base_precio_seleccionado' => $basePrecioSeleccionado,
                    'porcentaje_comision' => $porcentaje,
                    'comision_proyectada' => $comisionProyectada,
                ];
            }
        }

        $rows = collect($rows)
            ->sortBy([
                ['fecha_pago_revision', 'asc'],
                ['factura', 'asc'],
                ['producto', 'asc'],
            ])
            ->values()
            ->all();

        $totales = [
            'facturas' => count(array_unique(array_map(fn($r) => (int) $r['factura_id'], $rows))),
            'registros' => count($rows),
            'cantidad_total' => round(array_sum(array_map(fn($r) => (float) $r['cantidad'], $rows)), 4),
            'base_unitaria_total' => round(array_sum(array_map(fn($r) => (float) $r['base_unitaria'], $rows)), 4),
            'base_precio_seleccionado_total' => round(array_sum(array_map(fn($r) => (float) $r['base_precio_seleccionado'], $rows)), 4),
        ];

        return response()->json([
            'data' => $rows,
            'totales' => $totales,
            'meta' => [
                'fecha_inicio' => $fi,
                'fecha_fin' => $ff,
            ],
        ]);
    }

    /**
     * Descargar reporte en Excel
     */
    public function descargarExcel(Request $request)
    {
        $tipoReporte = $request->input('tipoReporte');
        $fechaInicio = $request->input('fechaInicio');
        $fechaFin = $request->input('fechaFin');
        $filtroEspecifico = $request->input('filtroEspecifico');

        // Generar nombre de archivo con fecha
        $fecha = now()->format('Y-m-d_His');
        $nombreArchivo = "reporte_comisiones_{$tipoReporte}_{$fecha}.xlsx";

        // Aquí deberías crear una clase Export específica según el tipo
        // Por ahora retorno un mensaje
        return response()->json([
            'message' => 'Funcionalidad de export en desarrollo',
            'tipo' => $tipoReporte
        ]);
    }

    public function exportarProyeccionesExcel(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_PROYECCIONES);
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $rows = $request->input('rows', []);
        if (!is_array($rows)) {
            $rows = json_decode($rows, true) ?? [];
        }

        $periodo     = $request->input('periodo', now()->format('d/m/Y'));
        $generadoPor = Auth::user()->name ?? 'Sistema';
        $empresa     = 'DISTRIBUCIONES VALENCIA   |   RTN: 08011986138652';

        $response = Excel::download(
            new ProyeccionComisionesExport($rows, $empresa, $periodo, $generadoPor),
            'proyeccion_comisiones_' . now()->format('Ymd_His') . '.xlsx'
        );

        $token = (string) $request->input('download_token', '');
        if ($token !== '') {
            setcookie('proy_excel_token', $token, time() + 300, '/', '', false, false);
        }

        return $response;
    }

    public function exportarFacturasProyectadasExcel(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_PROYECCIONES);
        $request->validate([
            'fechaInicio' => ['required', 'date'],
            'fechaFin' => ['required', 'date', 'after_or_equal:fechaInicio'],
            'usuario_id' => ['required', 'integer', 'min:1'],
            'rol_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $payload = json_decode($this->reporteProyecciones($request)->getContent(), true);
        $rows = collect($payload['data'] ?? []);
        $facturaIdsEscala = $rows
            ->filter(fn($row) => (int) ($row['factura_id'] ?? 0) > 0)
            ->pluck('factura_id')
            ->map(fn($facturaId) => (int) $facturaId)
            ->unique()
            ->values()
            ->all();

        $cantidadEscalaEsperada = (int) ($payload['totales']['facturas_proyectadas'] ?? 0);

        if (count($facturaIdsEscala) !== $cantidadEscalaEsperada) {
            abort(409, 'El conjunto de facturas proyectadas no es congruente con el resumen. Genere nuevamente el reporte.');
        }

        $usuarioId = (int) $request->input('usuario_id');
        $filasExcluidas = collect($payload['excluidas'] ?? []);
        $filasPolitica = $this->consolidarFilasPoliticaAnterior($filasExcluidas, $usuarioId);

        $facturaIdsPolitica = [];
        $estadoPoliticaPorFactura = [];
        if ($filasPolitica->isNotEmpty()) {
            $requestPolitica = Request::create('/comision/politica-anterior/calcular-comisiones', 'POST', [
                'factura_ids' => $filasPolitica->pluck('factura_id')->all(),
                'filas' => $filasPolitica->all(),
                'usuario_id' => $usuarioId,
                'fecha_inicio' => $request->input('fechaInicio'),
                'fecha_final' => $request->input('fechaFin'),
            ]);
            $respuestaPolitica = app(ComisionPoliticaAnterior::class)->calcularComisionesFacturas($requestPolitica);

            if ($respuestaPolitica->getStatusCode() !== 200) {
                abort(409, 'No fue posible validar las facturas elegibles de política anterior.');
            }

            $payloadPolitica = json_decode($respuestaPolitica->getContent(), true);
            $facturaIdsPolitica = collect($payloadPolitica['factura_ids_elegibles'] ?? [])
                ->map(fn($facturaId) => (int) $facturaId)
                ->filter(fn($facturaId) => $facturaId > 0)
                ->unique()
                ->values()
                ->all();

            $estadoPoliticaPorFactura = collect($payloadPolitica['detalle'] ?? [])
                ->groupBy(fn($linea) => (int) ($linea['factura_id'] ?? 0))
                ->map(function ($lineas) {
                    $fueraPolitica = $lineas->contains(function ($linea) {
                        return trim((string) ($linea['motivo_no_comision'] ?? '')) !== '';
                    });

                    return $fueraPolitica ? 'FUERA DE POLÍTICA' : 'COMISIONA';
                })
                ->all();
        }

        $motivosExclusionPorFactura = $filasExcluidas
            ->filter(fn($row) => (int) ($row['factura_id'] ?? 0) > 0)
            ->groupBy(fn($row) => (int) $row['factura_id'])
            ->map(function ($lineas) {
                $motivos = $lineas
                    ->flatMap(function ($linea) {
                        $motivos = $linea['motivos'] ?? [];
                        if (!is_array($motivos) || empty($motivos)) {
                            $motivos = [(string) ($linea['razon_no_comisionable'] ?? 'Sin motivo registrado')];
                        }

                        return $motivos;
                    })
                    ->map(fn($motivo) => trim((string) $motivo))
                    ->filter()
                    ->unique();

                $capacidades = $lineas
                    ->pluck('capacidad')
                    ->map(fn($capacidad) => mb_strtoupper(trim((string) $capacidad), 'UTF-8'))
                    ->unique();
                $rolesSinPoliticaAnterior = collect();

                if ($capacidades->contains('TELEASESOR')) {
                    $rolesSinPoliticaAnterior->push('Teleasesor');
                }
                if ($capacidades->contains(fn($capacidad) => in_array($capacidad, ['GESTOR_ENTREGA', 'GESTOR DE ENTREGA'], true))) {
                    $rolesSinPoliticaAnterior->push('Gestor de Entrega');
                }

                if ($rolesSinPoliticaAnterior->isNotEmpty()) {
                    $descripcionRoles = $rolesSinPoliticaAnterior->count() === 1
                        ? 'el rol ' . $rolesSinPoliticaAnterior->first()
                        : 'los roles ' . $rolesSinPoliticaAnterior->implode(' y ');
                    $motivos->push('No entra en Política Anterior porque no existen parámetros para ' . $descripcionRoles);
                }

                return $motivos->unique()->implode(' | ');
            })
            ->all();

        $facturaIdsExcluidas = array_values(array_diff(
            array_map('intval', array_keys($motivosExclusionPorFactura)),
            $facturaIdsEscala,
            $facturaIdsPolitica
        ));

        $facturaIds = array_values(array_unique(array_merge(
            $facturaIdsEscala,
            $facturaIdsPolitica,
            $facturaIdsExcluidas
        )));
        $cantidadEsperada = count($facturaIds);
        $origenPorFactura = [];
        foreach ($facturaIdsEscala as $facturaId) {
            $origenPorFactura[$facturaId] = 'ESCALA (NUEVA POLITICA)';
        }
        foreach ($facturaIdsPolitica as $facturaId) {
            $origenPorFactura[$facturaId] = isset($origenPorFactura[$facturaId])
                ? 'ESCALA / POLITICA ANTERIOR'
                : 'POLITICA ANTERIOR';
        }
            foreach ($facturaIdsExcluidas as $facturaId) {
                $origenPorFactura[$facturaId] = 'EXCLUIDA';
            }

        $fechaHistorica = $this->expresionFechaCierreHistoricaDetalle();
        $fechaCierre = $this->expresionFechaCierreProyeccion($fechaHistorica);
        $pagosPorFactura = empty($facturaIds)
            ? collect()
            : $this->unirSeguimientoRetencionCierre(DB::table('aplicacion_pagos as ap')
                ->leftJoin('abonos_creditos as ac', function ($join) {
                    $join->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                        ->where('ac.estado_abono', 1);
                }))
                ->whereIn('ap.factura_id', $facturaIds)
                ->where('ap.estado', 1)
                ->where('ap.estado_cerrado', 2)
                ->where('ap.saldo', '<=', 0.0001)
                ->groupBy('ap.factura_id')
                ->selectRaw("ap.factura_id,
                             COUNT(DISTINCT ac.id) as cantidad_abonos,
                             MIN(DATE(ac.fecha_pago)) as fecha_primer_abono,
                             {$fechaCierre} as fecha_cierre")
                ->get()
                ->keyBy(fn($row) => (int) $row->factura_id);

        foreach ($this->cierresPagoNetoNotaCredito(
            (string) $request->input('fechaInicio'),
            (string) $request->input('fechaFin')
        ) as $cierreExcepcional) {
            $facturaId = (int) $cierreExcepcional->factura_id;
            if (!in_array($facturaId, $facturaIds, true)) {
                continue;
            }

            $config = self::FACTURAS_PAGO_NETO_NOTA_CREDITO[$facturaId];
            $pagosPorFactura->put($facturaId, (object) [
                'factura_id' => $facturaId,
                'cantidad_abonos' => 1,
                'fecha_primer_abono' => $config['fecha_pago_efectiva'],
                'fecha_cierre' => $config['fecha_pago_efectiva'],
            ]);
        }

        foreach ($this->cierresAjusteCentavosFechaPago(
            (string) $request->input('fechaInicio'),
            (string) $request->input('fechaFin')
        ) as $cierreExcepcional) {
            $facturaId = (int) $cierreExcepcional->factura_id;
            if (!in_array($facturaId, $facturaIds, true)) {
                continue;
            }

            $config = self::FACTURAS_AJUSTE_CENTAVOS_FECHA_PAGO[$facturaId];
            $pagosPorFactura->put($facturaId, (object) [
                'factura_id' => $facturaId,
                'cantidad_abonos' => 1,
                'fecha_primer_abono' => $config['fecha_pago_efectiva'],
                'fecha_cierre' => $config['fecha_pago_efectiva'],
            ]);
        }

        $bancosCierre = empty($facturaIds)
            ? collect()
            : DB::table('abonos_creditos as ac')
                ->join('aplicacion_pagos as ap', 'ap.id', '=', 'ac.aplicacion_pagos_id')
                ->leftJoin('banco as b', 'b.id', '=', 'ac.banco_id')
                ->whereIn('ac.factura_id', $facturaIds)
                ->where('ac.estado_abono', 1)
                ->where('ap.estado', 1)
                ->where('ap.estado_cerrado', 2)
                ->where('ap.saldo', '<=', 0.0001)
                ->orderBy('ac.factura_id')
                ->orderByDesc('ac.fecha_pago')
                ->orderByDesc('ac.id')
                ->get([
                    'ac.factura_id',
                    'b.nombre',
                    'b.cuenta',
                ])
                ->unique('factura_id')
                ->keyBy('factura_id');

        $facturas = empty($facturaIds)
            ? collect()
            : DB::table('factura as f')
                ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
                ->whereIn('f.id', $facturaIds)
                ->selectRaw('f.id as factura_id,
                             DATE(f.fecha_emision) as fecha_emision,
                             f.tipo_pago_id,
                             COALESCE(f.sub_total, 0) as subtotal,
                             COALESCE(f.isv, 0) as isv,
                             COALESCE(f.total, 0) as total,
                             COALESCE(f.monto_descuento, 0) as descuento,
                             COALESCE(cl.nombre, f.nombre_cliente, "") as cliente,
                             COALESCE(f.cai, "") as cai')
                ->orderBy('f.id')
                ->get()
                ->map(function ($factura) use ($pagosPorFactura, $bancosCierre, $origenPorFactura, $estadoPoliticaPorFactura, $motivosExclusionPorFactura, $facturaIdsExcluidas) {
                    $bancoCierre = $bancosCierre->get((int) $factura->factura_id);
                    $banco = trim((string) ($bancoCierre->nombre ?? ''));
                    $cuenta = trim((string) ($bancoCierre->cuenta ?? ''));
                    $facturaId = (int) $factura->factura_id;
                    $pagos = $pagosPorFactura->get($facturaId);
                    $esExcluida = in_array($facturaId, $facturaIdsExcluidas, true);

                    return [
                        'factura_id' => $facturaId,
                        'fecha_emision' => (string) ($factura->fecha_emision ?? ''),
                        'tipo_factura' => match ((int) ($factura->tipo_pago_id ?? 0)) {
                            1 => 'CONTADO',
                            2 => 'CRÉDITO',
                            default => 'SIN DEFINIR',
                        },
                        'cantidad_abonos' => (int) ($pagos->cantidad_abonos ?? 0),
                        'fecha_primer_abono' => (string) ($pagos->fecha_primer_abono ?? ''),
                        'fecha_cierre' => (string) ($pagos->fecha_cierre ?? ''),
                        'correlativo' => str_pad(substr(preg_replace('/[^0-9]/', '', (string) $factura->cai), -5), 5, '0', STR_PAD_LEFT),
                        'politica_comision' => $origenPorFactura[$facturaId] ?? '',
                        'estado_comision' => $esExcluida
                            ? 'EXCLUIDA - ' . ($motivosExclusionPorFactura[$facturaId] ?? 'Sin motivo registrado')
                            : ($estadoPoliticaPorFactura[$facturaId] ?? 'COMISIONA'),
                        'subtotal' => (float) $factura->subtotal,
                        'isv' => (float) $factura->isv,
                        'total' => (float) $factura->total,
                        'descuento' => (float) $factura->descuento,
                        'cliente' => (string) $factura->cliente,
                        'cai' => (string) $factura->cai,
                        'banco_cierre' => $banco !== ''
                            ? $banco . ($cuenta !== '' ? ' - ' . $cuenta : '')
                            : 'SIN BANCO REGISTRADO',
                    ];
                });

        if ($facturas->count() !== $cantidadEsperada) {
            abort(409, 'No fue posible recuperar todas las facturas incluidas en la proyección.');
        }

        $periodo = Carbon::parse($request->input('fechaInicio'))->format('d/m/Y')
            . ' al ' . Carbon::parse($request->input('fechaFin'))->format('d/m/Y');

        return Excel::download(
            new FacturasProyectadasExport($facturas->all(), $periodo, Auth::user()->name ?? 'Sistema'),
            'facturas_proyectadas_' . now()->format('Ymd_His') . '.xlsx'
        );
    }

    /**
     * Variante especial del Excel de Proyecciones: aplica 15% fijo a clientes
     * específicos y conserva la comisión normal por escala para los demás.
     *
     * Acceso restringido exclusivamente al usuario Yefry Ortiz (id=2).
     */
    public function exportarProyeccionesExcel15(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_PROYECCIONES);
        if ((int) Auth::id() !== 2) {
            abort(403, 'No autorizado.');
        }

        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $request->validate([
            'fechaInicio' => ['required', 'date'],
            'fechaFin' => ['required', 'date', 'after_or_equal:fechaInicio'],
            'usuario_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
            'rol_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $payload = json_decode($this->reporteProyecciones($request)->getContent(), true);
        $rows = $payload['data'] ?? [];

        $clienteIdsPorFactura = DB::table('factura')
            ->whereIn('id', collect($rows)->pluck('factura_id')->filter()->unique()->all())
            ->pluck('cliente_id', 'id');
        $rows = array_map(function ($row) use ($clienteIdsPorFactura) {
            $row['cliente_id'] = (int) ($clienteIdsPorFactura->get((int) ($row['factura_id'] ?? 0)) ?? 0);
            return $row;
        }, $rows);

        $facturasEnFilas = collect($rows)
            ->pluck('factura_id')
            ->filter(fn($facturaId) => (int) $facturaId > 0)
            ->map(fn($facturaId) => (int) $facturaId)
            ->unique()
            ->count();
        $facturasEsperadas = (int) ($payload['totales']['facturas_proyectadas'] ?? 0);

        if ($facturasEnFilas !== $facturasEsperadas) {
            abort(409, 'El conjunto de facturas proyectadas no es congruente con el resumen. Genere nuevamente el reporte.');
        }

        [$fi, $ff] = $this->resolveDateRange($request);
        $periodo = Carbon::parse($fi)->format('d/m/Y') . ' al ' . Carbon::parse($ff)->format('d/m/Y');
        $generadoPor = Auth::user()->name ?? 'Sistema';
        $empresa     = 'DISTRIBUCIONES VALENCIA   |   RTN: 08011986138652';
        $politicaAnterior = $this->calcularPoliticaAnteriorEspecial15(
            $payload['excluidas'] ?? [],
            (int) $request->input('usuario_id'),
            $fi,
            $ff
        );
        $nominaSheet = $this->construirNominaEspecial15(
            $rows,
            $payload['totales'] ?? [],
            $politicaAnterior,
            $fi,
            $ff,
            (int) $request->input('usuario_id'),
            $generadoPor
        );

        $response = Excel::download(
            new ProyeccionComisiones15Export($rows, $empresa, $periodo, $generadoPor, $nominaSheet),
            'proyeccion_comisiones_especial15_' . now()->format('Ymd_His') . '.xlsx'
        );

        $token = (string) $request->input('download_token', '');
        if ($token !== '') {
            setcookie('proy_excel_token', $token, time() + 300, '/', '', false, false);
        }

        return $response;
    }

    private function calcularPoliticaAnteriorEspecial15(array $filasExcluidas, int $usuarioId, string $fi, string $ff): array
    {
        $filas = $this->consolidarFilasPoliticaAnterior($filasExcluidas, $usuarioId);

        if ($filas->isEmpty()) {
            $filasFallback = collect($filasExcluidas)
                ->filter(fn($row) => (int) ($row['usuario_id'] ?? 0) === $usuarioId)
                ->unique('factura_id')
                ->values();
            $facturaIdsFallback = $filasFallback->pluck('factura_id')
                ->map(fn($facturaId) => (int) $facturaId)
                ->filter(fn($facturaId) => $facturaId > 0)
                ->values()
                ->all();

            $basePolitica = 0.0;
            if (!empty($facturaIdsFallback)) {
                $lineas = DB::table('venta_has_producto as vhp')
                    ->whereIn('vhp.factura_id', $facturaIdsFallback)
                    ->groupBy('vhp.factura_id', 'vhp.producto_id', 'vhp.precios_producto_carga_id', 'vhp.precio_unidad', 'vhp.precioSeleccionado')
                    ->selectRaw('COALESCE(SUM(vhp.cantidad_s), SUM(vhp.cantidad)) as cantidad,
                                 COALESCE(vhp.precioSeleccionado, vhp.precio_unidad) as precio')
                    ->get();

                foreach ($lineas as $linea) {
                    $basePolitica += (float) $linea->cantidad * (float) $linea->precio;
                }
            }

            return [
                'factura_ids' => $facturaIdsFallback,
                'filas' => $filasFallback->all(),
                'totales' => [
                    'total_subtotal' => round($basePolitica, 2),
                    'total_comision' => 0.0,
                ],
            ];
        }

        $facturaIds = $filas->pluck('factura_id')
            ->map(fn($facturaId) => (int) $facturaId)
            ->filter(fn($facturaId) => $facturaId > 0)
            ->values()
            ->all();

        $request = Request::create('/comision/politica-anterior/calcular-comisiones', 'POST', [
            'factura_ids' => $facturaIds,
            'filas' => $filas->all(),
            'usuario_id' => $usuarioId,
            'fecha_inicio' => $fi,
            'fecha_final' => $ff,
        ]);
        $response = app(ComisionPoliticaAnterior::class)->calcularComisionesFacturas($request);
        $payload = json_decode($response->getContent(), true) ?? [];

        if ($response->getStatusCode() >= 400) {
            abort(409, $payload['message'] ?? 'No fue posible calcular la Política Anterior para la nómina proyectada.');
        }

        return [
            'factura_ids' => array_values($payload['factura_ids_elegibles'] ?? []),
            'filas' => $filas->all(),
            'totales' => $payload['totales'] ?? [],
        ];
    }

    private function construirNominaEspecial15(array $rows, array $totales, array $politicaAnterior, string $fi, string $ff, int $usuarioId, string $generadoPor): ProyeccionNominaSheet
    {
        $empleado = (string) (DB::table('users')->where('id', $usuarioId)->value('name') ?? ('Usuario #' . $usuarioId));
        $comisionesPorRol = [2 => 0.0, 3 => 0.0, 16 => 0.0];
        $facturasPorMes = [];
        $mesPorFactura = [];

        foreach ($rows as $item) {
            $row = (array) $item;
            $rolId = (int) ($row['rol_id'] ?? 0);
            if (array_key_exists($rolId, $comisionesPorRol)) {
                $comisionesPorRol[$rolId] += (float) ProyeccionEspecial15::calcular($row)['comision'];
            }

            $facturaId = (int) ($row['factura_id'] ?? 0);
            $fechaPago = (string) ($row['fecha_pago'] ?? '');
            if ($facturaId <= 0 || $fechaPago === '' || isset($mesPorFactura[$facturaId])) {
                continue;
            }

            $fecha = Carbon::parse($fechaPago);
            $mesKey = $fecha->format('Y-m');
            $mesPorFactura[$facturaId] = $mesKey;

            if (!isset($facturasPorMes[$mesKey])) {
                $mesLabel = $fecha->locale('es')->isoFormat('MMMM YYYY');
                $facturasPorMes[$mesKey] = [
                    'mes_label' => mb_convert_case($mesLabel, MB_CASE_TITLE, 'UTF-8'),
                    'cantidad' => 0,
                    'total' => 0.0,
                ];
            }
            $facturasPorMes[$mesKey]['cantidad']++;
        }

        $filasPoliticaPorFactura = collect($politicaAnterior['filas'] ?? [])->keyBy('factura_id');
        foreach ($politicaAnterior['factura_ids'] ?? [] as $facturaId) {
            $facturaId = (int) $facturaId;
            if ($facturaId <= 0 || isset($mesPorFactura[$facturaId])) {
                continue;
            }

            $filaPolitica = $filasPoliticaPorFactura->get($facturaId);
            $fechaPago = (string) ($filaPolitica['fecha_pago'] ?? '');
            if ($fechaPago === '') {
                continue;
            }

            $fecha = Carbon::parse($fechaPago);
            $mesKey = $fecha->format('Y-m');
            $mesPorFactura[$facturaId] = $mesKey;
            if (!isset($facturasPorMes[$mesKey])) {
                $mesLabel = $fecha->locale('es')->isoFormat('MMMM YYYY');
                $facturasPorMes[$mesKey] = [
                    'mes_label' => mb_convert_case($mesLabel, MB_CASE_TITLE, 'UTF-8'),
                    'cantidad' => 0,
                    'total' => 0.0,
                ];
            }
            $facturasPorMes[$mesKey]['cantidad']++;
        }

        $facturaIds = array_keys($mesPorFactura);
        if (!empty($facturaIds)) {
            $cobros = TotalCobradoNomina::porFactura($facturaIds, $fi, $ff);

            foreach ($mesPorFactura as $facturaId => $mesKey) {
                $facturasPorMes[$mesKey]['total'] += (float) ($cobros[$facturaId] ?? 0);
            }
        }

        ksort($facturasPorMes);
        $mesesCobrados = array_values(array_map(function (array $mes) {
            return [
                'mes_label' => $mes['mes_label'],
                'cantidad' => $mes['cantidad'],
                'total' => round($mes['total'], 2),
            ];
        }, $facturasPorMes));
        $totalesPolitica = $politicaAnterior['totales'] ?? [];

        return new ProyeccionEspecial15NominaSheet(
            $empleado,
            Carbon::parse($fi)->format('d/m/Y') . ' - ' . Carbon::parse($ff)->format('d/m/Y'),
            count($facturaIds),
            (float) ($totales['base_comisionable_total'] ?? 0),
            round($comisionesPorRol[2], 4),
            round($comisionesPorRol[3], 4),
            round($comisionesPorRol[16], 4),
            (float) ($totalesPolitica['total_subtotal'] ?? 0),
            (float) ($totalesPolitica['total_comision'] ?? 0),
            $mesesCobrados,
            round(array_sum(array_column($mesesCobrados, 'total')), 2),
            $generadoPor
        );
    }

    /**
     * Descarga el Excel de nómina de proyección con el formato naranja estilizado.
     * Recibe los mismos filtros que reporteProyecciones y recalcula internamente.
     */
    public function exportarProyeccionesNomina(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_PROYECCIONES);
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        [$fi, $ff] = $this->resolveDateRange($request);
        $usuarioId   = (int) $request->input('usuario_id', 0);
        $rolIdFiltro = (int) $request->input('rol_id', 0);
        $generadoPor = Auth::user()->name ?? 'Sistema';
        $parametrosMora = $request->validate([
            'fecha_corte' => ['required', 'date_format:Y-m-d'],
            'fecha_corte_historico' => ['required', 'date_format:Y-m-d'],
            'porcentaje' => ['required', 'numeric', 'gt:0', 'max:100'],
        ]);

        // Nombre del empleado
        $empleado = 'Usuario';
        if ($usuarioId > 0) {
            $u = DB::table('users')->where('id', $usuarioId)->value('name');
            if ($u) {
                $empleado = (string) $u;
            }
        }

        // Periodo label
        $periodoLabel = Carbon::parse($fi)->format('d/m/Y') . ' - ' . Carbon::parse($ff)->format('d/m/Y');

        // Reutilizar la lógica de proyecciones
        $resp = $this->reporteProyecciones($request);
        $payload = json_decode($resp->getContent(), true);
        $filas   = $payload['data']    ?? [];
        $totales = $payload['totales'] ?? [];

        $totalFacturas      = (int)   ($totales['facturas_proyectadas']  ?? 0);
        $baseComisionable   = (float) ($totales['base_comisionable_total'] ?? 0);

        // Desglosar comisión por rol (2=Asesor, 3=Teleasesor, 16=Gestor)
        $comisionAsesor     = 0.0;
        $comisionTeleasesor = 0.0;
        $comisionGestor     = 0.0;
        foreach ($filas as $fila) {
            $rolId   = (int)   ($fila['rol_id']           ?? 0);
            $monto   = (float) ($fila['comision_proyectada'] ?? 0);
            if ($rolId === 2)  { $comisionAsesor     += $monto; }
            if ($rolId === 3)  { $comisionTeleasesor += $monto; }
            if ($rolId === 16) { $comisionGestor     += $monto; }
        }
        $comisionAsesor     = round($comisionAsesor, 4);
        $comisionTeleasesor = round($comisionTeleasesor, 4);
        $comisionGestor     = round($comisionGestor, 4);

        // Agrupar facturas únicas por mes de pago
        $facturasPorMes = [];
        $todasFacturaIds = [];
        foreach ($filas as $fila) {
            $facturaId = (int) ($fila['factura_id'] ?? 0);
            $fechaPago = (string) ($fila['fecha_pago'] ?? '');
            if ($facturaId <= 0 || $fechaPago === '') {
                continue;
            }
            $mesKey = Carbon::parse($fechaPago)->format('Y-m');
            if (!isset($facturasPorMes[$mesKey])) {
                $mesLabel = Carbon::parse($fechaPago)->locale('es')->isoFormat('MMMM YYYY');
                $mesLabel = mb_convert_case($mesLabel, MB_CASE_TITLE, 'UTF-8');
                $facturasPorMes[$mesKey] = ['mes_label' => $mesLabel, 'cantidad' => 0, 'total' => 0.0, 'vistas' => []];
            }
            if (!isset($facturasPorMes[$mesKey]['vistas'][$facturaId])) {
                $facturasPorMes[$mesKey]['vistas'][$facturaId] = true;
                $facturasPorMes[$mesKey]['cantidad']++;
                $todasFacturaIds[$facturaId] = $mesKey;
            }
        }

        $uniqueFacturaIds = array_keys($todasFacturaIds);

        // Base comisionable: suma de (cantidad * precioSeleccionado) por factura única,
        // sin duplicar por rol. Fuente: venta_has_producto.
        $baseComisionable = 0.0;
        if (!empty($uniqueFacturaIds)) {
            $baseRows = DB::table('venta_has_producto as vhp')
                ->whereIn('vhp.factura_id', $uniqueFacturaIds)
                ->groupBy('vhp.factura_id', 'vhp.producto_id', 'vhp.precios_producto_carga_id',
                          'vhp.precio_unidad', 'vhp.precioSeleccionado')
                ->selectRaw("vhp.factura_id,
                             COALESCE(SUM(vhp.cantidad_s), SUM(vhp.cantidad)) as cantidad,
                             COALESCE(vhp.precioSeleccionado, vhp.precio_unidad) as precio")
                ->get();
            foreach ($baseRows as $br) {
                $baseComisionable += (float) $br->cantidad * (float) $br->precio;
            }
            $baseComisionable = round($baseComisionable, 2);
        }

        foreach (array_keys(self::FACTURAS_PAGO_NETO_NOTA_CREDITO) as $facturaIdExcepcional) {
            if (!in_array($facturaIdExcepcional, $uniqueFacturaIds, true)) {
                continue;
            }

            $baseOriginal = $baseRows
                ->where('factura_id', $facturaIdExcepcional)
                ->sum(fn($row) => (float) $row->cantidad * (float) $row->precio);
            $lineasContadas = [];
            $baseNeta = 0.0;
            foreach ($filas as $fila) {
                if ((int) ($fila['factura_id'] ?? 0) !== $facturaIdExcepcional) {
                    continue;
                }

                $lineaKey = (string) ($fila['linea_key'] ?? '');
                if ($lineaKey === '' || isset($lineasContadas[$lineaKey])) {
                    continue;
                }

                $lineasContadas[$lineaKey] = true;
                $baseNeta += (float) ($fila['base_comisionable'] ?? 0);
            }

            $baseComisionable = round($baseComisionable - $baseOriginal + $baseNeta, 2);
        }

        if (!empty($uniqueFacturaIds)) {
            $cobradoRows = TotalCobradoNomina::porFactura($uniqueFacturaIds, $fi, $ff);

            foreach ($todasFacturaIds as $facturaId => $mesKey) {
                $cobrado = (float) ($cobradoRows[$facturaId] ?? 0);
                $facturasPorMes[$mesKey]['total'] += $cobrado;
            }
        }

        ksort($facturasPorMes);
        $mesesCobrados = array_values(array_map(function ($m) {
            return ['mes_label' => $m['mes_label'], 'cantidad' => $m['cantidad'], 'total' => round($m['total'], 2)];
        }, $facturasPorMes));
        $totalCobrado = round(array_sum(array_column($mesesCobrados, 'total')), 2);

        // ── Política Anterior — IDs y totales ─────────────────────────────
        $basePoliticaAnterior     = (float) $request->input('pol_base_comisionable', 0);
        $comisionPoliticaAnterior = (float) $request->input('pol_total_comision',     0);

        // IDs de facturas política anterior enviados desde el frontend
        $facturasPoliticaIds = collect($request->input('pol_factura_ids', []))
            ->map(fn($v) => (int) $v)
            ->filter(fn($v) => $v > 0)
            ->unique()
            ->values()
            ->all();

        // Fallback si no vienen del frontend
        if ($basePoliticaAnterior <= 0 && $comisionPoliticaAnterior <= 0 && $usuarioId > 0) {
            $cierresParaPolitica = $this->queryCierresProyeccion()
                ->havingRaw('fecha_pago_cierre IS NOT NULL')
                ->havingBetween('fecha_pago_cierre', [$fi, $ff])
                ->get()
                ->pluck('factura_id')
                ->map(fn($v) => (int) $v)
                ->all();

            $enEscalaIds = !empty($cierresParaPolitica)
                ? DB::table('facturas_comision')
                    ->whereIn('factura_id', $cierresParaPolitica)
                    ->where('estado_id', 1)
                    ->distinct()
                    ->pluck('factura_id')
                    ->map(fn($v) => (int) $v)
                    ->flip()
                    ->all()
                : [];

            if (!empty($cierresParaPolitica)) {
                $facturasFiltradas = DB::table('factura')
                    ->whereIn('id', $cierresParaPolitica)
                    ->where(function ($q) use ($usuarioId) {
                        $q->where('users_id', $usuarioId)
                          ->orWhere('vendedor', $usuarioId)
                          ->orWhere('gestor_entrega', $usuarioId);
                    })
                    ->pluck('id')
                    ->map(fn($v) => (int) $v)
                    ->all();
                foreach ($facturasFiltradas as $fid) {
                    if (!isset($enEscalaIds[$fid])) {
                        $facturasPoliticaIds[] = $fid;
                    }
                }
            }

            if (!empty($facturasPoliticaIds)) {
                $lineaPolRows = DB::table('venta_has_producto as vhp')
                    ->whereIn('vhp.factura_id', $facturasPoliticaIds)
                    ->groupBy('vhp.factura_id', 'vhp.producto_id', 'vhp.precios_producto_carga_id',
                              'vhp.precio_unidad', 'vhp.precioSeleccionado')
                    ->selectRaw("COALESCE(SUM(vhp.cantidad_s), SUM(vhp.cantidad)) as cantidad,
                                 COALESCE(vhp.precioSeleccionado, vhp.precio_unidad) as precio")
                    ->get();
                foreach ($lineaPolRows as $lr) {
                    $basePoliticaAnterior += (float) $lr->cantidad * (float) $lr->precio;
                }
                $basePoliticaAnterior = round($basePoliticaAnterior, 2);
            }
        }

        // ── Agregar facturas de política anterior a la sección "Facturas por Mes" ──
        // Solo incluir IDs que no están ya en las facturas de escala
        $facturasPoliticaIds = array_values(array_diff($facturasPoliticaIds, $uniqueFacturaIds));

        if (!empty($facturasPoliticaIds)) {
            // Obtener fecha de pago (desde AP cerrada) para agrupar por mes
            $cierresPol = $this->queryCierresProyeccion()
                ->whereIn('ap.factura_id', $facturasPoliticaIds)
                ->get()
                ->keyBy('factura_id');

            $cobradoPolRows = TotalCobradoNomina::porFactura($facturasPoliticaIds, $fi, $ff);

            foreach ($facturasPoliticaIds as $fid) {
                $cierreFila = $cierresPol->get($fid);
                $configPoliticaExcepcional = $this->configuracionPoliticaAnteriorExclusiva((int) $fid)
                    ?? $this->configuracionPoliticaAnteriorParcial((int) $fid);
                $fechaPago = $configPoliticaExcepcional['fecha_efectiva']
                    ?? ($cierreFila ? (string) $cierreFila->fecha_pago_cierre : null);
                if (!$fechaPago) continue;

                $mesKey = Carbon::parse($fechaPago)->format('Y-m');
                if (!isset($facturasPorMes[$mesKey])) {
                    $mesLabel = Carbon::parse($fechaPago)->locale('es')->isoFormat('MMMM YYYY');
                    $mesLabel = mb_convert_case($mesLabel, MB_CASE_TITLE, 'UTF-8');
                    $facturasPorMes[$mesKey] = ['mes_label' => $mesLabel, 'cantidad' => 0, 'total' => 0.0, 'vistas' => []];
                }
                if (!isset($facturasPorMes[$mesKey]['vistas'][$fid])) {
                    $facturasPorMes[$mesKey]['vistas'][$fid] = true;
                    $facturasPorMes[$mesKey]['cantidad']++;
                    $cobrado = (float) ($cobradoPolRows[$fid] ?? 0);
                    $facturasPorMes[$mesKey]['total'] += $cobrado;
                }
            }

            ksort($facturasPorMes);
            $mesesCobrados = array_values(array_map(function ($m) {
                return ['mes_label' => $m['mes_label'], 'cantidad' => $m['cantidad'], 'total' => round($m['total'], 2)];
            }, $facturasPorMes));
            $totalCobrado  = round(array_sum(array_column($mesesCobrados, 'total')), 2);
            $totalFacturas = array_sum(array_column($mesesCobrados, 'cantidad'));
        }

        $estadoUsuario = (int) DB::table('users')
            ->where('id', $usuarioId)
            ->value('estado_id') === 1
                ? 'activo'
                : 'inactivo';
        $oficial = ProyeccionOficial::consolidar(
            $filas,
            [$usuarioId => round($comisionPoliticaAnterior, 4)],
            [$usuarioId => $estadoUsuario]
        );
        $periodoMora = substr($parametrosMora['fecha_corte'], 0, 7);
        $proyeccionGuardada = ModelComisionProyeccionPeriodo::query()
            ->whereDate('periodo', $periodoMora . '-01')
            ->whereDate('fecha_inicio', $fi)
            ->whereDate('fecha_fin', $ff)
            ->where('es_version_activa', true)
            ->with([
                'asesoresResumen' => fn ($query) => $query
                    ->where('asesor_id', $usuarioId),
                'cierre',
            ])
            ->orderByDesc('version')
            ->get()
            ->first(fn ($proyeccion) => (int) data_get(
                $proyeccion->filtros,
                'usuario_id',
                0
            ) === $usuarioId);
        $resumenGuardado = $proyeccionGuardada?->asesoresResumen->first();

        if ($resumenGuardado) {
            $resultadoNomina = $resumenGuardado->toArray();
        } else {
            $mora = app(CalculadorMoraGlobalComisiones::class)->calcular(
                $parametrosMora['fecha_corte'],
                (float) $parametrosMora['porcentaje'],
                $parametrosMora['fecha_corte_historico'],
                $usuarioId
            );
            $mora = app(GestorExclusionesMora::class)->aplicar($mora, $periodoMora);
            $consolidado = app(ConsolidadorProyeccionMora::class)->consolidar(
                $oficial,
                $mora,
                $periodoMora,
                $usuarioId
            );
            $resultadoNomina = collect($consolidado['por_asesor'] ?? [])
                ->firstWhere('asesor_id', $usuarioId);
        }
        if (!$resultadoNomina) {
            abort(409, 'No fue posible consolidar la nómina oficial del asesor seleccionado.');
        }
        $estadoNomina = 'SIN GESTIONAR';
        if ($proyeccionGuardada) {
            $estadoNomina = $proyeccionGuardada->estado === 'cerrada'
                ? 'CERRADA'
                : 'PRELIMINAR GUARDADA';
            if ($proyeccionGuardada->cierre?->fecha_pago) {
                $estadoNomina = 'PAGADA';
            }
        }

        $nominaSheet = new ProyeccionNominaSheet(
            $empleado,
            $periodoLabel,
            $totalFacturas,
            $baseComisionable,
            $comisionAsesor,
            $comisionTeleasesor,
            $comisionGestor,
            $basePoliticaAnterior,
            $comisionPoliticaAnterior,
            $mesesCobrados,
            $totalCobrado,
            $generadoPor,
            [
                'deuda_anterior' => (float) $resultadoNomina['deuda_anterior'],
                'mora_historica_aplicada' => (float) $resultadoNomina[
                    'penalizacion_historica_autorizada'
                ],
                'mora_corriente_aplicada' => round(
                    (float) $resultadoNomina['penalizacion_corriente']
                    + (float) $resultadoNomina['penalizacion_sin_clasificar'],
                    2
                ),
                'total_deuda_mora' => (float) $resultadoNomina['total_por_descontar'],
                'deduccion_mora_aplicada' => (float) $resultadoNomina['descuento_aplicado'],
                'comision_a_pagar' => (float) $resultadoNomina['comision_final'],
                'saldo_a_trasladar' => (float) $resultadoNomina['deuda_siguiente'],
            ],
            $estadoNomina
        );

        // ── Pestañas por rol (igual que Excel Proyectadas) ───────────────
        $rowsProyectadas = $request->input('rows', []);
        if (!is_array($rowsProyectadas)) {
            $rowsProyectadas = json_decode($rowsProyectadas, true) ?? [];
        }
        $empresa = 'DISTRIBUCIONES VALENCIA   |   RTN: 08011986138652';

        $tabsRol = [
            ['label' => 'Asesor Comercial',  'capacidad' => 'ASESOR'],
            ['label' => 'Teleasesor',         'capacidad' => 'TELEASESOR'],
            ['label' => 'Gestor de Entregas', 'capacidad' => 'GESTOR_ENTREGA'],
        ];
        $rolSheets = [];
        foreach ($tabsRol as $tab) {
            $filtered = array_values(array_filter($rowsProyectadas, function ($row) use ($tab) {
                $r = (array) $row;
                return ($r['capacidad'] ?? '') === $tab['capacidad'];
            }));
            $rolSheets[] = new \App\Exports\ProyeccionComisionesSheetExport(
                $filtered,
                $tab['label'],
                $empresa,
                $periodoLabel,
                $generadoPor
            );
        }
        $rolSheets[] = new \App\Exports\ProyeccionComisionesSheetExport(
            $rowsProyectadas,
            'Todas',
            $empresa,
            $periodoLabel,
            $generadoPor
        );

        // ── Pestaña detalle Política Anterior ────────────────────────────
        $polDetalleRaw = $request->input('pol_detalle', []);
        if (!is_array($polDetalleRaw)) {
            $polDetalleRaw = json_decode($polDetalleRaw, true) ?? [];
        }
        $polDetalleSheet = new PoliticaAnteriorDetalleSheet(
            $polDetalleRaw,
            $empresa,
            $periodoLabel,
            $generadoPor
        );

        // ── Armar workbook: Nómina + por rol + Política Anterior ─────────
        $allSheets = array_merge([$nominaSheet], $rolSheets, [$polDetalleSheet]);

        // Nombre del archivo: Comisiones_Mes_DiaIni_DiaFin_Nombre_Apellido.xlsx
        $mesNombre  = Carbon::parse($fi)->locale('es')->isoFormat('MMMM');
        $mesNombre  = mb_convert_case($mesNombre, MB_CASE_TITLE, 'UTF-8');
        $diaIni     = Carbon::parse($fi)->format('d');
        $diaFin     = Carbon::parse($ff)->format('d');
        $nombreLimpio = preg_replace('/[^a-zA-Z0-9\s]/', '', $empleado);   // quitar tildes/especiales ya normalizados
        $nombreLimpio = preg_replace('/\s+/', '_', trim($nombreLimpio));
        $filename = 'Comisiones_' . $mesNombre . '_' . $diaIni . '_' . $diaFin . '_' . $nombreLimpio . '.xlsx';

        $response = Excel::download(new class($allSheets) implements \Maatwebsite\Excel\Concerns\Export, \Maatwebsite\Excel\Concerns\WithMultipleSheets {
            private array $sheets;
            public function __construct(array $sheets) { $this->sheets = $sheets; }
            public function sheets(): array { return $this->sheets; }
        }, $filename);

        $token = (string) $request->input('download_token', '');
        if ($token !== '') {
            setcookie('proy_nomina_token', $token, time() + 300, '/', '', false, false);
        }

        return $response;
    }

    /**
    public function listarEmpleadosPorRol(Request $request)
    {
        $rolId  = (int) $request->input('rol_id', 0);
        $search = trim((string) $request->input('q', ''));

        $query = DB::table('users as u')
            ->leftJoin('rol as r', 'r.id', '=', 'u.rol_id')
            ->select('u.id', 'u.name')
            ->where('u.estado_id', 1);

        if ($rolId > 0) {
            $query->where('u.rol_id', $rolId);
        } else {
            $query->where(function ($q) {
                $q->whereNull('u.rol_id')->orWhere('r.estado_id', 1);
            });
        }

        if ($search !== '') {
            $query->where('u.name', 'LIKE', "%{$search}%");
        }

        return response()->json($query->orderBy('u.name')->distinct()->limit(100)->get());
    }

    /**
     * Retorna los actores (asesor, teleasesor, gestor) para los filtros de
     * "Factura por Actor".
     *
     * Regla: deben aparecer absolutamente todos los usuarios ACTIVOS del sistema
     * (users.estado_id = 1), congruente con el módulo /usuarios
     * (App\Livewire\Usuarios\ListarUsuarios, donde estado_id = 1 es Activo
     * y estado_id = 2 es Inactivo). No se restringe por facturas del período,
     * ya que el filtro es de selección de actor, no de resultados existentes.
     *
     * Respuesta: { asesores: [...], teleasesores: [...], gestores: [...] }
     */
    public function actoresPorPeriodo(Request $request)
    {
        $usuariosActivos = DB::table('users as u')
            ->where('u.estado_id', 1)
            ->select('u.id', 'u.name')
            ->orderBy('u.name')
            ->get()
            ->toArray();

        return response()->json([
            'asesores'     => $usuariosActivos,
            'teleasesores' => $usuariosActivos,
            'gestores'     => $usuariosActivos,
        ]);
    }

    /**
     * Facturas cerradas agrupadas por actor (Asesor, Tele Asesor, Gestor).
     *
     * Condiciones de cierre:
        *   - aplicacion_pagos.estado = 1 AND estado_cerrado = 2 AND saldo <= 0.0001
        *   - La fecha de último pago REAL (MAX abonos_creditos.fecha_pago) cae dentro del período
     *
     * Filtros opcionales independientes:
     *   - asesor_id   → factura.vendedor
     *   - teleasesor_id → factura.users_id
     *   - gestor_id   → factura.gestor_entrega
     */
    public function facturasPorActor(Request $request)
    {
        [$fi, $ff] = $this->resolveDateRange($request);
        $asesorId      = (int) $request->input('asesor_id', 0);
        $teleasesorId  = (int) $request->input('teleasesor_id', 0);
        $gestorId      = (int) $request->input('gestor_id', 0);

        // Sub-query estricto: fecha del último pago real por factura
        $ultimoPago = DB::table('aplicacion_pagos as ap2')
            ->leftJoin('abonos_creditos as ac2', function ($j) {
                $j->on('ac2.aplicacion_pagos_id', '=', 'ap2.id')
                  ->where('ac2.estado_abono', '=', 1);
            })
            ->where('ap2.estado', 1)
            ->where('ap2.estado_cerrado', 2)
            ->where('ap2.saldo', '<=', 0.0001)
            ->groupBy('ap2.id', 'ap2.factura_id', 'ap2.fecha_cierre_factura')
            ->selectRaw('ap2.factura_id,
                         MAX(DATE(ac2.fecha_pago)) as fecha_ultimo_pago')
            ->havingRaw('fecha_ultimo_pago IS NOT NULL');

        $query = DB::table('factura as f')
            ->joinSub($ultimoPago, 'up', 'up.factura_id', '=', 'f.id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->leftJoin('users as ug', 'ug.id', '=', 'f.gestor_entrega')
            ->leftJoin('tipo_pago_venta as tp', 'tp.id', '=', 'f.tipo_pago_id')
            ->where('f.estado_venta_id', '<>', 2)        // excluir anuladas
            ->whereBetween('up.fecha_ultimo_pago', [$fi, $ff])
            ->selectRaw("f.id,
                         f.cai                                            as factura,
                         COALESCE(uv.name, '—')                          as asesor_comercial,
                         COALESCE(uf.name, '—')                          as tele_asesor,
                         COALESCE(ug.name, '—')                          as gestor_entregas,
                         DATE_FORMAT(f.created_at, '%Y-%m-%d')           as fecha_creacion,
                         up.fecha_ultimo_pago                             as fecha_ultimo_pago,
                         COALESCE(tp.descripcion, 'N/A')                 as tipo_factura,
                         CASE
                             WHEN EXISTS (SELECT 1 FROM comision_politica_anterior_factura cpa WHERE cpa.factura_id = f.id) THEN 'Política Anterior'
                             WHEN EXISTS (SELECT 1 FROM facturas_comision fc WHERE fc.factura_id = f.id) THEN 'Nueva Política'
                             ELSE 'Sin asignar'
                         END                                              as politica,
                         ROUND(COALESCE(f.sub_total, 0), 2)              as subtotal,
                         ROUND(COALESCE(f.isv, 0), 2)                    as isv,
                         ROUND(COALESCE(f.total, 0), 2)                  as total");

        if ($asesorId > 0) {
            $query->where('f.vendedor', $asesorId);
        }
        if ($teleasesorId > 0) {
            $query->where('f.users_id', $teleasesorId);
        }
        if ($gestorId > 0) {
            $query->where('f.gestor_entrega', $gestorId);
        }

        $rows = $query->orderBy('up.fecha_ultimo_pago', 'DESC')->get();

        return response()->json([
            'data'   => $rows,
            'totales' => [
                'facturas'  => $rows->count(),
                'subtotal'  => round($rows->sum('subtotal'), 2),
                'isv'       => round($rows->sum('isv'), 2),
                'total'     => round($rows->sum('total'), 2),
            ],
        ]);
    }

    /**
     * Cuadre Libro de Cobros vs Base Comisionable (Proyección).
     *
     * Compara, para el mismo rango de fechas y vendedor, lo que el Libro de Cobros
     * registra como cobrado (monto_abonado) versus la base comisionable de líneas
     * de producto, explicando por factura las razones de la brecha.
     */
    public function reporteCuadreLibroCobros(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_AUDITORIA);
        [$fi, $ff] = $this->resolveDateRange($request);
        $usuarioId = (int) $request->input('usuario_id', 0);   // mismo parámetro que Proyección

        // ── PASO 1: Facturas cerradas en el rango ─────────────────────────────
        // Idéntico al inicio de reporteProyecciones: AP cerrada, saldo<=0,
        // fecha_pago_cierre dentro del rango.
        $cierres = $this->queryCierresProyeccion()
            ->havingRaw('fecha_pago_cierre IS NOT NULL')
            ->havingBetween('fecha_pago_cierre', [$fi, $ff])
            ->get();

        if ($cierres->isEmpty()) {
            return response()->json(['data' => [], 'totales' => $this->cuadreTotalesVacios()]);
        }

        $cierresPorFactura = $cierres->keyBy('factura_id');
        $facturaIds        = $cierres->pluck('factura_id')->map(fn($v) => (int) $v)->all();

        // ── PASO 2: Datos de la factura (mismo join que Proyección) ──────────
        $facturas = DB::table('factura as f')
            ->leftJoin('cliente as cl', 'cl.id', '=', 'f.cliente_id')
            ->leftJoin('cliente_categoria_escala as cce', 'cce.id', '=', 'cl.cliente_categoria_escala_id')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as ug', 'ug.id', '=', 'f.gestor_entrega')
            ->whereIn('f.id', $facturaIds)
            // Filtro de usuario igual que Proyección: cualquier rol
            ->when($usuarioId > 0, function ($q) use ($usuarioId) {
                $q->where(function ($or) use ($usuarioId) {
                    $or->where('f.users_id', $usuarioId)
                       ->orWhere('f.vendedor', $usuarioId)
                       ->orWhere('f.gestor_entrega', $usuarioId);
                });
            })
            ->selectRaw("f.id,
                         f.cai,
                         f.nombre_cliente                                     AS cliente,
                         ROUND(COALESCE(f.sub_total, 0), 2)                  AS sub_total_factura,
                         ROUND(COALESCE(f.total, 0), 2)                      AS total_factura,
                         ROUND(COALESCE(f.total,0) - COALESCE(f.sub_total,0),2) AS isv_factura,
                         DATE_FORMAT(f.created_at, '%Y-%m-%d %H:%i:%s')      AS fecha_creacion_factura,
                         f.users_id  AS facturador_id, uf.name AS facturador,
                         f.vendedor  AS vendedor_id,   uv.name AS vendedor,
                         f.gestor_entrega AS gestor_id, ug.name AS gestor,
                         cl.cliente_categoria_escala_id,
                         cce.nombre_categoria AS escala_cliente")
            ->get()
            ->keyBy('id');

        if ($facturas->isEmpty()) {
            return response()->json(['data' => [], 'totales' => $this->cuadreTotalesVacios()]);
        }

        $facturaIdsFiltrados = $facturas->keys()->map(fn($v) => (int) $v)->all();

        // ── PASO 3: Total cobrado histórico por factura (todos los abonos) ───
        $totalAbonado = DB::table('abonos_creditos')
            ->whereIn('factura_id', $facturaIdsFiltrados)
            ->where('estado_abono', 1)
            ->groupBy('factura_id')
            ->selectRaw('factura_id, ROUND(SUM(monto_abonado), 2) AS total_abonado')
            ->get()
            ->keyBy('factura_id');

        // ── PASO 4: Líneas de producto (idéntico a Proyección) ───────────────
        $lineasFactura = DB::table('venta_has_producto as vhp')
            ->leftJoin('precios_producto_carga as ppc', 'ppc.id', '=', 'vhp.precios_producto_carga_id')
            ->leftJoin('categoria_precios as cp', 'cp.id', '=', 'ppc.categoria_precios_id')
            ->leftJoin('producto as p', 'p.id', '=', 'vhp.producto_id')
            ->whereIn('vhp.factura_id', $facturaIdsFiltrados)
            ->groupBy('vhp.factura_id', 'vhp.producto_id', 'vhp.precios_producto_carga_id',
                      'vhp.precio_unidad', 'vhp.precioSeleccionado', 'vhp.idPrecioSeleccionado',
                      'ppc.categoria_precios_id', 'p.nombre', 'cp.nombre',
                      'cp.cliente_categoria_escala_id')
            ->selectRaw("vhp.factura_id,
                         vhp.producto_id,
                         p.nombre                                            AS producto,
                         COALESCE(SUM(vhp.cantidad_s), SUM(vhp.cantidad))   AS cantidad,
                         vhp.precio_unidad,
                         vhp.precioSeleccionado,
                         vhp.idPrecioSeleccionado,
                         vhp.precios_producto_carga_id,
                         ppc.categoria_precios_id,
                         cp.nombre                                           AS categoria_precio,
                         cp.cliente_categoria_escala_id                     AS categoria_cliente_precio_id")
            ->get()
            ->groupBy('factura_id');

        // ── PASO 5: Mapa de escalas (idéntico a Proyección) ──────────────────
        $clienteEscalaIds = $facturas->pluck('cliente_categoria_escala_id')
            ->filter(fn($v) => (int) $v > 0)->unique()->values()->all();
        $categoriaIds = $lineasFactura->flatten(1)->pluck('categoria_precios_id')
            ->filter(fn($v) => (int) $v > 0)->unique()->values()->all();
        $resolverCategoriaComision = CategoriaComisionPorPrecio::cargar(
            $lineasFactura->flatten(1)->pluck('producto_id'),
            $clienteEscalaIds
        );
        $categoriaIds = array_values(array_unique(array_merge(
            $categoriaIds,
            $resolverCategoriaComision->categoriaIds()
        )));

        $escalaMap = [];
        if (!empty($clienteEscalaIds) && !empty($categoriaIds)) {
            DB::table('comision_escala')
                ->where('estado_id', 1)
                ->whereIn('rol_id', [2, 3, 16])
                ->whereIn('cliente_categoria_escala_id', $clienteEscalaIds)
                ->whereIn('categoria_precios_id', $categoriaIds)
                ->select('rol_id', 'cliente_categoria_escala_id', 'categoria_precios_id')
                ->get()
                ->each(function ($e) use (&$escalaMap) {
                    $escalaMap[$e->rol_id . '|' . $e->cliente_categoria_escala_id . '|' . $e->categoria_precios_id] = true;
                });
        }

        // ── PASO 6: Construir filas de cuadre ────────────────────────────────
        $data = [];
        $sumCobrado              = 0.0;
        $sumCobradoSinIsv        = 0.0;
        $sumIsvCobrado           = 0.0;
        $sumSubTotalFacturas     = 0.0;
        $sumBaseComisionable     = 0.0;
        $sumBaseComisionableCierreEnRango = 0.0;
        $cntFacturasCompletas    = 0;
        $cntFacturasCierreEnRango = 0;

        foreach ($facturas as $factura) {
            $facturaId    = (int) $factura->id;
            $cierre       = $cierresPorFactura->get($facturaId);
            $totalFact    = (float) $factura->total_factura;
            $subTotalFact = (float) $factura->sub_total_factura;
            $isvFact      = (float) $factura->isv_factura;

            // Cobrado total histórico de la factura
            $cobradoTotal = (float) ($totalAbonado[$facturaId]->total_abonado ?? 0);
            $saldo        = max(round($totalFact - $cobradoTotal, 2), 0);
            $estadoPago   = $saldo <= 0.01 ? 'PAGADA' : 'PARCIAL';

            // Cobrado proporcional: para facturas PAGADAS cobradoTotal ≈ total_factura
            // Se usa total_factura como base de la proporción sin ISV
            $cobradoSinIsv = $totalFact > 0
                ? round($cobradoTotal * $subTotalFact / $totalFact, 2)
                : $cobradoTotal;
            $isvCobrado    = round($cobradoTotal - $cobradoSinIsv, 2);

            // fecha_pago_cierre del AP (mismo que Proyección)
            $fechaCierreAp = $cierre ? (string) $cierre->fecha_pago_cierre : null;
            // Siempre true aquí porque ya filtramos por fecha_pago_cierre en Paso 1
            $cierreEnRango = true;

            // Base comisionable de líneas (idéntico a Proyección)
            $baseComisionable   = 0.0;
            $lineasComisionables = 0;
            $lineasExcluidas    = 0;
            $razonesExclusion   = [];
            $escalaClienteId    = (int) ($factura->cliente_categoria_escala_id ?? 0);

            $lineas = collect($lineasFactura->get($facturaId, collect([])));
            foreach ($lineas as $linea) {
                $cantidad           = (float) ($linea->cantidad ?? 0);
                $precioSeleccionado = (float) ($linea->precioSeleccionado ?? 0);
                $precioUnitario     = (float) ($linea->precio_unidad ?? 0);
                $precioParaComision = $precioSeleccionado > 0 ? $precioSeleccionado : $precioUnitario;
                $categoriaAjustada  = $resolverCategoriaComision->resolver(
                    $escalaClienteId,
                    (int) ($linea->producto_id ?? 0),
                    (int) ($linea->categoria_precios_id ?? 0),
                    (int) ($linea->categoria_cliente_precio_id ?? 0),
                    (string) ($linea->categoria_precio ?? ''),
                    (string) ($linea->idPrecioSeleccionado ?? ''),
                    $precioParaComision
                );
                $catId              = $categoriaAjustada['categoria_precios_id'];

                $motivosLinea = [];
                if (empty($linea->precios_producto_carga_id)) $motivosLinea[] = 'sin precios_producto_carga_id';
                if ($catId <= 0)          $motivosLinea[] = 'sin categoría de precio';
                if ($escalaClienteId <= 0) $motivosLinea[] = 'cliente sin categoría de escala';

                if (empty($motivosLinea)) {
                    $tieneEscala = false;
                    foreach ([2, 3, 16] as $rolId) {
                        if (isset($escalaMap[$rolId . '|' . $escalaClienteId . '|' . $catId])) {
                            $tieneEscala = true;
                            break;
                        }
                    }
                    if (!$tieneEscala) $motivosLinea[] = 'sin escala configurada';
                }

                if (empty($motivosLinea)) {
                    $baseComisionable += $cantidad * $precioParaComision;
                    $lineasComisionables++;
                } else {
                    $lineasExcluidas++;
                    foreach ($motivosLinea as $m) $razonesExclusion[] = $m;
                }
            }
            $baseComisionable = round($baseComisionable, 2);

            // Razones de la diferencia cobrado_sin_isv vs base_comisionable
            $razones = [];
            if ($estadoPago === 'PARCIAL') {
                $razones[] = 'Pago parcial (saldo L.' . number_format($saldo, 2) . ')';
            }
            if ($isvFact > 0) {
                $razones[] = 'ISV L.' . number_format($isvFact, 2);
            }
            if ($lineasExcluidas > 0) {
                $razones[] = $lineasExcluidas . ' línea(s) sin escala: ' . implode(', ', array_unique($razonesExclusion));
            }
            if ($lineas->isEmpty()) {
                $razones[] = 'Sin líneas de producto';
            }

            $diferencia = round($cobradoSinIsv - $baseComisionable, 2);

            $sumCobrado                      += $cobradoTotal;
            $sumCobradoSinIsv                += $cobradoSinIsv;
            $sumIsvCobrado                   += $isvCobrado;
            $sumSubTotalFacturas             += $subTotalFact;
            $sumBaseComisionable             += $baseComisionable;
            $sumBaseComisionableCierreEnRango += $baseComisionable;
            $cntFacturasCierreEnRango++;
            if ($estadoPago === 'PAGADA') $cntFacturasCompletas++;

            $data[] = [
                'factura_id'             => $facturaId,
                'factura'                => (string) ($factura->cai ?? '#' . $facturaId),
                'cliente'                => (string) ($factura->cliente ?? ''),
                'facturador'             => (string) ($factura->facturador ?? ''),
                'vendedor'               => (string) ($factura->vendedor ?? ''),
                'gestor'                 => (string) ($factura->gestor ?? ''),
                'fecha_creacion_factura' => (string) ($factura->fecha_creacion_factura ?? ''),
                'fecha_pago_cierre'      => $fechaCierreAp ?? '',
                'total_cobrado_factura'  => $cobradoTotal,
                'cobrado_sin_isv'        => $cobradoSinIsv,
                'isv_cobrado'            => $isvCobrado,
                'sub_total_factura'      => $subTotalFact,
                'isv_factura'            => $isvFact,
                'total_factura'          => $totalFact,
                'saldo_pendiente'        => $saldo,
                'estado_pago'            => $estadoPago,
                'lineas_comisionables'   => $lineasComisionables,
                'lineas_excluidas'       => $lineasExcluidas,
                'base_comisionable'      => $baseComisionable,
                'diferencia'             => $diferencia,
                'razones_diferencia'     => implode(' | ', $razones),
            ];
        }

        usort($data, fn($a, $b) => strcmp(
            $a['fecha_pago_cierre'] . $a['factura'],
            $b['fecha_pago_cierre'] . $b['factura']
        ));

        return response()->json([
            'data'    => $data,
            'totales' => [
                'facturas_en_rango'                 => count($data),
                'facturas_completas'                => $cntFacturasCompletas,
                'facturas_cierre_en_rango'          => $cntFacturasCierreEnRango,
                'total_cobrado'                     => round($sumCobrado, 2),
                'total_cobrado_sin_isv'             => round($sumCobradoSinIsv, 2),
                'total_isv_cobrado'                 => round($sumIsvCobrado, 2),
                'total_sub_total_facturas'          => round($sumSubTotalFacturas, 2),
                'brecha_parciales'                  => round($sumSubTotalFacturas - $sumCobradoSinIsv, 2),
                'total_base_comisionable'           => round($sumBaseComisionable, 2),
                'base_comisionable_cierre_en_rango' => round($sumBaseComisionableCierreEnRango, 2),
                'diferencia'                        => round($sumCobradoSinIsv - $sumBaseComisionable, 2),
            ],
        ]);
    }

    private function cuadreTotalesVacios(): array
    {
        return [
            'facturas_en_rango'                 => 0,
            'facturas_completas'                => 0,
            'facturas_cierre_en_rango'          => 0,
            'total_cobrado'                     => 0,
            'total_cobrado_sin_isv'             => 0,
            'total_isv_cobrado'                 => 0,
            'total_sub_total_facturas'          => 0,
            'brecha_parciales'                  => 0,
            'total_base_comisionable'           => 0,
            'base_comisionable_cierre_en_rango' => 0,
            'diferencia'                        => 0,
        ];
    }

    /**
     * Auditoría contable: para todas las facturas de un vendedor/usuario
     * que tuvieron pagos en el rango (= universo del Libro de Cobros),
     * muestra por factura:
     *   - Si está contemplada en comisiones (escala o política anterior)
     *   - Si está completamente pagada
     *   - Si SUM(abonos) == total_factura (cuadre contable)
     *   - El total cobrado en el rango y el total histórico
     */
    public function reporteAuditoriaContable(Request $request)
    {
        $this->exigirPermisoProyeccion(SubMenu::OPCION_COMISIONES_VER_AUDITORIA);
        [$fi, $ff] = $this->resolveDateRange($request);
        $vendedorId = (int) $request->input('vendedor_id', 0);

        // 1. Todas las facturas con abonos en el rango (= universo Libro de Cobros)
        $abonosRango = DB::table('abonos_creditos as ac')
            ->join('factura as f', 'f.id', '=', 'ac.factura_id')
            ->leftJoin('users as uv', 'uv.id', '=', 'f.vendedor')
            ->leftJoin('users as uf', 'uf.id', '=', 'f.users_id')
            ->where('ac.estado_abono', 1)
            ->whereNotIn('ac.banco_id', [12, 13])
            ->whereBetween(DB::raw('DATE(ac.fecha_pago)'), [$fi, $ff])
            ->when($vendedorId > 0, fn($q) => $q->where('f.vendedor', $vendedorId))
            ->groupBy('f.id', 'f.cai', 'f.nombre_cliente', 'f.vendedor', 'f.users_id',
                      'f.sub_total', 'f.total', 'f.created_at', 'f.estado_venta_id',
                      'uv.name', 'uf.name')
            ->selectRaw("
                f.id                                                    AS factura_id,
                f.cai,
                f.nombre_cliente                                        AS cliente,
                f.vendedor                                              AS vendedor_id,
                uv.name                                                 AS vendedor,
                uf.name                                                 AS facturador,
                ROUND(COALESCE(f.sub_total, 0), 2)                     AS sub_total_factura,
                ROUND(COALESCE(f.total, 0), 2)                         AS total_factura,
                ROUND(COALESCE(f.total,0) - COALESCE(f.sub_total,0),2) AS isv_factura,
                DATE_FORMAT(f.created_at, '%Y-%m-%d')                  AS fecha_creacion_factura,
                ROUND(SUM(ac.monto_abonado), 2)                        AS cobrado_en_rango,
                COUNT(DISTINCT ac.id)                                   AS num_abonos_en_rango,
                MAX(DATE(ac.fecha_pago))                                AS ultima_fecha_pago_rango,
                f.estado_venta_id
            ")
            ->orderByRaw('MAX(DATE(ac.fecha_pago)) ASC, f.cai ASC')
            ->get();

        if ($abonosRango->isEmpty()) {
            return response()->json(['data' => [], 'totales' => []]);
        }

        $facturaIds = $abonosRango->pluck('factura_id')->map(fn($v) => (int) $v)->all();

        // 2. Total abonado HISTÓRICO por factura (todos los abonos, no solo los del rango)
        $totalHistorico = DB::table('abonos_creditos')
            ->whereIn('factura_id', $facturaIds)
            ->where('estado_abono', 1)
            ->groupBy('factura_id')
            ->selectRaw('factura_id, ROUND(SUM(monto_abonado), 2) AS total_abonado_historico, COUNT(*) AS num_abonos_total')
            ->get()
            ->keyBy('factura_id');

        // 3. AP cerrada por factura (indica que el sistema la cerró formalmente)
        $apCerrada = DB::table('aplicacion_pagos')
            ->where('estado', 1)
            ->where('estado_cerrado', 2)
            ->where('saldo', '<=', 0.0001)
            ->whereIn('factura_id', $facturaIds)
            ->selectRaw('factura_id, MIN(fecha_cierre_factura) AS fecha_cierre_ap')
            ->groupBy('factura_id')
            ->get()
            ->keyBy('factura_id');

        // 4. ¿Está en facturas_comision (escala nueva)?
        $enEscala = DB::table('facturas_comision')
            ->whereIn('factura_id', $facturaIds)
            ->where('estado_id', 1)
            ->distinct()
            ->pluck('factura_id')
            ->map(fn($v) => (int) $v)
            ->flip()
            ->all();   // hash map id => 0

        // 5a. ¿Ya registrada en comision_politica_anterior_factura? (registrada formalmente)
        $politicaRegistrada = DB::getSchemaBuilder()->hasTable('comision_politica_anterior_factura')
            ? DB::table('comision_politica_anterior_factura')
                ->whereIn('factura_id', $facturaIds)
                ->distinct()
                ->pluck('factura_id')
                ->map(fn($v) => (int) $v)
                ->flip()
                ->all()
            : [];

        // 5b. AP cerrada en el rango (congruente con Proyección):
        //     facturas que tienen aplicacion_pagos cerrada con fecha_pago_cierre en el rango.
        //     Estas son exactamente las que la Proyección y Política Anterior procesan.
        $apEnRango = DB::table('aplicacion_pagos as ap')
            ->leftJoin('abonos_creditos as ac', function ($j) {
                $j->on('ac.aplicacion_pagos_id', '=', 'ap.id')
                  ->where('ac.estado_abono', '=', 1);
            })
            ->where('ap.estado', 1)
            ->where('ap.estado_cerrado', 2)
            ->where('ap.saldo', '<=', 0.0001)
            ->whereIn('ap.factura_id', $facturaIds)
            ->groupBy('ap.id', 'ap.factura_id', 'ap.fecha_cierre_factura')
            ->selectRaw("ap.factura_id,
                         COALESCE(MAX(DATE(ac.fecha_pago)), DATE(ap.fecha_cierre_factura)) AS fecha_pago_cierre")
            ->havingRaw('fecha_pago_cierre IS NOT NULL')
            ->havingBetween('fecha_pago_cierre', [$fi, $ff])
            ->get()
            ->keyBy('factura_id');

        // 5c. ¿Es elegible para política anterior?
        //     = AP cerrada en rango + NO en escala (facturas_comision)
        //     Exactamente las que la Proyección marca como "excluidas" y envía a Política Anterior.
        $elegiblePoliticaAnterior = [];
        foreach ($apEnRango as $fid => $row) {
            if (!isset($enEscala[(int)$fid])) {
                $elegiblePoliticaAnterior[(int)$fid] = true;
            }
        }

        // 6. Construir filas de auditoría
        $data = [];
        $kpi  = [
            'total_cobrado_rango'                  => 0.0,
            'facturas_total'                       => 0,
            'facturas_en_escala'                   => 0,
            'facturas_en_politica_registrada'      => 0,
            'facturas_en_politica_elegible'        => 0,
            'facturas_en_comisiones'               => 0,
            'facturas_sin_comisiones'              => 0,
            'facturas_sin_ap_en_rango'             => 0,
            'facturas_pagadas_completas'           => 0,
            'facturas_parciales'                   => 0,
            'facturas_con_cuadre_ok'               => 0,
            'facturas_con_cuadre_error'            => 0,
            'total_facturas_valor'                 => 0.0,
            'total_cobrado_historico'              => 0.0,
        ];

        foreach ($abonosRango as $row) {
            $fid          = (int) $row->factura_id;
            $totalFact    = (float) $row->total_factura;
            $subTotal     = (float) $row->sub_total_factura;
            $isvFact      = (float) $row->isv_factura;
            $cobradoRango = (float) $row->cobrado_en_rango;

            $hist         = $totalHistorico[$fid] ?? null;
            $totalHist    = $hist ? (float) $hist->total_abonado_historico : 0.0;
            $numAbonos    = $hist ? (int) $hist->num_abonos_total : 0;

            $ap           = $apCerrada[$fid] ?? null;
            $tieneAp      = $ap !== null;
            $fechaCierreAp = $tieneAp ? (string) $ap->fecha_cierre_ap : null;

            $saldo        = max(round($totalFact - $totalHist, 2), 0);
            $estadoPago   = $saldo <= 0.01 ? 'PAGADA' : 'PARCIAL';

            // Cuadre contable: ¿SUM(abonos) == total_factura?
            $diferenciaCuadre = round($totalFact - $totalHist, 2);
            $cuadreOk = abs($diferenciaCuadre) <= 0.01;

            $enEsc             = isset($enEscala[$fid]);
            $enPolRegistrada   = isset($politicaRegistrada[$fid]);
            $enPolElegible     = isset($elegiblePoliticaAnterior[$fid]);
            $tieneApEnRango    = isset($apEnRango[$fid]);
            // En comisiones = en escala O en política anterior (registrada o elegible)
            $enCom = $enEsc || $enPolRegistrada || $enPolElegible;

            if ($enEsc && $enPolRegistrada)        $politica = 'Escala + Pol.Ant (Registrada)';
            elseif ($enEsc && $enPolElegible)      $politica = 'Escala (Nueva Política)';
            elseif ($enEsc)                        $politica = 'Escala (Nueva Política)';
            elseif ($enPolRegistrada)              $politica = 'Política Anterior (Registrada)';
            elseif ($enPolElegible)                $politica = 'Política Anterior (Elegible)';
            else                                   $politica = '—';

            // Alertas
            $alertas = [];
            if (!$enCom && !$tieneApEnRango) {
                $alertas[] = 'Sin AP cerrada en rango — solo abonos parciales (no aplica comisión)';
            } elseif (!$enCom) {
                $alertas[] = 'FACTURA AP-CERRADA EN RANGO PERO SIN COMISIÓN ASIGNADA';
            }
            if ($estadoPago === 'PARCIAL') {
                $alertas[] = 'Pago parcial — saldo pendiente L.' . number_format($saldo, 2);
            }
            if (!$cuadreOk) {
                $alertas[] = 'CUADRE CONTABLE FALLA: sum_abonos ≠ total_factura (dif L.' . number_format(abs($diferenciaCuadre), 2) . ')';
            }
            if ($tieneAp && $estadoPago === 'PARCIAL') {
                $alertas[] = 'AP cerrada pero saldo > 0.01 (revisar)';
            }
            if ((int)($row->estado_venta_id ?? 0) === 2) {
                $alertas[] = 'FACTURA ANULADA';
            }

            // KPIs
            $kpi['total_cobrado_rango']               += $cobradoRango;
            $kpi['total_cobrado_historico']           += $totalHist;
            $kpi['total_facturas_valor']              += $totalFact;
            $kpi['facturas_total']++;
            if ($enEsc)           $kpi['facturas_en_escala']++;
            if ($enPolRegistrada) $kpi['facturas_en_politica_registrada']++;
            if ($enPolElegible)   $kpi['facturas_en_politica_elegible']++;
            if ($enCom)           $kpi['facturas_en_comisiones']++;
            else                  $kpi['facturas_sin_comisiones']++;
            if (!$tieneApEnRango) $kpi['facturas_sin_ap_en_rango']++;
            if ($estadoPago === 'PAGADA')   $kpi['facturas_pagadas_completas']++;
            else                           $kpi['facturas_parciales']++;
            if ($cuadreOk) $kpi['facturas_con_cuadre_ok']++;
            else           $kpi['facturas_con_cuadre_error']++;

            $data[] = [
                'factura_id'               => $fid,
                'factura'                       => (string) ($row->cai ?? '#' . $fid),
                'cliente'                       => (string) ($row->cliente ?? ''),
                'vendedor'                      => (string) ($row->vendedor ?? ''),
                'facturador'                    => (string) ($row->facturador ?? ''),
                'fecha_creacion_factura'        => (string) ($row->fecha_creacion_factura ?? ''),
                'ultima_fecha_pago_rango'       => (string) ($row->ultima_fecha_pago_rango ?? ''),
                'num_abonos_en_rango'           => (int) $row->num_abonos_en_rango,
                'cobrado_en_rango'              => $cobradoRango,
                'total_abonado_historico'       => $totalHist,
                'num_abonos_total'              => $numAbonos,
                'sub_total_factura'             => $subTotal,
                'isv_factura'                   => $isvFact,
                'total_factura'                 => $totalFact,
                'saldo_pendiente'               => $saldo,
                'diferencia_cuadre'             => $diferenciaCuadre,
                'cuadre_ok'                     => $cuadreOk,
                'tiene_ap_cerrada'              => $tieneAp,
                'tiene_ap_en_rango'             => $tieneApEnRango,
                'fecha_cierre_ap'               => $fechaCierreAp,
                'estado_pago'                   => $estadoPago,
                'en_comisiones'                 => $enCom,
                'en_escala'                     => $enEsc,
                'en_politica_registrada'        => $enPolRegistrada,
                'en_politica_elegible'          => $enPolElegible,
                'politica'                      => $politica,
                'alertas'                       => implode(' | ', $alertas),
            ];
        }

        // Redondear KPIs
        $kpi['total_cobrado_rango']     = round($kpi['total_cobrado_rango'], 2);
        $kpi['total_cobrado_historico'] = round($kpi['total_cobrado_historico'], 2);
        $kpi['total_facturas_valor']    = round($kpi['total_facturas_valor'], 2);

        return response()->json(['data' => $data, 'kpi' => $kpi]);
    }
}
