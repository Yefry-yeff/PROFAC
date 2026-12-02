<div class="mb-3 shadow-sm card">
    <div class="py-2 card-header">
        <span class="font-weight-bold"><i class="fas fa-chart-bar mr-1"></i>Productos vendidos por escala de precio</span>
    </div>
    <div class="p-2 card-body">
        <small class="text-muted d-block mb-2">Unidades facturadas según la última comparación; no se descuentan notas de crédito.</small>
        <ul id="{{ $prefijo }}-productos-escalas-tabs" class="mb-2 nav nav-tabs" role="tablist" aria-label="Asesores comparados"></ul>
        <div id="{{ $prefijo }}-productos-escalas-panel" role="tabpanel">
            <div id="{{ $prefijo }}-productos-escalas-estado" class="text-muted small" role="status" aria-live="polite">
                Seleccione asesores y presione Comparar.
            </div>
            <div id="{{ $prefijo }}-productos-escalas" class="dv-productos-escalas" role="list" tabindex="0" aria-label="Productos y escalas vendidas"></div>
        </div>
    </div>
</div>
