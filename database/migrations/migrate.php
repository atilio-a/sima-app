<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Ejecutor único de migraciones con registro en `schema_migrations`.
 * Cada migración se aplica una sola vez; las ya aplicadas se omiten.
 *
 * Uso CLI:
 *   php database/migrations/migrate.php            Aplica las migraciones pendientes
 *   php database/migrations/migrate.php --status   Muestra el estado sin aplicar nada
 *
 * En una base existente sin `schema_migrations`, detecta qué migraciones ya están aplicadas
 * (por las tablas que crean) y las registra sin volver a ejecutarlas.
 */

$root = dirname(dirname(__DIR__));
if (file_exists($root . '/vendor/autoload.php')) {
    require_once $root . '/vendor/autoload.php';
} else {
    // Respaldo PSR-4 si todavía no se ejecutó `composer dump-autoload`
    spl_autoload_register(function ($class) use ($root) {
        if (strpos($class, 'App\\') === 0) {
            $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (file_exists($file)) {
                require $file;
            }
        }
    });
}

use App\Core\Database;
use App\Core\Env;

Env::load($root . '/.env');
$pdo = Database::getConnection();
$statusOnly = in_array('--status', $argv, true);

// ---------------------------------------------------------------------------
// Utilidades
// ---------------------------------------------------------------------------
function mig_run_sql(PDO $pdo, $sql)
{
    $statements = preg_split('/;\s*(\r?\n|$)/', $sql);
    $executed = 0;
    foreach ($statements as $stmt) {
        $lines = array_filter(explode("\n", trim($stmt)), function ($line) {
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
    return $executed;
}

function mig_table_exists($table)
{
    $row = Database::fetchOne(
        'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        array($table)
    );
    return $row && (int)$row['c'] > 0;
}

function mig_column_exists($table, $column)
{
    $row = Database::fetchOne(
        'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        array($table, $column)
    );
    return $row && (int)$row['c'] > 0;
}

function mig_index_exists($table, $indexName)
{
    $row = Database::fetchOne(
        'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
        array($table, $indexName)
    );
    return $row && (int)$row['c'] > 0;
}

// ---------------------------------------------------------------------------
// Definición de migraciones: versión => [descripción, detector "ya aplicada", ejecutor]
// ---------------------------------------------------------------------------
$migrations = array(
    '001' => array(
        'WhatsApp: columnas en pacient y tablas whatsapp_*',
        function () { return mig_table_exists('whatsapp_recordatorios'); },
        function (PDO $pdo) {
            $pacientCols = array(
                'wa_codigo_area'      => 'ADD COLUMN `wa_codigo_area` VARCHAR(4) NULL AFTER `phone`',
                'wa_numero'           => 'ADD COLUMN `wa_numero` VARCHAR(8) NULL AFTER `wa_codigo_area`',
                'telefono_whatsapp'   => 'ADD COLUMN `telefono_whatsapp` VARCHAR(15) NULL AFTER `wa_numero`',
                'acepta_whatsapp'     => 'ADD COLUMN `acepta_whatsapp` TINYINT(1) NOT NULL DEFAULT 0 AFTER `telefono_whatsapp`',
                'wa_fecha_aceptacion' => 'ADD COLUMN `wa_fecha_aceptacion` DATETIME NULL AFTER `acepta_whatsapp`',
                'wa_fecha_revocacion' => 'ADD COLUMN `wa_fecha_revocacion` DATETIME NULL AFTER `wa_fecha_aceptacion`',
            );
            foreach ($pacientCols as $col => $alterClause) {
                if (!mig_column_exists('pacient', $col)) {
                    $pdo->exec('ALTER TABLE `pacient` ' . $alterClause);
                }
            }
            if (!mig_index_exists('pacient', 'idx_pacientes_telefono_whatsapp')) {
                $pdo->exec('ALTER TABLE `pacient` ADD INDEX `idx_pacientes_telefono_whatsapp` (`telefono_whatsapp`)');
            }
            // Solo los CREATE TABLE IF NOT EXISTS (el ALTER de pacient ya se resolvió arriba)
            $sql = file_get_contents(__DIR__ . '/001_whatsapp_module_up.sql');
            $sql = preg_replace('/ALTER TABLE `pacient`.*?;\s*/s', '', $sql, 1);
            return mig_run_sql($pdo, $sql);
        },
    ),
    '002' => array(
        'ARCA: tablas arca_*',
        function () { return mig_table_exists('arca_comprobantes'); },
        function (PDO $pdo) {
            return mig_run_sql($pdo, file_get_contents(__DIR__ . '/002_arca_module_up.sql'));
        },
    ),
    '003' => array(
        'ARCA: solo estudios (arca_categorias_estudio, ajuste arca_comprobantes)',
        function () { return mig_table_exists('arca_categorias_estudio'); },
        function (PDO $pdo) {
            // Se ejecuta UNA sola vez gracias a schema_migrations
            $pdo->exec('DROP TABLE IF EXISTS `arca_emisor_profesionales`');
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `arca_categorias_estudio` (' .
                '`categoria_estudio_id` INT NOT NULL PRIMARY KEY,' .
                '`facturable` TINYINT(1) NOT NULL DEFAULT 0,' .
                '`emisor_id` INT NULL,' .
                '`descripcion_item` VARCHAR(255) NOT NULL,' .
                '`alicuota_iva_id` INT NULL,' .
                'KEY `fk_arca_cat_emisor` (`emisor_id`)' .
                ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            if (!mig_column_exists('arca_comprobantes', 'categoria_estudio_id')) {
                $pdo->exec('ALTER TABLE `arca_comprobantes` ADD COLUMN `categoria_estudio_id` INT NULL AFTER `consulta_id`');
            }
            $nullPac = Database::fetchOne('SELECT COUNT(*) AS c FROM `arca_comprobantes` WHERE `paciente_id` IS NULL');
            if (!$nullPac || (int)$nullPac['c'] === 0) {
                $pdo->exec('ALTER TABLE `arca_comprobantes` MODIFY COLUMN `paciente_id` INT NOT NULL');
            }

            // Seed inicial de arca_categorias_estudio desde category (sin pisar existentes)
            $defaultEmisor = Database::fetchOne('SELECT id FROM arca_emisores WHERE activo = 1 ORDER BY es_default DESC LIMIT 1');
            $defaultEmisorId = $defaultEmisor ? (int)$defaultEmisor['id'] : 1;
            $seeded = 0;
            foreach (Database::fetchAll('SELECT id, name FROM category ORDER BY id ASC') as $cat) {
                $catId = (int)$cat['id'];
                $catName = mb_strtolower((string)$cat['name'], 'UTF-8');
                $facturable = 1;
                $desc = 'Servicio de diagnóstico por imágenes';
                if ($catId === 7 || $catName === 'consultorio') {
                    $facturable = 0;
                    $desc = 'Consulta médica en consultorio';
                } elseif (stripos($catName, 'laboratorio') !== false) {
                    $desc = 'Servicio de análisis de laboratorio';
                }
                Database::execute(
                    'INSERT INTO arca_categorias_estudio (categoria_estudio_id, facturable, emisor_id, descripcion_item, alicuota_iva_id) ' .
                    'VALUES (?, ?, ?, ?, 3) ON DUPLICATE KEY UPDATE categoria_estudio_id = categoria_estudio_id',
                    array($catId, $facturable, $defaultEmisorId, $desc)
                );
                $seeded++;
            }
            return $seeded;
        },
    ),
    '004' => array(
        'RBAC: sys_roles, sys_permissions, sys_user_*, sys_audit_log',
        function () { return mig_table_exists('sys_roles'); },
        function (PDO $pdo) {
            return mig_run_sql($pdo, file_get_contents(__DIR__ . '/004_rbac_up.sql'));
        },
    ),
    '005' => array(
        'WhatsApp: tablas a utf8mb4',
        function () { return false; },
        function (PDO $pdo) {
            return mig_run_sql($pdo, file_get_contents(__DIR__ . '/005_whatsapp_utf8mb4_up.sql'));
        },
    ),
);

// ---------------------------------------------------------------------------
// Ejecución
// ---------------------------------------------------------------------------
try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `schema_migrations` (' .
        '`version` VARCHAR(20) NOT NULL PRIMARY KEY,' .
        '`descripcion` VARCHAR(255) NULL,' .
        '`applied_at` DATETIME NOT NULL' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $applied = array();
    foreach (Database::fetchAll('SELECT version FROM schema_migrations') as $r) {
        $applied[$r['version']] = true;
    }
    $firstRun = empty($applied);

    foreach ($migrations as $version => $m) {
        list($desc, $isPresent, $run) = $m;

        if (isset($applied[$version])) {
            echo "[$version] ya aplicada - $desc\n";
            continue;
        }

        // Base existente previa a schema_migrations: registrar sin re-ejecutar
        if ($firstRun && $isPresent()) {
            if ($statusOnly) {
                echo "[$version] detectada (se registrará como aplicada) - $desc\n";
                continue;
            }
            Database::execute('INSERT INTO schema_migrations (version, descripcion, applied_at) VALUES (?, ?, NOW())', array($version, $desc . ' (detectada)'));
            echo "[$version] detectada en la base, registrada sin re-ejecutar - $desc\n";
            continue;
        }

        if ($statusOnly) {
            echo "[$version] PENDIENTE - $desc\n";
            continue;
        }

        echo "[$version] aplicando - $desc ... ";
        $n = $run($pdo);
        Database::execute('INSERT INTO schema_migrations (version, descripcion, applied_at) VALUES (?, ?, NOW())', array($version, $desc));
        echo "OK ($n)\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "\nError aplicando migraciones: " . $e->getMessage() . "\n");
    exit(1);
}
