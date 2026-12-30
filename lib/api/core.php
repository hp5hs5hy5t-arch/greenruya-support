<?php
declare(strict_types=1);

/** Requests currently waiting for this user to approve. */
function todo_request_ids(array $user): array
{
    if (!in_array($user['role'], array_keys(STEP_LABELS), true) && $user['role'] !== 'admin') return [];
    $rows = q("SELECT r.*, s.id AS sid, s.role AS srole, s.seq FROM request_steps s JOIN requests r ON r.id = s.request_id
               WHERE s.status = 'pending' AND r.status = 'in_review' ORDER BY r.created_at");
    $ids = [];
    foreach ($rows as $r) {
        $step = ['id' => $r['sid'], 'role' => $r['srole'], 'seq' => $r['seq']];
        foreach (step_actors($step, $r) as $a) {
            if ((int)$a['id'] === (int)$user['id']) { $ids[] = (int)$r['id']; break; }
        }
    }
    return $ids;
}

function badges(array $user): array
{
    return [
        'todo' => count(todo_request_ids($user)),
        'unread' => (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']]),
        'profile_requests' => can('users.manage', $user) ? (int)val("SELECT COUNT(*) FROM profile_changes WHERE status = 'pending'") : 0,
        'trash' => $user['role'] === 'admin' ? trash_count() : 0,
    ];
}

route('GET', 'me', function (array $u) {
    $approvers = [];
    foreach (array_keys(STEP_LABELS) as $role) {
        $approvers[$role] = array_column(q('SELECT name FROM users WHERE role = ? AND active = 1 ORDER BY id', [$role]), 'name');
    }
    $workflow = [];
    foreach (request_category_keys() as $c) $workflow[$c] = workflow_steps($c);
    return [
        'user' => ['id' => (int)$u['id'], 'email' => $u['email'], 'name' => $u['name'], 'preferred_name' => $u['preferred_name'] ?? null, 'avatar' => user_avatar((int)$u['id']), 'role' => $u['role'], 'company' => $u['company'] ?? null, 'can_confirm' => can_confirm_payments($u), 'can_mark_paid' => can_mark_paid($u)],
        'perms' => permission_map($u),
        'csrf' => csrf_token(),
        'badges' => badges($u),
        'logos' => logo_map(),
        'companies' => company_public(),
        'config' => ['categories' => ['request' => category_list('request'), 'ticket' => category_list('ticket')], 'currencies' => cfg('currencies', ['SAR']), 'companies' => company_names(), 'approvers' => $approvers, 'workflow' => $workflow],
    ];
});

route('GET', 'badges', fn(array $u) => badges($u));

route('GET', 'notifications', function (array $u) {
    return ['items' => q('SELECT id, kind, title_en, title_ar, link, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$u['id']])];
});

route('POST', 'notifications/read', function (array $u, array $in) {
    if (!empty($in['all'])) {
        run('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $u['id']]);
    } else {
        $id = row_id($in);
        run('UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL', [now(), $id, $u['id']]);
    }
    return ['ok' => true];
});
