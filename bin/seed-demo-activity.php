<?php
declare(strict_types=1);
// Adds sample requests, approvals and a ticket so the demo screens are not empty. Local demo only.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/lib/bootstrap.php';
if (cfg('app.env') !== 'local') { fwrite(STDERR, "Demo data is only for app.env = local.\n"); exit(1); }
if ((int)val('SELECT COUNT(*) FROM requests') > 0) { echo "Demo activity already there.\n"; exit(0); }
$u = fn(string $email) => one('SELECT ' . USER_COLS . ' FROM users WHERE email = ?', [$email]);
$layla = $u('layla@greenruya.com'); $khalid = $u('khalid@greenruya.com'); $omar = $u('omar@ovapac.com'); $farah = $u('farah@greenruya.com');

$r1 = create_request($layla, ['kind' => 'subscription', 'category' => 'software', 'title' => 'Adobe Acrobat Pro', 'vendor' => 'Adobe', 'est_cost' => 650, 'currency' => 'SAR', 'billing_cycle' => 'annual', 'urgency' => 'normal', 'justification' => 'Needed to sign and edit contracts for the brand team.']);
$r2 = create_request($khalid, ['kind' => 'purchase', 'category' => 'laptop', 'title' => 'MacBook Air for design', 'vendor' => 'Apple', 'est_cost' => 5200, 'currency' => 'SAR', 'urgency' => 'high', 'quantity' => 1, 'justification' => 'The current laptop is four years old and cannot run the design tools.']);
create_request($layla, ['kind' => 'subscription', 'category' => 'cloud', 'title' => 'Notion Team plan', 'vendor' => 'Notion', 'est_cost' => 480, 'currency' => 'SAR', 'billing_cycle' => 'monthly', 'urgency' => 'low', 'justification' => 'Shared workspace for the marketing planning.']);
decide_request($omar, $r1, ['decision' => 'approve']); decide_request($farah, $r1, ['decision' => 'approve']);
decide_request($omar, $r2, ['decision' => 'approve']);

$t = insert('tickets', ['requester_id' => $layla['id'], 'subject' => 'Outlook closes when opening attachments', 'category' => 'email', 'priority' => 'high', 'status' => 'open',
    'description' => 'Outlook closes when I open attachments in the shared mailbox.', 'created_at' => now(), 'updated_at' => now()]);
update('tickets', $t, ['ref' => sprintf('TCK-%s-%04d', gmdate('Y'), $t)]);
echo "Demo activity ready.\n";
