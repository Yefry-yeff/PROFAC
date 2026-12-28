-- Corrige exclusivamente las columnas faltantes usadas por la proyeccion.
-- Respaldar la base antes de ejecutar.
USE `profac_app`;

SELECT DATABASE() AS base_seleccionada;

SET @ddl := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'aplicacion_pagos'
          AND COLUMN_NAME = 'fecha_evento_comision'
    ),
    'SELECT 1',
    'ALTER TABLE `aplicacion_pagos` ADD COLUMN `fecha_evento_comision` DATETIME NULL AFTER `fecha_cierre_factura`'
);
PREPARE repair_stmt FROM @ddl;
EXECUTE repair_stmt;
DEALLOCATE PREPARE repair_stmt;

SET @ddl := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'aplicacion_pagos'
          AND COLUMN_NAME = 'fecha_comision_efectiva'
    ),
    'SELECT 1',
    'ALTER TABLE `aplicacion_pagos` ADD COLUMN `fecha_comision_efectiva` DATETIME NULL AFTER `fecha_evento_comision`'
);
PREPARE repair_stmt FROM @ddl;
EXECUTE repair_stmt;
DEALLOCATE PREPARE repair_stmt;

SET @ddl := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'aplicacion_pagos'
          AND COLUMN_NAME = 'origen_fecha_comision'
    ),
    'SELECT 1',
    'ALTER TABLE `aplicacion_pagos` ADD COLUMN `origen_fecha_comision` VARCHAR(50) NULL AFTER `fecha_comision_efectiva`'
);
PREPARE repair_stmt FROM @ddl;
EXECUTE repair_stmt;
DEALLOCATE PREPARE repair_stmt;

SET @ddl := IF(
    EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'aplicacion_pagos'
          AND INDEX_NAME = 'idx_ap_fecha_comision_efectiva'
    ),
    'SELECT 1',
    'ALTER TABLE `aplicacion_pagos` ADD INDEX `idx_ap_fecha_comision_efectiva` (`fecha_comision_efectiva`)'
);
PREPARE repair_stmt FROM @ddl;
EXECUTE repair_stmt;
DEALLOCATE PREPARE repair_stmt;

-- Registrar unicamente la migracion aplicada manualmente, para que Artisan
-- no intente volver a crear estas columnas en un despliegue posterior.
SET @migration_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos',
       @migration_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos'
);

-- Verificar que existen las tres columnas y el indice requeridos.
SELECT `COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'aplicacion_pagos'
  AND `COLUMN_NAME` IN (
      'fecha_evento_comision',
      'fecha_comision_efectiva',
      'origen_fecha_comision'
  )
ORDER BY FIELD(
    `COLUMN_NAME`,
    'fecha_evento_comision',
    'fecha_comision_efectiva',
    'origen_fecha_comision'
);

SELECT `INDEX_NAME`
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'aplicacion_pagos'
  AND `INDEX_NAME` = 'idx_ap_fecha_comision_efectiva';

SELECT `migration`, `batch`
FROM `migrations`
WHERE `migration` = '2026_12_02_000001_add_effective_commission_dates_to_aplicacion_pagos';
