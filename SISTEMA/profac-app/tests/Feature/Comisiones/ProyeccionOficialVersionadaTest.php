<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionProyeccionDetalle;
use App\Models\Comisiones\ModelComisionProyeccionPeriodo;
use App\Services\Comisiones\GestorProyeccionOficial;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ProyeccionOficialVersionadaTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_proyeccion_' . bin2hex(random_bytes(4));

        DB::statement("CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);

        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
        });

        $migration = require database_path(
            'migrations/2026_12_08_000001_create_comision_proyeccion_oficial_tables.php'
        );
        $migration->up();
        (require database_path(
            'migrations/2026_12_08_000012_simplify_commission_preliminary_flow.php'
        ))->up();
        (require database_path(
            'migrations/2026_12_08_000014_scope_commission_version_by_advisor.php'
        ))->up();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador'],
            ['id' => 2, 'name' => 'Ana Asesora'],
        ]);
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

    public function test_creates_versioned_draft_with_structured_snapshot_and_audit_log(): void
    {
        $gestor = app(GestorProyeccionOficial::class);

        $primera = $gestor->crearBorrador(
            '2026-12-01',
            '2026-12-31',
            $this->filas(),
            $this->excluidas(),
            [2 => 25.50],
            ['usuario_id' => 2, 'rol_id' => 2],
            1,
            'Primera versión',
            [2 => 'activo']
        );
        $segunda = $gestor->crearBorrador(
            '2026-12-01',
            '2026-12-31',
            array_reverse($this->filas()),
            $this->excluidas(),
            [2 => 25.50],
            ['rol_id' => 2, 'usuario_id' => 2],
            1,
            'Segunda versión',
            [2 => 'activo']
        );

        $this->assertSame(1, $primera->version);
        $this->assertSame(2, $segunda->version);
        $this->assertSame(ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR, $primera->estado);
        $this->assertSame($primera->hash_snapshot, $segunda->hash_snapshot);
        $this->assertSame(1, $primera->cantidad_usuarios);
        $this->assertSame(2, $primera->cantidad_facturas);
        $this->assertSame(2, $primera->cantidad_registros);
        $this->assertEquals(180.0, (float) $primera->comision_escala_bruta);
        $this->assertEquals(30.0, (float) $primera->retencion_pago_tardio);
        $this->assertEquals(150.0, (float) $primera->comision_escala_neta);
        $this->assertEquals(25.50, (float) $primera->comision_politica_anterior);
        $this->assertEquals(175.50, (float) $primera->comision_base_oficial);
        $this->assertSame('completo', $primera->resumen_oficial['estado']);

        $this->assertCount(4, $primera->detalles);
        $this->assertSame(
            2,
            $primera->detalles
                ->where('tipo_fuente', ModelComisionProyeccionDetalle::FUENTE_ESCALA)
                ->count()
        );
        $this->assertSame(
            1,
            $primera->detalles
                ->where('tipo_fuente', ModelComisionProyeccionDetalle::FUENTE_POLITICA_ANTERIOR)
                ->count()
        );
        $this->assertSame(
            1,
            $primera->detalles
                ->where('estado_inclusion', ModelComisionProyeccionDetalle::EXCLUIDA_TECNICA)
                ->count()
        );
        $this->assertCount(1, $primera->estadosLog);
        $this->assertNull($primera->estadosLog->first()->estado_anterior);
        $this->assertSame('preliminar', $primera->estadosLog->first()->estado_nuevo);
    }

    public function test_uses_only_preliminary_state_before_closure(): void
    {
        $gestor = app(GestorProyeccionOficial::class);
        $proyeccion = $gestor->crearBorrador(
            '2026-12-01',
            '2026-12-31',
            $this->filas(),
            [],
            [],
            ['usuario_id' => 2, 'rol_id' => 2],
            1
        );

        $this->assertSame(
            ModelComisionProyeccionPeriodo::ESTADO_PRELIMINAR,
            $proyeccion->estado
        );
        $this->assertTrue($proyeccion->es_version_activa);
        $this->assertCount(1, $proyeccion->estadosLog);
        $this->assertFalse(method_exists($gestor, 'enviarRevision'));
        $this->assertFalse(method_exists($gestor, 'marcarListaParaCierre'));
        $this->assertFalse(method_exists($gestor, 'devolverABorrador'));
    }

    private function filas(): array
    {
        return [
            [
                'usuario_id' => 2,
                'usuario' => 'Ana Asesora',
                'rol_id' => 3,
                'rol_nombre' => 'Teleasesor',
                'capacidad' => 'TELEASESOR',
                'factura_id' => 1001,
                'factura' => 'FAC-1001',
                'producto_id' => 501,
                'producto' => 'Producto A',
                'cliente_id' => 91,
                'cliente' => 'Cliente A',
                'linea_key' => '1001|501',
                'cantidad' => 2,
                'base_comisionable' => 1000,
                'porcentaje_promedio' => 10,
                'comision_bruta' => 120,
                'retencion_mora' => 20,
                'comision_proyectada' => 100,
            ],
            [
                'usuario_id' => 2,
                'usuario' => 'Ana Asesora',
                'rol_id' => 2,
                'rol_nombre' => 'Asesor Comercial',
                'capacidad' => 'ASESOR',
                'factura_id' => 1002,
                'factura' => 'FAC-1002',
                'producto_id' => 502,
                'producto' => 'Producto B',
                'cliente_id' => 92,
                'cliente' => 'Cliente B',
                'linea_key' => '1002|502',
                'cantidad' => 1,
                'base_comisionable' => 500,
                'porcentaje_promedio' => 10,
                'comision_bruta' => 60,
                'retencion_mora' => 10,
                'comision_proyectada' => 50,
            ],
        ];
    }

    private function excluidas(): array
    {
        return [[
            'usuario_id' => 2,
            'usuario' => 'Ana Asesora',
            'rol_id' => 2,
            'rol_nombre' => 'Asesor Comercial',
            'factura_id' => 1003,
            'factura' => 'FAC-1003',
            'producto_id' => 503,
            'producto' => 'Producto excluido',
            'cliente_id' => 93,
            'cliente' => 'Cliente C',
            'razon_no_comisionable' => 'Sin escala aplicable',
        ]];
    }
}
