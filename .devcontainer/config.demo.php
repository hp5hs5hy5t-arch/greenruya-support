<?php
// Demo configuration for GitHub Codespaces. Sample data only, no real secrets. Not for production.
$name = getenv('CODESPACE_NAME');
$domain = getenv('GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN') ?: 'app.github.dev';
$url = $name ? "https://{$name}-8099.{$domain}" : 'http://127.0.0.1:8099';

return [
    'app' => ['name' => 'Green Ruya Support', 'url' => $url, 'env' => 'local', 'trust_proxy' => (bool)$name, 'session_hours' => 8],
    'db' => ['driver' => 'sqlite', 'path' => __DIR__ . '/storage/demo.sqlite'],
    'microsoft' => ['tenant_id' => 'demo', 'client_id' => 'demo', 'client_secret' => 'demo', 'allowed_domains' => ['greenruya.com', 'ovapac.com', 'noorpath.com'], 'auto_provision' => true],
    'staff' => [
        'omar@ovapac.com'            => ['role' => 'admin',   'name' => 'Omar Ali',        'company' => 'OVA', 'pin_hash' => '$2y$10$1peYjRvGAodkC8hIIttXEezWO92hY7pDGGXSJsM5bAs75j0jJc2Ty'],
        'farah@greenruya.com'        => ['role' => 'assets',  'name' => 'Farah',           'company' => 'Green Ruya'],
        'a.abdallah@greenruya.com'   => ['role' => 'finance', 'name' => 'Ahmed Abdallah',  'company' => 'Green Ruya'],
        'saud@greenruya.com'         => ['role' => 'gm',      'name' => 'Saud Abalkhail',  'company' => 'Green Ruya'],
    ],
    'companies' => ['Green Ruya', 'OVA', 'Noor Path', 'General'],
    'domain_company' => ['greenruya.com' => 'Green Ruya', 'ovapac.com' => 'OVA', 'noorpath.com' => 'Noor Path'],
    'workflow' => ['default' => ['admin', 'assets', 'finance']],
    'admin_can_override_steps' => false,
    'mail' => ['enabled' => false, 'transport' => 'mail', 'from' => 'support@greenruya.com', 'from_name' => 'Green Ruya Support', 'smtp' => []],
    'currencies' => ['SAR', 'USD', 'EUR', 'AED'],
    'fx_to_sar' => ['SAR' => 1.0, 'USD' => 3.75, 'EUR' => 4.10, 'AED' => 1.02],
    // Every sign-in asks for a 4-digit PIN. Omar's first PIN is stored as a hash (never as digits). He sets the others in Admin > Users.
    'security' => ['pin_required' => true],
    'dev_login' => true,   // lets you pick a person to sign in as; only works when app.env is "local"
];
