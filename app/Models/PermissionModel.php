<?php
namespace App\Models;

use App\Core\Database;

class PermissionModel
{
    public static function allGrouped()
    {
        $rows = Database::fetchAll('SELECT * FROM sys_permissions ORDER BY modulo ASC, clave ASC');
        $grouped = array();
        foreach ($rows as $row) {
            $grouped[$row['modulo']][] = $row;
        }
        return $grouped;
    }
}
