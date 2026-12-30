<?php
declare(strict_types=1);

const CYCLE_MONTHS = ['monthly' => 1, 'quarterly' => 3, 'annual' => 12, 'one_time' => 0];

function today_ksa(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d'); }
function days_from(string $date, int $n): string { return (new DateTimeImmutable($date))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d'); }
function days_between(string $from, string $to): int { return (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a'); }

/** Adds billing months without spilling into the next month (31 Jan + 1 month = 28 Feb). */
function add_cycle(string $date, string $cycle): ?string
{
    $m = CYCLE_MONTHS[$cycle] ?? 0;
    if ($m === 0) return null;
    [$y, $mo, $d] = array_map('intval', explode('-', $date));
    $t = $mo - 1 + $m;
    $y += intdiv($t, 12); $mo = $t % 12 + 1;
    $d = min($d, (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}

function to_sar($amount, string $cur): float
{
    $rate = (float)(cfg('fx_to_sar', [])[$cur] ?? 1.0);
    return round((float)$amount * $rate, 2);
}

/** Cost per month in SAR. Yearly plans are divided by 12, quarterly by 3. One-time items count as 0. */
function monthly_equiv(array $s): float
{
    $m = CYCLE_MONTHS[$s['billing_cycle']] ?? 0;
    return $m ? round(to_sar($s['cost'] ?? 0, $s['currency'] ?? 'SAR') / $m, 2) : 0.0;
}

function finance_viewer_ids(): array
{
    return array_map('intval', array_column(q("SELECT id FROM users WHERE role IN ('admin','finance','gm') AND active = 1"), 'id'));
}

function sub_label(array $s): string { return trim(($s['vendor'] ? $s['vendor'] . ' · ' : '') . $s['name']); }

/** Makes sure every active subscription that is due within 30 days (or late) has a payment row. */
function finance_sync(): void
{
    $limit = days_from(today_ksa(), 30);
    $rows = q("SELECT s.* FROM subscriptions s WHERE s.status = 'active' AND s.renewal_date IS NOT NULL AND s.renewal_date <= ?
               AND NOT EXISTS (SELECT 1 FROM subscription_payments p WHERE p.subscription_id = s.id AND p.due_date = s.renewal_date)
               AND NOT EXISTS (SELECT 1 FROM payment_skips k WHERE k.subscription_id = s.id AND k.due_date = s.renewal_date)", [$limit]);
    foreach ($rows as $s) {
        try {
            insert('subscription_payments', ['subscription_id' => $s['id'], 'due_date' => $s['renewal_date'], 'amount' => $s['cost'], 'currency' => $s['currency'],
                'status' => 'due', 'payment_method_id' => null, 'created_at' => now()]);
        } catch (PDOException $e) { /* another request created it first */ }
    }
}

/** Reminders: 3 days before a payment date and again 1 day before if still unconfirmed. Runs at most every 10 minutes unless forced. */
function finance_tick(bool $force = false): int
{
    $last = (string)val("SELECT v FROM kv WHERE k = 'finance_tick'");
    if (!$force && $last !== '' && time() - (int)$last < 600) return 0;
    run("DELETE FROM kv WHERE k = 'finance_tick'"); insert_kv('finance_tick', (string)time());
    finance_sync();
    $today = today_ksa(); $sent = 0;
    $finance = users_with_role('finance') ?: users_with_role('admin');
    $rows = q("SELECT p.*, s.name, s.vendor, s.company FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id
               WHERE p.status IN ('due','confirmed') AND s.status = 'active' AND p.due_date <= ?", [days_from($today, 3)]);
    foreach ($rows as $p) {
        $left = days_between($today, $p['due_date']);
        $what = sub_label($p) . ' (' . number_format((float)$p['amount'], 2) . ' ' . $p['currency'] . ')';
        if ($left >= 0 && !(int)$p['notified_3d'] && cfg('reminders.d3', true)) {
            notify($finance, 'finance.reminder', "Payment in $left day(s): $what, due {$p['due_date']}", "دفعة بعد $left يوم: {$what}، تستحق في {$p['due_date']}", '/finance');
            run('UPDATE subscription_payments SET notified_3d = 1 WHERE id = ?', [$p['id']]); $sent++;
        }
        if ($left <= 1 && $p['status'] === 'due' && !(int)$p['notified_1d']) {
            if ($left >= 0 && cfg('reminders.d1', true)) {
                notify($finance, 'finance.confirm', "Confirm payment now: $what, due {$p['due_date']}", "أكّد الدفعة الآن: {$what}، تستحق في {$p['due_date']}", '/finance');
                $sent++;
            }
            run('UPDATE subscription_payments SET notified_1d = 1 WHERE id = ?', [$p['id']]);
        }
    }
    return $sent;
}

function insert_kv(string $k, string $v): void { run('INSERT INTO kv (k, v) VALUES (?, ?)', [$k, $v]); }

// ---- actions -----------------------------------------------------------------

function load_payment(int $id): array
{
    $p = one('SELECT p.*, s.name, s.vendor, s.billing_cycle, s.renewal_date AS sub_next FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id WHERE p.id = ?', [$id]);
    if (!$p) throw new ApiError(404, 'not_found');
    return $p;
}

function payment_confirm(array $u, int $id, array $in): void
{
    $e = [];
    $pmId = in_int($in, 'payment_method_id', 1, PHP_INT_MAX, $e);
    if ($pmId && !one('SELECT id FROM payment_methods WHERE id = ? AND active = 1', [$pmId])) $e['payment_method_id'] = 'invalid';
    $ref = in_str($in, 'reference', 1, 120, $e, false);
    if ($ref && preg_match('/\d[\d \-]{11,}\d/', $ref)) $e['reference'] = 'no_full_numbers';
    $comment = in_str($in, 'comment', 1, 1000, $e, false);
    fail_if($e);
    tx(function () use ($u, $id, $pmId, $ref, $comment) {
        $p = load_payment($id);
        $n = run("UPDATE subscription_payments SET status = 'confirmed', payment_method_id = ?, reference = ?, comment = ?, confirmed_by = ?, confirmed_at = ? WHERE id = ? AND status = 'due'",
            [$pmId, $ref, $comment, $u['id'], now(), $id]);
        if ($n !== 1) throw new ApiError(409, 'not_pending');
        $prev = (int)val('SELECT payment_method_id FROM subscriptions WHERE id = ?', [$p['subscription_id']]);
        run('UPDATE subscriptions SET payment_method_id = ?, updated_at = ? WHERE id = ?', [$pmId, now(), $p['subscription_id']]);
        audit('payment.confirm', 'payment', $id, ['subscription' => sub_label($p), 'due' => $p['due_date'], 'payment_method_id' => $pmId, 'reference' => $ref, 'comment' => $comment], $u);
        $m = one('SELECT label FROM payment_methods WHERE id = ?', [$pmId]);
        $what = sub_label($p);
        // Omar pays and attaches the invoice. Saud is told. If Finance picked another method than the one on file, Omar hears about that too.
        notify(users_with_role('admin'), 'finance.pay_now', "Pay now: $what (due {$p['due_date']}), confirmed by {$u['name']} for {$m['label']}. Attach the invoice when done.",
            "ادفع الآن: {$what} (تستحق {$p['due_date']})، أكّدها {$u['name']} عبر {$m['label']}. أرفق الفاتورة بعد الدفع.", '/finance', (int)$u['id']);
        notify(users_with_role('gm'), 'finance.confirmed', "{$u['name']} confirmed the payment for $what (due {$p['due_date']}) by {$m['label']}",
            "أكّد {$u['name']} دفعة {$what} (تستحق {$p['due_date']}) عبر {$m['label']}", '/finance', (int)$u['id']);
        if ($prev && $prev !== $pmId) notify_method_change($u, $p, $prev, $pmId);
    });
}

function notify_method_change(array $u, array $sub, int $from, int $to): void
{
    $a = (string)val('SELECT label FROM payment_methods WHERE id = ?', [$from]);
    $b = (string)val('SELECT label FROM payment_methods WHERE id = ?', [$to]);
    $what = sub_label($sub);
    audit('subscription.method_change', 'subscription', (int)($sub['subscription_id'] ?? $sub['id']), ['from' => $a, 'to' => $b], $u);
    notify(users_with_role('admin'), 'finance.method_changed', "{$u['name']} changed the payment method of $what from $a to $b", "غيّر {$u['name']} طريقة دفع {$what} من {$a} إلى {$b}", '/finance', (int)$u['id']);
}

/** Finance changes the payment method of a subscription. Omar is told. */
function subscription_change_method(array $u, int $subId, array $in): void
{
    $e = [];
    $pmId = in_int($in, 'payment_method_id', 1, PHP_INT_MAX, $e);
    if ($pmId && !one('SELECT id FROM payment_methods WHERE id = ? AND active = 1', [$pmId])) $e['payment_method_id'] = 'invalid';
    fail_if($e);
    tx(function () use ($u, $subId, $pmId) {
        $s = one('SELECT * FROM subscriptions WHERE id = ?', [$subId]);
        if (!$s) throw new ApiError(404, 'not_found');
        $prev = (int)$s['payment_method_id'];
        if ($prev === $pmId) return;
        run('UPDATE subscriptions SET payment_method_id = ?, updated_at = ? WHERE id = ?', [$pmId, now(), $subId]);
        run("UPDATE subscription_payments SET payment_method_id = ? WHERE subscription_id = ? AND status = 'due'", [$pmId, $subId]);
        notify_method_change($u, $s, $prev ?: 0, $pmId);
    });
}

/** Omar records the payment. An invoice file must be attached first. Finance gets the invoice by email. */
function payment_mark_paid(array $u, int $id, array $in = []): void
{
    $e = [];
    $invNo = in_str($in, 'invoice_no', 1, 80, $e, false);
    fail_if($e);
    tx(function () use ($u, $id, $invNo) {
        $p = load_payment($id);
        if ($p['status'] !== 'confirmed') throw new ApiError(409, 'not_confirmed');
        $files = q("SELECT * FROM files WHERE kind = 'invoice' AND ref_id = ? ORDER BY id", [$id]);
        if (!$files) throw new ApiError(422, 'validation', ['invoice' => 'required']);
        $n = run("UPDATE subscription_payments SET status = 'paid', invoice_no = ?, paid_by = ?, paid_at = ? WHERE id = ? AND status = 'confirmed'", [$invNo, $u['id'], now(), $id]);
        if ($n !== 1) throw new ApiError(409, 'not_confirmed');
        // The next payment date moves forward from the date that was just paid.
        $next = add_cycle($p['due_date'], $p['billing_cycle']);
        if ($p['sub_next'] === $p['due_date']) run('UPDATE subscriptions SET renewal_date = ?, updated_at = ? WHERE id = ?', [$next, now(), $p['subscription_id']]);
        audit('payment.paid', 'payment', $id, ['subscription' => sub_label($p), 'due' => $p['due_date'], 'next' => $next, 'invoice_no' => $invNo, 'files' => count($files)], $u);
        $what = sub_label($p);
        $en = "Paid: $what, due {$p['due_date']}" . ($invNo ? ", invoice $invNo" : '') . ($next ? ". Next date $next." : '.');
        $ar = "تم الدفع: $what، استحقاق {$p['due_date']}" . ($invNo ? "، فاتورة $invNo" : '') . ($next ? ". التاريخ القادم $next." : '.');
        $att = array_map('file_attachment', $files);
        notify(users_with_role('finance'), 'finance.paid', $en . ' The invoice is attached.', $ar . ' الفاتورة مرفقة.', '/finance', (int)$u['id'], $att);
        notify(users_with_role('gm'), 'finance.paid', $en, $ar, '/finance', (int)$u['id']);
    });
}

function payment_cancel(array $u, int $id, array $in): void
{
    $e = [];
    $comment = in_str($in, 'comment', 1, 1000, $e, false);
    fail_if($e);
    tx(function () use ($u, $id, $comment) {
        $p = load_payment($id);
        $n = run("UPDATE subscription_payments SET status = 'cancelled', comment = ? WHERE id = ? AND status IN ('due','confirmed')", [$comment, $id]);
        if ($n !== 1) throw new ApiError(409, 'not_pending');
        run("UPDATE subscriptions SET status = 'cancelled', updated_at = ? WHERE id = ?", [now(), $p['subscription_id']]);
        audit('payment.cancel', 'payment', $id, ['subscription' => sub_label($p), 'comment' => $comment], $u);
        notify(finance_viewer_ids(), 'finance.cancelled', "Subscription cancelled: " . sub_label($p), "تم إلغاء الاشتراك: " . sub_label($p), '/finance', (int)$u['id']);
    });
}

// ---- numbers for the charts and reports -----------------------------------------

function finance_overview(): array
{
    finance_sync();
    $today = today_ksa();
    $subs = q("SELECT s.*, pm.label AS method_label FROM subscriptions s LEFT JOIN payment_methods pm ON pm.id = s.payment_method_id WHERE s.status = 'active'");
    $by = ['provider' => [], 'company' => [], 'method' => []];
    $monthly = 0.0; $dueWeek = ['sum' => 0.0, 'count' => 0]; $dueMonth = ['sum' => 0.0, 'count' => 0]; $overdue = 0;
    $top = [];
    $first = new DateTimeImmutable(substr($today, 0, 7) . '-01');
    $series = [];
    for ($i = 0; $i < 12; $i++) $series[$first->modify("+$i month")->format('Y-m')] = ['scheduled' => 0.0, 'paid' => 0.0];

    $cmap = sub_company_map();
    foreach ($subs as $s) {
        $eq = monthly_equiv($s);
        $monthly += $eq;
        $cos = sub_companies($s, $cmap);
        $parts = [['provider', $s['vendor'] ?: $s['name'], $eq], ['method', $s['method_label'] ?: '', $eq]];
        foreach ($cos as $c) $parts[] = ['company', $c, $eq / count($cos)];   // shared subscriptions are split equally
        foreach ($parts as [$k, $name, $v]) {
            $by[$k][$name] ??= ['name' => $name, 'monthly' => 0.0, 'count' => 0];
            $by[$k][$name]['monthly'] = round($by[$k][$name]['monthly'] + $v, 2); $by[$k][$name]['count']++;
        }
        $top[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'vendor' => $s['vendor'], 'plan' => $s['plan'], 'company' => implode(' + ', $cos), 'monthly' => $eq,
            'yearly' => round($eq * 12, 2), 'cycle' => $s['billing_cycle']];
        $d = $s['renewal_date'];
        if (!$d) continue;
        $amt = to_sar($s['cost'] ?? 0, $s['currency']);
        if ($d < $today) $overdue++;
        elseif ($d <= days_from($today, 7)) { $dueWeek['sum'] += $amt; $dueWeek['count']++; }
        if ($d >= $today && $d <= days_from($today, 30)) { $dueMonth['sum'] += $amt; $dueMonth['count']++; }
        // scheduled payments by month, late ones count in the current month
        $cur = $d < $first->format('Y-m-d') ? $first->format('Y-m-d') : $d;
        $guard = 0;
        while ($cur && substr($cur, 0, 7) <= array_key_last($series) && $guard++ < 40) {
            if (isset($series[substr($cur, 0, 7)])) $series[substr($cur, 0, 7)]['scheduled'] += $amt;
            $cur = add_cycle($cur, $s['billing_cycle']);
        }
    }
    foreach (q("SELECT p.amount, p.currency, p.paid_at FROM subscription_payments p WHERE p.status = 'paid' AND p.paid_at >= ?", [gmdate('Y-m-01', strtotime('-5 months'))]) as $p) {
        $k = substr($p['paid_at'], 0, 7);
        $series[$k] ??= ['scheduled' => 0.0, 'paid' => 0.0];
        $series[$k]['paid'] += to_sar($p['amount'], $p['currency']);
    }
    ksort($series);
    $fin = function (array $m) { $m = array_values($m); usort($m, fn($a, $b) => $b['monthly'] <=> $a['monthly']); return $m; };
    usort($top, fn($a, $b) => $b['monthly'] <=> $a['monthly']);
    $methods = $fin($by['method']);
    foreach ($methods as &$m) if ($m['name'] === '') $m['name'] = null;
    return [
        'stats' => ['monthly_total' => round($monthly, 2), 'annual_run_rate' => round($monthly * 12, 2), 'active' => count($subs), 'overdue' => $overdue,
            'due_week' => ['sum' => round($dueWeek['sum'], 2), 'count' => $dueWeek['count']], 'due_month' => ['sum' => round($dueMonth['sum'], 2), 'count' => $dueMonth['count']]],
        'by_provider' => $fin($by['provider']), 'by_company' => $fin($by['company']), 'by_method' => $methods,
        'series' => array_map(fn($k, $v) => ['month' => $k, 'scheduled' => round($v['scheduled'], 2), 'paid' => round($v['paid'], 2)], array_keys($series), array_values($series)),
        'top' => array_slice($top, 0, 5), 'currency' => 'SAR',
    ];
}

/** Adds `companies` (list) and a printable `company` ("OVA + Noor Path") to rows that carry a subscription id. */
function with_companies(array $rows, string $idKey = 'subscription_id'): array
{
    $map = sub_company_map();
    foreach ($rows as &$r) {
        $cos = sub_companies(['id' => $r[$idKey], 'company' => $r['company'] ?? null], $map);
        $r['companies'] = $cos; $r['company'] = implode(' + ', $cos);
    }
    return $rows;
}

function finance_payment_lists(): array
{
    finance_sync();
    $today = today_ksa();
    $base = "SELECT p.*, s.name, s.vendor, s.plan, s.company, s.billing_cycle, s.auto_renew, s.seat_email, s.seats, s.unit_price, (SELECT COUNT(*) FROM files f WHERE f.kind = 'invoice' AND f.ref_id = p.id) AS invoice_count, pm.label AS method_label, cu.name AS confirmed_name, pu.name AS paid_name
             FROM subscription_payments p JOIN subscriptions s ON s.id = p.subscription_id
             LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN users cu ON cu.id = p.confirmed_by LEFT JOIN users pu ON pu.id = p.paid_by";
    $open = q("$base WHERE p.status IN ('due','confirmed') ORDER BY p.due_date");
    $open = with_companies($open);
    $out = ['confirm' => [], 'passed' => [], 'upcoming' => []];
    foreach ($open as $p) {
        if ($p['due_date'] < $today) $out['passed'][] = $p;
        elseif ($p['due_date'] <= days_from($today, 1) && $p['status'] === 'due') $out['confirm'][] = $p;
        else $out['upcoming'][] = $p;
    }
    $out['history'] = with_companies(q("$base WHERE p.status IN ('paid','cancelled') ORDER BY p.id DESC LIMIT 60"));
    $out['today'] = $today;
    return $out;
}

/** Content of the weekly and monthly emails and of the Reports tab. */
function report_data(string $kind): array
{
    $o = finance_overview(); $today = today_ksa();
    $days = $kind === 'weekly' ? 7 : 31;
    $lists = finance_payment_lists();
    $due = array_values(array_filter(array_merge($lists['passed'], $lists['confirm'], $lists['upcoming']), fn($p) => $p['due_date'] <= days_from($today, $days)));
    return ['kind' => $kind, 'today' => $today, 'stats' => $o['stats'], 'by_provider' => array_slice($o['by_provider'], 0, 8), 'by_company' => $o['by_company'],
        'due' => array_map(fn($p) => ['label' => sub_label($p), 'company' => $p['company'], 'due_date' => $p['due_date'], 'amount' => $p['amount'], 'currency' => $p['currency'],
            'status' => $p['due_date'] < $today ? 'passed' : $p['status'], 'method' => $p['method_label']], $due)];
}

function report_email(array $r): array
{
    $title = $r['kind'] === 'weekly' ? 'Weekly finance report' : 'Monthly finance report';
    $ar = $r['kind'] === 'weekly' ? 'التقرير المالي الأسبوعي' : 'التقرير المالي الشهري';
    $st = $r['stats'];
    $rows = '';
    $text = "$title ({$r['today']})\n$ar\n\nMonthly total: " . number_format($st['monthly_total'], 2) . " SAR / الإجمالي الشهري\nOverdue: {$st['overdue']} / متأخرة\n\n";
    foreach ($r['due'] as $d) {
        $rows .= '<tr><td style="padding:6px 10px;border-top:1px solid #e8e8e8">' . esc_html($d['label']) . '</td><td style="padding:6px 10px;border-top:1px solid #e8e8e8">' . esc_html($d['due_date'])
            . '</td><td style="padding:6px 10px;border-top:1px solid #e8e8e8;text-align:end">' . number_format((float)$d['amount'], 2) . ' ' . esc_html($d['currency']) . '</td></tr>';
        $text .= "- {$d['label']}  {$d['due_date']}  " . number_format((float)$d['amount'], 2) . " {$d['currency']}\n";
    }
    $html = '<div style="font-family:Arial,sans-serif;max-width:640px;margin:auto;color:#263022"><div style="background:#122d09;color:#fff;padding:18px 24px;font-size:18px">Green Ruya Support</div>'
        . '<div style="padding:24px;border:1px solid #e8e8e8;border-top:0"><h2 style="margin:0 0 4px">' . $title . '</h2><p dir="rtl" style="margin:0 0 16px">' . $ar . '</p>'
        . '<p>Monthly total / الإجمالي الشهري: <b>' . number_format($st['monthly_total'], 2) . ' SAR</b><br>Due in 7 days / مستحق خلال 7 أيام: <b>' . number_format($st['due_week']['sum'], 2) . ' SAR</b> (' . $st['due_week']['count'] . ')<br>'
        . 'Overdue / متأخرة: <b>' . $st['overdue'] . '</b></p><table style="width:100%;border-collapse:collapse;font-size:14px">' . $rows . '</table></div></div>';
    return ['[Green Ruya Support] ' . $title, $html, $text];
}

/** Emails the report to every active admin, finance and GM user. Returns how many recipients. */
function send_report(string $kind): int
{
    [$subject, $html, $text] = report_email(report_data($kind));
    $days = $kind === 'weekly' ? 7 : 31;
    $csv = fin_report_csv(fin_report(['from' => days_from(today_ksa(), -$days), 'to' => days_from(today_ksa(), $days)]));
    $att = [['name' => "finance-$kind-" . today_ksa() . '.csv', 'mime' => 'text/csv', 'data' => csv_string($csv)]];
    $n = 0;
    foreach (q("SELECT email FROM users WHERE role IN ('admin','finance','gm') AND active = 1") as $r) {
        $GLOBALS['MAIL_QUEUE'][] = [$r['email'], $subject, $html, $text, $att];   // sent after the request, like every other email
        $n++;
    }
    return $n;
}

/** Called by the daily cron job (bin/cron.php). Sends the reminders, and the weekly or monthly report when it is due. */
function cron_run(): array
{
    $tz = new DateTimeZone('Asia/Riyadh');
    $nowKsa = new DateTimeImmutable('now', $tz);
    $out = ['reminders' => finance_tick(true), 'weekly' => 0, 'monthly' => 0, 'devices' => 0];
    $key = fn(string $k) => (string)val('SELECT v FROM kv WHERE k = ?', [$k]);
    $mark = function (string $k, string $v) { run('DELETE FROM kv WHERE k = ?', [$k]); insert_kv($k, $v); };
    $day = $nowKsa->format('Y-m-d');
    $mark('cron_last', gmdate('c'));
    if ($nowKsa->format('w') === '0' && $key('weekly_sent') !== $day && cfg('reports.weekly', true)) { $out['weekly'] = send_report('weekly'); $mark('weekly_sent', $day); }
    if ($nowKsa->format('j') === '1' && $key('monthly_sent') !== $day) { if (cfg('reports.monthly', true)) $out['monthly'] = send_report('monthly'); if (cfg('reports.devices', true)) $out['devices'] = devices_scheduled_report(); $mark('monthly_sent', $day); }
    return $out;
}
