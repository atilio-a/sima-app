-- ============================================================================
-- MIGRACIÓN 003: Ajustes Facturación ARCA - Solo estudios y solo pacientes
-- ============================================================================

-- 1. Eliminar tabla arca_emisor_profesionales si existe
DROP TABLE IF EXISTS arca_emisor_profesionales;

-- 2. Crear tabla arca_categorias_estudio
CREATE TABLE IF NOT EXISTS arca_categorias_estudio (
  categoria_estudio_id  INT          NOT NULL PRIMARY KEY,   -- id de la categoría en el sistema (category.id)
  facturable            TINYINT(1)   NOT NULL DEFAULT 0,
  emisor_id             INT          NULL,
  descripcion_item      VARCHAR(255) NOT NULL,
  alicuota_iva_id       INT          NULL,                   -- código ARCA (3 = 0% Exento)
  KEY fk_arca_cat_emisor (emisor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Modificar tabla arca_comprobantes
-- Agregar categoria_estudio_id si no existe
SET @dbname = DATABASE();
SET @tablename = "arca_comprobantes";
SET @columnname = "categoria_estudio_id";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  "SELECT 1",
  "ALTER TABLE arca_comprobantes ADD COLUMN categoria_estudio_id INT NULL AFTER consulta_id"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Asegurar que paciente_id sea NOT NULL
ALTER TABLE arca_comprobantes MODIFY COLUMN paciente_id INT NOT NULL;
