<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_proyeccion_snapshot_completo', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->date('periodo');
            $table->unsignedSmallInteger('contrato_mora_version');
            $table->unsignedSmallInteger('contrato_consolidado_version');
            $table->char('hash_snapshot_completo', 64);
            $table->json('parametros_mora');
            $table->json('resumen_mora');
            $table->json('incidencias_mora');
            $table->json('control_exclusiones');
            $table->json('decision_historica')->nullable();
            $table->json('resumen_consolidado');
            $table->unsignedInteger('cantidad_facturas_mora')->default(0);
            $table->unsignedInteger('cantidad_exclusiones')->default(0);
            $table->unsignedInteger('cantidad_asesores')->default(0);
            $table->decimal('saldo_mora_total', 18, 2)->default(0);
            $table->decimal('penalizacion_total', 18, 2)->default(0);
            $table->decimal('penalizacion_autorizada', 18, 2)->default(0);
            $table->decimal('penalizacion_excluida', 18, 2)->default(0);
            $table->decimal('comision_final', 18, 4)->default(0);
            $table->decimal('deuda_siguiente', 18, 2)->default(0);
            $table->decimal('credito_siguiente', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(
                'comision_proyeccion_periodo_id',
                'uk_comision_proyeccion_snapshot_periodo_id'
            );
            $table->unique(
                ['periodo', 'hash_snapshot_completo'],
                'uk_comision_proyeccion_snapshot_hash'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_snapshot_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
        });

        Schema::create('comision_proyeccion_mora_detalle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->unsignedInteger('secuencia');
            $table->unsignedBigInteger('factura_id');
            $table->string('factura_referencia', 150)->nullable();
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->string('cliente_nombre', 255)->nullable();
            $table->unsignedBigInteger('asesor_id')->nullable();
            $table->string('asesor_nombre', 150)->nullable();
            $table->string('estado_asesor', 30);
            $table->date('fecha_emision')->nullable();
            $table->date('fecha_vencimiento');
            $table->unsignedInteger('dias_mora');
            $table->string('cartera', 30);
            $table->decimal('saldo', 18, 2);
            $table->decimal('porcentaje', 10, 4);
            $table->decimal('penalizacion', 18, 2);
            $table->boolean('excluida')->default(false);
            $table->json('exclusion_ids');
            $table->decimal('penalizacion_excluida', 18, 2)->default(0);
            $table->decimal('penalizacion_autorizada', 18, 2)->default(0);
            $table->boolean('requiere_revision')->default(false);
            $table->json('payload_snapshot');
            $table->timestamps();

            $table->unique(
                ['comision_proyeccion_periodo_id', 'secuencia'],
                'uk_comision_proyeccion_mora_secuencia'
            );
            $table->index(
                ['comision_proyeccion_periodo_id', 'asesor_id'],
                'idx_comision_proyeccion_mora_asesor'
            );
            $table->index(
                ['comision_proyeccion_periodo_id', 'factura_id'],
                'idx_comision_proyeccion_mora_factura'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_mora_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
        });

        Schema::create('comision_proyeccion_asesor_resumen', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->unsignedBigInteger('asesor_id');
            $table->string('asesor_nombre', 150);
            $table->string('estado_asesor', 30);
            $table->json('roles');
            $table->decimal('comision_base_oficial', 18, 4)->default(0);
            $table->decimal('saldo_cuenta_anterior', 18, 2)->default(0);
            $table->decimal('deuda_anterior', 18, 2)->default(0);
            $table->decimal('credito_anterior', 18, 2)->default(0);
            $table->decimal('penalizacion_historica_potencial', 18, 2)->default(0);
            $table->decimal('penalizacion_historica_autorizada', 18, 2)->default(0);
            $table->decimal('penalizacion_corriente', 18, 2)->default(0);
            $table->decimal('penalizacion_sin_clasificar', 18, 2)->default(0);
            $table->decimal('penalizacion_nueva_autorizada', 18, 2)->default(0);
            $table->decimal('penalizacion_excluida', 18, 2)->default(0);
            $table->decimal('credito_aplicado_mora', 18, 2)->default(0);
            $table->decimal('penalizacion_despues_credito', 18, 2)->default(0);
            $table->decimal('total_por_descontar', 18, 2)->default(0);
            $table->decimal('descuento_aplicado', 18, 4)->default(0);
            $table->decimal('comision_final', 18, 4)->default(0);
            $table->decimal('deuda_siguiente', 18, 2)->default(0);
            $table->decimal('credito_siguiente', 18, 2)->default(0);
            $table->unsignedInteger('facturas_mora')->default(0);
            $table->unsignedInteger('facturas_excluidas')->default(0);
            $table->boolean('requiere_revision')->default(false);
            $table->json('payload_snapshot');
            $table->timestamps();

            $table->unique(
                ['comision_proyeccion_periodo_id', 'asesor_id'],
                'uk_comision_proyeccion_asesor'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_asesor_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_proyeccion_asesor_resumen');
        Schema::dropIfExists('comision_proyeccion_mora_detalle');
        Schema::dropIfExists('comision_proyeccion_snapshot_completo');
    }
};
