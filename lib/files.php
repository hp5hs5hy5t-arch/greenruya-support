<?php
declare(strict_types=1);

const FILE_MAX_BYTES = 8 * 1024 * 1024;
/** Allowed content types per kind. The type is read from the file itself, never from the name or the browser. */
const FILE_TYPES = [
    'invoice' => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
    'device'  => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
    'logo'    => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
    'company' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
    'avatar'  => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
];
const DEVICE_PHOTO_LABELS = ['device', 'box', 'accessory'];

function uploads_dir(): string
{
    $d = ROOT . '/storage/uploads';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

function logo_slug(?string $s): string { return preg_replace('/[^a-z0-9]/', '', strtolower((string)$s)); }

/** File type from the file's own bytes. Uses `fileinfo` when PHP has it; otherwise checks the well-known signatures (Windows PHP often ships without `fileinfo`). */
function sniff_mime(string $path): string
{
    if (function_exists('finfo_open') && class_exists('finfo')) return (string)(new finfo(FILEINFO_MIME_TYPE))->file($path);
    $head = (string)file_get_contents($path, false, null, 0, 16);
    if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) return 'image/png';
    if (str_starts_with($head, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') return 'image/webp';
    if (str_starts_with($head, '%PDF-')) return 'application/pdf';
    return 'application/octet-stream';
}

/** Saves one uploaded file ($_FILES entry) and returns the files row id. */
function store_upload(string $kind, ?int $refId, ?string $label, array $f, array $user): int
{
    if (!isset($f['error']) || is_array($f['error'])) throw new ApiError(422, 'validation', ['file' => 'required']);
    if ($f['error'] === UPLOAD_ERR_NO_FILE) throw new ApiError(422, 'validation', ['file' => 'required']);
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new ApiError(413, 'too_large');
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new ApiError(422, 'validation', ['file' => 'invalid']);
    if ($f['size'] > FILE_MAX_BYTES) throw new ApiError(413, 'too_large');
    $mime = sniff_mime($f['tmp_name']);
    $ext = FILE_TYPES[$kind][$mime] ?? null;
    if (!$ext) throw new ApiError(422, 'validation', ['file' => 'bad_type']);
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], uploads_dir() . '/' . $stored)) throw new ApiError(500, 'server');
    $orig = preg_replace('/[\x00-\x1f\x7f\/\\\\]+/', '_', basename((string)$f['name']));
    return insert('files', ['kind' => $kind, 'ref_id' => $refId, 'label' => $label, 'orig_name' => mb_substr($orig, 0, 190), 'stored_name' => $stored,
        'mime' => $mime, 'size' => (int)$f['size'], 'uploaded_by' => $user['id'], 'created_at' => now()]);
}

function delete_file_row(array $row): void
{
    @unlink(uploads_dir() . '/' . basename($row['stored_name']));
    run('DELETE FROM files WHERE id = ?', [$row['id']]);
}

function file_attachment(array $row): array
{
    return ['name' => $row['orig_name'], 'mime' => $row['mime'], 'data' => (string)file_get_contents(uploads_dir() . '/' . basename($row['stored_name']))];
}

/** Logo slugs that exist: the ones that ship with the portal, plus the ones Omar uploaded (which win). */
function logo_map(): array
{
    $m = [];
    foreach (glob(ROOT . '/public/assets/logos/*.svg') ?: [] as $f) $m[basename($f, '.svg')] = 'assets/logos/' . basename($f);
    foreach (q("SELECT id, label FROM files WHERE kind = 'logo' ORDER BY id") as $r) $m[$r['label']] = 'api.php?r=file&id=' . $r['id'];
    return $m;
}

/** Can this user see this file? */
function can_see_file(array $row, array $u): bool
{
    return match ($row['kind']) {
        'invoice' => can('payments.view', $u),
        'device' => can('devices.view', $u),
        'logo', 'company', 'avatar' => true,
        default => false,
    };
}
