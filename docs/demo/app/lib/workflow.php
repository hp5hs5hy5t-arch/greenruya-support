<?php
declare(strict_types=1);

const REQUEST_KINDS = ['purchase', 'subscription'];
const BILLING_CYCLES = ['one_time', 'monthly', 'quarterly', 'annual'];
const STEP_LABELS = ['admin' => ['Admin', 'الإدارة'], 'assets' => ['IT assets', 'الأصول التقنية'], 'finance' => ['Finance', 'المالية']];

function workflow_steps(string $category): array
{
    $wf = cfg('workflow', []);
    $steps = $wf[$category] ?? $wf['default'] ?? ['admin', 'assets', 'finance'];
    return array_values(array_filter($steps, fn($s) => isset(STEP_LABELS[$s])));
}

/** Users allowed to act on a pending step. The requester never approves their own request unless nobody else can. */
function step_actors(array $step, array $req): array
{
    $holders = q('SELECT ' . USER_COLS . ' FROM users WHERE role = ? AND active = 1', [$step['role']]);
    $actors = array_values(array_filter($holders, fn($u) => (int)$u['id'] !== (int)$req['requester_id']));
    if (cfg('admin_can_override_steps')) {
        $actors = array_merge($actors, q('SELECT ' . USER_COLS . ' FROM users WHERE role = ? AND active = 1', ['admin']));
    }
    if (!$actors) $actors = q('SELECT ' . USER_COLS . ' FROM users WHERE role = ? AND active = 1', ['admin']);
    $seen = [];
    return array_values(array_filter($actors, function ($u) use (&$seen) {
        if (isset($seen[$u['id']])) return false;
        return $seen[$u['id']] = true;
    }));
}

function request_ref(int $id): string { return sprintf('REQ-%s-%04d', gmdate('Y'), $id); }

function create_request(array $user, array $in): int
{
    $e = [];
    $kind = in_enum($in, 'kind', REQUEST_KINDS, $e);
    $category = in_enum($in, 'category', request_category_keys(), $e);
    $title = in_str($in, 'title', 3, 200, $e);
    $vendor = in_str($in, 'vendor', 2, 160, $e, false);
    $qty = in_int($in, 'quantity', 1, 999, $e, false) ?? 1;
    $cost = in_num($in, 'est_cost', 0, 100000000, $e);
    $currency = in_enum($in, 'currency', (array)cfg('currencies', ['SAR']), $e, 'SAR');
    $cycle = $kind === 'subscription' ? in_enum($in, 'billing_cycle', ['monthly', 'quarterly', 'annual'], $e) : 'one_time';
    $needed = in_date($in, 'needed_by', $e);
    $urgency = in_enum($in, 'urgency', ['low', 'normal', 'high'], $e, 'normal');
    $just = in_str($in, 'justification', 10, 2000, $e);
    $url = in_url($in, 'link_url', $e);
    fail_if($e);

    $steps = workflow_steps($category);
    return tx(function () use ($user, $kind, $category, $title, $vendor, $qty, $cost, $currency, $cycle, $needed, $urgency, $just, $url, $steps) {
        $id = insert('requests', [
            'requester_id' => $user['id'], 'kind' => $kind, 'category' => $category, 'title' => $title, 'vendor' => $vendor,
            'quantity' => $qty, 'est_cost' => $cost, 'currency' => $currency, 'billing_cycle' => $cycle, 'needed_by' => $needed,
            'urgency' => $urgency, 'justification' => $just, 'link_url' => $url, 'status' => 'in_review',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ref = request_ref($id);
        update('requests', $id, ['ref' => $ref]);
        foreach ($steps as $i => $role) {
            insert('request_steps', ['request_id' => $id, 'seq' => $i + 1, 'role' => $role,
                'status' => $i === 0 ? 'pending' : 'waiting', 'activated_at' => $i === 0 ? now() : null]);
        }
        audit('request.create', 'request', $id, ['ref' => $ref, 'kind' => $kind, 'category' => $category, 'title' => $title, 'steps' => $steps], $user);
        $req = one('SELECT * FROM requests WHERE id = ?', [$id]);
        notify_step($req, one('SELECT * FROM request_steps WHERE request_id = ? AND seq = 1', [$id]), $user['name']);
        return $id;
    });
}

function notify_step(array $req, array $step, string $requesterName): void
{
    $ids = array_column(step_actors($step, $req), 'id');
    notify($ids, 'request.step', "Request {$req['ref']} needs your approval: {$req['title']} (from $requesterName)",
        "الطلب {$req['ref']} بانتظار موافقتك: {$req['title']} (من $requesterName)", '/request/' . $req['id']);
}

function decide_request(array $user, int $id, array $in): void
{
    $e = [];
    $decision = in_enum($in, 'decision', ['approve', 'reject'], $e);
    $comment = in_str($in, 'comment', 1, 1000, $e, false);
    if ($decision === 'reject' && !$comment) $e['comment'] = 'required';
    fail_if($e);

    tx(function () use ($user, $id, $decision, $comment, $in) {
        $req = one('SELECT * FROM requests WHERE id = ?', [$id]);
        if (!$req) throw new ApiError(404, 'not_found');
        if ($req['status'] !== 'in_review') throw new ApiError(409, 'not_pending');
        $step = one("SELECT * FROM request_steps WHERE request_id = ? AND status = 'pending'", [$id]);
        if (!$step) throw new ApiError(409, 'not_pending');
        $actorIds = array_map('intval', array_column(step_actors($step, $req), 'id'));
        if (!in_array((int)$user['id'], $actorIds, true)) throw new ApiError(403, 'not_your_turn');

        $note = null;
        if ($user['role'] !== $step['role']) $note = 'admin override';
        elseif ((int)$user['id'] === (int)$req['requester_id']) $note = 'self-approval: no other approver';

        $pay = [];
        if ($decision === 'approve' && $step['role'] === 'finance') {
            $e = [];
            $pmId = in_int($in, 'payment_method_id', 1, PHP_INT_MAX, $e);
            $pm = $pmId ? one('SELECT id FROM payment_methods WHERE id = ? AND active = 1', [$pmId]) : null;
            if ($pmId && !$pm) $e['payment_method_id'] = 'invalid';
            $payDate = in_date($in, 'payment_date', $e, true);
            $recurring = $req['billing_cycle'] !== 'one_time';
            $from = in_date($in, 'period_start', $e, $recurring);
            $to = in_date($in, 'period_end', $e, $recurring);
            if ($from && $to && $to < $from) $e['period_end'] = 'before_start';
            $cost = in_num($in, 'approved_cost', 0, 100000000, $e);
            fail_if($e);
            $pay = ['payment_method_id' => $pmId, 'payment_date' => $payDate, 'period_start' => $from, 'period_end' => $to, 'approved_cost' => $cost];
        }

        $n = run("UPDATE request_steps SET status = ?, actor_id = ?, comment = ?, override_note = ?, decided_at = ? WHERE id = ? AND status = 'pending'",
            [$decision === 'approve' ? 'approved' : 'rejected', $user['id'], $comment, $note, now(), $step['id']]);
        if ($n !== 1) throw new ApiError(409, 'not_pending');

        $label = STEP_LABELS[$step['role']];
        $requesterId = (int)$req['requester_id'];
        $ref = $req['ref'];

        if ($decision === 'reject') {
            run("UPDATE request_steps SET status = 'skipped' WHERE request_id = ? AND status = 'waiting'", [$id]);
            update('requests', $id, ['status' => 'rejected', 'updated_at' => now(), 'completed_at' => now()]);
            audit('request.reject', 'request', $id, ['ref' => $ref, 'step' => $step['role'], 'comment' => $comment, 'override' => $note], $user);
            notify([$requesterId], 'request.rejected', "Your request $ref was rejected by {$user['name']} ({$label[0]})" . ($comment ? ": $comment" : ''),
                "تم رفض طلبك $ref من {$user['name']} ({$label[1]})" . ($comment ? ": $comment" : ''), '/request/' . $id);
            return;
        }

        if ($pay) update('requests', $id, $pay + ['updated_at' => now()]);
        else update('requests', $id, ['updated_at' => now()]);
        audit('request.approve', 'request', $id, ['ref' => $ref, 'step' => $step['role'], 'comment' => $comment, 'override' => $note] + $pay, $user);

        $next = one("SELECT * FROM request_steps WHERE request_id = ? AND status = 'waiting' ORDER BY seq LIMIT 1", [$id]);
        if ($next) {
            run("UPDATE request_steps SET status = 'pending', activated_at = ? WHERE id = ?", [now(), $next['id']]);
            $next['status'] = 'pending';
            $req = one('SELECT * FROM requests WHERE id = ?', [$id]);
            $requester = one('SELECT name FROM users WHERE id = ?', [$requesterId]);
            notify_step($req, $next, $requester['name']);
            $nl = STEP_LABELS[$next['role']];
            notify([$requesterId], 'request.progress', "Your request $ref was approved by {$user['name']} ({$label[0]}) and is now with {$nl[0]}",
                "وافق {$user['name']} ({$label[1]}) على طلبك $ref وانتقل إلى {$nl[1]}", '/request/' . $id);
            return;
        }

        update('requests', $id, ['status' => 'approved', 'completed_at' => now(), 'updated_at' => now()]);
        $req = one('SELECT * FROM requests WHERE id = ?', [$id]);
        if ($req['kind'] === 'subscription') {
            $subId = insert('subscriptions', [
                'user_id' => $requesterId, 'company' => val('SELECT company FROM users WHERE id = ?', [$requesterId]), 'seat_email' => val('SELECT email FROM users WHERE id = ?', [$requesterId]), 'name' => $req['title'], 'vendor' => $req['vendor'], 'plan' => null,
                'cost' => $req['approved_cost'] ?? $req['est_cost'], 'currency' => $req['currency'], 'billing_cycle' => $req['billing_cycle'],
                'payment_method_id' => $req['payment_method_id'], 'start_date' => $req['period_start'], 'renewal_date' => $req['period_end'],
                'status' => 'active', 'request_id' => $id, 'confirmed_by' => $user['id'], 'confirmed_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            audit('subscription.create', 'subscription', $subId, ['from_request' => $ref], $user);
        }
        if ($req['kind'] === 'purchase' && in_array($req['category'], ['laptop', 'desktop', 'mobile', 'peripheral'], true)) {
            // Approved new devices land in the asset register as "ordered" for the requester.
            $type = $req['category'] === 'peripheral' ? 'peripheral' : $req['category'];
            for ($i = 0; $i < min(20, (int)$req['quantity']); $i++) {
                $did = insert('devices', ['user_id' => $requesterId, 'type' => $type, 'make_model' => $req['title'], 'status' => 'ordered',
                    'request_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                audit('device.create', 'device', $did, ['from_request' => $ref], $user);
            }
        }
        notify([$requesterId], 'request.approved', "Your request $ref was approved", "تمت الموافقة على طلبك $ref", '/request/' . $id);
    });
}

function cancel_request(array $user, int $id): void
{
    tx(function () use ($user, $id) {
        $req = one('SELECT * FROM requests WHERE id = ?', [$id]);
        if (!$req) throw new ApiError(404, 'not_found');
        if ((int)$req['requester_id'] !== (int)$user['id'] && !can('users.manage', $user)) throw new ApiError(403, 'forbidden');
        if ($req['status'] !== 'in_review') throw new ApiError(409, 'not_pending');
        run("UPDATE request_steps SET status = 'skipped' WHERE request_id = ? AND status IN ('pending','waiting')", [$id]);
        update('requests', $id, ['status' => 'cancelled', 'updated_at' => now(), 'completed_at' => now()]);
        audit('request.cancel', 'request', $id, ['ref' => $req['ref']], $user);
    });
}
