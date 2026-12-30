<?php
declare(strict_types=1);
// Demo only. Builds the sample database the first time the demo opens in a browser.
require_once dirname(__DIR__) . '/lib/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$flag = ROOT . '/storage/.demo-ready';
if (is_file($flag)) { echo 'ready'; exit; }
foreach (['', '/uploads', '/trash', '/logs', '/sessions'] as $d) if (!is_dir(ROOT . '/storage' . $d)) mkdir(ROOT . '/storage' . $d, 0777, true);
ob_start();
try {
    require ROOT . '/bin/install.php';
    require ROOT . '/bin/seed-demo.php';
    require ROOT . '/bin/seed-demo-activity.php';
} catch (Throwable $e) { ob_end_clean(); http_response_code(500); echo 'init failed: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine(); exit; }
ob_end_clean();
file_put_contents($flag, gmdate('c'));
echo 'ok';
