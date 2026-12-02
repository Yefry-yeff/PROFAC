<?php

namespace Tests\Feature;

use App\Livewire\Flujo\ModalFlujoPedido;
use App\Livewire\Flujo\RevicionInventario;
use App\Livewire\Flujo\RevisionCreditos;
use App\Models\User;
use App\Services\Expo\SeccionadorOfertaExpo;
use App\Support\RevisionOferta;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RevisionOfertaRetiradaTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '\..\..\bootstrap\app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.revision_retirada_testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        $app['config']->set('database.default', 'revision_retirada_testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('revision_retirada_testing', DB::connection()->getName());
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('CONCAT', fn (...$args) => implode('', $args));
        $pdo->sqliteCreateFunction('GREATEST', fn (...$args) => max($args));
        $pdo->sqliteCreateFunction('DATEDIFF', fn ($a, $b) => 0);

        Schema::create('flujo', function (Blueprint $t) {
            $t->id(); $t->string('identificacion')->nullable(); $t->integer('tipo_tramite_id');
            $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('historico_flujo', function (Blueprint $t) {
            $t->id(); $t->integer('flujo_id'); $t->integer('tipo_tramite_id'); $t->integer('tramite_id')->nullable();
            $t->integer('estado_id'); $t->text('observaciones')->nullable();
            $t->integer('created_by')->nullable(); $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('expo_oferta_seccion', function (Blueprint $t) {
            $t->id(); $t->integer('flujo_id'); $t->integer('cotizacion_origen_id'); $t->integer('cotizacion_id');
            $t->integer('numero')->default(1); $t->string('nombre')->default('Seccion'); $t->string('estado')->default('CREDITO');
        });
        Schema::create('credito_revision', function (Blueprint $t) {
            $t->id(); $t->integer('flujo_id'); $t->integer('cotizacion_id'); $t->string('estado');
            $t->date('fecha_aprobacion')->nullable(); $t->date('fecha_emision_solicitada')->nullable();
            $t->date('fecha_vencimiento_solicitada')->nullable(); $t->integer('dias_credito_solicitados')->nullable();
            $t->date('fecha_vencimiento_credito')->nullable(); $t->string('motivo_rechazo')->nullable();
            $t->text('observaciones')->nullable(); $t->integer('usuario_revision')->nullable();
            $t->string('ip_revision')->nullable(); $t->timestamps();
        });
        Schema::create('credito_revision_historial', function (Blueprint $t) {
            $t->id(); $t->integer('credito_revision_id'); $t->integer('flujo_id');
            $t->string('estado_anterior')->nullable(); $t->string('estado_nuevo'); $t->string('accion');
            $t->text('descripcion')->nullable(); $t->integer('usuario_id')->nullable(); $t->string('ip')->nullable();
            $t->dateTime('fecha_evento'); $t->timestamp('created_at')->nullable();
        });
        Schema::create('cotizacion_estado', function (Blueprint $t) {
            $t->id(); $t->integer('cotizacion_id'); $t->integer('flujo_id'); $t->integer('ganadora');
            $t->text('comentario'); $t->integer('estado_id'); $t->integer('created_by')->nullable();
            $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('prefactura', function (Blueprint $t) {
            $t->id(); $t->integer('flujo_id'); $t->integer('cotizacion_id'); $t->string('estado'); $t->timestamps();
        });
        Schema::create('cotizacion', function (Blueprint $t) {
            $t->id(); $t->integer('zone_group_id')->nullable(); $t->integer('cliente_id')->nullable();
            $t->date('fecha_emision')->nullable(); $t->date('fecha_vencimiento')->nullable();
            $t->decimal('total')->default(0); $t->string('nombre_cliente')->nullable(); $t->string('RTN')->nullable();
        });
        Schema::create('pedido', function (Blueprint $t) { $t->id(); $t->text('observaciones')->nullable(); });
        Schema::create('factura', function (Blueprint $t) { $t->id(); $t->integer('estado_venta_id'); });
        Schema::create('aplicacion_pagos', function (Blueprint $t) {
            $t->id(); $t->integer('factura_id'); $t->integer('estado'); $t->decimal('saldo')->nullable();
        });
        Schema::create('distribuciones_entrega', function (Blueprint $t) { $t->id(); $t->integer('estado_id'); });
        Schema::create('distribuciones_entrega_facturas', function (Blueprint $t) {
            $t->id(); $t->integer('distribucion_entrega_id'); $t->integer('factura_id'); $t->string('estado_entrega');
        });
        Schema::create('expo_cotizacion', function (Blueprint $t) { $t->id(); $t->integer('cotizacion_id'); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); });
        $user = new User;
        $user->forceFill(['id' => 7]);
        Auth::setUser($user);
    }

    private function historico(int $flujo, ?int $cotizacion, int $tipo, int $estado, ?string $observaciones = null): void
    {
        DB::table('historico_flujo')->insert([
            'flujo_id' => $flujo, 'tramite_id' => $cotizacion, 'tipo_tramite_id' => $tipo,
            'estado_id' => $estado, 'observaciones' => $observaciones,
        ]);
    }

    public function test_bandejas_y_conteos_excluyen_ofertas_retiradas_incluso_en_secciones(): void
    {
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('flujo')->insert(['id' => $id, 'tipo_tramite_id' => 10]);
            DB::table('cotizacion')->insert(['id' => $id, 'zone_group_id' => 1]);
        }
        $this->historico(1, 1, 2, 1, 'Anulado: error');
        $this->historico(2, 2, 2, 1, 'QuitadaGanadora: error');
        $this->historico(3, 3, 2, 1, 'ganadora');
        $this->historico(4, 40, 2, 1, 'Anulado: error');
        DB::table('expo_oferta_seccion')->insert(['flujo_id' => 4, 'cotizacion_origen_id' => 40, 'cotizacion_id' => 4]);
        foreach ([1, 2, 3, 4] as $id) {
            $this->historico($id, $id, 9, 5);
            $this->historico($id, $id, 10, 5);
            DB::table('credito_revision')->insert(['flujo_id' => $id, 'cotizacion_id' => $id, 'estado' => 'pendiente']);
        }

        $inventario = new RevicionInventario;
        $zonas = new \ReflectionMethod($inventario, 'buildZonaLlegandoCounts');
        $zonas->setAccessible(true);
        $this->assertSame(['1' => 1], $zonas->invoke($inventario));

        $credito = new RevisionCreditos;
        $bandeja = new \ReflectionMethod($credito, 'buildBandejaQuery');
        $bandeja->setAccessible(true);
        $this->assertSame([3], $bandeja->invoke($credito, '', 'llegando')->get()->pluck('flujo_id')->map(fn ($id) => (int) $id)->all());

        $query = DB::table('historico_flujo as rev')->where('rev.tipo_tramite_id', 9);
        RevisionOferta::excluirRetiradas($query, 'rev.flujo_id', 'rev.tramite_id', false);
        $this->assertSame([2, 3], $query->orderBy('rev.flujo_id')->pluck('rev.flujo_id')->all());

        DB::transaction(fn () => RevisionOferta::verificarActiva(3, 3, 9));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('La revisión ya no está disponible');
        DB::transaction(fn () => RevisionOferta::verificarActiva(4, 4, 10));
    }

    public function test_anular_y_quitar_cierran_solo_las_revisiones_afectadas(): void
    {
        foreach (['anularOferta', 'quitarGanadora'] as $accion) {
            DB::table('flujo')->insert(['id' => 1, 'tipo_tramite_id' => 9]);
            $this->historico(1, 10, 2, 1, 'ganadora');
            $this->historico(1, 20, 2, 1, 'ganadora');
            DB::table('expo_oferta_seccion')->insert([
                ['flujo_id' => 1, 'cotizacion_origen_id' => 10, 'cotizacion_id' => 11],
                ['flujo_id' => 1, 'cotizacion_origen_id' => 10, 'cotizacion_id' => 12],
                ['flujo_id' => 1, 'cotizacion_origen_id' => 20, 'cotizacion_id' => 21],
            ]);
            foreach ([11, 12, 21] as $id) {
                $this->historico(1, $id, $id === 11 ? 9 : 10, 5);
                DB::table('credito_revision')->insert(['flujo_id' => 1, 'cotizacion_id' => $id, 'estado' => 'pendiente']);
            }
            $this->historico(1, 11, 10, 1, 'Aprobado anteriormente');
            DB::table('credito_revision')->insert(['flujo_id' => 1, 'cotizacion_id' => 11, 'estado' => 'aprobado']);

            $modal = new class extends ModalFlujoPedido {
                public function tieneFacturasVigentes(): bool { return false; }
            };
            $modal->flujoId = 1;
            $modal->ofertaSeleccionada = ['id' => 10];
            $modal->motivoAnulOferta = 'Solicitud del cliente';
            $modal->$accion();

            $this->assertSame('', $modal->mensajeError);
            $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 11, 'tipo_tramite_id' => 9, 'estado_id' => 7]);
            $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 12, 'tipo_tramite_id' => 10, 'estado_id' => 7]);
            $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 21, 'tipo_tramite_id' => 10, 'estado_id' => 5]);
            $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 11, 'tipo_tramite_id' => 10, 'estado_id' => 1]);
            $this->assertDatabaseHas('credito_revision', ['cotizacion_id' => 11, 'estado' => 'cancelado']);
            $this->assertDatabaseHas('credito_revision', ['cotizacion_id' => 11, 'estado' => 'aprobado']);
            $this->assertDatabaseHas('credito_revision', ['cotizacion_id' => 21, 'estado' => 'pendiente']);
            $this->assertSame(2, DB::table('credito_revision_historial')->count());

            foreach (['credito_revision_historial', 'credito_revision', 'cotizacion_estado', 'historico_flujo', 'expo_oferta_seccion', 'flujo'] as $tabla) {
                DB::table($tabla)->delete();
            }
        }
    }

    public function test_revision_abierta_no_puede_procesar_una_oferta_retirada(): void
    {
        DB::table('flujo')->insert(['id' => 1, 'tipo_tramite_id' => 9]);
        $this->historico(1, 1, 2, 1, 'Anulado: solicitud');
        $this->historico(1, 1, 9, 5);
        $this->historico(1, 1, 10, 5);

        $inventario = new RevicionInventario;
        $inventario->seleccionarFlujo(1);
        $this->assertNull($inventario->flujoId);
        $this->assertStringContainsString('ya no está disponible', $inventario->mensajeError);

        $inventario->flujoId = 1;
        $inventario->cotizacionId = 1;
        $inventario->productos = [['idx' => 0]];
        $inventario->productosRevisados = [0 => true];
        $inventario->motivoDevolucion = 'Devolver';
        $inventario->devolverAOferta();
        $this->assertStringContainsString('ya no está disponible', $inventario->mensajeError);

        $credito = new RevisionCreditos;
        $credito->flujoId = 1;
        $credito->cotizacionId = 1;
        $credito->motivoRechazo = 'Rechazar';
        $credito->rechazarCredito();
        $this->assertStringContainsString('ya no está disponible', $credito->mensajeError);
        $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 1, 'tipo_tramite_id' => 9, 'estado_id' => 5]);
        $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 1, 'tipo_tramite_id' => 10, 'estado_id' => 5]);
    }

    public function test_sustituir_ganadora_por_expo_cierra_las_secciones_de_la_anterior(): void
    {
        DB::table('flujo')->insert(['id' => 1, 'tipo_tramite_id' => 10]);
        DB::table('expo_cotizacion')->insert(['cotizacion_id' => 20]);
        $this->historico(1, 10, 2, 1, 'ganadora');
        $this->historico(1, 20, 2, 1);
        $this->historico(1, 11, 10, 5);
        DB::table('expo_oferta_seccion')->insert(['flujo_id' => 1, 'cotizacion_origen_id' => 10, 'cotizacion_id' => 11]);
        DB::table('credito_revision')->insert(['flujo_id' => 1, 'cotizacion_id' => 11, 'estado' => 'pendiente']);

        app(SeccionadorOfertaExpo::class)->iniciarSeccionado(1, 20, 7);

        $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 10, 'tipo_tramite_id' => 2, 'observaciones' => 'QuitadaGanadora: sustituida por oferta #20']);
        $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 20, 'tipo_tramite_id' => 2, 'observaciones' => 'ganadora']);
        $this->assertDatabaseHas('historico_flujo', ['flujo_id' => 1, 'tramite_id' => 11, 'tipo_tramite_id' => 10, 'estado_id' => 7]);
        $this->assertDatabaseHas('credito_revision', ['cotizacion_id' => 11, 'estado' => 'cancelado']);
        $this->assertDatabaseHas('cotizacion_estado', ['cotizacion_id' => 10, 'ganadora' => 2]);
    }

    public function test_estado_actual_exige_facturas_vigentes_entrega_y_saldo_completos(): void
    {
        $filas = [];
        foreach (range(1, 14) as $id) {
            DB::table('flujo')->insert(['id' => $id, 'tipo_tramite_id' => 7]);
            $filas[] = ['flujo_id' => $id];
            if ($id === 1) {
                DB::table('prefactura')->insert(['flujo_id' => $id, 'cotizacion_id' => $id, 'estado' => 'activo']);
                continue;
            }
            DB::table('factura')->insert(['id' => $id, 'estado_venta_id' => $id === 9 ? 2 : 1]);
            $this->historico($id, $id, 3, 1);
        }

        foreach ([2 => 10, 3 => 10, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 10 => 0, 12 => 0, 14 => 0] as $id => $saldo) {
            DB::table('aplicacion_pagos')->insert(['factura_id' => $id, 'estado' => 1, 'saldo' => $saldo]);
        }
        foreach ([3, 5, 6, 8, 10, 11, 13] as $id) {
            DB::table('distribuciones_entrega')->insert(['id' => $id, 'estado_id' => $id === 5 ? 2 : 3]);
            DB::table('distribuciones_entrega_facturas')->insert([
                'distribucion_entrega_id' => $id, 'factura_id' => $id, 'estado_entrega' => 'entregado',
            ]);
        }
        DB::table('distribuciones_entrega')->insert(['id' => 7, 'estado_id' => 3]);
        DB::table('distribuciones_entrega_facturas')->insert([
            'distribucion_entrega_id' => 7, 'factura_id' => 7, 'estado_entrega' => 'parcial',
        ]);
        DB::table('distribuciones_entrega')->insert(['id' => 20, 'estado_id' => 2]);
        DB::table('distribuciones_entrega_facturas')->insert([
            'distribucion_entrega_id' => 20, 'factura_id' => 8, 'estado_entrega' => 'sin_entrega',
        ]);
        DB::table('distribuciones_entrega')->insert(['id' => 14, 'estado_id' => 4]);
        DB::table('distribuciones_entrega_facturas')->insert([
            'distribucion_entrega_id' => 14, 'factura_id' => 14, 'estado_entrega' => 'anulada',
        ]);
        DB::table('aplicacion_pagos')->insert(['factura_id' => 13, 'estado' => 0, 'saldo' => 0]);
        $this->historico(12, null, 5, 1);
        $this->historico(14, null, 5, 1);
        DB::table('factura')->insert(['id' => 60, 'estado_venta_id' => 1]);
        $this->historico(6, 60, 3, 1);
        $this->historico(10, 100, 2, 1, 'ganadora');
        DB::table('expo_oferta_seccion')->insert([
            'flujo_id' => 10, 'cotizacion_origen_id' => 100, 'cotizacion_id' => 101, 'estado' => 'EN_REVISION',
        ]);

        $metodo = new \ReflectionMethod(RevicionInventario::class, 'agregarEstadoActual');
        $metodo->setAccessible(true);
        $estados = array_column($metodo->invoke(new RevicionInventario, $filas), 'estado_actual', 'flujo_id');
        $this->assertSame([
            1 => 'Prefactura',
            2 => 'Facturado',
            3 => 'Entregado',
            4 => 'Cobrado',
            5 => 'Cerrado',
            6 => 'Facturado',
            7 => 'Cobrado',
            8 => 'Cobrado',
            9 => 'Sin documento vigente',
            10 => 'Entregado y cobrado (flujo en proceso)',
            11 => 'Entregado',
            12 => 'Cerrado',
            13 => 'Entregado',
            14 => 'Cobrado',
        ], $estados);
    }

    public function test_filtrar_estados_considera_todas_las_filas_antes_de_paginar(): void
    {
        $filas = [];
        foreach (range(1, 30) as $id) {
            $filas[] = ['flujo_id' => $id, 'estado_actual' => $id % 2 === 0 ? 'Cerrado' : 'Facturado'];
        }

        $inventario = new RevicionInventario;
        $inventario->filtroEstadoAprobado = 'Cerrado';
        $inventario->paginaPrefactura = 2;
        $metodo = new \ReflectionMethod($inventario, 'paginarAprobadosFiltrados');
        $metodo->setAccessible(true);
        $metodo->invoke($inventario, $filas);

        $this->assertSame(15, $inventario->totalPrefacturaFiltrado);
        $this->assertSame([22, 24, 26, 28, 30], array_column($inventario->bandejaPrefactura, 'flujo_id'));

        $inventario->filtroEstadoAprobado = 'Cobrado';
        $metodo->invoke($inventario, $filas);
        $this->assertSame(0, $inventario->totalPrefacturaFiltrado);
        $this->assertSame(1, $inventario->paginaPrefactura);
        $this->assertSame([], $inventario->bandejaPrefactura);
    }
}
