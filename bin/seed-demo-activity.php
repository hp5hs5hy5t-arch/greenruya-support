<?php
declare(strict_types=1);
// Adds sample requests, approvals and a ticket so the demo screens are not empty. Local demo only.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/lib/bootstrap.php';
if (cfg('app.env') !== 'local') { fwrite(STDERR, "Demo data is only for app.env = local.\n"); exit(1); }
if ((int)val('SELECT COUNT(*) FROM requests') > 0) { echo "Demo activity already there.\n"; exit(0); }
$u = fn(string $email) => one('SELECT ' . USER_COLS . ' FROM users WHERE email = ?', [$email]);
$layla = $u('layla@greenruya.com'); $khalid = $u('khalid@greenruya.com'); $omar = $u('omar@ovapac.com'); $farah = $u('farah@greenruya.com'); $ahmed = $u('a.abdallah@greenruya.com');
$visa = (int)val("SELECT id FROM payment_methods WHERE label = 'Company Visa'");

$r1 = create_request($layla, ['kind' => 'subscription', 'category' => 'software', 'title' => 'Adobe Acrobat Pro', 'vendor' => 'Adobe', 'est_cost' => 650, 'currency' => 'SAR', 'billing_cycle' => 'annual', 'urgency' => 'normal', 'justification' => 'Needed to sign and edit contracts for the brand team.']);
$r2 = create_request($khalid, ['kind' => 'purchase', 'category' => 'laptop', 'title' => 'MacBook Air for design', 'vendor' => 'Apple', 'est_cost' => 5200, 'currency' => 'SAR', 'urgency' => 'high', 'quantity' => 1, 'justification' => 'The current laptop is four years old and cannot run the design tools.']);
create_request($layla, ['kind' => 'subscription', 'category' => 'cloud', 'title' => 'Notion Team plan', 'vendor' => 'Notion', 'est_cost' => 480, 'currency' => 'SAR', 'billing_cycle' => 'monthly', 'urgency' => 'low', 'justification' => 'Shared workspace for the marketing planning.']);
decide_request($omar, $r1, ['decision' => 'approve']); decide_request($farah, $r1, ['decision' => 'approve']);
decide_request($ahmed, $r1, ['decision' => 'approve', 'payment_method_id' => $visa, 'payment_date' => days_from(today_ksa(), 3), 'period_start' => days_from(today_ksa(), 3), 'period_end' => days_from(today_ksa(), 368), 'approved_cost' => 650]);
decide_request($omar, $r2, ['decision' => 'approve']);
$r4 = create_request($khalid, ['kind' => 'purchase', 'category' => 'peripheral', 'title' => 'Standing desk converter', 'vendor' => 'IKEA', 'est_cost' => 1900, 'currency' => 'SAR', 'urgency' => 'low', 'quantity' => 1, 'justification' => 'Back pain from long hours at the current desk. Needs a height-adjustable setup.']);
decide_request($omar, $r4, ['decision' => 'reject', 'comment' => 'Please attach the medical note from HR first, then send it again.']);

$t = insert('tickets', ['requester_id' => $layla['id'], 'subject' => 'Outlook closes when opening attachments', 'category' => 'email', 'priority' => 'high', 'status' => 'open',
    'description' => 'Outlook closes when I open attachments in the shared mailbox.', 'created_at' => now(), 'updated_at' => now()]);
update('tickets', $t, ['ref' => sprintf('TCK-%s-%04d', gmdate('Y'), $t)]);
$t2 = insert('tickets', ['requester_id' => $khalid['id'], 'subject' => 'VPN keeps disconnecting at the Jeddah site', 'category' => 'network', 'priority' => 'normal', 'status' => 'resolved',
    'description' => 'The VPN drops every ten minutes when I work from the site office.', 'created_at' => now(), 'updated_at' => now()]);
update('tickets', $t2, ['ref' => sprintf('TCK-%s-%04d', gmdate('Y'), $t2)]);
insert('ticket_comments', ['ticket_id' => $t2, 'user_id' => $omar['id'], 'body' => 'We changed the VPN profile to use the other gateway. Please try again and tell us if it drops.', 'created_at' => now()]);
insert('ticket_comments', ['ticket_id' => $t2, 'user_id' => $khalid['id'], 'body' => 'Working well since this morning, thank you.', 'created_at' => now()]);
echo "Demo activity ready.\n";
