<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

// Cabeçalhos básicos de segurança HTTP
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

date_default_timezone_set('Europe/Lisbon');

$configPath = ROOT_PATH . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="pt"><head><meta charset="utf-8"><title>Configuração em falta</title>';
    echo '<style>body{font-family:system-ui,sans-serif;max-width:640px;margin:60px auto;padding:0 20px;color:#1e293b;line-height:1.6}code{background:#f1f5f9;padding:2px 6px;border-radius:4px}</style></head><body>';
    echo '<h1>Ficheiro <code>config.php</code> não encontrado</h1>';
    echo '<p>Copie <code>config.example.php</code> para <code>config.php</code> e configure as credenciais da base de dados e do email.</p>';
    echo '<p>Consulte o <code>README.md</code> para os passos completos de instalação.</p>';
    echo '</body></html>';
    exit;
}

require_once $configPath;

if (defined('APP_DEBUG') && APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Iniciar sessão com cookies seguros
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/auth.php';
