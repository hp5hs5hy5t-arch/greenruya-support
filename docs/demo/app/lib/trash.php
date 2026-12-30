<?php
declare(strict_types=1);

/**
 * Safe delete. Deleting moves a row, everything that belongs to it and its files into the trash.
 * Restoring puts it all back with the same ids. Only Omar can delete, restore or empty.
 * Table names below are fixed in this file and never come from a request.
 */
const TRASH_KINDS = ['device', 'subscription', 'payment', 'request', 'ticket', 'user', 'company', 'payment_method', 'file'];

function trash_dir(): string
{
    $d = ROOT . '/storage/trash';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

function trash_rows(string $table, string $where, array $p = []): array { return q("SELECT * FROM $table WHERE $where", $p); }

/** Files rows of one kind that belong to ids, moved into the trash folder. */
function trash_files(string $kind, array $ids, array &$data): void
{
    if (!$ids) return;
    $in = implode(',', array_map('intval', $ids));
    foreach (trash_rows('files', "kind = '$kind' AND ref_id IN ($in)") as $f) {
        $data['rows'][] = ['t' => 'files', 'r' => $f];
        if (is_file(uploads_dir() . '/' . basename($f['stored_name']))) { rename(uploads_dir() . '/' . basename($f['stored_name']), trash_dir() . '/' . basename($f['stored_name'])); $data['moved'][] = basename($f['stored_name']); }
        run('DELETE FROM files WHERE id = ?', [$f['id']]);
    }
}

function trash_nullify(string $table, string $col, string $refCol, int $id, array &$data): void
{
    foreach (q("SELECT id FROM $table WHERE $refCol = ?", [$id]) as $r) $data['nulls'][] = [$table, (int)$r['id'], $col, $id];
    run("UPDATE $table SET $col = NULL WHERE $refCol = ?", [$id]);
}

/** Moves one item to the trash. Returns the trash id. */
function trash_item(string $kind, int $id, array $u): int
{
    if (!in_array($kind, TRASH_KINDS, true)) throw new ApiError(422, 'validation', ['kind' => 'invalid']);
    return tx(function () use ($kind, $id, $u) {
        $data = ['rows' => [], 'moved' => [], 'nulls' => [], 'skip' => []];
        $label = ''; $detail = null;
        switch ($kind) {
            case 'device':
                $d = one('SELECT * FROM devices WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $d['make_model']; $detail = $d['serial'] ?: $d['asset_tag'];
                $data['rows'][] = ['t' => 'devices', 'r' => $d];
                trash_files('device', [$id], $data);
                run('DELETE FROM devices WHERE id = ?', [$id]);
                break;
            case 'subscription':
                $s = one('SELECT * FROM subscriptions WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $s['name']; $detail = $s['vendor'];
                $data['rows'][] = ['t' => 'subscriptions', 'r' => $s];
                foreach (trash_rows('subscription_users', 'subscription_id = ?', [$id]) as $r) $data['rows'][] = ['t' => 'subscription_users', 'r' => $r];
                foreach (trash_rows('subscription_companies', 'subscription_id = ?', [$id]) as $r) $data['rows'][] = ['t' => 'subscription_companies', 'r' => $r];
                $pids = [];
                foreach (trash_rows('subscription_payments', 'subscription_id = ?', [$id]) as $r) { $data['rows'][] = ['t' => 'subscription_payments', 'r' => $r]; $pids[] = (int)$r['id']; }
                trash_files('invoice', $pids, $data);
                run('DELETE FROM subscriptions WHERE id = ?', [$id]);
                break;
            case 'payment':
                $p = one('SELECT p.*, s.name AS sname FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id WHERE p.id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $p['sname']; $detail = $p['due_date'] . ' · ' . $p['amount'] . ' ' . $p['currency'];
                unset($p['sname']);
                $data['rows'][] = ['t' => 'subscription_payments', 'r' => $p];
                trash_files('invoice', [$id], $data);
                run('DELETE FROM subscription_payments WHERE id = ?', [$id]);
                if (!one('SELECT 1 AS x FROM payment_skips WHERE subscription_id = ? AND due_date = ?', [$p['subscription_id'], $p['due_date']])) {
                    run('INSERT INTO payment_skips (subscription_id, due_date) VALUES (?, ?)', [$p['subscription_id'], $p['due_date']]);   // so the schedule does not create it again
                    $data['skip'][] = [(int)$p['subscription_id'], $p['due_date']];
                }
                break;
            case 'request':
                $r = one('SELECT * FROM requests WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $r['ref'] . ' ' . $r['title']; $detail = $r['status'];
                $data['rows'][] = ['t' => 'requests', 'r' => $r];
                foreach (trash_rows('request_steps', 'request_id = ?', [$id]) as $x) $data['rows'][] = ['t' => 'request_steps', 'r' => $x];
                foreach (trash_rows('request_comments', 'request_id = ?', [$id]) as $x) $data['rows'][] = ['t' => 'request_comments', 'r' => $x];
                trash_nullify('devices', 'request_id', 'request_id', $id, $data);
                trash_nullify('subscriptions', 'request_id', 'request_id', $id, $data);
                run('DELETE FROM requests WHERE id = ?', [$id]);
                break;
            case 'ticket':
                $t = one('SELECT * FROM tickets WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $t['ref'] . ' ' . $t['subject']; $detail = $t['status'];
                $data['rows'][] = ['t' => 'tickets', 'r' => $t];
                foreach (trash_rows('ticket_comments', 'ticket_id = ?', [$id]) as $x) $data['rows'][] = ['t' => 'ticket_comments', 'r' => $x];
                run('DELETE FROM tickets WHERE id = ?', [$id]);
                break;
            case 'user':
                $x = one('SELECT * FROM users WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                if ((int)$id === (int)$u['id']) throw new ApiError(422, 'validation', ['id' => 'self']);
                if (in_array(strtolower($x['email']), array_map('strtolower', array_keys((array)cfg('staff', []))), true)) throw new ApiError(422, 'validation', ['id' => 'staff_locked']);
                if ($x['role'] === 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND deleted_at IS NULL AND id <> ?", [$id]) === 0) throw new ApiError(422, 'validation', ['id' => 'last_admin']);
                $label = $x['name']; $detail = $x['email'];
                $data['soft'] = ['was_active' => (int)$x['active']];
                run('UPDATE users SET active = 0, deleted_at = ? WHERE id = ?', [now(), $id]);   // people keep their history, so they are hidden, not erased
                break;
            case 'company':
                $c = one('SELECT * FROM companies WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                if ($c['name'] === 'General') throw new ApiError(422, 'validation', ['id' => 'general']);
                $use = (int)val('SELECT COUNT(*) FROM users WHERE company = ? AND deleted_at IS NULL', [$c['name']]) + (int)val('SELECT COUNT(*) FROM subscription_companies WHERE company = ?', [$c['name']])
                    + (int)val('SELECT COUNT(*) FROM subscriptions WHERE company = ?', [$c['name']]);
                if ($use) throw new ApiError(409, 'in_use');
                $label = $c['name'];
                $data['rows'][] = ['t' => 'companies', 'r' => $c];
                trash_files('company', [$id], $data);
                run('DELETE FROM companies WHERE id = ?', [$id]);
                break;
            case 'payment_method':
                $m = one('SELECT * FROM payment_methods WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $m['label']; $detail = $m['kind'];
                $data['rows'][] = ['t' => 'payment_methods', 'r' => $m];
                foreach (['subscriptions', 'subscription_payments', 'requests'] as $t) trash_nullify($t, 'payment_method_id', 'payment_method_id', $id, $data);
                run('DELETE FROM payment_methods WHERE id = ?', [$id]);
                break;
            case 'file':
                $f = one('SELECT * FROM files WHERE id = ?', [$id]) ?? throw new ApiError(404, 'not_found');
                $label = $f['orig_name']; $detail = $f['kind'];
                $data['rows'][] = ['t' => 'files', 'r' => $f];
                $path = uploads_dir() . '/' . basename($f['stored_name']);
                if (is_file($path)) { rename($path, trash_dir() . '/' . basename($f['stored_name'])); $data['moved'][] = basename($f['stored_name']); }
                run('DELETE FROM files WHERE id = ?', [$id]);
                break;
        }
        $tid = insert('trash', ['kind' => $kind, 'ref_id' => $id, 'label' => mb_substr((string)$label, 0, 220), 'detail' => $detail !== null ? mb_substr((string)$detail, 0, 220) : null,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'deleted_by' => $u['id'], 'deleted_at' => now()]);
        audit('trash.delete', $kind, $id, ['label' => $label], $u);
        return $tid;
    });
}

function trash_restore(int $trashId, array $u): void
{
    $t = one('SELECT * FROM trash WHERE id = ?', [$trashId]) ?? throw new ApiError(404, 'not_found');
    $data = json_decode($t['data'], true) ?: [];
    try {
        tx(function () use ($t, $data) {
            if (!empty($data['soft'])) {
                run('UPDATE users SET active = ?, deleted_at = NULL WHERE id = ?', [(int)($data['soft']['was_active'] ?? 1), $t['ref_id']]);
            }
            foreach ($data['rows'] ?? [] as $row) {
                $r = $row['r'];
                if (isset($r['id']) && one("SELECT 1 AS x FROM {$row['t']} WHERE id = ?", [$r['id']])) throw new ApiError(409, 'exists');
                insert($row['t'], $r);
            }
            foreach ($data['nulls'] ?? [] as [$table, $rid, $col, $old]) run("UPDATE $table SET $col = ? WHERE id = ? AND $col IS NULL", [$old, $rid]);
            foreach ($data['skip'] ?? [] as [$sid, $due]) run('DELETE FROM payment_skips WHERE subscription_id = ? AND due_date = ?', [$sid, $due]);
            run('DELETE FROM trash WHERE id = ?', [$t['id']]);
        });
    } catch (PDOException $e) {
        throw new ApiError(409, 'parent_missing');   // something it belonged to was removed in the meantime
    }
    foreach ($data['moved'] ?? [] as $name) {
        $name = basename($name);
        if (is_file(trash_dir() . '/' . $name)) rename(trash_dir() . '/' . $name, uploads_dir() . '/' . $name);
    }
    audit('trash.restore', $t['kind'], (int)$t['ref_id'], ['label' => $t['label']], $u);
}

function trash_purge(int $trashId, array $u): void
{
    $t = one('SELECT * FROM trash WHERE id = ?', [$trashId]) ?? throw new ApiError(404, 'not_found');
    $data = json_decode($t['data'], true) ?: [];
    if (!empty($data['soft'])) {   // a hidden person: erase only if nothing refers to them any more
        try { run('DELETE FROM users WHERE id = ? AND deleted_at IS NOT NULL', [$t['ref_id']]); }
        catch (PDOException $e) { throw new ApiError(409, 'has_history'); }
    }
    foreach ($data['moved'] ?? [] as $name) @unlink(trash_dir() . '/' . basename($name));
    run('DELETE FROM trash WHERE id = ?', [$t['id']]);
    audit('trash.purge', $t['kind'], (int)$t['ref_id'], ['label' => $t['label']], $u);
}

function trash_list(): array
{
    return q('SELECT t.id, t.kind, t.ref_id, t.label, t.detail, t.deleted_at, u.name AS deleted_by_name FROM trash t LEFT JOIN users u ON u.id = t.deleted_by ORDER BY t.id DESC LIMIT 500');
}

function trash_count(): int { return (int)val('SELECT COUNT(*) FROM trash'); }
