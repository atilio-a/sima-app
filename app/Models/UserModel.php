<?php
namespace App\Models;

use App\Core\Database;

/**
 * Modelo de Usuarios sobre la tabla compartida `user` + `sys_user_auth` + `sys_user_roles`.
 */
class UserModel
{
    public static function findByLogin($login)
    {
        // Prioriza coincidencia exacta de username; luego email. Ante duplicados, el activo y más antiguo.
        $user = Database::fetchOne(
            'SELECT * FROM user WHERE username = ? ORDER BY is_active DESC, id ASC LIMIT 1',
            array($login)
        );
        if ($user) {
            return $user;
        }
        return Database::fetchOne(
            "SELECT * FROM user WHERE email = ? AND email <> '' ORDER BY is_active DESC, id ASC LIMIT 1",
            array($login)
        );
    }

    public static function findById($id)
    {
        return Database::fetchOne(
            'SELECT u.*, ua.last_login_at FROM user u LEFT JOIN sys_user_auth ua ON ua.user_id = u.id WHERE u.id = ? LIMIT 1',
            array((int)$id)
        );
    }

    public static function findActiveById($id)
    {
        return Database::fetchOne(
            'SELECT * FROM user WHERE id = ? AND is_active = 1 LIMIT 1',
            array((int)$id)
        );
    }

    public static function all()
    {
        $users = Database::fetchAll(
            'SELECT u.id, u.name, u.lastname, u.username, u.email, u.is_active, u.is_admin, u.modulo, u.created_at, ua.last_login_at ' .
            'FROM user u LEFT JOIN sys_user_auth ua ON ua.user_id = u.id ORDER BY u.lastname ASC, u.name ASC'
        );

        $rolesByUser = array();
        $rows = Database::fetchAll(
            'SELECT ur.user_id, r.id as role_id, r.nombre, r.slug ' .
            'FROM sys_user_roles ur JOIN sys_roles r ON r.id = ur.role_id WHERE r.activo = 1 ORDER BY r.nombre ASC'
        );
        foreach ($rows as $r) {
            $rolesByUser[(int)$r['user_id']][] = $r;
        }

        foreach ($users as &$u) {
            $uid = (int)$u['id'];
            $u['roles'] = isset($rolesByUser[$uid]) ? $rolesByUser[$uid] : array();
        }
        return $users;
    }

    public static function getRoleIds($userId)
    {
        $rows = Database::fetchAll(
            'SELECT role_id FROM sys_user_roles WHERE user_id = ?',
            array((int)$userId)
        );
        return array_map(function ($r) {
            return (int)$r['role_id'];
        }, $rows);
    }

    public static function getPermissionKeys($userId)
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT p.clave ' .
            'FROM sys_user_roles ur ' .
            'JOIN sys_roles r ON r.id = ur.role_id AND r.activo = 1 ' .
            'JOIN sys_role_permissions rp ON rp.role_id = r.id ' .
            'JOIN sys_permissions p ON p.id = rp.permission_id ' .
            'WHERE ur.user_id = ?',
            array((int)$userId)
        );
        return array_map(function ($r) {
            return $r['clave'];
        }, $rows);
    }

    public static function saveModernPasswordHash($userId, $plainPassword)
    {
        $hash = password_hash((string)$plainPassword, PASSWORD_DEFAULT);
        Database::execute(
            'INSERT INTO sys_user_auth (user_id, password_hash, updated_at) VALUES (?, ?, NOW()) ' .
            'ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), updated_at = NOW()',
            array((int)$userId, $hash)
        );
    }

    public static function ensureInitialRole($userId, $legacyIsAdmin)
    {
        $existing = self::getRoleIds($userId);
        if (!empty($existing)) {
            return;
        }
        $slug = 'auditor';
        if ((int)$legacyIsAdmin === 10) {
            $slug = 'admin';
        } elseif ((int)$legacyIsAdmin === 3) {
            $slug = 'facturacion';
        } elseif (in_array((int)$legacyIsAdmin, array(1, 2), true)) {
            $slug = 'whatsapp_op';
        }
        $role = Database::fetchOne('SELECT id FROM sys_roles WHERE slug = ? LIMIT 1', array($slug));
        if ($role) {
            Database::execute(
                'INSERT IGNORE INTO sys_user_roles (user_id, role_id, assigned_at, assigned_by) VALUES (?, ?, NOW(), NULL)',
                array((int)$userId, (int)$role['id'])
            );
        }
    }

    /**
     * Cambia solo la contraseña (hash legado + moderno), sin tocar roles ni datos.
     */
    public static function setPassword($userId, $plainPassword)
    {
        $uid = (int)$userId;
        Database::transaction(function () use ($uid, $plainPassword) {
            Database::execute('UPDATE user SET password = ? WHERE id = ?', array(sha1(md5((string)$plainPassword)), $uid));
            UserModel::saveModernPasswordHash($uid, $plainPassword);
        });
    }

    /**
     * Cantidad de usuarios activos con el rol de sistema 'admin' (activo), opcionalmente excluyendo uno.
     */
    public static function countActiveAdmins($excludeUserId = null)
    {
        $sql = 'SELECT COUNT(DISTINCT u.id) c FROM sys_user_roles ur ' .
               'JOIN sys_roles r ON r.id = ur.role_id AND r.activo = 1 ' .
               'JOIN user u ON u.id = ur.user_id AND u.is_active = 1 ' .
               "WHERE r.slug = 'admin'";
        $params = array();
        if ($excludeUserId !== null) {
            $sql .= ' AND u.id <> ?';
            $params[] = (int)$excludeUserId;
        }
        $row = Database::fetchOne($sql, $params);
        return $row ? (int)$row['c'] : 0;
    }

    public static function create(array $data, array $roleIds, $assignedBy = null)
    {
        return Database::transaction(function () use ($data, $roleIds, $assignedBy) {
            return UserModel::createInTx($data, $roleIds, $assignedBy);
        });
    }

    private static function createInTx(array $data, array $roleIds, $assignedBy)
    {
        $legacyPass = !empty($data['password']) ? sha1(md5($data['password'])) : '';
        $newId = Database::insert(
            'INSERT INTO user (name, lastname, username, email, password, is_active, is_admin, modulo, created_at) ' .
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            array(
                trim($data['name']),
                trim($data['lastname']),
                trim($data['username']),
                trim($data['email']),
                $legacyPass,
                !empty($data['is_active']) ? 1 : 0,
                isset($data['is_admin']) ? (int)$data['is_admin'] : 0,
                isset($data['modulo']) ? (int)$data['modulo'] : 1,
            )
        );

        if (!empty($data['password'])) {
            self::saveModernPasswordHash($newId, $data['password']);
        }
        self::syncRoles($newId, $roleIds, $assignedBy);
        return $newId;
    }

    public static function update($id, array $data, array $roleIds, $assignedBy = null)
    {
        Database::transaction(function () use ($id, $data, $roleIds, $assignedBy) {
            UserModel::updateInTx($id, $data, $roleIds, $assignedBy);
        });
    }

    private static function updateInTx($id, array $data, array $roleIds, $assignedBy)
    {
        $uid = (int)$id;
        Database::execute(
            'UPDATE user SET name = ?, lastname = ?, username = ?, email = ?, is_active = ?, is_admin = ?, modulo = ? WHERE id = ?',
            array(
                trim($data['name']),
                trim($data['lastname']),
                trim($data['username']),
                trim($data['email']),
                !empty($data['is_active']) ? 1 : 0,
                isset($data['is_admin']) ? (int)$data['is_admin'] : 0,
                isset($data['modulo']) ? (int)$data['modulo'] : 1,
                $uid,
            )
        );

        if (!empty($data['password'])) {
            $legacyPass = sha1(md5($data['password']));
            Database::execute('UPDATE user SET password = ? WHERE id = ?', array($legacyPass, $uid));
            self::saveModernPasswordHash($uid, $data['password']);
        }

        self::syncRoles($uid, $roleIds, $assignedBy);
    }

    public static function syncRoles($userId, array $roleIds, $assignedBy = null)
    {
        $uid = (int)$userId;
        Database::execute('DELETE FROM sys_user_roles WHERE user_id = ?', array($uid));

        $clean = array_unique(array_filter(array_map('intval', $roleIds), function ($v) {
            return $v > 0;
        }));

        foreach ($clean as $rid) {
            Database::execute(
                'INSERT INTO sys_user_roles (user_id, role_id, assigned_at, assigned_by) VALUES (?, ?, NOW(), ?)',
                array($uid, $rid, $assignedBy ? (int)$assignedBy : null)
            );
        }
    }

    public static function usernameExists($username, $excludeId = null)
    {
        $sql = 'SELECT id FROM user WHERE username = ?';
        $params = array(trim($username));
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = (int)$excludeId;
        }
        return Database::fetchOne($sql . ' LIMIT 1', $params) !== null;
    }
}
