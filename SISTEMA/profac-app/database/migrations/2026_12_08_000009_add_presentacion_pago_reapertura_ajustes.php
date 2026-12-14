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
        Schema::table('comision_proyeccion_snapshot_completo', function (Blueprint $table) {
            $table->dropUnique('uk_comision_proyeccion_snapshot_hash');
            $table->index(
                ['periodo', 'hash_snapshot_completo'],
                'idx_comision_proyeccion_snapshot_hash'
            );
        });

        Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->dropUnique('uk_proyeccion_cierre_periodo');
            $table->string('estado', 20)->default('presentada')->after('id');
            $table->unsignedBigInteger('usuario_pago')->nullable()->after('observacion');
            $table->string('usuario_pago_nombre', 150)->nullable()->after('usuario_pago');
            $table->text('observacion_pago')->nullable()->after('usuario_pago_nombre');
            $table->dateTime('fecha_pago')->nullable()->after('observacion_pago');
            $table->unsignedBigInteger('usuario_reabrio')->nullable()->after('fecha_pago');
            $table->string('usuario_reabrio_nombre', 150)->nullable()->after('usuario_reabrio');
            $table->text('observacion_reapertura')->nullable()->after('usuario_reabrio_nombre');
            $table->dateTime('fecha_reapertura')->nullable()->after('observacion_reapertura');
            $table->index(['periodo', 'estado'], 'idx_proyeccion_cierre_periodo_estado');
            $table->foreign('usuario_pago', 'fk_proyeccion_cierre_usuario_pago')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->foreign('usuario_reabrio', 'fk_proyeccion_cierre_usuario_reabrio')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::create('comision_proyeccion_ajuste', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_cierre_id');
            $table->unsignedBigInteger('asesor_id');
            $table->string('asesor_nombre', 150);
            $table->date('periodo_origen');
            $table->date('periodo_aplicacion');
            $table->string('naturaleza', 10);
            $table->decimal('monto', 18, 2);
            $table->unsignedBigInteger('movimiento_id')->nullable();
            $table->string('clave_idempotencia', 191);
            $table->unsignedBigInteger('usuario_registro');
            $table->string('usuario_nombre', 150);
            $table->text('motivo');
            $table->timestamps();

            $table->unique('clave_idempotencia', 'uk_proyeccion_ajuste_idempotencia');
            $table->index(
                ['comision_proyeccion_cierre_id', 'periodo_aplicacion'],
                'idx_proyeccion_ajuste_cierre_periodo'
            );
            $table->foreign(
                'comision_proyeccion_cierre_id',
                'fk_proyeccion_ajuste_cierre'
            )
                ->references('id')
                ->on('comision_proyeccion_cierre');
            $table->foreign('movimiento_id', 'fk_proyeccion_ajuste_movimiento')
                ->references('id')
                ->on('comision_asesor_deuda_movimiento')
                ->nullOnDelete();
            $table->foreign('usuario_registro', 'fk_proyeccion_ajuste_usuario')
                ->references('id')
                ->on('users');
        });

        $padre = Schema::hasTable('sub_menu')
            ? DB::table('sub_menu')->where('url', SubMenu::URL_COMISIONES_GENERAL)->first()
            : null;
        if ($padre) {
            $ahora = now();
            foreach ([
                SubMenu::OPCION_COMISIONES_PAGAR_PROYECCION => [
                    'Marcar comisión oficial como pagada',
                    'fa-solid fa-money-check-dollar',
                    4,
                ],
                SubMenu::OPCION_COMISIONES_REABRIR_PROYECCION => [
                    'Reabrir comisión oficial presentada',
                    'fa-solid fa-lock-open',
                    5,
                ],
                SubMenu::OPCION_COMISIONES_AJUSTAR_PROYECCION => [
                    'Registrar ajustes de comisión pagada',
                    'fa-solid fa-scale-balanced',
                    6,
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
    }

    public function down(): void
    {
        foreach ([
            SubMenu::OPCION_COMISIONES_PAGAR_PROYECCION,
            SubMenu::OPCION_COMISIONES_REABRIR_PROYECCION,
            SubMenu::OPCION_COMISIONES_AJUSTAR_PROYECCION,
        ] as $url) {
            $opcionId = DB::table('sub_menu')->where('url', $url)->value('id');
            if ($opcionId) {
                DB::table('usuario_submenu')->where('sub_menu_id', $opcionId)->delete();
                DB::table('rol_submenu')->where('sub_menu_id', $opcionId)->delete();
                DB::table('sub_menu')->where('id', $opcionId)->delete();
            }
        }

        Schema::dropIfExists('comision_proyeccion_ajuste');
        Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->dropForeign('fk_proyeccion_cierre_usuario_pago');
            $table->dropForeign('fk_proyeccion_cierre_usuario_reabrio');
            $table->dropIndex('idx_proyeccion_cierre_periodo_estado');
            $table->dropColumn([
                'estado',
                'usuario_pago',
                'usuario_pago_nombre',
                'observacion_pago',
                'fecha_pago',
                'usuario_reabrio',
                'usuario_reabrio_nombre',
                'observacion_reapertura',
                'fecha_reapertura',
            ]);
            $table->unique('periodo', 'uk_proyeccion_cierre_periodo');
        });
        Schema::table('comision_proyeccion_snapshot_completo', function (Blueprint $table) {
            $table->dropIndex('idx_comision_proyeccion_snapshot_hash');
            $table->unique(
                ['periodo', 'hash_snapshot_completo'],
                'uk_comision_proyeccion_snapshot_hash'
            );
        });
    }
};
