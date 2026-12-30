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
            throw new \RuntimeException(
                'No existe el submenú padre de Comisiones: ' . SubMenu::URL_COMISIONES_GENERAL
            );
        }

        $rolAdministradorId = DB::table('rol')
            ->where('nombre', 'Administrador')
            ->value('id');
        if (!$rolAdministradorId) {
            throw new \RuntimeException('No existe el rol Administrador.');
        }

        $ahora = now();
        DB::table('rol_submenu')->insertOrIgnore([
            'rol_id' => $rolAdministradorId,
            'sub_menu_id' => $padre->id,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);

        foreach ($this->opciones() as $url => [$nombre, $icono, $orden]) {
            $opcionId = DB::table('sub_menu')->where('url', $url)->value('id');

            if (!$opcionId) {
                $opcionId = DB::table('sub_menu')->insertGetId([
                    'url' => $url,
                    'nombre' => $nombre,
                    'menu_id' => $padre->menu_id,
                    'padre_id' => $padre->id,
                    'orden' => $orden,
                    'estado_id' => 1,
                    'icono' => $icono,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            DB::table('rol_submenu')->insertOrIgnore([
                'rol_id' => $rolAdministradorId,
                'sub_menu_id' => $opcionId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        $rolAdministradorId = DB::table('rol')
            ->where('nombre', 'Administrador')
            ->value('id');

        if (!$rolAdministradorId) {
            return;
        }

        $opcionIds = DB::table('sub_menu')
            ->whereIn('url', array_keys($this->opciones()))
            ->pluck('id');

        DB::table('rol_submenu')
            ->where('rol_id', $rolAdministradorId)
            ->whereIn('sub_menu_id', $opcionIds)
            ->delete();
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    private function opciones(): array
    {
        return [
            SubMenu::OPCION_COMISIONES_VER_PROYECCIONES => [
                'Ver Proyección Oficial de comisiones',
                'fa-solid fa-eye',
                1,
            ],
            SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION => [
                'Generar simulaciones de comisión y mora',
                'fa-solid fa-calculator',
                2,
            ],
            SubMenu::OPCION_COMISIONES_CREAR_BORRADOR => [
                'Crear borrador oficial de comisiones',
                'fa-solid fa-file-circle-plus',
                3,
            ],
            SubMenu::OPCION_COMISIONES_EXCLUSIONES_PERIODO => [
                'Administrar exclusiones de mora por período',
                'fa-solid fa-calendar-xmark',
                4,
            ],
            SubMenu::OPCION_COMISIONES_EXCLUSIONES_GLOBALES => [
                'Administrar exclusiones globales de mora',
                'fa-solid fa-ban',
                5,
            ],
            SubMenu::OPCION_COMISIONES_DECIDIR_MORA_HISTORICA => [
                'Decidir tratamiento de cartera histórica',
                'fa-solid fa-clock-rotate-left',
                6,
            ],
            SubMenu::OPCION_COMISIONES_REVISAR_PROYECCION => [
                'Revisar proyección oficial de comisiones',
                'fa-solid fa-magnifying-glass',
                7,
            ],
            SubMenu::OPCION_COMISIONES_AUTORIZAR_PROYECCION => [
                'Autorizar proyección oficial de comisiones',
                'fa-solid fa-check-double',
                8,
            ],
            SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION => [
                'Cerrar período desde la proyección oficial',
                'fa-solid fa-lock',
                9,
            ],
            SubMenu::OPCION_COMISIONES_PAGAR_PROYECCION => [
                'Marcar comisión oficial como pagada',
                'fa-solid fa-money-check-dollar',
                10,
            ],
            SubMenu::OPCION_COMISIONES_SOLICITAR_REAPERTURA => [
                'Solicitar reapertura de comisión presentada',
                'fa-solid fa-file-signature',
                11,
            ],
            SubMenu::OPCION_COMISIONES_REABRIR_PROYECCION => [
                'Reabrir comisión oficial presentada',
                'fa-solid fa-lock-open',
                12,
            ],
            SubMenu::OPCION_COMISIONES_AJUSTAR_PROYECCION => [
                'Registrar ajustes de comisión pagada',
                'fa-solid fa-scale-balanced',
                13,
            ],
            SubMenu::OPCION_COMISIONES_VER_AUDITORIA => [
                'Ver auditoría de comisiones',
                'fa-solid fa-clipboard-check',
                14,
            ],
        ];
    }
};
