@push('styles')
<style>
:root {
    --rrhh-purple : #7c3aed;
    --rrhh-blue   : #2563eb;
    --rrhh-green  : #059669;
    --rrhh-amber  : #d97706;
}
.rrhh-header {
    background: linear-gradient(135deg, #1e1b4b 0%, #4338ca 60%, #7c3aed 100%);
    border-radius: 14px;
    padding: 22px 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 8px 24px rgba(99,102,241,.35);
    color: #fff;
}
.rrhh-icon-wrap {
    width: 52px; height: 52px;
    background: rgba(255,255,255,.18);
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
}
.rrhh-badge-periodo {
    background: rgba(255,255,255,.18);
    border-radius: 8px;
    padding: 7px 16px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .3px;
    display: none;
}
.kpi-card {
    border: none;
    border-radius: 14px;
    padding: 22px 20px;
    box-shadow: 0 4px 16px rgba(0,0,0,.08);
    position: relative;
    overflow: hidden;
    transition: transform .2s;
}
.kpi-card:hover { transform: translateY(-3px); }
.kpi-card::after {
    content: '';
    position: absolute; right: -18px; bottom: -18px;
    width: 80px; height: 80px;
    border-radius: 50%;
    background: rgba(255,255,255,.15);
}
.kpi-card .kpi-icon {
    width: 42px; height: 42px;
    border-radius: 10px;
    background: rgba(255,255,255,.22);
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; color: #fff;
    margin-bottom: 14px;
}
.kpi-card .kpi-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; opacity: .82; margin-bottom: 4px; }
.kpi-card .kpi-value { font-size: 26px; font-weight: 800; line-height: 1; }
.kpi-card .kpi-sub   { font-size: 11px; opacity: .7; margin-top: 4px; }
.kpi-purple { background: linear-gradient(135deg,#7c3aed,#5b21b6); color:#fff; }
.kpi-blue   { background: linear-gradient(135deg,#2563eb,#1d4ed8); color:#fff; }
.kpi-green  { background: linear-gradient(135deg,#059669,#047857); color:#fff; }
.kpi-amber  { background: linear-gradient(135deg,#d97706,#b45309); color:#fff; }
.filter-panel {
    background: #fff;
    border: 1.5px solid #e2e8f0;
    border-radius: 14px;
    padding: 20px 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}
.filter-panel .fp-title {
    font-size: 12px; font-weight: 800; text-transform: uppercase;
    letter-spacing: .5px; color: #7c3aed; margin-bottom: 16px;
    display: flex; align-items: center; gap: 7px;
}
.filter-label {
    font-size: 11px; font-weight: 700; color: #475569;
    text-transform: uppercase; letter-spacing: .4px;
    margin-bottom: 5px; display: block;
}
.fp-input {
    height: 38px; border-radius: 8px; border: 1.5px solid #cbd5e1;
    font-size: 13px; padding: 0 10px; width: 100%;
    transition: border-color .2s, box-shadow .2s;
}
.fp-input:focus { outline: none; border-color: #7c3aed; box-shadow: 0 0 0 3px rgba(124,58,237,.15); }
.select2-container--default .select2-selection--single {
    height: 38px !important; border-radius: 8px !important;
    border: 1.5px solid #cbd5e1 !important;
    display: flex !important; align-items: center !important;
}
.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 36px !important; padding-left: 10px !important; font-size: 13px;
}
.select2-container--default .select2-selection--single .select2-selection__arrow { height: 38px !important; }
.btn-generar {
    background: linear-gradient(135deg,#7c3aed,#5b21b6);
    color: #fff; border: none; border-radius: 8px;
    height: 38px; padding: 0 20px; font-weight: 700; font-size: 13px;
    cursor: pointer; transition: opacity .2s, transform .15s;
    display: inline-flex; align-items: center; gap: 7px;
}
.btn-generar:hover { opacity: .9; transform: translateY(-1px); color:#fff; }
.btn-limpiar {
    background: #f1f5f9; color: #475569;
    border: 1.5px solid #cbd5e1; border-radius: 8px;
    height: 38px; padding: 0 16px; font-weight: 600; font-size: 13px;
    cursor: pointer; transition: background .2s;
    display: inline-flex; align-items: center; gap: 7px;
}
.btn-limpiar:hover { background: #e2e8f0; }
.proy-filter-panel {
    padding: 18px 22px;
    border-color: #ddd6fe;
}
.proy-filter-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 15px;
}
.proy-filter-heading .fp-title { margin-bottom: 0; }
.proy-filter-hint {
    color: #64748b;
    font-size: 11px;
}
.proy-filter-grid {
    display: grid;
    grid-template-columns:
        minmax(150px, .8fr)
        minmax(150px, .8fr)
        minmax(230px, 1.25fr)
        minmax(230px, 1.25fr)
        auto;
    gap: 16px;
    align-items: end;
}
.proy-filter-field { min-width: 0; }
.proy-filter-field .fp-input,
.proy-filter-field .select2-container { width: 100% !important; }
.proy-filter-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
}
.proy-filter-actions .btn-generar,
.proy-filter-actions .btn-limpiar {
    height: 40px;
    justify-content: center;
}
.proy-filter-actions .btn-generar {
    min-width: 150px;
    box-shadow: 0 5px 12px rgba(91,33,182,.18);
}
.proy-filter-actions .btn-limpiar { min-width: 96px; }
@media (max-width: 1199.98px) {
    .proy-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .proy-filter-actions { grid-column: 1 / -1; justify-content: flex-end; }
}
@media (max-width: 767.98px) {
    .proy-filter-panel { padding: 16px; }
    .proy-filter-heading { align-items: flex-start; flex-direction: column; gap: 5px; }
    .proy-filter-grid { grid-template-columns: 1fr; gap: 12px; }
    .proy-filter-actions { grid-column: auto; }
    .proy-filter-actions .btn-generar { flex: 1; min-width: 0; }
}
.rrhh-tabs-wrapper {
    background: #fff;
    border: 1.5px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
    overflow: hidden;
}
.rrhh-nav-tabs {
    background: #f8fafc;
    border-bottom: 2px solid #e2e8f0;
    padding: 0 8px;
    display: flex; gap: 2px; flex-wrap: wrap;
}
.rrhh-nav-tabs .nav-link {
    font-size: 12px; font-weight: 700;
    color: #64748b; border: none; border-radius: 8px 8px 0 0;
    padding: 10px 16px; margin-top: 6px;
    display: flex; align-items: center; gap: 6px;
    transition: background .15s, color .15s;
    text-decoration: none;
}
.rrhh-nav-tabs .nav-link:hover  { background: #ede9fe; color: #7c3aed; }
.rrhh-nav-tabs .nav-link.active { background: #7c3aed; color: #fff; box-shadow: 0 2px 8px rgba(124,58,237,.3); }
.rrhh-tab-content { padding: 20px; }
.dataTables_wrapper .dataTables_filter input {
    border-radius: 8px; border: 1.5px solid #cbd5e1; padding: 5px 12px; font-size: 13px;
}
table.dataTable thead th {
    background: #f1f5f9; color: #334155;
    font-size: 11px; font-weight: 800;
    text-transform: uppercase; letter-spacing: .5px;
    border-bottom: 2px solid #e2e8f0; white-space: nowrap;
}
table.dataTable tbody tr:hover td { background: #faf5ff; }
table.dataTable tbody td { font-size: 13px; vertical-align: middle; }
.badge-rol { display: inline-block; border-radius: 6px; padding: 3px 9px; font-size: 11px; font-weight: 700; }
.badge-rol-tv  { background: #ede9fe; color: #5b21b6; }
.badge-rol-ac  { background: #dbeafe; color: #1d4ed8; }
.badge-rol-adm { background: #fef3c7; color: #92400e; }
.badge-rol-def { background: #f1f5f9; color: #475569; }
.monto-com { font-weight: 800; color: #059669; font-size: 14px; }
.rank-medal { font-size: 18px; }
.tab-toolbar {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 14px; flex-wrap: wrap; gap: 8px;
}
.tab-toolbar .tab-title {
    font-size: 14px; font-weight: 800; color: #1e293b;
    display: flex; align-items: center; gap: 8px;
}
.btn-export {
    background: #f0fdf4; color: #059669;
    border: 1.5px solid #86efac; border-radius: 8px;
    font-size: 12px; font-weight: 700;
    padding: 6px 14px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 6px;
    transition: background .2s; text-decoration: none;
}
.btn-export:hover { background: #dcfce7; color: #059669; }
.empty-state { text-align: center; padding: 50px 20px; color: #94a3b8; }
.empty-state i { font-size: 44px; margin-bottom: 12px; display: block; }
.empty-state p { font-size: 14px; margin: 0; }
.select2-container { z-index: 999 !important; width: 100% !important; }
.select2-dropdown  { z-index: 3050 !important; }

.nom-detalle-btn {
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
}
.nom-detalle-btn:hover {
    background: #dbeafe;
    color: #1e40af;
}

.modal-nomina-detalle {
    width: calc(100vw - 140px) !important;
    max-width: 1120px !important;
    margin: 1.2rem auto !important;
}

#modalDetalleNomina .modal-dialog {
    width: calc(100vw - 140px) !important;
    max-width: 1120px !important;
}

@media (max-width: 1199.98px) {
    .modal-nomina-detalle,
    #modalDetalleNomina .modal-dialog {
        width: calc(100vw - 56px) !important;
        max-width: calc(100vw - 56px) !important;
    }
}

@media (max-width: 991.98px) {
    .modal-nomina-detalle,
    #modalDetalleNomina .modal-dialog {
        width: calc(100vw - 24px) !important;
        max-width: calc(100vw - 24px) !important;
        margin: .5rem auto !important;
    }
}

#modalDetalleNomina .modal-content {
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    box-shadow: 0 14px 30px rgba(15, 23, 42, .20);
}

#modalDetalleNomina .modal-body {
    max-height: 68vh;
    overflow-y: auto;
    background: #f8fafc;
    padding: 10px 12px 12px;
}

#modalDetalleNomina .table-responsive {
    overflow-x: auto;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

#dtNominaDetalle thead th {
    white-space: nowrap;
    background: #f1f5f9;
    color: #334155;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .35px;
    border-bottom: 1px solid #dbe3ee;
}

#dtNominaDetalle td {
    font-size: 12.5px;
    vertical-align: middle;
    color: #334155;
}

#dtNominaDetalle td.resumen-productos-col {
    min-width: 180px;
    max-width: 220px;
    vertical-align: middle;
}

#modalProductosFactura .modal-dialog {
    width: calc(100vw - 120px) !important;
    max-width: 1100px !important;
}

#modalProductosFactura .modal-content {
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid #dbe3ee;
    box-shadow: 0 18px 36px rgba(15, 23, 42, .22);
}

#modalProductosFactura .modal-header {
    background: #0f172a;
    color: #fff;
    padding: 10px 14px;
}

#modalProductosFactura .modal-body {
    background: #f8fafc;
    padding: 12px;
}

#dtProductosFactura thead th {
    white-space: nowrap;
    background: #eef2f7;
    color: #334155;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
}

#dtProductosFactura td {
    font-size: 12px;
    color: #334155;
    vertical-align: middle;
}

#dtNominaDetalle tbody tr:nth-child(even) td {
    background: #fcfdff;
}

#dtNominaDetalle tbody tr:hover td {
    background: #f8fafc !important;
}

#modalDetalleNomina .modal-header {
    border-bottom: 1px solid rgba(255,255,255,.15);
    padding: 10px 14px;
}

#modalDetalleNomina .modal-title {
    font-size: 13px;
    font-weight: 800;
    display: flex;
    align-items: center;
    gap: 8px;
}

#modalDetalleNomina .close {
    opacity: .92;
    text-shadow: none;
}

#modalDetalleNomina .close:hover {
    opacity: 1;
}

.mdn-btn-excel {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
    font-weight: 700;
    font-size: 11px;
    border-radius: 8px;
    padding: 5px 9px;
}

.mdn-btn-excel:hover {
    background: #bbf7d0;
    color: #14532d;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_length,
#modalDetalleNomina .dataTables_wrapper .dataTables_filter {
    margin: 2px 0 8px;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_length label,
#modalDetalleNomina .dataTables_wrapper .dataTables_filter label {
    font-size: 11px;
    color: #64748b;
    font-weight: 700;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_length select,
#modalDetalleNomina .dataTables_wrapper .dataTables_filter input {
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    height: 30px;
    padding: 0 10px;
    background: #fff;
    color: #334155;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_info {
    font-size: 11px;
    color: #64748b;
    font-weight: 600;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_paginate .paginate_button {
    border-radius: 7px !important;
    border: 1px solid #dbe3ee !important;
    background: #fff !important;
    color: #334155 !important;
    margin: 0 2px;
    min-width: 30px;
    height: 30px;
    line-height: 16px;
    font-size: 12px;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_paginate .paginate_button.current {
    background: #0f766e !important;
    color: #fff !important;
    border-color: #0f766e !important;
}

#modalDetalleNomina .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
    background: #f8fafc !important;
    color: #0f172a !important;
}

.mdn-subtitle {
    color: #c7d2fe;
    font-size: 10px;
    font-weight: 600;
    margin-top: 2px;
}
</style>
@endpush

<div>{{-- Livewire single root element --}}

{{-- HEADER --}}
<div class="rrhh-header mb-4">
    <div style="display:flex;align-items:center;gap:16px;">
        <div class="rrhh-icon-wrap">
            <i class="fa fa-chart-bar" style="font-size:22px;"></i>
        </div>
        <div>
            <h4 style="margin:0;font-weight:800;font-size:18px;">Proyección de Comisiones</h4>
            <p style="margin:0;font-size:12px;opacity:.8;">Fuente oficial para simular, revisar y preparar el cierre de comisiones</p>
        </div>
    </div>
    <div class="rrhh-badge-periodo" id="badgePeriodo">
        <i class="fa fa-calendar mr-1"></i><span id="textPeriodo"></span>
    </div>
</div>

{{-- TABS --}}
<div class="rrhh-tabs-wrapper">
    <ul class="rrhh-nav-tabs nav" id="rrhhTabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" data-toggle="tab" href="#tab-proyecciones" role="tab">
                <i class="fa fa-chart-line"></i> Proyecciones
            </a>
        </li>
    </ul>

    <div class="tab-content rrhh-tab-content" id="rrhhTabContent">

        {{-- TAB 1: NÓMINA --}}
        <div class="tab-pane fade" id="tab-nomina" role="tabpanel">
            <div class="filter-panel mb-4">
                <div class="fp-title"><i class="fa fa-sliders-h"></i> Filtros de Búsqueda</div>
                <div class="row align-items-end">
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Fecha Inicio</label>
                        <input type="date" id="fpFechaInicio" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Fecha Fin</label>
                        <input type="date" id="fpFechaFin" class="fp-input">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-user mr-1"></i>Empleado <small style="font-weight:400;text-transform:none;">(opcional)</small></label>
                        <select id="fpEmpleado" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-tag mr-1"></i>Rol <small style="font-weight:400;text-transform:none;">(opcional)</small></label>
                        <select id="fpRol" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-3 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnGenerar">
                                <i class="fa fa-search"></i> Generar Reporte
                            </button>
                            <button class="btn-limpiar" id="btnLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-toolbar">
                <div class="tab-title">
                    <i class="fa fa-clipboard-list" style="color:#7c3aed;"></i>
                    Reporte de Nómina de Comisiones
                </div>
                <div style="display:flex;gap:8px;">
                    <button class="btn-export" onclick="exportarExcel('nomina')">
                        <i class="fa fa-file-excel"></i> Exportar Excel
                    </button>
                    <button class="btn-export" style="background:#eff6ff;color:#1d4ed8;border-color:#93c5fd;" onclick="imprimirTabla('tab-nomina')">
                        <i class="fa fa-print"></i> Imprimir
                    </button>
                </div>
            </div>
            <div id="nominaInfo" style="display:none;background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:10px;padding:12px 16px;font-size:13px;color:#166534;margin-bottom:14px;">
                <i class="fa fa-info-circle mr-2"></i>
                Consolidado por <strong>empleado / mes</strong> utilizando acreditaciones reales ya generadas.
                Total del período: <strong id="nominaTotal">—</strong>
            </div>
            <div id="nominaEmptyState" class="empty-state">
                <i class="fa fa-clipboard-list"></i>
                <p>Seleccione un período y presione <strong>Generar Reporte</strong></p>
            </div>
            <div id="nominaTableWrap" style="display:none;">
                <table id="dtNomina" class="table table-hover table-sm w-100">
                    <thead>
                        <tr>
                            <th style="width:40px;">#</th>
                            <th>Empleado</th>
                            <th>Roles</th>
                            <th>Mes</th>
                            <th class="text-center">Facturas Comisionadas</th>
                            <th class="text-right">Comisión Total (L.)</th>
                            <th class="text-center" style="width:110px;">Detalle</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr style="font-weight:800;background:#f8fafc;">
                            <td colspan="6" class="text-right" style="padding-right:12px;">TOTAL PERÍODO:</td>
                            <td class="text-right monto-com" id="nominaFooterTotal">—</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-conciliadas" role="tabpanel">
            <div class="filter-panel mb-4">
                <div class="fp-title"><i class="fa fa-check-circle"></i> Filtro de Comisiones Conciliadas</div>
                <div class="row align-items-end">
                    <div class="col-md-4 col-sm-12 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar mr-1"></i>Período Conciliado</label>
                        <select id="ccPeriodo" class="form-control fp-input" style="width:100%;">
                            <option value="">Seleccione un período conciliado</option>
                        </select>
                    </div>
                    <div class="col-md-4 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnCcGenerar">
                                <i class="fa fa-search"></i> Cargar Período
                            </button>
                            <button class="btn-limpiar" id="btnCcLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-toolbar">
                <div class="tab-title">
                    <i class="fa fa-check-circle" style="color:#059669;"></i>
                    Resumen de Comisiones Conciliadas
                </div>
                <div>
                    <button class="btn-generar" id="btnCcExcelMasivo" style="padding:8px 14px;">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel Masivo
                    </button>
                </div>
            </div>

            <div id="ccEmptyState" class="empty-state">
                <i class="fa fa-check-circle"></i>
                <p>Seleccione un <strong>período conciliado</strong> para ver el resumen.</p>
            </div>

            <div id="ccResumenWrap" style="display:none;">
                <div id="ccKpis" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:14px;margin-bottom:20px;">
                    <div class="kpi-card kpi-purple">
                        <div class="kpi-icon"><i class="fa fa-wallet"></i></div>
                        <div class="kpi-label">Total Bruto</div>
                        <div class="kpi-value" id="ccTotalBruto">L. 0.00</div>
                        <div class="kpi-sub">Comisión conciliada del período</div>
                    </div>
                    <div class="kpi-card kpi-amber">
                        <div class="kpi-icon"><i class="fa fa-file-invoice-dollar"></i></div>
                        <div class="kpi-label">Retención Fuente</div>
                        <div class="kpi-value" id="ccTotalRetencion">L. 0.00</div>
                        <div class="kpi-sub">Penalizaciones por mora aplicadas al cierre</div>
                    </div>
                    <div class="kpi-card kpi-green">
                        <div class="kpi-icon"><i class="fa fa-money-bill-wave"></i></div>
                        <div class="kpi-label">Total Neto</div>
                        <div class="kpi-value" id="ccTotalNeto">L. 0.00</div>
                        <div class="kpi-sub">Monto final conciliado</div>
                    </div>
                    <div class="kpi-card kpi-blue">
                        <div class="kpi-icon"><i class="fa fa-users"></i></div>
                        <div class="kpi-label">Empleados</div>
                        <div class="kpi-value" id="ccTotalEmpleados">0</div>
                        <div class="kpi-sub"><span id="ccTotalFacturas">0</span> facturas conciliadas</div>
                    </div>
                </div>

                <div style="overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                    <table id="dtConciliadas" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Empleado</th>
                                <th>Rol Asignado</th>
                                <th class="text-center">Facturas Reales</th>
                                <th class="text-right">Total Comisión Conciliada</th>
                                <th>Fecha Conciliación</th>
                                <th>Conciliado Por</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="ccTableBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade show active" id="tab-proyecciones" role="tabpanel">
            <div class="filter-panel proy-filter-panel mb-4">
                <div class="proy-filter-heading">
                    <div class="fp-title"><i class="fa fa-chart-line"></i> Filtros de Proyección</div>
                    <span class="proy-filter-hint">
                        <i class="fa fa-calendar-check mr-1"></i>Se propone el último mes completo
                    </span>
                </div>
                <div class="proy-filter-grid">
                    <div class="proy-filter-field" id="proyFiltrosRangoInicioWrap">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Fecha Inicio</label>
                        <input type="date" id="proyFechaInicio" class="fp-input">
                    </div>

                    <div class="proy-filter-field" id="proyFiltrosRangoFinWrap">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Fecha Fin</label>
                        <input type="date" id="proyFechaFin" class="fp-input">
                    </div>

                    <div class="proy-filter-field">
                        <label class="filter-label"><i class="fa fa-user mr-1"></i>Usuario Activo</label>
                        <select id="proyUsuario" class="form-control" style="width:100%;"></select>
                    </div>

                    <div class="proy-filter-field">
                        <label class="filter-label"><i class="fa fa-tag mr-1"></i>Rol Para Calcular</label>
                        <select id="proyRol" class="form-control" style="width:100%;"></select>
                    </div>

                    <div class="proy-filter-actions">
                        <button class="btn-generar" id="btnProyGenerar"
                            @disabled(!($permisosProyeccion['simular'] ?? false))>
                            <i class="fa fa-search"></i> Generar Proyección
                        </button>
                        <button class="btn-limpiar" id="btnProyLimpiar">
                            <i class="fa fa-times"></i> Limpiar
                        </button>
                    </div>
                </div>
            </div>

            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px;margin-bottom:16px;">
                <ul class="nav nav-pills" id="proyWorkflowTabs" role="tablist" style="gap:6px;">
                    <li class="nav-item">
                        <a class="nav-link active" data-toggle="tab" href="#proy-sub-resumen" role="tab">
                            <i class="fa fa-chart-pie mr-1"></i> Resumen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#proy-sub-comisiones" role="tab">
                            <i class="fa fa-coins mr-1"></i> Comisiones proyectadas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#proy-sub-mora" role="tab">
                            <i class="fa fa-clock mr-1"></i> Mora global
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#proy-sub-exclusiones" role="tab">
                            <i class="fa fa-ban mr-1"></i> Exclusiones
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-toggle="tab" href="#proy-sub-cierre" role="tab">
                            <i class="fa fa-lock mr-1"></i> Cierre del período
                        </a>
                    </li>
                </ul>
            </div>

            <div class="tab-content" id="proyWorkflowContent">
                <div class="tab-pane fade show active" id="proy-sub-resumen" role="tabpanel">
            <div id="proyInfo" style="display:none;border-radius:10px;overflow:hidden;margin-bottom:14px;box-shadow:0 2px 8px rgba(0,0,0,.07);">

                {{-- Fila 1: Escala --}}
                <div style="background:#eff6ff;border:1.5px solid #bfdbfe;border-bottom:none;padding:12px 16px;font-size:13px;color:#1e3a8a;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#3b82f6;margin-bottom:6px;letter-spacing:.05em;">
                        <i class="fa fa-chart-line mr-1"></i> ESCALA (NUEVA POLÍTICA)
                    </div>
                    <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:center;">
                        <span><i class="fa fa-file-invoice mr-1"></i>Facturas proyectadas: <strong id="proyFacturas">0</strong></span>
                        <span><i class="fa fa-list mr-1"></i>Líneas de producto: <strong id="proyRegistros">0</strong></span>
                        <span><i class="fa fa-calculator mr-1"></i>Base unitaria total: <strong id="proyBaseUnitaria">L. 0.00</strong></span>
                        <span><i class="fa fa-coins mr-1"></i>Base comisionable: <strong id="proyBaseComisionable">L. 0.00</strong></span>
                        <span><i class="fa fa-money-bill-wave mr-1"></i><strong>Comisión Escala: <span id="proyComisionTotal" style="color:#059669;">L. 0.00</span></strong></span>
                        <span><i class="fa fa-minus-circle mr-1" style="color:#dc2626;"></i>Retención Mora: <strong id="proyRetencionMora" style="color:#dc2626;">L. 0.00</strong></span>
                        <span><i class="fa fa-exclamation-triangle mr-1"></i>Excluidas: <strong id="proyExcluidas">0</strong></span>
                    </div>
                </div>

                {{-- Fila 2: Política Anterior (se llena dinámicamente) --}}
                <div id="proyInfoPolitica" style="display:none;background:#faf5ff;border:1.5px solid #d8b4fe;border-top:none;border-bottom:none;padding:12px 16px;font-size:13px;color:#4c1d95;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#7c3aed;margin-bottom:6px;letter-spacing:.05em;">
                        <i class="fa fa-calculator mr-1"></i> POLÍTICA ANTERIOR
                    </div>
                    <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:center;">
                        <span><i class="fa fa-file-invoice mr-1"></i>Facturas elegibles: <strong id="polFacturas">0</strong></span>
                        <span><i class="fa fa-coins mr-1"></i>Base comisionable: <strong id="polBase">L. 0.00</strong></span>
                        <span><i class="fa fa-check-circle mr-1" style="color:#059669;"></i>Comisión no miselánea: <strong id="polComisionNoMisel" style="color:#059669;">L. 0.00</strong></span>
                        <span><i class="fa fa-tag mr-1" style="color:#d97706;"></i>Comisión miselánea: <strong id="polComisionMisel" style="color:#d97706;">L. 0.00</strong></span>
                        <span><i class="fa fa-calculator mr-1"></i><strong>Comisión Pol. Anterior: <span id="polComisionTotal" style="color:#7c3aed;">L. 0.00</span></strong></span>
                    </div>
                </div>

                {{-- Fila 3: Total combinado + botones --}}
                <div style="background:#1e293b;padding:12px 16px;font-size:13px;color:#fff;">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                        <div style="display:flex;gap:24px;flex-wrap:wrap;align-items:center;">
                            <span style="font-size:13px;">
                                <i class="fa fa-money-bill-wave mr-1" style="color:#34d399;"></i>
                                Comisión Escala: <strong style="color:#34d399;" id="resumenComisionEscala">L. 0.00</strong>
                            </span>
                            <span style="color:#94a3b8;">+</span>
                            <span style="font-size:13px;">
                                <i class="fa fa-calculator mr-1" style="color:#a78bfa;"></i>
                                Pol. Anterior: <strong style="color:#a78bfa;" id="resumenComisionPolitica">L. 0.00</strong>
                            </span>
                            <span style="color:#94a3b8;">=</span>
                            <span style="font-size:15px;font-weight:800;">
                                <i class="fa fa-equals mr-1" style="color:#fbbf24;"></i>
                                TOTAL COMISIÓN: <strong style="color:#fbbf24;" id="resumenComisionTotal">L. 0.00</strong>
                            </span>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button class="btn-export" type="button" style="background:#ecfdf5;color:#065f46;border-color:#6ee7b7;" onclick="exportarFacturasProyectadasExcel()">
                                <i class="fa fa-file-excel-o"></i> Excel Todas las Facturas
                            </button>
                            <button class="btn-export" type="button" style="background:#fff;color:#1e293b;" onclick="exportarProyeccionesExcel('proyectadas')">
                                <i class="fa fa-file-excel-o"></i> Excel Proyectadas
                            </button>
                            @if(auth()->id() === 2)
                            <button class="btn-export" type="button" style="background:#eef2ff;color:#3730a3;border-color:#c7d2fe;" onclick="exportarProyeccionesExcel15()" title="Solo visible para Yefry Ortiz">
                                <i class="fa fa-file-excel-o"></i> Excel Proyectadas (Especial 15%)
                            </button>
                            @endif
                            <button class="btn-export" type="button" style="background:#fff1f2;color:#9f1239;border-color:#fecdd3;" onclick="exportarProyeccionesExcel('excluidas')">
                                <i class="fa fa-file-excel-o"></i> Excel Excluidas
                            </button>
                            <button class="btn-export" type="button" style="background:#fff7ed;color:#9a3412;border-color:#fdba74;" onclick="exportarProyeccionesNomina()">
                                <i class="fa fa-file-excel-o"></i> Descargar Nómina Proyectada
                            </button>
                        </div>
                    </div>
                </div>

            </div>

            <div id="proyEmptyState" class="empty-state">
                <i class="fa fa-chart-line"></i>
                <p>Seleccione rango y usuario para generar la <strong>Proyección Unificada</strong></p>
            </div>

            <div id="proyWorkflowSummary" style="display:none;">
                <div id="proyEstadoComisionResumen" class="alert alert-secondary mb-3">
                    <strong>ESTADO: SIN GESTIONAR.</strong> Esta simulación todavía no se ha guardado como comisión preliminar.
                </div>
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <div style="background:#fff;border:1px solid #bfdbfe;border-radius:10px;padding:16px;height:100%;">
                            <div class="filter-label">Comisión base proyectada</div>
                            <strong id="proyFlujoComisionBase" style="font-size:20px;color:#1d4ed8;">L. 0.00</strong>
                            <small class="text-muted d-block">
                                Deducción por mora global: <strong id="proyFlujoDescuentoMora">Pendiente</strong>
                            </small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div style="background:#fff;border:1px solid #fecaca;border-radius:10px;padding:16px;height:100%;">
                            <div class="filter-label">Penalización potencial este corte</div>
                            <strong id="proyFlujoMora" style="font-size:20px;color:#dc2626;">L. 0.00</strong>
                            <small class="text-muted d-block">Antes de la decisión sobre la cartera histórica.</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div style="background:#fff;border:1px solid #fde68a;border-radius:10px;padding:16px;height:100%;">
                            <div class="filter-label">Deuda anterior del asesor</div>
                            <strong id="proyFlujoDeuda" style="font-size:20px;color:#b45309;">L. 0.00</strong>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div style="background:#fff;border:1px solid #bbf7d0;border-radius:10px;padding:16px;height:100%;">
                            <div class="filter-label">Comisión preliminar</div>
                            <strong id="proyFlujoComisionFinal" style="font-size:20px;color:#047857;">Pendiente</strong>
                        </div>
                    </div>
                </div>
                <div id="proyFlujoAviso" class="alert alert-info mb-0"></div>
            </div>
                </div>

                <div class="tab-pane fade" id="proy-sub-comisiones" role="tabpanel">
            <div id="proyTableWrap" style="display:none;">
                <div style="overflow-x:auto;">
                    <table id="dtProyecciones" class="table table-hover table-sm w-100">
                        <thead>
                            <tr>
                                <th>Fecha Pago</th>
                                <th>Fecha Creación Factura</th>
                                <th>Factura</th>
                                <th style="min-width:340px;">Producto</th>
                                <th style="min-width:220px;">Cliente</th>
                                <th>Escala Cliente</th>
                                <th class="text-center" style="min-width:110px;">Escala</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Precio Ingresado</th>
                                <th class="text-right">Precio Seleccionado</th>
                                <th>Rol Comisión</th>
                                <th>Usuario</th>
                                <th class="text-right">Base Comisionable Unitaria</th>
                                <th class="text-right">Base Comisionable</th>
                                <th class="text-right">% Promedio</th>
                                <th class="text-right">Comisión Bruta</th>
                                <th class="text-right">Retención Mora</th>
                                <th class="text-right">Comisión Neta</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div id="proyExcluidasWrap" style="display:none;margin-top:18px;">
                <div class="tab-toolbar" style="margin-bottom:10px;">
                    <div class="tab-title" style="color:#991b1b;">
                        <i class="fa fa-exclamation-triangle" style="color:#dc2626;"></i>
                        Facturas excluidas de comisión
                    </div>
                    <button class="btn-export" type="button" style="background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;" onclick="redirigirCalculoPoliticaAnterior()">
                        <i class="fa fa-calculator"></i> Calcular
                    </button>
                </div>
                <div style="overflow-x:auto;border:1px solid #fecaca;border-radius:10px;background:#fff;">
                    <table id="dtProyeccionesExcluidas" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Fecha Pago</th>
                                <th>Fecha Creación Factura</th>
                                <th>Factura</th>
                                <th style="min-width:280px;">Producto</th>
                                <th>Cant. Vendida</th>
                                <th>Cant. Devuelta</th>
                                <th>Cant. Neta</th>
                                <th>Cliente</th>
                                <th>Categoría Precio</th>
                                <th>Rol Comisión</th>
                                <th>Usuario</th>
                                <th>Razón No Comisionable</th>
                                <th>Detalle Técnico</th>
                            </tr>
                        </thead>
                        <tbody id="proyExcluidasBody"></tbody>
                    </table>
                </div>
            </div>

            {{-- Resultado automático de Política Anterior --}}
            <div id="proyPoliticaAnteriorResult" style="display:none;margin-top:18px;"></div>

            {{-- Sección inline Política Anterior --}}
            <div id="seccionPoliticaAnterior" style="display:none;margin-top:24px;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.08);">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 18px;background:linear-gradient(135deg,#1e3a5f,#2563eb);color:#fff;">
                    <div style="font-size:15px;font-weight:700;">
                        <i class="fa fa-calculator mr-2"></i> Comisión por Política Anterior
                    </div>
                    <button type="button" style="background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);color:#fff;border-radius:6px;padding:4px 12px;font-size:12px;cursor:pointer;" onclick="$('#seccionPoliticaAnterior').hide();$('#iframePoliticaAnterior').attr('src','');$('#proyExcluidasWrap').show();">
                        <i class="fa fa-times mr-1"></i> Cerrar
                    </button>
                </div>
                <iframe id="iframePoliticaAnterior" src="" style="width:100%;height:90vh;border:1px solid #e2e8f0;border-radius:0 0 12px 12px;display:block;"></iframe>
            </div>
                </div>

                <div class="tab-pane fade" id="proy-sub-mora" role="tabpanel">
                    <div class="filter-panel mb-3">
                        <div class="fp-title"><i class="fa fa-clock"></i> Parámetros de la simulación de mora</div>
                        <div class="row align-items-end">
                            <div class="col-md-3 col-sm-6 mb-2">
                                <label class="filter-label">Fecha de corte de cartera</label>
                                <input type="date" id="proyFechaCorteMora" class="fp-input" readonly>
                                <small class="text-muted d-block mt-1">
                                    Día hasta el que se revisan saldos, vencimientos y días de mora.
                                </small>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-2">
                                <label class="filter-label">Corte histórico por emisión</label>
                                <input type="date" id="proyCorteHistorico" class="fp-input" value="2026-12-01">
                                <small class="text-muted d-block mt-1">
                                    Emitidas antes de esta fecha son históricas; desde esta fecha son corrientes.
                                </small>
                            </div>
                            <div class="col-md-2 col-sm-6 mb-2">
                                <label class="filter-label">Porcentaje</label>
                                <input type="number" id="proyPorcentajeMora" class="fp-input" value="1" min="0.01" max="100" step="0.01">
                                <small class="text-muted d-block mt-1">
                                    Tasa usada para calcular la penalización sobre el saldo vencido.
                                </small>
                            </div>
                            <div class="col-md-4 col-sm-12 mb-2">
                                <button type="button" class="btn-generar" id="btnProyRecalcularMora"
                                    @disabled(!($permisosProyeccion['simular'] ?? false))>
                                    <i class="fa fa-sync-alt"></i> Recalcular simulación
                                </button>
                            </div>
                        </div>
                    </div>
                    <div id="proyMoraStatus" class="alert alert-secondary">
                        Genere una proyección para calcular la mora global al cierre del período.
                    </div>
                    <div id="proyDecisionHistoricaAccion" class="mb-3" style="display:none;">
                        <button type="button" id="btnProyDecisionHistorica" class="btn btn-warning">
                            <i class="fa fa-balance-scale"></i>
                            <span id="proyDecisionHistoricaTexto">Decidir si aplicar la mora</span>
                        </button>
                        <small class="text-muted d-block mt-1">
                            Define si la penalización histórica se aplica a la comisión de este corte.
                            No elimina las facturas vencidas.
                        </small>
                    </div>
                    <div id="proyMoraKpis" class="row" style="display:none;">
                        <div class="col-md-3 mb-3">
                            <div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;height:100%;">
                                <span class="filter-label">Facturas vencidas</span><br>
                                <strong id="proyMoraFacturas">0</strong>
                                <button type="button" id="btnProyDescargarFacturasMora" class="btn btn-outline-success btn-sm float-right" disabled>
                                    <i class="fa fa-file-excel-o"></i> Descargar
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3"><div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;"><span class="filter-label">Saldo vencido</span><br><strong id="proyMoraSaldo">L. 0.00</strong></div></div>
                        <div class="col-md-3 mb-3"><div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;"><span class="filter-label">Penalización potencial</span><br><strong id="proyMoraPotencial">L. 0.00</strong></div></div>
                        <div class="col-md-3 mb-3"><div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;"><span class="filter-label">Después de exclusiones</span><br><strong id="proyMoraAutorizada">L. 0.00</strong></div></div>
                    </div>
                    <div id="proyDeudaAsesorWrap" style="display:none;margin-bottom:18px;">
                        <div class="alert alert-info py-2">
                            <strong>Cuenta del asesor:</strong> esta deuda es distinta del saldo vencido de los clientes.
                            Resume penalizaciones ya cerradas y pendientes de aplicar.
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div style="border:1px solid #fcd34d;border-radius:10px;padding:14px;height:100%;">
                                    <span class="filter-label">Deuda acumulada actual</span><br>
                                    <strong id="proyDeudaAcumulada">L. 0.00</strong>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div style="border:1px solid #fca5a5;border-radius:10px;padding:14px;height:100%;">
                                    <span class="filter-label">Penalización considerada este corte</span><br>
                                    <strong id="proyDeudaNueva">L. 0.00</strong>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div style="border:1px solid #c4b5fd;border-radius:10px;padding:14px;height:100%;">
                                    <span class="filter-label">Deuda proyectada antes de comisión</span><br>
                                    <strong id="proyDeudaProyectada">L. 0.00</strong>
                                </div>
                            </div>
                        </div>
                        <div id="proyHistorialDeudaEmpty" class="text-muted small" style="display:none;">
                            Todavía no existen movimientos cerrados de deuda para este asesor.
                        </div>
                        <div id="proyHistorialDeudaTable" style="display:none;overflow-x:auto;">
                            <h6 style="font-weight:800;">Evolución mensual de la deuda</h6>
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Período</th>
                                        <th class="text-right">Saldo inicial</th>
                                        <th class="text-right">Penalización generada</th>
                                        <th class="text-right">Aplicada a comisión</th>
                                        <th class="text-right">Ajustes netos</th>
                                        <th class="text-right">Saldo final</th>
                                    </tr>
                                </thead>
                                <tbody id="proyHistorialDeudaBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div id="proyMoraTableWrap" style="display:none;overflow-x:auto;">
                        <table id="dtProyMora" class="table table-hover table-sm w-100">
                            <thead><tr>
                                <th>Asesor histórico</th>
                                <th>Estado</th>
                                <th class="text-right">Facturas</th>
                                <th class="text-right">Clientes</th>
                                <th class="text-right">Saldo vencido</th>
                                <th class="text-right">Penalización potencial</th>
                                <th class="text-right">Excluida</th>
                                <th class="text-right">Autorizable</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="proy-sub-exclusiones" role="tabpanel">
                    <div id="proyEstadoComisionBanner" class="alert alert-secondary">
                        Genere una proyección para consultar el estado oficial de la comisión.
                    </div>
                    <div class="alert alert-info">
                        <strong>Simulación de lectura.</strong> Aquí se muestran las exclusiones globales y las del período aplicadas a la mora. En esta fase no se crean, revocan ni eliminan registros.
                    </div>
                    <div id="proyExclusionesDecision" class="alert alert-secondary" style="display:none;"></div>
                    <div id="proyDecisionHistoricaDetalle" style="display:none;border:1px solid #fde68a;border-radius:10px;overflow:hidden;margin-bottom:16px;">
                        <div style="background:#fffbeb;padding:10px 14px;font-weight:800;color:#92400e;">
                            <i class="fa fa-balance-scale mr-1"></i> Decisión aplicada sobre la cartera histórica
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    <tr>
                                        <th style="width:24%;">Decisión</th>
                                        <td id="proyDecisionDetalleDecision">—</td>
                                        <th style="width:24%;">Versión</th>
                                        <td id="proyDecisionDetalleVersion">—</td>
                                    </tr>
                                    <tr>
                                        <th>Mora histórica potencial</th>
                                        <td id="proyDecisionDetallePotencial">—</td>
                                        <th>Mora histórica aplicada</th>
                                        <td id="proyDecisionDetalleAplicada">—</td>
                                    </tr>
                                    <tr>
                                        <th>Mora corriente aplicada</th>
                                        <td id="proyDecisionDetalleCorriente">—</td>
                                        <th>Registrada por</th>
                                        <td id="proyDecisionDetalleUsuario">—</td>
                                    </tr>
                                    <tr>
                                        <th>Fecha</th>
                                        <td id="proyDecisionDetalleFecha">—</td>
                                        <th>Motivo</th>
                                        <td id="proyDecisionDetalleMotivo">—</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div id="proyExclusionesMoraEmpty" class="empty-state">
                        <i class="fa fa-ban"></i>
                        <p>No hay una simulación cargada.</p>
                    </div>
                    <div id="proyExclusionesMoraWrap" style="display:none;overflow-x:auto;">
                        <table id="dtProyExclusionesMora" class="table table-hover table-sm w-100">
                            <thead><tr>
                                <th>Estado</th>
                                <th>Alcance</th>
                                <th>Objeto</th>
                                <th>Período</th>
                                <th>Factura / Cliente</th>
                                <th>Facturas futuras</th>
                                <th>Motivo</th>
                                <th>Registrada por</th>
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>

                <div class="tab-pane fade" id="proy-sub-cierre" role="tabpanel">
                    <div class="alert alert-warning">
                        <strong>Flujo oficial de dos estados:</strong> la comisión preliminar congela toda la evidencia y reserva las participaciones del asesor. El cierre la convierte en comisión cerrada.
                    </div>
                    <div class="row">
                        <div class="col-lg-7 mb-3">
                            <div style="border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                                <h6 style="font-weight:800;">Lista de preparación</h6>
                                <div id="proyCierreChecklist"></div>
                            </div>
                        </div>
                        <div class="col-lg-5 mb-3">
                            <div style="border:1px solid #e2e8f0;border-radius:10px;padding:16px;">
                                <h6 style="font-weight:800;">Resultado preliminar del asesor</h6>
                                <div class="d-flex justify-content-between"><span>Comisión base</span><strong id="proyCierreComisionBase">L. 0.00</strong></div>
                                <div class="d-flex justify-content-between"><span>Deuda anterior</span><strong id="proyCierreDeudaAnterior">Pendiente</strong></div>
                                <div class="d-flex justify-content-between"><span>Mora histórica potencial</span><strong id="proyCierreMoraHistoricaPotencial">Pendiente</strong></div>
                                <div class="d-flex justify-content-between"><span>Mora histórica aplicada</span><strong id="proyCierreMoraHistoricaAplicada">Pendiente</strong></div>
                                <div class="d-flex justify-content-between"><span>Mora corriente aplicada</span><strong id="proyCierreMoraCorriente">Pendiente</strong></div>
                                <div class="d-flex justify-content-between"><span>Total deuda + mora aplicada</span><strong id="proyCierreCargo">Pendiente</strong></div>
                                <hr>
                                <div class="d-flex justify-content-between"><span>Comisión a pagar</span><strong id="proyCierreComisionFinal">Pendiente</strong></div>
                                <div class="d-flex justify-content-between"><span>Saldo a trasladar</span><strong id="proyCierrePendiente">Pendiente</strong></div>
                                <button type="button" id="btnProyGuardarBorrador" class="btn btn-primary btn-block mt-3" disabled>
                                    <i class="fa fa-save"></i> Guardar comisión preliminar
                                </button>
                                <button type="button" id="btnProyVerificarCambios" class="btn btn-outline-primary btn-block mt-2" disabled>
                                    <i class="fa fa-sync-alt"></i> Verificar cambios posteriores
                                </button>
                                <div id="proyVerificacionEstado" class="alert alert-secondary mt-3 mb-0" style="display:none;"></div>
                                <button type="button" id="btnProyPrepararCierre" class="btn btn-danger btn-block mt-3" disabled>
                                    <i class="fa fa-lock"></i> Cerrar comisión
                                </button>
                                <div id="proyCierreEstado" class="alert alert-success mt-3 mb-0" style="display:none;"></div>
                                <button type="button" id="btnProyMarcarPagada" class="btn btn-success btn-block mt-2" style="display:none;">
                                    <i class="fa fa-money-check"></i> Marcar comisión como pagada
                                </button>
                                <button type="button" id="btnProySolicitarReapertura" class="btn btn-outline-warning btn-block mt-2" style="display:none;">
                                    <i class="fa fa-file-signature"></i> Solicitar reapertura
                                </button>
                                <button type="button" id="btnProyAutorizarReapertura" class="btn btn-warning btn-block mt-2" style="display:none;">
                                    <i class="fa fa-lock-open"></i> Autorizar reapertura
                                </button>
                                <button type="button" id="btnProyRegistrarAjuste" class="btn btn-outline-primary btn-block mt-2" style="display:none;">
                                    <i class="fa fa-balance-scale"></i> Registrar ajuste posterior
                                </button>
                                <button type="button" id="btnProyDescargarAnexoMora" class="btn btn-outline-success btn-block mt-2" style="display:none;">
                                    <i class="fa fa-file-excel-o"></i> Descargar anexo de aplicación de mora
                                </button>
                            </div>
                        </div>
                    </div>
                    <div id="proyRevisionPanel" style="display:none;">
                        <div class="row">
                            <div class="col-lg-6 mb-3">
                                <div style="border:1px solid #bfdbfe;border-radius:10px;padding:16px;height:100%;">
                                    <h6 style="font-weight:800;color:#1d4ed8;">Snapshot oficial</h6>
                                    <div id="proyRevisionSnapshot" class="small text-muted"></div>
                                </div>
                            </div>
                            <div class="col-lg-6 mb-3">
                                <div style="border:1px solid #fecaca;border-radius:10px;padding:16px;height:100%;">
                                    <h6 style="font-weight:800;color:#b91c1c;">Diferencias posteriores</h6>
                                    <div id="proyRevisionDiferencias" class="small text-muted"></div>
                                </div>
                            </div>
                            <div class="col-lg-6 mb-3">
                                <div style="border:1px solid #fde68a;border-radius:10px;padding:16px;height:100%;">
                                    <h6 style="font-weight:800;color:#92400e;">Estado del asesor proyectado</h6>
                                    <div id="proyRevisionInactivos" class="small text-muted"></div>
                                </div>
                            </div>
                            <div class="col-lg-6 mb-3">
                                <div style="border:1px solid #ddd6fe;border-radius:10px;padding:16px;height:100%;">
                                    <h6 style="font-weight:800;color:#6d28d9;">Exclusiones congeladas</h6>
                                    <div id="proyRevisionExclusiones" class="small text-muted"></div>
                                </div>
                            </div>
                            <div class="col-12 mb-3">
                                <div style="border:1px solid #d1fae5;border-radius:10px;padding:16px;">
                                    <h6 style="font-weight:800;color:#047857;">Historial de estados</h6>
                                    <div id="proyRevisionHistorial" class="small text-muted"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <div class="tab-pane fade" id="tab-revision-facturas" role="tabpanel">
            <div class="filter-panel mb-4">
                <div class="fp-title"><i class="fa fa-search"></i> Filtros de Revisión de Facturas</div>
                <div class="row align-items-end">
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Fecha Pago Inicio</label>
                        <input type="date" id="revFechaInicio" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Fecha Pago Fin</label>
                        <input type="date" id="revFechaFin" class="fp-input">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-user mr-1"></i>Usuario Activo</label>
                        <select id="revUsuario" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-tag mr-1"></i>Rol Comisionable Activo</label>
                        <select id="revRol" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-2 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnRevGenerar">
                                <i class="fa fa-search"></i> Generar
                            </button>
                            <button class="btn-limpiar" id="btnRevLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="revInfo" style="display:none;background:#f8fafc;border:1.5px solid #cbd5e1;border-radius:10px;padding:12px 16px;font-size:13px;color:#0f172a;margin-bottom:14px;">
                <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:center;">
                    <span><i class="fa fa-file-invoice mr-1"></i>Facturas: <strong id="revFacturas">0</strong></span>
                    <span><i class="fa fa-list mr-1"></i>Registros Factura: <strong id="revRegistrosFactura">0</strong></span>
                    <span><i class="fa fa-cubes mr-1"></i>Registros Producto: <strong id="revRegistrosProducto">0</strong></span>
                    <span><i class="fa fa-money mr-1"></i>Monto Abonado Total: <strong id="revMontoAbonado">L. 0.00</strong></span>
                </div>
            </div>

            <div id="revEmptyState" class="empty-state">
                <i class="fa fa-search"></i>
                <p>Seleccione filtros y presione <strong>Generar</strong> para revisar facturas con <strong>estado_cerrado = 0</strong> y <strong>saldo = 0</strong>.</p>
            </div>

            <div id="revFacturaWrap" style="display:none;">
                <div class="tab-toolbar" style="margin-bottom:10px;">
                    <div class="tab-title">
                        <i class="fa fa-file-invoice" style="color:#0284c7;"></i>
                        Reporte Factura por Factura
                    </div>
                    <button class="btn-export" type="button" onclick="exportarRevisionFacturasExcel('facturas')">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel Facturas
                    </button>
                </div>
                <div style="overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                    <table id="dtRevFacturas" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Fecha Pago</th>
                                <th>Fecha Creación Factura</th>
                                <th>Factura</th>
                                <th>Aplicación Pago ID</th>
                                <th>Cliente</th>
                                <th>Escala Cliente</th>
                                <th>Capacidad</th>
                                <th>Rol</th>
                                <th>Usuario</th>
                                <th class="text-right">Saldo</th>
                                <th class="text-right">Abonado</th>
                                <th class="text-center"># Abonos</th>
                                <th>Último Abono</th>
                                <th class="text-right">SubTotal Factura</th>
                                <th class="text-right">Total Factura</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div id="revProductoWrap" style="display:none;margin-top:18px;">
                <div class="tab-toolbar" style="margin-bottom:10px;">
                    <div class="tab-title">
                        <i class="fa fa-cubes" style="color:#059669;"></i>
                        Reporte Producto por Producto
                    </div>
                    <button class="btn-export" type="button" onclick="exportarRevisionFacturasExcel('productos')">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel Productos
                    </button>
                </div>
                <div style="overflow-x:auto;border:1px solid #d1fae5;border-radius:10px;background:#fff;">
                    <table id="dtRevProductos" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Fecha Pago</th>
                                <th>Factura</th>
                                <th>Cliente</th>
                                <th>Capacidad</th>
                                <th>Rol</th>
                                <th>Usuario</th>
                                <th>Producto</th>
                                <th>Categoría Precio</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Precio Unidad</th>
                                <th class="text-right">Precio Seleccionado</th>
                                <th class="text-right">Base Unitaria</th>
                                <th class="text-right">Base Precio Seleccionado</th>
                                <th class="text-right">% Comisión</th>
                                <th class="text-right">Comisión Proyectada</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB 5: FACTURA POR ACTOR --}}
        <div class="tab-pane fade" id="tab-factura-actor" role="tabpanel">
            <div class="filter-panel mb-4">
                <div class="fp-title"><i class="fa fa-users"></i> Filtros — Factura por Actor</div>
                <div class="row align-items-end">
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Desde</label>
                        <input type="date" id="faDesde" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Hasta</label>
                        <input type="date" id="faHasta" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-user-tie mr-1"></i>Asesor Comercial</label>
                        <select id="faAsesor" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-headset mr-1"></i>Tele Asesor</label>
                        <select id="faTeleasesor" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-truck mr-1"></i>Gestor de Entregas</label>
                        <select id="faGestor" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-2 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnFaGenerar">
                                <i class="fa fa-search"></i> Buscar
                            </button>
                            <button class="btn-limpiar" id="btnFaLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="faKpis" style="display:none;background:#f8fafc;border:1.5px solid #cbd5e1;border-radius:10px;padding:12px 16px;font-size:13px;color:#0f172a;margin-bottom:14px;">
                <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:center;">
                    <span><i class="fa fa-file-invoice mr-1"></i>Facturas: <strong id="faTotalFacturas">0</strong></span>
                    <span><i class="fa fa-money mr-1"></i>Subtotal: <strong id="faTotalSubtotal">L. 0.00</strong></span>
                    <span><i class="fa fa-percent mr-1"></i>ISV: <strong id="faTotalIsv">L. 0.00</strong></span>
                    <span><i class="fa fa-check-circle mr-1" style="color:#059669;"></i>Total: <strong id="faTotalTotal">L. 0.00</strong></span>
                </div>
            </div>

            <div id="faEmptyState" class="empty-state">
                <i class="fa fa-users"></i>
                <p>Seleccione un período y presione <strong>Buscar</strong> para ver las facturas cerradas por actor.</p>
            </div>

            <div id="faTableWrap" style="display:none;">
                <div class="tab-toolbar" style="margin-bottom:10px;">
                    <div class="tab-title">
                        <i class="fa fa-file-invoice" style="color:#7c3aed;"></i>
                        Facturas Cerradas por Actor
                    </div>
                    <button class="btn-export" type="button" onclick="exportarFacturaActorExcel()">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel
                    </button>
                </div>
                <div style="overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                    <table id="dtFacturaActor" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>N° Factura (CAI)</th>
                                <th>Asesor Comercial</th>
                                <th>Tele Asesor</th>
                                <th>Gestor de Entregas</th>
                                <th>Fecha Creación</th>
                                <th>Fecha Último Pago</th>
                                <th>Tipo Factura</th>
                                <th>Política</th>
                                <th class="text-right">Subtotal</th>
                                <th class="text-right">ISV</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB CUADRE LIBRO DE COBROS --}}
        <div class="tab-pane fade" id="tab-cuadre-cobros" role="tabpanel">
            <div class="filter-panel mb-4">
                <div class="fp-title"><i class="fa fa-balance-scale"></i> Cuadre — Libro de Cobros vs Base Comisionable</div>
                <div class="row align-items-end">
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Fecha Inicio</label>
                        <input type="date" id="cuadreDesde" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Fecha Fin</label>
                        <input type="date" id="cuadreHasta" class="fp-input">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-briefcase mr-1"></i>Vendedor</label>
                        <select id="cuadreVendedor" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-3 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnCuadreGenerar"
                                @disabled(!($permisosProyeccion['auditoria'] ?? false))>
                                <i class="fa fa-balance-scale"></i> Generar Cuadre
                            </button>
                            <button class="btn-limpiar" id="btnCuadreLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="cuadreInfo" style="display:none;background:#fff7ed;border:1.5px solid #fed7aa;border-radius:10px;padding:14px 18px;font-size:13px;margin-bottom:14px;">

                {{-- Ecuación principal siempre exacta --}}
                <div style="background:#f0fdf4;border:1.5px solid #86efac;border-radius:8px;padding:10px 16px;margin-bottom:14px;font-size:13px;color:#14532d;">
                    <i class="fa fa-check-circle mr-1" style="color:#16a34a;"></i>
                    <strong>Ecuación que siempre cuadra:</strong>
                    &nbsp;Cobrado Sin ISV &nbsp;<strong>+</strong>&nbsp; ISV Cobrado &nbsp;<strong>=</strong>&nbsp; Total Cobrado (Libro)
                    &nbsp;&nbsp;|&nbsp;&nbsp;
                    <span id="cuadreEcuacion" style="font-family:monospace;font-weight:700;">— + — = —</span>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:12px;">
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:2px solid #86efac;">
                        <div style="font-size:11px;color:#15803d;text-transform:uppercase;font-weight:700;">① Total Cobrado (Libro)</div>
                        <div style="font-size:18px;font-weight:800;color:#059669;" id="cuadreTotalCobrado">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">SUM(monto_abonado) en el rango · incluye ISV</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #bfdbfe;">
                        <div style="font-size:11px;color:#1d4ed8;text-transform:uppercase;font-weight:600;">② Cobrado Sin ISV</div>
                        <div style="font-size:18px;font-weight:800;color:#0284c7;" id="cuadreCobradoSinIsv">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">abono × (subtotal / total) por factura</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #fde68a;">
                        <div style="font-size:11px;color:#b45309;text-transform:uppercase;font-weight:600;">③ ISV Cobrado</div>
                        <div style="font-size:18px;font-weight:800;color:#d97706;" id="cuadreIsvCobrado">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">abono × (isv / total) · ② + ③ = ①</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #e9d5ff;">
                        <div style="font-size:11px;color:#7c3aed;text-transform:uppercase;font-weight:600;">SubTotal Facturas</div>
                        <div style="font-size:18px;font-weight:800;color:#7c3aed;" id="cuadreSubTotalFacturas">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">Valor total de las facturas (no lo cobrado)</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #fde68a;">
                        <div style="font-size:11px;color:#92400e;text-transform:uppercase;font-weight:600;">Brecha por Parciales</div>
                        <div style="font-size:18px;font-weight:800;color:#b45309;" id="cuadreBrechaParciales">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">SubTotal Fact. − Cobrado Sin ISV (no cobrado aún)</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #e2e8f0;">
                        <div style="font-size:11px;color:#64748b;text-transform:uppercase;font-weight:600;">Facturas en Rango</div>
                        <div style="font-size:18px;font-weight:800;color:#1e293b;" id="cuadreFacturasRango">0</div>
                        <div style="font-size:11px;color:#64748b;"><span id="cuadreFacturasCompletas">0</span> completamente pagadas</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #e2e8f0;">
                        <div style="font-size:11px;color:#64748b;text-transform:uppercase;font-weight:600;">Base Comisionable</div>
                        <div style="font-size:18px;font-weight:800;color:#4f46e5;" id="cuadreBaseComisionable">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">Cantidad × precio (productos parametrizados)</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:2px solid #c7d2fe;">
                        <div style="font-size:11px;color:#4338ca;text-transform:uppercase;font-weight:700;">Base Comisionable ≈ Proyección ✓</div>
                        <div style="font-size:18px;font-weight:800;color:#4338ca;" id="cuadreBaseComisionableCierre">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;"><span id="cuadreFacturasCierre">0</span> facturas con AP cerrada en rango · debe coincidir con Proyección</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #e2e8f0;">
                        <div style="font-size:11px;color:#64748b;text-transform:uppercase;font-weight:600;">Diferencia (② − Base)</div>
                        <div style="font-size:18px;font-weight:800;" id="cuadreDiferencia">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">Parciales + sin escala + excluidos</div>
                    </div>
                </div>
                <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:8px 12px;font-size:12px;color:#78350f;">
                    <i class="fa fa-info-circle mr-1"></i>
                    <strong>SubTotal Facturas ≠ Cobrado Sin ISV</strong> porque el subtotal es el valor <em>total</em> de la factura,
                    no lo cobrado en el rango. La diferencia entre ambos (Brecha por Parciales) son facturas con abonos
                    fuera del rango o aún pendientes de cobro.
                </div>
            </div>

            <div id="cuadreEmptyState" class="empty-state">
                <i class="fa fa-balance-scale"></i>
                <p>Seleccione rango de fechas y vendedor, luego presione <strong>Generar Cuadre</strong></p>
            </div>

            <div id="cuadreTableWrap" style="display:none;">
                <div class="tab-toolbar" style="margin-bottom:10px;">
                    <div class="tab-title">
                        <i class="fa fa-table" style="color:#ea580c;"></i>
                        Detalle por Factura
                    </div>
                    <button class="btn-export" type="button" onclick="exportarCuadreExcel()">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel
                    </button>
                </div>
                <div style="overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                    <table id="dtCuadre" class="table table-hover table-sm w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Factura</th>
                                <th>Cliente</th>
                                <th>Vendedor</th>
                                <th>Facturador</th>
                                <th>Fecha Cierre AP</th>
                                <th class="text-right">Total Cobrado</th>
                                <th class="text-right">Cobrado Sin ISV</th>
                                <th class="text-right">ISV Cobrado</th>
                                <th class="text-right">SubTotal Factura</th>
                                <th class="text-right">Saldo Pendiente</th>
                                <th class="text-center">Estado Pago</th>
                                <th class="text-right">Base Comisionable</th>
                                <th class="text-right">Diferencia</th>
                                <th style="min-width:260px;">Razones Diferencia</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                        <tfoot>
                            <tr style="font-weight:800;background:#f8fafc;font-size:12px;">
                                <td colspan="5" class="text-right" style="padding-right:8px;">TOTALES:</td>
                                <td class="text-right" id="cuadreFootCobrado">—</td>
                                <td class="text-right" id="cuadreFootCobradoSinIsv">—</td>
                                <td colspan="3"></td>
                                <td></td>
                                <td class="text-right" id="cuadreFootBase">—</td>
                                <td class="text-right" id="cuadreFootDif">—</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        {{-- TAB: AUDITORÍA CONTABLE --}}
        <div class="tab-pane fade" id="tab-auditoria" role="tabpanel">
            <div class="filter-panel mb-4" style="border-left:4px solid #dc2626;">
                <div class="fp-title" style="color:#dc2626;"><i class="fa fa-search-dollar"></i> Auditoría Contable — Libro de Cobros vs Comisiones</div>
                <div class="row align-items-end">
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-alt mr-1"></i>Fecha Inicio</label>
                        <input type="date" id="audDesde" class="fp-input">
                    </div>
                    <div class="col-md-2 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-calendar-check mr-1"></i>Fecha Fin</label>
                        <input type="date" id="audHasta" class="fp-input">
                    </div>
                    <div class="col-md-3 col-sm-6 mb-2">
                        <label class="filter-label"><i class="fa fa-briefcase mr-1"></i>Vendedor</label>
                        <select id="audVendedor" class="form-control" style="width:100%;"></select>
                    </div>
                    <div class="col-md-3 col-sm-12 mb-2">
                        <label class="filter-label">&nbsp;</label>
                        <div style="display:flex;gap:8px;">
                            <button class="btn-generar" id="btnAudGenerar" style="background:#dc2626;"
                                @disabled(!($permisosProyeccion['auditoria'] ?? false))>
                                <i class="fa fa-search-dollar"></i> Auditar
                            </button>
                            <button class="btn-limpiar" id="btnAudLimpiar">
                                <i class="fa fa-times"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="audEmptyState" class="empty-state">
                <i class="fa fa-search-dollar" style="color:#dc2626;"></i>
                <p>Seleccione rango y vendedor para auditar las facturas del <strong>Libro de Cobros</strong> contra <strong>Comisiones</strong>.</p>
            </div>

            <div id="audKpis" style="display:none;margin-bottom:16px;">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:10px;">
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:2px solid #86efac;">
                        <div style="font-size:11px;color:#15803d;font-weight:700;text-transform:uppercase;">Total Cobrado (Libro)</div>
                        <div style="font-size:20px;font-weight:800;color:#059669;" id="audTotalCobrado">L. 0.00</div>
                        <div style="font-size:11px;color:#64748b;">SUM(abonos) en el rango</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #e2e8f0;">
                        <div style="font-size:11px;color:#64748b;font-weight:600;text-transform:uppercase;">Facturas en Rango</div>
                        <div style="font-size:20px;font-weight:800;color:#1e293b;" id="audTotalFacturas">0</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #bbf7d0;">
                        <div style="font-size:11px;color:#15803d;font-weight:600;text-transform:uppercase;">En Comisiones</div>
                        <div style="font-size:20px;font-weight:800;color:#059669;" id="audEnComisiones">0</div>
                        <div style="font-size:11px;color:#64748b;" id="audEnComisionesDetalle">Escala: 0 · Pol.Ant: 0</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:2px solid #fca5a5;">
                        <div style="font-size:11px;color:#dc2626;font-weight:700;text-transform:uppercase;">Sin Comisiones ⚠</div>
                        <div style="font-size:20px;font-weight:800;color:#dc2626;" id="audSinComisiones">0</div>
                        <div style="font-size:11px;color:#64748b;">Facturas no contempladas</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #bbf7d0;">
                        <div style="font-size:11px;color:#15803d;font-weight:600;text-transform:uppercase;">Pagadas Completas</div>
                        <div style="font-size:20px;font-weight:800;color:#059669;" id="audPagadas">0</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #fde68a;">
                        <div style="font-size:11px;color:#b45309;font-weight:600;text-transform:uppercase;">Parciales</div>
                        <div style="font-size:20px;font-weight:800;color:#d97706;" id="audParciales">0</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:1px solid #bbf7d0;">
                        <div style="font-size:11px;color:#15803d;font-weight:700;text-transform:uppercase;">Cuadre OK ✓</div>
                        <div style="font-size:20px;font-weight:800;color:#059669;" id="audCuadreOk">0</div>
                        <div style="font-size:11px;color:#64748b;">SUM(abonos) = total_factura</div>
                    </div>
                    <div style="background:#fff;border-radius:8px;padding:10px 14px;border:2px solid #fca5a5;">
                        <div style="font-size:11px;color:#dc2626;font-weight:700;text-transform:uppercase;">Cuadre FALLA ✗</div>
                        <div style="font-size:20px;font-weight:800;color:#dc2626;" id="audCuadreError">0</div>
                        <div style="font-size:11px;color:#64748b;">SUM(abonos) ≠ total_factura</div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <button class="btn-export" type="button" onclick="exportarAuditoriaExcel()">
                        <i class="fa fa-file-excel-o"></i> Descargar Excel Completo
                    </button>
                    <small style="display:flex;align-items:center;color:#64748b;font-size:12px;">
                        <i class="fa fa-info-circle mr-1"></i> Rojo = factura sin comisiones · Amarillo = pago parcial · Naranja = cuadre contable falla
                    </small>
                </div>
            </div>

            <div id="audTableWrap" style="display:none;overflow-x:auto;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
                <table id="dtAuditoria" class="table table-hover table-sm w-100 mb-0">
                    <thead>
                        <tr>
                            <th>Factura (CAI)</th>
                            <th>Cliente</th>
                            <th>Vendedor</th>
                            <th>Fecha Creación</th>
                            <th>Último Pago (Rango)</th>
                            <th class="text-center"># Abonos Rango</th>
                            <th class="text-right">Cobrado en Rango</th>
                            <th class="text-right">Total Abonado (Histórico)</th>
                            <th class="text-right">Total Factura</th>
                            <th class="text-right">Diferencia Cuadre</th>
                            <th class="text-center">Cuadre</th>
                            <th class="text-center">Estado Pago</th>
                            <th class="text-center">AP Cerrada</th>
                            <th class="text-center">En Comisiones</th>
                            <th>Política</th>
                            <th style="min-width:280px;">Alertas</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

    </div>
</div>

{{-- MODAL DETALLE NÓMINA --}}
<div class="modal fade" id="modalDetalleNomina" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-nomina-detalle" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background:#1e1b4b;color:#fff;">
                <div>
                    <h5 class="modal-title" id="mdnTitulo">
                        <i class="fa fa-list-alt"></i>Detalle de Comisiones
                    </h5>
                    <div class="mdn-subtitle">Trazabilidad de cálculo por factura comisionada</div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <button type="button" class="btn btn-sm mdn-btn-excel" onclick="exportarDetalleNominaExcel()">
                        <i class="fa fa-file-excel mr-1"></i>Exportar Excel
                    </button>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="dtNominaDetalle" class="table table-hover table-sm w-100">
                        <thead>
                            <tr>
                                <th>Factura</th>
                                <th>Cliente</th>
                                <th>Fecha Cierre</th>
                                <th>Rol Comisionado</th>
                                <th class="text-right">Comisión Original</th>
                                <th class="text-right">Retención Aplicada</th>
                                <th class="text-right">Comisión Final</th>
                                <th class="text-right">Base Comisionable</th>
                                <th>Fuente Base Comisionable</th>
                                <th>Resumen por Producto / Escala</th>
                                <th class="text-center">Estado</th>
                                <th>Observaciones de Reversa</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalProductosFactura" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="mpfTitulo">Detalle de Productos</h5>
                    <div style="font-size:11px;opacity:.8;" id="mpfSubtitulo">Desglose real por factura comisionada</div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <button type="button" class="btn btn-sm mdn-btn-excel" onclick="exportarProductosFacturaExcel()">
                        <i class="fa fa-file-excel mr-1"></i>Exportar Excel
                    </button>
                    <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                </div>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table id="dtProductosFactura" class="table table-sm table-hover w-100 mb-0">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Categoría Cliente Escala</th>
                                <th>Categoría Precio Vendida</th>
                                <th class="text-right">%</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Precio Unitario</th>
                                <th class="text-right">Precio Escala</th>
                                <th class="text-right">Base Comisionable</th>
                                <th>Fuente Base</th>
                                <th class="text-right">Comisión</th>
                            </tr>
                        </thead>
                        <tbody id="mpfBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>{{-- /Livewire root --}}

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script src="{{ asset('js/js_proyecto/comisiones/Escalado/reportesComisionesGenerales.js') }}"></script>
@endpush
