<?php
declare(strict_types=1);

route('GET', 'finance', function (array $u) {
    require_perm('payments.view');
    finance_tick();
    return finance_overview() + ['lists' => finance_payment_lists(), 'can_confirm' => can_confirm_payments($u), 'can_mark_paid' => can_mark_paid($u), 'logos' => logo_map(),
        'methods' => q('SELECT id, label, kind, details FROM payment_methods WHERE active = 1 ORDER BY label'),
        'subscriptions' => with_companies(q("SELECT s.id, s.name, s.vendor, s.plan, s.company, s.seat_email, s.seats, s.unit_price, s.payment_method_id, (SELECT COUNT(*) FROM subscription_users su WHERE su.subscription_id = s.id) AS assigned_count, s.cost, s.currency, s.billing_cycle, s.auto_renew, s.renewal_date, s.status, pm.label AS method_label
                              FROM subscriptions s LEFT JOIN payment_methods pm ON pm.id = s.payment_method_id WHERE s.status <> 'cancelled' ORDER BY s.renewal_date IS NULL, s.renewal_date LIMIT 500"), 'id')];
});

function require_confirmer(array $u): void
{
    if (!can_confirm_payments($u)) throw new ApiError(403, 'forbidden');
}

route('POST', 'finance/confirm', function (array $u, array $in) {
    require_confirmer($u);
    payment_confirm($u, row_id($in), $in);
    return ['ok' => true];
});
route('POST', 'finance/paid', function (array $u, array $in) {
    if (!can_mark_paid($u)) throw new ApiError(403, 'forbidden');
    payment_mark_paid($u, row_id($in), $in);
    return ['ok' => true];
});

route('POST', 'subscription/method', function (array $u, array $in) {
    require_perm('subs.method');
    subscription_change_method($u, row_id($in), $in);
    return ['ok' => true];
});
route('POST', 'finance/cancel', function (array $u, array $in) {
    if (!in_array($u['role'], ['admin', 'finance'], true)) throw new ApiError(403, 'forbidden');
    payment_cancel($u, row_id($in), $in);
    return ['ok' => true];
});

/** Omar only. Puts confirmed (not yet paid) payments back to "due" and clears reminder flags. */
route('POST', 'finance/reset', function (array $u) {
    if ($u['role'] !== 'admin') throw new ApiError(403, 'forbidden');
    $n = run("UPDATE subscription_payments SET status = 'due', confirmed_by = NULL, confirmed_at = NULL WHERE status = 'confirmed'");
    run("UPDATE subscription_payments SET notified_3d = 0, notified_1d = 0 WHERE status = 'due'");
    audit('finance.reset', null, null, ['payments' => $n], $u);
    return ['ok' => true, 'count' => $n];
});

route('GET', 'finance/report', function (array $u, array $q) {
    require_perm('payments.view');
    $kind = ($q['kind'] ?? 'weekly') === 'monthly' ? 'monthly' : 'weekly';
    return report_data($kind);
});

/** Sends a report now to Omar, Ahmed and Saud. Admin or finance only. */
route('POST', 'finance/report/send', function (array $u, array $in) {
    require_perm('payments.manage');
    $kind = ($in['kind'] ?? 'weekly') === 'monthly' ? 'monthly' : 'weekly';
    $n = send_report($kind);
    audit('report.send', null, null, ['kind' => $kind, 'to' => $n], $u);
    return ['ok' => true, 'sent' => $n];
});
