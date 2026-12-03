@foreach (['archivo_orden_compra' => 'Orden de compra', 'archivo_forma_f01' => 'Formulario F01'] as $campo => $titulo)
    @if (!empty($documentos[$campo]))
    <button type="button" data-documento-comercial data-ruta="{{ $documentos[$campo] }}" data-titulo="{{ $titulo }}"
            style="background:#eef6ff; color:#1565c0; border:1px solid #c5ddf5; border-radius:8px;
                   padding:6px 10px; font-size:11px; font-weight:700; cursor:pointer;">
        <i class="fa fa-paperclip mr-1"></i>Ver {{ $titulo }}
    </button>
    @endif
@endforeach
