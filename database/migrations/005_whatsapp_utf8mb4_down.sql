-- Reversión de 005 (vuelve a utf8; puede perder caracteres de 4 bytes ya guardados)
ALTER TABLE `whatsapp_webhook_log` DROP INDEX IF EXISTS `idx_webhook_created`;
ALTER TABLE `whatsapp_config` CONVERT TO CHARACTER SET utf8;
ALTER TABLE `whatsapp_consentimientos_log` CONVERT TO CHARACTER SET utf8;
ALTER TABLE `whatsapp_recordatorios` CONVERT TO CHARACTER SET utf8;
ALTER TABLE `whatsapp_eventos` CONVERT TO CHARACTER SET utf8;
ALTER TABLE `whatsapp_webhook_log` CONVERT TO CHARACTER SET utf8;
-- DELETE FROM schema_migrations WHERE version = '005';
