<?php
declare(strict_types=1);
require dirname(__DIR__) . '/lib/bootstrap.php';
require ROOT . '/lib/ring.php';
security_headers();
header('Cache-Control: no-store');

$user = current_user();
$app = rtrim((string)cfg('app.url'), '/');
$asset = fn(string $p) => 'assets/' . $p . '?v=' . (is_file(__DIR__ . '/assets/' . $p) ? filemtime(__DIR__ . '/assets/' . $p) : 1);
$h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

function page_head(string $title, callable $asset): void
{
    echo '<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#122d09">'
        . '<title>' . htmlspecialchars($title) . '</title>'
        . '<link rel="icon" href="' . $asset('img/favicon.svg') . '" type="image/svg+xml">'
        . '<link rel="apple-touch-icon" href="' . $asset('img/apple-touch-icon.png') . '">'
        . '<link rel="stylesheet" href="' . $asset('css/support.css') . '">';
}

if ($user) {
    page_head('Green Ruya Support', $asset);
    ?>
<meta name="csrf" content="<?= $h(csrf_token()) ?>"></head>
<body class="app-body">
<div id="app"><div class="splash"><?= ring_svg('splash-ring') ?></div></div>
<noscript><p class="noscript">JavaScript is required. / يلزم تفعيل جافاسكربت.</p></noscript>
<script type="module" src="<?= $asset('js/app.js') ?>"></script>
<script type="module" src="assets/js/demo-banner.js"></script></body></html>
    <?php
    exit;
}

// ---- signed-out: login page -------------------------------------------------
$errors = [
    'denied'   => ['Sign-in was cancelled.', 'تم إلغاء تسجيل الدخول.'],
    'expired'  => ['The sign-in took too long. Please try again.', 'استغرق تسجيل الدخول وقتًا طويلًا. حاول مرة أخرى.'],
    'state'    => ['The sign-in could not be verified. Please try again.', 'تعذر التحقق من تسجيل الدخول. حاول مرة أخرى.'],
    'token'    => ['Microsoft did not confirm the sign-in. Please try again.', 'لم تؤكد مايكروسوفت تسجيل الدخول. حاول مرة أخرى.'],
    'email'    => ['No email address came back from Microsoft.', 'لم يصل بريد إلكتروني من مايكروسوفت.'],
    'domain'   => ['Use your company email (Green Ruya, OVA or Noor Path).', 'استخدم بريد الشركة (Green Ruya أو OVA أو Noor Path).'],
    'inactive' => ['This account is not active. Contact IT support.', 'هذا الحساب غير مفعّل. تواصل مع الدعم التقني.'],
];
$err = $errors[(string)($_GET['error'] ?? '')] ?? null;
$dev = cfg('app.env') === 'local' && cfg('dev_login');

page_head('Sign in · Green Ruya Support', $asset);
?>
</head>
<body class="login-body">
<main class="login">
  <div class="login-art" aria-hidden="true"><?= ring_svg('static big') ?></div>
  <section class="login-card">
    <img class="login-logo l-en" src="<?= $asset('img/en-h-white.svg') ?>" alt="Green Ruya" height="64">
    <img class="login-logo l-ar" src="<?= $asset('img/ar-h-white.svg') ?>" alt="رؤية خضراء" height="64">
    <h1 class="l-en">IT Support</h1>
    <h1 class="l-ar" lang="ar" dir="rtl">الدعم التقني</h1>
    <p class="l-en">Request a purchase or subscription, raise a ticket and follow both in one place.</p>
    <p class="l-ar" lang="ar" dir="rtl">اطلب شراء أو اشتراكًا، وافتح تذكرة، وتابع الاثنين من مكان واحد.</p>
    <?php if ($err): ?>
      <p class="login-error" role="alert"><span class="l-en"><?= $h($err[0]) ?></span><span class="l-ar" lang="ar" dir="rtl"><?= $h($err[1]) ?></span></p>
    <?php endif; ?>
    <a class="ms-btn" href="auth/login.php">
      <span class="ms-logo" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
      <span class="l-en">Sign in with Microsoft</span><span class="l-ar" lang="ar" dir="rtl">الدخول بحساب مايكروسوفت</span>
    </a>
    <p class="login-note l-en">Use your company email.</p>
    <p class="login-note l-ar" lang="ar" dir="rtl">استخدم بريد الشركة.</p>
    <?php if ($dev): ?>
      <form class="dev-box" method="post" action="auth/dev.php">
        <strong>Demo: choose who to sign in as. Every sign-in asks for a 4-digit PIN. Only Omar has one at first; he sets the others in Admin &gt; Users.<br><span dir="rtl" lang="ar">تجربة: اختر الشخص الذي تدخل باسمه. كل دخول يطلب رقمًا سريًا. لعمر وحده رقم في البداية، وهو يحدد أرقام الباقين من الإدارة &gt; المستخدمون.</span></strong>
        <div>
        <?php foreach (q('SELECT id, name, email, role FROM users WHERE active = 1 ORDER BY role, name') as $u): ?>
          <button name="id" value="<?= (int)$u['id'] ?>" type="submit"><?= $h($u['name']) ?> <small><?= $h($u['role']) ?></small></button>
        <?php endforeach; ?>
        </div>
      </form>
    <?php endif; ?>
    <button class="lang-btn" id="lang" type="button"><span class="l-en" lang="ar">العربية</span><span class="l-ar">English</span></button>
  </section>
</main>
<script src="<?= $asset('js/login.js') ?>"></script>
<script type="module" src="assets/js/demo-banner.js"></script></body></html>
