<?php
declare(strict_types=1);

route('POST', 'file/upload', function (array $u, array $in) {
    $kind = (string)($in['kind'] ?? '');
    $ref = isset($in['ref_id']) && ctype_digit((string)$in['ref_id']) ? (int)$in['ref_id'] : null;
    $label = isset($in['label']) ? (string)$in['label'] : null;
    if ($kind === 'invoice') {
        if (!can_mark_paid($u)) throw new ApiError(403, 'forbidden');
        $p = $ref ? one('SELECT id, status FROM subscription_payments WHERE id = ?', [$ref]) : null;
        if (!$p) throw new ApiError(404, 'not_found');
        if ($p['status'] !== 'confirmed') throw new ApiError(409, 'not_confirmed');
        if ((int)val("SELECT COUNT(*) FROM files WHERE kind = 'invoice' AND ref_id = ?", [$ref]) >= 5) throw new ApiError(422, 'validation', ['file' => 'too_many']);
        $label = null;
    } elseif ($kind === 'device') {
        require_perm('devices.manage');
        if (!$ref || !one('SELECT id FROM devices WHERE id = ?', [$ref])) throw new ApiError(404, 'not_found');
        if (!in_array($label, DEVICE_PHOTO_LABELS, true)) throw new ApiError(422, 'validation', ['label' => 'invalid']);
        if ((int)val("SELECT COUNT(*) FROM files WHERE kind = 'device' AND ref_id = ?", [$ref]) >= 24) throw new ApiError(422, 'validation', ['file' => 'too_many']);
    } elseif ($kind === 'logo') {
        require_perm('subs.manage');
        $label = logo_slug($label);
        if ($label === '' || strlen($label) > 40) throw new ApiError(422, 'validation', ['label' => 'invalid']);
        $ref = null;
    } elseif ($kind === 'company') {
        require_perm('users.manage');
        if (!$ref || !one('SELECT id FROM companies WHERE id = ?', [$ref])) throw new ApiError(404, 'not_found');
        $label = null;
    } elseif ($kind === 'avatar') {   // everyone may change their own picture, nobody else's
        $ref = (int)$u['id']; $label = null;
    } else {
        throw new ApiError(422, 'validation', ['kind' => 'invalid']);
    }
    $id = store_upload($kind, $ref, $label, $_FILES['file'] ?? [], $u);
    if ($kind === 'logo') {   // one uploaded logo per product: the newest replaces the older ones
        foreach (q("SELECT * FROM files WHERE kind = 'logo' AND label = ? AND id <> ?", [$label, $id]) as $old) delete_file_row($old);
    }
    if (in_array($kind, ['company', 'avatar'], true)) {   // one picture each: the newest replaces the older ones
        foreach (q('SELECT * FROM files WHERE kind = ? AND ref_id = ? AND id <> ?', [$kind, $ref, $id]) as $old) delete_file_row($old);
    }
    $row = one('SELECT orig_name FROM files WHERE id = ?', [$id]);
    audit('file.upload', $kind, $ref, ['file' => $row['orig_name'], 'label' => $label], $u);
    return ['id' => $id];
});

route('GET', 'files', function (array $u, array $q) {
    $kind = (string)($q['kind'] ?? '');
    $ref = row_id($q, 'ref_id');
    if (!in_array($kind, ['invoice', 'device'], true)) throw new ApiError(422, 'validation', ['kind' => 'invalid']);
    if (!can_see_file(['kind' => $kind], $u)) throw new ApiError(403, 'forbidden');
    return ['items' => q('SELECT id, label, orig_name, mime, size, created_at FROM files WHERE kind = ? AND ref_id = ? ORDER BY id', [$kind, $ref])];
});

route('GET', 'file', function (array $u, array $q) {
    $row = one('SELECT * FROM files WHERE id = ?', [row_id($q)]);
    if (!$row) throw new ApiError(404, 'not_found');
    if (!can_see_file($row, $u)) throw new ApiError(403, 'forbidden');
    $path = uploads_dir() . '/' . basename($row['stored_name']);
    if (!is_file($path)) throw new ApiError(404, 'not_found');
    return ['__file' => $path, 'mime' => $row['mime'], 'name' => $row['orig_name'], 'download' => !empty($q['download'])];
});

route('POST', 'file/delete', function (array $u, array $in) {
    $row = one('SELECT * FROM files WHERE id = ?', [row_id($in)]);
    if (!$row) throw new ApiError(404, 'not_found');
    if ($u['role'] === 'admin') {   // Omar can remove any file, even a paid invoice. It goes to the trash and can come back.
        trash_item('file', (int)$row['id'], $u);
        return ['ok' => true];
    }
    if ($row['kind'] === 'invoice') {
        if (!can_mark_paid($u)) throw new ApiError(403, 'forbidden');
        if (val('SELECT status FROM subscription_payments WHERE id = ?', [$row['ref_id']]) === 'paid') throw new ApiError(409, 'locked');
    } elseif ($row['kind'] === 'device') require_perm('devices.manage');
    elseif ($row['kind'] === 'company') require_perm('users.manage');
    elseif ($row['kind'] === 'avatar') { if ((int)$row['ref_id'] !== (int)$u['id'] && !can('users.manage', $u)) throw new ApiError(403, 'forbidden'); }
    else require_perm('subs.manage');
    delete_file_row($row);
    audit('file.delete', $row['kind'], $row['ref_id'] ? (int)$row['ref_id'] : null, ['file' => $row['orig_name']], $u);
    return ['ok' => true];
});

route('GET', 'logos', fn(array $u) => ['logos' => logo_map()]);
