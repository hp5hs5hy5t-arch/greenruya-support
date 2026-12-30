<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib/bootstrap.php';
require ROOT . '/lib/ring.php';
security_headers();
header('Cache-Control: no-store');
start_session();

$base = rtrim((string)cfg('app.url'), '/') . '/';
$leave = function () use ($base): never {
    unset($_SESSION['pin_uid'], $_SESSION['pin_t0'], $_SESSION['pin_csrf']);
    header('Location: ' . $base);
    exit;
};

$uid = (int)($_SESSION['pin_uid'] ?? 0);
if (!$uid || time() - (int)($_SESSION['pin_t0'] ?? 0) > PIN_STEP_SECONDS) $leave();
$u = one('SELECT ' . USER_COLS . ' FROM users WHERE id = ? AND active = 1', [$uid]);
if (!$u) $leave();

$h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$asset = fn(string $p) => '../assets/' . $p . '?v=' . (is_file(dirname(__DIR__) . '/assets/' . $p) ? filemtime(dirname(__DIR__) . '/assets/' . $p) : 1);
$msg = [   // [English, Arabic]
    'format' => ['Type the 4 digits of your PIN.', 'اكتب أرقام الرقم السري الأربعة.'],
    'locked' => ['Too many wrong tries. This account is locked for ' . PIN_LOCK_MINUTES . ' minutes, or until the administrator sets a new PIN.', 'محاولات خاطئة كثيرة. الحساب مقفل ' . PIN_LOCK_MINUTES . ' دقيقة، أو حتى يحدد المسؤول رقمًا جديدًا.'],
];
$err = null; $left = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['pin_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) $leave();
    if (isset($_POST['cancel'])) $leave();
    $pin = (string)($_POST['pin'] ?? '');
    if (!pin_format_ok($pin)) $err = 'format';
    else {
        $r = pin_attempt($u, $pin);
        if ($r[0] === 'ok') { login_user($u); header('Location: ' . $base); exit; }
        if ($r[0] === 'locked') $err = 'locked';
        elseif ($r[0] === 'wrong') { $err = 'wrong'; $left = (int)$r[1]; }
    }
}
$state = pin_state((array)one('SELECT pin_hash, pin_locked_until FROM users WHERE id = ?', [$uid]));
if ($state === 'locked' && !$err) $err = 'locked';
$csrf = (string)$_SESSION['pin_csrf'];

echo '<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#122d09"><title>PIN · Green Ruya Support</title>'
    . '<link rel="icon" href="' . $asset('img/favicon.svg') . '" type="image/svg+xml"><link rel="stylesheet" href="' . $asset('css/support.css') . '"></head>';
?>
<body class="login-body">
<main class="login">
  <div class="login-art" aria-hidden="true"><?= ring_svg('static big') ?></div>
  <section class="login-card">
    <img class="login-logo l-en" src="<?= $asset('img/en-h-white.svg') ?>" alt="Green Ruya" height="64">
    <img class="login-logo l-ar" src="<?= $asset('img/ar-h-white.svg') ?>" alt="رؤية خضراء" height="64">
    <h1 class="l-en">Enter your PIN</h1>
    <h1 class="l-ar" lang="ar" dir="rtl">اكتب رقمك السري</h1>
    <p class="pin-who"><?= $h((string)$u['name']) ?><small><?= $h((string)$u['email']) ?></small></p>
    <?php if ($state === 'none'): ?>
      <p class="pin-nopin l-en">No PIN is set for this account yet. Ask the IT administrator (Omar) to set one, then sign in again.</p>
      <p class="pin-nopin l-ar" lang="ar" dir="rtl">لم يُحدد رقم سري لهذا الحساب بعد. اطلب من مسؤول التقنية (عمر) تحديده ثم ادخل مرة أخرى.</p>
    <?php else: ?>
      <?php if ($err === 'wrong'): ?>
        <p class="login-error" role="alert"><span class="l-en">Wrong PIN. <?= $left ?> <?= $left === 1 ? 'try' : 'tries' ?> left.</span><span class="l-ar" lang="ar" dir="rtl">الرقم غير صحيح. بقيت <?= $left ?> محاولات.</span></p>
      <?php elseif ($err): ?>
        <p class="login-error" role="alert"><span class="l-en"><?= $h($msg[$err][0]) ?></span><span class="l-ar" lang="ar" dir="rtl"><?= $h($msg[$err][1]) ?></span></p>
      <?php endif; ?>
      <?php if ($state !== 'locked'): ?>
      <form method="post" action="pin.php" class="pin-form" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label class="sr" for="pin"><span class="l-en">4-digit PIN</span><span class="l-ar" lang="ar" dir="rtl">الرقم السري المكوّن من 4 أرقام</span></label>
        <input class="pin-input" id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" minlength="4" autocomplete="off" autofocus required>
        <button class="ms-btn pin-go" type="submit"><span class="l-en">Continue</span><span class="l-ar" lang="ar" dir="rtl">متابعة</span></button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
    <form method="post" action="pin.php">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
      <button class="lang-btn" type="submit" name="cancel" value="1"><span class="l-en">Use another account</span><span class="l-ar" lang="ar" dir="rtl">حساب آخر</span></button>
    </form>
    <button class="lang-btn" id="lang" type="button"><span class="l-en" lang="ar">العربية</span><span class="l-ar">English</span></button>
  </section>
</main>
<script src="<?= $asset('js/login.js') ?>"></script>
<script src="<?= $asset('js/pin.js') ?>"></script>
<script type="module" src="../assets/js/demo-banner.js"></script></body></html>
