<?php
declare(strict_types=1);

route('GET', 'companies', function (array $u) {
    require_perm('users.manage');
    $logos = company_logo_urls();
    $items = array_map(fn($c) => $c + ['logo' => $logos[$c['name']] ?? null, 'users' => (int)val('SELECT COUNT(*) FROM users WHERE company = ? AND active = 1', [$c['name']])], company_rows(false));
    return ['items' => $items];
});

route('POST', 'company/save', function (array $u, array $in) {
    require_perm('users.manage');
    $e = [];
    $id = !empty($in['id']) ? row_id($in) : null;
    $before = $id ? one('SELECT * FROM companies WHERE id = ?', [$id]) : null;
    if ($id && !$before) throw new ApiError(404, 'not_found');
    // The name is how people and subscriptions point at a company, so it is fixed once created.
    $name = $before ? $before['name'] : in_str($in, 'name', 2, 80, $e);
    if (!$before && $name && one('SELECT id FROM companies WHERE LOWER(name) = LOWER(?)', [$name])) $e['name'] = 'exists';
    $domains = [];
    foreach (preg_split('/[\s,;]+/', strtolower((string)($in['domains'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $d) {
        $d = ltrim($d, '@');
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $d) || strlen($d) > 120) { $e['domains'] = 'invalid'; continue; }
        $other = null;
        foreach (company_rows(false) as $c) if ((int)$c['id'] !== (int)$id && in_array($d, array_map('trim', explode(',', (string)$c['domains'])), true)) $other = $c;
        if ($other) $e['domains'] = 'taken';
        $domains[$d] = true;
    }
    $active = array_key_exists('active', $in) ? (!empty($in['active']) ? 1 : 0) : (int)($before['active'] ?? 1);
    if ($name === 'General' && !$active) $e['active'] = 'general';
    fail_if($e);
    $row = ['name_ar' => in_str($in, 'name_ar', 1, 120, $e, false), 'domains' => $domains ? implode(',', array_keys($domains)) : null, 'active' => $active,
        'sort_order' => (int)($in['sort_order'] ?? ($before['sort_order'] ?? 50))];
    if ($before) { update('companies', $id, $row); audit('company.update', 'company', $id, diff_fields($before, $row, array_keys($row)), $u); }
    else { $id = insert('companies', $row + ['name' => $name, 'created_at' => now()]); audit('company.create', 'company', $id, ['name' => $name], $u); }
    // People who signed in before their company existed get it now.
    foreach (array_keys($domains) as $d) run("UPDATE users SET company = ? WHERE (company IS NULL OR company = '') AND LOWER(email) LIKE ?", [$name, '%@' . $d]);
    return ['id' => $id];
});
