const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function pantalla(productos = []) {
    const elementos = {};
    function elemento(id) {
        if (!elementos[id]) {
            elementos[id] = {
                value: '', style: {}, dataset: {}, disabled: false,
                selectedIndex: 0, options: [{ text: 'Ubicación' }],
                reset() {}, remove() {},
                insertAdjacentHTML(_, html) {
                    for (const match of html.matchAll(/id="([^"]+)"[^>]*value="([^"]*)"/g)) {
                        elemento(match[1]).value = match[2];
                    }
                },
                set innerHTML(html) {
                    const match = html.match(/value="([^"]+)"/);
                    if (match) this.value = match[1];
                }
            };
        }
        return elementos[id];
    }

    const document = { getElementById: elemento };
    const avisos = [];
    function $() {
        return { on() {}, select2() {}, html() {}, parsley() { return { reset() {} }; } };
    }
    $.fn = { DataTable: { isDataTable: () => false } };
    const contexto = {
        document, $, console, Intl, Number, setTimeout, clearTimeout,
        Swal: { fire(aviso) { avisos.push(aviso); } },
        axios: {
            get: () => Promise.resolve({ data: { result: [] } }),
            post: () => Promise.resolve({ data: { productos } })
        }
    };
    vm.createContext(contexto);
    const script = path.join(__dirname, '..', '..', 'public', 'js', 'js_proyecto', 'nota-credito', 'crear-nota-credito.js');
    vm.runInContext(fs.readFileSync(script, 'utf8'), contexto);
    contexto.actualizarDestinoCreditoCrear = () => {};
    contexto.cerrarModal = () => {};
    elemento('factura').value = '30216';
    for (const id of ['subTotalGeneralCredito', 'subTotalGeneralGrabadoCredito',
        'subTotalGeneralExcentoCredito', 'isvGeneralCredito', 'totalGeneralCredito']) {
        elemento(id).value = '0';
    }
    return { contexto, elemento, avisos };
}

function producto(id, precio, cantidad, impuesto, tasaActual = 0) {
    return {
        factura_id: 30216, producto_id: id, producto: 'Producto ' + id,
        bodegaId: 1, nombreBodega: 'Bodega', segmentoId: 1, segmento: 'Segmento',
        seccionId: 1, seccion: 'Sección', precio_unidad: precio, cantidad,
        cantidadOriginal: cantidad,
        unidad_medida: 'Unidad', idUnidadVenta: 1, unidad_venta: 1,
        sub_total: precio * cantidad, porc_descuento: 0,
        porcentajeISV: tasaActual, isVenta: impuesto
    };
}

test('devolución completa conserva el impuesto histórico aunque cambie el catálogo', async () => {
    const productos = [
        producto(1, 4613.23, 1, 691.98, 15),
        producto(2, 14.78, 12, 26.60),
        producto(3, 81.44, 6, 73.30),
        producto(4, 1308.49, 1, 0, 15),
    ];
    const { contexto, elemento } = pantalla(productos);
    contexto.agregarTodosLosProductos();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(Number(elemento('subTotalGeneralCredito').value).toFixed(2), '6587.72');
    assert.equal(Number(elemento('subTotalGeneralGrabadoCredito').value).toFixed(2), '5279.23');
    assert.equal(Number(elemento('subTotalGeneralExcentoCredito').value).toFixed(2), '1308.49');
    assert.equal(Number(elemento('isvGeneralCredito').value).toFixed(2), '791.88');
    assert.equal(Number(elemento('totalGeneralCredito').value).toFixed(2), '7379.60');
    assert.equal(elemento('btnDevolverTodos').disabled, false);
});

test('devolución parcial prorratea el ISV facturado y permite eliminar la línea', () => {
    const { contexto, elemento } = pantalla();
    contexto.cargarProductoEnFormulario(producto(2, 14.78, 12, 26.60), false);
    elemento('cantidad').value = '6';
    assert.equal(contexto.agregarProductoLista({ cerrarModal: false }), true);
    assert.equal(Number(elemento('isvGeneralCredito').value).toFixed(2), '13.30');
    assert.equal(Number(elemento('totalGeneralCredito').value).toFixed(2), '101.98');
    contexto.eliminarFila(1, Number(elemento('subTotal1').value), Number(elemento('isv1').value), Number(elemento('total1').value));
    assert.equal(Number(elemento('isvGeneralCredito').value).toFixed(2), '0.00');
    assert.equal(Number(elemento('totalGeneralCredito').value).toFixed(2), '0.00');
});

test('la devolución usa el subtotal e ISV históricos de la factura', () => {
    const linea = producto(9119, 398.50, 30, 1075.95);
    linea.sub_total = 7173;
    const { contexto, elemento } = pantalla();
    contexto.cargarProductoEnFormulario(linea, false);
    elemento('cantidad').value = '30';

    assert.equal(contexto.agregarProductoLista({ cerrarModal: false }), true);
    assert.equal(Number(elemento('subTotal1').value).toFixed(2), '7173.00');
    assert.equal(Number(elemento('isv1').value).toFixed(2), '1075.95');
    assert.equal(Number(elemento('total1').value).toFixed(2), '8248.95');

    const parcial = producto(9119, 398.50, 30, 1075.95);
    parcial.sub_total = 7173;
    const parcialPantalla = pantalla();
    parcialPantalla.contexto.cargarProductoEnFormulario(parcial, false);
    parcialPantalla.elemento('cantidad').value = '10';

    assert.equal(parcialPantalla.contexto.agregarProductoLista({ cerrarModal: false }), true);
    assert.equal(Number(parcialPantalla.elemento('subTotal1').value).toFixed(2), '2391.00');
    assert.equal(Number(parcialPantalla.elemento('isv1').value).toFixed(2), '358.65');
    assert.equal(Number(parcialPantalla.elemento('total1').value).toFixed(2), '2749.65');
});

test('rechaza una línea con impuesto facturado y subtotal inválido', () => {
    const { contexto, elemento, avisos } = pantalla();
    const linea = producto(2, 14.78, 12, 26.60);
    linea.sub_total = 0;
    contexto.cargarProductoEnFormulario(linea, false);
    elemento('cantidad').value = '1';
    assert.equal(contexto.agregarProductoLista({ cerrarModal: false }), false);
    assert.equal(Number(elemento('totalGeneralCredito').value), 0);
    assert.match(avisos[0].text, /importes del producto en la factura no son válidos/);
});

test('la devolución de todos se detiene y avisa si un importe histórico es inválido', async () => {
    const invalido = producto(2, 14.78, 12, 26.60);
    invalido.sub_total = 0;
    const { contexto, elemento, avisos } = pantalla([
        producto(1, 100, 1, 18, 0), invalido, producto(3, 10, 1, 0),
    ]);
    contexto.agregarTodosLosProductos();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(Number(elemento('totalGeneralCredito').value), 118);
    assert.equal(contexto.arrayInputs.length, 1);
    assert.match(avisos[0].text, /importes del producto en la factura no son válidos/);
    assert.equal(elemento('btnDevolverTodos').disabled, false);
});
