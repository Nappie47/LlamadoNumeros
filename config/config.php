<?php
/**
 * Configuración general y utilidades del Sistema de Llamado de Turnos - CESFAM Chépica.
 * 100% compatible con PHP 5.6+.
 */

date_default_timezone_set('America/Santiago');

if (!defined('APP_NAME')) {
    define('APP_NAME', 'Sistema de Llamado de Turnos');
}
if (!defined('APP_ESTABLECIMIENTO')) {
    define('APP_ESTABLECIMIENTO', 'CESFAM Chépica');
}
if (!defined('APP_SUBTITULO')) {
    define('APP_SUBTITULO', 'Centro de Salud Familiar · Ilustre Municipalidad de Chépica');
}

// Parámetros de conexión MySQL/MariaDB (sobreescribibles por variables de entorno)
if (!defined('DB_HOST')) {
    $envHost = getenv('TURNOS_DB_HOST');
    define('DB_HOST', ($envHost !== false && $envHost !== '') ? $envHost : '127.0.0.1');
}
if (!defined('DB_PORT')) {
    $envPort = getenv('TURNOS_DB_PORT');
    define('DB_PORT', ($envPort !== false && $envPort !== '') ? $envPort : '3306');
}
if (!defined('DB_NAME')) {
    $envName = getenv('TURNOS_DB_NAME');
    define('DB_NAME', ($envName !== false && $envName !== '') ? $envName : 'llamado_turnos_cesfam');
}
if (!defined('DB_USER')) {
    $envUser = getenv('TURNOS_DB_USER');
    define('DB_USER', ($envUser !== false && $envUser !== '') ? $envUser : 'root');
}
if (!defined('DB_PASS')) {
    $envPass = getenv('TURNOS_DB_PASS');
    define('DB_PASS', $envPass !== false ? $envPass : '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

/**
 * Escape seguro para salida HTML.
 */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Obtiene un valor de un arreglo asociativo con valor por defecto.
 */
function arr_get($arr, $key, $default = '')
{
    return (is_array($arr) && isset($arr[$key])) ? $arr[$key] : $default;
}

/**
 * Lee datos de una petición POST aceptando tanto JSON como form-urlencoded.
 */
function read_request_data()
{
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower((string) $_SERVER['CONTENT_TYPE']) : '';
    $raw = file_get_contents('php://input');

    if ($raw !== false && trim($raw) !== '') {
        if (strpos($contentType, 'application/json') !== false || substr(ltrim($raw), 0, 1) === '{') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }

    if (is_array($_POST)) {
        return $_POST;
    }

    return array();
}

/**
 * Envía una respuesta JSON con cabeceras anti-caché y termina la ejecución.
 */
function json_response($payload, $statusCode = 200)
{
    if (!headers_sent()) {
        http_response_code((int) $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        $json = '{"ok":false,"error":"Error al codificar respuesta JSON."}';
    }
    echo $json;
    exit;
}

/**
 * Longitud segura de cadenas UTF-8 con fallback sin mbstring.
 */
function str_len_utf8($text)
{
    $s = (string) $text;
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return strlen($s);
}

/**
 * Subcadena segura UTF-8 con fallback sin mbstring.
 */
function str_sub_utf8($text, $start, $length)
{
    $s = (string) $text;
    if (function_exists('mb_substr')) {
        return mb_substr($s, $start, $length, 'UTF-8');
    }
    return substr($s, $start, $length);
}
