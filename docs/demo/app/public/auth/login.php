<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib/bootstrap.php';
security_headers();
start_session();

$tenant = (string)cfg('microsoft.tenant_id');
$client = (string)cfg('microsoft.client_id');
if ($tenant === '' || str_starts_with($tenant, 'YOUR-') || $client === '' || str_starts_with($client, 'YOUR-')) {
    http_response_code(503);
    exit('Microsoft sign-in is not configured yet.');
}

$b64 = fn(string $b) => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
$verifier = $b64(random_bytes(48));
$_SESSION['oidc'] = ['state' => $b64(random_bytes(24)), 'nonce' => $b64(random_bytes(24)), 'verifier' => $verifier, 'at' => time()];

$url = 'https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/authorize?' . http_build_query([
    'client_id' => $client,
    'response_type' => 'code',
    'redirect_uri' => rtrim((string)cfg('app.url'), '/') . '/auth/callback.php',
    'response_mode' => 'query',
    'scope' => 'openid profile email',
    'state' => $_SESSION['oidc']['state'],
    'nonce' => $_SESSION['oidc']['nonce'],
    'code_challenge' => $b64(hash('sha256', $verifier, true)),
    'code_challenge_method' => 'S256',
    'prompt' => 'select_account',
], '', '&', PHP_QUERY_RFC3986);
header('Location: ' . $url);
exit;
