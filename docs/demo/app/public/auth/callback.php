<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib/bootstrap.php';
security_headers();
start_session();

function back(string $code): never
{
    header('Location: ' . rtrim((string)cfg('app.url'), '/') . '/?error=' . rawurlencode($code));
    exit;
}

$o = $_SESSION['oidc'] ?? null;
unset($_SESSION['oidc']);
if (!$o || time() - (int)$o['at'] > 600) back('expired');
if (!empty($_GET['error'])) { audit('auth.denied', null, null, ['email' => null, 'reason' => substr((string)$_GET['error'], 0, 80)]); back('denied'); }
$state = (string)($_GET['state'] ?? '');
$code = (string)($_GET['code'] ?? '');
if ($code === '' || !hash_equals($o['state'], $state)) back('state');

$tenant = (string)cfg('microsoft.tenant_id');
$ch = curl_init('https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    CURLOPT_POSTFIELDS => http_build_query([
        'client_id' => cfg('microsoft.client_id'), 'client_secret' => cfg('microsoft.client_secret'),
        'grant_type' => 'authorization_code', 'code' => $code,
        'redirect_uri' => rtrim((string)cfg('app.url'), '/') . '/auth/callback.php', 'code_verifier' => $o['verifier'],
    ]),
]);
$res = curl_exec($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$tok = is_string($res) ? json_decode($res, true) : null;
if ($http !== 200 || !is_array($tok) || empty($tok['id_token'])) {
    app_log('error', 'token exchange failed', ['http' => $http, 'err' => is_array($tok) ? ($tok['error'] ?? '') : '']);
    back('token');
}

// The id_token came straight from Microsoft over TLS in reply to our own request, so its signature is not re-checked (OIDC Core 3.1.3.7).
// Every claim that matters is checked here instead.
$parts = explode('.', $tok['id_token']);
$claims = count($parts) === 3 ? json_decode((string)base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
if (!is_array($claims)) back('token');
$ok = ($claims['aud'] ?? '') === cfg('microsoft.client_id')
    && ($claims['tid'] ?? '') === $tenant
    && ($claims['iss'] ?? '') === 'https://login.microsoftonline.com/' . $tenant . '/v2.0'
    && (int)($claims['exp'] ?? 0) > time()
    && hash_equals($o['nonce'], (string)($claims['nonce'] ?? ''));
if (!$ok) { app_log('error', 'id_token claims rejected'); back('token'); }

$email = strtolower(trim((string)($claims['email'] ?? $claims['preferred_username'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back('email');
$domain = substr($email, strrpos($email, '@') + 1);
$allowed = login_domains();
if (!in_array($domain, $allowed, true)) { audit('auth.denied', null, null, ['email' => $email, 'reason' => 'domain']); back('domain'); }

$user = user_for_email($email, trim((string)($claims['name'] ?? '')), isset($claims['oid']) ? (string)$claims['oid'] : null);
if (!$user) { audit('auth.denied', null, null, ['email' => $email, 'reason' => 'inactive_or_unknown']); back('inactive'); }

login_user($user);
header('Location: ' . rtrim((string)cfg('app.url'), '/') . '/');
exit;
