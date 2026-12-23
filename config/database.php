<?php
/**
 * MySQLi Database Connection (Core PHP 8.2+)
 * Automatically initializes schema & seed data if the database does not exist yet.
 */
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'crockery_erp');
define('DB_PORT', (int)(getenv('DB_PORT') ?: 3306));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function getDB(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $e) {
        // If database does not exist (1049), create it and import schema + seed
        if ((int)$e->getCode() === 1049) {
            $tmp = new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
            $tmp->set_charset('utf8mb4');
            $tmp->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $tmp->select_db(DB_NAME);

            $schemaSql = file_get_contents(__DIR__ . '/../database/schema.sql');
            if ($schemaSql) {
                $tmp->multi_query($schemaSql);
                while ($tmp->more_results()) {
                    $tmp->next_result();
                }
            }
            $seedSql = file_get_contents(__DIR__ . '/../database/seed.sql');
            if ($seedSql) {
                $tmp->multi_query($seedSql);
                while ($tmp->more_results()) {
                    $tmp->next_result();
                }
            }
            $conn = $tmp;
        } else {
            throw $e;
        }
    }

    return $conn;
}
