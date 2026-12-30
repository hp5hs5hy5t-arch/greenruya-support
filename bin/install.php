<?php
declare(strict_types=1);
// Usage: php bin/install.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/lib/bootstrap.php';
$dir = dirname((string)cfg('db.path', ROOT . '/storage/x'));
if (cfg('db.driver', 'sqlite') === 'sqlite' && !is_dir($dir)) mkdir($dir, 0750, true);
install_schema();
seed_staff();
echo "Database ready. Staff accounts:\n";
foreach (q("SELECT email, name, role FROM users ORDER BY id") as $r) echo "  {$r['email']}  {$r['name']}  {$r['role']}\n";
