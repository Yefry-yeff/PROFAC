<?php

namespace Tests\Feature;

use App\Http\Middleware\PermisoImprimirFactura;
use App\Livewire\Ventas\ListadoFacturas;
use App\Models\SubMenu;
use App\Models\User;
use App\Services\PermisosListadoFacturas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PermisosListadoFacturasTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__ . '/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.connections.facturas_testing', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        $app['config']->set('database.default', 'facturas_testing');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('rol', fn (Blueprint $t) => $t->id());
        Schema::create('usuario_rol', function (Blueprint $t) { $t->integer('usuario_id'); $t->integer('rol_id'); $t->timestamps(); });
        Schema::create('usuario_submenu', function (Blueprint $t) { $t->integer('usuario_id'); $t->integer('sub_menu_id'); $t->boolean('permitido'); });
        Schema::create('rol_submenu', function (Blueprint $t) { $t->integer('rol_id'); $t->integer('sub_menu_id'); $t->timestamps(); });
        Schema::create('sub_menu', function (Blueprint $t) {
            $t->id(); $t->string('url'); $t->string('nombre'); $t->integer('menu_id'); $t->integer('padre_id')->nullable();
            $t->integer('orden'); $t->integer('estado_id'); $t->string('icono'); $t->timestamps();
        });
        Schema::create('factura', function (Blueprint $t) {
            $t->id(); $t->integer('vendedor'); $t->integer('users_id'); $t->integer('gestor_entrega')->nullable();
        });
        DB::table('rol')->insert([['id' => 1], ['id' => 2]]);
        DB::table('sub_menu')->insert([
            'id' => 10, 'url' => SubMenu::URL_LISTADO_FACTURAS, 'nombre' => 'Listado Facturas',
            'menu_id' => 5, 'orden' => 1, 'estado_id' => 1, 'icono' => 'lista',
        ]);
        DB::table('factura')->insert([
            ['id' => 1, 'vendedor' => 7, 'users_id' => 7, 'gestor_entrega' => null],
            ['id' => 2, 'vendedor' => 8, 'users_id' => 8, 'gestor_entrega' => null],
        ]);
        (require database_path('migrations/2026_11_28_000002_add_opciones_listado_facturas.php'))->up();
        $this->actingAs((new User)->forceFill(['id' => 7, 'rol_id' => 2]));
    }

    private function permiso(string $url, bool $permitido): void
    {
        $id = DB::table('sub_menu')->where('url', $url)->value('id');
        DB::table('usuario_submenu')->updateOrInsert(
            ['usuario_id' => 7, 'sub_menu_id' => $id], ['permitido' => $permitido]
        );
    }

    public function test_opciones_heredan_roles_y_excepciones_independientes(): void
    {
        $permisos = app(PermisosListadoFacturas::class);
        $this->assertFalse($permisos->verTodas());
        $this->assertTrue($permisos->imprimir());
        $this->assertFalse($permisos->anular());

        DB::table('usuario_rol')->insert(['usuario_id' => 7, 'rol_id' => 1]);
        $this->assertTrue($permisos->verTodas());
        $this->assertTrue($permisos->anular());
        $this->permiso(SubMenu::OPCION_FACTURAS_VER_TODAS, false);
        $this->permiso(SubMenu::OPCION_FACTURAS_IMPRIMIR, false);
        $this->assertFalse($permisos->verTodas());
        $this->assertFalse($permisos->imprimir());
        $this->assertTrue($permisos->anular());
    }

    public function test_impresion_exige_permiso_y_respeta_el_alcance(): void
    {
        $middleware = app(PermisoImprimirFactura::class);
        $request = Request::create('/factura/cooporativo/1');
        $route = new Route('GET', '/factura/cooporativo/{idFactura}', fn () => null);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->assertSame('permitido', $middleware->handle($request, fn () => 'permitido'));
        $route->setParameter('idFactura', 2);
        try {
            $middleware->handle($request, fn () => 'permitido');
            $this->fail('No debe imprimir la factura de otro usuario.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->permiso(SubMenu::OPCION_FACTURAS_VER_TODAS, true);
        $this->assertSame('permitido', $middleware->handle($request, fn () => 'permitido'));
        $this->permiso(SubMenu::OPCION_FACTURAS_IMPRIMIR, false);
        try {
            $middleware->handle($request, fn () => 'permitido');
            $this->fail('No debe imprimir sin permiso.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_alcance_de_consulta_muestra_propias_o_todas_segun_permiso(): void
    {
        $permisos = app(PermisosListadoFacturas::class);
        $query = DB::table('factura as f');
        $permisos->limitarConsulta($query, 'f');
        $this->assertSame([1], $query->orderBy('f.id')->pluck('f.id')->all());
        $this->permiso(SubMenu::OPCION_FACTURAS_VER_TODAS, true);
        $query = DB::table('factura as f');
        $permisos->limitarConsulta($query, 'f');
        $this->assertSame([1, 2], $query->orderBy('f.id')->pluck('f.id')->all());
    }

    public function test_anulacion_sin_permiso_se_rechaza_antes_de_modificar_datos(): void
    {
        $response = (new ListadoFacturas)->anularVentaRegistro(new Request(['idFactura' => 1, 'motivo' => 'Corrección']));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertDatabaseCount('factura', 2);
    }

    public function test_anular_factura_ajena_exige_tambien_ver_todas(): void
    {
        $this->permiso(SubMenu::OPCION_FACTURAS_ANULAR, true);
        try {
            (new ListadoFacturas)->anularVentaRegistro(new Request(['idFactura' => 2, 'motivo' => 'Corrección']));
            $this->fail('No debe anular facturas ajenas sin ver todas.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('factura', 2);
    }
}
