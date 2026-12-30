<?php
declare(strict_types=1);
/**
 * Run once a day at 08:00 Asia/Riyadh:
 *   php bin/cron.php
 * - reminds Finance 3 days before each payment, and 1 day before asks to confirm
 * - sends the weekly report on Sunday and the monthly report on the 1st
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/lib/bootstrap.php';
$r = cron_run();
flush_mail_queue();
echo json_encode($r), "\n";
