<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionMoraHistoricaDecision;
use App\Services\Comisiones\GestorDecisionMoraHistorica;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DecisionMoraHistoricaTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_mora_historica_' . bin2hex(random_bytes(4));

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

        $migration = require database_path(
            'migrations/2026_12_08_000002_create_comision_mora_historica_decision_tables.php'
        );
        $migration->up();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador', 'rol_id' => 1, 'estado_id' => 1],
            ['id' => 2, 'name' => 'Asesora Inactiva', 'rol_id' => 2, 'estado_id' => 2],
            ['id' => 3, 'name' => 'Asesor Activo', 'rol_id' => 2, 'estado_id' => 1],
        ]);
        $this->factura(101, 10, 3, '2026-11-30', '2026-12-01', 100);
        $this->factura(102, 20, 2, '2026-10-01', '2026-11-01', 200);
        $this->factura(103, 30, 3, '2026-12-01', '2026-12-02', 300);
        $this->factura(104, 40, 3, '2026-11-01', '2026-12-08', 400);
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

    public function test_registers_immutable_versioned_historical_decisions_with_frozen_details(): void
    {
        $gestor = app(GestorDecisionMoraHistorica::class);
        $fuentesAntes = $this->conteosFuentes();

        $incorporada = $gestor->registrar(
            '2026-12-08',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR,
            1,
            'Se incorpora la carga histórica inicial.'
        );

        $this->assertSame(1, $incorporada->version);
        $this->assertSame('incorporar', $incorporada->decision);
        $this->assertSame(2, $incorporada->cantidad_facturas);
        $this->assertSame(2, $incorporada->cantidad_clientes);
        $this->assertSame(2, $incorporada->cantidad_asesores);
        $this->assertEquals(300.0, (float) $incorporada->saldo_total);
        $this->assertEquals(3.0, (float) $incorporada->penalizacion_potencial);
        $this->assertEquals(3.0, (float) $incorporada->penalizacion_incorporada);
        $this->assertSame('Administrador', $incorporada->usuario_nombre);
        $this->assertCount(2, $incorporada->detalles);
        $this->assertSame([101, 102], $incorporada->detalles->pluck('factura_id')->all());
        $this->assertTrue($incorporada->detalles->every('incorporada', true));
        $this->assertSame(
            ['activo', 'inactivo'],
            $incorporada->detalles->pluck('estado_asesor')->sort()->values()->all()
        );

        $rechazada = $gestor->registrar(
            '2026-12-08',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_NO_INCORPORAR,
            1,
            'Se reemplaza la decisión anterior sin modificarla.'
        );

        $this->assertSame(2, $rechazada->version);
        $this->assertEquals(3.0, (float) $rechazada->penalizacion_potencial);
        $this->assertEquals(0.0, (float) $rechazada->penalizacion_incorporada);
        $this->assertTrue($rechazada->detalles->every('incorporada', false));
        $this->assertSame(2, $gestor->vigente('2026-12', '2026-12-01')->version);
        $this->assertEquals(
            3.0,
            (float) ModelComisionMoraHistoricaDecision::findOrFail($incorporada->id)
                ->penalizacion_incorporada
        );
        $this->assertSame($fuentesAntes, $this->conteosFuentes());
    }

    public function test_rejects_an_identical_historical_decision_version(): void
    {
        $gestor = app(GestorDecisionMoraHistorica::class);
        $argumentos = [
            '2026-12-08',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR,
            1,
            'Primera decisión.',
        ];

        $gestor->registrar(...$argumentos);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('versión idéntica');
        $gestor->registrar(...$argumentos);
    }

    public function test_historical_decision_is_valid_only_for_its_calculation_month(): void
    {
        $gestor = app(GestorDecisionMoraHistorica::class);

        $noviembre = $gestor->registrar(
            '2026-11-30',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_NO_INCORPORAR,
            1,
            'No aplicar la cartera histórica en noviembre.'
        );

        $this->assertSame(
            $noviembre->id,
            $gestor->vigente('2026-11', '2026-12-01')->id
        );
        $this->assertNull($gestor->vigente('2026-12', '2026-12-01'));

        $diciembre = $gestor->registrar(
            '2026-12-30',
            1,
            '2026-12-01',
            ModelComisionMoraHistoricaDecision::DECISION_INCORPORAR,
            1,
            'Recalcular la cartera histórica en diciembre.'
        );

        $this->assertSame(2, $diciembre->version);
        $this->assertSame(
            $noviembre->id,
            $gestor->vigente('2026-11', '2026-12-01')->id
        );
        $this->assertSame(
            $diciembre->id,
            $gestor->vigente('2026-12', '2026-12-01')->id
        );
    }

    public function test_requires_valid_decision_user_and_reason(): void
    {
        $gestor = app(GestorDecisionMoraHistorica::class);

        foreach ([
            ['otra', 1, 'Motivo', 'decisión histórica'],
            ['incorporar', 999, 'Motivo', 'usuario'],
            ['incorporar', 1, '   ', 'motivo'],
        ] as [$decision, $usuarioId, $motivo, $mensaje]) {
            try {
                $gestor->registrar(
                    '2026-12-08',
                    1,
                    '2026-12-01',
                    $decision,
                    $usuarioId,
                    $motivo
                );
                $this->fail('Se esperaba una validación de decisión histórica.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsStringIgnoringCase($mensaje, $exception->getMessage());
            }
        }

        $this->assertSame(0, ModelComisionMoraHistoricaDecision::count());
    }

    private function factura(
        int $id,
        int $clienteId,
        int $asesorId,
        string $emision,
        string $vencimiento,
        float $saldo
    ): void {
        DB::table('factura')->insert([
            'id' => $id,
            'cliente_id' => $clienteId,
            'nombre_cliente' => 'Cliente ' . $clienteId,
            'cai' => 'FAC-' . $id,
            'numero_secuencia_cai' => $id,
            'fecha_emision' => $emision,
            'fecha_vencimiento' => $vencimiento,
            'vendedor' => $asesorId,
            'users_id' => $asesorId,
            'gestor_entrega' => $asesorId,
            'estado_venta_id' => 1,
            'tipo_venta_id' => 1,
            'total' => $saldo,
            'sub_total' => $saldo,
        ]);
        DB::table('aplicacion_pagos')->insert([
            'factura_id' => $id,
            'estado' => 1,
            'saldo' => $saldo,
            'total_factura_cargo' => $saldo,
        ]);
    }

    private function conteosFuentes(): array
    {
        return [
            'factura' => DB::table('factura')->count(),
            'aplicacion_pagos' => DB::table('aplicacion_pagos')->count(),
            'pago_venta' => DB::table('pago_venta')->count(),
        ];
    }
}
