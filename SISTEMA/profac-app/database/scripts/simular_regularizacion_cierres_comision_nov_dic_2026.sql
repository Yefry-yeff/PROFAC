/*
 Simulacion de regularizacion de facturas con saldo cero que permanecen abiertas.

 Alcance:
 - Fecha del ultimo abono activo entre 2026-11-01 y 2026-12-31.
 - aplicacion_pagos activa y con residuo maximo de L 0.01.
 - Sin comisiones activas en facturas_comision.
 - Incluye cierres incompletos: estado abierto, fecha de cierre nula o
   factura cerrada sin comision activa.

 Seguridad:
 - Este script contiene un unico SELECT.
 - No actualiza, inserta ni elimina datos.
 - La comision es estimada. La ejecucion definitiva debe reutilizar
   GeneradorFacturasComision, AplicadorRetencionesMora y ProcesadorComisiones.

 Correccion preventiva para nuevos pagos (2026-12-15):
 - Caso diagnosticado: factura 000-001-01-00043338, aplicacion de pagos 35713.
 - El abono activo dejo el saldo de la factura en L 0.00, pero el cierre y las
   comisiones no se ejecutaron.
 - Causa raiz: el cliente tenia credito disponible negativo (-L 44,706.60).
   Pagos::guardarCreditos utilizaba ComisionDepositoPromerica::centavos(), cuya
   validacion acepta exclusivamente importes positivos. La conversion lanzo una
   InvalidArgumentException despues de persistir el abono y reducir el saldo,
   pero antes de cerrar la factura y generar sus comisiones.
 - Solucion: se agrego centavosConSigno() para saldos contables de credito y se
   corrigio decimal() para representar centavos negativos. guardarCreditos usa
   el nuevo conversor solo al actualizar el credito disponible del cliente.
 - Ejemplo cubierto: -L 44,706.60 + L 16,050.00 = -L 28,656.60.
 - La validacion de montos de abonos y depositos permanece sin cambios:
   centavos() continua rechazando importes negativos.
 - Resultado esperado para casos nuevos: la actualizacion de un credito negativo
   ya no interrumpe el flujo; si el saldo queda en cero, continua el cierre,
   la generacion de facturas_comision y el procesamiento de comisiones.
 - Alcance historico: esta correccion no cierra ni genera comisiones de registros
   ya incompletos. La factura 000-001-01-00043338 y las demas candidatas deben
   tratarse mediante una regularizacion posterior y controlada.
 - La tolerancia de +/- L 0.01 para cierres por retencion es independiente de
   esta correccion y permanece activa.
 - Pruebas focalizadas: conversion firmada del caso real, formato decimal
   negativo y confirmacion de que los importes de pago siguen siendo positivos.
*/

WITH
parametros AS (
    SELECT
        DATE('2026-11-01') AS fecha_inicio,
        DATE('2026-12-31') AS fecha_fin,
        CAST(0.01 AS DECIMAL(18, 2)) AS tolerancia
),
candidatas AS (
    SELECT
        ap.id AS aplicacion_pagos_id,
        ap.factura_id,
        f.cai AS factura,
        f.cliente_id,
        f.users_id AS facturador_id,
        f.vendedor AS vendedor_id,
        f.gestor_entrega AS gestor_id,
        f.tipo_pago_id,
        tf.codigo AS tipo_factura_codigo,
        DATE(f.fecha_emision) AS fecha_emision,
        DATE(f.fecha_vencimiento) AS fecha_vencimiento,
        cl.cliente_categoria_escala_id,
        ROUND(ap.saldo, 2) AS saldo,
        ap.estado_cerrado,
        ap.fecha_cierre_factura,
        ap.retencion_aplicada,
        ap.estado_retencion_isv,
        MAX(DATE(ac.fecha_pago)) AS fecha_pago_efectiva,
        COUNT(DISTINCT ac.id) AS abonos_activos,
        ROUND(SUM(ac.monto_abonado), 2) AS total_abonos_activos
    FROM aplicacion_pagos ap
    INNER JOIN factura f
        ON f.id = ap.factura_id
    LEFT JOIN cliente cl
        ON cl.id = f.cliente_id
    LEFT JOIN tipo_factura tf
        ON tf.id = f.tipo_factura_id
    INNER JOIN abonos_creditos ac
        ON ac.aplicacion_pagos_id = ap.id
       AND ac.factura_id = ap.factura_id
       AND ac.estado_abono = 1
    CROSS JOIN parametros p
    WHERE ap.estado = 1
      AND ABS(ROUND(ap.saldo, 2)) <= p.tolerancia
      AND NOT EXISTS (
          SELECT 1
          FROM facturas_comision fc
          WHERE fc.factura_id = ap.factura_id
            AND fc.estado_id = 1
      )
    GROUP BY
        ap.id,
        ap.factura_id,
        f.cai,
        f.cliente_id,
        f.users_id,
        f.vendedor,
        f.gestor_entrega,
        f.tipo_pago_id,
        tf.codigo,
        f.fecha_emision,
        f.fecha_vencimiento,
        cl.cliente_categoria_escala_id,
        ap.saldo,
        ap.estado_cerrado,
        ap.fecha_cierre_factura,
        ap.retencion_aplicada,
        ap.estado_retencion_isv,
        p.fecha_inicio,
        p.fecha_fin
    HAVING MAX(DATE(ac.fecha_pago)) BETWEEN p.fecha_inicio AND p.fecha_fin
),
lineas AS (
    SELECT
        vp.factura_id,
        vp.producto_id,
        vp.seccion_id,
        vp.unidad_medida_venta_id,
        vp.precios_producto_carga_id,
        ppc.categoria_precios_id,
        COALESCE(SUM(vp.cantidad_s), SUM(vp.cantidad)) AS cantidad,
        COALESCE(NULLIF(vp.precioSeleccionado, 0), vp.precio_unidad) AS precio_comision
    FROM venta_has_producto vp
    INNER JOIN candidatas c
        ON c.factura_id = vp.factura_id
    LEFT JOIN precios_producto_carga ppc
        ON ppc.id = vp.precios_producto_carga_id
    GROUP BY
        vp.factura_id,
        vp.producto_id,
        vp.seccion_id,
        vp.unidad_medida_venta_id,
        vp.precios_producto_carga_id,
        ppc.categoria_precios_id,
        vp.precioSeleccionado,
        vp.precio_unidad
),
targets_crudos AS (
    SELECT
        c.factura_id,
        c.facturador_id AS usuario_id,
        3 AS rol_id,
        1 AS tipo_comision,
        'FACTURADOR' AS capacidad
    FROM candidatas c

    UNION ALL

    SELECT
        c.factura_id,
        c.facturador_id AS usuario_id,
        uf.rol_id,
        2 AS tipo_comision,
        'ROL REAL FACTURADOR' AS capacidad
    FROM candidatas c
    INNER JOIN users uf
        ON uf.id = c.facturador_id
    WHERE uf.rol_id NOT IN (2, 3)

    UNION ALL

    SELECT
        c.factura_id,
        c.vendedor_id AS usuario_id,
        2 AS rol_id,
        3 AS tipo_comision,
        'VENDEDOR' AS capacidad
    FROM candidatas c

    UNION ALL

    SELECT
        c.factura_id,
        c.gestor_id AS usuario_id,
        16 AS rol_id,
        4 AS tipo_comision,
        'GESTOR DE ENTREGA' AS capacidad
    FROM candidatas c
    WHERE COALESCE(c.gestor_id, 0) > 0
),
targets_priorizados AS (
    SELECT
        tc.*,
        ROW_NUMBER() OVER (
            PARTITION BY tc.factura_id, tc.rol_id
            ORDER BY tc.tipo_comision DESC
        ) AS prioridad
    FROM targets_crudos tc
),
targets AS (
    SELECT
        tp.factura_id,
        tp.usuario_id,
        tp.rol_id,
        tp.tipo_comision,
        tp.capacidad
    FROM targets_priorizados tp
    WHERE tp.prioridad = 1
      AND COALESCE(tp.usuario_id, 0) > 0
      AND NOT EXISTS (
          SELECT 1
          FROM comision_rol_config crc
          WHERE crc.rol_id = tp.rol_id
            AND crc.calcular = 0
      )
),
totales_rol AS (
    SELECT
        c.aplicacion_pagos_id,
        c.factura_id,
        c.factura,
        c.saldo,
        c.estado_cerrado,
        c.fecha_cierre_factura,
        c.retencion_aplicada,
        c.estado_retencion_isv,
        c.fecha_pago_efectiva,
        c.abonos_activos,
        c.total_abonos_activos,
        c.tipo_pago_id,
        c.tipo_factura_codigo,
        c.fecha_emision,
        c.fecha_vencimiento,
        c.cliente_categoria_escala_id,
        t.usuario_id,
        u.name AS usuario,
        u.estado_id AS usuario_estado_id,
        t.rol_id,
        r.nombre AS rol,
        t.tipo_comision,
        t.capacidad,
        COUNT(l.producto_id) AS lineas_producto,
        SUM(
            CASE
                WHEN l.producto_id IS NOT NULL
                 AND (l.precios_producto_carga_id IS NULL OR l.categoria_precios_id IS NULL)
                THEN 1 ELSE 0
            END
        ) AS lineas_sin_precio_configurado,
        SUM(
            CASE
                WHEN l.producto_id IS NOT NULL AND ce.id IS NULL
                THEN 1 ELSE 0
            END
        ) AS lineas_sin_escala,
        ROUND(SUM(
            CASE
                WHEN ce.id IS NOT NULL
                THEN l.cantidad * l.precio_comision * (ce.porcentaje_comision / 100)
                ELSE 0
            END
        ), 4) AS comision_bruta_estimada
    FROM candidatas c
    INNER JOIN targets t
        ON t.factura_id = c.factura_id
    INNER JOIN users u
        ON u.id = t.usuario_id
    LEFT JOIN rol r
        ON r.id = t.rol_id
    LEFT JOIN lineas l
        ON l.factura_id = c.factura_id
    LEFT JOIN comision_escala ce
        ON ce.rol_id = t.rol_id
       AND ce.cliente_categoria_escala_id = c.cliente_categoria_escala_id
       AND ce.categoria_precios_id = l.categoria_precios_id
       AND ce.estado_id = 1
    GROUP BY
        c.aplicacion_pagos_id,
        c.factura_id,
        c.factura,
        c.saldo,
        c.estado_cerrado,
        c.fecha_cierre_factura,
        c.retencion_aplicada,
        c.estado_retencion_isv,
        c.fecha_pago_efectiva,
        c.abonos_activos,
        c.total_abonos_activos,
        c.tipo_pago_id,
        c.tipo_factura_codigo,
        c.fecha_emision,
        c.fecha_vencimiento,
        c.cliente_categoria_escala_id,
        t.usuario_id,
        u.name,
        u.estado_id,
        t.rol_id,
        r.nombre,
        t.tipo_comision,
        t.capacidad
),
calculo_mora AS (
    SELECT
        tr.*,
        CASE
            WHEN tr.tipo_pago_id = 1 THEN 'contado'
            WHEN tr.tipo_pago_id = 2 THEN 'credito'
            ELSE NULL
        END AS tipo_mora,
        DATEDIFF(
            tr.fecha_pago_efectiva,
            CASE
                WHEN tr.tipo_pago_id = 1 THEN tr.fecha_emision
                ELSE tr.fecha_vencimiento
            END
        ) AS dias_transcurridos,
        dgc.dias_gracia,
        dgc.porcentaje_retencion,
        CASE
            WHEN dgc.dias_gracia > 0
             AND DATEDIFF(
                    tr.fecha_pago_efectiva,
                    CASE
                        WHEN tr.tipo_pago_id = 1 THEN tr.fecha_emision
                        ELSE tr.fecha_vencimiento
                    END
                 ) > dgc.dias_gracia
             AND tr.tipo_pago_id = 1
            THEN 1
            WHEN dgc.dias_gracia > 0
             AND DATEDIFF(tr.fecha_pago_efectiva, tr.fecha_vencimiento) > dgc.dias_gracia
             AND tr.tipo_pago_id = 2
            THEN CEIL(
                (
                    DATEDIFF(tr.fecha_pago_efectiva, tr.fecha_vencimiento)
                    - dgc.dias_gracia
                ) / dgc.dias_gracia
            )
            ELSE 0
        END AS periodos_mora
    FROM totales_rol tr
    LEFT JOIN dias_gracia_comision dgc
        ON dgc.rol_id = tr.rol_id
       AND dgc.tipo_factura = CASE
            WHEN tr.tipo_pago_id = 1 THEN 'contado'
            WHEN tr.tipo_pago_id = 2 THEN 'credito'
            ELSE NULL
       END
),
resultado AS (
    SELECT
        cm.*,
        ROUND(
            CASE
                WHEN cm.periodos_mora <= 0 THEN 0
                WHEN cm.tipo_pago_id = 1 THEN cm.comision_bruta_estimada
                ELSE LEAST(
                    cm.comision_bruta_estimada,
                    cm.comision_bruta_estimada
                        * (COALESCE(cm.porcentaje_retencion, 0) / 100)
                        * cm.periodos_mora
                )
            END,
            4
        ) AS retencion_mora_estimada
    FROM calculo_mora cm
)
SELECT
    r.aplicacion_pagos_id,
    r.factura_id,
    r.factura,
    r.fecha_pago_efectiva,
    r.saldo,
    r.estado_cerrado,
    r.fecha_cierre_factura,
    r.retencion_aplicada,
    r.estado_retencion_isv,
    r.abonos_activos,
    r.total_abonos_activos,
    r.tipo_factura_codigo,
    r.usuario_id,
    r.usuario,
    r.usuario_estado_id,
    r.rol_id,
    r.rol,
    r.capacidad,
    r.lineas_producto,
    r.lineas_sin_precio_configurado,
    r.lineas_sin_escala,
    r.comision_bruta_estimada,
    r.dias_transcurridos,
    COALESCE(r.dias_gracia, 0) AS dias_gracia,
    r.periodos_mora,
    r.retencion_mora_estimada,
    ROUND(
        GREATEST(
            0,
            r.comision_bruta_estimada - r.retencion_mora_estimada
        ),
        4
    ) AS comision_neta_estimada,
    CASE
        WHEN r.lineas_producto = 0
            THEN 'EXCLUIR: SIN LINEAS DE PRODUCTO'
        WHEN r.lineas_sin_precio_configurado > 0
            THEN 'EXCLUIR: LINEAS SIN PRECIO/CATEGORIA'
        WHEN r.lineas_sin_escala > 0
            THEN 'EXCLUIR: ESCALA DE COMISION INCOMPLETA'
        WHEN r.comision_bruta_estimada <= 0
            THEN 'EXCLUIR: COMISION ESTIMADA EN CERO'
        ELSE 'APLICABLE'
    END AS estado_simulacion,
    CASE
        WHEN r.estado_cerrado <> 2
            THEN 'CERRAR Y GENERAR COMISION'
        WHEN r.fecha_cierre_factura IS NULL
            THEN 'COMPLETAR FECHA DE CIERRE Y GENERAR COMISION'
        ELSE 'GENERAR COMISION FALTANTE'
    END AS accion_propuesta,
    'Estimacion SQL; la ejecucion final debe usar los servicios PHP oficiales.' AS observacion
FROM resultado r
ORDER BY
    r.fecha_pago_efectiva,
    r.factura,
    r.rol_id;
