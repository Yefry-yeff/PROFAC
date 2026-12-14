<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->id();
            $table->date('periodo');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedInteger('version');
            $table->string('estado', 30);
            $table->unsignedSmallInteger('contrato_version');
            $table->json('filtros')->nullable();
            $table->json('resumen_oficial');
            $table->char('hash_snapshot', 64);
            $table->unsignedInteger('cantidad_usuarios')->default(0);
            $table->unsignedInteger('cantidad_facturas')->default(0);
            $table->unsignedInteger('cantidad_registros')->default(0);
            $table->decimal('comision_escala_bruta', 18, 4)->default(0);
            $table->decimal('retencion_pago_tardio', 18, 4)->default(0);
            $table->decimal('comision_escala_neta', 18, 4)->default(0);
            $table->decimal('comision_politica_anterior', 18, 4)->default(0);
            $table->decimal('comision_base_oficial', 18, 4)->default(0);
            $table->unsignedBigInteger('usuario_creador');
            $table->unsignedBigInteger('usuario_autorizador')->nullable();
            $table->unsignedBigInteger('usuario_cerro')->nullable();
            $table->dateTime('fecha_autorizacion')->nullable();
            $table->dateTime('fecha_cierre')->nullable();
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['periodo', 'version'], 'uk_comision_proyeccion_periodo_version');
            $table->index(['periodo', 'estado'], 'idx_comision_proyeccion_periodo_estado');
            $table->index('hash_snapshot');
            $table->foreign('usuario_creador')->references('id')->on('users');
            $table->foreign('usuario_autorizador')->references('id')->on('users')->nullOnDelete();
            $table->foreign('usuario_cerro')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('comision_proyeccion_detalle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->unsignedInteger('secuencia');
            $table->char('linea_uid', 64);
            $table->string('tipo_fuente', 30);
            $table->string('estado_inclusion', 30);
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('usuario_nombre', 150)->nullable();
            $table->unsignedInteger('rol_id')->nullable();
            $table->string('rol_nombre', 100)->nullable();
            $table->string('capacidad', 50)->nullable();
            $table->unsignedBigInteger('factura_id')->nullable();
            $table->string('factura_referencia', 150)->nullable();
            $table->unsignedBigInteger('producto_id')->nullable();
            $table->string('producto_nombre', 255)->nullable();
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->string('cliente_nombre', 255)->nullable();
            $table->string('linea_key', 255)->nullable();
            $table->decimal('cantidad', 18, 4)->default(0);
            $table->decimal('base_comisionable', 18, 4)->default(0);
            $table->decimal('porcentaje_comision', 10, 4)->default(0);
            $table->decimal('comision_bruta', 18, 4)->default(0);
            $table->decimal('retencion_pago_tardio', 18, 4)->default(0);
            $table->decimal('comision_neta', 18, 4)->default(0);
            $table->text('motivo_exclusion')->nullable();
            $table->json('payload_snapshot');
            $table->timestamps();

            $table->unique(
                ['comision_proyeccion_periodo_id', 'secuencia'],
                'uk_comision_proyeccion_detalle_secuencia'
            );
            $table->index(
                ['comision_proyeccion_periodo_id', 'usuario_id'],
                'idx_comision_proyeccion_detalle_usuario'
            );
            $table->index(
                ['comision_proyeccion_periodo_id', 'factura_id'],
                'idx_comision_proyeccion_detalle_factura'
            );
            $table->index(['tipo_fuente', 'estado_inclusion'], 'idx_comision_proyeccion_detalle_fuente');
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_detalle_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
        });

        Schema::create('comision_proyeccion_estado_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_proyeccion_periodo_id');
            $table->string('estado_anterior', 30)->nullable();
            $table->string('estado_nuevo', 30);
            $table->unsignedBigInteger('usuario_id');
            $table->string('usuario_nombre', 150);
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->index(
                ['comision_proyeccion_periodo_id', 'created_at'],
                'idx_comision_proyeccion_estado_fecha'
            );
            $table->foreign(
                'comision_proyeccion_periodo_id',
                'fk_comision_proyeccion_estado_periodo'
            )
                ->references('id')
                ->on('comision_proyeccion_periodo')
                ->cascadeOnDelete();
            $table->foreign('usuario_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_proyeccion_estado_log');
        Schema::dropIfExists('comision_proyeccion_detalle');
        Schema::dropIfExists('comision_proyeccion_periodo');
    }
};
