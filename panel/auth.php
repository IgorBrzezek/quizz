<?php
declare(strict_types=1);

/**
 * panel/auth.php - session-based authentication for the administration panel.
 *
 * Provides:
 *  - a hardened session (HttpOnly, SameSite=Strict, Secure over HTTPS),
 *  - sign-in / sign-out based on password_verify(),
 *  - a simple file-based sign-in throttle,
 *  - guard helpers for HTML pages and API endpoints.
 *
 * The session is started lazily - only when an administrator session cookie is
 * present or during sign-in - so public requests (student quiz) do not create
 * unnecessary sessions.
 */

if (!function_exists('quiz_admin_t')) {
    function quiz_admin_t(string $key, array $params, string $default): string
    {
        return function_exists('__t') ? __t($key, $params, $default) : $default;
    }
}

if (!function_exists('quiz_admin_session_configure')) {
    function quiz_admin_session_configure(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        // Reject unknown session IDs and keep the cookie away from JavaScript.
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_trans_sid', '0');
        @ini_set('session.sid_length', '48');
        @ini_set('session.sid_bits_per_character', '6');

        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $https,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        } else {
            session_set_cookie_params(0, '/; samesite=Strict', '', $https, true);
        }
        session_name('QUIZZADMSESS');
    }
}

if (!function_exists('quiz_admin_session_start')) {
    function quiz_admin_session_start(bool $force = false): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }
        if (!$force && empty($_COOKIE['QUIZZADMSESS'])) {
            return false;
        }
        quiz_admin_session_configure();
        @session_start();
        return (session_status() === PHP_SESSION_ACTIVE);
    }
}

if (!function_exists('quiz_admin_credentials_path')) {
    /**
     * Location of the writable credential store.
     *
     * The file lives in config_files/, which is denied to browsers by the
     * web-server configuration and is writable by the PHP process.
     */
    function quiz_admin_credentials_path(): string
    {
        return dirname(__DIR__) . '/config_files/admin_credentials.json';
    }
}

if (!function_exists('quiz_admin_legacy_credentials')) {
    /**
     * Reads the old read-only admin_config.php file.
     *
     * It is used only when the new credential store does not exist yet and is
     * migrated to the secure JSON store on the first successful sign-in.
     */
    function quiz_admin_legacy_credentials(): array
    {
        $file = __DIR__ . '/admin_config.php';
        $data = is_file($file) ? require $file : [];
        if (!is_array($data)) {
            $data = [];
        }
        return [
            'username' => (string)($data['username'] ?? ''),
            'password_hash' => (string)($data['password_hash'] ?? ''),
        ];
    }
}

if (!function_exists('quiz_admin_credentials')) {
    /**
     * Returns the active administrator credentials.
     *
     * The new JSON store is authoritative. A missing store falls back to the
     * legacy PHP file; a present but malformed store fails closed.
     */
    function quiz_admin_credentials(): array
    {
        $path = quiz_admin_credentials_path();
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                return [
                    'username' => '',
                    'password_hash' => '',
                    'updated_at' => 0,
                    'version' => '',
                    'source' => 'invalid',
                ];
            }
            $username = (string)($data['username'] ?? '');
            $hash = (string)($data['password_hash'] ?? '');
            $version = (string)($data['version'] ?? '');
            $updatedAt = (int)($data['updated_at'] ?? 0);
            if ($username === '' || $hash === '' || $version === '') {
                return [
                    'username' => '',
                    'password_hash' => '',
                    'updated_at' => 0,
                    'version' => '',
                    'source' => 'invalid',
                ];
            }
            return [
                'username' => $username,
                'password_hash' => $hash,
                'updated_at' => $updatedAt,
                'version' => $version,
                'source' => 'file',
            ];
        }

        $legacy = quiz_admin_legacy_credentials();
        return [
            'username' => $legacy['username'],
            'password_hash' => $legacy['password_hash'],
            'updated_at' => 0,
            'version' => 'legacy',
            'source' => 'legacy',
        ];
    }
}

if (!function_exists('quiz_admin_password_hash')) {
    /**
     * Creates a memory-hard password hash, falling back to bcrypt cost 12.
     */
    function quiz_admin_password_hash(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            $hash = @password_hash($password, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 2,
            ]);
            if (is_string($hash) && $hash !== '') {
                return $hash;
            }
        }
        return (string)password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}

if (!function_exists('quiz_admin_credentials_write')) {
    /**
     * Atomically writes a new credential record and returns true on success.
     */
    function quiz_admin_credentials_write(string $username, string $passwordHash): bool
    {
        if ($username === '' || $passwordHash === '') {
            return false;
        }
        $path = quiz_admin_credentials_path();
        $dir = dirname($path);
        if (!is_dir($dir) || !is_writable($dir)) {
            return false;
        }

        $data = [
            'schema' => 2,
            'username' => $username,
            'password_hash' => $passwordHash,
            'password_algo' => strpos($passwordHash, '$argon2') === 0 ? 'argon2id' : 'bcrypt',
            'updated_at' => time(),
            'version' => bin2hex(random_bytes(16)),
        ];
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }
        $json .= "\n";

        $tmp = @tempnam($dir, '.admin-cred-');
        if ($tmp === false) {
            return false;
        }
        $ok = false;
        $fp = @fopen($tmp, 'wb');
        if ($fp) {
            if (@flock($fp, LOCK_EX)) {
                $written = @fwrite($fp, $json);
                @fflush($fp);
                @flock($fp, LOCK_UN);
                $ok = ($written === strlen($json));
            }
            @fclose($fp);
        }
        if ($ok) {
            @chmod($tmp, 0640);
            $ok = @rename($tmp, $path);
        }
        if (!$ok) {
            @unlink($tmp);
            return false;
        }
        @chmod($path, 0640);
        return true;
    }
}

if (!function_exists('quiz_admin_validate_username')) {
    function quiz_admin_validate_username(string $username): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/', $username);
    }
}

if (!function_exists('quiz_admin_validate_password')) {
    /**
     * Returns an error code ('' when the password is acceptable).
     *
     * NIST SP 800-63B favours length over forced character classes, so the
     * policy requires at least 12 characters and rejects predictable values.
     */
    function quiz_admin_validate_password(string $password, string $username): string
    {
        $length = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
        if ($length < 12) {
            return 'short';
        }
        if ($length > 200) {
            return 'long';
        }
        $lower = function_exists('mb_strtolower') ? mb_strtolower($password, 'UTF-8') : strtolower($password);
        if ($username !== '' && strpos($lower, strtolower($username)) !== false) {
            return 'weak';
        }
        $common = [
            'password', 'password123', 'passphrase', 'qwertyuiop', 'qwerty123',
            'administrator', 'admin123456', 'letmein123', 'welcome123',
            '123456789012', '1234567890123', 'zaq12wsxcde3', 'haslo123456',
            'hasło123456', 'changeme123', 'default12345',
        ];
        if (in_array($lower, $common, true)) {
            return 'weak';
        }
        if (preg_match('/^(.)\1{11,}$/u', $password)) {
            return 'weak';
        }
        return '';
    }
}

if (!function_exists('quiz_admin_is_logged_in')) {
    function quiz_admin_is_logged_in(): bool
    {
        if (!quiz_admin_session_start()) {
            return false;
        }
        if (empty($_SESSION['quiz_admin']) || !is_array($_SESSION['quiz_admin'])) {
            return false;
        }
        $info = $_SESSION['quiz_admin'];
        if (empty($info['user'])) {
            return false;
        }

        $now = time();
        // Absolute session lifetime and idle timeout.
        $loggedAt = (int)($info['loggedInAt'] ?? 0);
        if ($loggedAt > 0 && ($now - $loggedAt) > 12 * 3600) {
            quiz_admin_logout();
            return false;
        }
        $lastSeen = (int)($info['lastSeen'] ?? $loggedAt);
        if ($lastSeen > 0 && ($now - $lastSeen) > 8 * 3600) {
            quiz_admin_logout();
            return false;
        }
        $_SESSION['quiz_admin']['lastSeen'] = $now;

        $credentials = quiz_admin_credentials();
        if ($credentials['username'] === '' || (string)$info['user'] !== $credentials['username']) {
            quiz_admin_logout();
            return false;
        }
        $sessionVersion = (string)($info['credVersion'] ?? '');
        if ($sessionVersion === '') {
            // Sessions created before this version are pinned on first use.
            $_SESSION['quiz_admin']['credVersion'] = $credentials['version'];
        } elseif (!hash_equals($credentials['version'], $sessionVersion)) {
            // The password or user name was changed in another session.
            quiz_admin_logout();
            return false;
        }

        $ipNow = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $ipOld = (string)($info['ip'] ?? '');
        if ($ipOld !== '' && $ipNow !== '' && $ipOld !== $ipNow) {
            $_SESSION['quiz_admin']['ip'] = $ipNow;
        }
        return true;
    }
}

if (!function_exists('quiz_admin_login')) {
    function quiz_admin_login(string $username, string $password): bool
    {
        $cred = quiz_admin_credentials();
        if ($cred['username'] === '' || $cred['password_hash'] === '') {
            return false;
        }
        if (!hash_equals($cred['username'], $username)) {
            return false;
        }
        if (!password_verify($password, $cred['password_hash'])) {
            return false;
        }

        // Migrate the legacy PHP credential file to the writable secure store.
        if ($cred['source'] === 'legacy' && quiz_admin_credentials_write($cred['username'], $cred['password_hash'])) {
            $cred = quiz_admin_credentials();
        }

        quiz_admin_session_start(true);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        session_regenerate_id(true);
        $now = time();
        $_SESSION['quiz_admin'] = [
            'user' => $username,
            'loggedInAt' => $now,
            'lastSeen' => $now,
            'credVersion' => $cred['version'],
            'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ];
        return true;
    }
}

if (!function_exists('quiz_admin_logout')) {
    function quiz_admin_logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            // The session is started lazily - start it first (if a session cookie
            // exists) so there is something to destroy.
            quiz_admin_session_start();
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $p['path'] ?? '/',
                $p['domain'] ?? '',
                (bool)($p['secure'] ?? false),
                (bool)($p['httponly'] ?? true)
            );
        }
        @session_destroy();
    }
}

if (!function_exists('quiz_admin_csrf_token')) {
    function quiz_admin_csrf_token(): string
    {
        quiz_admin_session_start(true);
        if (empty($_SESSION['quiz_admin_csrf']) || !is_string($_SESSION['quiz_admin_csrf'])) {
            $_SESSION['quiz_admin_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['quiz_admin_csrf'];
    }
}

if (!function_exists('quiz_admin_csrf_check')) {
    function quiz_admin_csrf_check($token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['quiz_admin_csrf'])) {
            return false;
        }
        return is_string($token)
            && is_string($_SESSION['quiz_admin_csrf'])
            && hash_equals($_SESSION['quiz_admin_csrf'], $token);
    }
}

if (!function_exists('quiz_admin_throttle_path')) {
    function quiz_admin_throttle_path(): string
    {
        $dir = dirname(__DIR__) . '/stat';
        if (is_dir($dir) && is_writable($dir)) {
            return $dir . '/login_throttle.json';
        }
        return rtrim(sys_get_temp_dir(), '/\\') . '/quizz_login_throttle.json';
    }
}

if (!function_exists('quiz_admin_throttle')) {
    /**
     * Simple file-based sign-in attempt limiter.
     * $success = null  -> check state only,
     * $success = false -> record a failed attempt,
     * $success = true  -> clear the counter (successful sign-in).
     * Returns ['blocked' => bool, 'retryAfter' => seconds].
     */
    function quiz_admin_throttle(string $ip, ?bool $success = null): array
    {
        $maxAttempts = 5;
        $window = 900;       // 15-minute counting window
        $blockSeconds = 900; // 15-minute block
        $now = time();

        $fp = @fopen(quiz_admin_throttle_path(), 'c+');
        if (!$fp || !@flock($fp, LOCK_EX)) {
            if ($fp) {
                @fclose($fp);
            }
            return ['blocked' => false, 'retryAfter' => 0, 'count' => 0];
        }

        $raw = stream_get_contents($fp);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        $entry = (isset($data[$ip]) && is_array($data[$ip])) ? $data[$ip] : ['count' => 0, 'first' => 0, 'blockedUntil' => 0];
        $entry['count'] = (int)($entry['count'] ?? 0);
        $entry['first'] = (int)($entry['first'] ?? 0);
        $entry['blockedUntil'] = (int)($entry['blockedUntil'] ?? 0);

        $blocked = false;
        $retryAfter = 0;
        if ($entry['blockedUntil'] > $now) {
            $blocked = true;
            $retryAfter = $entry['blockedUntil'] - $now;
        } elseif ($entry['blockedUntil'] > 0) {
            // Block expired.
            $entry = ['count' => 0, 'first' => 0, 'blockedUntil' => 0];
        }

        if ($success === true) {
            unset($data[$ip]);
        } elseif ($success === false && !$blocked) {
            if ($entry['first'] === 0 || ($now - $entry['first']) > $window) {
                $entry['first'] = $now;
                $entry['count'] = 0;
            }
            $entry['count']++;
            if ($entry['count'] >= $maxAttempts) {
                $entry['blockedUntil'] = $now + $blockSeconds;
                $blocked = true;
                $retryAfter = $blockSeconds;
            }
            $data[$ip] = $entry;
        }

        // Prune stale entries.
        foreach ($data as $key => $val) {
            if (!is_array($val)) {
                unset($data[$key]);
                continue;
            }
            $bu = (int)($val['blockedUntil'] ?? 0);
            $fi = (int)($val['first'] ?? 0);
            if ($bu > 0 && $now > $bu) {
                unset($data[$key]);
            } elseif ($bu === 0 && $fi > 0 && ($now - $fi) > $window) {
                unset($data[$key]);
            }
        }

        @ftruncate($fp, 0);
        @rewind($fp);
        @fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE));
        @fflush($fp);
        @flock($fp, LOCK_UN);
        @fclose($fp);

        return ['blocked' => $blocked, 'retryAfter' => $retryAfter, 'count' => $entry['count']];
    }
}

if (!function_exists('quiz_admin_request_host')) {
    function quiz_admin_request_host(): string
    {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        return (string)preg_replace('/:\d+$/', '', $host);
    }
}

if (!function_exists('quiz_admin_url_host')) {
    function quiz_admin_url_host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? strtolower($host) : '';
    }
}

if (!function_exists('quiz_admin_same_origin')) {
    /**
     * Checks whether the request comes from the same site (Origin header,
     * falling back to Referer). Missing headers cannot be evaluated (allowed,
     * because non-browser requests are not vulnerable to CSRF).
     */
    function quiz_admin_same_origin(): bool
    {
        $self = quiz_admin_request_host();
        if ($self === '') {
            return true;
        }
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin !== '') {
            $h = quiz_admin_url_host($origin);
            return ($h !== '' && $h === $self);
        }
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer !== '') {
            $h = quiz_admin_url_host($referer);
            return ($h !== '' && $h === $self);
        }
        return true;
    }
}

if (!function_exists('quiz_admin_in_qlist')) {
    function quiz_admin_in_qlist(): bool
    {
        return strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/qlist/') !== false;
    }
}

if (!function_exists('quiz_admin_require')) {
    function quiz_admin_require(): void
    {
        if (quiz_admin_is_logged_in()) {
            return;
        }
        $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $next = in_array($script, ['configurator.php', 'edit.php', 'stats.php', 'convert.php'], true)
            ? $script
            : 'configurator.php';
        if (quiz_admin_in_qlist()) {
            $next = '../qlist/qlist.php';
        }
        $loginUrl = quiz_admin_in_qlist() ? '../panel/login.php' : 'login.php';
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Location: ' . $loginUrl . '?next=' . rawurlencode($next));
        exit;
    }
}

if (!function_exists('quiz_admin_require_api')) {
    function quiz_admin_require_api(): void
    {
        if (!quiz_admin_is_logged_in()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo json_encode([
                'ok' => false,
                'error' => quiz_admin_t('api.auth_required', [], 'Administrator login required.'),
                'authRequired' => true,
            ]);
            exit;
        }

        // CSRF protection for state-changing actions: require the request to
        // originate from the same site (Origin/Referer).
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) && !quiz_admin_same_origin()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo json_encode([
                'ok' => false,
                'error' => quiz_admin_t('api.cross_origin_blocked', [], 'Request from a disallowed origin was blocked.'),
                'crossOrigin' => true,
            ]);
            exit;
        }
    }
}
