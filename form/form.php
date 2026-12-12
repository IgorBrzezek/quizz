<?php
declare(strict_types=1);

require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');

/**
 * Resolves the active quiz subject/title configured in the Configurator.
 */
function get_active_quiz_name_for_survey(string $baseDir): string
{
    $confDir = $baseDir . '/config_files';
    $activeConf = 'quizz.conf';
    foreach ([$confDir . '/active_config.json', $baseDir . '/active_config.json'] as $activeJson) {
        if (file_exists($activeJson)) {
            $raw = @file_get_contents($activeJson);
            if ($raw !== false && $raw !== '') {
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data['active_config'])) {
                    $candidate = basename((string)$data['active_config']);
                    if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $candidate) && (
                        file_exists($confDir . '/' . $candidate) || file_exists($baseDir . '/' . $candidate)
                    )) {
                        $activeConf = $candidate;
                        break;
                    }
                }
            }
        }
    }

    $pConfig = $confDir . '/' . $activeConf;
    $pRoot = $baseDir . '/' . $activeConf;
    if (file_exists($pConfig) && file_exists($pRoot)) {
        $confPath = (@filemtime($pRoot) > @filemtime($pConfig)) ? $pRoot : $pConfig;
    } elseif (file_exists($pConfig)) {
        $confPath = $pConfig;
    } elseif (file_exists($pRoot)) {
        $confPath = $pRoot;
    } else {
        $confPath = $confDir . '/quizz.conf';
    }

    if (!file_exists($confPath)) {
        return 'Cryptography';
    }

    $text = (string)(@file_get_contents($confPath) ?: '');
    $section = 'main';
    $subject = '';
    $title = '';

    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $rawLine) {
        $line = trim($rawLine);
        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
            continue;
        }
        if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
            $section = strtolower(trim(substr($line, 1, -1)));
            continue;
        }
        if (($section !== 'test' && $section !== 'main') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $lk = strtolower(trim($k));
        $val = trim((string)preg_replace('/\s+[#;].*$/', '', trim($v)));
        if ((str_starts_with($val, '"') && str_ends_with($val, '"')) || (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
            $val = substr($val, 1, -1);
        }
        if ($lk === 'subject' && $val !== '') {
            $subject = $val;
        } elseif ($lk === 'title' && $val !== '') {
            $title = $val;
        }
    }

    if ($subject !== '') {
        return $subject;
    }
    if ($title !== '') {
        return $title;
    }
    return 'Cryptography';
}

// ==============================================================================
// SURVEY CONFIGURATION:
// ==============================================================================
// 1. Subject, lecture, or survey topic name (loaded from active quiz config)
$subjectName = get_active_quiz_name_for_survey(dirname(__DIR__));

// 2. Block repeated submissions from the same IP address:
//    'ON'  (or true)  - survey can be submitted only once per IP address
//    'OFF' (or false) - repeated submission allowed (subject to cooldown below)
$blockRepeatIp = 'OFF'; // Options: 'ON' / 'OFF' (or true / false)

// 3. Cooldown interval in minutes between submissions from the same IP address:
//    Specifies how often a form can be submitted from the same IP.
//    (Active when $blockRepeatIp = 'OFF'; set to 0 to disable time limit)
$ipCooldownMinutes = 5; // Minutes (e.g. 5, 10, 15, 60; 0 = no time limit)
// ==============================================================================

// Normalize configuration options
$optBlockRepeatIp = is_string($blockRepeatIp)
    ? in_array(strtoupper(trim($blockRepeatIp)), ['ON', '1', 'TRUE', 'TAK', 'YES'], true)
    : (bool)$blockRepeatIp;

$optCooldownMinutes = max(0, (int)$ipCooldownMinutes);

// HTTP security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: text/html; charset=UTF-8');

// File paths
$resultsFile = __DIR__ . '/form.txt';
$registryFile = __DIR__ . '/form_ip_registry.json';

$successMessage = null;
$errorMessage = null;
$enteredText = '';

/**
 * Returns the safely validated client IP address.
 */
function get_client_ip(): string
{
    // Wyłącznie adres połączenia - nagłówki X-Forwarded-For / CF-Connecting-IP
    // mogą być sfałszowane i obchodzić limit cooldown ankiety.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
}

/**
 * Reads the submitted surveys registry from a JSON file with a shared lock.
 */
function read_ip_registry(string $filePath): array
{
    if (!file_exists($filePath)) {
        return [];
    }
    $fp = @fopen($filePath, 'r');
    if (!$fp) {
        return [];
    }
    $data = [];
    if (flock($fp, LOCK_SH)) {
        $content = stream_get_contents($fp);
        flock($fp, LOCK_UN);
        if ($content !== false && $content !== '') {
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
    }
    fclose($fp);
    return $data;
}

/**
 * Records a submission from the given IP address in the registry (exclusive lock).
 */
function register_ip_submission(string $filePath, string $ip): bool
{
    $fp = @fopen($filePath, 'c+');
    if (!$fp) {
        return false;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }
    $content = stream_get_contents($fp);
    $data = [];
    if ($content !== false && $content !== '') {
        $decoded = json_decode($content, true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    $now = time();
    $currentCount = isset($data[$ip]['count']) ? (int)$data[$ip]['count'] : 0;
    $data[$ip] = [
        'count' => $currentCount + 1,
        'last_timestamp' => $now,
        'last_date' => date('Y-m-d H:i:s', $now),
    ];

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    @chmod($filePath, 0664);
    return true;
}

/**
 * Checks whether the given IP address is blocked by one-time or cooldown rules.
 */
function check_ip_block(
    string $ip,
    bool $blockRepeat,
    int $cooldownMinutes,
    array $registry
): ?array {
    if (!isset($registry[$ip])) {
        return null; // No entry - IP has not submitted anything yet
    }

    $entry = $registry[$ip];
    $lastTimestamp = (int)($entry['last_timestamp'] ?? 0);
    $now = time();

    // 1. One-time block (ON)
    if ($blockRepeat) {
        return [
            'blocked' => true,
            'reason' => 'once',
            'message' => __t('survey.already_sent')
        ];
    }

    // 2. Cooldown time limit in minutes
    if ($cooldownMinutes > 0 && $lastTimestamp > 0) {
        $requiredSeconds = $cooldownMinutes * 60;
        $elapsed = $now - $lastTimestamp;

        if ($elapsed < $requiredSeconds) {
            $remainingSeconds = $requiredSeconds - $elapsed;
            $remainingMinutes = (int)ceil($remainingSeconds / 60);

            return [
                'blocked' => true,
                'reason' => 'cooldown',
                'remaining_minutes' => $remainingMinutes,
                'remaining_seconds' => $remainingSeconds,
                'message' => __t('survey.cooldown_msg', ['cooldown' => $cooldownMinutes, 'remaining' => $remainingMinutes])
            ];
        }
    }

    return null; // Not blocked
}

/**
 * Validates text content against dangerous web server / PHP code patterns.
 * Returns a localized error message if a threat is detected, or null when safe.
 */
function validate_text_security(string $text): ?string
{
    // 1. Verify valid UTF-8 encoding
    if (!mb_check_encoding($text, 'UTF-8')) {
        return __t('survey.err_utf8');
    }

    // 2. Null-byte injection
    if (strpos($text, "\0") !== false) {
        return __t('survey.err_null_byte');
    }

    // 3. Disallowed ASCII control characters (excluding newline and tab)
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
        return __t('survey.err_ctrl_chars');
    }

    // 4. PHP tags and php:// stream wrappers
    if (preg_match('/<\?(?:php|=)?/i', $text) ||
        preg_match('/<%/i', $text) ||
        preg_match('/<script\s+language\s*=\s*["\']?php/i', $text) ||
        preg_match('/php:\/\//i', $text)) {
        return __t('survey.err_php_tags');
    }

    // 5. Dangerous shell or PHP execution functions
    if (preg_match('/\b(?:eval|assert|passthru|shell_exec|exec|system|popen|proc_open)\s*\(/i', $text)) {
        return __t('survey.err_shell_funcs');
    }

    // 6. Server-Side Includes (SSI) directives
    if (preg_match('/<!--#\s*(?:exec|include|echo|config|cmd|fsize|flastmod|printenv)/i', $text)) {
        return __t('survey.err_ssi');
    }

    // 7. Web server configuration directives (Apache / htaccess injection)
    if (preg_match('/\b(?:SetHandler|AddHandler|php_value|php_flag|Options\s+[+-]?\w+)\b/i', $text)) {
        return __t('survey.err_server_directives');
    }

    // 8. Dangerous HTML / script tags (XSS)
    if (preg_match('/<\s*(?:script|iframe|object|embed|applet|style|meta|link|base|form|svg)/i', $text)) {
        return __t('survey.err_html_tags');
    }

    // 9. Inline JavaScript event handlers (e.g. onload=, onerror=, onclick=)
    if (preg_match('/<[a-z0-9_-]+\s+[^>]*?\bon[a-z]{3,}\s*=/i', $text)) {
        return __t('survey.err_js_events');
    }

    // 10. Script pseudo-protocols in URLs
    if (preg_match('/\b(?:javascript|vbscript|data\s*:\s*text\/html)\s*:/i', $text)) {
        return __t('survey.err_script_protocols');
    }

    return null; // Text is safe
}

// Check IP status before handling request
$clientIp = get_client_ip();
$ipRegistry = read_ip_registry($registryFile);
$ipBlock = check_ip_block($clientIp, $optBlockRepeatIp, $optCooldownMinutes, $ipRegistry);

// Handle form submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check whether IP is blocked
    if ($ipBlock !== null) {
        $errorMessage = $ipBlock['message'];
    } else {
        $text = isset($_POST['survey_text'])
            ? trim((string)$_POST['survey_text'])
            : (isset($_POST['tekst']) ? trim((string)$_POST['tekst']) : '');
        $enteredText = $text;

        if ($text === '') {
            $errorMessage = __t('survey.empty_error');
        } elseif (mb_strlen($text, 'UTF-8') > 20000) {
            $errorMessage = __t('survey.too_long_error');
        } else {
            // Check against dangerous server/PHP payloads
            $securityThreat = validate_text_security($text);

            if ($securityThreat !== null) {
                $errorMessage = $securityThreat;
            } else {
                // Save safely to form.txt (fully anonymous)
                $entryDate = date('Y-m-d H:i:s');
                $separator = str_repeat('=', 70);

                $entryText = $separator . PHP_EOL
                      . "DATE: " . $entryDate . PHP_EOL
                      . "SURVEY: Anonymous survey - " . trim($subjectName) . PHP_EOL
                      . "CONTENT:" . PHP_EOL
                      . $text . PHP_EOL
                      . $separator . PHP_EOL . PHP_EOL;

                $written = @file_put_contents($resultsFile, $entryText, FILE_APPEND | LOCK_EX);

                if ($written !== false) {
                    // Record submission from this IP
                    register_ip_submission($registryFile, $clientIp);

                    $successMessage = __t('survey.survey_success');
                    $enteredText = ''; // Clear input after successful save

                    // Refresh block state after submission
                    $ipRegistry = read_ip_registry($registryFile);
                    $ipBlock = check_ip_block($clientIp, $optBlockRepeatIp, $optCooldownMinutes, $ipRegistry);
                } else {
                    $errorMessage = __t('survey.err_write_file');
                }
            }
        }
    }
}

$pageTitle = __t('survey.page_title', ['subject' => $subjectName]);
$formBlocked = ($ipBlock !== null);
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="../images/favicon-32x32.png">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
<style>
* {
  box-sizing: border-box;
  border-radius: 0 !important;
}

:root {
  --bg: #f5f7fa;
  --panel: #ffffff;
  --line: #dbe2ea;
  --line-strong: #94a3b8;
  --text: #0f172a;
  --muted: #475569;
  --brand: #1e3a8a;
  --brand-light: #eff6ff;
  --brand-dark: #172554;
  --accent: #2563eb;
  --success: #15803d;
  --success-bg: #f0fdf4;
  --warning: #b45309;
  --warning-bg: #fffbeb;
  --danger: #b91c1c;
  --danger-bg: #fef2f2;
  --font: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
  --mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}

body {
  margin: 0;
  font-family: var(--font);
  background: var(--bg);
  color: var(--text);
  line-height: 1.5;
  font-size: 15px;
}

.wrap {
  max-width: 900px;
  margin: 0 auto;
  padding: 0 20px;
}

header.topbar {
  background: var(--brand);
  color: #ffffff;
  padding: 12px 0;
  border-bottom: 3px solid var(--accent);
}

.topbar-inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
}

.brand-badge {
  background: #ffffff;
  color: var(--brand);
  font-weight: 900;
  font-size: 1.15rem;
  padding: 4px 10px;
  border: 1px solid rgba(255, 255, 255, 0.4);
  line-height: 1.2;
}

.brand-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.brand-type {
  font-size: 0.85rem;
  font-weight: 700;
  color: #93c5fd;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  line-height: 1.2;
}

.brand-title {
  font-size: 1.05rem;
  margin: 0;
  font-weight: 700;
  color: #ffffff;
  line-height: 1.2;
}

.topbar-right {
  display: flex;
  align-items: center;
  gap: 12px;
}

.student-tag {
  background: rgba(255, 255, 255, 0.15);
  padding: 4px 10px;
  border: 1px solid rgba(255, 255, 255, 0.3);
  color: #ffffff;
  font-weight: 600;
  font-size: 0.85rem;
  letter-spacing: 0.02em;
}

main.wrap {
  padding-top: 28px;
  padding-bottom: 48px;
}

.card {
  background: var(--panel);
  border: 1px solid var(--line);
  padding: 24px 28px;
  margin-bottom: 24px;
}

.hero {
  margin-bottom: 24px;
  padding-bottom: 16px;
  border-bottom: 1px solid var(--line);
}

.hero-kicker {
  font-size: 0.78rem;
  text-transform: uppercase;
  color: var(--accent);
  font-weight: 800;
  letter-spacing: 0.05em;
  margin-bottom: 4px;
}

.hero h2 {
  margin: 0 0 8px 0;
  font-size: 1.55rem;
  font-weight: 700;
  color: var(--text);
}

.hero p {
  margin: 0;
  color: var(--muted);
  font-size: 0.95rem;
}

.notice {
  padding: 14px 16px;
  margin-bottom: 20px;
  border-left: 4px solid var(--accent);
  background: #f8fafc;
  font-size: 0.92rem;
  line-height: 1.5;
}

.notice-info {
  border-color: var(--accent);
  background: var(--brand-light);
  color: #1e3a8a;
}

.notice-success {
  border-color: var(--success);
  background: var(--success-bg);
  color: #14532d;
}

.notice-warning {
  border-color: var(--warning);
  background: var(--warning-bg);
  color: #78350f;
}

.notice-danger {
  border-color: var(--danger);
  background: var(--danger-bg);
  color: #7f1d1d;
}

.notice strong {
  display: block;
  margin-bottom: 3px;
  font-weight: 700;
}

.survey-form {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.field label {
  font-size: 0.92rem;
  font-weight: 700;
  color: var(--text);
}

.field .req {
  color: var(--danger);
}

textarea.form-control {
  width: 100%;
  min-height: 200px;
  padding: 12px 14px;
  font-family: inherit;
  font-size: 0.95rem;
  line-height: 1.5;
  border: 1px solid var(--line-strong);
  background: #ffffff;
  color: var(--text);
  resize: vertical;
  transition: border-color 0.15s, outline 0.15s;
}

textarea.form-control:focus {
  outline: 2px solid var(--accent);
  outline-offset: -1px;
  border-color: var(--accent);
}

textarea.form-control:disabled {
  background: #f1f5f9;
  color: #64748b;
  cursor: not-allowed;
  border-color: #cbd5e1;
}

.field-hint {
  font-size: 0.82rem;
  color: var(--muted);
}

.form-actions {
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 12px;
  padding-top: 6px;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 10px 22px;
  font-size: 0.95rem;
  font-weight: 600;
  border: 1px solid transparent;
  cursor: pointer;
  background: #e2e8f0;
  color: #0f172a;
  text-decoration: none;
  font-family: inherit;
  transition: background 0.15s, border-color 0.15s;
}

.btn-primary {
  background: var(--accent);
  color: #ffffff;
  border-color: var(--accent);
}

.btn-primary:hover {
  background: #1d4ed8;
  border-color: #1d4ed8;
}

.btn:disabled,
.btn[disabled] {
  opacity: 0.55;
  cursor: not-allowed;
  pointer-events: none;
}

.btn-lg {
  padding: 12px 28px;
  font-size: 1rem;
}

footer.footer {
  background: #ffffff;
  border-top: 1px solid var(--line);
  padding: 16px 0;
  color: var(--muted);
  font-size: 0.82rem;
  text-align: center;
}

/* Language selector in topbar */
.lang-selector-wrap {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: rgba(255, 255, 255, 0.15);
  border: 1px solid rgba(255, 255, 255, 0.35);
  padding: 4px 8px;
  color: #ffffff;
  font-size: 0.84rem;
  vertical-align: middle;
}
.lang-selector-wrap:hover {
  background: rgba(255, 255, 255, 0.25);
  border-color: rgba(255, 255, 255, 0.6);
}
.lang-selector-icon {
  font-size: 1rem;
  line-height: 1;
  display: inline-block;
}
.topbar-lang-select {
  background: transparent !important;
  color: #ffffff !important;
  border: none !important;
  font-size: 0.84rem !important;
  font-weight: 700 !important;
  cursor: pointer;
  outline: none !important;
  padding: 2px 4px !important;
}
.topbar-lang-select option {
  background: #0f172a !important;
  color: #ffffff !important;
  font-weight: 600 !important;
  padding: 6px 10px !important;
}
</style>
<?= I18nManager::renderClientScript() ?>
</head>
<body>

<header class="topbar">
  <div class="wrap topbar-inner">
    <div class="brand">
      <div class="brand-badge"><?= htmlspecialchars(__t('survey.badge')) ?></div>
      <div class="brand-info">
        <div class="brand-type"><?= htmlspecialchars(__t('survey.student_form_type')) ?></div>
        <div class="brand-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
      </div>
    </div>
    <div class="topbar-right">
      <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
      <span class="student-tag"><?= htmlspecialchars(__t('survey.anonymous_mode')) ?></span>
    </div>
  </div>
</header>

<main class="wrap">
  <div class="card">
    <div class="hero">
      <div class="hero-kicker"><?= htmlspecialchars(__t('survey.feedback_kicker')) ?></div>
      <h2><?= htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
      <p><?= htmlspecialchars(__t('survey.survey_hero_p')) ?></p>
    </div>

    <?php if ($successMessage !== null): ?>
      <div class="notice notice-success">
        <strong><?= htmlspecialchars(__t('common.success')) ?></strong>
        <?= htmlspecialchars($successMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <?php if ($errorMessage !== null): ?>
      <div class="notice notice-danger">
        <strong><?= htmlspecialchars(__t('survey.form_error_title')) ?></strong>
        <?= htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <?php if ($ipBlock !== null && $successMessage === null): ?>
      <div class="notice notice-warning">
        <strong><?= htmlspecialchars(__t('survey.rate_limit_title')) ?></strong>
        <?= htmlspecialchars($ipBlock['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </div>
    <?php elseif ($ipBlock === null && $successMessage === null): ?>
      <div class="notice notice-info">
        <?= htmlspecialchars(__t('survey.instructions_text')) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="form.php<?= !empty($_GET['lang']) ? '?lang=' . urlencode((string)$_GET['lang']) : '' ?>" class="survey-form">
      <div class="field">
        <label for="survey_text"><?= htmlspecialchars(__t('survey.field_label')) ?> <span class="req">*</span></label>
        <textarea
          id="survey_text"
          name="survey_text"
          class="form-control"
          rows="9"
          placeholder="<?= $formBlocked ? htmlspecialchars(__t('survey.blocked_placeholder')) : htmlspecialchars(__t('survey.placeholder')) ?>"
          required
          maxlength="20000"
          <?= $formBlocked ? 'disabled' : 'autofocus' ?>
        ><?= htmlspecialchars($enteredText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></textarea>
        <div class="field-hint">
          <?php if ($formBlocked): ?>
            <?= htmlspecialchars(__t('survey.form_inactive_ip')) ?>
          <?php else: ?>
            <?= htmlspecialchars(__t('survey.max_chars_hint')) ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-lg" <?= $formBlocked ? 'disabled' : '' ?>>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="22" y1="2" x2="11" y2="13"></line>
            <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
          </svg>
          <?= htmlspecialchars(__t('survey.submit_button')) ?>
        </button>
      </div>
    </form>
  </div>
</main>

<footer class="footer">
  <div class="wrap">
    (c) <?= htmlspecialchars(__t('survey.footer_copyright')) ?> | <?= htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
  </div>
</footer>

</body>
</html>
