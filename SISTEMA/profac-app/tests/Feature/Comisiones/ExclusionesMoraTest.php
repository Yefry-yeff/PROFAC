<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionMoraExclusion;
use App\Services\Comisiones\CalculadorMoraGlobalComisiones;
use App\Services\Comisiones\GestorExclusionesMora;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ExclusionesMoraTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_exclusiones_' . bin2hex(random_bytes(4));

        DB::statement("CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->unsignedInteger('rol_id');
            $table->unsignedInteger('estado_id');
        });
        Schema::create('cliente', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('nombre');
        });
        Schema::create('pago_venta', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factura_id');
            $table->unsignedInteger('estado_venta_id');
            $table->decimal('monto', 12, 2);
        });
        Schema::create('factura', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('cliente_id');
            $table->string('nombre_cliente');
            $table->string('cai');
            $table->unsignedInteger('numero_secuencia_cai');
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento');
            $table->unsignedBigInteger('vendedor');
            $table->unsignedBigInteger('users_id');
            $table->unsignedBigInteger('gestor_entrega');
            $table->unsignedInteger('estado_venta_id')->default(1);
            $table->unsignedInteger('tipo_venta_id')->default(1);
            $table->decimal('total', 12, 2);
            $table->decimal('sub_total', 12, 2);
        });
        Schema::create('aplicacion_pagos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('factura_id');
            $table->unsignedInteger('estado')->default(1);
            $table->unsignedInteger('estado_cerrado')->nullable();
            $table->decimal('saldo', 12, 2);
            $table->decimal('total_factura_cargo', 12, 2)->nullable();
        });
        Schema::create('comision_proyeccion_periodo', function (Blueprint $table) {
            $table->id();
            $table->date('periodo');
            $table->string('estado');
        });

        $migration = require database_path(
            'migrations/2026_12_08_000003_create_comision_mora_exclusion_tables.php'
        );
        $migration->up();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador', 'rol_id' => 1, 'estado_id' => 1],
            ['id' => 2, 'name' => 'Asesor', 'rol_id' => 2, 'estado_id' => 1],
        ]);
        DB::table('cliente')->insert([
            ['id' => 10, 'nombre' => 'Cliente A'],
            ['id' => 20, 'nombre' => 'Cliente B'],
        ]);
        $this->factura(101, 10);
        $this->factura(102, 10);
        $this->factura(201, 20);
        $this->factura(202, 20);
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

    public function test_applies_all_scopes_and_freezes_global_client_invoices_without_future_scope(): void
    {
        $gestor = app(GestorExclusionesMora::class);
        $facturaGlobal = $gestor->crearFacturaGlobal(101, 1, 'Excluir factura específica.');
        $clienteGlobal = $gestor->crearClienteGlobal(
            20,
            false,
            1,
            'Excluir únicamente facturas existentes del cliente.'
        );

        $this->assertSame(2, $clienteGlobal->cantidad_facturas_congeladas);
        $this->assertSame([201, 202], $clienteGlobal->facturasCongeladas->pluck('factura_id')->all());
        $this->factura(203, 20);

        $resultado = $this->calcularConExclusiones();
        $this->assertSame(3, $resultado['resumen']['facturas_excluidas']);
        $this->assertEquals(3.0, $resultado['resumen']['penalizacion_excluida']);
        $this->assertEquals(2.0, $resultado['resumen']['penalizacion_autorizada']);
        $this->assertSame([101, 201, 202], $this->idsExcluidos($resultado));

        $revocada = $gestor->revocar($facturaGlobal->id, 1, 'Se rehabilita la factura.');
        $this->assertSame(ModelComisionMoraExclusion::ESTADO_REVOCADA, $revocada->estado);
        $this->assertCount(2, $revocada->logs);
        $this->assertSame(2, $this->calcularConExclusiones()['resumen']['facturas_excluidas']);

        $gestor->crearFacturaPeriodo(203, '2026-12', 1, 'Excluir en diciembre.');
        $this->assertSame(
            [201, 202, 203],
            $this->idsExcluidos($this->calcularConExclusiones())
        );

        $gestor->crearClientePeriodo(10, '2026-12', 1, 'Excluir cliente en diciembre.');
        $final = $this->calcularConExclusiones();
        $this->assertSame(5, $final['resumen']['facturas_excluidas']);
        $this->assertEquals(0.0, $final['resumen']['penalizacion_autorizada']);
        $this->assertSame(5, collect($final['detalle'])->where('excluida', true)->count());
    }

    public function test_global_client_future_scope_applies_to_invoices_created_later_and_rejects_duplicate(): void
    {
        $gestor = app(GestorExclusionesMora::class);
        $exclusion = $gestor->crearClienteGlobal(
            10,
            true,
            1,
            'Excluir también facturas futuras.'
        );
        $this->assertTrue($exclusion->aplica_facturas_futuras);
        $this->assertSame(0, $exclusion->cantidad_facturas_congeladas);

        $this->factura(103, 10);

        $resultado = $this->calcularConExclusiones();
        $this->assertSame([101, 102, 103], $this->idsExcluidos($resultado));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('mismo alcance');
        $gestor->crearClienteGlobal(10, false, 1, 'Intento duplicado.');
    }

    public function test_blocks_period_exclusion_changes_after_period_is_closed(): void
    {
        $gestor = app(GestorExclusionesMora::class);
        $exclusion = $gestor->crearFacturaPeriodo(101, '2026-12', 1, 'Exclusión previa.');
        DB::table('comision_proyeccion_periodo')->insert([
            'periodo' => '2026-12-01',
            'estado' => 'cerrada',
        ]);

        try {
            $gestor->crearClientePeriodo(10, '2026-12', 1, 'No debe permitirse.');
            $this->fail('Se esperaba bloqueo del período cerrado.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('período cerrado', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('período cerrado');
        $gestor->revocar($exclusion->id, 1, 'No debe permitirse.');
    }

    private function calcularConExclusiones(): array
    {
        $calculo = app(CalculadorMoraGlobalComisiones::class)->calcular(
            '2026-12-31',
            1,
            '2026-12-01'
        );

        return app(GestorExclusionesMora::class)->aplicar($calculo, '2026-12');
    }

    private function idsExcluidos(array $resultado): array
    {
        return collect($resultado['detalle'])
            ->where('excluida', true)
            ->pluck('factura_id')
            ->sort()
            ->values()
            ->all();
    }

    private function factura(int $id, int $clienteId): void
    {
        DB::table('factura')->insert([
            'id' => $id,
            'cliente_id' => $clienteId,
            'nombre_cliente' => 'Cliente ' . $clienteId,
            'cai' => 'FAC-' . $id,
            'numero_secuencia_cai' => $id,
            'fecha_emision' => '2026-12-01',
            'fecha_vencimiento' => '2026-12-10',
            'vendedor' => 2,
            'users_id' => 2,
            'gestor_entrega' => 2,
            'estado_venta_id' => 1,
            'tipo_venta_id' => 1,
            'total' => 100,
            'sub_total' => 100,
        ]);
        DB::table('aplicacion_pagos')->insert([
            'factura_id' => $id,
            'estado' => 1,
            'saldo' => 100,
            'total_factura_cargo' => 100,
        ]);
    }
}
