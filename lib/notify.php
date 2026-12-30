<?php
declare(strict_types=1);

function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/**
 * In-app notification plus email, in English and Arabic.
 * $link is a route inside the app, for example "/request/12".
 */
function notify(array $userIds, string $kind, string $en, string $ar, string $link, ?int $exceptUserId = null, array $attachments = []): void
{
    $userIds = array_values(array_unique(array_map('intval', $userIds)));
    foreach ($userIds as $uid) {
        if ($uid === $exceptUserId) continue;
        $u = one('SELECT id, email, name, active FROM users WHERE id = ?', [$uid]);
        if (!$u || !(int)$u['active']) continue;
        insert('notifications', [
            'user_id' => $uid, 'kind' => $kind, 'title_en' => mb_substr($en, 0, 300), 'title_ar' => mb_substr($ar, 0, 300),
            'link' => $link, 'created_at' => now(),
        ]);
        $url = rtrim((string)cfg('app.url'), '/') . '/#' . $link;
        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#263022">'
            . '<div style="background:#122d09;color:#fff;padding:18px 24px;font-size:18px">Green Ruya Support</div>'
            . '<div style="padding:24px;border:1px solid #e8e8e8;border-top:0">'
            . '<p style="font-size:16px;line-height:1.6;margin:0 0 12px">' . esc_html($en) . '</p>'
            . '<p dir="rtl" style="font-size:16px;line-height:1.9;margin:0 0 24px">' . esc_html($ar) . '</p>'
            . '<a href="' . esc_html($url) . '" style="background:#122d09;color:#fff;text-decoration:none;padding:12px 24px;border-radius:99px;display:inline-block">Open / فتح</a>'
            . '</div></div>';
        // Emails wait until the request finishes, so a rolled-back action never sends mail.
        $GLOBALS['MAIL_QUEUE'][] = [$u['email'], '[Green Ruya Support] ' . $en, $html, "$en\n$ar\n$url", $attachments];
    }
}

function flush_mail_queue(): void
{
    $queue = $GLOBALS['MAIL_QUEUE'] ?? [];
    $GLOBALS['MAIL_QUEUE'] = [];
    if (!$queue) return;
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    foreach ($queue as [$to, $subject, $html, $text, $att]) {
        try { send_mail($to, $subject, $html, $text, $att ?? []); } catch (Throwable $e) { app_log('error', 'mail queue: ' . $e->getMessage()); }
    }
}

/** Ids of every active user holding $role. */
function users_with_role(string $role): array
{
    return array_map('intval', array_column(q('SELECT id FROM users WHERE role = ? AND active = 1', [$role]), 'id'));
}
