<?php
declare(strict_types=1);

function employee_sections(array $viewer, array $target): array
{
    $out = [];
    $isSelf = (int)$viewer['id'] === (int)$target['id'];
    $uid = (int)$target['id'];
    if ($isSelf || can('devices.view', $viewer)) {
        $out['devices'] = q('SELECT id, type, make_model, serial, asset_tag, status, os, purchase_date, warranty_end FROM devices WHERE user_id = ? ORDER BY id DESC', [$uid]);
    }
    if ($isSelf || can('subs.view', $viewer)) {
        $out['subscriptions'] = q('SELECT s.id, s.name, s.vendor, s.plan, s.cost, s.currency, s.billing_cycle, s.start_date, s.renewal_date, s.status, s.confirmed_at,
                pm.label AS payment_label FROM subscriptions s LEFT JOIN payment_methods pm ON pm.id = s.payment_method_id WHERE s.user_id = ? OR s.id IN (SELECT subscription_id FROM subscription_users WHERE user_id = ?) ORDER BY s.id DESC', [$uid, $uid]);
    }
    if ($isSelf || can('requests.view_all', $viewer)) {
        $out['requests'] = q('SELECT id, ref, kind, title, status, created_at FROM requests WHERE requester_id = ? ORDER BY id DESC LIMIT 30', [$uid]);
    }
    if ($isSelf || can('tickets.view_all', $viewer)) {
        $out['tickets'] = q('SELECT id, ref, subject, status, priority, created_at FROM tickets WHERE requester_id = ? ORDER BY id DESC LIMIT 30', [$uid]);
    }
    return $out;
}

route('GET', 'profile', function (array $u) {
    $row = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ?', [$u['id']]);
    return ['user' => $row + ['avatar' => user_avatar((int)$row['id'])]] + employee_sections($u, $row);
});

route('GET', 'employees', function (array $u, array $q) {
    require_perm('employees.view');
    $where = ['u.active = 1']; $p = [];
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(u.name LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\' OR u.department LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like);
    }
    $cols = 'u.id, u.name, u.email, u.role, u.company, u.department, u.job_title';
    if (can('devices.view', $u)) $cols .= ', (SELECT COUNT(*) FROM devices d WHERE d.user_id = u.id) AS device_count';
    if (can('subs.view', $u)) $cols .= ", (SELECT COUNT(*) FROM subscriptions s WHERE s.user_id = u.id AND s.status = 'active') AS sub_count";
    [$limit, $offset] = page_limit($q, 200, 500);
    return ['items' => q("SELECT $cols FROM users u WHERE " . implode(' AND ', $where) . " ORDER BY u.name LIMIT $limit OFFSET $offset", $p)];
});

route('GET', 'employee', function (array $u, array $q) {
    $id = row_id($q);
    if ($id !== (int)$u['id']) require_perm('employees.view');
    $row = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ?', [$id]);
    if (!$row) throw new ApiError(404, 'not_found');
    return ['user' => $row + ['avatar' => user_avatar((int)$row['id'])]] + employee_sections($u, $row);
});

// ---- devices ---------------------------------------------------------------

const DEVICE_TYPES = ['laptop', 'desktop', 'mobile', 'tablet', 'monitor', 'peripheral', 'other'];
const DEVICE_STATUSES = ['ordered', 'assigned', 'in_stock', 'repair', 'retired'];

route('GET', 'devices', function (array $u, array $q) {
    require_perm('devices.view');
    $where = []; $p = [];
    if (!empty($q['status']) && in_array($q['status'], DEVICE_STATUSES, true)) { $where[] = 'd.status = ?'; $p[] = $q['status']; }
    if (!empty($q['type']) && in_array($q['type'], DEVICE_TYPES, true)) { $where[] = 'd.type = ?'; $p[] = $q['type']; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(d.make_model LIKE ? ESCAPE '\\' OR d.serial LIKE ? ESCAPE '\\' OR d.asset_tag LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like, $like);
    }
    [$limit, $offset] = page_limit($q, 200, 500);
    $items = q("SELECT d.*, u.name AS user_name, (SELECT COUNT(*) FROM files f WHERE f.kind = 'device' AND f.ref_id = d.id) AS photo_count FROM devices d LEFT JOIN users u ON u.id = d.user_id" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY d.id DESC LIMIT $limit OFFSET $offset", $p);
    $users = can('devices.manage', $u) ? q('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name') : [];
    return ['items' => $items, 'users' => $users];
});

route('POST', 'device/save', function (array $u, array $in) {
    require_perm('devices.manage');
    $e = [];
    $id = !empty($in['id']) ? row_id($in) : null;
    $userId = in_int($in, 'user_id', 1, PHP_INT_MAX, $e, false);
    if ($userId && !one('SELECT id FROM users WHERE id = ? AND active = 1', [$userId])) $e['user_id'] = 'invalid';
    $row = [
        'user_id' => $userId,
        'type' => in_enum($in, 'type', DEVICE_TYPES, $e),
        'make_model' => in_str($in, 'make_model', 2, 160, $e),
        'serial' => in_str($in, 'serial', 2, 120, $e, false),
        'asset_tag' => in_str($in, 'asset_tag', 1, 60, $e, false),
        'status' => in_enum($in, 'status', DEVICE_STATUSES, $e),
        'os' => in_str($in, 'os', 1, 80, $e, false),
        'purchase_date' => in_date($in, 'purchase_date', $e),
        'warranty_end' => in_date($in, 'warranty_end', $e),
        'accessories' => in_str($in, 'accessories', 1, 1000, $e, false),
        'notes' => in_str($in, 'notes', 1, 2000, $e, false),
        'updated_at' => now(),
    ];
    if ($row['status'] === 'assigned' && !$userId) $e['user_id'] = 'required';
    fail_if($e);
    if ($id) {
        $before = one('SELECT * FROM devices WHERE id = ?', [$id]);
        if (!$before) throw new ApiError(404, 'not_found');
        update('devices', $id, $row);
        audit('device.update', 'device', $id, diff_fields($before, $row, array_keys($row)), $u);
        if ($userId && (int)$before['user_id'] !== $userId) {
            notify([$userId], 'device.assigned', "A device was assigned to you: {$row['make_model']}", "تم تسليمك جهازًا: {$row['make_model']}", '/profile', (int)$u['id']);
        }
    } else {
        $row['created_at'] = now();
        $id = insert('devices', $row);
        audit('device.create', 'device', $id, ['make_model' => $row['make_model'], 'user_id' => $userId], $u);
    }
    return ['id' => $id];
});

// ---- subscriptions and payment methods ------------------------------------

const SUB_STATUSES = ['active', 'paused', 'cancelled'];

route('GET', 'subscriptions', function (array $u, array $q) {
    require_perm('subs.view');
    $where = []; $p = [];
    if (!empty($q['status']) && in_array($q['status'], SUB_STATUSES, true)) { $where[] = 's.status = ?'; $p[] = $q['status']; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(s.name LIKE ? ESCAPE '\\' OR s.vendor LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like);
    }
    [$limit, $offset] = page_limit($q, 200, 500);
    $items = q('SELECT s.*, u.name AS user_name, pm.label AS payment_label FROM subscriptions s LEFT JOIN users u ON u.id = s.user_id
                LEFT JOIN payment_methods pm ON pm.id = s.payment_method_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY s.id DESC LIMIT $limit OFFSET $offset", $p);
    $manage = can('subs.manage', $u);
    $assigned = [];
    foreach (q('SELECT su.subscription_id, su.user_id FROM subscription_users su') as $r) $assigned[$r['subscription_id']][] = (int)$r['user_id'];
    $cmap = sub_company_map();
    foreach ($items as &$it) $it['companies'] = sub_companies($it, $cmap);
    unset($it);
    return [
        'items' => $items,
        'assigned' => (object)$assigned,
        'logos' => logo_map(),
        'can_method' => can('subs.method', $u),
        'methods' => q('SELECT id, label FROM payment_methods WHERE active = 1 ORDER BY label'),
        'users' => $manage ? q('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name') : [],
        'companies' => company_names(),
        'payment_methods' => $manage ? q('SELECT id, label, kind FROM payment_methods WHERE active = 1 ORDER BY label') : [],
    ];
});

route('POST', 'subscription/save', function (array $u, array $in) {
    require_perm('subs.manage');
    $e = [];
    $id = !empty($in['id']) ? row_id($in) : null;
    $userId = in_int($in, 'user_id', 1, PHP_INT_MAX, $e, false);   // empty = shared company account
    if ($userId && !one('SELECT id FROM users WHERE id = ? AND active = 1', [$userId])) $e['user_id'] = 'invalid';
    $pmId = in_int($in, 'payment_method_id', 1, PHP_INT_MAX, $e, false);
    if ($pmId && !one('SELECT id FROM payment_methods WHERE id = ?', [$pmId])) $e['payment_method_id'] = 'invalid';
    // Companies that use it. Shared subscriptions (Canva for OVA and Noor Path) are split equally between them.
    $cos = []; $names = company_names();
    $given = isset($in['companies']) ? (array)$in['companies'] : (isset($in['company']) ? [$in['company']] : ['General']);
    foreach ($given as $c) { if (is_string($c) && in_array($c, $names, true)) $cos[$c] = true; else $e['companies'] = 'invalid'; }
    $cos = array_keys($cos);
    if (!$cos) $e['companies'] = 'required';
    $row = [
        'user_id' => $userId,
        'company' => $cos[0] ?? 'General',
        'seat_email' => in_str($in, 'seat_email', 3, 190, $e, false),
        'auto_renew' => !empty($in['auto_renew']) ? 1 : 0,
        'name' => in_str($in, 'name', 2, 160, $e),
        'vendor' => in_str($in, 'vendor', 2, 160, $e, false),
        'plan' => in_str($in, 'plan', 1, 120, $e, false),
        'seats' => in_int($in, 'seats', 1, 100000, $e, false),
        'unit_price' => in_num($in, 'unit_price', 0, 100000000, $e),
        'cost' => in_num($in, 'cost', 0, 100000000, $e),
        'currency' => in_enum($in, 'currency', (array)cfg('currencies', ['SAR']), $e, 'SAR'),
        'billing_cycle' => in_enum($in, 'billing_cycle', BILLING_CYCLES, $e),
        'payment_method_id' => $pmId,
        'start_date' => in_date($in, 'start_date', $e),
        'renewal_date' => in_date($in, 'renewal_date', $e),
        'status' => in_enum($in, 'status', SUB_STATUSES, $e),
        'notes' => in_str($in, 'notes', 1, 2000, $e, false),
        'updated_at' => now(),
    ];
    // Licences bought in bulk: the invoice is seats x price per seat, paid once.
    if ($row['seats'] && $row['unit_price'] !== null) $row['cost'] = round($row['seats'] * $row['unit_price'], 2);
    $assigned = [];
    foreach ((array)($in['assigned'] ?? []) as $a) if (is_int($a) || ctype_digit((string)$a)) $assigned[(int)$a] = true;
    $assigned = array_keys($assigned);
    if ($assigned) {
        $ok = (int)val('SELECT COUNT(*) FROM users WHERE active = 1 AND id IN (' . implode(',', array_map('intval', $assigned)) . ')');
        if ($ok !== count($assigned)) $e['assigned'] = 'invalid';
        elseif ($row['seats'] && count($assigned) > $row['seats']) $e['assigned'] = 'over_seats';
    }
    fail_if($e);
    if ($id) {
        $before = one('SELECT * FROM subscriptions WHERE id = ?', [$id]);
        if (!$before) throw new ApiError(404, 'not_found');
        $row['confirmed_by'] = $u['id']; $row['confirmed_at'] = now();
        update('subscriptions', $id, $row);
        audit('subscription.update', 'subscription', $id, diff_fields($before, $row, ['name', 'cost', 'seats', 'unit_price', 'status', 'payment_method_id', 'renewal_date', 'billing_cycle']), $u);
    } else {
        $row += ['created_at' => now(), 'confirmed_by' => $u['id'], 'confirmed_at' => now()];
        $id = insert('subscriptions', $row);
        audit('subscription.create', 'subscription', $id, ['name' => $row['name'], 'user_id' => $userId], $u);
    }
    set_sub_companies($id, $cos);
    if (array_key_exists('assigned', $in)) {
        run('DELETE FROM subscription_users WHERE subscription_id = ?', [$id]);
        foreach ($assigned as $a) run('INSERT INTO subscription_users (subscription_id, user_id) VALUES (?, ?)', [$id, $a]);
    }
    return ['id' => $id];
});

route('GET', 'payment_methods', function (array $u) {
    require_perm('payments.view');
    return ['items' => q('SELECT * FROM payment_methods ORDER BY active DESC, label'), 'can_manage' => can('payments.manage', $u)];
});

route('POST', 'payment_method/save', function (array $u, array $in) {
    require_perm('payments.manage');
    $e = [];
    $id = !empty($in['id']) ? row_id($in) : null;
    $row = [
        'label' => in_str($in, 'label', 2, 120, $e),
        'kind' => in_enum($in, 'kind', ['card', 'bank', 'invoice', 'other'], $e),
        'details' => in_str($in, 'details', 1, 190, $e, false),
        'active' => !empty($in['active']) ? 1 : 0,
        'updated_at' => now(),
    ];
    // Never store a full card or account number. Only a masked reference such as "Visa ending 4242".
    if ($row['details'] && preg_match('/\d[\d \-]{11,}\d/', $row['details'])) $e['details'] = 'no_full_numbers';
    fail_if($e);
    if ($id) {
        $before = one('SELECT * FROM payment_methods WHERE id = ?', [$id]);
        if (!$before) throw new ApiError(404, 'not_found');
        update('payment_methods', $id, $row);
        audit('payment_method.update', 'payment_method', $id, diff_fields($before, $row, ['label', 'kind', 'details', 'active']), $u);
    } else {
        $row['created_at'] = now();
        $id = insert('payment_methods', $row);
        audit('payment_method.create', 'payment_method', $id, ['label' => $row['label']], $u);
    }
    return ['id' => $id];
});
