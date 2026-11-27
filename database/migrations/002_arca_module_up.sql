-- ====================================================================
-- Migración 002: Módulo Facturación Electrónica ARCA (ex AFIP) (UP)
-- Sistema SIMA - PHP 7.x Compatible
-- ====================================================================

-- 1. Tabla de configuración clave/valor (secretos cifrados)
CREATE TABLE IF NOT EXISTS `arca_config` (
  `clave`       VARCHAR(60)  NOT NULL,
  `valor`       TEXT         NULL,
  `cifrado`     TINYINT(1)   NOT NULL DEFAULT 0,
  `updated_at`  DATETIME     NOT NULL,
  `updated_by`  INT          NULL,
  PRIMARY KEY (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 2. Emisores fiscales (permite un CUIT central o múltiples por profesional)
CREATE TABLE IF NOT EXISTS `arca_emisores` (
  `id`                  INT AUTO_INCREMENT PRIMARY KEY,
  `cuit`                CHAR(11)     NOT NULL,
  `razon_social`        VARCHAR(150) NOT NULL,
  `nombre_fantasia`     VARCHAR(150) NULL,
  `domicilio`           VARCHAR(255) NULL,
  `condicion_iva`       VARCHAR(30)  NOT NULL DEFAULT 'responsable_inscripto', -- 'responsable_inscripto', 'monotributo', 'exento'
  `ingresos_brutos`     VARCHAR(30)  NULL,
  `inicio_actividades`  DATE         NULL,
  `logo_path`           VARCHAR(255) NULL,
  `ambiente`            VARCHAR(20)  NOT NULL DEFAULT 'homologacion', -- 'homologacion', 'produccion'
  `es_default`          TINYINT(1)   NOT NULL DEFAULT 0,
  `activo`              TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`          DATETIME     NOT NULL,
  `updated_at`          DATETIME     NOT NULL,
  UNIQUE KEY `uq_emisor_cuit` (`cuit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 3. Relación opcional profesional <-> emisor
CREATE TABLE IF NOT EXISTS `arca_emisor_profesionales` (
  `emisor_id`       INT NOT NULL,
  `profesional_id`  INT NOT NULL,
  PRIMARY KEY (`emisor_id`, `profesional_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 4. Certificados digitales por emisor y ambiente (clave privada cifrada)
CREATE TABLE IF NOT EXISTS `arca_certificados` (
  `id`                INT AUTO_INCREMENT PRIMARY KEY,
  `emisor_id`         INT          NOT NULL,
  `ambiente`          VARCHAR(20)  NOT NULL DEFAULT 'homologacion',
  `csr_pem`           TEXT         NULL,
  `clave_privada_enc` TEXT         NOT NULL,
  `certificado_pem`   TEXT         NULL,
  `titular`           VARCHAR(255) NULL,
  `emisor_nombre`     VARCHAR(255) NULL,
  `vence_el`          DATE         NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  UNIQUE KEY `uq_cert` (`emisor_id`, `ambiente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 5. Puntos de venta sincronizados desde ARCA
CREATE TABLE IF NOT EXISTS `arca_puntos_venta` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `emisor_id`    INT          NOT NULL,
  `numero`       INT          NOT NULL,
  `descripcion`  VARCHAR(100) NULL,
  `tipo_emision` VARCHAR(50)  NULL DEFAULT 'Webservice',
  `bloqueado`    TINYINT(1)   NOT NULL DEFAULT 0,
  `es_default`   TINYINT(1)   NOT NULL DEFAULT 0,
  `activo`       TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY `uq_pv` (`emisor_id`, `numero`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 6. Cache de Ticket de Acceso (WSAA)
CREATE TABLE IF NOT EXISTS `arca_ta` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `emisor_id`   INT          NOT NULL,
  `ambiente`    VARCHAR(20)  NOT NULL DEFAULT 'homologacion',
  `servicio`    VARCHAR(20)  NOT NULL DEFAULT 'wsfe',
  `token_enc`   TEXT         NOT NULL,
  `sign_enc`    TEXT         NOT NULL,
  `generado_el` DATETIME     NOT NULL,
  `vence_el`    DATETIME     NOT NULL,
  UNIQUE KEY `uq_ta` (`emisor_id`, `ambiente`, `servicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 7. Parámetros sincronizados desde ARCA
CREATE TABLE IF NOT EXISTS `arca_parametros` (
  `tipo`            VARCHAR(30)  NOT NULL, -- 'cbte', 'doc', 'iva', 'concepto', 'moneda', 'cond_iva_receptor'
  `codigo`          VARCHAR(10)  NOT NULL,
  `descripcion`     VARCHAR(150) NOT NULL,
  `vigente_desde`   DATE         NULL,
  `vigente_hasta`   DATE         NULL,
  `sincronizado_at` DATETIME     NOT NULL,
  PRIMARY KEY (`tipo`, `codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 8. Comprobantes electrónicos (Facturas, Notas de Crédito, Notas de Débito)
CREATE TABLE IF NOT EXISTS `arca_comprobantes` (
  `id`                 BIGINT AUTO_INCREMENT PRIMARY KEY,
  `consulta_id`        INT           NOT NULL,
  `paciente_id`        INT           NULL,
  `emisor_id`          INT           NOT NULL,
  `ambiente`           VARCHAR(20)   NOT NULL DEFAULT 'homologacion',
  `punto_venta`        INT           NOT NULL,
  `tipo_cbte`          INT           NOT NULL, -- 1=Fac A, 6=Fac B, 11=Fac C, 3=NC A, 8=NC B, 13=NC C
  `letra`              CHAR(1)       NOT NULL DEFAULT 'B',
  `numero`             INT           NULL,
  `concepto`           TINYINT       NOT NULL DEFAULT 2, -- 1=Prod, 2=Serv, 3=Ambos
  `fecha_cbte`         DATE          NOT NULL,
  `fch_serv_desde`     DATE          NULL,
  `fch_serv_hasta`     DATE          NULL,
  `fch_vto_pago`       DATE          NULL,
  `receptor_doc_tipo`  INT           NOT NULL DEFAULT 96, -- 80=CUIT, 96=DNI, 99=Sin identificar
  `receptor_doc_nro`   VARCHAR(20)   NOT NULL DEFAULT '0',
  `receptor_nombre`    VARCHAR(150)  NULL,
  `receptor_cond_iva`  INT           NULL, -- Código ARCA condición IVA
  `receptor_domicilio` VARCHAR(255)  NULL,
  `receptor_email`     VARCHAR(150)  NULL,
  `moneda`             CHAR(3)       NOT NULL DEFAULT 'PES',
  `cotizacion`         DECIMAL(12,6) NOT NULL DEFAULT 1.000000,
  `imp_neto`           DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `imp_no_gravado`     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `imp_exento`         DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `imp_iva`            DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `imp_tributos`       DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `imp_total`          DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `medio_pago`         VARCHAR(40)   NULL,
  `estado`             VARCHAR(20)   NOT NULL DEFAULT 'pendiente', -- 'pendiente','en_proceso','autorizada','rechazada','error'
  `cae`                VARCHAR(14)   NULL,
  `cae_vto`            DATE          NULL,
  `observaciones`      TEXT          NULL,
  `error_codigo`       VARCHAR(40)   NULL,
  `error_motivo`       VARCHAR(255)  NULL,
  `request_json`       MEDIUMTEXT    NULL,
  `response_json`      MEDIUMTEXT    NULL,
  `cbte_asociado_id`   BIGINT        NULL, -- Para notas de crédito / débito
  `anulado`            TINYINT(1)    NOT NULL DEFAULT 0,
  `anulado_por_id`     BIGINT        NULL,
  `motivo_anulacion`   VARCHAR(255)  NULL,
  `pdf_path`           VARCHAR(255)  NULL,
  `intentos`           TINYINT       NOT NULL DEFAULT 0,
  `proximo_reintento`  DATETIME      NULL,
  `locked_at`          DATETIME      NULL,
  `creado_por`         INT           NULL,
  `created_at`         DATETIME      NOT NULL,
  `updated_at`         DATETIME      NOT NULL,
  UNIQUE KEY `uq_numeracion` (`emisor_id`, `ambiente`, `punto_venta`, `tipo_cbte`, `numero`),
  INDEX `idx_consulta` (`consulta_id`),
  INDEX `idx_estado` (`estado`),
  INDEX `idx_fecha` (`fecha_cbte`),
  INDEX `idx_paciente` (`paciente_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 9. Ítems del comprobante
CREATE TABLE IF NOT EXISTS `arca_comprobante_items` (
  `id`              BIGINT AUTO_INCREMENT PRIMARY KEY,
  `comprobante_id`  BIGINT        NOT NULL,
  `descripcion`     VARCHAR(255)  NOT NULL,
  `cantidad`        DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `precio_unitario` DECIMAL(14,4) NOT NULL,
  `alicuota_iva_id` INT           NULL, -- Código ARCA: 3=0%, 4=10.5%, 5=21%, etc.
  `importe_neto`    DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `importe_iva`     DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `importe_total`   DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  INDEX `idx_cbte_item` (`comprobante_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 10. Envíos multicanal (Email y WhatsApp)
CREATE TABLE IF NOT EXISTS `arca_envios` (
  `id`                BIGINT AUTO_INCREMENT PRIMARY KEY,
  `comprobante_id`    BIGINT       NOT NULL,
  `canal`             VARCHAR(20)  NOT NULL, -- 'email', 'whatsapp'
  `destino`           VARCHAR(150) NOT NULL,
  `estado`            VARCHAR(20)  NOT NULL DEFAULT 'pendiente', -- 'pendiente','en_proceso','enviado','entregado','leido','fallido'
  `intentos`          TINYINT      NOT NULL DEFAULT 0,
  `proximo_reintento` DATETIME     NULL,
  `wa_message_id`     VARCHAR(120) NULL,
  `error_codigo`      VARCHAR(40)  NULL,
  `error_motivo`      VARCHAR(255) NULL,
  `error_detalle`     TEXT         NULL,
  `fecha_envio`       DATETIME     NULL,
  `origen`            VARCHAR(20)  NOT NULL DEFAULT 'automatico', -- 'automatico', 'manual'
  `enviado_por`       INT          NULL,
  `locked_at`         DATETIME     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  INDEX `idx_envio_comprobante` (`comprobante_id`),
  INDEX `idx_envio_estado` (`estado`),
  INDEX `idx_envio_wa` (`wa_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 11. Línea de tiempo de eventos por comprobante
CREATE TABLE IF NOT EXISTS `arca_eventos` (
  `id`              BIGINT AUTO_INCREMENT PRIMARY KEY,
  `comprobante_id`  BIGINT       NOT NULL,
  `envio_id`        BIGINT       NULL,
  `evento`          VARCHAR(40)  NOT NULL, -- 'creado','autorizado','rechazado','error','reintento','pdf','enviado','entregado','leido','fallido','anulado'
  `detalle`         TEXT         NULL,
  `usuario_id`      INT          NULL,
  `created_at`      DATETIME     NOT NULL,
  INDEX `idx_evento_cbte` (`comprobante_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- 12. Log de llamadas a web services (sin token ni sign, con retención)
CREATE TABLE IF NOT EXISTS `arca_log_ws` (
  `id`          BIGINT AUTO_INCREMENT PRIMARY KEY,
  `emisor_id`   INT          NULL,
  `servicio`    VARCHAR(20)  NOT NULL, -- 'wsaa', 'wsfe'
  `metodo`      VARCHAR(60)  NOT NULL,
  `ok`          TINYINT(1)   NOT NULL,
  `duracion_ms` INT          NULL,
  `detalle`     MEDIUMTEXT   NULL,
  `created_at`  DATETIME     NOT NULL,
  INDEX `idx_log_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
