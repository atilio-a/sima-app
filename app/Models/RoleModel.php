<?php
namespace App\Models;

use App\Core\Database;

class RoleModel
{
    public static function all($onlyActive = false)
    {
        $sql = 'SELECT r.*, ' .
               '(SELECT COUNT(*) FROM sys_role_permissions rp WHERE rp.role_id = r.id) as perm_count, ' .
               '(SELECT COUNT(*) FROM sys_user_roles ur WHERE ur.role_id = r.id) as user_count ' .
               'FROM sys_roles r';
        if ($onlyActive) {
            $sql .= ' WHERE r.activo = 1';
        }
        $sql .= ' ORDER BY r.es_sistema DESC, r.nombre ASC';
        return Database::fetchAll($sql);
    }

    public static function findById($id)
    {
        return Database::fetchOne('SELECT * FROM sys_roles WHERE id = ? LIMIT 1', array((int)$id));
    }

    public static function getPermissionIds($roleId)
    {
        $rows = Database::fetchAll(
            'SELECT permission_id FROM sys_role_permissions WHERE role_id = ?',
            array((int)$roleId)
        );
        return array_map(function ($r) {
            return (int)$r['permission_id'];
        }, $rows);
    }

    /**
     * Claves de permiso de un conjunto de roles.
     */
    public static function getPermissionKeysForRoles(array $roleIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $roleIds), function ($v) {
            return $v > 0;
        })));
        if (empty($ids)) {
            return array();
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            'SELECT DISTINCT p.clave FROM sys_role_permissions rp JOIN sys_permissions p ON p.id = rp.permission_id ' .
            'WHERE rp.role_id IN (' . $ph . ')',
            $ids
        );
        return array_map(function ($r) {
            return $r['clave'];
        }, $rows);
    }

    /**
     * Claves de permiso correspondientes a un conjunto de IDs de permiso.
     */
    public static function permissionKeysByIds(array $permissionIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $permissionIds), function ($v) {
            return $v > 0;
        })));
        if (empty($ids)) {
            return array();
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll('SELECT clave FROM sys_permissions WHERE id IN (' . $ph . ')', $ids);
        return array_map(function ($r) {
            return $r['clave'];
        }, $rows);
    }

    public static function allPermissionIds()
    {
        return array_map(function ($r) {
            return (int)$r['id'];
        }, Database::fetchAll('SELECT id FROM sys_permissions'));
    }

    public static function create(array $data, array $permissionIds)
    {
        return Database::transaction(function () use ($data, $permissionIds) {
            return RoleModel::createInTx($data, $permissionIds);
        });
    }

    private static function createInTx(array $data, array $permissionIds)
    {
        $slug = self::normalizeSlug($data['slug'] !== '' ? $data['slug'] : $data['nombre']);
        $newId = Database::insert(
            'INSERT INTO sys_roles (slug, nombre, descripcion, es_sistema, activo, created_at, updated_at) VALUES (?, ?, ?, 0, ?, NOW(), NOW())',
            array(
                $slug,
                trim($data['nombre']),
                trim((string)$data['descripcion']),
                !empty($data['activo']) ? 1 : 0,
            )
        );
        self::syncPermissions($newId, $permissionIds);
        return $newId;
    }

    public static function update($id, array $data, array $permissionIds)
    {
        Database::transaction(function () use ($id, $data, $permissionIds) {
            RoleModel::updateInTx($id, $data, $permissionIds);
        });
    }

    private static function updateInTx($id, array $data, array $permissionIds)
    {
        $rid = (int)$id;
        Database::execute(
            'UPDATE sys_roles SET nombre = ?, descripcion = ?, activo = ?, updated_at = NOW() WHERE id = ?',
            array(
                trim($data['nombre']),
                trim((string)$data['descripcion']),
                !empty($data['activo']) ? 1 : 0,
                $rid,
            )
        );
        self::syncPermissions($rid, $permissionIds);
    }

    public static function syncPermissions($roleId, array $permissionIds)
    {
        $rid = (int)$roleId;
        Database::execute('DELETE FROM sys_role_permissions WHERE role_id = ?', array($rid));
        $clean = array_unique(array_filter(array_map('intval', $permissionIds), function ($v) {
            return $v > 0;
        }));
        foreach ($clean as $pid) {
            Database::execute(
                'INSERT INTO sys_role_permissions (role_id, permission_id) VALUES (?, ?)',
                array($rid, $pid)
            );
        }
    }

    public static function slugExists($slug, $excludeId = null)
    {
        $sql = 'SELECT id FROM sys_roles WHERE slug = ?';
        $params = array(self::normalizeSlug($slug));
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = (int)$excludeId;
        }
        return Database::fetchOne($sql . ' LIMIT 1', $params) !== null;
    }

    public static function normalizeSlug($text)
    {
        $slug = strtolower(trim((string)$text));
        $slug = preg_replace('/[^a-z0-9_]+/', '_', $slug);
        return trim($slug, '_');
    }
}
