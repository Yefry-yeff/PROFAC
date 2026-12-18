/*
 Habilita en Proyecciones de noviembre de 2026 cinco facturas de Madelin Sierra:

 - 000-001-01-00045784 (factura 30871, aplicacion 38653)
 - 000-001-01-00045774 (factura 30861, aplicacion 38642)
 - 000-001-01-00045369 (factura 30456, aplicacion 38214)
 - 000-001-01-00045161 (factura 30248, aplicacion 37615)
 - 000-001-01-00045525 (factura 30612, aplicacion 38373)

 El script solamente corrige estado_cerrado y fecha_cierre_factura.
 No inserta comisiones ni modifica pagos, saldos, productos o precios.
*/

DROP PROCEDURE IF EXISTS sp_habilitar_cierres_madelin_noviembre_2026;

DELIMITER $$

CREATE PROCEDURE sp_habilitar_cierres_madelin_noviembre_2026()
BEGIN
    DECLARE v_facturas_validas INT DEFAULT 0;
    DECLARE v_aplicaciones_validas INT DEFAULT 0;
    DECLARE v_abonos_validos INT DEFAULT 0;
    DECLARE v_lineas_productos INT DEFAULT 0;
    DECLARE v_lineas_invalidas INT DEFAULT 0;
    DECLARE v_comisiones_existentes INT DEFAULT 0;
    DECLARE v_cierres_finales INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS tmp_cierres_madelin;
        RESIGNAL;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_cierres_madelin;

    CREATE TEMPORARY TABLE tmp_cierres_madelin (
        factura_id INT PRIMARY KEY,
        cai VARCHAR(50) NOT NULL,
        aplicacion_pagos_id INT NOT NULL,
        fecha_cierre DATE NOT NULL,
        monto_abonado DECIMAL(16, 2) NOT NULL
    );

    INSERT INTO tmp_cierres_madelin
        (factura_id, cai, aplicacion_pagos_id, fecha_cierre, monto_abonado)
    VALUES
        (30871, '000-001-01-00045784', 38653, '2026-11-10', 542.21),
        (30861, '000-001-01-00045774', 38642, '2026-11-10', 43.84),
        (30456, '000-001-01-00045369', 38214, '2026-11-13', 751.78),
        (30248, '000-001-01-00045161', 37615, '2026-11-13', 971.86),
        (30612, '000-001-01-00045525', 38373, '2026-11-13', 29855.82);

    START TRANSACTION;

    SELECT COUNT(*)
      INTO v_facturas_validas
      FROM tmp_cierres_madelin t
      JOIN factura f
        ON f.id = t.factura_id
       AND f.cai = t.cai;

    IF v_facturas_validas <> 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No coinciden exactamente las cinco facturas esperadas de Madelin.';
    END IF;

    SELECT COUNT(*)
      INTO v_aplicaciones_validas
      FROM tmp_cierres_madelin t
      JOIN aplicacion_pagos ap
        ON ap.id = t.aplicacion_pagos_id
       AND ap.factura_id = t.factura_id
       AND ap.estado = 1
       AND ap.saldo <= 0.0001
       AND ap.estado_cerrado IN (0, 2)
       AND (
            ap.estado_cerrado = 0
            OR DATE(ap.fecha_cierre_factura) = t.fecha_cierre
       );

    IF v_aplicaciones_validas <> 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una aplicacion no coincide, no tiene saldo cero o posee otro cierre.';
    END IF;

    SELECT COUNT(*)
      INTO v_abonos_validos
      FROM (
          SELECT t.factura_id
            FROM tmp_cierres_madelin t
            JOIN abonos_creditos ac
              ON ac.factura_id = t.factura_id
             AND ac.aplicacion_pagos_id = t.aplicacion_pagos_id
             AND ac.estado_abono = 1
           GROUP BY t.factura_id, t.fecha_cierre, t.monto_abonado
          HAVING MAX(DATE(ac.fecha_pago)) = t.fecha_cierre
             AND ABS(SUM(ac.monto_abonado) - t.monto_abonado) <= 0.001
      ) abonos_confirmados;

    IF v_abonos_validos <> 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No coinciden las fechas o montos de los abonos activos esperados.';
    END IF;

    SELECT COUNT(*),
           COALESCE(SUM(
               CASE
                   WHEN vhp.precios_producto_carga_id IS NULL
                     OR ppc.categoria_precios_id IS NULL
                       THEN 1
                   ELSE 0
               END
           ), 0)
      INTO v_lineas_productos, v_lineas_invalidas
      FROM tmp_cierres_madelin t
      JOIN venta_has_producto vhp
        ON vhp.factura_id = t.factura_id
      LEFT JOIN precios_producto_carga ppc
        ON ppc.id = vhp.precios_producto_carga_id;

    IF v_lineas_productos <> 14 OR v_lineas_invalidas <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cambio la configuracion de productos; se cancela para evitar comisiones incorrectas.';
    END IF;

    SELECT COUNT(*)
      INTO v_comisiones_existentes
      FROM tmp_cierres_madelin t
      JOIN facturas_comision fc
        ON fc.factura_id = t.factura_id;

    IF v_comisiones_existentes <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una de las facturas ya tiene registros en facturas_comision.';
    END IF;

    UPDATE aplicacion_pagos ap
    JOIN tmp_cierres_madelin t
      ON t.aplicacion_pagos_id = ap.id
     AND t.factura_id = ap.factura_id
       SET ap.estado_cerrado = 2,
           ap.fecha_cierre_factura = CONCAT(t.fecha_cierre, ' 00:00:00'),
           ap.updated_at = NOW()
     WHERE ap.estado = 1
       AND ap.saldo <= 0.0001
       AND ap.estado_cerrado = 0;

    SELECT COUNT(*)
      INTO v_cierres_finales
      FROM tmp_cierres_madelin t
      JOIN aplicacion_pagos ap
        ON ap.id = t.aplicacion_pagos_id
       AND ap.factura_id = t.factura_id
       AND ap.estado = 1
       AND ap.estado_cerrado = 2
       AND ap.saldo <= 0.0001
       AND DATE(ap.fecha_cierre_factura) = t.fecha_cierre;

    IF v_cierres_finales <> 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No quedaron confirmados exactamente los cinco cierres; se revierte.';
    END IF;

    COMMIT;

    SELECT f.cai AS factura,
           ap.id AS aplicacion_pagos_id,
           ap.saldo,
           ap.estado_cerrado,
           ap.fecha_cierre_factura,
           t.monto_abonado AS total_cobrado_esperado
      FROM tmp_cierres_madelin t
      JOIN factura f
        ON f.id = t.factura_id
      JOIN aplicacion_pagos ap
        ON ap.id = t.aplicacion_pagos_id
     ORDER BY t.fecha_cierre, f.cai;

    DROP TEMPORARY TABLE IF EXISTS tmp_cierres_madelin;
END$$

DELIMITER ;

CALL sp_habilitar_cierres_madelin_noviembre_2026();

DROP PROCEDURE IF EXISTS sp_habilitar_cierres_madelin_noviembre_2026;
