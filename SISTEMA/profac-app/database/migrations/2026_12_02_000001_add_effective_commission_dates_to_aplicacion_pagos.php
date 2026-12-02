<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aplicacion_pagos', function (Blueprint $table) {
            $table->dateTime('fecha_evento_comision')->nullable()
                ->after('fecha_cierre_factura');
            $table->dateTime('fecha_comision_efectiva')->nullable()
                ->after('fecha_evento_comision');
            $table->string('origen_fecha_comision', 50)->nullable()
                ->after('fecha_comision_efectiva');

            $table->index('fecha_comision_efectiva', 'idx_ap_fecha_comision_efectiva');
        });
    }

    public function down(): void
    {
        Schema::table('aplicacion_pagos', function (Blueprint $table) {
            $table->dropIndex('idx_ap_fecha_comision_efectiva');
            $table->dropColumn([
                'fecha_evento_comision',
                'fecha_comision_efectiva',
                'origen_fecha_comision',
            ]);
        });
    }
};
