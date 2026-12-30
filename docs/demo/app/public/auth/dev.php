<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib/bootstrap.php';
security_headers();
// Local testing only. Refuses to run unless both switches are on.
if (cfg('app.env') !== 'local' || !cfg('dev_login')) { http_response_code(404); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
start_session();
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
if (!in_array($site, ['same-origin', 'none'], true)) { http_response_code(403); exit; }
$u = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ? AND active = 1', [(int)($_POST['id'] ?? 0)]);
if ($u) begin_sign_in($u);
header('Location: ' . rtrim((string)cfg('app.url'), '/') . '/');
exit;
