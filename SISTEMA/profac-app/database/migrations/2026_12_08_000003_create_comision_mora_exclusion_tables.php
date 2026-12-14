<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_mora_exclusion', function (Blueprint $table) {
            $table->id();
            $table->string('alcance', 20);
            $table->string('tipo_objeto', 20);
            $table->date('periodo')->nullable();
            $table->unsignedBigInteger('factura_id')->nullable();
            $table->unsignedBigInteger('cliente_id')->nullable();
            $table->boolean('aplica_facturas_futuras')->default(false);
            $table->unsignedInteger('cantidad_facturas_congeladas')->default(0);
            $table->string('estado', 20);
            $table->string('clave_activa', 100)->nullable();
            $table->text('motivo');
            $table->unsignedBigInteger('usuario_creador');
            $table->string('usuario_creador_nombre', 150);
            $table->unsignedBigInteger('usuario_revocador')->nullable();
            $table->string('usuario_revocador_nombre', 150)->nullable();
            $table->dateTime('fecha_revocacion')->nullable();
            $table->text('motivo_revocacion')->nullable();
            $table->timestamps();

            $table->index(
                ['estado', 'alcance', 'periodo'],
                'idx_mora_exclusion_estado_alcance'
            );
            $table->index(
                ['tipo_objeto', 'factura_id'],
                'idx_mora_exclusion_factura'
            );
            $table->index(
                ['tipo_objeto', 'cliente_id'],
                'idx_mora_exclusion_cliente'
            );
            $table->unique('clave_activa', 'uk_mora_exclusion_clave_activa');
            $table->foreign('usuario_creador', 'fk_mora_exclusion_creador')
                ->references('id')
                ->on('users');
            $table->foreign('usuario_revocador', 'fk_mora_exclusion_revocador')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::create('comision_mora_exclusion_factura', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_mora_exclusion_id');
            $table->unsignedBigInteger('factura_id');
            $table->timestamps();

            $table->unique(
                ['comision_mora_exclusion_id', 'factura_id'],
                'uk_mora_exclusion_factura'
            );
            $table->index('factura_id', 'idx_mora_exclusion_factura_id');
            $table->foreign(
                'comision_mora_exclusion_id',
                'fk_mora_exclusion_factura_exclusion'
            )
                ->references('id')
                ->on('comision_mora_exclusion')
                ->cascadeOnDelete();
        });

        Schema::create('comision_mora_exclusion_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('comision_mora_exclusion_id');
            $table->string('evento', 20);
            $table->unsignedBigInteger('usuario_id');
            $table->string('usuario_nombre', 150);
            $table->text('motivo');
            $table->json('payload');
            $table->timestamps();

            $table->index(
                ['comision_mora_exclusion_id', 'created_at'],
                'idx_mora_exclusion_log_fecha'
            );
            $table->foreign(
                'comision_mora_exclusion_id',
                'fk_mora_exclusion_log_exclusion'
            )
                ->references('id')
                ->on('comision_mora_exclusion')
                ->cascadeOnDelete();
            $table->foreign('usuario_id', 'fk_mora_exclusion_log_usuario')
                ->references('id')
                ->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_mora_exclusion_log');
        Schema::dropIfExists('comision_mora_exclusion_factura');
        Schema::dropIfExists('comision_mora_exclusion');
    }
};
