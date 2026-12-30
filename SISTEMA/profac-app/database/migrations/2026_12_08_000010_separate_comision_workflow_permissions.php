<?php

use App\Models\SubMenu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('comision_proyeccion_cierre', 'usuario_solicito_reapertura')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->unsignedBigInteger('usuario_solicito_reapertura')
                    ->nullable()
                    ->after('fecha_pago');
            });
        }
        if (!Schema::hasColumn('comision_proyeccion_cierre', 'usuario_solicito_reapertura_nombre')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->string('usuario_solicito_reapertura_nombre', 150)
                    ->nullable()
                    ->after('usuario_solicito_reapertura');
            });
        }
        if (!Schema::hasColumn('comision_proyeccion_cierre', 'observacion_solicitud_reapertura')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->text('observacion_solicitud_reapertura')
                    ->nullable()
                    ->after('usuario_solicito_reapertura_nombre');
            });
        }
        if (!Schema::hasColumn('comision_proyeccion_cierre', 'fecha_solicitud_reapertura')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->dateTime('fecha_solicitud_reapertura')
                    ->nullable()
                    ->after('observacion_solicitud_reapertura');
            });
        }

        $foreignKeyExists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'comision_proyeccion_cierre')
            ->where('COLUMN_NAME', 'usuario_solicito_reapertura')
            ->where('REFERENCED_TABLE_NAME', 'users')
            ->exists();
        if (!$foreignKeyExists) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->foreign(
                'usuario_solicito_reapertura',
                'fk_proyeccion_cierre_usuario_solicito_reapertura'
            )
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            });
        }

        $padre = Schema::hasTable('sub_menu')
            ? DB::table('sub_menu')->where('url', SubMenu::URL_COMISIONES_GENERAL)->first()
            : null;
        if (!$padre) {
            return;
        }

        $ahora = now();
        foreach ([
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
            SubMenu::OPCION_COMISIONES_SOLICITAR_REAPERTURA => [
                'Solicitar reapertura de comisión presentada',
                'fa-solid fa-file-signature',
                13,
            ],
            SubMenu::OPCION_COMISIONES_VER_AUDITORIA => [
                'Ver auditoría de comisiones',
                'fa-solid fa-clipboard-check',
                16,
            ],
        ] as $url => [$nombre, $icono, $orden]) {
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
                'rol_id' => 1,
                'sub_menu_id' => $opcionId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        $urls = [
            SubMenu::OPCION_COMISIONES_VER_PROYECCIONES,
            SubMenu::OPCION_COMISIONES_SIMULAR_PROYECCION,
            SubMenu::OPCION_COMISIONES_CREAR_BORRADOR,
            SubMenu::OPCION_COMISIONES_EXCLUSIONES_PERIODO,
            SubMenu::OPCION_COMISIONES_EXCLUSIONES_GLOBALES,
            SubMenu::OPCION_COMISIONES_DECIDIR_MORA_HISTORICA,
            SubMenu::OPCION_COMISIONES_SOLICITAR_REAPERTURA,
            SubMenu::OPCION_COMISIONES_VER_AUDITORIA,
        ];
        $opcionIds = DB::table('sub_menu')->whereIn('url', $urls)->pluck('id');
        DB::table('usuario_submenu')->whereIn('sub_menu_id', $opcionIds)->delete();
        DB::table('rol_submenu')->whereIn('sub_menu_id', $opcionIds)->delete();
        DB::table('sub_menu')->whereIn('id', $opcionIds)->delete();

        Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->dropForeign('fk_proyeccion_cierre_usuario_solicito_reapertura');
            $table->dropColumn([
                'usuario_solicito_reapertura',
                'usuario_solicito_reapertura_nombre',
                'observacion_solicitud_reapertura',
                'fecha_solicitud_reapertura',
            ]);
        });
    }
};
