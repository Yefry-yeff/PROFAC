<?php

namespace App\Livewire\CuentasPorCobrar;

use Livewire\Component;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Auth;
use Validator;
use DataTables;
use Throwable;
use PDF;
use Carbon\Carbon;

use Illuminate\Support\Facades\File;

use App\Models\ModelCliente;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\CuentasPorCobrarExport;
use App\Exports\CuentasPorCobrarInteresExport;
use App\Models\AplicacionPagos\Modelotros_movimientos;
use App\Models\AplicacionPagos\Modelabonos_creditos;
use App\Models\AplicacionPagos\Modelfactura_retencion_seguimiento;
use App\Models\AplicacionPagos\ModelComisionReversionLog;
use App\Models\Comisiones\Escalado\modelproducto_comision;
use App\Models\Comisiones\Escalado\modelfacturas_comision;
use App\Models\Comisiones\Escalado\modelcomision_empleado;
use App\Models\Comisiones\Escalado\modelcomision_escala;
use App\Services\Comisiones\ProcesadorComisiones;
use App\Services\Comisiones\GeneradorFacturasComision;
use App\Services\Comisiones\AplicadorRetencionesMora;
use App\Services\Comisiones\FechaEfectivaComision;
use App\Services\NotaCredito\GestorCreditoNota;
use App\Services\ComisionDepositoPromerica;
use App\Services\PagosNoIdentificadosService;
use App\Services\RetencionFactura;




class Pagos extends Component
{
    private const RETENCION_FUTURA_PENDIENTE = 'pendiente';
    private const RETENCION_FUTURA_APLICADA = 'aplicada';
    private const RETENCION_FUTURA_DESCARTADA = 'descartada';
    private const RETENCION_FUTURA_ANULADA = 'anulada';

    public function render()
    {
        return view('livewire.cuentas-por-cobrar.pagos');
    }

    private function marcarSeguimientoRetencionFutura(int $facturaId, int $aplicacionPagoId, ?string $observacion = null): void
    {
        $clienteId = (int) DB::table('factura')->where('id', $facturaId)->value('cliente_id');

        $seguimiento = Modelfactura_retencion_seguimiento::query()
            ->where('factura_id', $facturaId)
            ->first();

        if ($seguimiento && $seguimiento->estado === self::RETENCION_FUTURA_APLICADA) {
            return;
        }

        $payload = [
            'aplicacion_pagos_id'    => $aplicacionPagoId,
            'cliente_id'             => $clienteId ?: null,
            'estado'                 => self::RETENCION_FUTURA_PENDIENTE,
            'observacion_marcado'    => $observacion,
            'observacion_resolucion' => null,
            'usr_marcado'            => Auth::id(),
            'usr_resolvio'           => null,
            'fecha_marcado'          => now(),
            'fecha_resolucion'       => null,
            'numero_retencion'       => null,
            'archivo_retencion'      => null,
        ];

        if ($seguimiento) {
            $seguimiento->fill($payload)->save();
            return;
        }

        Modelfactura_retencion_seguimiento::create(array_merge($payload, [
            'factura_id' => $facturaId,
        ]));
    }

    private function resolverSeguimientoRetencionFutura(
        int $facturaId,
        int $aplicacionPagoId,
        string $estado,
        ?string $observacion = null,
        ?string $numeroRetencion = null,
        ?string $archivoRetencion = null
    ): void {
        $clienteId = (int) DB::table('factura')->where('id', $facturaId)->value('cliente_id');

        $seguimiento = Modelfactura_retencion_seguimiento::query()
            ->firstOrNew(['factura_id' => $facturaId]);

        if (!$seguimiento->exists) {
            $seguimiento->usr_marcado = Auth::id();
            $seguimiento->fecha_marcado = now();
        }

        $seguimiento->aplicacion_pagos_id = $aplicacionPagoId;
        $seguimiento->cliente_id = $clienteId ?: null;
        $seguimiento->estado = $estado;
        $seguimiento->observacion_resolucion = $observacion;
        $seguimiento->usr_resolvio = Auth::id();
        $seguimiento->fecha_resolucion = now();
        $seguimiento->numero_retencion = $numeroRetencion;
        $seguimiento->archivo_retencion = $archivoRetencion;
        $seguimiento->save();
    }




    public function listarClientes(Request $request){
        try {

         //$clientes = DB::SELECT("select id, nombre as text from cliente where estado_cliente_id = 1");//Clientes Activos
         $clientes = DB::SELECT("select id, concat(id,' - ',nombre) as text from cliente where (id LIKE '%".$request->search."%' or nombre Like '%".$request->search."%') limit 15");//Todos los Clientes

         return response()->json([
            'results'=>$clientes,
        ],200);

        } catch (QueryException $e) {
        return response()->json([
         'message' => 'Ha ocurrido un error',
         'error' => $e
        ],402);
        }
    }

    private function sincronizarTotalesFacturasCliente(int $clienteId): void
    {
        DB::update("
            UPDATE aplicacion_pagos ap
            INNER JOIN factura f ON f.id = ap.factura_id
            SET ap.saldo = ROUND(ap.saldo + (
                    CASE WHEN f.tipo_venta_id = 3 THEN f.sub_total ELSE f.total END
                    - ap.total_factura_cargo
                ), 2),
                ap.total_factura_cargo = CASE WHEN f.tipo_venta_id = 3 THEN f.sub_total ELSE f.total END,
                ap.retencion_isv_factura = CASE WHEN ap.retencion_aplicada = 1 THEN ap.retencion_isv_factura WHEN f.tipo_venta_id = 3 THEN 0 ELSE f.isv END,
                ap.ultimo_usr_actualizo = ?,
                ap.updated_at = NOW()
            WHERE ap.cliente_id = ?
              AND ap.estado = 1
              AND (
                  ABS((CASE WHEN f.tipo_venta_id = 3 THEN f.sub_total ELSE f.total END) - ap.total_factura_cargo) >= 0.005
                  OR (ap.retencion_aplicada = 0 AND ABS((CASE WHEN f.tipo_venta_id = 3 THEN 0 ELSE f.isv END) - ap.retencion_isv_factura) >= 0.005)
              )
        ", [Auth::id() ?? 0, $clienteId]);
    }


    public function listarCuentasPorCobrar($id){
        try{

            // Sincroniza siempre las facturas activas del cliente en aplicacion_pagos.
            // Esto evita que una comparación por conteos deje facturas fuera del listado.
            $cuentasSync = DB::select(" 

                CALL sp_aplicacion_pagos('3','".$id."', '".Auth::user()->id."', '0','na','0','0','0', @estado, @msjResultado);");

            if ($cuentasSync[0]->estado == -1) {
                return response()->json([
                    "text" => "Ha ocurrido un error al sincronizar las facturas en aplicacion de pagos.",
                    "icon" => "error",
                    "title"=>"Error!"
                ],402);
            }

            $this->sincronizarTotalesFacturasCliente((int) $id);

            $cuentas = DB::select("
                select
                id as                      'codigoPago',
                factura_id as              'idFactura',
                (select cai
                from factura
                where id = factura_id) as  'codigoFactura',
                total_factura_cargo as     'cargo',
                total_notas_credito as     'notasCredito',
                total_nodas_debito as      'notasDebito',
                credito_abonos as          'abonosCargo',
                movimiento_suma as         'movSuma',
                movimiento_resta as        'movResta',
                retencion_isv_factura as   'isv',
                saldo as                   'saldo',
                (select fecha_vencimiento
                from factura
                where id = factura_id) as  'fechaVencimiento',
                estado_retencion_isv as    'estadoRetencion',
                retencion_aplicada as      'retencion_aplicada',
                COALESCE((select frs.estado from factura_retencion_seguimiento frs where frs.factura_id = aplicacion_pagos.factura_id limit 1), 'sin_marcar') as 'seguimientoRetencionEstado',
                estado as                  'estado',
                estado_cerrado as          'estadoCierre',
                usr_cerro as               'usrCierre',
                created_at as              'fechaRegistro',
                updated_at  as             'ultimoRegistro',
                IF(
                   (
                    select
                       COUNT(*)
                    from nota_credito
                    where nota_credito.factura_id = idFactura
                    ) > 0, 1, 0
                ) as                       'tieneNC',
                IF(
                   (
                    select
                       COUNT(*)
                    from notadebito
                    where notadebito.factura_id = idFactura
                    ) > 0, 1, 0
                ) as                       'tieneND'

                from aplicacion_pagos
                where
                cliente_id = ".$id."
                and
                estado = 1 and estado_cerrado <> 2 and saldo <> 0;"
            );



        return Datatables::of($cuentas)
                ->addColumn('acciones', function ($cuenta) {

                    if (Auth::user()->rol_id == '2') {
                        return '<span class="badge badge-success">Sin Acciones</span>';
                    }else {
                        if ($cuenta->estadoCierre) {
                            return '<span class="badge badge-success">Factura cerrada</span>';
                        }else{

                            //dd($cuenta);
                            $retencionItem = ($cuenta->retencion_aplicada == 0)
                                ? '<a class="ap-ctx-item" onclick="modalRetencion('.$cuenta->codigoPago.','.$cuenta->isv.','.$cuenta->estadoRetencion.',\''.$cuenta->codigoFactura.'\','.$cuenta->idFactura.')">
                                        <span class="ap-ctx-icon ci-yellow"><i class="fa fa-percent"></i></span>Gestionar retención</a>'
                                : '<a class="ap-ctx-item ap-ctx-dimmed">
                                        <span class="ap-ctx-icon ci-green"><i class="fa fa-check"></i></span>Retención gestionada</a>';

                            $seguimientoEstado = (string) ($cuenta->seguimientoRetencionEstado ?? 'sin_marcar');
                            $seguimientoLabel = $seguimientoEstado === self::RETENCION_FUTURA_PENDIENTE
                                ? '<a class="ap-ctx-item ap-ctx-dimmed"><span class="ap-ctx-icon ci-orange"><i class="fa fa-flag"></i></span>Marcada para retención futura</a>'
                                : ($seguimientoEstado === self::RETENCION_FUTURA_APLICADA
                                    ? '<a class="ap-ctx-item ap-ctx-dimmed"><span class="ap-ctx-icon ci-green"><i class="fa fa-check-circle"></i></span>Seguimiento resuelto: aplicada</a>'
                                    : ($seguimientoEstado === self::RETENCION_FUTURA_DESCARTADA
                                        ? '<a class="ap-ctx-item ap-ctx-dimmed"><span class="ap-ctx-icon ci-gray"><i class="fa fa-times-circle"></i></span>Seguimiento resuelto: no aplica</a>'
                                        : ''));

                            $btnBase = '
                                <div class="ap-ctx-wrap">
                                    <button class="ap-actions-toggle" onclick="apCtxToggle(this)">
                                        <i class="fa fa-sliders"></i> Acciones
                                    </button>
                                    <div class="ap-ctx-menu" style="display:none;">
                                        <div class="ap-ctx-section">Factura #'.$cuenta->codigoFactura.'</div>
                                        <a class="ap-ctx-item" href="/detalle/venta/'.$cuenta->idFactura.'">
                                            <span class="ap-ctx-icon ci-blue"><i class="fa fa-eye"></i></span>Detalle de venta</a>
                                        <a class="ap-ctx-item" href="/factura/cooporativo/'.$cuenta->idFactura.'" target="_blank">
                                            <span class="ap-ctx-icon ci-red"><i class="fa fa-file-pdf-o"></i></span>Imprimir factura</a>
                                        <div class="ap-ctx-divider"></div>
                                        '.$seguimientoLabel.'
                                        '.$retencionItem.'
                                        <a class="ap-ctx-item" onclick="modalNotaCredito('.$cuenta->codigoPago.',\''.$cuenta->codigoFactura.'\','.$cuenta->idFactura.','.$cuenta->tieneNC.')">
                                            <span class="ap-ctx-icon ci-green"><i class="fa fa-arrow-down"></i></span>Nota de crédito</a>
                                        <a class="ap-ctx-item" onclick="modalNotaDebito('.$cuenta->codigoPago.',\''.$cuenta->codigoFactura.'\','.$cuenta->idFactura.','.$cuenta->tieneND.')">
                                            <span class="ap-ctx-icon ci-orange"><i class="fa fa-arrow-up"></i></span>Nota de débito</a>
                                        <a class="ap-ctx-item" onclick="modalOtrosMovimientos('.$cuenta->codigoPago.',\''.$cuenta->codigoFactura.'\','.$cuenta->idFactura.','.$cuenta->saldo.')">
                                            <span class="ap-ctx-icon ci-gray"><i class="fa fa-refresh"></i></span>Otros movimientos</a>
                                        <div class="ap-ctx-divider"></div>
                                        <a class="ap-ctx-item ap-ctx-highlight" onclick="modalAbonos('.$cuenta->codigoPago.',\''.$cuenta->codigoFactura.'\','.$cuenta->idFactura.','.$cuenta->saldo.',\''.$seguimientoEstado.'\')">
                                            <span class="ap-ctx-icon ci-teal"><i class="fa fa-money"></i></span>Registrar pago</a>
                                    </div>
                                </div>';
                            return $btnBase;
                        }
                    }

                })


                ->rawColumns(['acciones'])
                ->make(true);
        } catch (QueryException $e) {


            return response()->json([
                'message' => 'Ha ocurrido un error al listar las cuentas.',
                'errorTh' => $e,
            ], 402);
        }
    }

    public function listarMovimientos($id){
        try{

            $consulta = DB::select("
                SELECT movimientos.*
                FROM (
                    SELECT
                        CAST(ot.id AS CHAR) AS codigoMovimiento,
                        ot.aplicacion_pagos_id AS codigoPago,
                        f.cai AS correlativo,
                        FORMAT(ot.monto, 2) AS monto,
                        ot.tipo_movimiento,
                        ot.comentario,
                        ot.estado AS estadoMov,
                        u.name AS userRegistro,
                        DATE_FORMAT(ot.created_at, '%Y-%m-%d') AS fechaCreacion,
                        DATE_FORMAT(ot.created_at, '%Y-%m-%d %H:%i:%s') AS fechaRegistro,
                        ot.factura_id,
                        NULL AS comentarioNotaCredito,
                        NULL AS motivoAnulacion
                    FROM otros_movimientos ot
                    INNER JOIN aplicacion_pagos ap ON ap.id = ot.aplicacion_pagos_id
                    INNER JOIN factura f ON f.id = ot.factura_id
                    LEFT JOIN users u ON u.id = ot.usr_registro
                    WHERE ap.cliente_id = ?
                        AND ap.estado = 1
                        AND ot.estado = 1

                    UNION ALL

                    SELECT
                        CONCAT('NC-LEG-', nc.id) AS codigoMovimiento,
                        ap.id AS codigoPago,
                        f.cai AS correlativo,
                        FORMAT(nc.total, 2) AS monto,
                        2 AS tipo_movimiento,
                        nc.comentario,
                        1 AS estadoMov,
                        u.name AS userRegistro,
                        DATE_FORMAT(COALESCE(nc.fecha_rebajado, nc.updated_at), '%Y-%m-%d') AS fechaCreacion,
                        DATE_FORMAT(COALESCE(nc.fecha_rebajado, nc.updated_at), '%Y-%m-%d %H:%i:%s') AS fechaRegistro,
                        nc.factura_id,
                        nc.comentario AS comentarioNotaCredito,
                        NULL AS motivoAnulacion
                    FROM nota_credito nc
                    INNER JOIN factura f ON f.id = nc.factura_id
                    INNER JOIN aplicacion_pagos ap ON ap.factura_id = nc.factura_id
                    LEFT JOIN users u ON u.id = nc.user_registra_rebaja
                    WHERE ap.cliente_id = ?
                        AND ap.estado = 1
                        AND nc.estado_nota_id = 1
                        AND nc.estado_rebajado = 1
                        AND NOT EXISTS (
                            SELECT 1
                            FROM nota_credito_creditos ncc_legacy
                            INNER JOIN nota_credito_movimientos ncm_legacy
                                ON ncm_legacy.credito_id = ncc_legacy.id
                                AND ncm_legacy.tipo = 'aplicacion'
                            WHERE ncc_legacy.nota_credito_id = nc.id
                        )

                    UNION ALL

                    SELECT
                        CONCAT('NC-', ncm.id) AS codigoMovimiento,
                        ncm.aplicacion_pagos_id AS codigoPago,
                        fd.cai AS correlativo,
                        FORMAT(ncm.monto, 2) AS monto,
                        2 AS tipo_movimiento,
                        CONCAT(
                            'Nota de crédito ', nc.cai,
                            ' aplicada a factura ', fd.cai,
                            CASE
                                WHEN NULLIF(TRIM(ncm.comentario), '') IS NULL THEN ''
                                ELSE CONCAT(' - ', ncm.comentario)
                            END
                        ) AS comentario,
                        CASE WHEN ncm.tipo = 'aplicacion' THEN 1 ELSE 2 END AS estadoMov,
                        u.name AS userRegistro,
                        DATE_FORMAT(ncm.fecha_movimiento, '%Y-%m-%d') AS fechaCreacion,
                        DATE_FORMAT(ncm.created_at, '%Y-%m-%d %H:%i:%s') AS fechaRegistro,
                        ncm.factura_id,
                        nc.comentario AS comentarioNotaCredito,
                        rev.comentario AS motivoAnulacion
                    FROM nota_credito_movimientos ncm
                    INNER JOIN nota_credito_creditos ncc ON ncc.id = ncm.credito_id
                    INNER JOIN nota_credito nc ON nc.id = ncc.nota_credito_id
                    INNER JOIN aplicacion_pagos ap ON ap.id = ncm.aplicacion_pagos_id
                    INNER JOIN factura fd ON fd.id = ncm.factura_id
                    LEFT JOIN users u ON u.id = ncm.users_id
                    LEFT JOIN nota_credito_movimientos rev
                        ON rev.movimiento_origen_id = ncm.id
                        AND rev.tipo = 'reversion_aplicacion'
                    WHERE ap.cliente_id = ?
                        AND ap.estado = 1
                        AND ncm.tipo IN ('aplicacion', 'aplicacion_anulada')
                ) AS movimientos
                ORDER BY movimientos.fechaRegistro DESC
            ", [(int) $id, (int) $id, (int) $id]);

            foreach ($consulta as $movimiento) {
                if ($movimiento->comentarioNotaCredito !== null) {
                    $movimiento->comentario = $this->formatearComentarioNotaCredito(
                        $movimiento->comentarioNotaCredito
                    );
                }
                if ($movimiento->motivoAnulacion !== null) {
                    $movimiento->comentario .= ' | ANULADA: ' . $movimiento->motivoAnulacion;
                }
                unset($movimiento->comentarioNotaCredito, $movimiento->motivoAnulacion);
            }



        return Datatables::of($consulta)
                ->addColumn('acciones', function ($consulta) {


                    return
                        '
                                <span class="badge badge-info">Sin Acciones</span>
                        ';
                })


                ->rawColumns(['acciones'])
                ->make(true);
        } catch (QueryException $e) {


            return response()->json([
                'message' => 'Ha ocurrido un error al listar las cuentas.',
                'errorTh' => $e,
            ], 402);
        }
    }

    private function formatearComentarioNotaCredito(?string $comentario): string
    {
        $comentario = trim((string) $comentario);
        if ($comentario === '') {
            return 'Sin comentario';
        }

        $datos = json_decode($comentario, true);
        if (!is_array($datos)) {
            return $comentario;
        }

        $partes = array_values(array_unique(array_filter([
            trim((string) ($datos['descripcion'] ?? '')),
            trim((string) ($datos['notas'] ?? '')),
        ])));

        return $partes ? implode(' - ', $partes) : 'Sin comentario';
    }

    public function listarAbonos($id){
        try{

            $consulta = DB::select("

            select
            ac.id as 'codigoAbono',
            ac.aplicacion_pagos_id as 'codigoPago',
            (select cai from factura where id = ac.factura_id) as correlativo,
            FORMAT(ac.monto_abonado, 2) as monto,
            ac.monto_abonado as monto_real,
            FORMAT(COALESCE(ac.monto_recibido, ac.monto_abonado), 2) as monto_recibido,
            FORMAT(COALESCE(ac.comision_cobrada, 0), 2) as comision_cobrada,
            CASE
                WHEN ac.estado_abono = 0 AND cr.motivo IS NOT NULL THEN
                    CONCAT(ac.comentario, ' | Se anula Abono #', ac.id, ': ', cr.motivo)
                ELSE ac.comentario
            END as 'comentarioabono',
            ac.estado_abono as 'estadoAbono',
            (select name from users where id = ac.usr_registro) as 'userRegistro',
            DATE_FORMAT(ac.fecha_pago, '%Y-%m-%d') as 'fechaPago',
            DATE_FORMAT(ac.created_at, '%Y-%m-%d %H:%i:%s') as 'fechaRegistro',
            ac.factura_id
                from abonos_creditos ac
                inner join aplicacion_pagos ap on ap.id = ac.aplicacion_pagos_id
                left join comision_reversiones cr on cr.abono_id = ac.id
                where
                ap.cliente_id = ".$id."
                and ap.estado = 1
                ;"
            );



        return Datatables::of($consulta)
                ->addColumn('acciones', function ($consulta) {
                    if (Auth::user()->rol_id == '2') {
                        return '<span class="badge badge-info">Sin Acciones</span>';
                    }

                    if ((int) $consulta->estadoAbono !== 1) {
                        return '<span class="badge badge-secondary">Sin acciones</span>';
                    }

                    return '<button class="btn btn-sm btn-outline-danger" onclick="modalAnularAbono(' . $consulta->codigoAbono . ',\'' . $consulta->correlativo . '\')"><i class="fa fa-ban"></i> Anular pago</button>';
                })


                ->rawColumns(['acciones'])
                ->make(true);
        } catch (QueryException $e) {


            return response()->json([
                'message' => 'Ha ocurrido un error al listar las cuentas.',
                'errorTh' => $e,
            ], 402);
        }
    }

    public function listarNotasCredito($idFactura){

        try {
                $clienteId = DB::table('factura')->where('id', (int) $idFactura)->value('cliente_id');
                if (!$clienteId) {
                    return response()->json(['results' => []], 200);
                }

                $notasCredito = DB::table('nota_credito_creditos as cc')
                    ->join('nota_credito as nc', 'nc.id', '=', 'cc.nota_credito_id')
                    ->where('cc.cliente_id', $clienteId)
                    ->where('nc.estado_nota_id', 1)
                    ->whereIn('cc.estado', ['disponible', 'parcial'])
                    ->where('cc.saldo_disponible', '>', 0.005)
                    ->orderBy('nc.fecha')
                    ->orderBy('nc.id')
                    ->select(
                        'nc.id as idNotaCredito',
                        DB::raw("CONCAT(nc.cai, ' · Disponible L ', FORMAT(cc.saldo_disponible, 2)) as correlativo")
                    )
                    ->get();
            return response()->json([
                'results'=>$notasCredito,
            ],200);

        } catch (QueryException $e) {
           return response()->json([
            'message' => 'Ha ocurrido un error',
            'error' => $e
           ],402);
        }

    }

    public function datosNotasCredito($idNotaCredito){

        try {
                $notaCredito = DB::table('nota_credito as nc')
                    ->join('nota_credito_creditos as cc', 'cc.nota_credito_id', '=', 'nc.id')
                    ->where('nc.id', (int) $idNotaCredito)
                    ->where('nc.estado_nota_id', 1)
                    ->whereIn('cc.estado', ['disponible', 'parcial'])
                    ->where('cc.saldo_disponible', '>', 0.005)
                    ->select(
                        'nc.comentario',
                        'nc.total',
                        'nc.estado_rebajado',
                        'cc.saldo_disponible',
                        'cc.monto_aplicado',
                        'cc.monto_reembolsado',
                        'cc.cliente_id'
                    )
                    ->get();

                $saldoPendiente = 0;
                if ($notaCredito->isNotEmpty()) {
                    $saldoPendiente = DB::table('aplicacion_pagos')
                        ->where('cliente_id', $notaCredito->first()->cliente_id)
                        ->where('estado', 1)
                        ->where('estado_cerrado', '<>', 2)
                        ->where('saldo', '>', 0.005)
                        ->sum('saldo');
                }

                if ($notaCredito->isEmpty()) {
                    return response()->json([
                        'icon' => 'warning',
                        'title' => 'Nota no disponible',
                        'text' => 'La nota de crédito ya fue aplicada o reembolsada automáticamente y no puede utilizarse en Aplicación de Pagos.',
                    ], 422);
                }
            return response()->json([
                'result'=>$notaCredito,
                'saldo_pendiente_cliente' => round((float) $saldoPendiente, 2),
            ],200);

        } catch (QueryException $e) {
           return response()->json([
            'message' => 'Ha ocurrido un error',
            'error' => $e
           ],402);
        }

    }

    public function listarNotasDebito($idFactura){



        try {
                    $notasDebito = DB::select("
                    select
                    id as 'idNotaDebito',
                    numeroCai as 'correlativo'
                    from notadebito where estado_sumado = 2 and  estado_id = 1 and factura_id =
                ".$idFactura);
            return response()->json([
                'results'=>$notasDebito,
            ],200);

        } catch (QueryException $e) {
           return response()->json([
            'message' => 'Ha ocurrido un error',
            'error' => $e
           ],402);
        }

    }

    public function datosNotasDebito($idNotaDebito){

        try {
                $notaDebito = DB::select("
                    select
                    motivoDescripcion AS 'comentario',
                    monto_asignado AS 'total',
                    estado_sumado
                    from notadebito where id =
                ".$idNotaDebito);
            return response()->json([
                'result'=>$notaDebito,
            ],200);

        } catch (QueryException $e) {
           return response()->json([
            'message' => 'Ha ocurrido un error',
            'error' => $e
           ],402);
        }

    }

    ///////////////////////////////////////////////////////////////////////////////////////////////////!SECTION
    ///////////////////////////////GESTIONES DE RETENCION DE ISV

    public function calcularRetencion(Request $request, RetencionFactura $retencion)
    {
        $datos = $request->validate([
            'cuenta_id' => 'required|integer',
            'factura_id' => 'required|integer',
        ]);
        $cuenta = DB::table('aplicacion_pagos')->where('id', $datos['cuenta_id'])
            ->where('factura_id', $datos['factura_id'])->where('estado', 1)
            ->where('estado_cerrado', '<>', 2)->where('retencion_aplicada', 0)->first(['saldo']);
        if (!$cuenta) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'cuenta' => 'La factura no admite una nueva gestión de retención.',
            ]);
        }
        $monto = $retencion->calcular((int) $datos['factura_id']);

        return response()->json([
            'monto' => PagosNoIdentificadosService::decimal($monto),
            'saldo' => number_format((float) $cuenta->saldo, 2, '.', ''),
        ]);
    }

    public function gestionRetencion( Request $request){

        $archivoRetencion = null;
        $guardado = false;
        try {

                        $request->validate([
                            'codAplicPago'        => 'required|integer',
                            'idFacturaRetencion'  => 'required|integer',
                            'comentario_retencion'=> 'required|string|max:500',
                            'selectTiporetencion' => 'required|in:1,2',
                            'montoRetencion'      => 'required_if:selectTiporetencion,2',
                            'numero_retencion'    => 'nullable|string|max:100',
                            'doc_retencion'       => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
                            'fecha_comprobante_retencion' => 'required_if:selectTiporetencion,2|nullable|date_format:Y-m-d',
                        ]);

                        $fechaPosteoRetencion = now();

                        $resultado = DB::transaction(function () use ($request, $fechaPosteoRetencion, &$archivoRetencion) {
                        $cuenta = DB::table('aplicacion_pagos')->where('id', (int) $request->codAplicPago)
                            ->where('factura_id', (int) $request->idFacturaRetencion)
                            ->where('estado', 1)->where('estado_cerrado', '<>', 2)
                            ->lockForUpdate()->first();
                        if (!$cuenta || (int) $cuenta->retencion_aplicada !== 0) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'retencion' => 'La factura ya no admite esta gestión de retención.',
                            ]);
                        }
                        $retencionAplica = (int) $request->selectTiporetencion === 2;
                        $monto = 0;
                        if ($retencionAplica) {
                            $monto = app(RetencionFactura::class)->calcular((int) $cuenta->factura_id, true);
                            if ($monto <= 0) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'retencion' => 'La factura no tiene impuesto pendiente para retener.',
                                ]);
                            }
                            $mostrado = PagosNoIdentificadosService::centavos((string) $request->montoRetencion);
                            if ($mostrado !== $monto) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'retencion' => 'El monto de retención cambió. Cierre el formulario y revíselo nuevamente.',
                                ]);
                            }
                            $saldo = (int) round((float) $cuenta->saldo * 100);
                            if ($monto > $saldo) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'retencion' => 'La retención calculada supera el saldo pendiente en L '
                                        . PagosNoIdentificadosService::decimal($monto - $saldo) . '. Solicite revisión.',
                                ]);
                            }
                        }
                        $cambios = [
                            'estado_retencion_isv' => (int) $request->selectTiporetencion,
                            'comentario_retencion' => (string) $request->comentario_retencion,
                            'ultimo_usr_actualizo' => Auth::id(),
                            'retencion_aplicada' => 1,
                            'fecha_comprobante_retencion' => $retencionAplica ? $request->fecha_comprobante_retencion : null,
                            'fecha_registro_retencion' => $fechaPosteoRetencion,
                            'updated_at' => $fechaPosteoRetencion,
                        ];
                        if ($retencionAplica) {
                            $cambios['saldo'] = PagosNoIdentificadosService::decimal($saldo - $monto);
                            $cambios['retencion_isv_factura'] = PagosNoIdentificadosService::decimal($monto);
                        }
                        DB::table('aplicacion_pagos')->where('id', $cuenta->id)->update($cambios);

                        $file = $request->file('doc_retencion');
                        if ($file !== null) {
                            $folderPath = public_path('documentos_retenciones_cxc');
                            if (!File::exists($folderPath)) {
                                File::makeDirectory($folderPath, 0755, true);
                            }

                            $fileName = 'retencion_'.(string) \Illuminate\Support\Str::uuid().'.'.$file->getClientOriginalExtension();
                            $file->move($folderPath, $fileName);
                            $archivoRetencion = '/documentos_retenciones_cxc/'.$fileName;
                        }

                        $updateAplicacionPago = [
                            'updated_at' => now(),
                        ];

                        if (Schema::hasColumn('aplicacion_pagos', 'numero_retencion')) {
                            $updateAplicacionPago['numero_retencion'] = $request->numero_retencion;
                        }

                        if (Schema::hasColumn('aplicacion_pagos', 'archivo_retencion')) {
                            $updateAplicacionPago['archivo_retencion'] = $archivoRetencion;
                        }

                        DB::table('aplicacion_pagos')
                            ->where('id', $request->codAplicPago)
                            ->update($updateAplicacionPago);

                        // Si la retención aplicada deja saldo en 0, cerrar y comisionar
                        // en el período en que fue posteada.
                        $apPostRetencion = DB::table('aplicacion_pagos')
                            ->where('id', (int) $request->codAplicPago)
                            ->select('factura_id', 'saldo', 'estado_cerrado')
                            ->first();

                        $saldoPost = (float) ($apPostRetencion->saldo ?? 0);
                        $cierraPorRetencion = false;
                        $fechaPagoComision = null;
                        $fuenteFechaComision = null;

                        if ($retencionAplica && $apPostRetencion && $saldoPost <= 0.0001) {
                            $cierraPorRetencion = true;
                            DB::table('aplicacion_pagos')
                                ->where('id', (int) $request->codAplicPago)
                                ->update(['saldo' => 0, 'updated_at' => now()]);

                            if ((int) ($apPostRetencion->estado_cerrado ?? 0) !== 2) {
                                DB::table('aplicacion_pagos')
                                    ->where('id', (int) $request->codAplicPago)
                                    ->update([
                                        'estado_cerrado'       => 2,
                                        'usr_cerro'            => Auth::id(),
                                        'fecha_cierre_factura' => $fechaPosteoRetencion,
                                        'comentario'           => 'CIERRE AUTOMATICO POR RETENCION',
                                        'ultimo_usr_actualizo' => Auth::id(),
                                        'updated_at'           => $fechaPosteoRetencion,
                                    ]);
                            }

                            $fechaComision = app(FechaEfectivaComision::class);
                            $periodoPrevisto = $fechaComision->resolver($fechaPosteoRetencion);
                            $periodoAsignado = $periodoPrevisto['asignado']->toDateString();
                            DB::table('comision_periodo')->insertOrIgnore([
                                'periodo' => $periodoAsignado, 'estado' => 0,
                                'created_at' => $fechaPosteoRetencion, 'updated_at' => $fechaPosteoRetencion,
                            ]);
                            $periodoBloqueado = DB::table('comision_periodo')->where('periodo', $periodoAsignado)
                                ->lockForUpdate()->first();
                            if (!$periodoBloqueado || (int) $periodoBloqueado->estado === 1) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'retencion' => 'El período de comisión acaba de conciliarse. Revise e intente nuevamente.',
                                ]);
                            }
                            $periodoComision = $fechaComision->marcarCierre(
                                (int) $request->codAplicPago,
                                FechaEfectivaComision::ORIGEN_RETENCION_GOBIERNO,
                                $fechaPosteoRetencion
                            );
                            $fechaPagoComision = $periodoComision['efectiva']->toDateString();
                            $fechaMoraComision = $periodoComision['evento']->toDateString();
                            $fuenteFechaComision = 'fecha_posteo_retencion';

                            $generador = app(GeneradorFacturasComision::class);
                            $arrayfacturas_comision = $generador->generar(
                                (int) $request->idFacturaRetencion,
                                (int) $request->codAplicPago,
                                $fechaPagoComision
                            );

                            if (!empty($arrayfacturas_comision)) {
                                $arrayfacturas_comision = app(AplicadorRetencionesMora::class)
                                    ->aplicar($arrayfacturas_comision, (int) $request->idFacturaRetencion, $fechaMoraComision);
                                $procesador = app(ProcesadorComisiones::class);
                                foreach ($arrayfacturas_comision as $factura) {
                                    $procesador->procesar($factura);
                                }
                            }
                        }

                        $this->resolverSeguimientoRetencionFutura(
                            (int) $request->idFacturaRetencion,
                            (int) $request->codAplicPago,
                            ((int) $request->selectTiporetencion === 2)
                                ? self::RETENCION_FUTURA_APLICADA
                                : self::RETENCION_FUTURA_DESCARTADA,
                            (string) $request->comentario_retencion,
                            $request->numero_retencion,
                            $archivoRetencion
                        );

                        return [
                            "icon" => "success",
                            "text" => "Retención gestionada correctamente.",
                            "title"=>"Exito!",
                            "trazabilidad" => [
                                "cierra_por_retencion" => $cierraPorRetencion,
                                "fecha_comision_usada" => $fechaPagoComision,
                                "fecha_evento_comision" => $fechaPosteoRetencion->toDateString(),
                                "fuente_fecha_comision" => $fuenteFechaComision,
                            ]
                        ];
                        });
                        $guardado = true;
                        return response()->json($resultado, 200);

            }catch (QueryException $e) {
            return response()->json([
                "icon" => "error",
                "text" => "Ha ocurrido un error: ".$e,
                "title"=>"Error!",
                "error" => $e
            ],402);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                "icon"  => "warning",
                "title" => "Datos incompletos",
                "text"  => collect($e->errors())->flatten()->first() ?? 'Revise los datos de retención.'
            ], 422);
        } finally {
            if (!$guardado && $archivoRetencion !== null) {
                if (!File::delete(public_path(ltrim($archivoRetencion, '/')))) {
                    \Log::warning('No se pudo eliminar el archivo de una retención no guardada.', ['archivo' => $archivoRetencion]);
                }
            }
        }

    }

   ///////////////////////////////GESTIONES DE notas nde credito

    public function gestionNC(Request $request, GestorCreditoNota $gestor)
    {
        $comprobante = null;
        try {
            $request->validate([
                'selectNotaCredito' => 'required|integer',
                'destinoCredito' => 'required|in:saldos,reembolso,mixto',
                'bancoReembolso' => 'nullable|integer',
                'metodoReembolso' => 'nullable|integer',
                'fechaReembolso' => 'nullable|date',
                'referenciaReembolso' => 'nullable|string|max:100',
                'comprobanteReembolso' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
                'comentarioRebaja' => 'nullable|string|max:500',
            ]);

            $credito = DB::table('nota_credito_creditos as cc')
                ->join('nota_credito as nc', 'nc.id', '=', 'cc.nota_credito_id')
                ->where('cc.nota_credito_id', (int) $request->selectNotaCredito)
                ->where('nc.estado_nota_id', 1)
                ->whereIn('cc.estado', ['disponible', 'parcial'])
                ->where('cc.saldo_disponible', '>', 0.005)
                ->select('cc.*')
                ->first();

            if (!$credito) {
                return response()->json([
                    'icon' => 'warning',
                    'title' => 'Nota no disponible',
                    'text' => 'La nota de crédito ya fue aplicada o reembolsada automáticamente y no puede volver a utilizarse.',
                ], 422);
            }
            $saldoPendiente = $credito
                ? (float) DB::table('aplicacion_pagos')
                    ->where('cliente_id', $credito->cliente_id)
                    ->where('estado', 1)
                    ->where('estado_cerrado', '<>', 2)
                    ->where('saldo', '>', 0.005)
                    ->sum('saldo')
                : 0;
            $requiereReembolso = $request->destinoCredito === 'reembolso'
                || ($request->destinoCredito === 'mixto'
                    && (float) ($credito->saldo_disponible ?? 0) > $saldoPendiente + 0.005);

            if ($requiereReembolso) {
                $request->validate([
                    'bancoReembolso' => 'required|integer',
                    'metodoReembolso' => 'required|integer',
                    'fechaReembolso' => 'required|date',
                ]);
            }

            if ($request->hasFile('comprobanteReembolso')) {
                $folderPath = public_path('documentos_reembolsos_notas_credito');
                if (!File::exists($folderPath)) {
                    File::makeDirectory($folderPath, 0755, true);
                }
                $file = $request->file('comprobanteReembolso');
                $fileName = 'reembolso_nc_' . time() . '_' . $request->selectNotaCredito . '.' . $file->getClientOriginalExtension();
                $file->move($folderPath, $fileName);
                $comprobante = '/documentos_reembolsos_notas_credito/' . $fileName;
            }

            $resultado = $gestor->procesar(
                (int) $request->selectNotaCredito,
                (string) $request->destinoCredito,
                [
                    'banco_id' => $request->bancoReembolso,
                    'tipo_pago_cobro_id' => $request->metodoReembolso,
                    'fecha' => $request->fechaReembolso,
                    'referencia' => $request->referenciaReembolso,
                    'comprobante' => $comprobante,
                    'comentario' => $request->comentarioRebaja,
                ],
                (int) Auth::id()
            );

            return response()->json([
                'icon' => 'success',
                'title' => 'Nota gestionada',
                'text' => 'La nota de crédito fue distribuida automáticamente.',
                'resultado' => $resultado,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'icon' => 'warning',
                'title' => 'Datos incompletos',
                'text' => collect($e->errors())->flatten()->first(),
            ], 422);
        } catch (\Throwable $e) {
            if ($comprobante && File::exists(public_path($comprobante))) {
                File::delete(public_path($comprobante));
            }
            return response()->json([
                'icon' => 'error',
                'title' => 'No se pudo gestionar la nota',
                'text' => $e->getMessage(),
            ], 422);
        }
    }



   ///////////////////////////////GESTIONES DE notas nde debito

    public function gestionND( Request $request){

       // dd($request);

        try {


                        $cuentas2 = DB::select("

                        CALL sp_aplicacion_pagos(
                            '6',
                            '".$request->selectNotaDebito."',
                            '".Auth::user()->id."',
                            '".$request->idFacturaND."',
                            '".$request->comentarioSuma."',
                            '".$request->codAplicPagond."',
                            '".$request->selectAplicadond."',
                            '".$request->totalNotaDebito."',
                            @estado, @msjResultado);");


                        //dd($cuentas2[0]->estado);

                        if ($cuentas2[0]->estado == -1) {
                            return response()->json([
                                "text" => "Ha ocurrido un error.",
                                "icon" => "error",
                                "title"=>"Error!"
                            ],402);
                        }

            }catch (QueryException $e) {
            return response()->json([
                "icon" => "error",
                "text" => "Ha ocurrido un error: ".$e,
                "title"=>"Error!",
                "error" => $e
            ],402);
        }

    }


    ///////////////////////////////GESTIONES DE OTRO MOVIMIENTO

    public function guardarOtroMov(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'codAplicPagoom' => ['required', 'integer', 'min:1'],
            'idFacturaom' => ['required', 'integer', 'min:1'],
            'selecttipoMovimiento' => ['required', 'integer', 'in:1,2'],
            'montoTM' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'motivoMovimiento' => ['required', 'string', 'max:500'],
        ], [
            'selecttipoMovimiento.in' => 'El tipo de movimiento seleccionado no es válido.',
            'montoTM.gt' => 'El monto debe ser mayor que cero.',
            'montoTM.regex' => 'El monto admite un máximo de dos decimales.',
            'motivoMovimiento.required' => 'El comentario del movimiento es obligatorio.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'icon' => 'warning',
                'title' => 'Datos inválidos',
                'text' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $aplicacionId = (int) $request->codAplicPagoom;
        $facturaId = (int) $request->idFacturaom;
        $tipoMovimiento = (int) $request->selecttipoMovimiento;
        $monto = round((float) $request->montoTM, 2);
        $comentario = trim((string) $request->motivoMovimiento);
        $usuarioId = (int) Auth::id();

        try {
            $resultado = DB::transaction(function () use (
                $aplicacionId,
                $facturaId,
                $tipoMovimiento,
                $monto,
                $comentario,
                $usuarioId
            ) {
                $aplicacion = DB::table('aplicacion_pagos')
                    ->where('id', $aplicacionId)
                    ->lockForUpdate()
                    ->first();

                if (!$aplicacion
                    || (int) $aplicacion->estado !== 1
                    || (int) $aplicacion->factura_id !== $facturaId) {
                    throw new \DomainException('La aplicación de pago no corresponde a la factura seleccionada.');
                }

                if ((int) $aplicacion->estado_cerrado === 2) {
                    throw new \DomainException('La factura ya se encuentra cerrada.');
                }

                $saldoActual = round((float) $aplicacion->saldo, 2);
                if ($tipoMovimiento === 2 && $monto > $saldoActual + 0.0001) {
                    throw new \DomainException('No se puede deducir un monto mayor al saldo actual.');
                }

                $nuevoSaldo = $tipoMovimiento === 1
                    ? round($saldoActual + $monto, 2)
                    : round($saldoActual - $monto, 2);
                $debeCerrar = abs($nuevoSaldo) <= 0.0001;
                if ($debeCerrar) {
                    $nuevoSaldo = 0.0;
                }

                $otrosMovimientos = new Modelotros_movimientos;
                $otrosMovimientos->aplicacion_pagos_id = $aplicacionId;
                $otrosMovimientos->factura_id = $facturaId;
                $otrosMovimientos->monto = $monto;
                $otrosMovimientos->comentario = $comentario;
                $otrosMovimientos->usr_registro = $usuarioId;
                $otrosMovimientos->estado = 1;
                $otrosMovimientos->tipo_movimiento = $tipoMovimiento;
                $otrosMovimientos->save();

                $fechaGestion = now();
                $actualizacion = [
                    'saldo' => $nuevoSaldo,
                    'ultimo_usr_actualizo' => $usuarioId,
                    'updated_at' => $fechaGestion,
                ];

                if ($tipoMovimiento === 1) {
                    $actualizacion['movimiento_suma'] = round(
                        (float) $aplicacion->movimiento_suma + $monto,
                        2
                    );
                } else {
                    $actualizacion['movimiento_resta'] = round(
                        (float) $aplicacion->movimiento_resta + $monto,
                        2
                    );
                }

                if ($debeCerrar) {
                    $actualizacion['estado_cerrado'] = 2;
                    $actualizacion['usr_cerro'] = $usuarioId;
                    $actualizacion['fecha_cierre_factura'] = $fechaGestion;
                    $actualizacion['comentario'] = 'CIERRE POR OTRO MOVIMIENTO: ' . $comentario;
                }

                DB::table('aplicacion_pagos')
                    ->where('id', $aplicacionId)
                    ->update($actualizacion);

                if ($debeCerrar) {
                    $fechaCierre = $fechaGestion->toDateString();
                    $comisiones = app(GeneradorFacturasComision::class)->generar(
                        $facturaId,
                        $aplicacionId,
                        $fechaCierre
                    );

                    if (!empty($comisiones)) {
                        $comisiones = app(AplicadorRetencionesMora::class)
                            ->aplicar($comisiones, $facturaId, $fechaCierre);
                        $procesador = app(ProcesadorComisiones::class);
                        foreach ($comisiones as $comision) {
                            $procesador->procesar($comision);
                        }
                    }
                }

                return [
                    'cerrada' => $debeCerrar,
                    'saldo' => $nuevoSaldo,
                ];
            });

            return response()->json([
                'icon' => 'success',
                'title' => '¡Éxito!',
                'text' => $resultado['cerrada']
                    ? 'El movimiento fue registrado y la factura quedó cerrada.'
                    : 'El movimiento fue registrado correctamente.',
                'cerrada' => $resultado['cerrada'],
                'saldo' => $resultado['saldo'],
            ]);
        } catch (\DomainException $e) {
            return response()->json([
                'icon' => 'warning',
                'title' => 'No se pudo registrar',
                'text' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'icon' => 'error',
                'title' => 'Error',
                'text' => 'No se pudo registrar el movimiento. No se aplicó ningún cambio.',
            ], 500);
        }
    }

    ///////////////////////////////GESTIONES DE creditos y abonos

    private function obtenerCategoriaPrecioMasBaja(int $clienteCategoriaEscalaId): ?int
    {
        if ($clienteCategoriaEscalaId <= 0) {
            return null;
        }

        $categoriaId = DB::table('categoria_precios')
            ->where('cliente_categoria_escala_id', $clienteCategoriaEscalaId)
            ->where('estado_id', 1)
            ->orderByRaw('CASE WHEN porc_precio_a IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('porc_precio_a', 'asc')
            ->orderBy('id', 'asc')
            ->value('id');

        return $categoriaId ? (int) $categoriaId : null;
    }

    /**
     * Previsualiza qué roles recibirían comisión si este pago cierra la factura.
     * No modifica ningún dato — solo lectura.
     */
    public function previewComisionesFactura(Request $request)
    {
        $facturaId        = (int) $request->input('factura_id');
        $montoAbono       = (float) $request->input('monto_abono', 0);
        $aplicacionPagoId = (int) $request->input('aplicacion_pagos_id');

        $respBase = [
            'cerrara'             => false,
            'ya_comisionada'      => false,
            'targets'             => [],
            'sr_forzado'          => false,
            'sr_tipo_factura'     => null,
            'sr_categoria_baja'   => null,
            'sr_productos'        => [],
            'sr_porcentajes'      => [],
        ];

        // Si la factura ya tiene comisiones activas, no habrá nuevas comisiones.
        // Si solo tiene comisiones inactivas (revertidas), sí puede recalcular.
        if (DB::table('facturas_comision')->where('factura_id', $facturaId)->where('estado_id', 1)->exists()) {
            $respBase['ya_comisionada'] = true;
            return response()->json($respBase);
        }

        // Verificar si el monto abonado cierra la factura (saldo queda en 0)
        $saldo = (float) DB::table('aplicacion_pagos')->where('id', $aplicacionPagoId)->value('saldo');
        if ($saldo <= 0 || $montoAbono < $saldo) {
            return response()->json($respBase);
        }

        // Obtener facturador, vendedor y gestor de entrega (si existe) con sus roles
        $fila = DB::selectOne(
            "SELECT f.users_id AS facturador_id,
                    uf.rol_id   AS facturador_rol,
                    uf.name     AS facturador_nombre,
                    f.vendedor  AS vendedor_id,
                    uv.rol_id   AS vendedor_rol,
                    uv.name     AS vendedor_nombre,
                    f.gestor_entrega AS gestor_id,
                    ug.rol_id   AS gestor_rol,
                    ug.name     AS gestor_nombre,
                    tf.codigo   AS tipo_factura_codigo,
                    tf.nombre   AS tipo_factura_nombre,
                    cl.cliente_categoria_escala_id,
                    f.tipo_pago_id,
                    DATE(f.fecha_vencimiento) as fecha_vencimiento
             FROM factura f
             INNER JOIN users uf ON uf.id = f.users_id
             INNER JOIN users uv ON uv.id = f.vendedor
             LEFT JOIN users ug ON ug.id = f.gestor_entrega
             LEFT JOIN tipo_factura tf ON tf.id = f.tipo_factura_id
             LEFT JOIN cliente cl ON cl.id = f.cliente_id
             WHERE f.id = ?",
            [$facturaId]
        );

        if (!$fila) {
            return response()->json($respBase);
        }

        $tipoFacturaCodigo = (string) ($fila->tipo_factura_codigo ?? '');
        $clienteCategoriaEscalaId = (int) ($fila->cliente_categoria_escala_id ?? 0);
        $esFacturaSr = in_array($tipoFacturaCodigo, [
            'sin_restriccion_gobierno',
            'sin_restriccion_precio',
        ], true);

        $categoriaBajaId = null;
        $categoriaBaja = null;
        if ($esFacturaSr) {
            $categoriaBajaId = $this->obtenerCategoriaPrecioMasBaja((int) ($fila->cliente_categoria_escala_id ?? 0));
            if ($categoriaBajaId) {
                $cat = DB::table('categoria_precios')
                    ->where('id', $categoriaBajaId)
                    ->select('id', 'nombre', 'porc_precio_a')
                    ->first();
                if ($cat) {
                    $categoriaBaja = [
                        'id' => (int) $cat->id,
                        'nombre' => (string) $cat->nombre,
                        'porc_precio_a' => $cat->porc_precio_a !== null ? (float) $cat->porc_precio_a : null,
                    ];
                }
            }
        }

        $roles          = DB::table('rol')->pluck('nombre', 'id');
        // Roles desactivados en el panel de control — mismo filtro que el generador.
        // Los roles que NO aparecen en comision_rol_config se asumen habilitados.
        $rolesDesactivados = DB::table('comision_rol_config')
            ->where('calcular', 0)
            ->pluck('rol_id')
            ->flip()
            ->all();

        $targets = [];

        // Capacidad 1 — Facturador con rol fijo ROL_FACTURADOR_ID (3 = Televendedor)
        $rolFijo = GeneradorFacturasComision::ROL_FACTURADOR_ID;
        if (!isset($rolesDesactivados[$rolFijo])) {
            $targets[] = [
                'capacidad'    => 'Facturador',
                'tipo'         => 1,
                'empleado'     => $fila->facturador_nombre,
                'rol_id'       => $rolFijo,
                'rol_nombre'   => $roles[$rolFijo] ?? 'Desconocido',
                'tiene_escala' => false,
                'porcentaje_comision' => null,
            ];
        }

        // Capacidad 2 — Facturador en su rol real (si difiere del fijo)
        // Se omite si:
        //   a) Su rol real coincide con ROL_FACTURADOR_ID (ya cubierto por entrada 1).
        //   b) Su rol real coincide con ROL_VENDEDOR_ID: la entrada 3 (VENDEDOR) ya
        //      cubre ese rol. No importa si son personas distintas — un rol solo
        //      recibe comisión una vez por factura.
        $facturadorRol = (int) $fila->facturador_rol;

        if ($facturadorRol !== $rolFijo && $facturadorRol !== GeneradorFacturasComision::ROL_VENDEDOR_ID) {
            if (!isset($rolesDesactivados[$facturadorRol])) {
                $targets[] = [
                    'capacidad'    => 'Rol Real',
                    'tipo'         => 2,
                    'empleado'     => $fila->facturador_nombre,
                    'rol_id'       => $facturadorRol,
                    'rol_nombre'   => $roles[$facturadorRol] ?? 'Desconocido',
                    'tiene_escala' => false,
                    'porcentaje_comision' => null,
                ];
            }
        }

        // Capacidad 3 — Vendedor con rol fijo ROL_VENDEDOR_ID (2 = Asesor Comercial)
        $rolVendedor = GeneradorFacturasComision::ROL_VENDEDOR_ID;
        if (!isset($rolesDesactivados[$rolVendedor])) {
            $targets[] = [
                'capacidad'    => 'Vendedor',
                'tipo'         => 3,
                'empleado'     => $fila->vendedor_nombre,
                'rol_id'       => $rolVendedor,
                'rol_nombre'   => $roles[$rolVendedor] ?? 'Desconocido',
                'tiene_escala' => false,
                'porcentaje_comision' => null,
            ];
        }

        // Capacidad 4 — Gestor de entrega con rol fijo ROL_GESTOR_ENTREGA_ID (16)
        $gestorId = (int) ($fila->gestor_id ?? 0);
        $rolGestor = GeneradorFacturasComision::ROL_GESTOR_ENTREGA_ID;
        if ($gestorId > 0 && !isset($rolesDesactivados[$rolGestor])) {
            $targets[] = [
                'capacidad'    => 'Gestor de Entrega',
                'tipo'         => 4,
                'empleado'     => $fila->gestor_nombre ?? 'Sin nombre',
                'rol_id'       => $rolGestor,
                'rol_nombre'   => $roles[$rolGestor] ?? 'Desconocido',
                'tiene_escala' => false,
                'porcentaje_comision' => null,
            ];
        }

        $categoriasProductoFactura = DB::table('venta_has_producto as vp')
            ->join('precios_producto_carga as ppc', 'ppc.id', '=', 'vp.precios_producto_carga_id')
            ->where('vp.factura_id', $facturaId)
            ->pluck('ppc.categoria_precios_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        // Regla SR: usar categoría más baja SOLO para productos cuyo precio vendido
        // está por DEBAJO del precio_a de esa categoría. Si está igual o por encima,
        // el producto comisiona por su categoría real.
        $srPenalizaAlgunProducto = false;
        if ($esFacturaSr && $categoriaBajaId) {
            $productosConPrecio = DB::table('venta_has_producto as vp')
                ->join('precios_producto_carga as ppc', 'ppc.id', '=', 'vp.precios_producto_carga_id')
                ->where('vp.factura_id', $facturaId)
                ->selectRaw('vp.producto_id, ppc.categoria_precios_id,
                              COALESCE(NULLIF(vp.precioSeleccionado,0), vp.precio_unidad) as precio_vendido')
                ->get();

            $precioRefBajaCat = DB::table('precios_producto_carga')
                ->where('categoria_precios_id', $categoriaBajaId)
                ->whereIn('producto_id', $productosConPrecio->pluck('producto_id')->all())
                ->get(['producto_id', 'precio_a'])
                ->keyBy('producto_id');

            $categoriasEfectivas = [];
            foreach ($productosConPrecio as $prod) {
                $ref = $precioRefBajaCat->get((int) $prod->producto_id);
                $precioVendido = (float) $prod->precio_vendido;
                if ($ref !== null && $precioVendido < (float) $ref->precio_a) {
                    // Vendió por debajo del precio mínimo → penalizar con categoría más baja
                    $categoriasEfectivas[] = $categoriaBajaId;
                    $srPenalizaAlgunProducto = true;
                } else {
                    // Vendió igual o por encima → usa su categoría real
                    $categoriasEfectivas[] = (int) $prod->categoria_precios_id;
                }
            }
            $categoriasProductoFactura = array_values(array_unique($categoriasEfectivas));
        }

        foreach ($targets as &$t) {
            $qEscala = DB::table('comision_escala')
                ->where('estado_id', 1)
                ->where('rol_id', (int) $t['rol_id'])
                ->where('cliente_categoria_escala_id', $clienteCategoriaEscalaId);

            if (!empty($categoriasProductoFactura)) {
                $qEscala->whereIn('categoria_precios_id', $categoriasProductoFactura);
            }

            $escalas = $qEscala
                ->orderBy('categoria_precios_id')
                ->orderBy('id', 'desc')
                ->get(['categoria_precios_id', 'porcentaje_comision']);

            $t['tiene_escala'] = $escalas->isNotEmpty();
            $t['porcentaje_comision'] = $escalas->isNotEmpty()
                ? (float) $escalas->first()->porcentaje_comision
                : null;
        }
        unset($t);

        // Filtrar: solo roles con escala activa configurada (los desactivados ya fueron excluidos arriba)
        $targets = array_values(array_filter($targets, function ($t) {
            return $t['tiene_escala'] === true;
        }));

        $productosSr = [];
        if ($esFacturaSr) {
            $productos = DB::table('venta_has_producto as vp')
                ->leftJoin('producto as p', 'p.id', '=', 'vp.producto_id')
                ->leftJoin('precios_producto_carga as ppc', 'ppc.id', '=', 'vp.precios_producto_carga_id')
                ->leftJoin('categoria_precios as cp', 'cp.id', '=', 'ppc.categoria_precios_id')
                ->where('vp.factura_id', $facturaId)
                ->selectRaw('p.nombre as producto, cp.id as categoria_usada_id, cp.nombre as categoria_usada, vp.cantidad, vp.precio_unidad, vp.precioSeleccionado, COALESCE(NULLIF(vp.precioSeleccionado, 0), vp.precio_unidad) as precio_para_comision')
                ->get();

            foreach ($productos as $prod) {
                $productosSr[] = [
                    'producto' => (string) ($prod->producto ?? 'Producto sin nombre'),
                    'categoria_usada_id' => $prod->categoria_usada_id ? (int) $prod->categoria_usada_id : null,
                    'categoria_usada' => (string) ($prod->categoria_usada ?? 'Sin categoría'),
                    'cantidad' => (float) ($prod->cantidad ?? 0),
                    'precio_unidad' => (float) ($prod->precio_unidad ?? 0),
                    'precio_seleccionado' => (float) ($prod->precioSeleccionado ?? 0),
                    'precio_para_comision' => (float) ($prod->precio_para_comision ?? $prod->precio_unidad ?? 0),
                ];
            }
        }

        $porcentajesSr = array_map(function ($t) {
            return [
                'capacidad' => (string) $t['capacidad'],
                'rol_id' => (int) $t['rol_id'],
                'rol_nombre' => (string) $t['rol_nombre'],
                'porcentaje_comision' => $t['porcentaje_comision'] !== null ? (float) $t['porcentaje_comision'] : null,
            ];
        }, $targets);

        // ── Retención por mora crédito ─────────────────────────────────────
        $moraRetencion = null;
        if ((int) ($fila->tipo_pago_id ?? 0) === 2 && !empty($fila->fecha_vencimiento)) {
            $fechaPagoInput = trim((string) $request->input('fecha_pago', ''));
            $fechaReferencia = ($fechaPagoInput !== '')
                ? Carbon::parse($fechaPagoInput)->startOfDay()
                : Carbon::now()->startOfDay();

            $fechaVenc  = Carbon::parse($fila->fecha_vencimiento)->startOfDay();
            $diasTransc = (int) $fechaVenc->diffInDays($fechaReferencia, false);

            if ($diasTransc > 0 && !empty($targets)) {
                $rolIdsTargets = array_unique(array_column($targets, 'rol_id'));
                $configs = DB::table('dias_gracia_comision')
                    ->whereIn('rol_id', $rolIdsTargets)
                    ->where('tipo_factura', 'credito')
                    ->where('dias_gracia', '>', 0)
                    ->get()
                    ->keyBy('rol_id');

                $moraDetalles = [];
                foreach ($targets as $t) {
                    $config = $configs->get($t['rol_id']);
                    if (!$config) {
                        continue;
                    }
                    $diasGracia = (int) $config->dias_gracia;
                    if ($diasTransc <= $diasGracia) {
                        continue;
                    }
                    $pct      = (float) $config->porcentaje_retencion;
                    $periodos = (int) ceil(($diasTransc - $diasGracia) / $diasGracia);
                    $moraDetalles[] = [
                        'rol_id'                     => (int) $t['rol_id'],
                        'rol_nombre'                 => (string) $t['rol_nombre'],
                        'capacidad'                  => (string) $t['capacidad'],
                        'dias_gracia'                => $diasGracia,
                        'dias_transcurridos'         => $diasTransc,
                        'periodos_vencidos'          => $periodos,
                        'porcentaje_por_periodo'     => $pct,
                        'porcentaje_total_retencion' => min(100, round($periodos * $pct, 4)),
                    ];
                }

                if (!empty($moraDetalles)) {
                    $moraRetencion = [
                        'aplica'             => true,
                        'dias_transcurridos' => $diasTransc,
                        'fecha_vencimiento'  => (string) $fila->fecha_vencimiento,
                        'detalles'           => $moraDetalles,
                    ];
                }
            }
        }
        // ──────────────────────────────────────────────────────────────────

        return response()->json([
            'cerrara'        => true,
            'ya_comisionada' => false,
            'sin_config'     => count($targets) === 0,
            'targets'        => $targets,
            'sr_forzado'     => $esFacturaSr,
            'sr_penaliza'    => $srPenalizaAlgunProducto,
            'sr_tipo_factura' => $esFacturaSr
                ? [
                    'codigo' => $tipoFacturaCodigo,
                    'nombre' => (string) ($fila->tipo_factura_nombre ?? ''),
                ]
                : null,
            'sr_categoria_baja' => $categoriaBaja,
            'sr_productos'      => $productosSr,
            'sr_porcentajes'    => $porcentajesSr,
            'mora_retencion'    => $moraRetencion,
        ]);
    }

    public function guardarCreditos( Request $request){

        //dd($request);

       try {
            $cm = "'";
            $name = '';
            $path = '';
          $comentarioAbono = str_replace("'", "''", (string) $request->comentarioAbono);




            $montoSolicitado = (string) $request->input('montoAbono', '');
            if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $montoSolicitado)) {
                return response()->json([
                    'icon' => 'warning',
                    'text' => 'Ingrese un monto válido con máximo dos decimales.',
                    'title' => 'Advertencia!',
                ], 422);
            }
            $montoAplicarCentavos = ComisionDepositoPromerica::centavos($montoSolicitado);
            if ($montoAplicarCentavos <= 0) {
                return response()->json([
                    'icon' => 'warning',
                    'text' => 'El monto a aplicar debe ser mayor que cero.',
                    'title' => 'Advertencia!',
                ], 422);
            }
            $banco = DB::table('banco')->where('id', (int) $request->selectBanco)->first();
            $metodoPago = (int) $request->selectMetodoPago;
            if (!$banco && $metodoPago !== 1) {
                return response()->json([
                    'icon' => 'warning',
                    'text' => 'Seleccione una cuenta bancaria válida.',
                    'title' => 'Advertencia!',
                ], 422);
            }
            $desglose = ComisionDepositoPromerica::desgloseMontoAplicadoCentavos(
                $montoAplicarCentavos,
                $banco !== null && ComisionDepositoPromerica::esPromerica($banco->nombre)
            );
            $montoAplicado = ComisionDepositoPromerica::decimal($desglose['monto_aplicado']);
            $saldoActual = DB::table('aplicacion_pagos')
                ->where('id', (int) $request->codAplicPagoAbono)
                ->where('factura_id', (int) $request->idFacturaAbono)
                ->value('saldo');

            if ($saldoActual === null
                || $desglose['monto_aplicado'] > ComisionDepositoPromerica::centavos((string) $saldoActual)) {
                return response()->json([
                    'icon' => 'warning',
                    'text' => 'El monto aplicado no puede ser mayor al saldo actual.',
                    'title' => 'Advertencia!',
                ],400);
            }

                        $file = $request->file('doc_pago');
                        if($file != NULL){

                            $name = 'doc_'. time()."-". '.' . $file->getClientOriginalExtension();
                            $path = public_path() . '/documentos_aplicacion_pagos';
                            $file->move($path, $name);
                        }else{
                            $name = '';
                        }

                       $abonos = new Modelabonos_creditos;
                        $abonos->aplicacion_pagos_id = $request->codAplicPagoAbono;
                        $abonos->factura_id = $request->idFacturaAbono;
                        $abonos->banco_id = $request->selectBanco;
                        $abonos->estado_abono= 1;
                        $abonos->id_tipo_pago_cobro= $request->selectMetodoPago;
                        $abonos->monto_abonado = $montoAplicado;
                        $abonos->monto_recibido = ComisionDepositoPromerica::decimal($desglose['monto_recibido']);
                        $abonos->comision_cobrada = ComisionDepositoPromerica::decimal($desglose['comision_cobrada']);
                        $abonos->usr_registro = Auth::user()->id;
                        $abonos->comentario = $request->comentarioAbono;
                        $abonos->url_documento = $path;
                        $abonos->fecha_pago = $request->fecha_pago;
                        $abonos->numero_recibo = $request->numero_recibo;

                        // Registro de desvío de período por conciliación
                        if ($request->filled('periodo_comision_original')) {
                            $abonos->periodo_comision_original = $request->periodo_comision_original;
                            $abonos->periodo_comision_asignado = $request->periodo_comision_asignado ?: null;
                            $abonos->desvio_confirmado_por     = Auth::id();
                        }

                       $abonos->save();

                       $cuentas2 = DB::select("

                       CALL sp_aplicacion_pagos(
                           '8',
                           '0',
                           '".Auth::user()->id."',
                           '".$request->idFacturaAbono."',
                           '".$comentarioAbono."',
                           '".$request->codAplicPagoAbono."',
                           '0',
                           '".$montoAplicado."',
                           @estado, @msjResultado);");


                       //dd($cuentas2[0]->estado);

                       $cliente = DB::SELECTONE("select cliente_id from factura where id=".$request->idFacturaAbono);

                       $creditoCli = DB::SELECTONE("select credito_inicial, credito, cliente_categoria_escala_id from cliente where id=".$cliente->cliente_id);

                       if ($creditoCli->credito_inicial !=0) {
                        $creditoActual = (string) ($creditoCli->credito ?? '0');
                        $creditoActualCentavos = $creditoActual !== ''
                            ? ComisionDepositoPromerica::centavos($creditoActual)
                            : 0;
                        $homologoCredito = ComisionDepositoPromerica::decimal(
                            $creditoActualCentavos + $desglose['monto_aplicado']
                        );

                        $clienteCredito =  ModelCliente::find($cliente->cliente_id);
                        $clienteCredito->credito = $homologoCredito;
                        $clienteCredito->save();
                       }


                       if ($cuentas2[0]->estado == -1) {
                           return response()->json([
                               "text" => "Ha ocurrido un error en el procedimiento almacenado.",
                               "icon" => "error",
                               "title"=>"Error!"
                           ],402);
                       }


                       $saldoActual2 = DB::selectone('select saldo from aplicacion_pagos where id = '.$request->codAplicPagoAbono);
                       $saldoDespues = (float) ($saldoActual2->saldo ?? 0);

                       if($saldoDespues <= 0.0001){
                           // Normalizar a 0 exacto para evitar residuos decimales.
                           DB::table('aplicacion_pagos')
                               ->where('id', (int) $request->codAplicPagoAbono)
                               ->update(['saldo' => 0, 'updated_at' => now()]);

                           $cuentas22 = DB::select("

                               CALL sp_aplicacion_pagos(
                                   '9',
                                   '0',
                                   '".Auth::user()->id."',
                                   '0',
                                   'CIERRE AUTOMATICO POR SALDO 0 (ABONO)',
                                   '".$request->codAplicPagoAbono."',
                                   '0',
                                   '0',
                                   @estado,
                                   @msjResultado);");

                           if ($cuentas22[0]->estado == -1) {
                               return response()->json([
                                   "text" => "Ha ocurrido un error al cerrar automaticamente la factura.",
                                   "icon" => "error",
                                   "title"=>"Error!"
                               ],402);
                           }

                           // Blindaje: si por cualquier motivo no cerró en SP, cerrar por fallback.
                           $apPostCierre = DB::table('aplicacion_pagos')
                               ->where('id', (int) $request->codAplicPagoAbono)
                               ->select('estado_cerrado')
                               ->first();

                           if (!$apPostCierre || (int) $apPostCierre->estado_cerrado !== 2) {
                               DB::table('aplicacion_pagos')
                                   ->where('id', (int) $request->codAplicPagoAbono)
                                   ->update([
                                       'estado_cerrado'       => 2,
                                       'usr_cerro'            => Auth::id(),
                                       'fecha_cierre_factura' => now(),
                                       'ultimo_usr_actualizo' => Auth::id(),
                                       'updated_at'           => now(),
                                   ]);
                           }

                                // Registrar comisiones.
                                // Si el mes del pago estaba conciliado, usar el período asignado
                                // (próximo abierto); de lo contrario usar fecha_pago normal.
                                $generador = app(GeneradorFacturasComision::class);
                                if ($request->filled('periodo_comision_asignado')) {
                                    // Usar el primer día del mes asignado como fecha de comisión
                                    $fechaPagoComision = \Carbon\Carbon::parse($request->periodo_comision_asignado)
                                        ->startOfMonth()->toDateString();
                                } else {
                                    $fechaPagoComision = $request->fecha_pago
                                        ? \Carbon\Carbon::parse($request->fecha_pago)->toDateString()
                                        : null;
                                }
                                $arrayfacturas_comision = $generador->generar(
                                    (int) $request->idFacturaAbono,
                                    (int) $request->codAplicPagoAbono,
                                    $fechaPagoComision
                                );

                                if (!empty($arrayfacturas_comision)) {
                                    // Para mora usar siempre la fecha real de pago del abono.
                                    // La fecha asignada de período se conserva solo para mes contable.
                                    $fechaMoraCalculo = $request->fecha_pago
                                        ? \Carbon\Carbon::parse($request->fecha_pago)->toDateString()
                                        : $fechaPagoComision;
                                    $arrayfacturas_comision = app(AplicadorRetencionesMora::class)
                                        ->aplicar($arrayfacturas_comision, (int) $request->idFacturaAbono, $fechaMoraCalculo);
                                    $procesador = app(ProcesadorComisiones::class);
                                    foreach ($arrayfacturas_comision as $factura) {
                                        $procesador->procesar($factura);
                                    }
                                }

                       }

                       if ($request->boolean('requiereRetencionFutura')) {
                           $this->marcarSeguimientoRetencionFutura(
                               (int) $request->idFacturaAbono,
                               (int) $request->codAplicPagoAbono,
                               $request->comentarioAbono
                           );
                       }

                       return response()->json([
                           'icon'  => 'success',
                           'title' => '¡Éxito!',
                           'text'  => 'El pago fue registrado correctamente.',
                           'monto_recibido' => ComisionDepositoPromerica::decimal($desglose['monto_recibido']),
                           'comision_cobrada' => ComisionDepositoPromerica::decimal($desglose['comision_cobrada']),
                           'monto_aplicado' => $montoAplicado,
                       ]);

           }catch (QueryException $e) {

           return response()->json([
               "icon" => "error",
               "text" => "Ha ocurrido un error: ".$e,
               "title"=>"Error!",
               "error" => $e
           ],402);
       }

    }

    public function gestionComision($cliente_categoria_escala_id,$idFacturaAbono ,$codAplicPagoAbono){
        try{
            $arrayfacturas_comision = [];
            $arrayproducto_comision = [];

            $parametros_comision = DB::SELECT("select * from comision_escala where estado_id = 1 and cliente_categoria_escala_id = ". $cliente_categoria_escala_id);
            $productos_factura = DB::SELECT(" select * from venta_has_producto where factura_id = ".$idFacturaAbono);
                            /* recorriendo los parametros para comisionar de ese cliente, en esta factura */
            $monto_rol_factura = 0;
            foreach ($parametros_comision as $param) {

                // Aquí accedés a cada campo del registro
                $comision_escala_id     = $param->id;
                $rol_id                 = $param->rol_id;
                $porcentaje_comision    = $param->porcentaje_comision;

                foreach ($productos_factura as $producto) {
                    $precio_venta = (float) ($producto->precioSeleccionado ?? 0) > 0
                        ? (float) $producto->precioSeleccionado
                        : (float) $producto->precio_unidad;
                    $cantidad = $producto->cantidad;
                    $idproducto =  $producto->producto_id;
                    $precios_producto_carga_id  = $producto->precios_producto_carga_id;
                    $monto_comision = ((($porcentaje_comision/100) * $precio_venta));
                    array_push($arrayproducto_comision, [
                        "cantidad" => $cantidad,
                        "precio_venta" => $precio_venta,
                        "monto_comision" => $monto_comision,
                        "precios_producto_carga_id" => $precios_producto_carga_id,
                        "producto_id" => $idproducto,
                        "rol_id" => $rol_id,
                        "estado_id" => 1,
                        "created_at" => NOW(),
                        "updated_at" => NOW()

                    ]);
                }
                    /*Inserto todos los productos según yo */


                array_push($arrayfacturas_comision, [
                    "fecha_cierre_factura" => NOW(),
                    "monto_rol" => 0,
                    "factura_id" => $idFacturaAbono,
                    "comision_escala_id" => $comision_escala_id,
                    "aplicacion_pagos_id" => $codAplicPagoAbono,
                    "rol_id" => $rol_id,
                    "estado_id" => 1
                ]);



            }
            $totalesPorRol = [];
            foreach ($arrayproducto_comision as $p) {
                // soporta tanto arrays asociativos como objetos stdClass
                $rol = isset($p['rol_id']) ? $p['rol_id'] : (isset($p->rol_id) ? $p->rol_id : null);
                $monto = isset($p['monto_comision']) ? $p['monto_comision'] : (isset($p->monto_comision) ? $p->monto_comision : 0);

                if ($rol === null) continue;

                // forzamos a float por seguridad
                $monto = (float) $monto;

                if (!isset($totalesPorRol[$rol])) $totalesPorRol[$rol] = 0.0;
                $totalesPorRol[$rol] += $monto;
            }

                // 2) Actualizar $arrayfacturas_comision usando los totales por rol
                // (se asume que cada elemento tiene 'rol_id' y queremos setear/actualizar 'monto_rol')
            foreach ($arrayfacturas_comision as &$facturaRol) {

                $rol = $facturaRol['rol_id'];
                $totalRol = 0;

                foreach ($arrayproducto_comision as $prod) {

                    if ($prod['rol_id'] == $rol) {
                        // multiplicar monto * cantidad ANTES de sumar
                        $totalRol += ($prod['monto_comision'] * $prod['cantidad']);
                    }

                }

                // asignar el total calculado
                $facturaRol['monto_rol'] = $totalRol;
            }
            unset($facturaRol);

            modelproducto_comision::insert($arrayproducto_comision);
            modelfacturas_comision::insert($arrayfacturas_comision);

            /*recuperar factura, vendedor y teleoperacior del id factura*/

            $datos_factura = DB::SELECTONE("select user_id as 'teleoperador', vendedor from factura where id = ".$idFacturaAbono);

        }catch (QueryException $e) {

           return response()->json([
               "icon" => "error",
               "text" => "Ha ocurrido un error: ".$e,
               "title"=>"Error!",
               "error" => $e
           ],402);
       }

    }

    public function datosBanco(){
        try {
            $bancos = DB::select("
                select CONCAT(nombre, ' - ', cuenta) as banco, id as idBanco from banco;
            ");
            return response()->json([
                'result'=>$bancos,
            ],200);

        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Ha ocurrido un error al buscar bancos',
                'error' => $e
            ],402);
        }
    }

    public function cerrarFactura(Request $request){
        try {

            $revision = DB::SELECTONE("
            select aplicacion_pagos.saldo as saldo
            from aplicacion_pagos
            where aplicacion_pagos.estado <> 1
            and aplicacion_pagos.id =
            ".$request->codAplicCierre);
            if ( !is_null($revision)) {
                if ($revision->saldo > 0 ) {
                    return response()->json([
                        "text" => "No es posible cerrar la factura, Saldo del estado de cuenta, no es 0.",
                        "icon" => "error",
                        "title"=>"Error!"
                    ],402);
                }
            }


            $cuentas2 = DB::select("

            CALL sp_aplicacion_pagos(
                '9',
                '0',
                '".Auth::user()->id."',
                '0',
                '".$request->comentarioCierre."',
                '".$request->codAplicCierre."',
                '0',
                '0',
                @estado,
                @msjResultado);");


            //dd($cuentas2[0]->estado);

            if ($cuentas2[0]->estado == -1) {
                return response()->json([
                    "text" => "Ha ocurrido un error en el procedimiento almacenado.",
                    "icon" => "error",
                    "title"=>"Error!"
                ],402);
            }

            // Registrar comisiones al cierre manual de factura
            $apCierre = DB::selectone(
                "SELECT ap.factura_id, ap.saldo
                 FROM aplicacion_pagos ap
                 WHERE ap.id = " . (int) $request->codAplicCierre
            );

            if ($apCierre && $apCierre->saldo == 0) {
                $generador = app(GeneradorFacturasComision::class);
                $arrayfacturas_comision = $generador->generar(
                    (int) $apCierre->factura_id,
                    (int) $request->codAplicCierre
                );

                if (!empty($arrayfacturas_comision)) {
                    $arrayfacturas_comision = app(AplicadorRetencionesMora::class)
                        ->aplicar($arrayfacturas_comision, (int) $apCierre->factura_id);
                    $procesador = app(ProcesadorComisiones::class);
                    foreach ($arrayfacturas_comision as $factura) {
                        $procesador->procesar($factura);
                    }
                }
            }

        } catch (QueryException $e) {
            DB::rollback();
            return response()->json([
                "icon" => "error",
                "text" => "Ha ocurrido un error al cerrar la factura.",
                "title"=>"Error!",
                "error" => $e
            ],402);
        }
    }

    public function imprimirEstadoCuenta($idClientepdf){
        $this->sincronizarTotalesFacturasCliente((int) $idClientepdf);
        $estadoCuenta = DB::select("CALL estadoCuenta_sp('".$idClientepdf."');");

        $estadoCuenta = array_map(function ($row) {
            $row->acumulado = $row->acumulado ?? $row->Acumulado ?? 0;
            return $row;
        }, $estadoCuenta);

        // Filtrar para mostrar únicamente movimientos con saldo > 0
        $estadoCuenta = array_filter($estadoCuenta, function ($row) {
            $saldo = $row->saldo ?? $row->Saldo ?? 0;
            return ((float) $saldo) > 0;
        });
        // Reindexar el array tras el filtro
        $estadoCuenta = array_values($estadoCuenta);

        // Recalcular acumulado = saldo + interés tras el filtrado
        // &$row necesario: stdClass se pasa por copia en foreach sin referencia
        $runningTotal = 0;
        foreach ($estadoCuenta as &$row) {
            $runningTotal   += (float) ($row->saldo ?? 0) + (float) ($row->interes ?? 0);
            $row->acumulado  = $runningTotal;
        }
        unset($row);

        if (empty($estadoCuenta)) {
            // Sin facturas pendientes para este cliente — generar PDF informativo
            $nombreCliente = DB::table('cliente')->where('id', (int) $idClientepdf)->value('nombre') ?? 'Cliente #'.$idClientepdf;
            $estadoCuenta  = [];
            $sinMovimientos = true;
        } else {
            $nombreCliente  = $estadoCuenta[0]->cliente;
            $sinMovimientos = false;
        }

        $pdf = PDF::loadView('/pdf/estadocuentaAplicacion', compact('estadoCuenta', 'nombreCliente', 'sinMovimientos'))
            ->setOption('dpi', 96)
            ->setPaper('letter')
            ->setPaper("A4", "landscape");

        return $pdf->stream("ESTADO_CUENTA.pdf");
    }

    // ══════════════════════════════════════════════════════════════════
    //  ANULACIÓN DE ABONO
    // ══════════════════════════════════════════════════════════════════

    private function esAbonoDePagoNoIdentificado(int $abonoId): bool
    {
        return Schema::hasTable('pni_aplicaciones')
            && DB::table('pni_aplicaciones')->where('abono_id', $abonoId)->exists();
    }

    /**
     * Devuelve el impacto que tendría anular un abono (solo lectura).
     * Usado para construir la advertencia antes de confirmar.
     */
    public function impactoAnularAbono(Request $request, $abono_id = null)
    {
        $abonoId = (int) ($abono_id ?? $request->input('abono_id'));

        $abono = DB::selectOne(
            "SELECT ac.id, ac.monto_abonado, ac.factura_id, ac.aplicacion_pagos_id,
                    ac.comentario, ac.estado_abono,
                    (SELECT cai FROM factura WHERE id = ac.factura_id) AS correlativo_factura,
                    ap.estado_cerrado, ap.saldo, ap.credito_abonos,
                    (SELECT nombre FROM cliente WHERE id = ap.cliente_id) AS nombre_cliente,
                    (SELECT credito_inicial FROM cliente WHERE id = ap.cliente_id) AS credito_inicial_cliente
             FROM abonos_creditos ac
             INNER JOIN aplicacion_pagos ap ON ap.id = ac.aplicacion_pagos_id
             WHERE ac.id = ?",
            [$abonoId]
        );

        if (!$abono) {
            return response()->json(['error' => 'Abono no encontrado.'], 404);
        }

        if ($abono->estado_abono != 1) {
            return response()->json(['error' => 'Este abono ya fue anulado.'], 422);
        }

        if ($this->esAbonoDePagoNoIdentificado($abonoId)) {
            return response()->json(['error' => 'Este abono proviene de Pagos No Identificados y no puede anularse individualmente.'], 422);
        }

        $estabasCerrada  = ((int) $abono->estado_cerrado === 2);
        $comisiones      = [];

        $rows = DB::select(
            "SELECT fc.id AS facturas_comision_id,
                    fc.rol_id,
                    fc.tipo_comision,
                    fc.monto_rol,
                    fc.aplicacion_pagos_id AS ap_id_comision,
                    u.id   AS usuario_id,
                    u.name AS usuario_nombre,
                    r.nombre AS rol_nombre,
                    ce.id  AS comision_empleado_id,
                    ce.mes_comision,
                    ce.comision_acumulada
             FROM facturas_comision fc
             INNER JOIN users u ON (
                 CASE fc.tipo_comision
                     WHEN 1 THEN u.id = (SELECT users_id FROM factura WHERE id = fc.factura_id)
                     WHEN 2 THEN u.id = (SELECT users_id FROM factura WHERE id = fc.factura_id)
                     WHEN 3 THEN u.id = (SELECT vendedor FROM factura WHERE id = fc.factura_id)
                     WHEN 4 THEN u.id = (SELECT gestor_entrega FROM factura WHERE id = fc.factura_id)
                     ELSE 1=0
                 END
             )
             LEFT JOIN rol r ON r.id = fc.rol_id
             LEFT JOIN comision_empleado ce
                 ON ce.users_comision = u.id
                 AND ce.rol_id        = fc.rol_id
                 AND ce.estado_id     = 1
                 AND ce.mes_comision  = DATE_FORMAT(fc.fecha_cierre_factura, '%Y-%m-01')
                         WHERE fc.factura_id = ?
                             AND fc.aplicacion_pagos_id = ?
                             AND fc.estado_id  = 1",
                        [$abono->factura_id, $abono->aplicacion_pagos_id]
        );

        foreach ($rows as $row) {
            $comisiones[] = [
                'facturas_comision_id' => $row->facturas_comision_id,
                'usuario_nombre'       => $row->usuario_nombre,
                'rol_nombre'           => $row->rol_nombre ?? 'Sin rol',
                'monto_revertido'      => (float) $row->monto_rol,
                'mes_afectado'         => $row->mes_comision,
                'comision_acumulada'   => (float) $row->comision_acumulada,
            ];
        }

        $saldoResultante = (float) $abono->saldo + (float) $abono->monto_abonado;

        return response()->json([
            'abono_id'             => $abonoId,
            'correlativo_factura'  => $abono->correlativo_factura,
            'factura_id'           => $abono->factura_id,
            'aplicacion_pagos_id'  => $abono->aplicacion_pagos_id,
            'monto_abono'          => (float) $abono->monto_abonado,
            'nombre_cliente'       => $abono->nombre_cliente,
            'factura_estaba_cerrada' => $estabasCerrada,
            'saldo_resultante'     => $saldoResultante,
            'tiene_comisiones'     => !empty($comisiones),
            'comisiones'           => $comisiones,
            'restaura_credito'     => ((float) $abono->credito_inicial_cliente > 0),
        ]);
    }

    /**
     * Ejecuta la anulación completa del abono en una transacción única.
     */
    public function anularAbono(Request $request)
    {
        $abonoId = (int) $request->input('abono_id');
        $motivo  = trim($request->input('motivo', ''));

        if ($motivo === '') {
            return response()->json([
                'icon'  => 'warning',
                'title' => 'Advertencia',
                'text'  => 'Debe ingresar un motivo para anular el pago.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // 1. Cargar abono y verificar que pueda anularse
            $abono = DB::selectOne(
                'SELECT ac.*, ap.estado_cerrado, ap.saldo, ap.credito_abonos,
                        ap.cliente_id, f.total AS total_factura
                 FROM abonos_creditos ac
                 INNER JOIN aplicacion_pagos ap ON ap.id = ac.aplicacion_pagos_id
                 INNER JOIN factura f            ON f.id  = ac.factura_id
                 WHERE ac.id = ? FOR UPDATE',
                [$abonoId]
            );

            if (!$abono) {
                DB::rollBack();
                return response()->json(['icon' => 'error', 'title' => 'Error', 'text' => 'Abono no encontrado.'], 404);
            }

            if ((int) $abono->estado_abono !== 1) {
                DB::rollBack();
                return response()->json(['icon' => 'warning', 'title' => 'Advertencia', 'text' => 'Este abono ya fue anulado anteriormente.'], 422);
            }

            if ($this->esAbonoDePagoNoIdentificado($abonoId)) {
                DB::rollBack();
                return response()->json([
                    'icon' => 'warning',
                    'title' => 'Aplicación de depósito',
                    'text' => 'Este abono proviene de Pagos No Identificados. No puede anularse individualmente; requiere un reverso integral del depósito.',
                ], 422);
            }

            $monto           = (float) $abono->monto_abonado;
            $factura_id      = (int)   $abono->factura_id;
            $apId            = (int)   $abono->aplicacion_pagos_id;
            $clienteId       = (int)   $abono->cliente_id;
            $estabasCerrada  = ((int)  $abono->estado_cerrado === 2);

            // 2. Marcar abono como anulado
            DB::table('abonos_creditos')
                ->where('id', $abonoId)
                ->update(['estado_abono' => 0, 'updated_at' => now()]);

            // Una retención futura originada por este pago ya no puede ejecutarse
            // cuando el abono fue anulado; se conserva el histórico como no aplica.
            DB::table('factura_retencion_seguimiento')
                ->where('factura_id', $factura_id)
                ->where('aplicacion_pagos_id', $apId)
                ->where('estado', self::RETENCION_FUTURA_PENDIENTE)
                ->update([
                    'estado'                 => self::RETENCION_FUTURA_ANULADA,
                    'observacion_resolucion' => 'Se anula Abono #'.$abonoId,
                    'usr_resolvio'           => Auth::id(),
                    'fecha_resolucion'       => now(),
                    'updated_at'             => now(),
                ]);

            // 3. Revertir saldo en aplicacion_pagos
            DB::table('aplicacion_pagos')
                ->where('id', $apId)
                ->update([
                    'saldo'               => DB::raw('saldo + ' . $monto),
                    'credito_abonos'      => DB::raw('GREATEST(0, credito_abonos - ' . $monto . ')'),
                    'ultimo_usr_actualizo' => Auth::id(),
                    'updated_at'          => now(),
                ]);

            // 4. Si la factura estaba cerrada, reabrirla
            if ($estabasCerrada) {
                DB::table('aplicacion_pagos')
                    ->where('id', $apId)
                    ->update([
                        'estado_cerrado'       => 0,
                        'usr_cerro'            => 0,
                        'fecha_cierre_factura' => null,
                        'updated_at'           => now(),
                    ]);
            }

            // 5. Restaurar crédito del cliente si aplica
            $clienteData = DB::table('cliente')->where('id', $clienteId)
                ->select('credito_inicial', 'credito')->first();

            if ($clienteData && (float) $clienteData->credito_inicial > 0) {
                DB::table('cliente')
                    ->where('id', $clienteId)
                    ->update(['credito' => DB::raw('credito - ' . $monto)]);
            }

            // 6. Revertir comisiones activas de la factura (esté cerrada o no)
            $comisionesRevertidas = [];

            $filas = DB::select(
                "SELECT fc.id AS fc_id, fc.rol_id, fc.tipo_comision, fc.monto_rol,
                        u.id AS user_id, u.name AS user_nombre,
                        ce.id AS ce_id, ce.mes_comision
                 FROM facturas_comision fc
                 INNER JOIN users u ON (
                     CASE fc.tipo_comision
                         WHEN 1 THEN u.id = (SELECT users_id FROM factura WHERE id = fc.factura_id)
                         WHEN 2 THEN u.id = (SELECT users_id FROM factura WHERE id = fc.factura_id)
                         WHEN 3 THEN u.id = (SELECT vendedor FROM factura WHERE id = fc.factura_id)
                         WHEN 4 THEN u.id = (SELECT gestor_entrega FROM factura WHERE id = fc.factura_id)
                         ELSE 1=0
                     END
                 )
                 LEFT JOIN comision_empleado ce
                     ON ce.users_comision = u.id
                     AND ce.rol_id        = fc.rol_id
                     AND ce.estado_id     = 1
                     AND ce.mes_comision  = DATE_FORMAT(fc.fecha_cierre_factura, '%Y-%m-01')
                                 WHERE fc.factura_id = ?
                                     AND fc.aplicacion_pagos_id = ?
                                     AND fc.estado_id = 1",
                                [$factura_id, $apId]
            );

            foreach ($filas as $fila) {
                $montoRol = (float) $fila->monto_rol;

                // Descontar de comision_empleado (nunca bajar de 0)
                if ($fila->ce_id) {
                    DB::table('comision_empleado')
                        ->where('id', $fila->ce_id)
                        ->update([
                            'comision_acumulada'     => DB::raw('GREATEST(0, comision_acumulada - ' . $montoRol . ')'),
                            'fecha_ult_modificacion' => now(),
                            'updated_at'             => now(),
                        ]);
                }

                $comisionesRevertidas[] = [
                    'facturas_comision_id' => $fila->fc_id,
                    'usuario_id'           => $fila->user_id,
                    'usuario_nombre'       => $fila->user_nombre,
                    'rol_id'               => $fila->rol_id,
                    'tipo_comision'        => $fila->tipo_comision,
                    'monto_revertido'      => $montoRol,
                    'mes_afectado'         => $fila->mes_comision,
                    'comision_empleado_id' => $fila->ce_id,
                ];
            }

            // Marcar facturas_comision como revertidas (estado_id = 2 = inactivo)
            if (!empty($comisionesRevertidas)) {
                $fcIds = array_column($comisionesRevertidas, 'facturas_comision_id');
                DB::table('facturas_comision')
                    ->whereIn('id', $fcIds)
                    ->update([
                        'estado_id' => 2,
                        'monto_rol' => 0,
                        'retencion_mora_monto' => 0,
                        'retencion_mora_dias' => 0,
                        'updated_at' => now(),
                    ]);

                // Marcar líneas de producto_comision asociadas
                DB::table('producto_comision')
                    ->whereIn('facturas_comision_id', $fcIds)
                    ->update(['estado_id' => 2, 'updated_at' => now()]);
            }

            // 7. Registrar log de reversión
            ModelComisionReversionLog::create([
                'abono_id'              => $abonoId,
                'factura_id'            => $factura_id,
                'aplicacion_pagos_id'   => $apId,
                'monto_abono_anulado'   => $monto,
                'tenia_comisiones'      => !empty($comisionesRevertidas),
                'comisiones_revertidas' => !empty($comisionesRevertidas) ? $comisionesRevertidas : null,
                'motivo'                => $motivo,
                'factura_reabierta'     => $estabasCerrada,
                'usr_anulo'             => Auth::id(),
            ]);

            DB::commit();

            $msg = 'Pago anulado correctamente.';
            if ($estabasCerrada) {
                $msg .= ' La factura ha sido reabierta.';
                if (!empty($comisionesRevertidas)) {
                    $msg .= ' Las comisiones asociadas fueron revertidas.';
                }
            }

            return response()->json([
                'icon'  => 'success',
                'title' => '¡Anulado!',
                'text'  => $msg,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'icon'  => 'error',
                'title' => 'Error',
                'text'  => 'Ocurrió un error al anular el pago: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function listarHistoricoRetenciones($id)
    {
        try {
            // Compatibilidad con seguimientos antiguos: si el abono relacionado
            // ya fue anulado, se refleja como ANULADA aunque el registro conserve
            // el estado histórico pendiente.
            $abonosAnulados = DB::table('abonos_creditos')
                ->where('estado_abono', 0)
                ->select('factura_id', 'aplicacion_pagos_id', DB::raw('MAX(id) as abono_anulado_id'))
                ->groupBy('factura_id', 'aplicacion_pagos_id');

            $consulta = DB::table('factura_retencion_seguimiento as frs')
                ->join('factura as f', 'f.id', '=', 'frs.factura_id')
                ->join('cliente as c', 'c.id', '=', 'frs.cliente_id')
                ->leftJoin('aplicacion_pagos as ap_ret', 'ap_ret.id', '=', 'frs.aplicacion_pagos_id')
                ->leftJoinSub($abonosAnulados, 'aa', function ($join) {
                    $join->on('aa.factura_id', '=', 'frs.factura_id')
                        ->on('aa.aplicacion_pagos_id', '=', 'frs.aplicacion_pagos_id');
                })
                ->leftJoin('users as um', 'um.id', '=', 'frs.usr_marcado')
                ->leftJoin('users as ur', 'ur.id', '=', 'frs.usr_resolvio')
                ->where('frs.cliente_id', $id)
                ->orderByDesc('frs.fecha_marcado')
                ->selectRaw("frs.id as codigoSeguimiento, frs.aplicacion_pagos_id as codigoPago, frs.factura_id as idFactura, f.cai as correlativo, c.nombre as cliente,
                    CASE WHEN frs.estado = 'pendiente' AND aa.abono_anulado_id IS NOT NULL THEN 'anulada' ELSE frs.estado END as estado,
                    DATE_FORMAT(frs.fecha_marcado, '%Y-%m-%d %H:%i:%s') as fechaMarcado,
                    DATE_FORMAT(frs.fecha_resolucion, '%Y-%m-%d %H:%i:%s') as fechaResolucion,
                    DATE_FORMAT(ap_ret.fecha_comprobante_retencion, '%Y-%m-%d') as fechaComprobanteRetencion,
                    DATE_FORMAT(ap_ret.fecha_registro_retencion, '%Y-%m-%d %H:%i:%s') as fechaRegistroRetencion,
                    frs.observacion_marcado,
                    CASE WHEN frs.estado = 'pendiente' AND aa.abono_anulado_id IS NOT NULL THEN CONCAT('Se anula Abono #', aa.abono_anulado_id) ELSE frs.observacion_resolucion END as observacion_resolucion,
                    frs.numero_retencion as numeroRetencion, frs.archivo_retencion as archivoRetencion, um.name as usuarioMarcado, ur.name as usuarioResolvio")
                ->get();

            return Datatables::of($consulta)
                ->addColumn('estadoEtiqueta', function ($consulta) {
                    if ($consulta->estado === self::RETENCION_FUTURA_PENDIENTE) {
                        return '<span class="badge badge-warning">PENDIENTE</span>';
                    }

                    if ($consulta->estado === self::RETENCION_FUTURA_APLICADA) {
                        return '<span class="badge badge-success">APLICADA</span>';
                    }

                    if ($consulta->estado === self::RETENCION_FUTURA_DESCARTADA) {
                        return '<span class="badge badge-secondary">NO APLICA</span>';
                    }

                    if ($consulta->estado === self::RETENCION_FUTURA_ANULADA) {
                        return '<span class="badge badge-danger">ANULADA</span>';
                    }

                    return '<span class="badge badge-light">SIN ESTADO</span>';
                })
                ->addColumn('archivoEtiqueta', function ($consulta) {
                    if (empty($consulta->archivoRetencion)) {
                        return '<span class="badge badge-light">Sin archivo</span>';
                    }

                    return '<a class="badge badge-info" href="' . e($consulta->archivoRetencion) . '" target="_blank" rel="noopener">Ver archivo</a>';
                })
                ->rawColumns(['estadoEtiqueta', 'archivoEtiqueta'])
                ->make(true);
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Ha ocurrido un error al listar el histórico de retenciones.',
                'errorTh' => $e,
            ], 402);
        }
    }




    }
