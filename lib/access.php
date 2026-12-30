<?php
declare(strict_types=1);

const ROLES = ['employee', 'admin', 'assets', 'finance', 'gm'];

/**
 * Who may do what. admin = Omar (super admin), assets = Farah, finance = Ahmed, gm = Saud.
 * The GM can read everything except tickets and cannot approve anything.
 */
const PERMS = [
    'requests.view_all' => ['admin', 'assets', 'finance', 'gm'],
    'devices.view'      => ['admin', 'assets', 'gm'],
    'devices.manage'    => ['admin', 'assets'],
    'subs.view'         => ['admin', 'finance', 'gm'],
    'subs.manage'       => ['admin'],
    'subs.method'       => ['admin', 'finance'],
    'reports.finance'   => ['admin', 'finance', 'gm'],
    'reports.devices'   => ['admin', 'assets', 'gm'],
    'payments.view'     => ['admin', 'finance', 'gm'],
    'payments.manage'   => ['admin', 'finance'],
    'finance.confirm'   => ['finance'],
    'employees.view'    => ['admin', 'assets', 'finance', 'gm'],
    'tickets.view_all'  => ['admin'],
    'tickets.manage'    => ['admin'],
    'users.manage'      => ['admin'],
    'audit.view'        => ['admin'],
];

function can(string $perm, ?array $user = null): bool
{
    $user = $user ?? ($GLOBALS['CURRENT_USER'] ?? null);
    return $user && in_array($user['role'], PERMS[$perm] ?? [], true);
}

function require_perm(string $perm): void
{
    if (!can($perm)) throw new ApiError(403, 'forbidden');
}

function permission_map(array $user): array
{
    $m = [];
    foreach (array_keys(PERMS) as $p) $m[$p] = can($p, $user);
    return $m;
}

/**
 * Only Finance confirms and marks payments. If the company has no active Finance user, the admin covers it.
 */
/** Only Omar (admin) records that a payment was made and attaches the invoice. */
function can_mark_paid(?array $user = null): bool
{
    $user = $user ?? ($GLOBALS['CURRENT_USER'] ?? null);
    return $user && $user['role'] === 'admin';
}

function can_confirm_payments(?array $user = null): bool
{
    $user = $user ?? ($GLOBALS['CURRENT_USER'] ?? null);
    if (!$user) return false;
    if (can('finance.confirm', $user)) return true;
    return $user['role'] === 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role = 'finance' AND active = 1") === 0;
}
