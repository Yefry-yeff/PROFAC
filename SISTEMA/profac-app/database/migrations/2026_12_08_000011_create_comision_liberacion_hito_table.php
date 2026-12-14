<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comision_liberacion_hito', function (Blueprint $table) {
            $table->id();
            $table->date('periodo');
            $table->string('hito', 40);
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('usuario_nombre', 150);
            $table->text('observacion');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['periodo', 'hito'], 'uk_comision_liberacion_periodo_hito');
            $table->foreign('usuario_id', 'fk_comision_liberacion_usuario')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comision_liberacion_hito');
    }
};
