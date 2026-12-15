<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aplicacion_pagos', function (Blueprint $table) {
            $table->date('fecha_comprobante_retencion')->nullable();
            $table->dateTime('fecha_registro_retencion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('aplicacion_pagos', function (Blueprint $table) {
            $table->dropColumn(['fecha_comprobante_retencion', 'fecha_registro_retencion']);
        });
    }
};
