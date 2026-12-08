<?php

use App\Models\SubMenu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $padre = DB::table('sub_menu')
            ->where('url', SubMenu::URL_COMISIONES_GENERAL)
            ->first();

        if (!$padre) {
            return;
        }

        $ahora = now();
        $opciones = [
            [
                'url' => SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION,
                'nombre' => 'Revisar proyección oficial de comisiones',
                'icono' => 'fa-solid fa-magnifying-glass',
                'orden' => 1,
            ],
            [
                'url' => SubMenu::OPCION_COMISIONES_AUTORIZAR_PROYECCION,
                'nombre' => 'Autorizar proyección oficial de comisiones',
                'icono' => 'fa-solid fa-check-double',
                'orden' => 2,
            ],
        ];

        foreach ($opciones as $opcion) {
            $opcionId = DB::table('sub_menu')->where('url', $opcion['url'])->value('id');
            if (!$opcionId) {
                $opcionId = DB::table('sub_menu')->insertGetId([
                    ...$opcion,
                    'menu_id' => $padre->menu_id,
                    'padre_id' => $padre->id,
                    'estado_id' => 1,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            DB::table('rol_submenu')->insertOrIgnore([
                'rol_id' => 1,
                'sub_menu_id' => $opcionId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        $opcionIds = DB::table('sub_menu')
            ->whereIn('url', [
                SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION,
                SubMenu::OPCION_COMISIONES_AUTORIZAR_PROYECCION,
            ])
            ->pluck('id');

        DB::table('usuario_submenu')->whereIn('sub_menu_id', $opcionIds)->delete();
        DB::table('rol_submenu')->whereIn('sub_menu_id', $opcionIds)->delete();
        DB::table('sub_menu')->whereIn('id', $opcionIds)->delete();
    }
};
