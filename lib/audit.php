<?php
declare(strict_types=1);

/** Writes one row to audit_log. Never throws: a logging failure must not block the action. */
function audit(string $action, ?string $entity = null, ?int $entityId = null, array $detail = [], ?array $user = null): void
{
    try {
        $user = $user ?? ($GLOBALS['CURRENT_USER'] ?? null);
        insert('audit_log', [
            'at' => now(),
            'user_id' => $user['id'] ?? null,
            'user_email' => $user['email'] ?? ($detail['email'] ?? null),
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'detail' => $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'ip' => client_ip(),
            'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200),
        ]);
    } catch (Throwable $e) {
        app_log('error', 'audit failed: ' . $e->getMessage());
    }
}

/** Compact before/after diff for edits. */
function diff_fields(array $before, array $after, array $keys): array
{
    $d = [];
    foreach ($keys as $k) {
        if (($before[$k] ?? null) != ($after[$k] ?? null)) $d[$k] = [$before[$k] ?? null, $after[$k] ?? null];
    }
    return $d;
}
