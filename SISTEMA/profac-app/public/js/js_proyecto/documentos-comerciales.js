(function () {
    var dialogo;
    var rutaActual = null;

    function crearDialogo() {
        var elemento = document.createElement('dialog');
        elemento.setAttribute('aria-labelledby', 'titulo-documento-comercial');
        elemento.style.cssText = 'display:none;width:min(1000px,95vw);max-width:95vw;height:90vh;max-height:90vh;padding:0;border:0;border-radius:12px;box-shadow:0 20px 70px rgba(0,0,0,.4);overflow:hidden;';
        elemento.innerHTML = '<div style="height:100%;display:flex;flex-direction:column;background:#fff;">'
            + '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 18px;background:#1565c0;color:#fff;">'
            + '<strong id="titulo-documento-comercial"></strong>'
            + '<button type="button" aria-label="Cerrar vista previa" style="border:0;background:none;color:#fff;font-size:24px;cursor:pointer;">&times;</button></div>'
            + '<div data-contenido style="flex:1;min-height:0;display:flex;align-items:center;justify-content:center;background:#f2f4f7;">'
            + '<p data-mensaje role="status" style="padding:20px;text-align:center;"></p>'
            + '<iframe title="Vista previa del documento" style="display:none;border:0;width:100%;height:100%;"></iframe>'
            + '<img alt="Vista previa del documento" style="display:none;max-width:100%;max-height:100%;object-fit:contain;"></div>'
            + '<div style="padding:10px 18px;text-align:right;"><a data-abrir target="_blank" rel="noopener noreferrer">Abrir en otra pestaña</a></div></div>';
        document.body.appendChild(elemento);
        elemento.querySelector('button').addEventListener('click', function () { elemento.close(); });
        elemento.addEventListener('keydown', function (evento) {
            if (evento.key === 'Escape') {
                evento.preventDefault();
                evento.stopPropagation();
                elemento.close();
            }
        }, true);
        elemento.addEventListener('close', function () {
            rutaActual = null;
            elemento.style.display = 'none';
            elemento.querySelector('iframe').removeAttribute('src');
            elemento.querySelector('img').removeAttribute('src');
        });
        return elemento;
    }

    document.addEventListener('click', function (evento) {
        var boton = evento.target.closest('[data-documento-comercial]');
        if (!boton) return;

        var input = boton.dataset.rutaInput && document.getElementById(boton.dataset.rutaInput);
        var ruta = input ? input.value : boton.dataset.ruta;
        var valido = /^adjuntos_oferta\/[a-z0-9_.-]+\.(pdf|jpe?g|png|gif)$/i.test(ruta || '');
        if (!dialogo) dialogo = crearDialogo();

        var titulo = dialogo.querySelector('#titulo-documento-comercial');
        var mensaje = dialogo.querySelector('[data-mensaje]');
        var enlace = dialogo.querySelector('[data-abrir]');
        var marco = dialogo.querySelector('iframe');
        var imagen = dialogo.querySelector('img');
        titulo.textContent = boton.dataset.titulo || 'Documento';
        mensaje.textContent = valido ? 'Cargando documento...' : 'La ruta del documento no es válida.';
        mensaje.style.display = '';
        marco.style.display = 'none';
        marco.removeAttribute('src');
        imagen.style.display = 'none';
        imagen.removeAttribute('src');
        enlace.hidden = true;
        rutaActual = valido ? ruta : null;
        if (!dialogo.open) {
            dialogo.style.display = 'block';
            dialogo.showModal();
        }
        if (!valido) return;

        var url = '/' + ruta;
        fetch(url, { method: 'HEAD', credentials: 'same-origin' }).then(function (respuesta) {
            if (rutaActual !== ruta) return;
            if (!respuesta.ok) throw new Error('Documento no disponible');
            enlace.href = url;
            enlace.hidden = false;
            mensaje.style.display = 'none';
            if (/\.pdf$/i.test(ruta)) {
                marco.src = url;
                marco.style.display = 'block';
            } else {
                imagen.onerror = function () {
                    if (rutaActual !== ruta) return;
                    imagen.style.display = 'none';
                    mensaje.textContent = 'No se pudo mostrar la imagen.';
                    mensaje.style.display = '';
                };
                imagen.src = url;
                imagen.style.display = 'block';
            }
        }).catch(function () {
            if (rutaActual !== ruta) return;
            mensaje.textContent = 'No se pudo cargar el documento. Verifique que el archivo exista.';
        });
    });
})();
