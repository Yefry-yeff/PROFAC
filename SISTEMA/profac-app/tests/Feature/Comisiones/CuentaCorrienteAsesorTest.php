<?php

namespace Tests\Feature\Comisiones;

use App\Models\Comisiones\ModelComisionAsesorDeudaMovimiento;
use App\Services\Comisiones\CuentaCorrienteAsesor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class CuentaCorrienteAsesorTest extends TestCase
{
    private string $originalDatabase;
    private string $tempDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->tempDatabase = 'copilot_deuda_asesor_' . bin2hex(random_bytes(4));

        DB::statement("CREATE DATABASE `{$this->tempDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', $this->tempDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::setDefaultConnection('mysql');

        Schema::create('users', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->unsignedInteger('estado_id');
        });

        $migration = require database_path(
            'migrations/2026_12_08_000004_create_comision_asesor_deuda_movimiento_table.php'
        );
        $migration->up();

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Administrador', 'estado_id' => 1],
            ['id' => 2, 'name' => 'Asesora Inactiva', 'estado_id' => 2],
            ['id' => 3, 'name' => 'Asesor Activo', 'estado_id' => 1],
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

    public function test_builds_an_append_only_account_for_an_inactive_advisor(): void
    {
        $cuenta = app(CuentaCorrienteAsesor::class);

        $diciembre = $cuenta->registrarPenalizacion(
            2,
            '2026-12',
            100,
            'cierre',
            '2026-12-v1',
            1,
            'Mora recurrente de diciembre.',
            'penalizacion-2-2026-12-v1'
        );
        $reintento = $cuenta->registrarPenalizacion(
            2,
            '2026-12',
            100,
            'cierre',
            '2026-12-v1',
            1,
            'Mora recurrente de diciembre.',
            'penalizacion-2-2026-12-v1'
        );
        $enero = $cuenta->registrarPenalizacion(
            2,
            '2027-01',
            100,
            'cierre',
            '2027-01-v1',
            1,
            'La misma mora continúa pendiente en enero.',
            'penalizacion-2-2027-01-v1'
        );
        $descuento = $cuenta->registrarDescuentoAplicado(
            2,
            '2027-01',
            60,
            'cierre',
            '2027-01-v1',
            1,
            'Descuento limitado por comisión disponible.',
            'descuento-2-2027-01-v1'
        );
        $pago = $cuenta->registrarPagoAdministrativo(
            2,
            '2027-01',
            40,
            'recibo',
            'REC-001',
            1,
            'Pago directo del asesor.',
            'pago-REC-001'
        );
        $ajusteCargo = $cuenta->registrarAjuste(
            2,
            '2027-01',
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO,
            10,
            'ajuste_manual',
            'AJ-001',
            1,
            'Ajuste autorizado a favor de la empresa.',
            'ajuste-AJ-001'
        );
        $cuenta->registrarAjuste(
            2,
            '2027-01',
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
            5,
            'ajuste_manual',
            'AJ-002',
            1,
            'Ajuste autorizado a favor del asesor.',
            'ajuste-AJ-002'
        );
        $reversion = $cuenta->revertir(
            $ajusteCargo->id,
            '2027-01',
            1,
            'Se revierte AJ-001 sin eliminar el movimiento original.'
        );

        $this->assertSame($diciembre->id, $reintento->id);
        $this->assertSame(7, ModelComisionAsesorDeudaMovimiento::count());
        $this->assertEquals(0.0, (float) $diciembre->saldo_anterior);
        $this->assertEquals(100.0, (float) $diciembre->saldo_posterior);
        $this->assertEquals(200.0, (float) $enero->saldo_posterior);
        $this->assertEquals(140.0, (float) $descuento->saldo_posterior);
        $this->assertEquals(100.0, (float) $pago->saldo_posterior);
        $this->assertSame(ModelComisionAsesorDeudaMovimiento::TIPO_REVERSION, $reversion->tipo);
        $this->assertSame($ajusteCargo->id, $reversion->movimiento_origen_id);
        $this->assertEquals(95.0, $cuenta->saldoActual(2));

        $estado = $cuenta->estadoCuenta(2);
        $this->assertSame('inactivo', $estado['estado_asesor']);
        $this->assertEquals(95.0, $estado['saldo']);
        $this->assertCount(7, $estado['movimientos']);
        $this->assertEquals(
            110.0,
            (float) ModelComisionAsesorDeudaMovimiento::findOrFail($ajusteCargo->id)
                ->saldo_posterior
        );
    }

    public function test_rejects_overpayments_and_idempotency_key_conflicts(): void
    {
        $cuenta = app(CuentaCorrienteAsesor::class);
        $cuenta->registrarPenalizacion(
            3,
            '2026-12',
            50,
            'cierre',
            '2026-12-v1',
            1,
            'Cargo inicial.',
            'movimiento-unico'
        );

        try {
            $cuenta->registrarPagoAdministrativo(
                3,
                '2026-12',
                60,
                'recibo',
                'REC-002',
                1,
                'Pago mayor a deuda.',
                'pago-mayor'
            );
            $this->fail('Se esperaba rechazo del pago mayor a la deuda.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('superar la deuda', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('idempotencia');
        $cuenta->registrarPenalizacion(
            3,
            '2026-12',
            55,
            'cierre',
            '2026-12-v2',
            1,
            'Otro movimiento.',
            'movimiento-unico'
        );
    }

    public function test_reversal_is_idempotent_and_cannot_itself_be_reversed(): void
    {
        $cuenta = app(CuentaCorrienteAsesor::class);
        $cargo = $cuenta->registrarAjuste(
            3,
            '2026-12',
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_CARGO,
            25,
            'ajuste_manual',
            'AJ-003',
            1,
            'Cargo a revertir.',
            'ajuste-AJ-003'
        );
        $primera = $cuenta->revertir($cargo->id, '2026-12', 1, 'Reversión autorizada.');
        $segunda = $cuenta->revertir($cargo->id, '2026-12', 1, 'Reversión autorizada.');

        $this->assertSame($primera->id, $segunda->id);
        $this->assertEquals(0.0, $cuenta->saldoActual(3));
        $this->assertSame(2, ModelComisionAsesorDeudaMovimiento::count());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('movimiento de reversión');
        $cuenta->revertir($primera->id, '2026-12', 1, 'Intento inválido.');
    }

    public function test_authorized_correction_can_leave_a_credit_without_negative_commission(): void
    {
        $cuenta = app(CuentaCorrienteAsesor::class);
        $cuenta->registrarAjuste(
            3,
            '2026-12',
            ModelComisionAsesorDeudaMovimiento::NATURALEZA_ABONO,
            15,
            'ajuste_manual',
            'AJ-004',
            1,
            'Crédito autorizado por corrección histórica.',
            'ajuste-AJ-004'
        );

        $this->assertEquals(-15.0, $cuenta->saldoActual(3));
        $this->assertEquals(-15.0, $cuenta->estadoCuenta(3)['saldo']);
    }
}
