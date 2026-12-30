<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib/bootstrap.php';
require ROOT . '/lib/api/router.php';
foreach (['core', 'requests', 'tickets', 'people', 'admin', 'finance', 'files', 'reports', 'companies', 'profile', 'system'] as $m) require ROOT . "/lib/api/$m.php";
dispatch();
