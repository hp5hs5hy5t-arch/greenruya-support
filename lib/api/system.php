<?php
declare(strict_types=1);

// ---- Omar's control panel: numbers, settings, trash and edit-anything routes --------------------------

function admin_only(array $u): void { if ($u['role'] !== 'admin') throw new ApiError(403, 'forbidden'); }

function counts_by(string $table, string $col, string $where = '1=1'): array
{
    $o = [];
    foreach (q("SELECT $col AS k, COUNT(*) AS n FROM $table WHERE $where GROUP BY $col ORDER BY n DESC") as $r) $o[(string)($r['k'] ?? '')] = (int)$r['n'];
    return $o;
}

function months_back(int $n): array
{
    $o = []; $first = new DateTimeImmutable(gmdate('Y-m-01'));
    for ($i = $n - 1; $i >= 0; $i--) $o[$first->modify("-$i month")->format('Y-m')] = 0;
    return $o;
}

route('GET', 'admin/overview', function (array $u) {
    admin_only($u);
    finance_sync();
    $today = today_ksa();
    $req = months_back(6); $tic = months_back(6);
    foreach (q('SELECT created_at FROM requests WHERE created_at >= ?', [gmdate('Y-m-01', strtotime('-5 months'))]) as $r) { $k = substr($r['created_at'], 0, 7); if (isset($req[$k])) $req[$k]++; }
    foreach (q('SELECT created_at FROM tickets WHERE created_at >= ?', [gmdate('Y-m-01', strtotime('-5 months'))]) as $r) { $k = substr($r['created_at'], 0, 7); if (isset($tic[$k])) $tic[$k]++; }
    $failed = (int)val("SELECT COUNT(*) FROM email_log WHERE status = 'failed' AND created_at >= ?", [gmdate('Y-m-d H:i:s', strtotime('-7 days'))]);
    $overdue = (int)val("SELECT COUNT(*) FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id WHERE p.status IN ('due','confirmed') AND p.due_date < ? AND s.status = 'active'", [$today]);
    $stale = (int)val("SELECT COUNT(*) FROM requests WHERE status = 'in_review' AND created_at < ?", [gmdate('Y-m-d H:i:s', strtotime('-3 days'))]);
    $upload = 0; foreach (glob(uploads_dir() . '/*') ?: [] as $f) $upload += (int)@filesize($f);
    $dbPath = db_driver() === 'sqlite' ? (string)cfg('db.path') : '';
    return [
        'counts' => [
            'requests' => counts_by('requests', 'status'), 'tickets' => counts_by('tickets', 'status'), 'subscriptions' => counts_by('subscriptions', 'status'),
            'devices' => counts_by('devices', 'status'), 'users' => (int)val('SELECT COUNT(*) FROM users WHERE active = 1 AND deleted_at IS NULL'),
            'companies' => (int)val('SELECT COUNT(*) FROM companies WHERE active = 1'), 'trash' => trash_count(),
        ],
        'series' => ['requests' => $req, 'tickets' => $tic],
        'devices_by_type' => counts_by('devices', 'type'),
        'users_by_company' => counts_by('users', "COALESCE(NULLIF(company, ''), '—')", 'active = 1 AND deleted_at IS NULL'),
        'users_by_role' => counts_by('users', 'role', 'active = 1 AND deleted_at IS NULL'),
        'attention' => [
            'profile_changes' => (int)val("SELECT COUNT(*) FROM profile_changes WHERE status = 'pending'"), 'overdue_payments' => $overdue, 'stale_requests' => $stale,
            'urgent_tickets' => (int)val("SELECT COUNT(*) FROM tickets WHERE priority = 'urgent' AND status NOT IN ('resolved','closed')"), 'failed_emails' => $failed,
        ],
        'recent' => q('SELECT a.at, a.action, a.entity, a.entity_id, a.user_email, u.name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.action NOT IN (\'page.view\') ORDER BY a.id DESC LIMIT 10'),
        'system' => [
            'php' => PHP_VERSION, 'db' => db_driver(), 'db_size' => $dbPath && is_file($dbPath) ? (int)filesize($dbPath) : null, 'uploads_size' => $upload,
            'mail' => ['enabled' => (bool)cfg('mail.enabled'), 'transport' => (string)cfg('mail.transport', 'mail')], 'env' => (string)cfg('app.env', 'production'),
            'cron_last' => (string)val("SELECT v FROM kv WHERE k = 'cron_last'") ?: null, 'writable' => is_writable(uploads_dir()), 'fileinfo' => function_exists('finfo_open'),
            'tz' => 'Asia/Riyadh', 'time' => gmdate('c'),
        ],
    ];
});

// ---- settings --------------------------------------------------------------------------------------

function settings_payload(): array
{
    $wf = cfg('workflow', []); $cats = category_list('request');
    $chains = ['default' => workflow_steps('default')];
    foreach ($cats as $c) $chains[$c['key']] = array_values(array_filter((array)($wf[$c['key']] ?? $chains['default']), fn($s) => isset(STEP_LABELS[$s])));
    $fx = (array)cfg('fx_to_sar', []);
    $cur = array_values((array)cfg('currencies', ['SAR']));
    return [
        'approvals' => ['chains' => $chains, 'custom' => array_keys(array_filter((array)$wf, fn($v, $k) => $k !== 'default', ARRAY_FILTER_USE_BOTH)), 'roles' => array_keys(STEP_LABELS), 'admin_override' => (bool)cfg('admin_can_override_steps', false),
            'approvers' => array_map(fn($r) => array_column(q('SELECT name FROM users WHERE role = ? AND active = 1 AND deleted_at IS NULL', [$r]), 'name'), array_combine(array_keys(STEP_LABELS), array_keys(STEP_LABELS)))],
        'currencies' => ['list' => $cur, 'rates' => array_map(fn($c) => $c === 'SAR' ? 1.0 : (float)($fx[$c] ?? 1.0), array_combine($cur, $cur))],
        'mail' => ['enabled' => (bool)cfg('mail.enabled'), 'from' => (string)cfg('mail.from', ''), 'from_name' => (string)cfg('mail.from_name', 'Green Ruya Support'),
            'transport' => (string)cfg('mail.transport', 'mail'), 'smtp_host' => (string)cfg('mail.smtp.host', ''),
            'reminders' => ['d3' => (bool)cfg('reminders.d3', true), 'd1' => (bool)cfg('reminders.d1', true)],
            'reports' => ['weekly' => (bool)cfg('reports.weekly', true), 'monthly' => (bool)cfg('reports.monthly', true), 'devices' => (bool)cfg('reports.devices', true)]],
        'categories' => ['request' => category_list('request'), 'ticket' => category_list('ticket')],
        'security' => ['pin_required' => pin_required(), 'admins_without_pin' => (int)val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND deleted_at IS NULL AND pin_hash IS NULL"),
            'people_without_pin' => (int)val('SELECT COUNT(*) FROM users WHERE active = 1 AND deleted_at IS NULL AND pin_hash IS NULL')],
        'overridden' => array_keys(setting_overrides()),
    ];
}

route('GET', 'settings', function (array $u) { admin_only($u); return settings_payload(); });

route('POST', 'settings/save', function (array $u, array $in) {
    admin_only($u);
    $e = [];
    switch ((string)($in['section'] ?? '')) {
        case 'approvals':
            $wf = [];
            $valid = array_merge(['default'], request_category_keys());
            foreach ((array)($in['chains'] ?? []) as $cat => $roles) {
                if (!in_array($cat, $valid, true)) continue;
                $roles = array_values(array_unique(array_map('strval', (array)$roles)));
                if (!$roles || count($roles) > 3 || array_diff($roles, array_keys(STEP_LABELS))) { $e["chain_$cat"] = 'invalid'; continue; }
                $wf[$cat] = $roles;
            }
            if (empty($wf['default'])) $e['chain_default'] = 'required';
            fail_if($e);
            // A category with the same chain as the default needs no entry of its own.
            foreach ($wf as $k => $v) if ($k !== 'default' && $v === $wf['default']) unset($wf[$k]);
            setting_save('workflow', $wf, $u); setting_save('admin_can_override_steps', !empty($in['admin_override']), $u);
            break;
        case 'currencies':
            $list = []; $rates = [];
            foreach ((array)($in['currencies'] ?? []) as $c) {
                $code = strtoupper(trim((string)($c['code'] ?? ''))); $rate = $c['rate'] ?? null;
                if (!preg_match('/^[A-Z]{3}$/', $code) || isset($rates[$code])) { $e['currencies'] = 'invalid'; continue; }
                if ($code !== 'SAR' && (!is_numeric($rate) || (float)$rate <= 0 || (float)$rate > 100000)) { $e['rate_' . $code] = 'invalid'; continue; }
                $list[] = $code; $rates[$code] = $code === 'SAR' ? 1.0 : round((float)$rate, 6);
            }
            if (!in_array('SAR', $list, true)) $e['currencies'] = 'need_sar';
            $inUse = array_unique(array_merge(array_column(q('SELECT DISTINCT currency FROM subscriptions'), 'currency'), array_column(q('SELECT DISTINCT currency FROM subscription_payments'), 'currency')));
            foreach ($inUse as $c) if (!in_array($c, $list, true)) $e['currencies'] = 'in_use';
            fail_if($e);
            setting_save('currencies', $list, $u); setting_save('fx_to_sar', $rates, $u);
            break;
        case 'mail':
            $from = trim((string)($in['from'] ?? '')); $name = trim((string)($in['from_name'] ?? ''));
            if (!filter_var($from, FILTER_VALIDATE_EMAIL) || strlen($from) > 190) $e['from'] = 'invalid';
            if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\r\n]/', $name)) $e['from_name'] = 'invalid';
            fail_if($e);
            setting_save('mail.enabled', !empty($in['enabled']), $u); setting_save('mail.from', $from, $u); setting_save('mail.from_name', $name, $u);
            foreach (['d3', 'd1'] as $k) setting_save("reminders.$k", !empty($in['reminders'][$k]), $u);
            foreach (['weekly', 'monthly', 'devices'] as $k) setting_save("reports.$k", !empty($in['reports'][$k]), $u);
            break;
        case 'categories':
            $req = clean_categories($in['request'] ?? [], $e, 'request'); $tic = clean_categories($in['ticket'] ?? [], $e, 'ticket');
            if (!$e) {   // a category that is in use cannot disappear
                foreach (q('SELECT DISTINCT category FROM requests') as $r) if (!in_array($r['category'], array_column($req, 'key'), true)) $e['request'] = 'in_use';
                foreach (q('SELECT DISTINCT category FROM tickets') as $r) if (!in_array($r['category'], array_column($tic, 'key'), true)) $e['ticket'] = 'in_use';
            }
            fail_if($e);
            setting_save('categories.request', $req, $u); setting_save('categories.ticket', $tic, $u);
            break;
        case 'security':
            $on = !empty($in['pin_required']);
            // Turning PINs on while an administrator has none would lock everybody out of the admin screens.
            if ($on && (int)val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND deleted_at IS NULL AND pin_hash IS NULL") > 0) $e['pin_required'] = 'admin_no_pin';
            fail_if($e);
            setting_save('security.pin_required', $on, $u);
            break;
        default: throw new ApiError(422, 'validation', ['section' => 'invalid']);
    }
    audit('settings.update', 'settings', null, ['section' => $in['section']], $u);
    return ['ok' => true] + settings_payload();
});

route('POST', 'settings/reset', function (array $u, array $in) {
    admin_only($u);
    $map = ['approvals' => ['workflow', 'admin_can_override_steps'], 'currencies' => ['currencies', 'fx_to_sar'], 'categories' => ['categories.request', 'categories.ticket'],
        'security' => ['security.pin_required'],
        'mail' => ['mail.enabled', 'mail.from', 'mail.from_name', 'reminders.d3', 'reminders.d1', 'reports.weekly', 'reports.monthly', 'reports.devices']];
    $sec = (string)($in['section'] ?? '');
    if (!isset($map[$sec])) throw new ApiError(422, 'validation', ['section' => 'invalid']);
    foreach ($map[$sec] as $p) setting_reset($p);
    audit('settings.reset', 'settings', null, ['section' => $sec], $u);
    return ['ok' => true] + settings_payload();
});

// ---- sign-in PINs ---------------------------------------------------------------------------------------
route('POST', 'user/pin', function (array $u, array $in) {
    admin_only($u);
    $id = row_id($in);
    $target = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ? AND deleted_at IS NULL', [$id]);
    if (!$target) throw new ApiError(404, 'not_found');
    $e = [];
    $pin = (string)($in['pin'] ?? ''); $again = (string)($in['pin2'] ?? '');
    if (!pin_format_ok($pin)) $e['pin'] = 'invalid';
    elseif (pin_is_weak($pin)) $e['pin'] = 'weak_pin';
    elseif ($pin !== $again) $e['pin2'] = 'pin_mismatch';
    fail_if($e);
    pin_store($id, $pin, $u);
    return ['ok' => true];
});

route('POST', 'user/pin/clear', function (array $u, array $in) {
    admin_only($u);
    $id = row_id($in);
    if (!one('SELECT id FROM users WHERE id = ? AND deleted_at IS NULL', [$id])) throw new ApiError(404, 'not_found');
    if ($id === (int)$u['id']) throw new ApiError(409, 'self_clear');
    pin_store($id, null, $u);
    return ['ok' => true];
});

// ---- trash and deleting --------------------------------------------------------------------------------

route('GET', 'trash', function (array $u) { admin_only($u); return ['items' => trash_list()]; });

route('POST', 'delete', function (array $u, array $in) {
    admin_only($u);
    $kind = (string)($in['kind'] ?? '');
    return ['trash_id' => trash_item($kind, row_id($in), $u)];
});

route('POST', 'trash/restore', function (array $u, array $in) { admin_only($u); trash_restore(row_id($in), $u); return ['ok' => true]; });
route('POST', 'trash/purge', function (array $u, array $in) { admin_only($u); trash_purge(row_id($in), $u); return ['ok' => true]; });
route('POST', 'trash/empty', function (array $u) {
    admin_only($u);
    $n = 0; $kept = 0;
    foreach (q('SELECT id FROM trash') as $t) { try { trash_purge((int)$t['id'], $u); $n++; } catch (ApiError $e) { $kept++; } }
    return ['purged' => $n, 'kept' => $kept];
});

// ---- edit anything ---------------------------------------------------------------------------------------------

route('POST', 'payment/edit', function (array $u, array $in) {
    admin_only($u);
    $p = one('SELECT * FROM subscription_payments WHERE id = ?', [row_id($in)]) ?? throw new ApiError(404, 'not_found');
    $e = [];
    $pm = in_int($in, 'payment_method_id', 1, PHP_INT_MAX, $e, false);
    if ($pm && !one('SELECT id FROM payment_methods WHERE id = ?', [$pm])) $e['payment_method_id'] = 'invalid';
    $row = ['due_date' => in_date($in, 'due_date', $e, true), 'amount' => in_num($in, 'amount', 0, 100000000, $e), 'currency' => in_enum($in, 'currency', (array)cfg('currencies', ['SAR']), $e, $p['currency']),
        'status' => in_enum($in, 'status', ['due', 'confirmed', 'paid', 'cancelled'], $e, $p['status']), 'payment_method_id' => $pm,
        'reference' => in_str($in, 'reference', 1, 120, $e, false), 'invoice_no' => in_str($in, 'invoice_no', 1, 80, $e, false), 'comment' => in_str($in, 'comment', 1, 2000, $e, false)];
    if (!empty($row['reference']) && preg_match('/\d[\d \-]{11,}\d/', (string)$row['reference'])) $e['reference'] = 'no_full_numbers';
    if ($row['due_date'] && $row['due_date'] !== $p['due_date'] && one('SELECT id FROM subscription_payments WHERE subscription_id = ? AND due_date = ? AND id <> ?', [$p['subscription_id'], $row['due_date'], $p['id']])) $e['due_date'] = 'exists';
    fail_if($e);
    foreach (['payment_method_id', 'reference', 'invoice_no', 'comment'] as $k) if (!array_key_exists($k, $in)) unset($row[$k]);   // fields the form did not send stay as they are
    if ($row['status'] === 'paid' && !$p['paid_at']) { $row['paid_at'] = now(); $row['paid_by'] = $u['id']; }
    if ($row['status'] === 'confirmed' && !$p['confirmed_at']) { $row['confirmed_at'] = now(); $row['confirmed_by'] = $u['id']; }
    update('subscription_payments', (int)$p['id'], $row);
    audit('payment.edit', 'payment', (int)$p['id'], diff_fields($p, $row, array_keys($row)), $u);
    return ['ok' => true];
});

route('POST', 'payment/create', function (array $u, array $in) {
    admin_only($u);
    $sub = one('SELECT * FROM subscriptions WHERE id = ?', [row_id($in, 'subscription_id')]) ?? throw new ApiError(404, 'not_found');
    $e = [];
    $due = in_date($in, 'due_date', $e, true); $amount = in_num($in, 'amount', 0, 100000000, $e);
    if ($due && one('SELECT id FROM subscription_payments WHERE subscription_id = ? AND due_date = ?', [$sub['id'], $due])) $e['due_date'] = 'exists';
    fail_if($e);
    run('DELETE FROM payment_skips WHERE subscription_id = ? AND due_date = ?', [$sub['id'], $due]);
    $id = insert('subscription_payments', ['subscription_id' => $sub['id'], 'due_date' => $due, 'amount' => $amount ?? $sub['cost'], 'currency' => $sub['currency'], 'status' => 'due', 'created_at' => now()]);
    audit('payment.create', 'payment', $id, ['subscription' => $sub['name'], 'due' => $due], $u);
    return ['id' => $id];
});

route('POST', 'request/edit', function (array $u, array $in) {
    admin_only($u);
    $r = one('SELECT * FROM requests WHERE id = ?', [row_id($in)]) ?? throw new ApiError(404, 'not_found');
    $e = [];
    $row = ['title' => in_str($in, 'title', 3, 200, $e), 'justification' => in_str($in, 'justification', 3, 4000, $e), 'category' => in_enum($in, 'category', request_category_keys(), $e, $r['category']),
        'vendor' => in_str($in, 'vendor', 1, 160, $e, false), 'est_cost' => in_num($in, 'est_cost', 0, 100000000, $e), 'currency' => in_enum($in, 'currency', (array)cfg('currencies', ['SAR']), $e, $r['currency']),
        'billing_cycle' => in_enum($in, 'billing_cycle', BILLING_CYCLES, $e, $r['billing_cycle']), 'status' => in_enum($in, 'status', REQUEST_STATUSES, $e, $r['status']), 'updated_at' => now()];
    fail_if($e);
    if ($row['status'] !== $r['status'] && in_array($row['status'], ['approved', 'rejected', 'cancelled'], true)) $row['completed_at'] = now();
    if ($row['status'] === 'in_review') $row['completed_at'] = null;
    update('requests', (int)$r['id'], $row);
    audit('request.edit', 'request', (int)$r['id'], diff_fields($r, $row, ['title', 'category', 'vendor', 'est_cost', 'currency', 'billing_cycle', 'status']), $u);
    return ['ok' => true];
});

route('POST', 'ticket/edit', function (array $u, array $in) {
    admin_only($u);
    $t = one('SELECT * FROM tickets WHERE id = ?', [row_id($in)]) ?? throw new ApiError(404, 'not_found');
    $e = [];
    $row = ['subject' => in_str($in, 'subject', 3, 200, $e), 'description' => in_str($in, 'description', 3, 4000, $e), 'category' => in_enum($in, 'category', ticket_category_keys(), $e, $t['category']),
        'priority' => in_enum($in, 'priority', ['low', 'normal', 'high', 'urgent'], $e, $t['priority']), 'status' => in_enum($in, 'status', TICKET_STATUSES, $e, $t['status']), 'updated_at' => now()];
    fail_if($e);
    $row['closed_at'] = $row['status'] === 'closed' ? ($t['closed_at'] ?: now()) : null;
    update('tickets', (int)$t['id'], $row);
    audit('ticket.edit', 'ticket', (int)$t['id'], diff_fields($t, $row, ['subject', 'category', 'priority', 'status']), $u);
    return ['ok' => true];
});
