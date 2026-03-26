<?php
// ============================================================
// config/config.php
// ============================================================

define('DB_HOST', '46.28.42.226');
define('DB_NAME', 'u760464709_24005366_bd');
define('DB_USER', 'u760464709_24005366_usr');
define('DB_PASS', '!|F>1$H1p');

define('JWT_SECRET', 'biblioteca_digital_jwt_2024_xK9mPqZ');
define('JWT_EXPIRY', 7200); // 2 horas

// Lista de correos con rol admin (separados por coma si son varios)
// Usa correos que EXISTAN en tu BD
define('ADMIN_EMAILS', 'juan@ejemplo.com');

date_default_timezone_set('America/Mexico_City');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (!headers_sent()) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json; charset=utf-8');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

// Helper global
function esAdmin(string $correo): bool {
    $admins = array_map('trim', explode(',', ADMIN_EMAILS));
    return in_array(strtolower($correo), array_map('strtolower', $admins));
}
