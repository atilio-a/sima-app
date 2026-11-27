-- ====================================================================
-- Migración 001: Módulo WhatsApp Cloud API (UP)
-- Sistema SIMA
-- ====================================================================

-- 1. Agregar campos de WhatsApp a tabla pacient
ALTER TABLE `pacient`
  ADD COLUMN `wa_codigo_area`       VARCHAR(4)   NULL AFTER `phone`,
  ADD COLUMN `wa_numero`            VARCHAR(8)   NULL AFTER `wa_codigo_area`,
  ADD COLUMN `telefono_whatsapp`    VARCHAR(15)  NULL AFTER `wa_numero`,
  ADD COLUMN `acepta_whatsapp`      TINYINT(1)   NOT NULL DEFAULT 0 AFTER `telefono_whatsapp`,
  ADD COLUMN `wa_fecha_aceptacion`  DATETIME     NULL AFTER `acepta_whatsapp`,
  ADD COLUMN `wa_fecha_revocacion`  DATETIME     NULL AFTER `wa_fecha_aceptacion`,
  ADD INDEX `idx_pacientes_telefono_whatsapp` (`telefono_whatsapp`);

-- 2. Tabla de configuración clave/valor
CREATE TABLE IF NOT EXISTS `whatsapp_config` (
  `clave`        VARCHAR(60)  NOT NULL,
  `valor`        TEXT         NULL,
  `cifrado`      TINYINT(1)   NOT NULL DEFAULT 0,
  `updated_at`   DATETIME     NOT NULL,
  `updated_by`   INT          NULL,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 3. Tabla de auditoría de consentimientos
CREATE TABLE IF NOT EXISTS `whatsapp_consentimientos_log` (
  `id`           BIGINT AUTO_INCREMENT PRIMARY KEY,
  `paciente_id`  INT          NOT NULL,
  `accion`       VARCHAR(20)  NOT NULL, -- 'acepto', 'revoco'
  `telefono`     VARCHAR(15)  NULL,
  `origen`       VARCHAR(30)  NOT NULL, -- 'admision', 'edicion', 'whatsapp_baja'
  `usuario_id`   INT          NULL,
  `created_at`   DATETIME     NOT NULL,
  INDEX `idx_consent_paciente` (`paciente_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 4. Tabla principal de recordatorios
CREATE TABLE IF NOT EXISTS `whatsapp_recordatorios` (
  `id`                 BIGINT AUTO_INCREMENT PRIMARY KEY,
  `turno_id`           INT          NOT NULL,
  `paciente_id`        INT          NOT NULL,
  `tipo`               VARCHAR(10)  NOT NULL, -- '24h', 'manana'
  `estado`             VARCHAR(20)  NOT NULL DEFAULT 'pendiente', -- 'pendiente','en_proceso','enviado','entregado','leido','fallido','cancelado','omitido'
  `telefono_destino`   VARCHAR(15)  NULL,
  `plantilla`          VARCHAR(100) NULL,
  `variables_json`     TEXT         NULL,
  `fecha_programada`   DATETIME     NOT NULL,
  `fecha_envio`        DATETIME     NULL,
  `intentos`           TINYINT      NOT NULL DEFAULT 0,
  `proximo_reintento`  DATETIME     NULL,
  `wa_message_id`      VARCHAR(120) NULL,
  `error_codigo`       VARCHAR(30)  NULL,
  `error_motivo`       VARCHAR(255) NULL,
  `error_detalle`      TEXT         NULL,
  `origen_envio`       VARCHAR(20)  NULL, -- 'automatico', 'manual'
  `enviado_por`        INT          NULL,
  `locked_at`          DATETIME     NULL,
  `created_at`         DATETIME     NOT NULL,
  `updated_at`         DATETIME     NOT NULL,
  UNIQUE KEY `uq_turno_tipo` (`turno_id`, `tipo`),
  INDEX `idx_estado_programada` (`estado`, `fecha_programada`),
  INDEX `idx_programada` (`fecha_programada`),
  INDEX `idx_wa_message_id` (`wa_message_id`),
  INDEX `idx_paciente_id` (`paciente_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 5. Línea de tiempo de eventos por recordatorio
CREATE TABLE IF NOT EXISTS `whatsapp_eventos` (
  `id`               BIGINT AUTO_INCREMENT PRIMARY KEY,
  `recordatorio_id`  BIGINT       NOT NULL,
  `evento`           VARCHAR(30)  NOT NULL, -- 'creado','enviado','entregado','leido','fallido','reintento','cancelado','omitido'
  `detalle`          TEXT         NULL,
  `usuario_id`       INT          NULL,
  `created_at`       DATETIME     NOT NULL,
  INDEX `idx_recordatorio_id` (`recordatorio_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 6. Log crudo del webhook
CREATE TABLE IF NOT EXISTS `whatsapp_webhook_log` (
  `id`          BIGINT AUTO_INCREMENT PRIMARY KEY,
  `payload`     MEDIUMTEXT   NOT NULL,
  `firma_ok`    TINYINT(1)   NOT NULL,
  `created_at`  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
