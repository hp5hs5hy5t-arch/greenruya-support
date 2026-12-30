<?php
declare(strict_types=1);

const TICKET_STATUSES = ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'];

/** Tickets are visible to their owner and the admin only. The GM and other staff cannot see other people's tickets. */
function load_ticket_for(array $u, int $id): array
{
    $t = one('SELECT * FROM tickets WHERE id = ?', [$id]);
    if (!$t || ((int)$t['requester_id'] !== (int)$u['id'] && !can('tickets.view_all', $u))) throw new ApiError(404, 'not_found');
    return $t;
}

route('GET', 'tickets', function (array $u, array $q) {
    $scope = $q['scope'] ?? 'mine';
    $where = []; $p = [];
    if ($scope === 'mine') { $where[] = 't.requester_id = ?'; $p[] = $u['id']; }
    elseif ($scope === 'all') require_perm('tickets.view_all');
    else throw new ApiError(400, 'bad_scope');
    if (!empty($q['status']) && in_array($q['status'], TICKET_STATUSES, true)) { $where[] = 't.status = ?'; $p[] = $q['status']; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(t.subject LIKE ? ESCAPE '\\' OR t.ref LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80));
        array_push($p, $like, $like, $like);
    }
    [$limit, $offset] = page_limit($q);
    $sql = "SELECT t.id, t.ref, t.subject, t.category, t.priority, t.status, t.created_at, t.updated_at, u.name AS requester_name
            FROM tickets t JOIN users u ON u.id = t.requester_id" . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY t.id DESC LIMIT $limit OFFSET $offset";
    return ['items' => q($sql, $p)];
});

route('GET', 'ticket', function (array $u, array $q) {
    $t = load_ticket_for($u, row_id($q));
    return [
        'ticket' => $t,
        'requester' => one('SELECT id, name, email, department FROM users WHERE id = ?', [$t['requester_id']]),
        'comments' => q('SELECT c.id, c.body, c.created_at, u.name AS user_name, u.role AS user_role FROM ticket_comments c JOIN users u ON u.id = c.user_id WHERE c.ticket_id = ? ORDER BY c.id', [$t['id']]),
        'can_manage' => can('tickets.manage', $u),
    ];
});

route('POST', 'ticket/create', function (array $u, array $in) {
    $e = [];
    $subject = in_str($in, 'subject', 3, 200, $e);
    $cat = in_enum($in, 'category', ticket_category_keys(), $e);
    $prio = in_enum($in, 'priority', ['low', 'normal', 'high', 'urgent'], $e, 'normal');
    $desc = in_str($in, 'description', 10, 4000, $e);
    fail_if($e);
    $id = tx(function () use ($u, $subject, $cat, $prio, $desc) {
        $id = insert('tickets', ['requester_id' => $u['id'], 'subject' => $subject, 'category' => $cat, 'priority' => $prio,
            'status' => 'open', 'description' => $desc, 'created_at' => now(), 'updated_at' => now()]);
        $ref = sprintf('TCK-%s-%04d', gmdate('Y'), $id);
        update('tickets', $id, ['ref' => $ref]);
        audit('ticket.create', 'ticket', $id, ['ref' => $ref, 'category' => $cat, 'priority' => $prio], $u);
        notify(users_with_role('admin'), 'ticket.new', "New ticket $ref from {$u['name']}: $subject", "تذكرة جديدة $ref من {$u['name']}: $subject", '/ticket/' . $id, (int)$u['id']);
        return $id;
    });
    return ['id' => $id];
});

route('POST', 'ticket/comment', function (array $u, array $in) {
    $t = load_ticket_for($u, row_id($in));
    $e = [];
    $body = in_str($in, 'body', 1, 3000, $e);
    fail_if($e);
    if ($t['status'] === 'closed') throw new ApiError(409, 'ticket_closed');
    $cid = insert('ticket_comments', ['ticket_id' => $t['id'], 'user_id' => $u['id'], 'body' => $body, 'created_at' => now()]);
    $upd = ['updated_at' => now()];
    // A reply from the employee puts the ticket back in the admin's queue.
    if ((int)$t['requester_id'] === (int)$u['id'] && in_array($t['status'], ['waiting_user', 'resolved'], true)) $upd['status'] = 'open';
    update('tickets', (int)$t['id'], $upd);
    audit('ticket.comment', 'ticket', (int)$t['id'], ['comment_id' => $cid], $u);
    $to = (int)$t['requester_id'] === (int)$u['id'] ? users_with_role('admin') : [(int)$t['requester_id']];
    notify($to, 'ticket.comment', "New reply on {$t['ref']} from {$u['name']}", "رد جديد على {$t['ref']} من {$u['name']}", '/ticket/' . $t['id'], (int)$u['id']);
    return ['id' => $cid];
});

route('POST', 'ticket/update', function (array $u, array $in) {
    $t = load_ticket_for($u, row_id($in));
    $isOwner = (int)$t['requester_id'] === (int)$u['id'];
    $e = [];
    $status = in_enum($in, 'status', TICKET_STATUSES, $e, $t['status']);
    $prio = in_enum($in, 'priority', ['low', 'normal', 'high', 'urgent'], $e, $t['priority']);
    fail_if($e);
    if (!can('tickets.manage', $u)) {
        // The employee can close their own ticket or reopen it, nothing else.
        if ($prio !== $t['priority']) throw new ApiError(403, 'forbidden');
        $ok = ($status === 'closed' && in_array($t['status'], ['open', 'resolved', 'waiting_user', 'in_progress'], true))
            || ($status === 'open' && in_array($t['status'], ['resolved', 'closed'], true));
        if ($status !== $t['status'] && !$ok) throw new ApiError(403, 'forbidden');
    }
    $upd = ['status' => $status, 'priority' => $prio, 'updated_at' => now(), 'closed_at' => in_array($status, ['closed'], true) ? now() : null];
    update('tickets', (int)$t['id'], $upd);
    audit('ticket.update', 'ticket', (int)$t['id'], diff_fields($t, $upd, ['status', 'priority']), $u);
    if ($status !== $t['status']) {
        $to = $isOwner ? users_with_role('admin') : [(int)$t['requester_id']];
        notify($to, 'ticket.status', "Ticket {$t['ref']} is now " . str_replace('_', ' ', $status), "أصبحت حالة التذكرة {$t['ref']}: " . (['open' => 'مفتوحة', 'in_progress' => 'قيد المعالجة', 'waiting_user' => 'بانتظار ردك', 'resolved' => 'تم الحل', 'closed' => 'مغلقة'][$status]), '/ticket/' . $t['id'], (int)$u['id']);
    }
    return ['ok' => true];
});
