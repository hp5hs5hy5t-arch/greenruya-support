<?php
declare(strict_types=1);

/** Thrown by API handlers. $code is a stable key the front end translates. */
class ApiError extends Exception
{
    public function __construct(public int $status, public string $errCode, public array $fields = [])
    {
        parent::__construct($errCode);
    }
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (cfg('app.trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    return substr($ip, 0, 45);
}

function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// ---- input validation ------------------------------------------------------

function in_str(array $in, string $k, int $min, int $max, array &$errs, bool $required = true): ?string
{
    $v = $in[$k] ?? null;
    if ($v === null || $v === '') {
        if ($required) $errs[$k] = 'required';
        return null;
    }
    if (!is_string($v)) { $errs[$k] = 'invalid'; return null; }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v));
    $len = mb_strlen($v);
    if ($len === 0 && $required) { $errs[$k] = 'required'; return null; }
    if ($len > 0 && $len < $min) { $errs[$k] = 'too_short'; return null; }
    if ($len > $max) { $errs[$k] = 'too_long'; return null; }
    return $v === '' ? null : $v;
}

function in_enum(array $in, string $k, array $allowed, array &$errs, ?string $default = null): ?string
{
    $v = $in[$k] ?? $default;
    if ($v === null || $v === '') { $errs[$k] = 'required'; return null; }
    if (!is_string($v) || !in_array($v, $allowed, true)) { $errs[$k] = 'invalid'; return null; }
    return $v;
}

function in_date(array $in, string $k, array &$errs, bool $required = false): ?string
{
    $v = $in[$k] ?? null;
    if ($v === null || $v === '') {
        if ($required) $errs[$k] = 'required';
        return null;
    }
    if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $errs[$k] = 'invalid_date'; return null; }
    [$y, $m, $d] = array_map('intval', explode('-', $v));
    if (!checkdate($m, $d, $y) || $y < 2000 || $y > 2100) { $errs[$k] = 'invalid_date'; return null; }
    return $v;
}

function in_num(array $in, string $k, float $min, float $max, array &$errs, bool $required = false): ?float
{
    $v = $in[$k] ?? null;
    if ($v === null || $v === '') {
        if ($required) $errs[$k] = 'required';
        return null;
    }
    if (!is_numeric($v)) { $errs[$k] = 'invalid'; return null; }
    $n = (float)$v;
    if ($n < $min || $n > $max) { $errs[$k] = 'out_of_range'; return null; }
    return round($n, 2);
}

function in_int(array $in, string $k, int $min, int $max, array &$errs, bool $required = true): ?int
{
    $v = $in[$k] ?? null;
    if ($v === null || $v === '') {
        if ($required) $errs[$k] = 'required';
        return null;
    }
    if (!is_numeric($v) || (string)(int)$v !== (string)(int)(float)$v) { $errs[$k] = 'invalid'; return null; }
    $n = (int)$v;
    if ($n < $min || $n > $max) { $errs[$k] = 'out_of_range'; return null; }
    return $n;
}

function in_url(array $in, string $k, array &$errs): ?string
{
    $v = in_str($in, $k, 4, 400, $errs, false);
    if ($v === null) return null;
    if (!preg_match('#^https?://[^\s]+$#i', $v) || !filter_var($v, FILTER_VALIDATE_URL)) { $errs[$k] = 'invalid_url'; return null; }
    return $v;
}

function fail_if(array $errs): void
{
    if ($errs) throw new ApiError(422, 'validation', $errs);
}

function page_limit(array $q, int $default = 100, int $max = 200): array
{
    $limit = max(1, min($max, (int)($q['limit'] ?? $default)));
    $offset = max(0, (int)($q['offset'] ?? 0));
    return [$limit, $offset];
}

function like_escape(string $s): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s) . '%';
}
