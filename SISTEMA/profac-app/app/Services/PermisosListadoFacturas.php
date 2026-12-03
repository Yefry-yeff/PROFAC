<?php

namespace App\Services;

use App\Models\SubMenu;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PermisosListadoFacturas
{
    public function verTodas(): bool
    {
        return auth()->user()?->tienePermiso(SubMenu::OPCION_FACTURAS_VER_TODAS) ?? false;
    }

    public function imprimir(): bool
    {
        return auth()->user()?->tienePermiso(SubMenu::OPCION_FACTURAS_IMPRIMIR) ?? false;
    }

    public function anular(): bool
    {
        return auth()->user()?->tienePermiso(SubMenu::OPCION_FACTURAS_ANULAR) ?? false;
    }

    public function limitarConsulta(Builder $query, string $alias): void
    {
        if (!$this->verTodas()) {
            $query->where(function (Builder $actor) use ($alias) {
                $actor->where($alias.'.vendedor', auth()->id())
                    ->orWhere($alias.'.users_id', auth()->id())
                    ->orWhere($alias.'.gestor_entrega', auth()->id());
            });
        }
    }

    public function autorizarFactura(int $id): void
    {
        abort_unless(auth()->check(), 403);
        $factura = DB::table('factura')->where('id', $id)->first(['vendedor', 'users_id', 'gestor_entrega']);
        abort_unless($factura, 404);
        abort_unless($this->verTodas() || in_array((int) auth()->id(), [
            (int) $factura->vendedor, (int) $factura->users_id, (int) $factura->gestor_entrega,
        ], true), 403);
    }
}
