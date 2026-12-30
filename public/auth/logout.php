<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib/bootstrap.php';
security_headers();
// POST only, so another site cannot sign people out with an image tag.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    start_session();
    $sent = (string)($_POST['csrf'] ?? '');
    if (hash_equals(csrf_token(), $sent)) logout_user();
}
header('Location: ' . rtrim((string)cfg('app.url'), '/') . '/');
exit;
