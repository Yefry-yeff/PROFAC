<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_mora_historica_decision', function (Blueprint $table) {
            $table->id();
            $table->date('fecha_corte_calculo');
            $table->date('fecha_corte_historico');
            $table->decimal('porcentaje', 8, 4);
            $table->unsignedInteger('version');
            $table->string('decision', 20);
            $table->char('hash_snapshot', 64);
            $table->unsignedInteger('cantidad_facturas')->default(0);
            $table->unsignedInteger('cantidad_clientes')->default(0);
            $table->unsignedInteger('cantidad_asesores')->default(0);
            $table->decimal('saldo_total', 18, 2)->default(0);
            $table->decimal('penalizacion_potencial', 18, 2)->default(0);
            $table->decimal('penalizacion_incorporada', 18, 2)->default(0);
            $table->unsignedBigInteger('usuario_decisor');
            $table->string('usuario_nombre', 150);
            $table->text('motivo');
            $table->timestamps();

            $table->unique(
                ['fecha_corte_historico', 'version'],
                'uk_mora_historica_corte_version'
            );
            $table->index(
                ['fecha_corte_historico', 'decision'],
                'idx_mora_historica_corte_decision'
            );
            $table->index('hash_snapshot', 'idx_mora_historica_hash');
            $table->foreign('usuario_decisor', 'fk_mora_historica_usuario')
                ->references('id')
                ->on('users');
        });

        Schema::create('comision_mora_historica_decision_detalle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_mora_historica_decision_id');
            $table->unsignedInteger('secuencia');
            $table->unsignedBigInteger('factura_id');
            $table->string('factura_referencia', 150)->nullable();
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->string('cliente_nombre', 255)->nullable();
            $table->unsignedBigInteger('asesor_id')->nullable();
            $table->string('asesor_nombre', 150);
            $table->string('estado_asesor', 30);
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento');
            $table->unsignedInteger('dias_mora');
            $table->decimal('saldo', 18, 2);
            $table->decimal('porcentaje', 8, 4);
            $table->decimal('penalizacion', 18, 2);
            $table->boolean('incorporada');
            $table->boolean('requiere_revision')->default(false);
            $table->json('payload_snapshot');
            $table->timestamps();

            $table->unique(
                ['comision_mora_historica_decision_id', 'factura_id'],
                'uk_mora_historica_detalle_factura'
            );
            $table->index(
                ['comision_mora_historica_decision_id', 'asesor_id'],
                'idx_mora_historica_detalle_asesor'
            );
            $table->index(
                ['comision_mora_historica_decision_id', 'cliente_id'],
                'idx_mora_historica_detalle_cliente'
            );
            $table->foreign(
                'comision_mora_historica_decision_id',
                'fk_mora_historica_detalle_decision'
            )
                ->references('id')
                ->on('comision_mora_historica_decision')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_mora_historica_decision_detalle');
        Schema::dropIfExists('comision_mora_historica_decision');
    }
};
