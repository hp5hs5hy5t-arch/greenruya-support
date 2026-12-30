<?php
declare(strict_types=1);

/** Companies in the group. They live in the database so Omar can add one, set its email domains and upload its logo. */
const DEFAULT_COMPANIES = ['Green Ruya', 'OVA', 'Noor Path', 'Huraira World', 'Dar Heritage', 'General'];

/** First install: the group companies. Later: any company that config.php names and is still missing. Never removes anything. */
function seed_companies(): void
{
    $have = array_column(q('SELECT name FROM companies'), 'name');
    $names = $have ? (array)cfg('companies', []) : array_values(array_unique(array_merge((array)cfg('companies', []), DEFAULT_COMPANIES)));
    $domains = [];
    foreach ((array)cfg('domain_company', []) as $d => $c) $domains[$c][] = strtolower((string)$d);
    foreach ($names as $i => $n) {
        $n = trim((string)$n);
        if ($n === '' || in_array($n, $have, true)) continue;
        insert('companies', ['name' => $n, 'domains' => isset($domains[$n]) ? implode(',', $domains[$n]) : null, 'sort_order' => ($n === 'General' ? 99 : $i + 1), 'active' => 1, 'created_at' => now()]);
        $have[] = $n;
    }
}

/** People created before their company existed get it from their email domain. */
function backfill_user_companies(): void
{
    foreach (q("SELECT id, email FROM users WHERE company IS NULL OR company = ''") as $u) {
        if ($c = company_for_email($u['email'])) run('UPDATE users SET company = ? WHERE id = ?', [$c, $u['id']]);
    }
}

function company_rows(bool $onlyActive = true): array
{
    return q('SELECT id, name, name_ar, domains, sort_order, active FROM companies' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name');
}

function company_names(): array
{
    $n = array_column(company_rows(), 'name');
    return $n ?: (array)cfg('companies', ['General']);
}

/** Company for an email address, from the domains saved on each company. Falls back to config.php. */
function company_for_email(string $email): ?string
{
    $dom = strtolower(substr($email, (int)strrpos($email, '@') + 1));
    if ($dom === '') return null;
    foreach (company_rows() as $c) {
        foreach (explode(',', (string)$c['domains']) as $d) if (strtolower(trim($d)) === $dom) return $c['name'];
    }
    return cfg('domain_company', [])[$dom] ?? null;
}

/** name => logo url, for companies that have a logo. */
function company_logo_urls(): array
{
    $m = [];
    foreach (company_rows() as $c) if ($b = company_bundled_logo($c['name'])) $m[$c['name']] = $b;   // logos that ship with the portal
    foreach (q("SELECT c.name, f.id AS fid FROM companies c JOIN files f ON f.kind = 'company' AND f.ref_id = c.id ORDER BY f.id") as $r) $m[$r['name']] = 'api.php?r=file&id=' . $r['fid'];   // an uploaded logo wins
    return $m;
}

/** Logo file shipped in public/assets/logos/companies/ (green ruya -> greenruya.svg), or null. */
function company_bundled_logo(string $name, bool $ar = false): ?string
{
    $slug = logo_slug($name) . ($ar ? '-ar' : '');
    foreach (['svg', 'png'] as $ext) if (is_file(ROOT . "/public/assets/logos/companies/$slug.$ext")) return "assets/logos/companies/$slug.$ext";
    return null;
}

function company_public(): array
{
    $logos = company_logo_urls();
    return array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'name_ar' => $c['name_ar'], 'logo' => $logos[$c['name']] ?? null,
        'logo_ar' => (str_starts_with((string)($logos[$c['name']] ?? ''), 'assets/') ? company_bundled_logo($c['name'], true) : null)], company_rows());
}

/** subscription id => list of company names. A subscription with no rows belongs to its main company. */
function sub_company_map(): array
{
    $m = [];
    foreach (q('SELECT subscription_id, company FROM subscription_companies ORDER BY company') as $r) $m[(int)$r['subscription_id']][] = $r['company'];
    return $m;
}

function sub_companies(array $sub, array $map): array
{
    return $map[(int)$sub['id']] ?? [($sub['company'] ?? '') !== '' ? $sub['company'] : 'General'];
}

function set_sub_companies(int $subId, array $companies): void
{
    run('DELETE FROM subscription_companies WHERE subscription_id = ?', [$subId]);
    foreach ($companies as $c) run('INSERT INTO subscription_companies (subscription_id, company) VALUES (?, ?)', [$subId, $c]);
}

/** Email domains that may sign in: the ones in config.php plus the ones saved on each company. */
function login_domains(): array
{
    $d = array_map('strtolower', (array)cfg('microsoft.allowed_domains', []));
    foreach (company_rows() as $c) foreach (explode(',', (string)$c['domains']) as $x) if (trim($x) !== '') $d[] = strtolower(trim($x));
    return array_values(array_unique($d));
}

/** URL of a person's picture, or null. */
function user_avatar(int $userId): ?string
{
    $id = val("SELECT id FROM files WHERE kind = 'avatar' AND ref_id = ? ORDER BY id DESC LIMIT 1", [$userId]);
    return $id ? 'api.php?r=file&id=' . (int)$id : null;
}
