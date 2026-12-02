<?php

namespace App\Http\Controllers;

use App\Support\ExpoConfig;
use App\Support\ProductosExcluidosCatalogo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BusquedaProductoController extends Controller
{
    private function configuracionExpo(Request $request): ?array
    {
        $expoId = (int) $request->get('expo_id', 0);
        if ($expoId <= 0) {
            return null;
        }

        $expo = ExpoConfig::detalleActivaParaUsuario($expoId, Auth::id());
        abort_unless($expo, 403, 'No tiene autorización para consultar productos de esta Expo.');

        return $expo;
    }

    /**
     * Búsqueda rápida de productos con soporte multi-palabra.
     * Ejemplo: "pegamento cola blanca" encuentra "pegamento blanco cola blanca"
     * porque requiere que TODAS las palabras aparezcan en algún campo.
     */
    public function buscar(Request $request)
    {
        session()->save(); // Libera el lock del archivo de sesión para no bloquear otras peticiones
        $q        = trim($request->get('q', ''));
        $catId    = $request->get('categoria_id', '');
        $marcaId  = $request->get('marca_id', '');
        $conStock = (bool) $request->get('con_stock', 0);
        $bodegaId = $request->get('bodega_id', '');
        $excluirCategoriaPrecioId = (int) $request->get('excluir_categoria_precio_id', 0);
        $expo = $this->configuracionExpo($request);
        $bodegasExpo = $expo['bodegas'] ?? [];
        $page     = max(1, (int) $request->get('page', 1));
        $perPage  = 12;

        $words = $q !== ''
            ? array_values(array_filter(array_map('trim', explode(' ', $q))))
            : [];

        // ── Query principal SIN GROUP BY ────────────────────────────
        // recibido_bodega e img_producto se consultan aparte SOLO para los ~12
        // resultados de la página, evitando el costoso JOIN+GROUP BY global.
        $query = DB::table('producto as p')
            ->leftJoin('marca as m', 'm.id', '=', 'p.marca_id')
            ->leftJoin('unidad_medida as um', 'um.id', '=', 'p.unidad_medida_compra_id')
            ->select([
                'p.id', 'p.nombre', 'p.codigo_barra', 'p.codigo_estatal',
                'p.isv', 'p.unidadad_compra', 'p.unidad_medida_compra_id',
                'um.nombre as unidad_medida_compra_nombre', 'm.nombre as marca_nombre',
            ])
            ->where('p.estado_producto_id', 1);

        $catalogo = $request->get('catalogo');
        if ($catalogo === 'productos' || $catalogo === 'apoyo') {
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('sub_categoria as sc_catalogo')
                    ->join('categoria_producto as cp_catalogo', 'cp_catalogo.id', '=', 'sc_catalogo.categoria_producto_id')
                    ->whereColumn('sc_catalogo.id', 'p.sub_categoria_id');
            });
        }
        if ($catalogo === 'productos') {
            $query->whereNotIn('p.id', ProductosExcluidosCatalogo::IDS);
        }

        // Filtro multi-palabra
        foreach ($words as $word) {
            $query->where(function ($q) use ($word) {
                $q->whereRaw('p.nombre LIKE ?', ["%{$word}%"])
                  ->orWhereRaw('p.codigo_barra LIKE ?', ["%{$word}%"])
                  ->orWhereRaw('p.codigo_estatal LIKE ?', ["%{$word}%"]);
                if (is_numeric($word) && ctype_digit($word)) {
                    $q->orWhere('p.id', (int) $word);
                }
            });
        }

        // Filtro por categoría
        if ($catId !== '' && $catId !== null && $catId !== '0') {
            $query->join('sub_categoria as sc', 'sc.id', '=', 'p.sub_categoria_id')
                  ->where('sc.categoria_producto_id', (int) $catId);
        }

        // Filtro por marca
        if ($marcaId !== '' && $marcaId !== null && $marcaId !== '0') {
            $query->where('p.marca_id', (int) $marcaId);
        }

        if ($excluirCategoriaPrecioId > 0) {
            $query->whereNotExists(function ($sub) use ($excluirCategoriaPrecioId) {
                $sub->select(DB::raw(1))
                    ->from('precios_producto_carga as ppc_excluir')
                    ->whereColumn('ppc_excluir.producto_id', 'p.id')
                    ->where('ppc_excluir.categoria_precios_id', $excluirCategoriaPrecioId)
                    ->where('ppc_excluir.estado_id', 1);
            });
            $query->addSelect([
                'ultimo_precio_base' => DB::table('precios_producto_carga as ppc_ultimo')
                    ->select('ppc_ultimo.precio_base_venta')
                    ->whereColumn('ppc_ultimo.producto_id', 'p.id')
                    ->orderByRaw('ppc_ultimo.categoria_precios_id = ? DESC', [$excluirCategoriaPrecioId])
                    ->orderByDesc('ppc_ultimo.id')
                    ->limit(1),
            ]);
        }

        // Filtro de stock: WHERE EXISTS (más rápido que JOIN+GROUP BY+HAVING)
        if ($conStock && !$expo) {
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('recibido_bodega')
                    ->whereColumn('producto_id', 'p.id')
                    ->whereRaw('cantidad_disponible > 0');
            });
        }

        // Filtro por bodega (opcional — solo cuando se pasa bodega_id explícitamente)
        if (!$expo && $bodegaId !== '' && $bodegaId !== null) {
            $query->whereExists(function ($sub) use ($bodegaId) {
                $sub->select(DB::raw(1))
                    ->from('recibido_bodega as rb_bq')
                    ->join('seccion as sc_bq', 'sc_bq.id', '=', 'rb_bq.seccion_id')
                    ->join('segmento as sg_bq', 'sg_bq.id', '=', 'sc_bq.segmento_id')
                    ->whereColumn('rb_bq.producto_id', 'p.id')
                    ->whereRaw('rb_bq.cantidad_disponible > 0')
                    ->where('sg_bq.bodega_id', (int) $bodegaId);
            });
        }

        if ($expo) {
            $query->whereExists(function ($sub) use ($expo) {
                $sub->select(DB::raw(1))
                    ->from('precios_producto_carga as ppc_expo')
                    ->join('categoria_precios as cp_expo', 'cp_expo.id', '=', 'ppc_expo.categoria_precios_id')
                    ->whereColumn('ppc_expo.producto_id', 'p.id')
                    ->where('ppc_expo.estado_id', 1)
                    ->where('cp_expo.estado_id', 1)
                    ->whereIn('ppc_expo.categoria_precios_id', $expo['escalas']);
            });
        }

        // ── COUNT simple: sin subquery envuelta, sin GROUP BY ──────────────
        $total = (clone $query)->count('p.id');

        // ── ORDER BY ──────────────────────────────────────
        if ($q !== '') {
            if (is_numeric($q) && ctype_digit($q)) {
                $query->orderByRaw('(p.id = ?) DESC', [(int) $q]);
            }
            $query->orderByRaw('(LOWER(p.nombre) = LOWER(?)) DESC', [$q])
                  ->orderByRaw('(LOWER(p.nombre) LIKE ?) DESC', [mb_strtolower($q) . '%']);
        }
        $query->orderBy('p.nombre');

        $items = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        // ── Stock (filtrado por bodega si corresponde) ──────────────────────
        if ($items->isNotEmpty()) {
            $ids = $items->pluck('id')->all();

            $stockQ = DB::table('recibido_bodega')
                ->select('producto_id', DB::raw('SUM(cantidad_disponible) as stock'))
                ->whereIn('producto_id', $ids)
                ->whereRaw('cantidad_disponible > 0');
            if ($bodegaId !== '' && $bodegaId !== null) {
                $stockQ->join('seccion as sc_sk', 'sc_sk.id', '=', 'recibido_bodega.seccion_id')
                       ->join('segmento as sg_sk', 'sg_sk.id', '=', 'sc_sk.segmento_id')
                       ->where('sg_sk.bodega_id', (int) $bodegaId);
            }
            if ($bodegasExpo) {
                $stockQ->join('seccion as sc_expo_sk', 'sc_expo_sk.id', '=', 'recibido_bodega.seccion_id')
                    ->join('segmento as sg_expo_sk', 'sg_expo_sk.id', '=', 'sc_expo_sk.segmento_id')
                    ->whereIn('sg_expo_sk.bodega_id', $bodegasExpo);
            }
            $stockMap = $stockQ->groupBy('producto_id')->get()->keyBy('producto_id');

            $imgMap = DB::table('img_producto')
                ->select('producto_id', 'url_img')
                ->whereIn('producto_id', $ids)
                ->orderBy('producto_id')->orderBy('id')
                ->get()->unique('producto_id')->keyBy('producto_id');

            $items->each(function ($item) use ($stockMap, $imgMap) {
                $item->stock  = isset($stockMap[$item->id]) ? (float) $stockMap[$item->id]->stock : 0;
                $item->imagen = isset($imgMap[$item->id])
                    ? $this->imagenDisponible($imgMap[$item->id]->url_img)
                    : null;
            });
        }

        return response()->json([
            'data'         => $items,
            'total'        => $total,
            'current_page' => $page,
            'per_page'     => $perPage,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ]);
    }

    /**
     * Devuelve las categorías de productos para los filtros del buscador.
     */
    public function categorias()
    {
        session()->save();
        $cats = DB::table('categoria_producto')
            ->select('id', DB::raw('descripcion as text'))
            ->orderBy('descripcion')
            ->get();

        return response()->json($cats);
    }

    /**
     * Devuelve las marcas de productos para los filtros del buscador.
     */
    public function marcas()
    {
        session()->save();
        $marcas = DB::table('marca')
            ->select('id', DB::raw('nombre as text'))
            ->orderBy('nombre')
            ->get();

        return response()->json($marcas);
    }

    /**
     * Devuelve los 12 productos más vendidos (por cantidad en venta_has_producto).
     */
    public function topVendidos(Request $request)
    {
        session()->save();
        $bodegaId = $request->get('bodega_id', '');
        $expo = $this->configuracionExpo($request);
        $bodegasExpo = $expo['bodegas'] ?? [];

        // Solo JOIN con venta_has_producto (necesario para SUM+GROUP BY de ventas)
        // recibido_bodega e img_producto se consultan aparte para evitar producto
        // cartesiano entre vhp y rb que infla el SUM incorrecto.
        $tvQuery = DB::table('producto as p')
            ->join('venta_has_producto as vhp', 'vhp.producto_id', '=', 'p.id')
            ->leftJoin('marca as m', 'm.id', '=', 'p.marca_id')
            ->leftJoin('unidad_medida as um', 'um.id', '=', 'p.unidad_medida_compra_id')
            ->select([
                'p.id', 'p.nombre', 'p.codigo_barra', 'p.codigo_estatal', 'p.isv',
                'p.unidadad_compra', 'p.unidad_medida_compra_id',
                'um.nombre as unidad_medida_compra_nombre',
                'm.nombre as marca_nombre',
                DB::raw('SUM(vhp.cantidad) as total_vendido'),
            ])
            ->groupBy(
                'p.id', 'p.nombre', 'p.codigo_barra', 'p.codigo_estatal', 'p.isv',
                'p.unidadad_compra', 'p.unidad_medida_compra_id',
                'um.nombre', 'm.nombre'
            )
            ->orderByDesc('total_vendido')
            ->limit(12);

        // Filtro por bodega (solo en traslados)
        if ($bodegaId !== '' && $bodegaId !== null) {
            $tvQuery->whereExists(function ($sub) use ($bodegaId) {
                $sub->select(DB::raw(1))
                    ->from('recibido_bodega as rb_tv')
                    ->join('seccion as sc_tv', 'sc_tv.id', '=', 'rb_tv.seccion_id')
                    ->join('segmento as sg_tv', 'sg_tv.id', '=', 'sc_tv.segmento_id')
                    ->whereColumn('rb_tv.producto_id', 'p.id')
                    ->whereRaw('rb_tv.cantidad_disponible > 0')
                    ->where('sg_tv.bodega_id', (int) $bodegaId);
            });
        }

        if ($bodegasExpo) {
            $tvQuery->whereExists(function ($sub) use ($bodegasExpo) {
                $sub->select(DB::raw(1))
                    ->from('recibido_bodega as rb_expo_tv')
                    ->join('seccion as sc_expo_tv', 'sc_expo_tv.id', '=', 'rb_expo_tv.seccion_id')
                    ->join('segmento as sg_expo_tv', 'sg_expo_tv.id', '=', 'sc_expo_tv.segmento_id')
                    ->whereColumn('rb_expo_tv.producto_id', 'p.id')
                    ->whereRaw('rb_expo_tv.cantidad_disponible > 0')
                    ->whereIn('sg_expo_tv.bodega_id', $bodegasExpo);
            });
        }

        $items = $tvQuery->get();

        if ($items->isNotEmpty()) {
            $ids = $items->pluck('id')->all();

            $stockMap = DB::table('recibido_bodega')
                ->select('producto_id', DB::raw('SUM(cantidad_disponible) as stock'))
                ->whereIn('producto_id', $ids)
                ->whereRaw('cantidad_disponible > 0');
            if ($bodegasExpo) {
                $stockMap->join('seccion as sc_expo_tv_sk', 'sc_expo_tv_sk.id', '=', 'recibido_bodega.seccion_id')
                    ->join('segmento as sg_expo_tv_sk', 'sg_expo_tv_sk.id', '=', 'sc_expo_tv_sk.segmento_id')
                    ->whereIn('sg_expo_tv_sk.bodega_id', $bodegasExpo);
            }
            $stockMap = $stockMap->groupBy('producto_id')->get()->keyBy('producto_id');

            $imgMap = DB::table('img_producto')
                ->select('producto_id', 'url_img')
                ->whereIn('producto_id', $ids)
                ->orderBy('producto_id')->orderBy('id')
                ->get()->unique('producto_id')->keyBy('producto_id');

            $items->each(function ($item) use ($stockMap, $imgMap) {
                $item->stock  = isset($stockMap[$item->id]) ? (float) $stockMap[$item->id]->stock : 0;
                $item->imagen = isset($imgMap[$item->id])
                    ? $this->imagenDisponible($imgMap[$item->id]->url_img)
                    : null;
            });
        }

        return response()->json($items);
    }

    private function imagenDisponible(?string $ruta): ?string
    {
        if (!$ruta) {
            return null;
        }

        $rutaRelativa = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $ruta), DIRECTORY_SEPARATOR);

        return is_file(public_path('catalogo' . DIRECTORY_SEPARATOR . $rutaRelativa)) ? $ruta : null;
    }
}
