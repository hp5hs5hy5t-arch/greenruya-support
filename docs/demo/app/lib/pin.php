<?php
declare(strict_types=1);
// Second step at sign-in: a 4-digit PIN that the IT administrator sets for each person.
// Stored only as a hash. Five wrong tries lock the account for 15 minutes. The PIN never goes into the activity log.

const PIN_MAX_FAILS = 5;
const PIN_LOCK_MINUTES = 15;
const PIN_STEP_SECONDS = 600;    // how long a person has to type the PIN after choosing their name

function pin_required(): bool { return (bool)cfg('security.pin_required', true); }

function pin_format_ok(string $pin): bool { return (bool)preg_match('/^[0-9]{4}$/', $pin); }

/** Refuses PINs that are easy to guess: 0000, 1111, 1234, 4321, 2580. */
function pin_is_weak(string $pin): bool
{
    if (preg_match('/^(\d)\1{3}$/', $pin)) return true;
    if (in_array($pin, ['1234', '4321', '0123', '3210', '2345', '5432', '3456', '6543', '4567', '7654', '5678', '8765', '6789', '9876', '2580', '1357', '2468'], true)) return true;
    return false;
}

function pin_state(array $row): string
{
    if (empty($row['pin_hash'])) return 'none';
    if (!empty($row['pin_locked_until']) && (string)$row['pin_locked_until'] > now()) return 'locked';
    return 'set';
}

/** Sets or clears (null) a person's PIN, and lifts any lock. */
function pin_store(int $userId, ?string $pin, array $actor): void
{
    update('users', $userId, [
        'pin_hash' => $pin === null ? null : password_hash($pin, PASSWORD_DEFAULT),
        'pin_set_at' => $pin === null ? null : now(), 'pin_fails' => 0, 'pin_locked_until' => null,
    ]);
    audit($pin === null ? 'user.pin_clear' : 'user.pin_set', 'user', $userId, [], $actor);
}

/** Checks one attempt. Returns ['ok'], ['none'], ['locked'] or ['wrong', triesLeft]. */
function pin_attempt(array $u, string $pin): array
{
    $row = one('SELECT pin_hash, pin_fails, pin_locked_until FROM users WHERE id = ?', [(int)$u['id']]);
    if (!$row || empty($row['pin_hash'])) return ['none'];
    if (!empty($row['pin_locked_until']) && (string)$row['pin_locked_until'] > now()) return ['locked'];
    if (password_verify($pin, (string)$row['pin_hash'])) {
        if ((int)$row['pin_fails'] || $row['pin_locked_until']) update('users', (int)$u['id'], ['pin_fails' => 0, 'pin_locked_until' => null]);
        return ['ok'];
    }
    usleep(400000);   // slows down guessing
    $fails = (int)$row['pin_fails'] + 1;
    if ($fails >= PIN_MAX_FAILS) {
        update('users', (int)$u['id'], ['pin_fails' => 0, 'pin_locked_until' => gmdate('Y-m-d H:i:s', time() + PIN_LOCK_MINUTES * 60)]);
        audit('auth.pin_locked', 'user', (int)$u['id'], ['minutes' => PIN_LOCK_MINUTES], $u);
        return ['locked'];
    }
    update('users', (int)$u['id'], ['pin_fails' => $fails]);
    audit('auth.pin_fail', 'user', (int)$u['id'], ['tries_left' => PIN_MAX_FAILS - $fails], $u);
    return ['wrong', PIN_MAX_FAILS - $fails];
}

/**
 * Called once the person is known (Microsoft confirmed it, or a name was chosen in the demo).
 * With PINs on, this only opens the PIN page. The portal session starts after the right PIN.
 */
function begin_sign_in(array $u): never
{
    $base = rtrim((string)cfg('app.url'), '/');
    if (!pin_required()) {
        login_user($u);
        header('Location: ' . $base . '/');
        exit;
    }
    start_session();
    session_regenerate_id(true);
    $_SESSION = ['pin_uid' => (int)$u['id'], 'pin_t0' => time(), 'pin_csrf' => bin2hex(random_bytes(24))];
    header('Location: ' . $base . '/auth/pin.php');
    exit;
}
