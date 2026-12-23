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

$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
$detectedBase = ($docRoot !== '' && str_starts_with($appRoot, $docRoot))
    ? rtrim(substr($appRoot, strlen($docRoot)), '/')
    : '';

define('APP_NAME', 'Crockery, Steel & Electric ERP');
define('BASE_URL', getenv('BASE_URL') !== false ? getenv('BASE_URL') : $detectedBase);
define('CURRENCY_SYMBOL', 'Rs.');
