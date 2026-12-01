<?php

namespace App\Http\Middleware;

use App\Services\PermisosListadoFacturas;
use Closure;
use Illuminate\Http\Request;

class PermisoImprimirFactura
{
    public function handle(Request $request, Closure $next)
    {
        $permisos = app(PermisosListadoFacturas::class);
        abort_unless($permisos->imprimir(), 403, 'No tiene permiso para imprimir facturas.');
        $permisos->autorizarFactura((int) ($request->route('idFactura') ?? $request->route('id')));

        return $next($request);
    }
}
