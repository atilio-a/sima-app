<?php
/**
 * Ejecutor de Migración 004 (RBAC)
 * Uso CLI: php database/migrations/run_migration_004.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Core\Env;
use App\Core\Database;

Env::load(__DIR__ . '/../../.env');

$sqlFile = __DIR__ . '/004_rbac_up.sql';
if (!file_exists($sqlFile)) {
    fwrite(STDERR, "Archivo SQL no encontrado: $sqlFile\n");
    exit(1);
}

$sql = file_get_contents($sqlFile);
$pdo = Database::getConnection();

// Separar sentencias por ';' al final de línea
$statements = preg_split('/;\s*(\r?\n|$)/', $sql);
$executed = 0;

try {
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        // Ignorar comentarios puros
        $lines = array_filter(explode("\n", $stmt), function ($line) {
            $t = trim($line);
            return $t !== '' && strpos($t, '--') !== 0;
        });
        $clean = trim(implode("\n", $lines));
        if ($clean === '') {
            continue;
        }
        $pdo->exec($clean);
        $executed++;
    }
    echo "Migracion 004 RBAC aplicada correctamente ($executed sentencias ejecutadas).\n";
} catch (Exception $e) {
    fwrite(STDERR, "Error aplicando migracion 004: " . $e->getMessage() . "\n");
    exit(1);
}
