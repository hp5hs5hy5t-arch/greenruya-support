<?php
// Copy this file to config.php and fill it in. Never commit config.php.
return [
    'app' => [
        'name'      => 'Green Ruya Support',
        'url'       => 'https://support.greenruya.com',   // no trailing slash
        'env'       => 'production',                       // 'production' or 'local'
        'trust_proxy' => false,                            // true if behind a proxy that sets X-Forwarded-Proto
        'session_hours' => 8,
    ],

    // SQLite works with no setup. For MySQL/MariaDB use the second block.
    'db' => [
        'driver' => 'sqlite',
        'path'   => __DIR__ . '/storage/support.sqlite',
        // 'driver' => 'mysql', 'host' => '127.0.0.1', 'name' => 'gr_support',
        // 'user' => 'gr_support', 'pass' => '...', 'charset' => 'utf8mb4',
    ],

    // Microsoft Entra ID (Azure AD) app registration, "Web" platform.
    // Redirect URI to register:  <app.url>/auth/callback.php
    'microsoft' => [
        'tenant_id'     => 'YOUR-TENANT-ID',
        'client_id'     => 'YOUR-APP-CLIENT-ID',
        'client_secret' => 'YOUR-CLIENT-SECRET-VALUE',
        'allowed_domains' => ['greenruya.com', 'ovapac.com', 'noorpath.com'],            // company email domains
        'auto_provision'  => true,                         // create an employee record on first sign-in
    ],

    // Sign-in PIN. After Microsoft confirms who the person is, they type a 4-digit PIN that Omar set for them (Admin > Users > PIN).
    // Omar's first PIN: run `php bin/set-pin.php omar@ovapac.com` after install. Omar can turn PINs off in System > Security.
    'security' => ['pin_required' => true],

    // Fixed roles. Anyone signing in with one of these emails gets that role.
    // Everyone else is an ordinary employee. Roles can be changed later in Admin > Users.
    'staff' => [
        'omar@ovapac.com'            => ['role' => 'admin',   'name' => 'Omar Ali',        'company' => 'OVA'],
        'farah@greenruya.com'        => ['role' => 'assets',  'name' => 'Farah',           'company' => 'Green Ruya'],
        'a.abdallah@greenruya.com'   => ['role' => 'finance', 'name' => 'Ahmed Abdallah',  'company' => 'Green Ruya'],
        'saud@greenruya.com'         => ['role' => 'gm',      'name' => 'Saud Abalkhail',  'company' => 'Green Ruya'],
    ],

    // Companies in the group. The first install creates them in the database. After that, Omar manages them in
    // Admin > Companies: name, email domains and logo. These two lists are only the starting point.
    'companies' => ['Green Ruya', 'OVA', 'Noor Path', 'Huraira World', 'Dar Heritage', 'General'],
    // New people get the company that matches their email domain (Admin > Companies has the same setting).
    'domain_company' => ['greenruya.com' => 'Green Ruya', 'ovapac.com' => 'OVA', 'noorpath.com' => 'Noor Path'],

    // Approval chain per request category. Order matters: each step must approve before the next.
    // admin = Omar, assets = Farah, finance = Ahmed.
    'workflow' => [
        'default' => ['admin', 'assets', 'finance'],
        // 'software' => ['admin', 'finance'],   // example: skip the assets step for software
    ],
    // If true the admin can act on any step. Off by default so each level really signs off.
    'admin_can_override_steps' => false,

    'mail' => [
        'enabled'   => false,
        'transport' => 'mail',            // 'mail' (PHP mail()) or 'smtp'
        'from'      => 'support@greenruya.com',
        'from_name' => 'Green Ruya Support',
        'smtp' => ['host' => 'smtp.office365.com', 'port' => 587, 'security' => 'tls', // tls | ssl | none
                   'user' => '', 'pass' => ''],
    ],

    'currencies' => ['SAR', 'USD', 'EUR', 'AED'],
    // Approximate rates used only to total different currencies in the finance charts.
    'fx_to_sar' => ['SAR' => 1.0, 'USD' => 3.75, 'EUR' => 4.10, 'AED' => 1.02],

    // Local testing only. Shows a "sign in as" picker. Ignored unless app.env is 'local'.
    'dev_login' => false,
];
