<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('aplicacion_pagos', 'fecha_evento_comision')) {
            Schema::table('aplicacion_pagos', function (Blueprint $table) {
                $table->dateTime('fecha_evento_comision')->nullable()
                    ->after('fecha_cierre_factura');
            });
        }
        if (!Schema::hasColumn('aplicacion_pagos', 'fecha_comision_efectiva')) {
            Schema::table('aplicacion_pagos', function (Blueprint $table) {
                $table->dateTime('fecha_comision_efectiva')->nullable()
                    ->after('fecha_evento_comision');
            });
        }
        if (!Schema::hasColumn('aplicacion_pagos', 'origen_fecha_comision')) {
            Schema::table('aplicacion_pagos', function (Blueprint $table) {
                $table->string('origen_fecha_comision', 50)->nullable()
                    ->after('fecha_comision_efectiva');
            });
        }

        $indexExists = DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', 'aplicacion_pagos')
            ->where('INDEX_NAME', 'idx_ap_fecha_comision_efectiva')
            ->exists();
        if (!$indexExists) {
            Schema::table('aplicacion_pagos', function (Blueprint $table) {
                $table->index('fecha_comision_efectiva', 'idx_ap_fecha_comision_efectiva');
            });
        }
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
