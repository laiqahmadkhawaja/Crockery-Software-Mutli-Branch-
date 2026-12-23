<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Production error logging (do not display errors on screen in production)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    mkdir($logDir, 0775, true);
}
ini_set('error_log', $logDir . '/php_errors.log');

define('APP_NAME', 'Crockery, Steel & Electric ERP');
define('BASE_URL', '/Crokery');
define('CURRENCY_SYMBOL', 'Rs.');
