<?php
declare(strict_types=1);

/** What an employee may change about themselves. Phone and preferred name apply at once; the rest waits for Omar. */
const PROFILE_REQUEST_FIELDS = ['job_title', 'department', 'location'];

route('POST', 'profile/update', function (array $u, array $in) {
    $e = [];
    $row = ['phone' => in_str($in, 'phone', 3, 40, $e, false), 'preferred_name' => in_str($in, 'preferred_name', 1, 80, $e, false)];
    if ($row['phone'] !== null && !preg_match('/^[0-9+()\-\s\x{0660}-\x{0669}]{3,40}$/u', $row['phone'])) $e['phone'] = 'invalid';
    fail_if($e);
    $before = one('SELECT phone, preferred_name FROM users WHERE id = ?', [$u['id']]);
    update('users', (int)$u['id'], $row);
    audit('profile.update', 'user', (int)$u['id'], diff_fields($before, $row, ['phone', 'preferred_name']), $u);
    return ['ok' => true];
});

route('POST', 'profile/request', function (array $u, array $in) {
    $e = [];
    $field = in_enum($in, 'field', PROFILE_REQUEST_FIELDS, $e);
    $value = in_str($in, 'value', 1, 120, $e);
    fail_if($e);
    $old = (string)val("SELECT $field FROM users WHERE id = ?", [$u['id']]);
    if ($old === $value) throw new ApiError(422, 'validation', ['value' => 'same']);
    if ($u['role'] === 'admin') {   // Omar approves for everyone else, so his own change applies at once
        update('users', (int)$u['id'], [$field => $value]);
        audit('profile.update', 'user', (int)$u['id'], [$field => [$old, $value]], $u);
        return ['applied' => true];
    }
    run("DELETE FROM profile_changes WHERE user_id = ? AND field = ? AND status = 'pending'", [$u['id'], $field]);
    $id = insert('profile_changes', ['user_id' => $u['id'], 'field' => $field, 'old_value' => $old !== '' ? $old : null, 'new_value' => $value, 'status' => 'pending', 'created_at' => now()]);
    audit('profile.request', 'user', (int)$u['id'], ['field' => $field, 'to' => $value], $u);
    $admins = array_column(q("SELECT id FROM users WHERE role = 'admin' AND active = 1"), 'id');
    notify($admins, 'profile', "{$u['name']} asked to change a profile detail", "طلب {$u['name']} تعديل بيان في ملفه", '/profile-requests', (int)$u['id']);
    return ['id' => $id, 'applied' => false];
});

route('GET', 'profile/changes', function (array $u) {
    if (can('users.manage', $u)) {
        return ['mine' => [], 'pending' => q("SELECT c.id, c.field, c.old_value, c.new_value, c.created_at, u.name, u.email, u.company FROM profile_changes c JOIN users u ON u.id = c.user_id WHERE c.status = 'pending' ORDER BY c.id")];
    }
    return ['mine' => q('SELECT id, field, old_value, new_value, status, created_at FROM profile_changes WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$u['id']]), 'pending' => []];
});

route('POST', 'profile/change/decide', function (array $u, array $in) {
    require_perm('users.manage');
    $c = one("SELECT * FROM profile_changes WHERE id = ? AND status = 'pending'", [row_id($in)]);
    if (!$c) throw new ApiError(404, 'not_found');
    $ok = !empty($in['approve']);
    if (!in_array($c['field'], PROFILE_REQUEST_FIELDS, true)) throw new ApiError(422, 'validation');
    if ($ok) update('users', (int)$c['user_id'], [$c['field'] => $c['new_value']]);
    update('profile_changes', (int)$c['id'], ['status' => $ok ? 'approved' : 'rejected', 'decided_by' => $u['id'], 'decided_at' => now()]);
    audit($ok ? 'profile.approve' : 'profile.reject', 'user', (int)$c['user_id'], ['field' => $c['field'], 'to' => $c['new_value']], $u);
    notify([(int)$c['user_id']], 'profile', $ok ? 'Your profile change was approved' : 'Your profile change was declined', $ok ? 'تمت الموافقة على تعديل ملفك' : 'لم تتم الموافقة على تعديل ملفك', '/profile');
    return ['ok' => true];
});
