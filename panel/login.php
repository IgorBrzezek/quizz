<?php
declare(strict_types=1);

/**
 * panel/login.php - sign-in page for the administration panel.
 *
 * All interface strings are provided in English as the base language and are
 * translated through the shared i18n dictionaries (quizz_*.lang).
 */

require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');
require_once __DIR__ . '/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');

function quiz_login_safe_next($next): string
{
    $next = is_string($next) ? trim($next) : '';
    $allowed = [
        'configurator.php',
        'edit.php',
        'stats.php',
        'convert.php',
        '../qlist/qlist.php',
    ];
    return in_array($next, $allowed, true) ? $next : 'configurator.php';
}

function quiz_login_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$next = quiz_login_safe_next($_GET['next'] ?? $_POST['next'] ?? '');

if (quiz_admin_is_logged_in()) {
    header('Location: ' . $next);
    exit;
}

$error = '';
$username = '';
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $csrf = $_POST['csrf'] ?? '';

    $throttle = quiz_admin_throttle($clientIp);

    if (!empty($throttle['blocked'])) {
        $mins = max(1, (int)ceil(((int)$throttle['retryAfter']) / 60));
        $error = __t('login.error_throttled', ['minutes' => $mins], 'Too many failed sign-in attempts. Try again in about {minutes} min.');
    } elseif (!quiz_admin_csrf_check($csrf)) {
        $error = __t('login.error_csrf', [], 'Your sign-in session has expired. Refresh the page and try again.');
    } elseif ($username === '' || $password === '') {
        $error = __t('login.error_missing', [], 'Enter your username and password.');
    } elseif (!quiz_admin_login($username, $password)) {
        $after = quiz_admin_throttle($clientIp, false);
        if (!empty($after['blocked'])) {
            $mins = max(1, (int)ceil(((int)$after['retryAfter']) / 60));
            $error = __t('login.error_throttled', ['minutes' => $mins], 'Too many failed sign-in attempts. Try again in about {minutes} min.');
        } else {
            $error = __t('login.error_invalid', [], 'Invalid username or password.');
        }
        usleep(400000);
    } else {
        quiz_admin_throttle($clientIp, true);
        header('Location: ' . $next);
        exit;
    }
}

$csrf = quiz_admin_csrf_token();
$loggedOut = isset($_GET['loggedout']);
$lang = I18nManager::getLanguage();
$languages = I18nManager::$supportedLanguages;
?>
<!DOCTYPE html>
<html lang="<?= quiz_login_h(strtolower($lang)) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= quiz_login_h(__t('login.page_title', [], 'Administration panel - sign in')) ?></title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="../images/favicon-32x32.png">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0f172a;color:#e2e8f0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
.card{width:100%;max-width:420px;background:#fff;color:#0f172a;border-radius:8px;box-shadow:0 20px 50px rgba(0,0,0,.45);padding:32px}
.lang-row{display:flex;justify-content:flex-end;margin:-8px 0 10px}
.lang-row select{width:auto;max-width:100%;padding:6px 8px;font-size:.85rem;background:#f8fafc;border:1px solid #94a3b8;border-radius:4px;color:#0f172a}
h1{font-size:1.35rem;margin:0 0 6px}
p.sub{margin:0 0 22px;color:#475569;font-size:.9rem}
label{display:block;font-weight:700;font-size:.85rem;margin:16px 0 6px}
input{width:100%;padding:11px 12px;border:1px solid #94a3b8;border-radius:4px;font-size:1rem;background:#f8fafc;color:#0f172a}
input:focus{outline:2px solid #2563eb;outline-offset:1px;background:#fff}
button{width:100%;margin-top:22px;padding:12px;border:0;border-radius:4px;background:#1d4ed8;color:#fff;font-size:1rem;font-weight:700;cursor:pointer}
button:hover{background:#1e40af}
.error{margin:0 0 8px;padding:10px 12px;background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;border-radius:4px;font-size:.9rem}
.ok{margin:0 0 8px;padding:10px 12px;background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46;border-radius:4px;font-size:.9rem}
</style>
</head>
<body>
<form class="card" method="post" action="login.php">
  <div class="lang-row">
    <select id="loginLang" aria-label="<?= quiz_login_h(__t('common.language', [], 'Language')) ?>" onchange="quizLoginChangeLanguage(this.value)">
      <?php foreach ($languages as $code => $info): ?>
        <option value="<?= quiz_login_h($code) ?>"<?= $code === $lang ? ' selected' : '' ?>><?= quiz_login_h(($info['native'] ?? $code) . ' (' . $code . ')') ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <h1><?= quiz_login_h(__t('login.title', [], 'Quiz administration panel')) ?></h1>
  <p class="sub"><?= quiz_login_h(__t('login.subtitle', [], 'Instructor access only.')) ?></p>
  <?php if ($loggedOut): ?>
    <div class="ok"><?= quiz_login_h(__t('login.logged_out', [], 'You have been signed out.')) ?></div>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="error"><?= quiz_login_h($error) ?></div>
  <?php endif; ?>
  <input type="hidden" name="lang" value="<?= quiz_login_h($lang) ?>">
  <input type="hidden" name="csrf" value="<?= quiz_login_h($csrf) ?>">
  <input type="hidden" name="next" value="<?= quiz_login_h($next) ?>">
  <label for="username"><?= quiz_login_h(__t('login.username', [], 'Username')) ?></label>
  <input type="text" id="username" name="username" autocomplete="username" required maxlength="80" value="<?= quiz_login_h($username) ?>">
  <label for="password"><?= quiz_login_h(__t('login.password', [], 'Password')) ?></label>
  <input type="password" id="password" name="password" autocomplete="current-password" required>
  <button type="submit"><?= quiz_login_h(__t('login.submit', [], 'Sign in')) ?></button>
</form>
<script>
function quizLoginChangeLanguage(lang) {
  var u = new window.URL(window.location.href);
  u.searchParams.set('lang', lang);
  u.searchParams.set('next', <?= json_encode($next) ?>);
  window.location.href = u.toString();
}
</script>
</body>
</html>
