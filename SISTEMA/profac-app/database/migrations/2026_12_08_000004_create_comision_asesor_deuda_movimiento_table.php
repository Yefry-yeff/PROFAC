<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_asesor_deuda_movimiento', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asesor_id');
            $table->string('asesor_nombre', 150);
            $table->unsignedInteger('asesor_estado_id')->nullable();
            $table->date('periodo');
            $table->string('tipo', 30);
            $table->string('naturaleza', 10);
            $table->decimal('monto', 18, 2);
            $table->decimal('saldo_anterior', 18, 2);
            $table->decimal('saldo_posterior', 18, 2);
            $table->string('referencia_tipo', 50);
            $table->string('referencia_id', 100);
            $table->string('clave_idempotencia', 191);
            $table->unsignedBigInteger('movimiento_origen_id')->nullable();
            $table->unsignedBigInteger('usuario_registro');
            $table->string('usuario_nombre', 150);
            $table->text('motivo');
            $table->dateTime('fecha_movimiento');
            $table->timestamps();

            $table->unique('clave_idempotencia', 'uk_asesor_deuda_idempotencia');
            $table->unique('movimiento_origen_id', 'uk_asesor_deuda_reversion_origen');
            $table->index(
                ['asesor_id', 'periodo', 'id'],
                'idx_asesor_deuda_periodo'
            );
            $table->index(
                ['referencia_tipo', 'referencia_id'],
                'idx_asesor_deuda_referencia'
            );
            $table->index(['tipo', 'periodo'], 'idx_asesor_deuda_tipo_periodo');
            $table->foreign('movimiento_origen_id', 'fk_asesor_deuda_movimiento_origen')
                ->references('id')
                ->on('comision_asesor_deuda_movimiento')
                ->nullOnDelete();
            $table->foreign('usuario_registro', 'fk_asesor_deuda_usuario')
                ->references('id')
                ->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_asesor_deuda_movimiento');
    }
};
