<?php

namespace App\Http\Middleware;

use App\Services\PermisosListadoFacturas;
use Closure;
use Illuminate\Http\Request;

class PermisoVerFactura
{
    public function handle(Request $request, Closure $next)
    {
        app(PermisosListadoFacturas::class)->autorizarFactura((int) $request->route('id'));

        return $next($request);
    }
}
