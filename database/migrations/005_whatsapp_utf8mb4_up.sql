-- ============================================================================
-- MIGRACIÓN 005: Tablas de WhatsApp a utf8mb4
-- ============================================================================
-- La conexión usa utf8mb4 pero las tablas de 001 se crearon en utf8 (3 bytes): un payload
-- de webhook o un texto con emoji fallaba en modo estricto. Los índices de estas tablas
-- (máx. VARCHAR(120)) entran en el límite de 767 bytes con utf8mb4.
-- Es idempotente: volver a convertir una tabla ya convertida no tiene efecto.

ALTER TABLE `whatsapp_config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `whatsapp_consentimientos_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `whatsapp_recordatorios` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `whatsapp_eventos` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `whatsapp_webhook_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Índice para la purga periódica del log de webhooks por antigüedad
ALTER TABLE `whatsapp_webhook_log` ADD INDEX IF NOT EXISTS `idx_webhook_created` (`created_at`);
