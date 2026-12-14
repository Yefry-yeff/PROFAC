<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->boolean('es_version_activa')->default(true)->after('version');
            $table->unsignedBigInteger('version_anterior_id')->nullable()
                ->after('es_version_activa');
            $table->index(
                ['es_version_activa', 'fecha_inicio', 'fecha_fin'],
                'idx_comision_proyeccion_version_activa'
            );
            $table->foreign(
                'version_anterior_id',
                'fk_comision_proyeccion_version_anterior'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->nullOnDelete();
        });

        DB::table('comision_proyeccion_periodo')
            ->whereNotIn('estado', ['cerrada'])
            ->update(['estado' => 'preliminar']);

        Schema::create('comision_proyeccion_reserva', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->unsignedBigInteger('asesor_id');
            $table->unsignedBigInteger('factura_id');
            $table->unsignedInteger('rol_id')->default(0);
            $table->string('capacidad', 50)->default('');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->char('clave_participacion', 64);
            $table->char('clave_activa', 64)->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->unique('clave_activa', 'uk_comision_reserva_participacion_activa');
            $table->unique(
                ['comision_proyeccion_periodo_id', 'clave_participacion'],
                'uk_comision_reserva_version_participacion'
            );
            $table->index(
                ['asesor_id', 'activa', 'fecha_inicio', 'fecha_fin'],
                'idx_comision_reserva_asesor_rango'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_reserva_proyeccion'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
        });

        if (Schema::hasTable('comision_proyeccion_cierre')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->boolean('activo')->default(true)->after('estado');
                $table->index(
                    ['periodo', 'activo'],
                    'idx_proyeccion_cierre_periodo_activo'
                );
            });

            DB::table('comision_proyeccion_cierre')
                ->whereNull('fecha_reapertura')
                ->update(['estado' => 'cerrada', 'activo' => true]);
            DB::table('comision_proyeccion_cierre')
                ->whereNotNull('fecha_reapertura')
                ->update(['estado' => 'cerrada', 'activo' => false]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('comision_proyeccion_cierre', 'activo')) {
            Schema::table('comision_proyeccion_cierre', function (Blueprint $table) {
                $table->dropIndex('idx_proyeccion_cierre_periodo_activo');
                $table->dropColumn('activo');
            });
        }

        Schema::dropIfExists('comision_proyeccion_reserva');

        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->dropForeign('fk_comision_proyeccion_version_anterior');
            $table->dropIndex('idx_comision_proyeccion_version_activa');
            $table->dropColumn(['es_version_activa', 'version_anterior_id']);
        });
    }
};
