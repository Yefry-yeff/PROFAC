<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comision_proyeccion_snapshot_completo', function (Blueprint $table) {
            $table->json('huellas_componentes')->nullable()->after('decision_historica');
        });

        Schema::create('comision_proyeccion_verificacion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->char('hash_snapshot_oficial', 64);
            $table->char('hash_snapshot_actual', 64);
            $table->boolean('vigente');
            $table->json('componentes_cambiados');
            $table->json('huellas_actuales');
            $table->json('resumen_actual');
            $table->unsignedBigInteger('usuario_id');
            $table->string('usuario_nombre', 150);
            $table->timestamps();

            $table->index(
                ['comision_proyeccion_periodo_id', 'created_at'],
                'idx_comision_proyeccion_verificacion_fecha'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_verificacion_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
            $table->foreign('usuario_id')
                ->references('id')
                ->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_proyeccion_verificacion');

        Schema::table('comision_proyeccion_snapshot_completo', function (Blueprint $table) {
            $table->dropColumn('huellas_componentes');
        });
    }
};
