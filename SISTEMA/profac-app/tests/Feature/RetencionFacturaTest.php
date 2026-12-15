<?php

namespace Tests\Feature;

use App\Livewire\CuentasPorCobrar\Pagos;
use App\Services\Comisiones\GeneradorFacturasComision;
use App\Services\RetencionFactura;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RetencionFacturaTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.retencion_testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        $app['config']->set('database.default', 'retencion_testing');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-15 10:30:00'));
        Schema::create('factura', function (Blueprint $t) {
            $t->integer('id')->primary(); $t->integer('cliente_id');
            $t->integer('tipo_venta_id'); $t->decimal('isv', 12, 2);
        });
        Schema::create('nota_credito', function (Blueprint $t) {
            $t->integer('id')->primary(); $t->integer('factura_id');
            $t->integer('estado_nota_id'); $t->integer('estado_rebajado');
            $t->decimal('isv', 12, 2); $t->decimal('total', 12, 2)->default(0);
        });
        Schema::create('nota_credito_creditos', function (Blueprint $t) {
            $t->id(); $t->integer('nota_credito_id'); $t->decimal('monto_aplicado', 12, 2);
            $t->decimal('monto_reembolsado', 12, 2);
        });
        Schema::create('nota_credito_movimientos', function (Blueprint $t) {
            $t->id(); $t->integer('credito_id'); $t->string('tipo'); $t->integer('factura_id')->nullable();
        });
        Schema::create('aplicacion_pagos', function (Blueprint $t) {
            $t->integer('id')->primary(); $t->integer('factura_id');
            $t->decimal('saldo', 12, 2); $t->decimal('retencion_isv_factura', 12, 2);
            $t->integer('estado')->default(1); $t->integer('estado_cerrado')->default(0);
            $t->integer('estado_retencion_isv')->default(0); $t->integer('retencion_aplicada')->default(0);
            $t->string('comentario_retencion')->nullable(); $t->string('comentario')->nullable();
            $t->integer('ultimo_usr_actualizo')->nullable(); $t->integer('usr_cerro')->nullable();
            $t->string('numero_retencion')->nullable(); $t->string('archivo_retencion')->nullable();
            $t->dateTime('fecha_cierre_factura')->nullable(); $t->dateTime('fecha_evento_comision')->nullable();
            $t->dateTime('fecha_comision_efectiva')->nullable(); $t->string('origen_fecha_comision')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations\2026_12_15_000001_add_fechas_retencion_to_aplicacion_pagos.php'))->up();
        (require database_path('migrations\2026_06_18_210000_create_factura_retencion_seguimiento_table.php'))->up();
        Schema::create('comision_periodo', function (Blueprint $t) {
            $t->id(); $t->date('periodo')->unique(); $t->integer('estado'); $t->timestamps();
        });
        DB::table('factura')->insert(['id' => 1, 'cliente_id' => 1, 'tipo_venta_id' => 1, 'isv' => 150]);
        DB::table('aplicacion_pagos')->insert([
            'id' => 1, 'factura_id' => 1, 'saldo' => 250, 'retencion_isv_factura' => 150,
        ]);
        Auth::shouldReceive('id')->andReturn(1);
    }

    private function solicitud(string $monto = '130.00'): Request
    {
        return Request::create('/pagos/retencion/guardar', 'POST', [
            'codAplicPago' => 1, 'idFacturaRetencion' => 1, 'comentario_retencion' => 'Comprobante',
            'selectTiporetencion' => 2, 'montoRetencion' => $monto,
            'fecha_comprobante_retencion' => '2026-11-20',
        ]);
    }

    public function test_descuenta_solo_impuesto_de_notas_aplicadas_y_guarda_ambas_fechas_sin_cerrar_saldo(): void
    {
        DB::table('nota_credito')->insert([
            ['id' => 1, 'factura_id' => 1, 'estado_nota_id' => 1, 'estado_rebajado' => 1, 'isv' => 20],
            ['id' => 2, 'factura_id' => 1, 'estado_nota_id' => 1, 'estado_rebajado' => 2, 'isv' => 30],
            ['id' => 3, 'factura_id' => 1, 'estado_nota_id' => 2, 'estado_rebajado' => 1, 'isv' => 40],
        ]);
        $this->assertSame(13000, app(RetencionFactura::class)->calcular(1));
        $response = app(Pagos::class)->gestionRetencion($this->solicitud());
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $cuenta = DB::table('aplicacion_pagos')->find(1);
        $this->assertEquals(120, $cuenta->saldo);
        $this->assertEquals(130, $cuenta->retencion_isv_factura);
        $this->assertEquals(0, $cuenta->estado_cerrado);
        $this->assertSame('2026-11-20', $cuenta->fecha_comprobante_retencion);
        $this->assertSame('2026-12-15 10:30:00', $cuenta->fecha_registro_retencion);
        $this->assertNull($cuenta->fecha_evento_comision);
    }

    public function test_retencion_superior_al_saldo_no_modifica_la_cuenta(): void
    {
        DB::table('aplicacion_pagos')->where('id', 1)->update(['saldo' => 100]);
        $response = app(Pagos::class)->gestionRetencion($this->solicitud('150.00'));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('50.00', $response->getData(true)['text']);
        $this->assertDatabaseHas('aplicacion_pagos', ['id' => 1, 'saldo' => 100, 'retencion_aplicada' => 0]);
        $this->assertDatabaseCount('factura_retencion_seguimiento', 0);
    }

    public function test_rechaza_nota_parcial_en_vez_de_restar_todo_su_isv(): void
    {
        DB::table('nota_credito')->insert([
            'id' => 1, 'factura_id' => 1, 'estado_nota_id' => 1, 'estado_rebajado' => 3, 'isv' => 20,
        ]);
        $response = app(Pagos::class)->gestionRetencion($this->solicitud('130.00'));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertDatabaseHas('aplicacion_pagos', ['id' => 1, 'saldo' => 250, 'retencion_aplicada' => 0]);
    }

    public function test_rechaza_nota_aplicada_a_otra_factura(): void
    {
        DB::table('nota_credito')->insert([
            'id' => 1, 'factura_id' => 1, 'estado_nota_id' => 1, 'estado_rebajado' => 1,
            'isv' => 20, 'total' => 100,
        ]);
        DB::table('nota_credito_creditos')->insert([
            'id' => 1, 'nota_credito_id' => 1, 'monto_aplicado' => 100, 'monto_reembolsado' => 0,
        ]);
        DB::table('nota_credito_movimientos')->insert([
            'credito_id' => 1, 'tipo' => 'aplicacion', 'factura_id' => 2,
        ]);
        $response = app(Pagos::class)->gestionRetencion($this->solicitud('130.00'));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertDatabaseHas('aplicacion_pagos', ['id' => 1, 'saldo' => 250, 'retencion_aplicada' => 0]);
    }

    public function test_descuenta_isv_de_nota_totalmente_aplicada_a_su_factura(): void
    {
        DB::table('nota_credito')->insert([
            'id' => 1, 'factura_id' => 1, 'estado_nota_id' => 1, 'estado_rebajado' => 1,
            'isv' => 20, 'total' => 100,
        ]);
        DB::table('nota_credito_creditos')->insert([
            'id' => 1, 'nota_credito_id' => 1, 'monto_aplicado' => 100, 'monto_reembolsado' => 0,
        ]);
        DB::table('nota_credito_movimientos')->insert([
            'credito_id' => 1, 'tipo' => 'aplicacion', 'factura_id' => 1,
        ]);
        $this->assertSame(13000, app(RetencionFactura::class)->calcular(1));
    }

    public function test_cierre_usa_fecha_de_registro_y_respeta_periodo_conciliado(): void
    {
        DB::table('aplicacion_pagos')->where('id', 1)->update(['saldo' => 150]);
        DB::table('comision_periodo')->insert(['periodo' => '2026-12-01', 'estado' => 1]);
        $this->mock(GeneradorFacturasComision::class)
            ->shouldReceive('generar')->once()->with(1, 1, '2027-01-01')->andReturn([]);
        $response = app(Pagos::class)->gestionRetencion($this->solicitud('150.00'));
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $cuenta = DB::table('aplicacion_pagos')->find(1);
        $this->assertEquals(0, $cuenta->saldo);
        $this->assertEquals(2, $cuenta->estado_cerrado);
        $this->assertSame('2026-12-15 10:30:00', $cuenta->fecha_evento_comision);
        $this->assertStringStartsWith('2027-01-01', $cuenta->fecha_comision_efectiva);
        $this->assertSame('2026-11-20', $cuenta->fecha_comprobante_retencion);
    }

    public function test_rechaza_monto_desactualizado_o_fecha_ausente(): void
    {
        $response = app(Pagos::class)->gestionRetencion($this->solicitud('130.00'));
        $this->assertSame(422, $response->getStatusCode());
        $request = $this->solicitud('150.00');
        $request->request->remove('fecha_comprobante_retencion');
        $this->assertSame(422, app(Pagos::class)->gestionRetencion($request)->getStatusCode());
        $this->assertDatabaseHas('aplicacion_pagos', ['id' => 1, 'saldo' => 250, 'retencion_aplicada' => 0]);
    }

    public function test_no_aplica_no_exige_calculo_ni_fecha_de_comprobante(): void
    {
        $request = $this->solicitud();
        $request->request->set('selectTiporetencion', 1);
        $request->request->remove('montoRetencion');
        $request->request->remove('fecha_comprobante_retencion');
        $response = app(Pagos::class)->gestionRetencion($request);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertDatabaseHas('aplicacion_pagos', [
            'id' => 1, 'saldo' => 250, 'estado_retencion_isv' => 1, 'fecha_comprobante_retencion' => null,
        ]);
    }

    public function test_reversion_si_falla_generacion_de_comisiones(): void
    {
        DB::table('aplicacion_pagos')->where('id', 1)->update(['saldo' => 150]);
        $this->mock(GeneradorFacturasComision::class)
            ->shouldReceive('generar')->once()->andThrow(new \RuntimeException('Error de prueba'));
        try {
            app(Pagos::class)->gestionRetencion($this->solicitud('150.00'));
            $this->fail('Se esperaba el error de generación.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Error de prueba', $e->getMessage());
        }
        $this->assertDatabaseHas('aplicacion_pagos', [
            'id' => 1, 'saldo' => 150, 'retencion_aplicada' => 0, 'estado_cerrado' => 0,
            'fecha_registro_retencion' => null,
        ]);
        $this->assertDatabaseCount('factura_retencion_seguimiento', 0);
        $this->assertDatabaseCount('comision_periodo', 0);
    }
}
