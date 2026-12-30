<?php
declare(strict_types=1);

route('GET', 'users', function (array $u) {
    require_perm('users.manage');
    $locked = array_keys((array)cfg('staff', []));
    $items = q('SELECT ' . USER_COLS . ' FROM users WHERE deleted_at IS NULL ORDER BY active DESC, name');
    $pins = array_column(q('SELECT id, pin_hash, pin_locked_until FROM users'), null, 'id');
    foreach ($items as &$i) {
        $i['role_locked'] = in_array(strtolower($i['email']), array_map('strtolower', $locked), true);
        $i['pin_state'] = pin_state($pins[$i['id']] ?? []);   // none, set or locked. The hash itself never leaves the server.
    }
    return ['items' => $items];
});

route('POST', 'user/save', function (array $u, array $in) {
    require_perm('users.manage');
    $id = row_id($in);
    $before = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ?', [$id]);
    if (!$before) throw new ApiError(404, 'not_found');
    $e = [];
    $locked = in_array(strtolower($before['email']), array_map('strtolower', array_keys((array)cfg('staff', []))), true);
    $row = [
        'name' => in_str($in, 'name', 2, 160, $e),
        'role' => $locked ? $before['role'] : in_enum($in, 'role', ROLES, $e),
        'active' => !empty($in['active']) ? 1 : 0,
        'company' => in_enum($in, 'company', company_names(), $e, null),
        'department' => in_str($in, 'department', 1, 120, $e, false),
        'job_title' => in_str($in, 'job_title', 1, 120, $e, false),
        'employee_no' => in_str($in, 'employee_no', 1, 40, $e, false),
        'phone' => in_str($in, 'phone', 3, 40, $e, false),
        'location' => in_str($in, 'location', 1, 120, $e, false),
        'm365_license' => in_str($in, 'm365_license', 1, 120, $e, false),
    ];
    if ($locked && $row['role'] !== (string)($in['role'] ?? $row['role'])) $e['role'] = 'staff_locked';
    if ((int)$u['id'] === $id && !$row['active']) $e['active'] = 'self_deactivate';
    if ($before['role'] === 'admin' && ($row['role'] !== 'admin' || !$row['active'])
        && (int)val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [$id]) === 0) $e['role'] = 'last_admin';
    fail_if($e);
    update('users', $id, $row);
    audit('user.update', 'user', $id, diff_fields($before, $row, array_keys($row)), $u);
    return ['ok' => true];
});

route('POST', 'user/create', function (array $u, array $in) {
    require_perm('users.manage');
    $e = [];
    $email = strtolower((string)in_str($in, 'email', 5, 190, $e));
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $e['email'] = 'invalid';
    $domain = substr($email, (int)strrpos($email, '@') + 1);
    $allowed = login_domains();
    if ($email && $allowed && !in_array($domain, $allowed, true)) $e['email'] = 'domain';
    if ($email && one('SELECT id FROM users WHERE email = ?', [$email])) $e['email'] = 'exists';
    $name = in_str($in, 'name', 2, 160, $e);
    $role = in_enum($in, 'role', ROLES, $e, 'employee');
    $company = in_enum($in, 'company', company_names(), $e, null);
    fail_if($e);
    $id = insert('users', ['email' => $email, 'name' => $name, 'role' => $role, 'company' => $company, 'active' => 1, 'created_at' => now()]);
    audit('user.create', 'user', $id, ['email' => $email, 'role' => $role, 'company' => $company], $u);
    return ['id' => $id];
});

/** Page views and clicks that the browser reports. Only a fixed list of screens is accepted. */
const TRACK_SCREENS = ['home', 'follow', 'request', 'new', 'tickets', 'ticket', 'profile', 'people', 'person', 'devices', 'subscriptions', 'payment_methods',
    'users', 'activity', 'finance', 'reports', 'notifications'];
route('POST', 'track', function (array $u, array $in) {
    $screen = (string)($in['screen'] ?? '');
    if (!in_array($screen, TRACK_SCREENS, true)) return ['ok' => false];
    $vp = preg_match('/^\d{2,5}x\d{2,5}$/', (string)($in['viewport'] ?? '')) ? $in['viewport'] : null;
    // One row per screen per minute is enough. This avoids filling the table when someone refreshes.
    $recent = val("SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND action = 'page.view' AND entity = ? AND at > ?", [$u['id'], $screen, gmdate('Y-m-d H:i:s', time() - 60)]);
    if (!(int)$recent) audit('page.view', $screen, null, ['viewport' => $vp], $u);
    return ['ok' => true];
});

function activity_filter(array $q): array
{
    $where = []; $p = [];
    if (!empty($q['user']) && ctype_digit((string)$q['user'])) { $where[] = 'user_id = ?'; $p[] = (int)$q['user']; }
    $ev = (string)($q['event'] ?? '');
    $map = ['signin' => ['auth.'], 'views' => ['page.view'], 'payments' => ['payment.', 'subscription.', 'payment_method.'], 'requests' => ['request.'], 'changes' => ['user.', 'device.']];
    if (isset($map[$ev])) {
        $or = [];
        foreach ($map[$ev] as $pre) { $or[] = 'action LIKE ?'; $p[] = $pre . '%'; }
        $where[] = '(' . implode(' OR ', $or) . ')';
    }
    if (!empty($q['action']) && is_string($q['action'])) { $where[] = 'action LIKE ?'; $p[] = str_replace(['%', '_'], '', $q['action']) . '%'; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(user_email LIKE ? ESCAPE '\\' OR detail LIKE ? ESCAPE '\\' OR action LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like);
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $p];
}

route('GET', 'audit', function (array $u, array $q) {
    require_perm('audit.view');
    [$w, $p] = activity_filter($q);
    [$limit, $offset] = page_limit($q, 100, 300);
    $items = q('SELECT id, at, user_id, user_email, action, entity, entity_id, detail, ip, user_agent FROM audit_log' . $w . " ORDER BY id DESC LIMIT $limit OFFSET $offset", $p);
    $total = (int)val('SELECT COUNT(*) FROM audit_log' . $w, $p);
    $glance = [];
    $uid = !empty($q['user']) && ctype_digit((string)$q['user']) ? (int)$q['user'] : 0;
    if ($uid) {
        $glance = [
            'logins' => (int)val("SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND action = 'auth.login'", [$uid]),
            'views' => (int)val("SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND action = 'page.view'", [$uid]),
            'actions' => (int)val("SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND action NOT LIKE 'page.%' AND action NOT LIKE 'auth.%'", [$uid]),
            'last_seen' => val('SELECT MAX(at) FROM audit_log WHERE user_id = ?', [$uid]),
            'last_ip' => val("SELECT ip FROM audit_log WHERE user_id = ? AND action = 'auth.login' ORDER BY id DESC LIMIT 1", [$uid]),
            'last_device' => val("SELECT user_agent FROM audit_log WHERE user_id = ? AND action = 'auth.login' ORDER BY id DESC LIMIT 1", [$uid]),
        ];
    }
    $counts = q('SELECT action, COUNT(*) AS n FROM audit_log' . $w . ' GROUP BY action ORDER BY n DESC LIMIT 12', $p);
    return ['items' => $items, 'total' => $total, 'glance' => $glance, 'counts' => $counts, 'users' => q('SELECT id, name, email FROM users WHERE deleted_at IS NULL ORDER BY name')];
});

/** CSV download of the same filter. Cells that start with = + - @ get a leading quote so Excel does not run them. */
route('GET', 'audit/export', function (array $u, array $q) {
    require_perm('audit.view');
    [$w, $p] = activity_filter($q);
    $rows = q('SELECT at, user_email, action, entity, entity_id, detail, ip, user_agent FROM audit_log' . $w . ' ORDER BY id DESC LIMIT 20000', $p);
    audit('audit.export', null, null, ['rows' => count($rows)], $u);
    $safe = fn($v) => ($v !== null && $v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : (string)$v;
    $out = [['time_riyadh', 'user', 'action', 'entity', 'entity_id', 'detail', 'ip', 'device']];
    foreach ($rows as $r) {
        $t = (new DateTimeImmutable($r['at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d H:i:s');
        $out[] = [$t, $safe($r['user_email']), $safe($r['action']), $safe($r['entity']), $r['entity_id'], $safe($r['detail']), $safe($r['ip']), $safe($r['user_agent'])];
    }
    return ['__csv' => $out, 'filename' => 'activity-' . gmdate('Ymd-His') . '.csv'];
});
