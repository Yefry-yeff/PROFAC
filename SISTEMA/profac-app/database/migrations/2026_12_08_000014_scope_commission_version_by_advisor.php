<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->unsignedBigInteger('asesor_id')->nullable()->after('periodo');
        });

        DB::table('comision_proyeccion_periodo')
            ->select(['id', 'filtros'])
            ->orderBy('id')
            ->chunkById(200, function ($proyecciones) {
                foreach ($proyecciones as $proyeccion) {
                    $filtros = json_decode((string) $proyeccion->filtros, true);
                    $asesorId = (int) ($filtros['usuario_id'] ?? 0);

                    if ($asesorId > 0) {
                        DB::table('comision_proyeccion_periodo')
                            ->where('id', $proyeccion->id)
                            ->update(['asesor_id' => $asesorId]);
                    }
                }
            });

        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->dropUnique('uk_comision_proyeccion_periodo_version');
        });

        $grupos = DB::table('comision_proyeccion_periodo')
            ->whereNotNull('asesor_id')
            ->select(['periodo', 'asesor_id'])
            ->distinct()
            ->get();

        foreach ($grupos as $grupo) {
            $ids = DB::table('comision_proyeccion_periodo')
                ->whereDate('periodo', $grupo->periodo)
                ->where('asesor_id', $grupo->asesor_id)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $indice => $id) {
                DB::table('comision_proyeccion_periodo')
                    ->where('id', $id)
                    ->update(['version' => $indice + 1]);
            }
        }

        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->unique(
                ['periodo', 'asesor_id', 'version'],
                'uk_comision_proyeccion_periodo_asesor_version'
            );
            $table->index(
                ['asesor_id', 'es_version_activa', 'fecha_inicio', 'fecha_fin'],
                'idx_comision_proyeccion_asesor_version_activa'
            );
            $table->foreign('asesor_id', 'fk_comision_proyeccion_asesor')
                ->references('id')
                ->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->dropForeign('fk_comision_proyeccion_asesor');
            $table->dropIndex('idx_comision_proyeccion_asesor_version_activa');
            $table->dropUnique('uk_comision_proyeccion_periodo_asesor_version');
        });

        $periodos = DB::table('comision_proyeccion_periodo')
            ->select('periodo')
            ->distinct()
            ->pluck('periodo');

        foreach ($periodos as $periodo) {
            $ids = DB::table('comision_proyeccion_periodo')
                ->whereDate('periodo', $periodo)
                ->orderBy('created_at')
                ->orderBy('id')
                ->pluck('id');

            foreach ($ids as $indice => $id) {
                DB::table('comision_proyeccion_periodo')
                    ->where('id', $id)
                    ->update(['version' => $indice + 1]);
            }
        }

        Schema::table('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->unique(
                ['periodo', 'version'],
                'uk_comision_proyeccion_periodo_version'
            );
            $table->dropColumn('asesor_id');
        });
    }
};
