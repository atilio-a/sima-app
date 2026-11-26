-- ============================================================================
-- Migración 004 (DOWN): Reversión de tablas RBAC del nuevo sistema
-- ============================================================================
DROP TABLE IF EXISTS `sys_audit_log`;
DROP TABLE IF EXISTS `sys_user_auth`;
DROP TABLE IF EXISTS `sys_user_roles`;
DROP TABLE IF EXISTS `sys_role_permissions`;
DROP TABLE IF EXISTS `sys_permissions`;
DROP TABLE IF EXISTS `sys_roles`;
