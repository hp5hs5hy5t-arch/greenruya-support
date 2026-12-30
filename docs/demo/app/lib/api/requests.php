<?php
declare(strict_types=1);

const REQUEST_STATUSES = ['in_review', 'approved', 'rejected', 'cancelled'];

function request_row_select(): string
{
    return "SELECT r.id, r.ref, r.kind, r.category, r.title, r.status, r.est_cost, r.currency, r.urgency, r.billing_cycle, r.created_at, r.updated_at,
            u.name AS requester_name,
            (SELECT role FROM request_steps s WHERE s.request_id = r.id AND s.status = 'pending' LIMIT 1) AS pending_role
            FROM requests r JOIN users u ON u.id = r.requester_id";
}

route('GET', 'requests', function (array $u, array $q) {
    $scope = $q['scope'] ?? 'mine';
    $where = []; $p = [];
    if ($scope === 'mine') {
        $where[] = 'r.requester_id = ?'; $p[] = $u['id'];
    } elseif ($scope === 'todo') {
        $ids = todo_request_ids($u);
        if (!$ids) return ['items' => []];
        $where[] = 'r.id IN (' . implode(',', $ids) . ')';
    } elseif ($scope === 'all') {
        require_perm('requests.view_all');
    } else {
        throw new ApiError(400, 'bad_scope');
    }
    if (!empty($q['status']) && in_array($q['status'], REQUEST_STATUSES, true)) { $where[] = 'r.status = ?'; $p[] = $q['status']; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(r.title LIKE ? ESCAPE '\\' OR r.ref LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like);
    }
    [$limit, $offset] = page_limit($q);
    $sql = request_row_select() . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY r.id DESC LIMIT $limit OFFSET $offset";
    return ['items' => q($sql, $p)];
});

function load_request_for(array $u, int $id): array
{
    $r = one('SELECT * FROM requests WHERE id = ?', [$id]);
    if (!$r || ((int)$r['requester_id'] !== (int)$u['id'] && !can('requests.view_all', $u))) throw new ApiError(404, 'not_found');
    return $r;
}

route('GET', 'request', function (array $u, array $q) {
    $r = load_request_for($u, row_id($q));
    $requester = one('SELECT id, name, email, department, job_title FROM users WHERE id = ?', [$r['requester_id']]);
    $steps = q('SELECT s.id, s.seq, s.role, s.status, s.comment, s.override_note, s.activated_at, s.decided_at, a.name AS actor_name
                FROM request_steps s LEFT JOIN users a ON a.id = s.actor_id WHERE s.request_id = ? ORDER BY s.seq', [$r['id']]);
    $canAct = false; $actRole = null;
    foreach ($steps as &$s) {
        if ($s['status'] === 'pending' && $r['status'] === 'in_review') {
            $actors = step_actors($s, $r);
            $s['waiting_for'] = array_column($actors, 'name');
            foreach ($actors as $a) if ((int)$a['id'] === (int)$u['id']) { $canAct = true; $actRole = $s['role']; }
        }
    }
    unset($s);
    $comments = q('SELECT c.id, c.body, c.created_at, u.name AS user_name, u.role AS user_role FROM request_comments c JOIN users u ON u.id = c.user_id
                   WHERE c.request_id = ? ORDER BY c.id', [$r['id']]);
    $pm = $r['payment_method_id'] ? one('SELECT id, label, kind, details FROM payment_methods WHERE id = ?', [$r['payment_method_id']]) : null;
    if ($pm && !can('payments.view', $u) && (int)$r['requester_id'] === (int)$u['id']) $pm = ['label' => $pm['label'], 'kind' => $pm['kind'], 'details' => null];
    $methods = $canAct && $actRole === 'finance' ? q('SELECT id, label, kind, details FROM payment_methods WHERE active = 1 ORDER BY label') : [];
    return [
        'request' => $r, 'requester' => $requester, 'steps' => $steps, 'comments' => $comments, 'payment_method' => $pm,
        'can_act' => $canAct, 'act_role' => $actRole, 'payment_methods' => $methods,
        'can_cancel' => $r['status'] === 'in_review' && ((int)$r['requester_id'] === (int)$u['id'] || $u['role'] === 'admin'),
    ];
});

route('POST', 'request/create', function (array $u, array $in) {
    $id = create_request($u, $in);
    return ['id' => $id];
});

route('POST', 'request/decide', function (array $u, array $in) {
    $id = row_id($in);
    decide_request($u, $id, $in);
    return ['ok' => true];
});

route('POST', 'request/cancel', function (array $u, array $in) {
    cancel_request($u, row_id($in));
    return ['ok' => true];
});

route('POST', 'request/comment', function (array $u, array $in) {
    $r = load_request_for($u, row_id($in));
    $e = [];
    $body = in_str($in, 'body', 1, 1500, $e);
    fail_if($e);
    $cid = insert('request_comments', ['request_id' => $r['id'], 'user_id' => $u['id'], 'body' => $body, 'created_at' => now()]);
    audit('request.comment', 'request', (int)$r['id'], ['comment_id' => $cid], $u);
    $targets = [(int)$r['requester_id']];
    $step = one("SELECT * FROM request_steps WHERE request_id = ? AND status = 'pending'", [$r['id']]);
    if ($step && $r['status'] === 'in_review') $targets = array_merge($targets, array_column(step_actors($step, $r), 'id'));
    notify($targets, 'request.comment', "New comment on {$r['ref']} from {$u['name']}", "تعليق جديد على {$r['ref']} من {$u['name']}", '/request/' . $r['id'], (int)$u['id']);
    return ['id' => $cid];
});
