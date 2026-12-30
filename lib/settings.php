<?php
declare(strict_types=1);

const DEFAULT_REQUEST_CATEGORIES = ['laptop', 'desktop', 'mobile', 'peripheral', 'software', 'cloud', 'other'];
const DEFAULT_TICKET_CATEGORIES = ['hardware', 'software', 'access', 'network', 'email', 'other'];

function setting_save(string $path, $value, array $u): void
{
    if (!in_array($path, SETTING_PATHS, true)) throw new ApiError(422, 'validation');
    run('DELETE FROM settings WHERE k = ?', [$path]);
    insert('settings', ['k' => $path, 'v' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_by' => $u['id'], 'updated_at' => now()]);
    setting_overrides(true);
}

function setting_reset(string $path): void
{
    run('DELETE FROM settings WHERE k = ?', [$path]);
    setting_overrides(true);
}

/** Categories as [key, en, ar]. Built-in ones have no label here: the screens use their own translations. */
function category_list(string $which): array
{
    $saved = cfg("categories.$which");
    if (is_array($saved) && $saved) return array_values($saved);
    return array_map(fn($k) => ['key' => $k, 'en' => null, 'ar' => null], $which === 'request' ? DEFAULT_REQUEST_CATEGORIES : DEFAULT_TICKET_CATEGORIES);
}
function request_category_keys(): array { return array_column(category_list('request'), 'key'); }
function ticket_category_keys(): array { return array_column(category_list('ticket'), 'key'); }

/** Cleans a category list from the settings form. */
function clean_categories($in, array &$e, string $field): array
{
    $out = []; $seen = [];
    foreach ((array)$in as $c) {
        $key = strtolower(trim((string)($c['key'] ?? '')));
        $en = trim((string)($c['en'] ?? '')); $ar = trim((string)($c['ar'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_]{1,28}$/', $key) || isset($seen[$key])) { $e[$field] = 'invalid'; continue; }
        if (mb_strlen($en) > 60 || mb_strlen($ar) > 60) { $e[$field] = 'too_long'; continue; }
        $seen[$key] = true;
        $out[] = ['key' => $key, 'en' => $en !== '' ? $en : null, 'ar' => $ar !== '' ? $ar : null];
    }
    if (!$out) $e[$field] = 'required';
    if ($out && !in_array('other', array_column($out, 'key'), true)) $e[$field] = 'need_other';   // "other" stays so nothing is ever left without a home
    return $out;
}
