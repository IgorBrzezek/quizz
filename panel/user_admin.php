<?php
declare(strict_types=1);

/**
 * panel/user_admin.php - secure administrator account settings endpoint.
 *
 * Only a signed-in administrator can read or change the single panel account.
 * Every state-changing request requires the session CSRF token and is limited
 * by the same IP-based throttle that protects the sign-in form.
 */

require_once dirname(__DIR__) . '/i18n.php';
I18nManager::init('EN');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

require_once __DIR__ . '/auth.php';
quiz_admin_require_api();

if (!function_exists('user_admin_response')) {
    function user_admin_response(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('user_admin_input')) {
    function user_admin_input(): array
    {
        $raw = file_get_contents('php://input');
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($data)) {
            return $data;
        }
        return $_POST;
    }
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');

if ($method === 'GET') {
    $credentials = quiz_admin_credentials();
    user_admin_response(200, [
        'ok' => true,
        'username' => $credentials['username'],
        'updatedAt' => (int)$credentials['updated_at'],
        'storageReady' => is_dir(dirname(quiz_admin_credentials_path()))
            && is_writable(dirname(quiz_admin_credentials_path())),
    ]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    user_admin_response(405, [
        'ok' => false,
        'error' => __t('user.error_method', [], 'This request method is not supported.'),
    ]);
}

$input = user_admin_input();
$csrf = $input['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!quiz_admin_csrf_check($csrf)) {
    user_admin_response(403, [
        'ok' => false,
        'error' => __t('user.error_csrf', [], 'Your session has expired. Refresh the page and try again.'),
    ]);
}

$throttle = quiz_admin_throttle('user:' . $clientIp);
if (!empty($throttle['blocked'])) {
    $minutes = max(1, (int)ceil(((int)$throttle['retryAfter']) / 60));
    user_admin_response(429, [
        'ok' => false,
        'error' => __t('user.error_throttled', ['minutes' => $minutes], 'Too many attempts. Try again in about {minutes} min.'),
    ]);
}

$currentPassword = (string)($input['currentPassword'] ?? '');
$username = trim((string)($input['username'] ?? ''));
$newPassword = (string)($input['newPassword'] ?? '');
$confirmPassword = (string)($input['confirmPassword'] ?? '');

if ($currentPassword === '') {
    user_admin_response(400, [
        'ok' => false,
        'error' => __t('user.error_current_required', [], 'Enter your current password.'),
    ]);
}

$credentials = quiz_admin_credentials();
if ($credentials['username'] === '' || $credentials['password_hash'] === '') {
    user_admin_response(500, [
        'ok' => false,
        'error' => __t('user.error_generic', [], 'The account could not be updated.'),
    ]);
}

$accountThrottleKey = 'user-account:' . strtolower($credentials['username']);
$accountThrottle = quiz_admin_throttle($accountThrottleKey);
if (!empty($accountThrottle['blocked'])) {
    $minutes = max(1, (int)ceil(((int)$accountThrottle['retryAfter']) / 60));
    user_admin_response(429, [
        'ok' => false,
        'error' => __t('user.error_throttled', ['minutes' => $minutes], 'Too many attempts. Try again in about {minutes} min.'),
    ]);
}

if (!password_verify($currentPassword, $credentials['password_hash'])) {
    usleep(400000);
    $after = quiz_admin_throttle('user:' . $clientIp, false);
    $accountAfter = quiz_admin_throttle($accountThrottleKey, false);
    if (!empty($after['blocked']) || !empty($accountAfter['blocked'])) {
        $retryAfter = max((int)($after['retryAfter'] ?? 0), (int)($accountAfter['retryAfter'] ?? 0));
        $minutes = max(1, (int)ceil($retryAfter / 60));
        user_admin_response(429, [
            'ok' => false,
            'error' => __t('user.error_throttled', ['minutes' => $minutes], 'Too many attempts. Try again in about {minutes} min.'),
        ]);
    }
    user_admin_response(400, [
        'ok' => false,
        'error' => __t('user.error_current_password', [], 'The current password is incorrect.'),
    ]);
}

if (!quiz_admin_validate_username($username)) {
    user_admin_response(400, [
        'ok' => false,
        'error' => __t('user.error_username_invalid', [], 'The user name must be 3-64 characters and may contain letters, digits, dots, hyphens and underscores.'),
    ]);
}

$passwordChanged = false;
if ($newPassword !== '' || $confirmPassword !== '') {
    if ($newPassword !== $confirmPassword) {
        user_admin_response(400, [
            'ok' => false,
            'error' => __t('user.error_password_mismatch', [], 'The new passwords do not match.'),
        ]);
    }
    if (password_verify($newPassword, $credentials['password_hash'])) {
        user_admin_response(400, [
            'ok' => false,
            'error' => __t('user.error_password_same', [], 'The new password must differ from the current password.'),
        ]);
    }
    $policyError = quiz_admin_validate_password($newPassword, $username);
    if ($policyError === 'short') {
        user_admin_response(400, [
            'ok' => false,
            'error' => __t('user.error_password_short', [], 'The new password must contain at least 12 characters.'),
        ]);
    }
    if ($policyError === 'long') {
        user_admin_response(400, [
            'ok' => false,
            'error' => __t('user.error_password_long', [], 'The new password may contain at most 200 characters.'),
        ]);
    }
    if ($policyError !== '') {
        user_admin_response(400, [
            'ok' => false,
            'error' => __t('user.error_password_weak', [], 'The new password is too predictable. Choose a longer, less common password.'),
        ]);
    }
    $passwordHash = quiz_admin_password_hash($newPassword);
    $passwordChanged = true;
} else {
    $passwordHash = $credentials['password_hash'];
}

if (!quiz_admin_credentials_write($username, $passwordHash)) {
    user_admin_response(500, [
        'ok' => false,
        'error' => __t('user.error_write', [], 'The credentials could not be saved. Check that config_files/ is writable by the web server.'),
    ]);
}

quiz_admin_throttle('user:' . $clientIp, true);
quiz_admin_throttle($accountThrottleKey, true);

$updated = quiz_admin_credentials();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
    $_SESSION['quiz_admin']['user'] = $updated['username'];
    $_SESSION['quiz_admin']['credVersion'] = $updated['version'];
    $_SESSION['quiz_admin']['lastSeen'] = time();
}

user_admin_response(200, [
    'ok' => true,
    'username' => $updated['username'],
    'updatedAt' => (int)$updated['updated_at'],
    'passwordChanged' => $passwordChanged,
    'message' => __t('user.saved', [], 'Account details updated. Use the new credentials at the next sign-in.'),
]);
