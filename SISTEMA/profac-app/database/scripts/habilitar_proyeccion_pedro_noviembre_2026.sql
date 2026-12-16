/*
 Habilita en Proyecciones de noviembre de 2026 las facturas:
 - 000-001-01-00044386 (factura_id 29470, aplicacion 36832)
 - 000-001-01-00044550 (factura_id 29634, aplicacion 36977)

 Alcance:
 - Completa exclusivamente el cierre de aplicacion_pagos.
 - No inserta facturas_comision.
 - No modifica comision_empleado.
 - No modifica el credito de los clientes.
 - Revierte toda la operacion si alguna validacion no coincide.

 Antes de ejecutar, reemplace 2 por el ID del usuario autorizado.
*/

SET @usuario_ejecutor_id = 2;

DROP PROCEDURE IF EXISTS sp_habilitar_proyeccion_pedro_noviembre_2026;

DELIMITER $$

CREATE PROCEDURE sp_habilitar_proyeccion_pedro_noviembre_2026()
BEGIN
    DECLARE v_facturas_validas INT DEFAULT 0;
    DECLARE v_filas_actualizadas INT DEFAULT 0;
    DECLARE v_facturas_proyectables INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF @usuario_ejecutor_id IS NULL
       OR @usuario_ejecutor_id <= 0
       OR NOT EXISTS (
           SELECT 1
           FROM users
           WHERE id = @usuario_ejecutor_id
       ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El usuario ejecutor indicado no existe.';
    END IF;

    START TRANSACTION;

    SELECT COUNT(*)
      INTO v_facturas_validas
    FROM aplicacion_pagos ap
    INNER JOIN factura f
        ON f.id = ap.factura_id
    INNER JOIN (
        SELECT
            29470 AS factura_id,
            36832 AS aplicacion_pagos_id,
            '000-001-01-00044386' AS factura,
            DATE('2026-11-06') AS fecha_cierre
        UNION ALL
        SELECT
            29634,
            36977,
            '000-001-01-00044550',
            DATE('2026-11-23')
    ) objetivo
        ON objetivo.factura_id = f.id
       AND objetivo.aplicacion_pagos_id = ap.id
    WHERE ap.estado = 1
      AND ap.estado_cerrado <> 2
      AND ABS(ROUND(ap.saldo, 2)) <= 0.01
      AND COALESCE(NULLIF(TRIM(f.cai), ''), f.numero_secuencia_cai) = objetivo.factura
      AND (
          SELECT MAX(DATE(ac.fecha_pago))
          FROM abonos_creditos ac
          WHERE ac.aplicacion_pagos_id = ap.id
            AND ac.factura_id = f.id
            AND ac.estado_abono = 1
      ) = objetivo.fecha_cierre
    FOR UPDATE;

    IF v_facturas_validas <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Validacion fallida: las dos facturas ya no conservan el estado esperado.';
    END IF;

    UPDATE aplicacion_pagos ap
    INNER JOIN (
        SELECT
            29470 AS factura_id,
            36832 AS aplicacion_pagos_id,
            DATE('2026-11-06') AS fecha_cierre
        UNION ALL
        SELECT
            29634,
            36977,
            DATE('2026-11-23')
    ) objetivo
        ON objetivo.factura_id = ap.factura_id
       AND objetivo.aplicacion_pagos_id = ap.id
    SET ap.saldo = 0,
        ap.estado_cerrado = 2,
        ap.usr_cerro = @usuario_ejecutor_id,
        ap.fecha_cierre_factura = objetivo.fecha_cierre,
        ap.ultimo_usr_actualizo = @usuario_ejecutor_id,
        ap.updated_at = NOW()
    WHERE ap.estado = 1
      AND ap.estado_cerrado <> 2
      AND ABS(ROUND(ap.saldo, 2)) <= 0.01;

    SET v_filas_actualizadas = ROW_COUNT();

    IF v_filas_actualizadas <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Actualizacion incompleta: se esperaba cerrar exactamente dos aplicaciones.';
    END IF;

    SELECT COUNT(*)
      INTO v_facturas_proyectables
    FROM aplicacion_pagos ap
    INNER JOIN (
        SELECT
            29470 AS factura_id,
            36832 AS aplicacion_pagos_id,
            DATE('2026-11-06') AS fecha_cierre
        UNION ALL
        SELECT
            29634,
            36977,
            DATE('2026-11-23')
    ) objetivo
        ON objetivo.factura_id = ap.factura_id
       AND objetivo.aplicacion_pagos_id = ap.id
    WHERE ap.estado = 1
      AND ap.estado_cerrado = 2
      AND ap.saldo <= 0.0001
      AND (
          SELECT MAX(DATE(ac.fecha_pago))
          FROM abonos_creditos ac
          WHERE ac.aplicacion_pagos_id = ap.id
            AND ac.factura_id = ap.factura_id
            AND ac.estado_abono = 1
      ) = objetivo.fecha_cierre;

    IF v_facturas_proyectables <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Verificacion fallida: las dos facturas no quedaron elegibles para Proyecciones.';
    END IF;

    COMMIT;

    SELECT
        ap.factura_id,
        COALESCE(NULLIF(TRIM(f.cai), ''), f.numero_secuencia_cai) AS factura,
        ap.id AS aplicacion_pagos_id,
        ap.saldo,
        ap.estado_cerrado,
        ap.usr_cerro,
        DATE(ap.fecha_cierre_factura) AS fecha_cierre_factura,
        'HABILITADA PARA PROYECCIONES' AS resultado
    FROM aplicacion_pagos ap
    INNER JOIN factura f
        ON f.id = ap.factura_id
    WHERE ap.id IN (36832, 36977)
    ORDER BY ap.id;
END$$

DELIMITER ;

CALL sp_habilitar_proyeccion_pedro_noviembre_2026();

DROP PROCEDURE sp_habilitar_proyeccion_pedro_noviembre_2026;
