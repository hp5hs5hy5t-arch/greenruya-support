<?php
declare(strict_types=1);

// ---- finance report ---------------------------------------------------------

function fin_report_filters(array $q): array
{
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($q['from'] ?? '')) ? $q['from'] : days_from(today_ksa(), -90);
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($q['to'] ?? '')) ? $q['to'] : days_from(today_ksa(), 90);
    $status = in_array($q['status'] ?? '', ['due', 'confirmed', 'paid', 'cancelled'], true) ? $q['status'] : '';
    return ['from' => $from, 'to' => $to, 'status' => $status, 'company' => (string)($q['company'] ?? ''), 'vendor' => (string)($q['vendor'] ?? '')];
}

function fin_report(array $q): array
{
    finance_sync();
    $f = fin_report_filters($q);
    $where = ['p.due_date >= ?', 'p.due_date <= ?']; $p = [$f['from'], $f['to']];
    if ($f['status']) { $where[] = 'p.status = ?'; $p[] = $f['status']; }
    if ($f['company'] !== '') { $where[] = '(s.id IN (SELECT subscription_id FROM subscription_companies WHERE company = ?) OR (s.company = ? AND NOT EXISTS (SELECT 1 FROM subscription_companies x WHERE x.subscription_id = s.id)))'; array_push($p, $f['company'], $f['company']); }
    if ($f['vendor'] !== '') { $where[] = 's.vendor = ?'; $p[] = $f['vendor']; }
    $rows = q("SELECT p.id, s.id AS sid, p.due_date, p.amount, p.currency, p.status, p.reference, p.invoice_no, p.paid_at, p.confirmed_at, s.name, s.vendor, s.company, s.billing_cycle, s.seats,
               pm.label AS method_label, cu.name AS confirmed_name, pu.name AS paid_name,
               (SELECT COUNT(*) FROM files fl WHERE fl.kind = 'invoice' AND fl.ref_id = p.id) AS invoice_count
               FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
               LEFT JOIN users cu ON cu.id = p.confirmed_by LEFT JOIN users pu ON pu.id = p.paid_by
               WHERE " . implode(' AND ', $where) . ' ORDER BY p.due_date, p.id LIMIT 2000', $p);
    $rows = with_companies_report($rows);
    $tot = ['all' => 0.0, 'paid' => 0.0, 'open' => 0.0, 'cancelled' => 0.0];
    $by = ['vendor' => [], 'company' => [], 'month' => [], 'method' => []];
    foreach ($rows as &$r) {
        $sar = to_sar($r['amount'] ?? 0, $r['currency']); $r['amount_sar'] = $sar;
        $k = $r['status'] === 'paid' ? 'paid' : ($r['status'] === 'cancelled' ? 'cancelled' : 'open');
        $tot[$k] += $sar; if ($k !== 'cancelled') $tot['all'] += $sar;
        if ($k === 'cancelled') continue;
        foreach (['vendor' => $r['vendor'] ?: $r['name'], 'month' => substr($r['due_date'], 0, 7), 'method' => $r['method_label'] ?: '—'] as $dim => $name) {
            $by[$dim][$name] = ($by[$dim][$name] ?? 0) + $sar;
        }
        foreach ($r['companies'] as $c) $by['company'][$c] = ($by['company'][$c] ?? 0) + $sar / count($r['companies']);   // shared subscriptions are split equally
    }
    unset($r);
    $sum = function (array $m, bool $sortByValue = true) { $o = []; foreach ($m as $k => $v) $o[] = ['name' => (string)$k, 'total' => round($v, 2)]; usort($o, $sortByValue ? fn($a, $b) => $b['total'] <=> $a['total'] : fn($a, $b) => strcmp($a['name'], $b['name'])); return $o; };
    return ['filters' => $f, 'rows' => $rows, 'totals' => array_map(fn($v) => round($v, 2), $tot), 'currency' => 'SAR',
        'by_vendor' => $sum($by['vendor']), 'by_company' => $sum($by['company']), 'by_month' => $sum($by['month'], false), 'by_method' => $sum($by['method']),
        'options' => ['companies' => company_names(), 'vendors' => array_column(q("SELECT DISTINCT vendor FROM subscriptions WHERE vendor IS NOT NULL AND vendor <> '' ORDER BY vendor"), 'vendor')]];
}

function with_companies_report(array $rows): array
{
    foreach ($rows as &$r) $r['subscription_id'] = (int)$r['sid'];
    unset($r);
    return with_companies($rows);
}

function fin_report_csv(array $r): array
{
    $safe = fn($v) => ($v !== null && $v !== '' && strpos("=+-@\t\r", (string)$v[0]) !== false) ? "'" . $v : $v;
    $out = [['due_date', 'subscription', 'provider', 'company', 'cycle', 'seats', 'amount', 'currency', 'amount_sar', 'status', 'payment_method', 'reference', 'invoice_no', 'invoice_files', 'confirmed_by', 'paid_by', 'paid_at_riyadh']];
    foreach ($r['rows'] as $x) {
        $paid = $x['paid_at'] ? (new DateTimeImmutable($x['paid_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d H:i') : '';
        $out[] = [$x['due_date'], $safe($x['name']), $safe($x['vendor']), $safe($x['company']), $x['billing_cycle'], $x['seats'], $x['amount'], $x['currency'], $x['amount_sar'], $x['status'],
            $safe($x['method_label']), $safe($x['reference']), $safe($x['invoice_no']), $x['invoice_count'], $safe($x['confirmed_name']), $safe($x['paid_name']), $paid];
    }
    $out[] = []; $out[] = ['total_sar', $r['totals']['all'], 'paid_sar', $r['totals']['paid'], 'open_sar', $r['totals']['open']];
    return $out;
}

// ---- devices report --------------------------------------------------------

function dev_report(array $q): array
{
    $where = []; $p = [];
    foreach (['type' => DEVICE_TYPES, 'status' => DEVICE_STATUSES] as $k => $allowed) {
        if (!empty($q[$k]) && in_array($q[$k], $allowed, true)) { $where[] = "d.$k = ?"; $p[] = $q[$k]; }
    }
    if (!empty($q['company']) && is_string($q['company'])) { $where[] = 'u.company = ?'; $p[] = $q['company']; }
    if (!empty($q['q']) && is_string($q['q'])) {
        $where[] = "(d.make_model LIKE ? ESCAPE '\\' OR d.serial LIKE ? ESCAPE '\\' OR d.asset_tag LIKE ? ESCAPE '\\' OR u.name LIKE ? ESCAPE '\\')";
        $like = like_escape(mb_substr($q['q'], 0, 80)); array_push($p, $like, $like, $like, $like);
    }
    $rows = q("SELECT d.id, d.type, d.make_model, d.serial, d.asset_tag, d.status, d.os, d.purchase_date, d.warranty_end, d.accessories, u.name AS user_name, u.email AS user_email, u.company, u.department, u.location,
               (SELECT COUNT(*) FROM files f WHERE f.kind = 'device' AND f.ref_id = d.id) AS photo_count
               FROM devices d LEFT JOIN users u ON u.id = d.user_id" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY d.type, d.make_model, d.id LIMIT 3000', $p);
    $today = today_ksa(); $soon = days_from($today, 90);
    $count = function (callable $key) use ($rows) { $m = []; foreach ($rows as $r) { $k = $key($r); $m[$k] = ($m[$k] ?? 0) + 1; } arsort($m); $o = []; foreach ($m as $k => $v) $o[] = ['name' => (string)$k, 'count' => $v]; return $o; };
    $retired = fn($r) => $r['status'] === 'retired';
    return ['rows' => $rows, 'today' => $today,
        'totals' => ['devices' => count($rows), 'assigned' => count(array_filter($rows, fn($r) => $r['status'] === 'assigned')), 'in_stock' => count(array_filter($rows, fn($r) => $r['status'] === 'in_stock')),
            'repair' => count(array_filter($rows, fn($r) => $r['status'] === 'repair')),
            'warranty_soon' => count(array_filter($rows, fn($r) => !$retired($r) && $r['warranty_end'] && $r['warranty_end'] >= $today && $r['warranty_end'] <= $soon)),
            'warranty_out' => count(array_filter($rows, fn($r) => !$retired($r) && $r['warranty_end'] && $r['warranty_end'] < $today)),
            'no_photos' => count(array_filter($rows, fn($r) => !$retired($r) && !(int)$r['photo_count']))],
        'by_type' => $count(fn($r) => $r['type']), 'by_status' => $count(fn($r) => $r['status']), 'by_company' => $count(fn($r) => $r['company'] ?: '—'),
        'options' => ['companies' => company_names()]];
}

function dev_report_csv(array $r): array
{
    $safe = fn($v) => ($v !== null && $v !== '' && strpos("=+-@\t\r", (string)$v[0]) !== false) ? "'" . $v : $v;
    $out = [['type', 'make_model', 'serial', 'asset_tag', 'status', 'assigned_to', 'email', 'company', 'department', 'location', 'os', 'purchase_date', 'warranty_end', 'accessories', 'photos']];
    foreach ($r['rows'] as $x) $out[] = [$x['type'], $safe($x['make_model']), $safe($x['serial']), $safe($x['asset_tag']), $x['status'], $safe($x['user_name']), $safe($x['user_email']), $safe($x['company']),
        $safe($x['department']), $safe($x['location']), $safe($x['os']), $x['purchase_date'], $x['warranty_end'], $safe($x['accessories']), $x['photo_count']];
    return $out;
}

// ---- email -----------------------------------------------------------------

function report_mail(string $title, string $titleAr, array $lines, string $csvName, array $csvRows): array
{
    $html = '<div style="font-family:Arial,sans-serif;max-width:640px;margin:auto;color:#263022"><div style="background:#122d09;color:#fff;padding:18px 24px;font-size:18px">Green Ruya Support</div>'
        . '<div style="padding:24px;border:1px solid #e8e8e8;border-top:0"><h2 style="margin:0 0 4px">' . esc_html($title) . '</h2><p dir="rtl" style="margin:0 0 16px">' . esc_html($titleAr) . '</p><p>'
        . implode('<br>', array_map('esc_html', $lines)) . '</p><p>CSV attached / الملف مرفق (CSV)</p></div></div>';
    return ['[Green Ruya Support] ' . $title, $html, $title . "\n" . implode("\n", $lines),
        [['name' => $csvName, 'mime' => 'text/csv', 'data' => csv_string($csvRows)]]];
}

function queue_report_mail(string $to, array $m): void { $GLOBALS['MAIL_QUEUE'][] = [$to, $m[0], $m[1], $m[2], $m[3]]; }

function devices_scheduled_report(): int
{
    $r = dev_report([]);
    $t = $r['totals'];
    $m = report_mail('Monthly devices report', 'تقرير الأجهزة الشهري',
        ["Devices: {$t['devices']}  /  الأجهزة", "Assigned: {$t['assigned']}  /  مسلّمة", "In stock: {$t['in_stock']}  /  بالمخزون", "Warranty ends within 90 days: {$t['warranty_soon']}  /  ضمان ينتهي خلال 90 يومًا"],
        'devices-' . $r['today'] . '.csv', dev_report_csv($r));
    $n = 0;
    foreach (q("SELECT email FROM users WHERE role IN ('admin','assets','gm') AND active = 1") as $u) { queue_report_mail($u['email'], $m); $n++; }
    return $n;
}
