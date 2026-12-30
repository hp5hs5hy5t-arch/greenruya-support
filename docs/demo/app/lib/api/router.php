<?php
declare(strict_types=1);

$GLOBALS['ROUTES'] = [];

function route(string $method, string $name, callable $fn): void
{
    $GLOBALS['ROUTES'][$name] = [$method, $fn];
}

function dispatch(): never
{
    security_headers(true);
    try {
        $name = (string)($_GET['r'] ?? '');
        $route = $GLOBALS['ROUTES'][$name] ?? null;
        if (!$route) throw new ApiError(404, 'not_found');
        [$method, $fn] = $route;
        if ($_SERVER['REQUEST_METHOD'] !== $method) throw new ApiError(405, 'method');

        $user = current_user();
        if (!$user) throw new ApiError(401, 'auth');

        $in = [];
        if ($method === 'POST') {
            check_csrf();
            if (str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
                $in = $_POST;   // file uploads: PHP has already parsed the fields and the file
                if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new ApiError(413, 'too_large');   // bigger than post_max_size
            } else {
                $raw = file_get_contents('php://input');
                if (strlen($raw) > 100000) throw new ApiError(413, 'too_large');
                $in = $raw === '' ? [] : json_decode($raw, true);
                if (!is_array($in)) throw new ApiError(400, 'bad_json');
            }
        }
        $result = $fn($user, $method === 'POST' ? $in : $_GET);
        if (is_array($result) && isset($result['__csv'])) send_csv($result['__csv'], (string)$result['filename']);
        if (is_array($result) && isset($result['__file'])) send_file($result);
        json_out($result);
    } catch (ApiError $e) {
        $GLOBALS['MAIL_QUEUE'] = [];
        json_out(['error' => $e->errCode, 'fields' => $e->fields], $e->status);
    } catch (Throwable $e) {
        $GLOBALS['MAIL_QUEUE'] = [];
        app_log('error', get_class($e) . ': ' . $e->getMessage(), ['at' => $e->getFile() . ':' . $e->getLine(), 'r' => $_GET['r'] ?? '']);
        json_out(['error' => 'server'], 500);
    }
}

function row_id(array $q, string $key = 'id'): int
{
    $id = $q[$key] ?? null;
    if (!is_numeric($id) || (int)$id < 1) throw new ApiError(400, 'bad_id');
    return (int)$id;
}

function csv_string(array $rows): string
{
    $fp = fopen('php://temp', 'r+');
    foreach ($rows as $r) fputcsv($fp, $r);
    rewind($fp);
    $s = (string)stream_get_contents($fp);
    fclose($fp);
    return "\xEF\xBB\xBF" . $s;      // BOM so Excel reads Arabic correctly
}

/** Streams a stored upload. Images and PDFs show in the browser, nothing else can run. */
function send_file(array $f): never
{
    header('Content-Type: ' . $f['mime']);
    header('Content-Length: ' . filesize($f['__file']));
    header('X-Content-Type-Options: nosniff');
    header(str_starts_with($f['mime'], 'image/') ? "Content-Security-Policy: default-src 'none'; sandbox" : "Content-Security-Policy: default-src 'none'; object-src 'self'");
    header('Cache-Control: private, max-age=3600');
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $f['name']);
    header('Content-Disposition: ' . ($f['download'] ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    readfile($f['__file']);
    exit;
}

function send_csv(array $rows, string $filename): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $filename) . '"');
    header('Cache-Control: no-store');
    echo csv_string($rows);
    exit;
}
