<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionLiberacionHito;
use App\Services\Comisiones\GestorLiberacionGradualComision;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class GestorLiberacionGradualComisionTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_liberacion_' . bin2hex(random_bytes(4));

        DB::statement(
            "CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
        });
        Schema::create('comision_proyeccion_cierre', function (Blueprint $table) {
            $table->id();
        });
        $migration = require database_path(
            'migrations/2026_12_08_000011_create_comision_liberacion_hito_table.php'
        );
        $migration->up();

        DB::table('users')->insert(['id' => 1, 'name' => 'Administrador']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('mysql');
        config()->set('database.connections.mysql.database', $this->originalDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::statement("DROP DATABASE IF EXISTS `{$this->tempDatabase}`");

        parent::tearDown();
    }

    public function test_requires_ordered_immutable_evidence_for_first_closure(): void
    {
        $gestor = app(GestorLiberacionGradualComision::class);

        try {
            $gestor->registrar(
                '2026-12-31',
                ModelComisionLiberacionHito::HITO_COMPARACION,
                1,
                'Comparación aprobada.'
            );
            $this->fail('Se esperaba el bloqueo por secuencia incompleta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('simulacion_validada', $exception->getMessage());
        }

        $simulacion = $gestor->registrar(
            '2026-12-31',
            ModelComisionLiberacionHito::HITO_SIMULACION,
            1,
            'Simulación revisada.'
        );
        $reintento = $gestor->registrar(
            '2026-12-01',
            ModelComisionLiberacionHito::HITO_SIMULACION,
            1,
            'Simulación revisada.'
        );
        $this->assertSame($simulacion->id, $reintento->id);

        try {
            $gestor->registrar(
                '2026-12-01',
                ModelComisionLiberacionHito::HITO_SIMULACION,
                1,
                'Evidencia reemplazada.'
            );
            $this->fail('Se esperaba la protección de evidencia inmutable.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('inmutable', $exception->getMessage());
        }

        try {
            $gestor->exigirPrimerCierreControlado('2026-12-01');
            $this->fail('Se esperaba el bloqueo del primer cierre.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('primer cierre', $exception->getMessage());
        }

        foreach (array_slice(ModelComisionLiberacionHito::SECUENCIA, 1) as $hito) {
            $gestor->registrar('2026-12-01', $hito, 1, 'Evidencia de ' . $hito . '.');
        }

        $estado = $gestor->estado('2026-12-20');
        $this->assertTrue($estado['primer_cierre_pendiente']);
        $this->assertTrue($estado['lista_para_primer_cierre']);
        $this->assertCount(5, ModelComisionLiberacionHito::all());
        $gestor->exigirPrimerCierreControlado('2026-12-01');

        DB::table('comision_proyeccion_cierre')->insert(['id' => 1]);
        $gestor->exigirPrimerCierreControlado('2027-01-01');
        $this->assertFalse($gestor->estado('2027-01-01')['primer_cierre_pendiente']);
    }
}
