<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * OBSOLETO: se mantiene por compatibilidad con instructivos anteriores.
 * Las migraciones ahora se aplican con el ejecutor único, que registra cada una en
 * `schema_migrations` y no vuelve a ejecutar las ya aplicadas:
 *   php database/migrations/migrate.php
 */
fwrite(STDOUT, "Aviso: este script es obsoleto, se delega en migrate.php\n");
require __DIR__ . '/migrate.php';
