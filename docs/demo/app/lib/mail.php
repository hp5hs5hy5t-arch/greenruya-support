<?php
declare(strict_types=1);

function mail_clean(string $s): string { return trim(preg_replace('/[\r\n]+/', ' ', $s)); }

function mail_subject_enc(string $s): string { return '=?UTF-8?B?' . base64_encode(mail_clean($s)) . '?='; }

/** Sends one email. Records the outcome in email_log. Returns true on success. */
/** $attachments: list of ['name' => ..., 'mime' => ..., 'data' => raw bytes]. */
function send_mail(string $to, string $subject, string $html, string $text, array $attachments = []): bool
{
    $to = mail_clean($to);
    if (!cfg('mail.enabled')) {
        insert('email_log', ['to_email' => $to, 'subject' => mb_substr($subject, 0, 300), 'status' => 'skipped', 'error' => 'mail disabled', 'created_at' => now()]);
        return false;
    }
    $from = mail_clean((string)cfg('mail.from'));
    $fromName = mail_clean((string)cfg('mail.from_name', 'Green Ruya Support'));
    $boundary = 'gr_' . bin2hex(random_bytes(8));
    $headers = [
        'From: ' . mail_subject_enc($fromName) . " <$from>",
        'To: <' . $to . '>',
        'Subject: ' . mail_subject_enc($subject),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . (parse_url((string)cfg('app.url'), PHP_URL_HOST) ?: 'localhost') . '>',
        'MIME-Version: 1.0',
        $attachments ? "Content-Type: multipart/mixed; boundary=\"{$boundary}m\"" : "Content-Type: multipart/alternative; boundary=\"$boundary\"",
    ];
    $alt = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$boundary--\r\n";
    if ($attachments) {
        $body = "--{$boundary}m\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n" . $alt;
        foreach ($attachments as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$a['name']);
            $body .= "\r\n--{$boundary}m\r\nContent-Type: {$a['mime']}; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n"
                . chunk_split(base64_encode((string)$a['data']));
        }
        $body .= "--{$boundary}m--\r\n";
    } else {
        $body = $alt;
    }
    try {
        if (cfg('mail.transport') === 'smtp') {
            smtp_send((array)cfg('mail.smtp'), $from, $to, implode("\r\n", $headers) . "\r\n\r\n" . $body);
        } else {
            $h = array_filter($headers, fn($x) => !str_starts_with($x, 'To:') && !str_starts_with($x, 'Subject:'));
            if (!mail($to, mail_subject_enc($subject), $body, implode("\r\n", $h))) throw new RuntimeException('mail() returned false');
        }
        insert('email_log', ['to_email' => $to, 'subject' => mb_substr($subject, 0, 300), 'status' => 'sent', 'error' => null, 'created_at' => now()]);
        return true;
    } catch (Throwable $e) {
        app_log('error', 'mail failed', ['to' => $to, 'err' => $e->getMessage()]);
        insert('email_log', ['to_email' => $to, 'subject' => mb_substr($subject, 0, 300), 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 400), 'created_at' => now()]);
        return false;
    }
}

function smtp_read($fp): array
{
    $code = 0; $lines = [];
    while (($line = fgets($fp, 1024)) !== false) {
        $lines[] = rtrim($line);
        $code = (int)substr($line, 0, 3);
        if (strlen($line) < 4 || $line[3] !== '-') break;
    }
    return [$code, implode("\n", $lines)];
}

function smtp_cmd($fp, ?string $cmd, array $ok): string
{
    if ($cmd !== null) fwrite($fp, $cmd . "\r\n");
    [$code, $text] = smtp_read($fp);
    if (!in_array($code, $ok, true)) throw new RuntimeException('SMTP error ' . $code . ': ' . substr($text, 0, 160));
    return $text;
}

function smtp_send(array $c, string $from, string $to, string $message): void
{
    $host = (string)($c['host'] ?? ''); $port = (int)($c['port'] ?? 587); $sec = (string)($c['security'] ?? 'tls');
    $fp = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $en, $es, 15);
    if (!$fp) throw new RuntimeException("SMTP connect failed: $es");
    stream_set_timeout($fp, 15);
    try {
        smtp_cmd($fp, null, [220]);
        $ehlo = 'EHLO ' . (parse_url((string)cfg('app.url'), PHP_URL_HOST) ?: 'localhost');
        smtp_cmd($fp, $ehlo, [250]);
        if ($sec === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS failed');
            smtp_cmd($fp, $ehlo, [250]);
        }
        if (!empty($c['user'])) {
            smtp_cmd($fp, 'AUTH LOGIN', [334]);
            smtp_cmd($fp, base64_encode((string)$c['user']), [334]);
            smtp_cmd($fp, base64_encode((string)($c['pass'] ?? '')), [235]);
        }
        smtp_cmd($fp, "MAIL FROM:<$from>", [250]);
        smtp_cmd($fp, "RCPT TO:<$to>", [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);
        $msg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $message));
        fwrite($fp, str_replace("\n", "\r\n", $msg) . "\r\n.\r\n");
        smtp_cmd($fp, null, [250]);
        smtp_cmd($fp, 'QUIT', [221]);
    } finally {
        fclose($fp);
    }
}
