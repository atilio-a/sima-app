<?php
namespace App\Core;

/**
 * Auditoría de seguridad y cambios críticos.
 */
class Audit
{
    public static function log($action, $entity = null, $entityId = null, $detail = null)
    {
        try {
            $uid = Auth::id();
            $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : null;
            Database::execute(
                'INSERT INTO sys_audit_log (user_id, accion, entidad, entidad_id, detalle, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                array(
                    $uid,
                    (string)$action,
                    $entity !== null ? (string)$entity : null,
                    $entityId !== null ? (string)$entityId : null,
                    $detail !== null ? (string)$detail : null,
                    $ip
                )
            );
        } catch (\Throwable $e) {
            // No interrumpir flujo operativo si falla log de auditoría
        }
    }
}
