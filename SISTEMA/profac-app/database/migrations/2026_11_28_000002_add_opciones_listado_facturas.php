<?php

use App\Models\SubMenu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $padre = DB::table('sub_menu')->where('url', SubMenu::URL_LISTADO_FACTURAS)->first();
        if (!$padre) {
            throw new RuntimeException('No existe el permiso del listado de facturas.');
        }

        $opciones = [
            SubMenu::OPCION_FACTURAS_VER_TODAS => ['Ver facturas de todos los usuarios', 'fa-solid fa-eye', [1, 3, 5, 16]],
            SubMenu::OPCION_FACTURAS_IMPRIMIR => ['Imprimir facturas', 'fa-solid fa-print', null],
            SubMenu::OPCION_FACTURAS_ANULAR => ['Anular facturas', 'fa-solid fa-ban', [1, 3, 5, 16]],
        ];
        DB::transaction(function () use ($padre, $opciones) {
            $ahora = now();
            $orden = 1;
            foreach ($opciones as $url => [$nombre, $icono, $roles]) {
                if (DB::table('sub_menu')->where('url', $url)->exists()) {
                    throw new RuntimeException('Ya existe la opcion de facturas: '.$url);
                }
                $id = DB::table('sub_menu')->insertGetId([
                    'url' => $url, 'nombre' => $nombre, 'menu_id' => $padre->menu_id,
                    'padre_id' => $padre->id, 'orden' => $orden++, 'estado_id' => 1, 'icono' => $icono,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
                $query = DB::table('rol');
                if ($roles !== null) {
                    $query->whereIn('id', $roles);
                }
                $filas = $query->pluck('id')->map(fn ($rolId) => [
                    'rol_id' => $rolId, 'sub_menu_id' => $id,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ])->all();
                if ($filas) {
                    DB::table('rol_submenu')->insertOrIgnore($filas);
                }
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('No se pueden eliminar permisos de facturas que pueden haber sido asignados.');
    }
};
