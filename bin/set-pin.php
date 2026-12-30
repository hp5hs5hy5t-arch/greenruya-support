<?php
declare(strict_types=1);
// Usage: php bin/set-pin.php person@company.com
// Sets the 4-digit sign-in PIN of one person. Use it for the first administrator, or if every administrator is locked out.
// It asks for the PIN, so the digits stay out of the shell history. Add --hash to print a hash for config.php instead of changing the database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/lib/bootstrap.php';

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => $a !== '--hash'));
$hashOnly = in_array('--hash', $argv, true);
$email = strtolower(trim((string)($args[0] ?? '')));
if (!$hashOnly && $email === '') { fwrite(STDERR, "Usage: php bin/set-pin.php person@company.com   (or: php bin/set-pin.php --hash)\n"); exit(1); }

$ask = function (string $label): string {
    fwrite(STDOUT, $label);
    $tty = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && trim((string)@shell_exec('stty -g 2>/dev/null')) !== '';
    if ($tty) @shell_exec('stty -echo');
    $v = trim((string)fgets(STDIN));
    if ($tty) { @shell_exec('stty echo'); fwrite(STDOUT, "\n"); }
    return $v;
};
$pin = $ask('New 4-digit PIN: ');
if (!pin_format_ok($pin)) { fwrite(STDERR, "The PIN must be exactly 4 digits.\n"); exit(1); }
if (pin_is_weak($pin)) { fwrite(STDERR, "That PIN is too easy to guess (for example 1234 or 1111). Choose another.\n"); exit(1); }
if ($ask('Repeat the PIN:  ') !== $pin) { fwrite(STDERR, "The two PINs are different.\n"); exit(1); }

if ($hashOnly) { echo password_hash($pin, PASSWORD_DEFAULT), "\n"; exit(0); }
install_schema();
$u = one('SELECT ' . USER_COLS . ' FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
if (!$u) { fwrite(STDERR, "No account with that email. Run php bin/install.php first, or check the address.\n"); exit(1); }
pin_store((int)$u['id'], $pin, ['id' => null, 'email' => 'cli', 'name' => 'command line']);
echo "PIN set for {$u['name']} ({$u['email']}).\n";
