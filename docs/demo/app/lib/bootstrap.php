<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

$cfgFile = ROOT . '/config.php';
if (!is_file($cfgFile)) {
    http_response_code(500);
    exit('Missing config.php. Copy config.sample.php to config.php and edit it.');
}
$GLOBALS['CFG'] = require $cfgFile;

/** Settings that Omar can change in the portal. They win over config.php. Passwords and keys are never here. */
const SETTING_PATHS = ['workflow', 'fx_to_sar', 'currencies', 'admin_can_override_steps', 'mail.enabled', 'mail.from', 'mail.from_name',
    'reminders.d3', 'reminders.d1', 'reports.weekly', 'reports.monthly', 'reports.devices', 'categories.request', 'categories.ticket', 'security.pin_required'];

function setting_overrides(bool $reset = false): array
{
    static $cache = null, $busy = false;
    if ($reset) { $cache = null; return []; }
    if ($cache !== null) return $cache;
    if ($busy) return [];
    $busy = true;
    try { $cache = []; foreach (db()->query('SELECT k, v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $cache[$k] = json_decode((string)$v, true); }
    catch (Throwable $e) { $cache = []; }   // before the first install the table does not exist
    $busy = false;
    return $cache;
}

function cfg(string $path, $default = null)
{
    if (in_array($path, SETTING_PATHS, true)) {
        $ov = setting_overrides();
        if (array_key_exists($path, $ov) && $ov[$path] !== null) return $ov[$path];
    }
    $v = $GLOBALS['CFG'];
    foreach (explode('.', $path) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

require ROOT . '/lib/db.php';
require ROOT . '/lib/schema.php';
require ROOT . '/lib/http.php';
require ROOT . '/lib/audit.php';
require ROOT . '/lib/access.php';
require ROOT . '/lib/auth.php';
require ROOT . '/lib/pin.php';
require ROOT . '/lib/mail.php';
require ROOT . '/lib/notify.php';
require ROOT . '/lib/workflow.php';
require ROOT . '/lib/finance.php';
require ROOT . '/lib/files.php';
require ROOT . '/lib/companies.php';
require ROOT . '/lib/settings.php';
require ROOT . '/lib/trash.php';
require ROOT . '/lib/reports.php';

register_shutdown_function('flush_mail_queue');

function app_log(string $level, string $msg, array $ctx = []): void
{
    $dir = ROOT . '/storage/logs';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $line = date('c') . " [$level] $msg" . ($ctx ? ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE) : '') . "\n";
    @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    return (bool)cfg('app.trust_proxy') && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $hours = (int)cfg('app.session_hours', 8);
    session_name('gr_support');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => is_https(),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string)($hours * 3600));
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (isset($_SESSION['t0']) && time() - $_SESSION['t0'] > $hours * 3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['t0'] = $_SESSION['t0'] ?? time();
}

function security_headers(bool $api = false): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (is_https()) header('Strict-Transport-Security: max-age=31536000');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
        . "font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self' https://login.microsoftonline.com");
    if ($api) header('Cache-Control: no-store');
}
