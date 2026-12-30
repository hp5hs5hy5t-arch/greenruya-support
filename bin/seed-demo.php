<?php
declare(strict_types=1);
// Adds sample employees, devices and payment methods for trying the portal. Refuses to run outside local mode.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/lib/bootstrap.php';
if (cfg('app.env') !== 'local') { fwrite(STDERR, "Demo data is only for app.env = local.\n"); exit(1); }
install_schema(); seed_staff();
$people = [
  ['layla@greenruya.com', 'Layla Hassan', 'Marketing', 'Brand Manager', 'GR-0101', '+966 50 111 2233', 'Riyadh HQ', 'Microsoft 365 Business Standard'],
  ['khalid@greenruya.com', 'Khalid Nasser', 'Operations', 'Site Coordinator', 'GR-0102', '+966 55 444 5566', 'Jeddah', 'Microsoft 365 Business Basic'],
];
foreach ($people as [$email, $name, $dept, $title, $no, $phone, $loc, $lic]) {
    if (!one('SELECT id FROM users WHERE email = ?', [$email])) {
        insert('users', ['email' => $email, 'name' => $name, 'role' => 'employee', 'active' => 1, 'department' => $dept, 'job_title' => $title,
            'employee_no' => $no, 'phone' => $phone, 'location' => $loc, 'm365_license' => $lic, 'created_at' => now()]);
    }
}
if (!val('SELECT COUNT(*) FROM payment_methods')) {
    foreach ([['Company Visa', 'card', 'Visa ending 4242'], ['Operations bank account', 'bank', 'Transfer, account nickname OPS-1'], ['Vendor invoice', 'invoice', null]] as [$l, $k, $d]) {
        insert('payment_methods', ['label' => $l, 'kind' => $k, 'details' => $d, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
}
$layla = one("SELECT id FROM users WHERE email = 'layla@greenruya.com'");
if (!val('SELECT COUNT(*) FROM devices')) {
    insert('devices', ['user_id' => $layla['id'], 'type' => 'laptop', 'make_model' => 'Dell Latitude 5440', 'serial' => 'DL5440-8841', 'asset_tag' => 'GR-LT-0007', 'status' => 'assigned', 'os' => 'Windows 11 Pro', 'purchase_date' => '2025-03-10', 'warranty_end' => '2028-03-10', 'created_at' => now(), 'updated_at' => now()]);
    insert('devices', ['user_id' => null, 'type' => 'monitor', 'make_model' => 'Dell P2425H', 'serial' => 'P2425-1120', 'asset_tag' => 'GR-MN-0021', 'status' => 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
}
if (!val('SELECT COUNT(*) FROM subscriptions')) {
    $pm = array_column(q('SELECT id, label FROM payment_methods'), 'id', 'label');
    $visa = $pm['Company Visa'] ?? null; $bank = $pm['Operations bank account'] ?? null; $inv = $pm['Vendor invoice'] ?? null;
    $d = fn(int $n) => days_from(today_ksa(), $n);
    // name, vendor, plan, company, cost, currency, cycle, due offset (days from today), method, seat
    $rows = [
        ['Microsoft 365 Business Standard', 'Microsoft', 'Business Standard', 'Green Ruya', 940.80, 'SAR', 'monthly', 1, $visa, null, 20, 47.04],
        ['Microsoft 365 Business Basic', 'Microsoft', 'Business Basic', 'OVA', 225.00, 'SAR', 'monthly', 15, $visa, null, 10, 22.50],
        ['Microsoft Teams Phone', 'Microsoft', 'Standard', 'OVA', 310.00, 'SAR', 'monthly', 12, $visa, null],
        ['GoDaddy Domains', 'GoDaddy', 'Domain bundle', 'Green Ruya', 780.00, 'SAR', 'annual', 40, $bank, null],
        ['GoDaddy Hosting', 'GoDaddy', 'Economy cPanel', 'Green Ruya', 1450.00, 'SAR', 'annual', 6, $bank, null],
        ['LinkedIn Sales Navigator', 'LinkedIn', 'Core', 'OVA', 340.00, 'SAR', 'monthly', 2, $visa, null],
        ['Salla Store', 'Salla', 'Plus', 'Green Ruya', 299.00, 'SAR', 'monthly', 9, $inv, null],
        ['Canva Teams', 'Canva', 'Teams', 'Noor Path', 210.00, 'SAR', 'monthly', -3, $visa, null],
        ['WeTransfer Pro', 'WeTransfer', 'Pro', 'General', 23.60, 'USD', 'monthly', 20, $visa, null],
        ['1Password Business', '1Password', 'Business', 'General', 120.00, 'SAR', 'monthly', 5, $visa, null],
    ];
    foreach ($rows as $row) {
        [$n, $v, $pl, $co, $c, $cur, $cy, $off, $m, $seat, $seats, $unit] = array_pad($row, 12, null);
        $sid = insert('subscriptions', ['user_id' => null, 'company' => $co, 'seat_email' => $seat, 'name' => $n, 'vendor' => $v, 'plan' => $pl, 'seats' => $seats, 'unit_price' => $unit, 'cost' => $c, 'currency' => $cur,
            'billing_cycle' => $cy, 'auto_renew' => 1, 'payment_method_id' => $m, 'start_date' => $d(-200), 'renewal_date' => $d($off), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        if ($seats && $pl === 'Business Standard') foreach (['layla@greenruya.com', 'khalid@greenruya.com'] as $em) run('INSERT INTO subscription_users (subscription_id, user_id) VALUES (?, (SELECT id FROM users WHERE email = ?))', [$sid, $em]);
    }
}
echo "Demo data ready.\n";
