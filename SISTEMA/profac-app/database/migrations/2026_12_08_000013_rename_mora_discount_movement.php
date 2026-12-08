<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('comision_asesor_deuda_movimiento')) {
            return;
        }

        DB::table('comision_asesor_deuda_movimiento')
            ->where('tipo', 'descuento_aplicado')
            ->update([
                'tipo' => 'penalizacion_mora_aplicada',
                'motivo' => DB::raw(
                    "REPLACE(motivo, 'Descuento aplicado', 'Penalización por mora aplicada')"
                ),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('comision_asesor_deuda_movimiento')) {
            return;
        }

        DB::table('comision_asesor_deuda_movimiento')
            ->where('tipo', 'penalizacion_mora_aplicada')
            ->update([
                'tipo' => 'descuento_aplicado',
                'motivo' => DB::raw(
                    "REPLACE(motivo, 'Penalización por mora aplicada', 'Descuento aplicado')"
                ),
                'updated_at' => now(),
            ]);
    }
};
