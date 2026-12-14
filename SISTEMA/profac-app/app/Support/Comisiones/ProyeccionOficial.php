<?php

namespace App\Support\Comisiones;

use Illuminate\Support\Collection;

class ProyeccionOficial
{
    public const VERSION_CONTRATO = 1;

    public static function consolidar(
        array $filas,
        ?array $politicaAnteriorPorUsuario = null,
        array $estadosUsuario = []
    ): array {
        $usuarios = collect($filas)
            ->map(fn($fila) => (array) $fila)
            ->filter(fn(array $fila) => (int) ($fila['usuario_id'] ?? 0) > 0)
            ->groupBy(fn(array $fila) => (int) $fila['usuario_id'])
            ->map(fn(Collection $filasUsuario, int $usuarioId) => self::consolidarUsuario(
                $usuarioId,
                $filasUsuario,
                $politicaAnteriorPorUsuario,
                $estadosUsuario
            ));

        if ($politicaAnteriorPorUsuario !== null) {
            foreach ($politicaAnteriorPorUsuario as $usuarioId => $monto) {
                $usuarioId = (int) $usuarioId;
                if ($usuarioId <= 0 || $usuarios->has($usuarioId)) {
                    continue;
                }

                $usuarios->put($usuarioId, self::consolidarUsuario(
                    $usuarioId,
                    collect(),
                    $politicaAnteriorPorUsuario,
                    $estadosUsuario
                ));
            }
        }

        $porUsuario = $usuarios
            ->sort(function (array $a, array $b) {
                $comparacionNombre = strcasecmp($a['usuario'], $b['usuario']);

                return $comparacionNombre !== 0
                    ? $comparacionNombre
                    : $a['usuario_id'] <=> $b['usuario_id'];
            })
            ->values()
            ->all();

        $politicaResuelta = $politicaAnteriorPorUsuario !== null;

        return [
            'contrato_version' => self::VERSION_CONTRATO,
            'fuente' => 'proyecciones',
            'estado' => $politicaResuelta ? 'completo' : 'pendiente_politica_anterior',
            'incluye_politica_anterior' => $politicaResuelta,
            'por_usuario' => $porUsuario,
            'totales' => [
                'comision_escala_bruta' => self::sumar($porUsuario, 'comision_escala_bruta'),
                'retencion_pago_tardio' => self::sumar($porUsuario, 'retencion_pago_tardio'),
                'comision_escala_neta' => self::sumar($porUsuario, 'comision_escala_neta'),
                'comision_politica_anterior' => $politicaResuelta
                    ? self::sumar($porUsuario, 'comision_politica_anterior')
                    : null,
                'comision_base_oficial' => $politicaResuelta
                    ? self::sumar($porUsuario, 'comision_base_oficial')
                    : null,
            ],
        ];
    }

    private static function consolidarUsuario(
        int $usuarioId,
        Collection $filas,
        ?array $politicaAnteriorPorUsuario,
        array $estadosUsuario
    ): array {
        $primeraFila = $filas->first() ?? [];
        $bruta = round($filas->sum(fn(array $fila) => (float) ($fila['comision_bruta'] ?? 0)), 4);
        $retencion = round($filas->sum(fn(array $fila) => (float) ($fila['retencion_mora'] ?? 0)), 4);
        $neta = round($filas->sum(fn(array $fila) => (float) ($fila['comision_proyectada'] ?? 0)), 4);
        $politicaResuelta = $politicaAnteriorPorUsuario !== null;
        $politicaAnterior = $politicaResuelta
            ? round((float) ($politicaAnteriorPorUsuario[$usuarioId] ?? 0), 4)
            : null;

        $roles = $filas
            ->map(fn(array $fila) => [
                'rol_id' => (int) ($fila['rol_id'] ?? 0),
                'rol_nombre' => (string) ($fila['rol_nombre'] ?? ''),
                'capacidad' => (string) ($fila['capacidad'] ?? ''),
            ])
            ->filter(fn(array $rol) => $rol['rol_id'] > 0)
            ->unique('rol_id')
            ->sortBy('rol_id')
            ->values()
            ->all();

        return [
            'usuario_id' => $usuarioId,
            'usuario' => (string) ($primeraFila['usuario'] ?? ('Usuario #' . $usuarioId)),
            'estado_usuario' => (string) ($estadosUsuario[$usuarioId] ?? 'desconocido'),
            'roles' => $roles,
            'facturas_incluidas' => $filas
                ->pluck('factura_id')
                ->map(fn($facturaId) => (int) $facturaId)
                ->filter(fn(int $facturaId) => $facturaId > 0)
                ->unique()
                ->count(),
            'registros_incluidos' => $filas->count(),
            'comision_escala_bruta' => $bruta,
            'retencion_pago_tardio' => $retencion,
            'comision_escala_neta' => $neta,
            'comision_politica_anterior' => $politicaAnterior,
            'comision_base_oficial' => $politicaResuelta
                ? round($neta + $politicaAnterior, 4)
                : null,
        ];
    }

    private static function sumar(array $usuarios, string $campo): float
    {
        return round(array_sum(array_map(
            fn(array $usuario) => (float) ($usuario[$campo] ?? 0),
            $usuarios
        )), 4);
    }
}
