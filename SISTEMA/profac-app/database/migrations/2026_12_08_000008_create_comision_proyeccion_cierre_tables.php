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
        Schema::table('comision_periodo', function (Blueprint $table) {
            $table->unsignedBigInteger('comision_proyeccion_periodo_id')
                ->nullable()
                ->unique('uk_comision_periodo_proyeccion')
                ->after('id');
            $table->decimal('total_comision_final', 18, 4)
                ->default(0)
                ->after('total_comision');
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_periodo_proyeccion'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->nullOnDelete();
        });

        Schema::create('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->unsignedInteger('comision_periodo_id');
            $table->date('periodo');
            $table->char('hash_snapshot', 64);
            $table->unsignedInteger('cantidad_asesores');
            $table->unsignedInteger('cantidad_facturas');
            $table->decimal('comision_base_oficial', 18, 4);
            $table->decimal('penalizacion_autorizada', 18, 2);
            $table->decimal('descuento_aplicado', 18, 4);
            $table->decimal('comision_final', 18, 4);
            $table->decimal('deuda_siguiente', 18, 2);
            $table->decimal('credito_siguiente', 18, 2);
            $table->unsignedBigInteger('usuario_cerro');
            $table->string('usuario_nombre', 150);
            $table->text('observacion');
            $table->dateTime('fecha_cierre');
            $table->timestamps();

            $table->unique('comision_proyeccion_periodo_id', 'uk_proyeccion_cierre_version');
            $table->unique('periodo', 'uk_proyeccion_cierre_periodo');
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_proyeccion_cierre_version'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo');
            $table->foreign('comision_periodo_id', 'fk_proyeccion_cierre_periodo')
                ->references('id')
                ->on('comision_periodo');
            $table->foreign('usuario_cerro', 'fk_proyeccion_cierre_usuario')
                ->references('id')
                ->on('users');
        });

        Schema::create('comision_proyeccion_cierre_detalle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_cierre_id');
            $table->unsignedBigInteger('asesor_id');
            $table->string('asesor_nombre', 150);
            $table->string('estado_asesor', 30);
            $table->decimal('comision_base_oficial', 18, 4);
            $table->decimal('saldo_cuenta_anterior', 18, 2);
            $table->decimal('penalizacion_nueva_autorizada', 18, 2);
            $table->decimal('descuento_aplicado', 18, 4);
            $table->decimal('comision_final', 18, 4);
            $table->decimal('deuda_siguiente', 18, 2);
            $table->decimal('credito_siguiente', 18, 2);
            $table->unsignedBigInteger('movimiento_penalizacion_id')->nullable();
            $table->unsignedBigInteger('movimiento_descuento_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['comision_proyeccion_cierre_id', 'asesor_id'],
                'uk_proyeccion_cierre_asesor'
            );
            $table->foreign(
                'comision_proyeccion_cierre_id',
                'fk_proyeccion_cierre_detalle_cierre'
            )
                ->references('id')
                ->on('comision_proyeccion_cierre')
                ->cascadeOnDelete();
            $table->foreign(
                'movimiento_penalizacion_id',
                'fk_proyeccion_cierre_penalizacion'
            )
                ->references('id')
                ->on('comision_asesor_deuda_movimiento')
                ->nullOnDelete();
            $table->foreign(
                'movimiento_descuento_id',
                'fk_proyeccion_cierre_descuento'
            )
                ->references('id')
                ->on('comision_asesor_deuda_movimiento')
                ->nullOnDelete();
        });

        $padre = Schema::hasTable('sub_menu')
            ? DB::table('sub_menu')->where('url', SubMenu::URL_COMISIONES_GENERAL)->first()
            : null;
        if ($padre) {
            $ahora = now();
            $opcionId = Schema::hasTable('sub_menu')
                ? DB::table('sub_menu')
                    ->where('url', SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION)
                    ->value('id')
                : null;
            if (!$opcionId) {
                $opcionId = DB::table('sub_menu')->insertGetId([
                    'url' => SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION,
                    'nombre' => 'Cerrar período desde la proyección oficial',
                    'menu_id' => $padre->menu_id,
                    'padre_id' => $padre->id,
                    'orden' => 3,
                    'estado_id' => 1,
                    'icono' => 'fa-solid fa-lock',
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
        $opcionId = DB::table('sub_menu')
            ->where('url', SubMenu::OPCION_COMISIONES_CERRAR_PROYECCION)
            ->value('id');
        if ($opcionId) {
            DB::table('usuario_submenu')->where('sub_menu_id', $opcionId)->delete();
            DB::table('rol_submenu')->where('sub_menu_id', $opcionId)->delete();
            DB::table('sub_menu')->where('id', $opcionId)->delete();
        }

        Schema::dropIfExists('comision_proyeccion_cierre_detalle');
        Schema::dropIfExists('comision_proyeccion_cierre');
        Schema::table('comision_periodo', function (Blueprint $table) {
            $table->dropForeign('fk_comision_periodo_proyeccion');
            $table->dropUnique('uk_comision_periodo_proyeccion');
            $table->dropColumn([
                'comision_proyeccion_periodo_id',
                'total_comision_final',
            ]);
        });
    }
};
