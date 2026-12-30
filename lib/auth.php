<?php
declare(strict_types=1);

const USER_COLS = 'id, email, name, role, active, company, preferred_name, department, job_title, employee_no, phone, location, m365_license, last_login, created_at';

function current_user(): ?array
{
    if (isset($GLOBALS['CURRENT_USER'])) return $GLOBALS['CURRENT_USER'];
    start_session();
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return null;
    $u = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ?', [(int)$id]);
    if (!$u || !(int)$u['active']) {
        $_SESSION = [];
        return null;
    }
    return $GLOBALS['CURRENT_USER'] = $u;
}

function login_user(array $u): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 't0' => time(), 'csrf' => bin2hex(random_bytes(24))];
    run('UPDATE users SET last_login = ? WHERE id = ?', [now(), $u['id']]);
    $GLOBALS['CURRENT_USER'] = $u;
    audit('auth.login', 'user', (int)$u['id'], [], $u);
}

function logout_user(): void
{
    $u = current_user();
    if ($u) audit('auth.logout', 'user', (int)$u['id'], [], $u);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) throw new ApiError(403, 'csrf');
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
    if (!in_array($site, ['same-origin', 'none'], true)) throw new ApiError(403, 'csrf');
}

/**
 * Finds or creates the user for a verified company email.
 * Fixed staff emails always receive their configured role.
 */
function user_for_email(string $email, string $name, ?string $oid): ?array
{
    $email = strtolower(trim($email));
    $staff = cfg('staff', [])[$email] ?? null;
    $u = one('SELECT ' . USER_COLS . ' FROM users WHERE email = ?', [$email]);
    if (!$u) {
        if (!$staff && !cfg('microsoft.auto_provision', true)) return null;
        $id = insert('users', [
            'email' => $email, 'name' => $name ?: ($staff['name'] ?? $email),
            'role' => $staff['role'] ?? 'employee', 'company' => $staff['company'] ?? company_for_email($email),
            'active' => 1, 'ms_oid' => $oid, 'created_at' => now(),
        ]);
        $u = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ?', [$id]);
        audit('user.provision', 'user', $id, ['email' => $email, 'role' => $u['role']], $u);
    } else {
        $upd = [];
        if ($name && $name !== $u['name']) $upd['name'] = $name;
        if ($oid) $upd['ms_oid'] = $oid;
        if (empty($u['company']) && ($c = company_for_email($email))) $upd['company'] = $c;
        if ($upd) { update('users', (int)$u['id'], $upd); $u = array_merge($u, $upd); }
    }
    return (int)$u['active'] ? $u : null;
}
