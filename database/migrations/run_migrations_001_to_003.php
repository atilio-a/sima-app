<?php
/**
 * Ejecutor idempotente de Migraciones 001 (WhatsApp), 002 (ARCA) y 003 (ARCA solo estudios).
 * Pensado para instalaciones nuevas donde el SIMA legado aún no creó estas tablas.
 * Uso CLI: php database/migrations/run_migrations_001_to_003.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Core\Database;
use App\Core\Env;

Env::load(__DIR__ . '/../../.env');
$pdo = Database::getConnection();

function runSqlStatements(PDO $pdo, $sql)
{
    $statements = preg_split('/;\s*(\r?\n|$)/', $sql);
    $executed = 0;
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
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
    return $executed;
}

function columnExists($table, $column)
{
    $row = Database::fetchOne(
        'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        array($table, $column)
    );
    return $row && (int)$row['c'] > 0;
}

function indexExists($table, $indexName)
{
    $row = Database::fetchOne(
        'SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
        array($table, $indexName)
    );
    return $row && (int)$row['c'] > 0;
}

try {
    // 1. Migración 001: columnas en pacient + tablas whatsapp_*
    $pacientCols = array(
        'wa_codigo_area'      => 'ADD COLUMN `wa_codigo_area` VARCHAR(4) NULL AFTER `phone`',
        'wa_numero'           => 'ADD COLUMN `wa_numero` VARCHAR(8) NULL AFTER `wa_codigo_area`',
        'telefono_whatsapp'   => 'ADD COLUMN `telefono_whatsapp` VARCHAR(15) NULL AFTER `wa_numero`',
        'acepta_whatsapp'     => 'ADD COLUMN `acepta_whatsapp` TINYINT(1) NOT NULL DEFAULT 0 AFTER `telefono_whatsapp`',
        'wa_fecha_aceptacion' => 'ADD COLUMN `wa_fecha_aceptacion` DATETIME NULL AFTER `acepta_whatsapp`',
        'wa_fecha_revocacion' => 'ADD COLUMN `wa_fecha_revocacion` DATETIME NULL AFTER `wa_fecha_aceptacion`',
    );
    foreach ($pacientCols as $col => $alterClause) {
        if (!columnExists('pacient', $col)) {
            $pdo->exec('ALTER TABLE `pacient` ' . $alterClause);
        }
    }
    if (!indexExists('pacient', 'idx_pacientes_telefono_whatsapp')) {
        $pdo->exec('ALTER TABLE `pacient` ADD INDEX `idx_pacientes_telefono_whatsapp` (`telefono_whatsapp`)');
    }

    // Ejecutar solo los CREATE TABLE IF NOT EXISTS de 001
    $sql001 = file_get_contents(__DIR__ . '/001_whatsapp_module_up.sql');
    $sql001Tables = preg_replace('/ALTER TABLE `pacient`.*?;\s*/s', '', $sql001, 1);
    $n1 = runSqlStatements($pdo, $sql001Tables);
    echo "Migracion 001 (WhatsApp) aplicada ($n1 sentencias).\n";

    // 2. Migración 002: tablas arca_*
    $sql002 = file_get_contents(__DIR__ . '/002_arca_module_up.sql');
    $n2 = runSqlStatements($pdo, $sql002);
    echo "Migracion 002 (ARCA) aplicada ($n2 sentencias).\n";

    // 3. Migración 003: arca_categorias_estudio + ajuste arca_comprobantes (en PHP/PDO para evitar unbuffered PREPARE)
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
    if (!columnExists('arca_comprobantes', 'categoria_estudio_id')) {
        $pdo->exec('ALTER TABLE `arca_comprobantes` ADD COLUMN `categoria_estudio_id` INT NULL AFTER `consulta_id`');
    }
    $nullPac = Database::fetchOne('SELECT COUNT(*) AS c FROM `arca_comprobantes` WHERE `paciente_id` IS NULL');
    if (!$nullPac || (int)$nullPac['c'] === 0) {
        $pdo->exec('ALTER TABLE `arca_comprobantes` MODIFY COLUMN `paciente_id` INT NOT NULL');
    }
    echo "Migracion 003 (ARCA solo estudios) aplicada.\n";

    // Seed inicial de arca_categorias_estudio desde category (sin pisar existentes)
    $defaultEmisor = Database::fetchOne('SELECT id FROM arca_emisores WHERE activo = 1 ORDER BY es_default DESC LIMIT 1');
    $defaultEmisorId = $defaultEmisor ? (int)$defaultEmisor['id'] : 1;

    $cats = Database::fetchAll('SELECT id, name FROM category ORDER BY id ASC');
    $seeded = 0;
    foreach ($cats as $cat) {
        $catId = (int)$cat['id'];
        $catName = function_exists('mb_strtolower') ? mb_strtolower($cat['name'], 'UTF-8') : strtolower($cat['name']);
        $facturable = 1;
        $desc = 'Servicio de diagnóstico por imágenes';
        $aliIva = 3;

        if ($catId === 7 || $catName === 'consultorio') {
            $facturable = 0;
            $desc = 'Consulta médica en consultorio';
        } elseif (stripos($catName, 'laboratorio') !== false) {
            $facturable = 1;
            $desc = 'Servicio de análisis de laboratorio';
        }

        Database::execute(
            'INSERT INTO arca_categorias_estudio (categoria_estudio_id, facturable, emisor_id, descripcion_item, alicuota_iva_id) ' .
            'VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE categoria_estudio_id = categoria_estudio_id',
            array($catId, $facturable, $defaultEmisorId, $desc, $aliIva)
        );
        $seeded++;
    }
    echo "Categorias sincronizadas en arca_categorias_estudio ($seeded registros).\n";
} catch (Exception $e) {
    fwrite(STDERR, 'Error aplicando migraciones 001-003: ' . $e->getMessage() . "\n");
    exit(1);
}
