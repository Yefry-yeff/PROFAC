-- Reporte de vales tipo 2 (entregas agendadas) registrados durante 2026.
-- Consulta de solo lectura: no modifica ningun dato.

SET @numero := 0;

SELECT
    @numero := @numero + 1 AS `N°`,
    v.id AS `ID Vale`,
    v.numero_vale AS `N° Vale`,
    'Tipo 2 - Entrega agendada' AS `Tipo de Vale`,
    f.nombre_cliente AS `Cliente`,
    f.rtn AS `RTN`,
    f.numero_factura AS `N° Factura`,
    FORMAT(v.sub_total, 2) AS `Sub Total`,
    FORMAT(v.isv, 2) AS `ISV`,
    FORMAT(v.total, 2) AS `Total`,
    CASE
        WHEN v.estado_id = 1 THEN 'Pendiente'
        WHEN v.estado_id = 2 THEN 'Anulado'
        ELSE 'Eliminado'
    END AS `Estado`,
    v.estado_id AS `ID Estado`,
    u.name AS `Registrado Por`,
    v.created_at AS `Fecha`
FROM vale AS v
INNER JOIN factura AS f
    ON f.id = v.factura_id
INNER JOIN users AS u
    ON u.id = v.users_id
WHERE v.created_at >= '2026-01-01 00:00:00'
  AND v.created_at <  '2027-01-01 00:00:00'
  AND EXISTS (
      SELECT 1
      FROM espera_has_producto AS ehp
      WHERE ehp.vale_id = v.id
  )
ORDER BY v.created_at DESC, v.id DESC;
