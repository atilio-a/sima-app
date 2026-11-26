-- ============================================================================
-- Migración 004: Sistema RBAC (Roles, Permisos y Auth moderna compatible)
-- Base de datos compartida con SIMA legado - PHP 7.4+ / MySQL 5.7+ / MariaDB
-- NO altera ni elimina columnas usadas por el SIMA legado en tabla `user`.
-- ============================================================================

-- 1. Tabla de roles del nuevo sistema
CREATE TABLE IF NOT EXISTS `sys_roles` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `slug`        VARCHAR(50)  NOT NULL,
  `nombre`      VARCHAR(100) NOT NULL,
  `descripcion` VARCHAR(255) NULL,
  `es_sistema`  TINYINT(1)   NOT NULL DEFAULT 0,
  `activo`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  DATETIME     NOT NULL,
  `updated_at`  DATETIME     NOT NULL,
  UNIQUE KEY `uq_sys_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Catálogo de permisos granulares
CREATE TABLE IF NOT EXISTS `sys_permissions` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `clave`       VARCHAR(80)  NOT NULL,
  `modulo`      VARCHAR(40)  NOT NULL,
  `descripcion` VARCHAR(255) NOT NULL,
  UNIQUE KEY `uq_sys_permissions_clave` (`clave`),
  INDEX `idx_sys_perm_modulo` (`modulo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Relación Rol <-> Permiso
CREATE TABLE IF NOT EXISTS `sys_role_permissions` (
  `role_id`       INT NOT NULL,
  `permission_id` INT NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Relación Usuario <-> Rol (referencia a user.id)
CREATE TABLE IF NOT EXISTS `sys_user_roles` (
  `user_id`     INT      NOT NULL,
  `role_id`     INT      NOT NULL,
  `assigned_at` DATETIME NOT NULL,
  `assigned_by` INT      NULL,
  PRIMARY KEY (`user_id`, `role_id`),
  INDEX `idx_sys_ur_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Autenticación moderna (bcrypt/argon2) sin pisar user.password del SIMA legado
CREATE TABLE IF NOT EXISTS `sys_user_auth` (
  `user_id`       INT          NOT NULL PRIMARY KEY,
  `password_hash` VARCHAR(255) NOT NULL,
  `last_login_at` DATETIME     NULL,
  `updated_at`    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Auditoría básica de seguridad y acciones administrativas
CREATE TABLE IF NOT EXISTS `sys_audit_log` (
  `id`          BIGINT AUTO_INCREMENT PRIMARY KEY,
  `user_id`     INT          NULL,
  `accion`      VARCHAR(80)  NOT NULL,
  `entidad`     VARCHAR(60)  NULL,
  `entidad_id`  VARCHAR(40)  NULL,
  `detalle`     TEXT         NULL,
  `ip`          VARCHAR(45)  NULL,
  `created_at`  DATETIME     NOT NULL,
  INDEX `idx_sys_audit_user` (`user_id`),
  INDEX `idx_sys_audit_fecha` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed inicial de Roles
-- ============================================================================
INSERT IGNORE INTO `sys_roles` (`slug`, `nombre`, `descripcion`, `es_sistema`, `activo`, `created_at`, `updated_at`) VALUES
('admin',        'Administrador',    'Acceso completo al sistema, seguridad, WhatsApp y ARCA', 1, 1, NOW(), NOW()),
('facturacion',  'Facturación ARCA', 'Consulta de atenciones, emisión, descarga y reenvío de comprobantes', 1, 1, NOW(), NOW()),
('whatsapp_op',  'Operador WhatsApp','Gestión y envío manual de recordatorios por WhatsApp', 1, 1, NOW(), NOW()),
('auditor',      'Solo Consulta',    'Visualización de reportes y comprobantes sin emitir ni configurar', 1, 1, NOW(), NOW());

-- ============================================================================
-- Seed inicial de Permisos
-- ============================================================================
INSERT IGNORE INTO `sys_permissions` (`clave`, `modulo`, `descripcion`) VALUES
('dashboard.view',    'general',   'Ver panel principal'),
('users.view',        'seguridad', 'Ver listado de usuarios'),
('users.manage',      'seguridad', 'Crear, editar y activar/desactivar usuarios'),
('roles.view',        'seguridad', 'Ver roles y matriz de permisos'),
('roles.manage',      'seguridad', 'Crear, editar roles y asignar permisos'),
('whatsapp.view',     'whatsapp',  'Ver recordatorios, consentimientos y trazabilidad'),
('whatsapp.send',     'whatsapp',  'Enviar recordatorios individuales, por lote y regenerar cola'),
('whatsapp.config',   'whatsapp',  'Configurar credenciales Meta Cloud API y parámetros de WhatsApp'),
('arca.view',         'arca',      'Ver atenciones facturables y listado de comprobantes'),
('arca.emit',         'arca',      'Emitir facturas electrónicas ante ARCA'),
('arca.void',         'arca',      'Anular comprobantes mediante Nota de Crédito'),
('arca.send',         'arca',      'Descargar PDF, exportar CSV y reenviar comprobantes por Email/WhatsApp'),
('arca.config',       'arca',      'Configurar emisores, certificados digitales, puntos de venta y parámetros ARCA');

-- ============================================================================
-- Asignación de permisos por defecto a cada rol
-- ============================================================================
-- Admin: todos los permisos
INSERT IGNORE INTO `sys_role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `sys_roles` r CROSS JOIN `sys_permissions` p WHERE r.slug = 'admin';

-- Facturación ARCA
INSERT IGNORE INTO `sys_role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `sys_roles` r JOIN `sys_permissions` p
WHERE r.slug = 'facturacion'
  AND p.clave IN ('dashboard.view', 'arca.view', 'arca.emit', 'arca.void', 'arca.send');

-- Operador WhatsApp
INSERT IGNORE INTO `sys_role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `sys_roles` r JOIN `sys_permissions` p
WHERE r.slug = 'whatsapp_op'
  AND p.clave IN ('dashboard.view', 'whatsapp.view', 'whatsapp.send');

-- Solo Consulta
INSERT IGNORE INTO `sys_role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `sys_roles` r JOIN `sys_permissions` p
WHERE r.slug = 'auditor'
  AND p.clave IN ('dashboard.view', 'whatsapp.view', 'arca.view');

-- ============================================================================
-- Migración automática inicial de usuarios existentes desde `user.is_admin`
-- ============================================================================
-- is_admin = 10 -> admin
INSERT IGNORE INTO `sys_user_roles` (`user_id`, `role_id`, `assigned_at`, `assigned_by`)
SELECT u.id, r.id, NOW(), NULL
FROM `user` u
JOIN `sys_roles` r ON r.slug = 'admin'
WHERE u.is_admin = 10;

-- is_admin = 3 -> facturacion
INSERT IGNORE INTO `sys_user_roles` (`user_id`, `role_id`, `assigned_at`, `assigned_by`)
SELECT u.id, r.id, NOW(), NULL
FROM `user` u
JOIN `sys_roles` r ON r.slug = 'facturacion'
WHERE u.is_admin = 3;

-- is_admin IN (1, 2) -> whatsapp_op
INSERT IGNORE INTO `sys_user_roles` (`user_id`, `role_id`, `assigned_at`, `assigned_by`)
SELECT u.id, r.id, NOW(), NULL
FROM `user` u
JOIN `sys_roles` r ON r.slug = 'whatsapp_op'
WHERE u.is_admin IN (1, 2);

-- is_admin IN (0, 4) -> auditor
INSERT IGNORE INTO `sys_user_roles` (`user_id`, `role_id`, `assigned_at`, `assigned_by`)
SELECT u.id, r.id, NOW(), NULL
FROM `user` u
JOIN `sys_roles` r ON r.slug = 'auditor'
WHERE u.is_admin IN (0, 4);
