<?php
declare(strict_types=1);

route('GET', 'report/finance', function (array $u, array $q) { require_perm('reports.finance'); return fin_report($q); });
route('GET', 'report/finance/export', function (array $u, array $q) {
    require_perm('reports.finance');
    audit('report.export', 'finance', null, ['filters' => fin_report_filters($q)], $u);
    return ['__csv' => fin_report_csv(fin_report($q)), 'filename' => 'finance-report-' . gmdate('Ymd') . '.csv'];
});
route('POST', 'report/finance/email', function (array $u, array $in) {
    require_perm('reports.finance');
    $r = fin_report($in); $t = $r['totals'];
    $f = $r['filters'];
    queue_report_mail($u['email'], report_mail("Finance report {$f['from']} to {$f['to']}", "تقرير المالية من {$f['from']} إلى {$f['to']}",
        ["Total: {$t['all']} SAR  /  الإجمالي", "Paid: {$t['paid']} SAR  /  المدفوع", "Open: {$t['open']} SAR  /  المتبقي"], 'finance-report-' . gmdate('Ymd') . '.csv', fin_report_csv($r)));
    audit('report.email', 'finance', null, ['to' => $u['email']], $u);
    return ['ok' => true];
});

route('GET', 'report/devices', function (array $u, array $q) { require_perm('reports.devices'); return dev_report($q); });
route('GET', 'report/devices/export', function (array $u, array $q) {
    require_perm('reports.devices');
    audit('report.export', 'devices', null, [], $u);
    return ['__csv' => dev_report_csv(dev_report($q)), 'filename' => 'devices-report-' . gmdate('Ymd') . '.csv'];
});
route('POST', 'report/devices/email', function (array $u, array $in) {
    require_perm('reports.devices');
    $r = dev_report($in); $t = $r['totals'];
    queue_report_mail($u['email'], report_mail('Devices report', 'تقرير الأجهزة',
        ["Devices: {$t['devices']}  /  الأجهزة", "Assigned: {$t['assigned']}  /  مسلّمة", "In stock: {$t['in_stock']}  /  بالمخزون"], 'devices-report-' . gmdate('Ymd') . '.csv', dev_report_csv($r)));
    audit('report.email', 'devices', null, ['to' => $u['email']], $u);
    return ['ok' => true];
});
