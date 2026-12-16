<?php
declare(strict_types=1);

require_once __DIR__ . '/i18n.php';
I18nManager::init('EN');

// ==============================================================================
// quizz.php - Interfejs testu kontrolnego dla studenta
// Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
// ==============================================================================

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: text/html; charset=UTF-8');

$baseDir = __DIR__;
$confDir = $baseDir . '/config_files';

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $h, string $n): bool { return $n === '' || (strlen($h) >= strlen($n) && substr_compare($h, $n, -strlen($n)) === 0); }
}
if (!function_exists('str_contains')) {
    function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; }
}

function get_student_ip(): string {
    // Autorytatywnie używamy wyłącznie adresu połączenia (REMOTE_ADDR), tak samo
    // jak backend save_summary.php. Nagłówki X-Forwarded-For / CF-Connecting-IP
    // mogą być sfałszowane przez klienta, więc nie mogą wpływać na logikę blokad.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
}

function get_active_conf_name_quiz(string $confDir, string $baseDir): string {
    $activeJsonCandidates = [$confDir . '/active_config.json', $baseDir . '/active_config.json'];
    foreach ($activeJsonCandidates as $activeJson) {
        if (file_exists($activeJson)) {
            $raw = @file_get_contents($activeJson);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data['active_config'])) {
                    $c = basename((string)$data['active_config']);
                    if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $c) && (
                        file_exists($confDir . '/' . $c) || file_exists($baseDir . '/' . $c)
                    )) {
                        return $c;
                    }
                }
            }
        }
    }
    return 'quizz.conf';
}

function get_global_maintenance_status_quiz(string $confDir, string $baseDir): array {
    $candidates = [$confDir . '/maintenance.json', $baseDir . '/maintenance.json'];
    foreach ($candidates as $cand) {
        if (file_exists($cand)) {
            $raw = @file_get_contents($cand);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && isset($data['maintenance'])) {
                    return [
                        'maintenance' => (bool)$data['maintenance'],
                        'image' => (string)($data['image'] ?? 'UnderConstruction.png'),
                        'updatedAt' => (string)($data['updatedAt'] ?? '')
                    ];
                }
            }
        }
    }
    return [
        'maintenance' => false,
        'image' => 'UnderConstruction.png',
        'updatedAt' => ''
    ];
}

function resolve_conf_path_quiz(string $confFile, string $confDir, string $baseDir): string {
    $clean = basename($confFile);
    if (!str_ends_with(strtolower($clean), '.conf') && !str_ends_with(strtolower($clean), '.ini')) {
        $clean .= '.conf';
    }
    $pConfig = $confDir . '/' . $clean;
    $pRoot = $baseDir . '/' . $clean;
    if (file_exists($pConfig) && file_exists($pRoot)) {
        return (@filemtime($pRoot) > @filemtime($pConfig)) ? $pRoot : $pConfig;
    }
    if (file_exists($pConfig)) return $pConfig;
    if (file_exists($pRoot)) return $pRoot;
    return $pConfig;
}

function parse_availability_datetime_quiz(string $raw): array {
    $clean = trim($raw);
    if ($clean === '') {
        return ['empty' => true, 'valid' => true, 'ts' => null, 'formatted' => '', 'raw' => ''];
    }
    $day = 0; $month = 0; $year = 0; $hour = 0; $minute = 0; $second = 0; $matched = false;
    if (preg_match('/^(\d{2})[-.](\d{2})[-.](\d{4})\s+(\d{2}):(\d{2})(?::(\d{2}))?$/', $clean, $m)) {
        $day = (int)$m[1]; $month = (int)$m[2]; $year = (int)$m[3];
        $hour = (int)$m[4]; $minute = (int)$m[5]; $second = isset($m[6]) ? (int)$m[6] : 0;
        $matched = true;
    } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})(?::(\d{2}))?$/', $clean, $m)) {
        $year = (int)$m[1]; $month = (int)$m[2]; $day = (int)$m[3];
        $hour = (int)$m[4]; $minute = (int)$m[5]; $second = isset($m[6]) ? (int)$m[6] : 0;
        $matched = true;
    }
    if (!$matched || $year < 1970 || $year > 2100 || !checkdate($month, $day, $year) || $hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
        return ['empty' => false, 'valid' => false, 'ts' => null, 'formatted' => '', 'raw' => $clean];
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second));
    if (!$dt) {
        return ['empty' => false, 'valid' => false, 'ts' => null, 'formatted' => '', 'raw' => $clean];
    }
    return ['empty' => false, 'valid' => true, 'ts' => $dt->getTimestamp(), 'formatted' => $dt->format('d-m-Y H:i'), 'raw' => $clean];
}

function check_availability_quiz(array $cfg, ?int $now = null): array {
    $nowTs = $now ?? time();
    $fromParsed = parse_availability_datetime_quiz((string)($cfg['availableFromRaw'] ?? $cfg['availableFrom'] ?? ''));
    $toParsed = parse_availability_datetime_quiz((string)($cfg['availableToRaw'] ?? $cfg['availableTo'] ?? ''));
    $fromFmt = $fromParsed['valid'] ? $fromParsed['formatted'] : '';
    $toFmt = $toParsed['valid'] ? $toParsed['formatted'] : '';
    $fromTs = $fromParsed['valid'] ? $fromParsed['ts'] : null;
    $toTs = $toParsed['valid'] ? $toParsed['ts'] : null;

    $allowed = true;
    $status = 'open';
    if (!$fromParsed['valid'] || !$toParsed['valid']) {
        $allowed = false;
        $status = 'invalid_format';
    } elseif ($fromTs !== null && $toTs !== null && $fromTs >= $toTs) {
        $allowed = false;
        $status = 'invalid_range';
    } elseif ($fromTs !== null && $nowTs < $fromTs) {
        $allowed = false;
        $status = 'not_started';
    } elseif ($toTs !== null && $nowTs >= $toTs) {
        $allowed = false;
        $status = 'expired';
    }

    return [
        'allowed' => $allowed,
        'status' => $status,
        'availableFrom' => $fromFmt,
        'availableTo' => $toFmt,
        'fromTs' => $fromTs,
        'toTs' => $toTs,
        'serverTimeTs' => $nowTs,
    ];
}

function format_availability_notice_quiz(array $avail): string {
    if (!empty($avail['allowed'])) return '';
    $from = (string)($avail['availableFrom'] ?? '');
    $to = (string)($avail['availableTo'] ?? '');
    if ($avail['status'] === 'not_started') {
        if ($from !== '' && $to !== '') {
            return __t('quizz.availability_not_started_range', ['from' => $from, 'to' => $to], "This quiz is not available yet. Available from {$from} to {$to}.");
        }
        return __t('quizz.availability_not_started', ['from' => $from], "This quiz is not available yet. Available from {$from}.");
    }
    if ($avail['status'] === 'expired') {
        return __t('quizz.availability_expired', ['to' => $to, 'from' => $from], "The availability window for this quiz has ended (available until {$to}).");
    }
    return __t('quizz.availability_invalid', [], 'The quiz availability schedule is configured incorrectly. Contact the instructor.');
}

function format_availability_rule_quiz(array $avail): string {
    $from = (string)($avail['availableFrom'] ?? '');
    $to = (string)($avail['availableTo'] ?? '');
    if ($from !== '' && $to !== '') {
        return __t('quizz.availability_from_to', ['from' => $from, 'to' => $to], "{$from} to {$to}");
    }
    if ($from !== '') {
        return __t('quizz.availability_from_only', ['from' => $from], "From {$from}");
    }
    if ($to !== '') {
        return __t('quizz.availability_to_only', ['to' => $to], "Until {$to}");
    }
    return '';
}

function parse_conf_text_quiz(string $text): array {
    $cfg = [
        'title' => 'Kryptologia',
        'subject' => 'Kryptologia',
        'version' => QUIZZ_APP_VERSION,
        'timeMinutes' => 30,
        'pointsPerQuestion' => 2.0,
        'shuffleQuestions' => true,
        'shuffleAnswers' => true,
        'showAnswersInSummary' => true,
        'questionVersion' => 'json',
        'blockRepeatIp' => false,
        'blockRepeatStudentId' => false,
        'maxAttemptsPerIp' => 1,
        'showRuleTestDataset' => true,
        'showRuleQuestionRandomization' => true,
        'showRuleShuffleAnswers' => true,
        'showRuleIpLimit' => true,
        'showRuleIndexLimit' => true,
        'showRuleGradeScale' => true,
        'showRuleAvailability' => true,
        'maintenanceMode' => false,
        'quizLocked' => false,
        'availableFrom' => '',
        'availableTo' => '',
        'availableFromRaw' => '',
        'availableToRaw' => '',
        'maintenanceImage' => 'UnderConstruction.png',
        'allowStudentSelectConfig' => false,
        'showDescription' => false,
        'allowChangeLanguage' => true,
        'password' => '',
        'studentGroup' => '',
        'lockStudentGroup' => false,
        'uppercaseStudentName' => false,
        'description' => '',
        'files' => [],
        'open_files' => [],
        'modules' => [],
        'grades' => [
            '2.0' => '0',
            '3.0' => '50%',
            '3.5' => '60%',
            '4.0' => '70%',
            '4.5' => '80%',
            '5.0' => '90%'
        ]
    ];

    $section = 'main';
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $raw) {
        $line = trim($raw);
        if (!$line || str_starts_with($line, '#') || str_starts_with($line, ';')) continue;
        if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
            $section = strtolower(trim(substr($line, 1, -1)));
            continue;
        }
        if (!str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim(preg_replace('/\s+[#;].*$/', '', trim($v)));
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }

        if ($section === 'test' || $section === 'main') {
            $lk = strtolower($k);
            if ($lk === 'title') $cfg['title'] = $v;
            elseif ($lk === 'subject') $cfg['subject'] = $v;
            elseif ($lk === 'version') $cfg['version'] = QUIZZ_APP_VERSION; // service version comes from version.php
            elseif ($lk === 'time_minutes' || $lk === 'time') $cfg['timeMinutes'] = max(0, (int)$v);
            elseif ($lk === 'points_per_question' || $lk === 'points') $cfg['pointsPerQuestion'] = max(0.1, (float)$v);
            elseif ($lk === 'shuffle_questions') $cfg['shuffleQuestions'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'shuffle_answers') $cfg['shuffleAnswers'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_answers_in_summary') $cfg['showAnswersInSummary'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'question_version') $cfg['questionVersion'] = strtolower($v);
            elseif ($lk === 'block_repeat_ip') $cfg['blockRepeatIp'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif (in_array($lk, ['block_repeat_student_id', 'block_student_id', 'block_repeat_album'], true)) $cfg['blockRepeatStudentId'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'max_attempts_per_ip') $cfg['maxAttemptsPerIp'] = max(1, (int)$v);
            elseif ($lk === 'show_rule_test_dataset') $cfg['showRuleTestDataset'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_question_randomization') $cfg['showRuleQuestionRandomization'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_shuffle_answers') $cfg['showRuleShuffleAnswers'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_ip_limit') $cfg['showRuleIpLimit'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_index_limit') $cfg['showRuleIndexLimit'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_grade_scale') $cfg['showRuleGradeScale'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_rule_availability') $cfg['showRuleAvailability'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif (in_array($lk, ['maintenance_mode', 'maintenance', 'maintance_mode'], true)) $cfg['maintenanceMode'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
            elseif (in_array($lk, ['quiz_locked', 'test_locked', 'locked'], true)) $cfg['quizLocked'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
            elseif (in_array($lk, ['available_from', 'availability_from', 'date_from', 'start_date', 'valid_from'], true)) {
                $cfg['availableFromRaw'] = $v;
                $parsedDt = parse_availability_datetime_quiz($v);
                $cfg['availableFrom'] = ($parsedDt['valid'] && !$parsedDt['empty']) ? $parsedDt['formatted'] : '';
            } elseif (in_array($lk, ['available_to', 'available_until', 'availability_to', 'date_to', 'end_date', 'valid_to', 'valid_until'], true)) {
                $cfg['availableToRaw'] = $v;
                $parsedDt = parse_availability_datetime_quiz($v);
                $cfg['availableTo'] = ($parsedDt['valid'] && !$parsedDt['empty']) ? $parsedDt['formatted'] : '';
            }
            elseif (in_array($lk, ['maintenance_image', 'maintenance_img', 'maintance_image'], true)) $cfg['maintenanceImage'] = $v ?: 'UnderConstruction.png';
            elseif ($lk === 'allow_student_select_config') $cfg['allowStudentSelectConfig'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'show_description' || $lk === 'show_quiz_info') $cfg['showDescription'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'allow_change_language' || $lk === 'allow_language_change' || $lk === 'enable_language_change') $cfg['allowChangeLanguage'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
            elseif ($lk === 'password') $cfg['password'] = $v;
            elseif ($lk === 'student_group' || $lk === 'group') $cfg['studentGroup'] = $v;
            elseif ($lk === 'lock_student_group' || $lk === 'lock_group') $cfg['lockStudentGroup'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'uppercase_student_name' || $lk === 'uppercase_name' || $lk === 'student_name_uppercase') $cfg['uppercaseStudentName'] = in_array(strtolower($v), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'description') $cfg['description'] = str_replace('\n', "\n", $v);
        } elseif ($section === 'files') {
            $c = (int)$v;
            if ($c > 0) $cfg['files'][$k] = $c;
        } elseif ($section === 'open_files' || $section === 'files_open') {
            $c = (int)$v;
            if ($c > 0) $cfg['open_files'][$k] = $c;
        } elseif ($section === 'modules') {
            $c = (int)$v;
            if ($c > 0) $cfg['modules'][$k] = $c;
        } elseif ($section === 'grades') {
            if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $k)) {
                $cfg['grades'][$k] = $v;
            }
        }
    }

    if (empty($cfg['subject']) && !empty($cfg['title'])) {
        $cfg['subject'] = $cfg['title'];
    }
    return $cfg;
}

/**
 * Usuwa hasło z treści konfiguracji przekazywanej do przeglądarki.
 * Dodaje flagę password_required = yes, aby interfejs pokazał pole hasła.
 */
function sanitize_conf_text_public(string $text): string {
    $hasPassword = false;
    $out = [];
    // Never expose secret-like values to the browser, even if a config uses a
    // non-standard key. The `password` key additionally drives the password prompt.
    $secretPattern = '/^\s*(password|passwd|pass|secret|client[_-]?secret|api[_-]?key|apikey|private[_-]?key|token|access[_-]?token|refresh[_-]?token)\s*=\s*(.*)$/i';
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
        if (preg_match($secretPattern, $line, $m)) {
            if (strcasecmp((string)$m[1], 'password') === 0) {
                if (trim((string)($m[2] ?? '')) !== '') {
                    $hasPassword = true;
                }
                $out[] = 'password = ';
            } else {
                $out[] = $m[1] . ' = ';
            }
            continue;
        }
        if (preg_match('/^\s*password_required\s*=/i', $line)) {
            continue;
        }
        $out[] = $line;
    }
    if ($hasPassword) {
        $out[] = 'password_required = yes';
    }
    return implode("\n", $out);
}

$activeConfName = get_active_conf_name_quiz($confDir, $baseDir);
// Read the requested configuration defensively: $_GET values may be arrays
// (e.g. ?conf[]=x), which would otherwise cause a fatal TypeError in trim().
$requestedConfRaw = $_GET['conf'] ?? $_GET['file'] ?? $_GET['config'] ?? '';
$requestedConf = is_string($requestedConfRaw) ? trim($requestedConfRaw) : '';
$targetConfName = ($requestedConf !== '' && preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $requestedConf))
    ? $requestedConf
    : $activeConfName;

$confFilePath = resolve_conf_path_quiz($targetConfName, $confDir, $baseDir);
$confText = file_exists($confFilePath) ? (@file_get_contents($confFilePath) ?: '') : '';
if ($confText === '' && file_exists($confDir . '/quizz.conf')) {
    $confFilePath = $confDir . '/quizz.conf';
    $confText = @file_get_contents($confFilePath) ?: '';
}

$cfg = parse_conf_text_quiz($confText);

// Whether a student may choose a non-active configuration is governed by the
// ACTIVE configuration. Gating on the requested config instead would let a
// student bypass the restriction by naming any config that enables selection.
$activeConfPath = resolve_conf_path_quiz($activeConfName, $confDir, $baseDir);
$activeConfText = file_exists($activeConfPath) ? (@file_get_contents($activeConfPath) ?: '') : '';
$activeCfg = ($activeConfPath === $confFilePath) ? $cfg : parse_conf_text_quiz($activeConfText);
$activeAllowsSelect = !empty($activeCfg['allowStudentSelectConfig']);

if ($requestedConf !== '' && !$activeAllowsSelect && $targetConfName !== $activeConfName) {
    $targetConfName = $activeConfName;
    $confFilePath = resolve_conf_path_quiz($targetConfName, $confDir, $baseDir);
    $confText = file_exists($confFilePath) ? (@file_get_contents($confFilePath) ?: '') : '';
    $cfg = parse_conf_text_quiz($confText);
    $activeCfg = $cfg;
}

if (empty($cfg['allowChangeLanguage'])) {
    I18nManager::setLanguage('EN');
}

$clientIp = get_student_ip();
$isBlocked = false;
$blockMessage = '';
$attemptsLeft = $cfg['maxAttemptsPerIp'];

if ($cfg['blockRepeatIp']) {
    $regFile = is_dir($baseDir . '/questions') ? ($baseDir . '/questions/quizz_registry.json') : ($baseDir . '/quizz_registry.json');
    if (file_exists($regFile)) {
        $reg = json_decode(@file_get_contents($regFile) ?: '[]', true) ?: [];
        $attempts = 0;
        foreach ($reg as $entry) {
            if (($entry['ip'] ?? '') === $clientIp) {
                $attempts++;
            }
        }
        $attemptsLeft = max(0, $cfg['maxAttemptsPerIp'] - $attempts);
        if ($attempts >= $cfg['maxAttemptsPerIp']) {
            $isBlocked = true;
            $blockMessage = __t('quizz.ip_limit_reached', ['ip' => $clientIp, 'max' => $cfg['maxAttemptsPerIp']]);
        }
    }
}

$closedQuestionsCount = !empty($cfg['files']) ? array_sum($cfg['files']) : 0;
$openQuestionsCount = !empty($cfg['open_files']) ? array_sum($cfg['open_files']) : 0;
if ($closedQuestionsCount > 0 || $openQuestionsCount > 0) {
    $totalQuestions = $closedQuestionsCount + $openQuestionsCount;
} else {
    $totalQuestions = !empty($cfg['modules']) ? array_sum($cfg['modules']) : 0;
}
$maxPoints = $totalQuestions * $cfg['pointsPerQuestion'];
$timeText = ($cfg['timeMinutes'] > 0) ? __t('quizz.duration_minutes', ['minutes' => $cfg['timeMinutes']]) : __t('quizz.no_time_limit');

$availableConfigs = [];
if ($activeAllowsSelect) {
    $filesMap = [];
    if (is_dir($confDir)) {
        foreach (glob($confDir . '/*.conf') ?: [] as $fp) $filesMap[basename($fp)] = $fp;
    }
    foreach (glob($baseDir . '/*.conf') ?: [] as $fp) {
        $b = basename($fp);
        if (!isset($filesMap[$b])) $filesMap[$b] = $fp;
    }
    foreach ($filesMap as $b => $fp) {
        $parsed = parse_conf_text_quiz(@file_get_contents($fp) ?: '');
        $qClosed = !empty($parsed['files']) ? array_sum($parsed['files']) : 0;
        $qOpen = !empty($parsed['open_files']) ? array_sum($parsed['open_files']) : 0;
        $qC = ($qClosed > 0 || $qOpen > 0)
            ? ($qClosed + $qOpen)
            : (!empty($parsed['modules']) ? array_sum($parsed['modules']) : 0);
        $availParsed = check_availability_quiz($parsed);
        $availableConfigs[] = [
            'filename' => $b,
            'subject' => $parsed['subject'] ?? $b,
            'title' => $parsed['title'] ?? $b,
            'quizLocked' => !empty($parsed['quizLocked']),
            'availableFrom' => $availParsed['availableFrom'],
            'availableTo' => $availParsed['availableTo'],
            'availabilityStatus' => $availParsed['status'],
            'availabilityAllowed' => $availParsed['allowed'],
            'questionCount' => $qC,
            'isActive' => ($b === $activeConfName)
        ];
    }
}

$globalMaint = get_global_maintenance_status_quiz($confDir, $baseDir);
$isMaintenance = (bool)$globalMaint['maintenance'];
$maintImage = $globalMaint['image'] ?: 'UnderConstruction.png';
$isQuizLocked = !empty($cfg['quizLocked']);
$availInfo = check_availability_quiz($cfg);
$isAvailabilityBlocked = empty($availInfo['allowed']);
$availNoticeMessage = format_availability_notice_quiz($availInfo);
$availRuleText = format_availability_rule_quiz($availInfo);

$passwordRequired = trim((string)($cfg['password'] ?? '')) !== '';
$cfg['passwordRequired'] = $passwordRequired;
$cfg['password'] = '';
$publicConfText = sanitize_conf_text_public($confText);

$serverPayload = [
    'configSource' => $targetConfName,
    'rawConfig' => $publicConfText,
    'cfg' => $cfg,
    'passwordRequired' => $passwordRequired,
    'clientIp' => $clientIp,
    'isMaintenance' => $isMaintenance,
    'maintenanceImage' => $maintImage,
    'maintenanceMessage' => $isMaintenance ? __t('quizz.server_in_maintenance') : '',
    'isQuizLocked' => $isQuizLocked,
    'quizLockedMessage' => $isQuizLocked ? __t('quizz.quiz_locked_notice', [], 'This quiz is currently locked by the instructor and cannot be started.') : '',
    'availability' => $availInfo,
    'availabilityMessage' => $availNoticeMessage,
    'serverTimeTs' => time(),
    'isBlocked' => $isBlocked,
    'blockMessage' => $blockMessage,
    'attemptsLeft' => $attemptsLeft,
    'allowChangeLanguage' => (bool)($cfg['allowChangeLanguage'] ?? true),
    'availableConfigs' => $availableConfigs
];
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(__t('quizz.title', ['version' => QUIZZ_APP_VERSION], 'Quiz kontrolny - wersja ' . QUIZZ_APP_VERSION)) ?></title>
<link rel="icon" type="image/svg+xml" href="favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="images/favicon-32x32.png">
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="images/apple-touch-icon.png">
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
  max-width: 1200px;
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
  font-size: 1rem;
  font-weight: 700;
  color: #ffffff;
  line-height: 1.2;
}

.brand-title {
  font-size: 0.95rem;
  margin: 0;
  font-weight: 600;
  color: #eff6ff;
  line-height: 1.2;
}

.brand-version {
  display: block;
  font-size: 0.78rem;
  color: #cbd5e1;
  line-height: 1.2;
}

.topbar-right {
  display: flex;
  align-items: center;
  gap: 12px;
}

.topbar-status {
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: 0.88rem;
}

.student-tag {
  background: rgba(255, 255, 255, 0.15);
  padding: 4px 10px;
  border: 1px solid rgba(255, 255, 255, 0.3);
  color: #ffffff;
  font-weight: 600;
}

.btn-topbar-survey {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 5px 12px;
  font-size: 0.86rem;
  font-weight: 600;
  color: #ffffff;
  background: rgba(255, 255, 255, 0.15);
  border: 1px solid rgba(255, 255, 255, 0.35);
  text-decoration: none;
  cursor: pointer;
  white-space: nowrap;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.btn-topbar-survey:hover {
  background: #ffffff;
  border-color: #ffffff;
  color: var(--brand);
  text-decoration: none;
}

.btn-topbar-survey:focus-visible {
  outline: 2px solid #ffffff;
  outline-offset: 2px;
}

.topbar-timer {
  background: #ffffff;
  color: var(--brand);
  padding: 4px 10px;
  font-weight: 800;
  font-family: var(--mono);
  font-size: 0.95rem;
  border: 1px solid rgba(255, 255, 255, 0.4);
}

.topbar-timer.is-warning {
  background: #fef08a;
  color: #854d0e;
}

.topbar-timer.is-danger {
  background: #fecaca;
  color: #991b1b;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 8px 14px;
  font-size: 0.88rem;
  font-weight: 600;
  border: 1px solid transparent;
  cursor: pointer;
  background: #e2e8f0;
  color: #0f172a;
  text-decoration: none;
  font-family: inherit;
  transition: background 0.15s, border-color 0.15s;
}

.btn:hover {
  background: #cbd5e1;
}

.btn-primary {
  background: var(--accent);
  color: #ffffff;
  border-color: var(--accent);
}

.btn-primary:hover {
  background: #1d4ed8;
}

.btn-dark {
  background: var(--brand);
  color: #ffffff;
  border-color: var(--brand);
}

.btn-dark:hover {
  background: var(--brand-dark);
}

.btn:disabled,
.btn[disabled] {
  opacity: 0.45;
  cursor: not-allowed;
  pointer-events: none;
}

.btn-success {
  background: var(--success);
  color: #ffffff;
  border-color: var(--success);
}

.btn-success:hover {
  background: #166534;
  border-color: #166534;
}

.btn-danger {
  background: var(--danger);
  color: #ffffff;
  border-color: var(--danger);
}

.btn-danger:hover {
  background: #991b1b;
}

.btn-dark-danger,
#finishBtn {
  background: #7f1d1d;
  color: #ffffff;
  border-color: #7f1d1d;
}

.btn-dark-danger:hover,
#finishBtn:hover {
  background: #991b1b;
  border-color: #991b1b;
}

.btn-ghost {
  background: transparent;
  border-color: #cbd5e1;
  color: var(--text);
}

.btn-ghost:hover {
  background: #f1f5f9;
}

.btn-white {
  background: #ffffff;
  color: var(--brand);
  border-color: #ffffff;
}

.btn-white:hover {
  background: #f8fafc;
}

.btn-lg {
  padding: 10px 20px;
  font-size: 1rem;
}

main.wrap {
  padding-top: 24px;
  padding-bottom: 48px;
}

.card {
  background: var(--panel);
  border: 1px solid var(--line);
  padding: 20px;
  margin-bottom: 24px;
}

.hero {
  margin-bottom: 20px;
  padding-bottom: 14px;
  border-bottom: 1px solid var(--line);
}

.hero-kicker {
  font-size: 0.78rem;
  text-transform: uppercase;
  color: var(--accent);
  font-weight: 800;
  letter-spacing: 0.05em;
}

.hero h2 {
  margin: 4px 0 6px 0;
  font-size: 1.55rem;
  font-weight: 700;
}

.hero p {
  margin: 0;
  color: var(--muted);
  font-size: 0.95rem;
}

.start-grid {
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  gap: 24px;
}

@media (max-width: 860px) {
  .start-grid {
    grid-template-columns: 1fr;
  }
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}

@media (max-width: 560px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}

[hidden],
.field[hidden] {
  display: none !important;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.field label {
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--text);
}

.field .req {
  color: var(--danger);
}

input[type="text"] {
  width: 100%;
  padding: 8px 10px;
  font-family: inherit;
  font-size: 0.92rem;
  border: 1px solid var(--line-strong);
  background: #ffffff;
  color: var(--text);
}

input[type="text"]:focus {
  outline: 2px solid var(--accent);
  outline-offset: -1px;
}

textarea.quiz-info-readonly {
  width: 100%;
  height: 180px;
  max-height: 190px;
  resize: none;
  overflow-y: auto;
  padding: 10px 12px;
  font-family: inherit;
  font-size: 0.88rem;
  line-height: 1.5;
  border: 1px solid var(--line-strong);
  background: #f8fafc;
  color: var(--text);
  box-sizing: border-box;
}

textarea.quiz-info-readonly:focus {
  outline: 2px solid var(--accent);
  outline-offset: -1px;
}

.rule-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 14px;
}

.rule-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 6px 0;
  border-bottom: 1px dashed var(--line);
  font-size: 0.88rem;
}

.rule-row span {
  color: var(--muted);
}

.rule-row strong {
  color: var(--text);
}

.scale-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}

.scale-chip {
  background: #f1f5f9;
  border: 1px solid var(--line);
  padding: 4px 8px;
  font-size: 0.8rem;
}

.scale-chip strong {
  color: var(--brand);
}

.notice {
  padding: 12px 14px;
  margin-bottom: 16px;
  border-left: 4px solid var(--accent);
  background: #f8fafc;
  font-size: 0.88rem;
}

.notice-info {
  border-color: var(--accent);
  background: var(--brand-light);
  color: #1e3a8a;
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

.error-text {
  color: var(--danger);
  font-size: 0.85rem;
  margin-top: 8px;
  font-weight: 600;
}

/* Widok Quizu */
.quiz-layout {
  display: grid;
  grid-template-columns: 1fr 300px;
  gap: 24px;
}

@media (max-width: 900px) {
  .quiz-layout {
    grid-template-columns: 1fr;
  }
}

.quiz-main {
  display: flex;
  flex-direction: column;
}

.quiz-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--line);
  margin-bottom: 16px;
}

.quiz-counter {
  font-size: 0.9rem;
  font-weight: 700;
  color: var(--muted);
}

.module-badge {
  background: #eff6ff;
  color: var(--accent);
  border: 1px solid #bfdbfe;
  padding: 3px 8px;
  font-size: 0.78rem;
  font-weight: 700;
}

.question-text {
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.45;
  margin: 0 0 20px 0;
  color: var(--text);
}

.options-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-bottom: 24px;
}

.option-item {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--line);
  background: #ffffff;
  cursor: pointer;
  transition: background 0.1s, border-color 0.1s;
}

.option-item:hover {
  background: #f8fafc;
  border-color: var(--line-strong);
}

.option-item.is-selected {
  background: #eff6ff;
  border-color: var(--accent);
}

.option-letter {
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  background: #f1f5f9;
  border: 1px solid var(--line-strong);
  font-weight: 800;
  font-size: 0.8rem;
  color: var(--brand);
  flex: 0 0 auto;
}

.option-item.is-selected .option-letter {
  background: var(--accent);
  color: #ffffff;
  border-color: var(--accent);
}

.option-content {
  flex: 1 1 auto;
  font-size: 0.92rem;
  line-height: 1.45;
}

.quiz-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: auto;
  padding-top: 16px;
  border-top: 1px solid var(--line);
  flex-wrap: wrap;
}

.side-stack {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.timer-card {
  text-align: center;
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 16px;
  border-top: 4px solid var(--accent);
}

.timer-caption {
  font-size: 0.78rem;
  text-transform: uppercase;
  color: var(--muted);
  font-weight: 700;
  letter-spacing: 0.04em;
}

.timer-big {
  font-size: 2.2rem;
  font-weight: 900;
  font-family: var(--mono);
  color: var(--brand);
  margin: 4px 0 8px 0;
}

.progress-track {
  height: 6px;
  background: #e2e8f0;
  overflow: hidden;
}

.progress-bar {
  height: 100%;
  background: var(--accent);
  width: 100%;
  transition: width 1s linear;
}

.palette-grid {
  display: grid;
  grid-template-columns: repeat(6, 1fr);
  gap: 6px;
  margin-top: 10px;
}

.palette-btn {
  aspect-ratio: 1;
  border: 1px solid var(--line);
  background: #ffffff;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  display: grid;
  place-items: center;
  color: var(--muted);
}

.palette-btn:hover {
  background: #f1f5f9;
}

.palette-btn.is-current {
  border: 2px solid var(--accent);
  color: var(--accent);
}

.palette-btn.is-answered {
  background: var(--brand);
  color: #ffffff;
  border-color: var(--brand);
}

.palette-btn.is-answered.is-current {
  outline: 2px solid var(--accent);
  outline-offset: 1px;
}

/* Wyniki */
.result-hero {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 24px;
  margin-bottom: 24px;
  border-left: 6px solid var(--accent);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
}

.result-hero.passed {
  border-left-color: var(--success);
}

.result-hero.failed {
  border-left-color: var(--danger);
}

.score-badge {
  font-size: 2.4rem;
  font-weight: 900;
  color: var(--brand);
  font-family: var(--mono);
}

.grade-box {
  padding: 10px 18px;
  border: 2px solid var(--line-strong);
  text-align: center;
}

.grade-box.passed {
  border-color: var(--success);
  background: var(--success-bg);
  color: #14532d;
}

.grade-box.failed {
  border-color: var(--danger);
  background: var(--danger-bg);
  color: #7f1d1d;
}

.grade-num {
  font-size: 2.2rem;
  font-weight: 900;
  line-height: 1;
}

.grade-label {
  font-size: 0.76rem;
  text-transform: uppercase;
  font-weight: 700;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 14px;
  margin-bottom: 24px;
}

.stat-box {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 14px;
}

.stat-val {
  font-size: 1.5rem;
  font-weight: 800;
  color: var(--brand);
}

.stat-label {
  font-size: 0.78rem;
  color: var(--muted);
  text-transform: uppercase;
  font-weight: 700;
}

table.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.88rem;
}

table.data-table th,
table.data-table td {
  padding: 8px 12px;
  text-align: left;
  border-bottom: 1px solid var(--line);
}

table.data-table th {
  background: #f8fafc;
  font-weight: 700;
  color: var(--muted);
}

/* Przegląd pytań */
.review-item {
  border: 1px solid var(--line);
  background: #ffffff;
  padding: 16px;
  margin-bottom: 14px;
}

.review-item.status-correct {
  border-left: 5px solid var(--success);
}

.review-item.status-wrong {
  border-left: 5px solid var(--danger);
}

.review-item.status-unanswered {
  border-left: 5px solid #94a3b8;
}

.review-item.status-open {
  border-left: 5px solid #8b5cf6;
}

.review-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 8px;
  font-size: 0.8rem;
  color: var(--muted);
}

.review-options {
  list-style: none;
  padding: 0;
  margin: 10px 0 0 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.review-opt {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 6px 10px;
  border: 1px solid #edf2f7;
  font-size: 0.86rem;
}

.review-opt.is-correct {
  background: #f0fdf4;
  border-color: #86efac;
  font-weight: 600;
}

.review-opt.is-wrong-selected {
  background: #fef2f2;
  border-color: #fca5a5;
}

.tag-correct {
  background: var(--success);
  color: #ffffff;
  font-size: 0.68rem;
  padding: 2px 6px;
  font-weight: 700;
  margin-left: auto;
}

.tag-wrong {
  background: var(--danger);
  color: #ffffff;
  font-size: 0.68rem;
  padding: 2px 6px;
  font-weight: 700;
  margin-left: auto;
}

/* Modal */
.modal {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  z-index: 1000;
}

.modal[hidden] {
  display: none;
}

.modal-panel {
  background: #ffffff;
  max-width: 500px;
  width: 100%;
  padding: 20px;
  border: 1px solid var(--line-strong);
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.modal-panel h3 {
  margin-top: 0;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 18px;
}

footer.footer {
  background: #ffffff;
  border-top: 1px solid var(--line);
  padding: 16px 0;
  color: var(--muted);
  font-size: 0.82rem;
  text-align: center;
}
footer.footer a,
footer.footer a:hover {
  color: inherit;
  text-decoration: none;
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
<script>
  window.__SERVER_CONFIG__ = <?= json_encode($serverPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: json_encode(['error' => json_last_error_msg()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<?= I18nManager::renderClientScript() ?>
</head>
<body>

<header class="topbar">
  <div class="wrap topbar-inner">
    <div class="brand">
      <span class="brand-badge" aria-hidden="true"><?= htmlspecialchars(__t('common.quizz_brand')) ?></span>
      <div class="brand-info">
        <div class="brand-type"><?= htmlspecialchars(__t('common.control_test')) ?></div>
        <h1 class="brand-title" id="headerTitle"><?= htmlspecialchars($cfg['subject'] ?? 'Kryptologia') ?></h1>
        <small class="brand-version" id="headerSubtitle"><?= htmlspecialchars(preg_match('/^wersja\\s+/i', (string)$cfg['version']) ? $cfg['version'] : __t('common.version', ['version' => $cfg['version']])) ?></small>
      </div>
    </div>
    <div class="topbar-right">
      <div class="topbar-status" id="topbarStatus" hidden>
        <span class="student-tag" id="topStudent"><?= htmlspecialchars(__t('common.student_badge')) ?></span>
      </div>
      <div id="langSelectorContainer"<?= empty($cfg['allowChangeLanguage']) ? ' hidden style="display:none"' : '' ?>>
        <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
      </div>
      <a href="form/" target="_blank" rel="noopener noreferrer" class="btn-topbar-survey" title="<?= htmlspecialchars(__t('common.open_survey_tooltip')) ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
          <polyline points="14 2 14 8 20 8"></polyline>
          <line x1="16" y1="13" x2="8" y2="13"></line>
          <line x1="16" y1="17" x2="8" y2="17"></line>
          <polyline points="10 9 9 9 8 9"></polyline>
        </svg>
        <span><?= htmlspecialchars(__t('common.anonymous_survey')) ?></span>
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="opacity:0.8;">
          <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
          <polyline points="15 3 21 3 21 9"></polyline>
          <line x1="10" y1="14" x2="21" y2="3"></line>
        </svg>
      </a>
    </div>
  </div>
</header>

<main class="wrap">
  <!-- EKRAN KONSERWACJI: MAINTENANCE MODE -->
  <section id="screen-maintenance" class="card" <?= $isMaintenance ? '' : 'hidden' ?> style="max-width:820px;margin:30px auto;padding:36px 32px;text-align:center;border-top:5px solid #d97706;background:#ffffff;box-shadow:0 4px 20px rgba(0,0,0,0.06);">
    <div style="display:inline-flex;align-items:center;gap:8px;background:#fffbeb;color:#92400e;border:1px solid #fde68a;padding:6px 14px;font-weight:700;font-size:0.85rem;letter-spacing:0.05em;text-transform:uppercase;margin-bottom:16px;">
      <span>🛠</span>
      <span><?= htmlspecialchars(__t('quizz.maintenance_badge')) ?></span>
    </div>

    <h2 style="font-size:1.85rem;font-weight:800;color:var(--text);margin:0 0 10px 0;"><?= htmlspecialchars(__t('quizz.maintenance_title')) ?></h2>
    <p style="font-size:1.05rem;color:var(--muted);max-width:620px;margin:0 auto 24px auto;"><?= htmlspecialchars(__t('quizz.maintenance_desc')) ?></p>

    <!-- Grafika UnderConstruction.png z fallbackiem SVG (wyskalowana do szerokości okna) -->
    <div style="margin:20px auto 24px auto;width:100%;max-width:720px;">
      <img id="maintImg"
           src="UnderConstruction.png"
           alt="<?= htmlspecialchars(__t('quizz.under_construction', [], 'UNDER CONSTRUCTION')) ?>"
           style="width:100%;max-width:720px;height:auto;display:block;margin:0 auto;border:1px solid var(--line);box-shadow:0 4px 14px rgba(0,0,0,0.06);"
           onerror="if(!this.dataset.fallbackTried && this.getAttribute('src')!=='UnderConstruction.png' && !this.src.endsWith('/UnderConstruction.png')){this.dataset.fallbackTried='1';this.src='UnderConstruction.png';}else{this.style.display='none';document.getElementById('maintFallbackGraphic').style.display='block';}">
      <div id="maintFallbackGraphic" style="display:none;padding:28px 20px;background:#fffdf5;border:2px dashed #f59e0b;margin:0 auto;width:100%;max-width:720px;box-sizing:border-box;">
        <svg width="84" height="84" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="margin:0 auto 14px auto;display:block;">
          <rect x="2" y="6" width="20" height="12"></rect>
          <path d="M12 2v4"></path>
          <path d="M12 18v4"></path>
          <path d="M4.93 4.93l2.83 2.83"></path>
          <path d="M16.24 16.24l2.83 2.83"></path>
          <path d="M2 12h4"></path>
          <path d="M18 12h4"></path>
          <path d="M4.93 19.07l2.83-2.83"></path>
          <path d="M16.24 7.76l2.83-2.83"></path>
          <circle cx="12" cy="12" r="3"></circle>
        </svg>
        <div style="font-weight:800;font-size:1.15rem;color:#92400e;letter-spacing:0.04em;"><?= htmlspecialchars(__t('quizz.under_construction')) ?></div>
        <div style="font-size:0.88rem;color:#b45309;margin-top:4px;"><?= htmlspecialchars(__t('quizz.under_construction_sub')) ?></div>
      </div>
    </div>

    <!-- Metadane quizu -->
    <div style="background:#f8fafc;border:1px solid var(--line);padding:14px 20px;max-width:720px;margin:0 auto 20px auto;text-align:left;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;font-size:0.9rem;">
      <div>
        <span style="display:block;font-size:0.75rem;text-transform:uppercase;color:var(--muted);font-weight:700;"><?= htmlspecialchars(__t('quizz.subject')) ?></span>
        <strong id="maintSubject" style="color:var(--brand);font-size:1.05rem;"><?= htmlspecialchars($cfg['subject'] ?? 'Kryptologia') ?></strong>
      </div>
      <div>
        <span style="display:block;font-size:0.75rem;text-transform:uppercase;color:var(--muted);font-weight:700;"><?= htmlspecialchars(__t('quizz.version')) ?></span>
        <strong id="maintVersion" style="font-size:1.05rem;"><?= htmlspecialchars(preg_match('/^wersja\\s+/i', (string)$cfg['version']) ? $cfg['version'] : __t('common.version', ['version' => $cfg['version']])) ?></strong>
      </div>
      <div>
        <span style="display:block;font-size:0.75rem;text-transform:uppercase;color:var(--muted);font-weight:700;"><?= htmlspecialchars(__t('quizz.server_status')) ?></span>
        <span style="display:inline-block;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:2px 8px;font-weight:700;font-size:0.8rem;"><?= htmlspecialchars(__t('quizz.maintenance_status')) ?></span>
      </div>
      <div>
        <span style="display:block;font-size:0.75rem;text-transform:uppercase;color:var(--muted);font-weight:700;"><?= htmlspecialchars(__t('quizz.access')) ?></span>
        <span style="font-size:0.85rem;color:var(--muted);"><?= htmlspecialchars(__t('quizz.access_blocked')) ?></span>
      </div>
    </div>

    <p id="maintCustomMsg" style="font-size:0.92rem;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;padding:10px 14px;max-width:720px;margin:0 auto 20px auto;" hidden></p>

    <!-- Przyciski akcji -->
    <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap;margin-top:20px;">
      <button type="button" class="btn btn-dark" onclick="location.reload()" style="padding:10px 22px;font-weight:700;">
        <?= htmlspecialchars(__t('quizz.check_availability_btn')) ?>
      </button>
    </div>
  </section>

  <!-- EKRAN 1: START -->
  <section id="screen-start" <?= ($isMaintenance || $isBlocked) ? 'hidden' : '' ?>>
    <div class="hero">
      <span class="hero-kicker"><?= htmlspecialchars(__t('common.control_test')) ?></span>
      <h2 id="heroTitle"><?= htmlspecialchars($cfg['subject'] ?? 'Kryptologia') ?></h2>
      <p id="heroSubtitle"><?= htmlspecialchars(__t('quizz.hero_subtitle')) ?></p>
    </div>

    <div id="resumeNotice" class="notice notice-warning" hidden>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <span id="resumeText"><?= htmlspecialchars(__t('quizz.resume_notice')) ?></span>
        <div style="display:flex;gap:8px">
          <button type="button" class="btn btn-dark btn-sm" id="resumeBtn"><?= htmlspecialchars(__t('quizz.resume_btn')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="resumeDiscardBtn"><?= htmlspecialchars(__t('quizz.resume_discard_btn')) ?></button>
        </div>
      </div>
    </div>

    <div id="fileProtocolNotice" class="notice notice-info" hidden>
      <strong><?= htmlspecialchars(__t('common.warning', [], 'Uwaga:')) ?></strong> <?= htmlspecialchars(__t('quizz.local_file_cors_warning')) ?>
      <div style="margin-top:8px">
        <input type="file" id="localFilesInput" multiple accept=".json,.txt" style="font-size:0.85rem">
      </div>
    </div>

    <!-- Wybór konfiguracji przez studenta (widoczny tylko gdy zezwolono w konfiguracji) -->
    <div id="studentConfigSelectorCard" class="card" style="margin-bottom:18px;border-left:4px solid var(--primary);background:#f8fafc;" hidden>
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
        <div>
          <label for="studentConfigSelect" style="font-weight:700;font-size:0.95rem;color:var(--text);display:block;margin-bottom:4px">
            <?= htmlspecialchars(__t('quizz.student_dataset_label')) ?>
          </label>
          <span style="font-size:0.82rem;color:var(--muted)"><?= htmlspecialchars(__t('quizz.student_dataset_hint')) ?></span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
          <select id="studentConfigSelect" style="padding:8px 12px;font-size:0.9rem;font-weight:700;min-width:240px;border:1px solid var(--line);background:#ffffff;">
            <!-- Opcje ładowane dynamicznie z serwera -->
          </select>
          <button type="button" class="btn btn-primary btn-sm" id="btnStudentApplyConfig"><?= htmlspecialchars(__t('quizz.apply_dataset_btn')) ?></button>
        </div>
      </div>
    </div>

    <div class="start-grid">
      <form id="studentForm" class="card" novalidate>
        <h3 style="margin-top:0"><?= htmlspecialchars(__t('quizz.student_data_heading')) ?></h3>
        <p class="field-hint" style="color:var(--muted);font-size:0.82rem;margin-top:-6px;margin-bottom:14px"><?= htmlspecialchars(__t('quizz.required_fields_hint')) ?></p>

        <div class="form-grid">
          <div class="field">
            <label for="firstName"><?= htmlspecialchars(__t('quizz.first_name')) ?> <span class="req">*</span></label>
            <input type="text" id="firstName" name="firstName" required minlength="3" autocomplete="given-name" maxlength="50" placeholder="<?= htmlspecialchars(__t('quizz.first_name_placeholder')) ?>" spellcheck="false">
          </div>
          <div class="field">
            <label for="lastName"><?= htmlspecialchars(__t('quizz.last_name')) ?> <span class="req">*</span></label>
            <input type="text" id="lastName" name="lastName" required minlength="3" autocomplete="family-name" maxlength="60" placeholder="<?= htmlspecialchars(__t('quizz.last_name_placeholder')) ?>" spellcheck="false">
          </div>
          <div class="field">
            <label for="studentId"><?= htmlspecialchars(__t('quizz.student_id')) ?> <span class="req">*</span></label>
            <input type="text" id="studentId" name="studentId" required autocomplete="off" maxlength="25" placeholder="<?= htmlspecialchars(__t('quizz.student_id_placeholder')) ?>" spellcheck="false">
          </div>
          <div class="field">
            <label for="studentGroup"><?= htmlspecialchars(__t('quizz.student_group')) ?></label>
            <input type="text" id="studentGroup" name="studentGroup" autocomplete="off" maxlength="30" placeholder="<?= htmlspecialchars(__t('quizz.student_group_placeholder')) ?>" spellcheck="false" value="<?= htmlspecialchars($cfg['studentGroup'] ?? '') ?>" <?= !empty($cfg['lockStudentGroup']) ? 'readonly style="background:#f1f5f9;cursor:not-allowed;" title="' . htmlspecialchars(__t('quizz.group_locked_hint', [], 'Group has been set by examiner.')) . '"' : '' ?>>
          </div>
          <div class="field" id="quizPasswordField" style="<?= empty($cfg['passwordRequired']) ? 'display:none;' : '' ?>">
            <label for="quizPassword"><?= htmlspecialchars(__t('quizz.quiz_password_label', [], 'Quiz password')) ?> <span class="req">*</span></label>
            <input type="password" id="quizPassword" name="quizPassword" autocomplete="current-password" placeholder="<?= htmlspecialchars(__t('quizz.quiz_password_placeholder', [], 'Enter password provided by examiner...')) ?>">
            <span style="font-size:0.78rem;color:var(--muted)"><?= htmlspecialchars(__t('quizz.quiz_password_hint', [], 'This quiz requires an access password.')) ?></span>
          </div>
        </div>

        <div id="quizLockedNotice" class="notice notice-danger" <?= $isQuizLocked ? '' : 'hidden' ?>><?= htmlspecialchars(__t('quizz.quiz_locked_notice', [], 'This quiz is currently locked by the instructor and cannot be started.')) ?></div>
        <div id="quizAvailabilityNotice" class="notice notice-danger" <?= $isAvailabilityBlocked ? '' : 'hidden' ?>><?= htmlspecialchars($availNoticeMessage) ?></div>
        <div id="ipNotice" class="notice notice-danger" hidden></div>
        <div id="startError" class="error-text" role="alert"></div>

        <div style="margin-top:20px;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
          <button type="submit" class="btn btn-primary btn-lg" id="startBtn" <?= ($isQuizLocked || $isBlocked || $isAvailabilityBlocked) ? 'disabled' : '' ?>><?= htmlspecialchars(__t('quizz.start_quiz_btn')) ?></button>
          <span style="font-size:0.82rem;color:var(--muted)"><?= htmlspecialchars(__t('quizz.auto_finish_hint')) ?></span>
        </div>

        <div class="field" id="quizInfoField" style="margin-top:18px;<?= empty($cfg['showDescription']) ? 'display:none;' : '' ?>" <?= empty($cfg['showDescription']) ? 'hidden' : '' ?>>
          <label for="quizInfoReadonly" style="font-weight:700;font-size:0.9rem;color:var(--brand);margin-bottom:6px;display:flex;align-items:center;gap:6px">
            <span><?= htmlspecialchars(__t('quizz.quiz_info_label')) ?></span>
          </label>
          <textarea id="quizInfoReadonly" readonly class="quiz-info-readonly"><?= htmlspecialchars($cfg['description'] ?? '') ?></textarea>
        </div>
      </form>

      <div class="card">
        <h3 style="margin-top:0"><?= htmlspecialchars(__t('quizz.rules_heading')) ?></h3>
        <div class="rule-list" id="rulesList">
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.subject')) ?></span><strong><?= htmlspecialchars($cfg['subject'] ?? 'Kryptologia') ?></strong></div>
          <?php if ($cfg['showRuleTestDataset'] ?? true): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.student_dataset_label')) ?></span><strong><?= htmlspecialchars($targetConfName) ?></strong></div>
          <?php endif; ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.questions_count')) ?></span><strong><?= $totalQuestions > 0 ? htmlspecialchars(__t('quizz.questions_unit', ['count' => $totalQuestions])) : htmlspecialchars(__t('quizz.questions_by_db')) ?></strong></div>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.duration')) ?></span><strong><?= htmlspecialchars($timeText) ?></strong></div>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.points_per_q')) ?></span><strong><?= $cfg['pointsPerQuestion'] ?> <?= htmlspecialchars(__t('quizz.points_unit')) ?></strong></div>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.max_points')) ?></span><strong><?= $maxPoints > 0 ? "{$maxPoints} " . htmlspecialchars(__t('quizz.points_unit')) : '-' ?></strong></div>
          <?php if ($availRuleText !== '' && ($cfg['showRuleAvailability'] ?? true)): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.rule_availability', [], 'Availability window')) ?></span><strong><?= htmlspecialchars($availRuleText) ?></strong></div>
          <?php endif; ?>
          <?php if ($cfg['showRuleQuestionRandomization'] ?? true): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.rule_shuffle_questions')) ?></span><strong><?= $cfg['shuffleQuestions'] ? htmlspecialchars(__t('common.yes')) : htmlspecialchars(__t('common.no')) ?></strong></div>
          <?php endif; ?>
          <?php if ($cfg['showRuleShuffleAnswers'] ?? true): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.shuffle_answers')) ?></span><strong><?= $cfg['shuffleAnswers'] ? htmlspecialchars(__t('common.yes')) : htmlspecialchars(__t('common.no')) ?></strong></div>
          <?php endif; ?>
          <?php if ($cfg['showRuleIpLimit'] ?? true): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.rule_ip_block')) ?></span><strong><?= $cfg['blockRepeatIp'] ? htmlspecialchars(__t('quizz.ip_block_yes', ['max' => $cfg['maxAttemptsPerIp']])) : htmlspecialchars(__t('quizz.no_limit')) ?></strong></div>
          <?php endif; ?>
          <?php if ($cfg['showRuleIndexLimit'] ?? true): ?>
          <div class="rule-row"><span><?= htmlspecialchars(__t('quizz.index_limit')) ?></span><strong><?= $cfg['blockRepeatStudentId'] ? htmlspecialchars(__t('quizz.index_block_yes')) : htmlspecialchars(__t('quizz.no_limit')) ?></strong></div>
          <?php endif; ?>
        </div>
        <div id="gradeScaleBlock" <?= ($cfg['showRuleGradeScale'] ?? true) ? '' : 'hidden' ?>>
          <div style="font-size:0.8rem;font-weight:700;color:var(--muted);margin-top:12px"><?= htmlspecialchars(__t('quizz.grading_scale')) ?></div>
          <div class="scale-chips" id="gradeChips">
            <?php foreach ($cfg['grades'] as $gr => $th): ?>
              <?php if (preg_match('/^[0-9]+(\.[0-9]+)?$/', (string)$gr)): ?>
                <span class="chip"><strong><?= htmlspecialchars((string)$gr) ?></strong>: <?= htmlspecialchars((string)$th) ?></span>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
        <div id="configNote" style="display:none"></div>
      </div>
    </div>
  </section>

  <!-- EKRAN 2: QUIZ -->
  <section id="screen-quiz" hidden>
    <div class="quiz-layout">
      <div class="card quiz-main">
        <div class="quiz-meta">
          <span class="quiz-counter" id="questionCounter"><?= htmlspecialchars(__t('quizz.question_counter', ['current' => 1, 'total' => 1])) ?></span>
          <span class="module-badge" id="moduleBadge">-</span>
        </div>

        <h2 class="question-text" id="questionText"></h2>
        <div class="options-list" id="optionsList" role="radiogroup"></div>
        <div id="openAnswerContainer" style="display:none;margin-top:16px;">
          <label for="studentOpenAnswer" style="display:block;font-weight:700;margin-bottom:8px;font-size:0.95rem;">
            <?= htmlspecialchars(__t('quizz.enter_open_answer', [], 'Enter your answer:')) ?>
          </label>
          <textarea id="studentOpenAnswer" rows="8" style="width:100%;padding:12px;font-family:inherit;font-size:0.95rem;border:1px solid var(--line);border-radius:0 !important;resize:vertical;outline:none;" placeholder="<?= htmlspecialchars(__t('quizz.open_answer_placeholder', [], 'Type your detailed answer to this open question here...')) ?>"></textarea>
          <div style="font-size:0.8rem;color:var(--muted);margin-top:4px;">
            <?= htmlspecialchars(__t('quizz.open_answer_help', [], 'Your written answer will be saved and reviewed by the examiner.')) ?>
          </div>
        </div>

        <div class="quiz-actions">
          <button type="button" class="btn btn-success" id="prevBtn"><?= htmlspecialchars(__t('quizz.prev_btn')) ?></button>
          <button type="button" class="btn btn-success" id="nextBtn"><?= htmlspecialchars(__t('quizz.next_btn')) ?></button>
          <span style="flex:1 1 auto"></span>
          <button type="button" class="btn btn-dark-danger" id="finishBtn"><?= htmlspecialchars(__t('quizz.finish_btn')) ?></button>
        </div>
      </div>

      <div class="side-stack">
        <div class="card timer-card">
          <div class="timer-caption"><?= htmlspecialchars(__t('quizz.remaining_time')) ?></div>
          <div class="timer-big" id="timerBig">--:--</div>
          <div class="progress-track"><div class="progress-bar" id="progressBar"></div></div>
        </div>

        <div class="card">
          <h4 style="margin:0 0 6px 0;font-size:0.92rem"><?= htmlspecialchars(__t('quizz.question_nav')) ?></h4>
          <div style="font-size:0.8rem;color:var(--muted);margin-bottom:10px" id="answeredProgress"><?= htmlspecialchars(__t('quizz.answered_count', ['answered' => 0, 'total' => 0])) ?></div>
          <div class="palette-grid" id="paletteGrid"></div>
          <div style="margin-top:12px;font-size:0.75rem;color:var(--muted);display:flex;flex-direction:column;gap:4px">
            <div><span style="display:inline-block;width:10px;height:10px;background:var(--brand);margin-right:6px"></span> <?= htmlspecialchars(__t('quizz.answered_legend')) ?></div>
            <div><span style="display:inline-block;width:10px;height:10px;border:2px solid var(--accent);margin-right:6px"></span> <?= htmlspecialchars(__t('quizz.current_legend')) ?></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- EKRAN 3: RESULT -->
  <section id="screen-result" hidden>
    <div class="result-hero" id="resultHero">
      <div>
        <div style="font-size:0.85rem;color:var(--muted);font-weight:700;text-transform:uppercase"><?= htmlspecialchars(__t('quizz.final_result')) ?></div>
        <div class="score-badge" id="resultScore">0 / 0 <?= htmlspecialchars(__t('quizz.points_unit')) ?></div>
        <div style="font-size:1.1rem;font-weight:700;margin-top:4px" id="resultPercent">0% <?= htmlspecialchars(__t('quizz.of_points')) ?></div>
        <div style="font-size:0.86rem;color:var(--muted);margin-top:4px" id="resultStudentInfo"></div>
      </div>
      <div class="grade-box" id="resultGradeBox">
        <div class="grade-num" id="resultGradeNum">2.0</div>
        <div class="grade-label" id="resultGradeLabel"><?= htmlspecialchars(__t('quizz.grade_name_20', [], 'fail')) ?></div>
      </div>
    </div>

    <div class="stats-grid">
      <div class="stat-box">
        <div class="stat-val" id="statCorrect">0</div>
        <div class="stat-label"><?= htmlspecialchars(__t('quizz.correct_answers')) ?></div>
      </div>
      <div class="stat-box">
        <div class="stat-val" id="statWrong">0</div>
        <div class="stat-label"><?= htmlspecialchars(__t('quizz.wrong_answers')) ?></div>
      </div>
      <div class="stat-box">
        <div class="stat-val" id="statUnanswered">0</div>
        <div class="stat-label"><?= htmlspecialchars(__t('quizz.unanswered')) ?></div>
      </div>
      <div class="stat-box">
        <div class="stat-val" id="statDuration">0 min</div>
        <div class="stat-label"><?= htmlspecialchars(__t('quizz.elapsed_time')) ?></div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin-top:0"><?= htmlspecialchars(__t('quizz.module_stats')) ?></h3>
      <div style="overflow-x:auto">
        <table class="data-table" id="moduleStatsTable">
          <thead>
            <tr>
              <th><?= htmlspecialchars(__t('quizz.th_module')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_questions')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_correct')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_wrong')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_none')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_points')) ?></th>
              <th><?= htmlspecialchars(__t('quizz.th_percent')) ?></th>
            </tr>
          </thead>
          <tbody id="moduleStatsBody"></tbody>
        </table>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:12px;margin-bottom:24px;flex-wrap:wrap">
      <button type="button" class="btn btn-dark" id="printBtn"><?= htmlspecialchars(__t('quizz.print_btn')) ?></button>
      <button type="button" class="btn btn-ghost" id="newTestBtn"><?= htmlspecialchars(__t('quizz.new_test_btn')) ?></button>
      <span style="font-size:0.84rem;color:var(--muted)" id="saveServerStatus"><?= htmlspecialchars(__t('quizz.saving_result_server')) ?></span>
    </div>

    <div class="card" id="reviewCard" hidden>
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:10px">
        <h3 style="margin:0"><?= htmlspecialchars(__t('quizz.review_heading')) ?></h3>
        <button type="button" class="btn btn-ghost btn-sm" id="toggleReviewBtn"><?= htmlspecialchars(__t('quizz.toggle_review_show')) ?></button>
      </div>
      <div id="reviewContainer" hidden></div>
    </div>
  </section>

  <!-- EKRAN 4: ERROR -->
  <section id="screen-error" hidden>
    <div class="card" style="border-top:4px solid var(--danger)">
      <h2 style="color:var(--danger);margin-top:0"><?= htmlspecialchars(__t('quizz.error_cannot_run')) ?></h2>
      <p id="errorMessage" style="color:var(--muted)"></p>
      <div style="margin-top:18px">
        <button type="button" class="btn btn-dark" onclick="location.reload()"><?= htmlspecialchars(__t('quizz.refresh_page')) ?></button>
      </div>
    </div>
  </section>
</main>

<!-- Modal potwierdzenia -->
<div class="modal" id="confirmModal" role="dialog" aria-modal="true" hidden>
  <div class="modal-panel">
    <h3 id="modalTitle"><?= htmlspecialchars(__t('quizz.confirm_finish_title')) ?></h3>
    <p id="modalMessage"><?= htmlspecialchars(__t('quizz.confirm_finish_msg')) ?></p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="modalCancelBtn"><?= htmlspecialchars(__t('common.cancel')) ?></button>
      <button type="button" class="btn btn-dark-danger" id="modalConfirmBtn"><?= htmlspecialchars(__t('quizz.finish_btn')) ?></button>
    </div>
  </div>
</div>

<footer class="footer">
  <div class="wrap">
    <?php
    $footerCopyrightHtml = htmlspecialchars(__t('common.copyright', ['version' => QUIZZ_APP_VERSION]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo str_replace(
        ['Igor Brzeżek', 'NETStudio Sp. z o.o.'],
        [
            '<a href="https://github.com/IgorBrzezek" target="_blank" rel="noopener noreferrer">Igor Brzeżek</a>',
            '<a href="https://netstudio.net.pl/" target="_blank" rel="noopener noreferrer">NETStudio Sp. z o.o.</a>',
        ],
        $footerCopyrightHtml
    );
    ?>
  </div>
</footer>

<script>
(() => {
  'use strict';

  const SESSION_KEY = 'kryptologia_quiz_session_v1';
  // Grade designations come from the active language dictionary.
  const GRADE_NAME_KEYS = {
    '2.0': 'quizz.grade_name_20',
    '3.0': 'quizz.grade_name_30',
    '3.5': 'quizz.grade_name_35',
    '4.0': 'quizz.grade_name_40',
    '4.5': 'quizz.grade_name_45',
    '5.0': 'quizz.grade_name_50'
  };

  function gradeName(grade) {
    const key = GRADE_NAME_KEYS[grade];
    return key ? I18n.t(key, null, '') : '';
  }

  const state = {
    cfg: null,
    questions: [],
    student: null,
    currentIndex: 0,
    answers: {},
    startedAt: 0,
    finishedAt: 0,
    timeLimitSeconds: 0,
    timerId: null,
    submitted: false,
    autoSubmitted: false,
    submitting: false,
    attemptToken: '',
    configSource: 'quizz.conf',
    manualFilesData: {},
    serverOffsetMs: 0,
    ipBlocked: false,
    availabilityBlocked: false,
    availabilityTimerId: null
  };
  window.__quizState = state;

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  document.addEventListener('DOMContentLoaded', init);

  async function init() {
    bindEvents();
    if (location.protocol === 'file:') {
      $('#fileProtocolNotice').hidden = false;
    }

    try {
      // Jeśli otrzymaliśmy dane z PHP, użyj ich natychmiast bez opóźnień
      if (window.__SERVER_CONFIG__) {
        if (typeof window.__SERVER_CONFIG__.serverTimeTs === 'number') {
          state.serverOffsetMs = (window.__SERVER_CONFIG__.serverTimeTs * 1000) - Date.now();
        }
        state.cfg = (window.__SERVER_CONFIG__.cfg && window.__SERVER_CONFIG__.cfg.files && window.__SERVER_CONFIG__.cfg.grades)
          ? window.__SERVER_CONFIG__.cfg
          : parseConfig(window.__SERVER_CONFIG__.rawConfig || '');
        state.configSource = window.__SERVER_CONFIG__.configSource || 'quizz.conf';
        updateUiWithConfig();

        if (window.__SERVER_CONFIG__.isMaintenance || state.cfg.maintenanceMode) {
          showMaintenanceScreen(window.__SERVER_CONFIG__.maintenanceMessage, window.__SERVER_CONFIG__.maintenanceImage || state.cfg.maintenanceImage);
          return;
        }

        if (window.__SERVER_CONFIG__.isBlocked) {
          state.ipBlocked = true;
          const notice = $('#ipNotice');
          if (notice) {
            notice.textContent = window.__SERVER_CONFIG__.blockMessage || I18n.t('quizz.ip_blocked');
            notice.hidden = false;
          }
          refreshStartButtonDisabled();
        }
        syncQuizLockUi();
        syncQuizAvailabilityUi(window.__SERVER_CONFIG__.availability ? {
          availabilityAllowed: window.__SERVER_CONFIG__.availability.allowed,
          availabilityStatus: window.__SERVER_CONFIG__.availability.status,
          availableFrom: window.__SERVER_CONFIG__.availability.availableFrom,
          availableTo: window.__SERVER_CONFIG__.availability.availableTo,
          availabilityMessage: window.__SERVER_CONFIG__.availabilityMessage
        } : null);
        scheduleAvailabilityTimer();

        if ($('#screen-start')) $('#screen-start').hidden = false;
        renderRules();

        if (state.cfg.allowStudentSelectConfig) {
          await setupStudentConfigSelector();
        } else {
          const selectorCard = $('#studentConfigSelectorCard');
          if (selectorCard) selectorCard.hidden = true;
        }

        checkResumeSession();
        return;
      }

      // Fallback: asynchroniczny odczyt konfiguracji
      if (location.protocol !== 'file:') {
        const accessCheck = await checkIpAccess();
        if (accessCheck && (accessCheck.maintenance || accessCheck.maintenanceMode)) {
          showMaintenanceScreen(accessCheck.message, accessCheck.maintenanceImage);
          return;
        }
      }

      const configText = await loadConfigText();
      state.cfg = parseConfig(configText);
      updateUiWithConfig();

      if (state.cfg.maintenanceMode) {
        showMaintenanceScreen(null, state.cfg.maintenanceImage);
        return;
      }

      if ($('#screen-start')) $('#screen-start').hidden = false;
      renderRules();

      if (state.cfg.allowStudentSelectConfig) {
        await setupStudentConfigSelector();
      } else {
        const selectorCard = $('#studentConfigSelectorCard');
        if (selectorCard) selectorCard.hidden = true;
      }

      checkResumeSession();
      if (location.protocol !== 'file:') {
        await checkIpAccess();
      }
    } catch (err) {
      showError(err.message || String(err));
    }
  }

  function parseAvailabilityDateTime(raw) {
    const clean = String(raw || '').trim();
    if (!clean) {
      return { empty: true, valid: true, ts: null, formatted: '' };
    }
    let day = 0, month = 0, year = 0, hour = 0, minute = 0, second = 0;
    let m = clean.match(/^(\d{2})[-.](\d{2})[-.](\d{4})\s+(\d{2}):(\d{2})(?::(\d{2}))?$/);
    if (m) {
      day = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      year = parseInt(m[3], 10);
      hour = parseInt(m[4], 10);
      minute = parseInt(m[5], 10);
      second = m[6] ? parseInt(m[6], 10) : 0;
    } else {
      m = clean.match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})(?::(\d{2}))?$/);
      if (!m) {
        return { empty: false, valid: false, ts: null, formatted: '' };
      }
      year = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      day = parseInt(m[3], 10);
      hour = parseInt(m[4], 10);
      minute = parseInt(m[5], 10);
      second = m[6] ? parseInt(m[6], 10) : 0;
    }
    if (year < 1970 || year > 2100 || month < 1 || month > 12 || day < 1 || day > 31 || hour < 0 || hour > 23 || minute < 0 || minute > 59 || second < 0 || second > 59) {
      return { empty: false, valid: false, ts: null, formatted: '' };
    }
    const dt = new Date(year, month - 1, day, hour, minute, second, 0);
    if (
      isNaN(dt.getTime())
      || dt.getFullYear() !== year
      || dt.getMonth() !== month - 1
      || dt.getDate() !== day
      || dt.getHours() !== hour
      || dt.getMinutes() !== minute
    ) {
      return { empty: false, valid: false, ts: null, formatted: '' };
    }
    const pad = (n) => String(n).padStart(2, '0');
    return {
      empty: false,
      valid: true,
      ts: dt.getTime(),
      formatted: `${pad(day)}-${pad(month)}-${year} ${pad(hour)}:${pad(minute)}`
    };
  }

  function evaluateQuizAvailability(cfg, nowMsOverride = null) {
    const nowMs = (typeof nowMsOverride === 'number') ? nowMsOverride : (Date.now() + (state.serverOffsetMs || 0));
    const fromRaw = (cfg && (cfg.availableFromRaw !== undefined ? cfg.availableFromRaw : cfg.availableFrom)) || '';
    const toRaw = (cfg && (cfg.availableToRaw !== undefined ? cfg.availableToRaw : cfg.availableTo)) || '';
    const f = parseAvailabilityDateTime(fromRaw);
    const t = parseAvailabilityDateTime(toRaw);
    const availableFrom = f.valid ? f.formatted : '';
    const availableTo = t.valid ? t.formatted : '';

    if (!f.valid || !t.valid) {
      return { allowed: false, status: 'invalid_format', availableFrom, availableTo, fromTs: null, toTs: null };
    }
    if (f.ts !== null && t.ts !== null && f.ts >= t.ts) {
      return { allowed: false, status: 'invalid_range', availableFrom, availableTo, fromTs: f.ts, toTs: t.ts };
    }
    if (f.ts !== null && nowMs < f.ts) {
      return { allowed: false, status: 'not_started', availableFrom, availableTo, fromTs: f.ts, toTs: t.ts };
    }
    if (t.ts !== null && nowMs >= t.ts) {
      return { allowed: false, status: 'expired', availableFrom, availableTo, fromTs: f.ts, toTs: t.ts };
    }
    return { allowed: true, status: 'open', availableFrom, availableTo, fromTs: f.ts, toTs: t.ts };
  }

  function formatAvailabilityRuleText(cfg) {
    const f = parseAvailabilityDateTime((cfg && (cfg.availableFromRaw !== undefined ? cfg.availableFromRaw : cfg.availableFrom)) || '');
    const t = parseAvailabilityDateTime((cfg && (cfg.availableToRaw !== undefined ? cfg.availableToRaw : cfg.availableTo)) || '');
    const fromStr = (f.valid && !f.empty) ? f.formatted : '';
    const toStr = (t.valid && !t.empty) ? t.formatted : '';
    if (fromStr && toStr) {
      return I18n.t('quizz.availability_from_to', { from: fromStr, to: toStr }, `${fromStr} to ${toStr}`);
    }
    if (fromStr) {
      return I18n.t('quizz.availability_from_only', { from: fromStr }, `From ${fromStr}`);
    }
    if (toStr) {
      return I18n.t('quizz.availability_to_only', { to: toStr }, `Until ${toStr}`);
    }
    return '';
  }

  function formatAvailabilityNoticeText(avail) {
    if (!avail || avail.allowed) return '';
    const from = avail.availableFrom || '';
    const to = avail.availableTo || '';
    if (avail.status === 'not_started') {
      if (from && to) {
        return I18n.t('quizz.availability_not_started_range', { from, to }, `This quiz is not available yet. Available from ${from} to ${to}.`);
      }
      return I18n.t('quizz.availability_not_started', { from }, `This quiz is not available yet. Available from ${from}.`);
    }
    if (avail.status === 'expired') {
      return I18n.t('quizz.availability_expired', { to, from }, `The availability window for this quiz has ended (available until ${to}).`);
    }
    return I18n.t('quizz.availability_invalid', null, 'The quiz availability schedule is configured incorrectly. Contact the instructor.');
  }

  function refreshStartButtonDisabled() {
    const isLocked = Boolean((state.cfg && state.cfg.quizLocked) || (window.__SERVER_CONFIG__ && window.__SERVER_CONFIG__.isQuizLocked && !state.cfg));
    const startBtn = $('#startBtn');
    if (startBtn) {
      startBtn.disabled = Boolean(isLocked || state.ipBlocked || state.availabilityBlocked);
    }
  }

  function syncQuizLockUi(msg) {
    const isLocked = Boolean((state.cfg && state.cfg.quizLocked) || (window.__SERVER_CONFIG__ && window.__SERVER_CONFIG__.isQuizLocked && !state.cfg));
    const lockNotice = $('#quizLockedNotice');
    if (lockNotice) {
      lockNotice.textContent = msg || I18n.t('quizz.quiz_locked_notice', null, 'This quiz is currently locked by the instructor and cannot be started.');
      lockNotice.hidden = !isLocked;
    }
    refreshStartButtonDisabled();
    return isLocked;
  }

  function syncQuizAvailabilityUi(serverData = null) {
    let avail = state.cfg ? evaluateQuizAvailability(state.cfg) : { allowed: true, status: 'open', availableFrom: '', availableTo: '' };
    let msg = '';
    if (serverData && typeof serverData.availabilityAllowed === 'boolean') {
      avail = {
        allowed: serverData.availabilityAllowed,
        status: serverData.availabilityStatus || (serverData.availabilityAllowed ? 'open' : 'expired'),
        availableFrom: serverData.availableFrom || avail.availableFrom || '',
        availableTo: serverData.availableTo || avail.availableTo || '',
        fromTs: avail.fromTs || null,
        toTs: avail.toTs || null
      };
      msg = serverData.availabilityMessage || serverData.error || '';
    }
    if (!avail.allowed && !msg) {
      msg = formatAvailabilityNoticeText(avail);
    }
    state.availabilityBlocked = !avail.allowed;
    const notice = $('#quizAvailabilityNotice');
    if (notice) {
      notice.textContent = avail.allowed ? '' : msg;
      notice.hidden = avail.allowed;
    }
    refreshStartButtonDisabled();
    return avail;
  }

  function scheduleAvailabilityTimer() {
    if (state.availabilityTimerId) {
      clearTimeout(state.availabilityTimerId);
      state.availabilityTimerId = null;
    }
    if (!state.cfg || ($('#screen-start') && $('#screen-start').hidden)) {
      return;
    }
    const avail = evaluateQuizAvailability(state.cfg);
    const nowMs = Date.now() + (state.serverOffsetMs || 0);
    let nextEdgeMs = null;
    if (avail.status === 'not_started' && avail.fromTs !== null) {
      nextEdgeMs = avail.fromTs - nowMs;
    } else if (avail.status === 'open' && avail.toTs !== null) {
      nextEdgeMs = avail.toTs - nowMs;
    }
    if (nextEdgeMs !== null && nextEdgeMs > 0) {
      const delay = Math.min(Math.max(250, nextEdgeMs + 250), 2147483000);
      state.availabilityTimerId = setTimeout(async () => {
        if ($('#screen-start') && $('#screen-start').hidden) return;
        syncQuizAvailabilityUi();
        if (location.protocol !== 'file:') {
          await checkIpAccess();
        }
        scheduleAvailabilityTimer();
      }, delay);
    }
  }

  function updateUiWithConfig() {
    const subjectName = state.cfg.subject || state.cfg.title || 'Cryptography';
    const rawVersion = state.cfg.version || window.__APP_VERSION__;
    const cleanVer = rawVersion.replace(/^(?:wersja|version)\s+/i, '');
    const versionText = I18n.t('common.version', { version: cleanVer }, `Version ${cleanVer}`);

    if ($('#heroTitle')) $('#heroTitle').textContent = subjectName;
    if ($('#headerTitle')) $('#headerTitle').textContent = subjectName;
    if ($('#headerSubtitle')) $('#headerSubtitle').textContent = versionText;
    document.title = `${I18n.t('common.control_test', null, 'Assessment Test')} - ${subjectName} (${versionText})`;

    const descField = $('#quizInfoField');
    const descTextarea = $('#quizInfoReadonly');
    if (descField && descTextarea) {
      const show = !!state.cfg.showDescription;
      descField.hidden = !show;
      descField.style.display = show ? '' : 'none';
      descTextarea.value = state.cfg.description || '';
    }

    const pwdField = $('#quizPasswordField');
    if (pwdField) {
      const hasPwd = Boolean(state.cfg.passwordRequired || (state.cfg.password && state.cfg.password.trim() !== ''));
      pwdField.style.display = hasPwd ? '' : 'none';
    }

    const grpInput = $('#studentGroup');
    if (grpInput && state.cfg) {
      if (state.cfg.studentGroup) {
        grpInput.value = state.cfg.studentGroup;
      }
      if (state.cfg.lockStudentGroup) {
        grpInput.readOnly = true;
        grpInput.setAttribute('readonly', 'readonly');
        grpInput.style.background = '#f1f5f9';
        grpInput.style.cursor = 'not-allowed';
        grpInput.title = I18n.t('quizz.group_locked_hint', null, 'Group has been set by examiner.');
      } else {
        grpInput.readOnly = false;
        grpInput.removeAttribute('readonly');
        grpInput.style.background = '';
        grpInput.style.cursor = '';
        grpInput.title = '';
      }
    }

    const firstInput = $('#firstName');
    const lastInput = $('#lastName');
    if (firstInput && lastInput && state.cfg) {
      if (state.cfg.uppercaseStudentName) {
        firstInput.style.textTransform = 'uppercase';
        lastInput.style.textTransform = 'uppercase';
      } else {
        firstInput.style.textTransform = '';
        lastInput.style.textTransform = '';
      }
    }

    const langWrap = $('#langSelectorContainer') || ($('#langSelect') ? $('#langSelect').closest('.lang-selector-wrap') : null);
    if (langWrap) {
      const allowLang = state.cfg.allowChangeLanguage !== false;
      langWrap.hidden = !allowLang;
      langWrap.style.display = allowLang ? '' : 'none';
    }
    syncQuizLockUi();
    syncQuizAvailabilityUi();
    scheduleAvailabilityTimer();
  }

  async function setupStudentConfigSelector() {
    const card = $('#studentConfigSelectorCard');
    const select = $('#studentConfigSelect');
    const btn = $('#btnStudentApplyConfig');
    if (!card || !select) return;

    try {
      let configs = [];
      for (const ep of ['save_summary.php?action=list_configs', 'api/configs', 'api/list_configs']) {
        try {
          const res = await fetch(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`);
          if (res.ok) {
            const data = await res.json();
            if (data && data.ok && Array.isArray(data.configs)) {
              configs = data.configs;
              break;
            }
          }
        } catch (_) {}
      }

      if (configs.length > 0) {
        card.hidden = false;
        select.innerHTML = configs.map(c => {
          const isSelected = (c.filename === state.configSource);
          const qCount = c.questionCount > 0 ? ` (${I18n.t('quizz.questions_unit', {count: c.questionCount})})` : '';
          const lockedTag = c.quizLocked ? ` [${I18n.t('quizz.locked_badge', null, 'LOCKED')}]` : '';
          const availTag = (!c.quizLocked && c.availabilityStatus === 'not_started')
            ? ` [${I18n.t('quizz.scheduled_badge', null, 'SCHEDULED')}]`
            : ((!c.quizLocked && c.availabilityStatus === 'expired') ? ` [${I18n.t('quizz.ended_badge', null, 'ENDED')}]` : '');
          return `<option value="${escapeHtml(c.filename)}" ${isSelected ? 'selected' : ''}>${escapeHtml(c.subject || c.title || c.filename)}${qCount}${escapeHtml(lockedTag || availTag)}</option>`;
        }).join('');

        if (btn && !btn.dataset.bound) {
          btn.dataset.bound = '1';
          btn.addEventListener('click', async () => {
            const chosen = select.value;
            if (!chosen) return;
            btn.disabled = true;
            btn.textContent = I18n.t('quizz.loading', null, 'Loading...');
            try {
              state.ipBlocked = false;
              state.availabilityBlocked = false;
              const ipNotice = $('#ipNotice');
              if (ipNotice) ipNotice.hidden = true;
              const startErr = $('#startError');
              if (startErr) startErr.textContent = '';
              const text = await loadConfigText(chosen);
              state.cfg = parseConfig(text);
              state.configSource = chosen;
              updateUiWithConfig();
              renderRules();
              if (state.cfg.maintenanceMode) {
                showMaintenanceScreen(null, state.cfg.maintenanceImage);
              } else if (location.protocol !== 'file:') {
                await checkIpAccess(chosen);
              }
            } catch (err) {
              alert(I18n.t('quizz.questions_package_error', {error: err.message}));
            } finally {
              btn.disabled = false;
              btn.textContent = I18n.t('quizz.apply_dataset_btn', null, 'Load dataset');
            }
          });
        }
      } else {
        card.hidden = true;
      }
    } catch (_) {
      card.hidden = true;
    }
  }

  function bindEvents() {
    $('#studentForm').addEventListener('submit', onStartSubmit);
    $('#prevBtn').addEventListener('click', () => goToQuestion(state.currentIndex - 1));
    $('#nextBtn').addEventListener('click', () => goToQuestion(state.currentIndex + 1));
    $('#finishBtn').addEventListener('click', () => confirmFinish());
    $('#printBtn').addEventListener('click', () => window.print());
    $('#newTestBtn').addEventListener('click', () => {
      sessionStorage.removeItem(SESSION_KEY);
      location.reload();
    });
    $('#toggleReviewBtn').addEventListener('click', toggleReview);

    $('#resumeBtn').addEventListener('click', resumeSession);
    $('#resumeDiscardBtn').addEventListener('click', discardSession);

    $('#modalCancelBtn').addEventListener('click', () => { $('#confirmModal').hidden = true; });
    $('#modalConfirmBtn').addEventListener('click', () => {
      $('#confirmModal').hidden = true;
      submitQuiz(false);
    });

    // Obsługa wczytania plików lokalnych przy protokole file://
    $('#localFilesInput').addEventListener('change', onLocalFilesSelected);

    // Klawisze skrótów podczas quizu
    document.addEventListener('keydown', (e) => {
      if (!$('#screen-quiz').hidden) {
        if (e.key === 'ArrowLeft') goToQuestion(state.currentIndex - 1);
        if (e.key === 'ArrowRight') goToQuestion(state.currentIndex + 1);
        if (['1', '2', '3', '4'].includes(e.key)) {
          selectAnswer(parseInt(e.key, 10) - 1);
        }
      }
    });

    window.addEventListener('beforeunload', (e) => {
      if (!state.submitted && state.startedAt > 0) {
        e.preventDefault();
        e.returnValue = I18n.t('quizz.quiz_in_progress_confirm');
      }
    });
  }

  async function loadConfigText(overrideFile = '') {
    const urlParams = new URLSearchParams(window.location.search);
    const urlConfigFile = urlParams.get('config') || '';

    // Pobranie danych aktywnej konfiguracji z serwera
    let activeData = null;
    const activeEndpoints = [
      `save_summary.php?action=get_config&t=${Date.now()}`,
      `api/config?t=${Date.now()}`
    ];
    for (const ep of activeEndpoints) {
      try {
        const res = await fetch(ep);
        if (res.ok) {
          activeData = await res.json();
          if (activeData && activeData.config) break;
        }
      } catch (_) {}
    }

    let targetFile = overrideFile;
    if (!targetFile && activeData && activeData.config) {
      const activeParsed = parseConfig(activeData.config);
      // Student może wybrać plik z parametru URL tylko jeśli w konfiguracji zezwolono na wybór studenta
      if (activeParsed.allowStudentSelectConfig && urlConfigFile) {
        targetFile = urlConfigFile;
      }
    }

    if (targetFile) {
      const candidates = [
        `save_summary.php?action=get_config&file=${encodeURIComponent(targetFile)}&t=${Date.now()}`,
        `api/config?file=${encodeURIComponent(targetFile)}&t=${Date.now()}`
      ];
      for (const url of candidates) {
        try {
          const res = await fetch(url);
          if (res.ok) {
            const data = await res.json().catch(() => null);
            if (data && data.config) {
              state.configSource = targetFile;
              return data.config;
            }
          }
        } catch (_) {}
      }
    }

    if (activeData && activeData.config) {
      state.configSource = activeData.filename || activeData.activeConfig || 'quizz.conf';
      return activeData.config;
    }

    // Bezpieczne pobranie aktywnej konfiguracji przez API serwera
    const apiFallbackUrls = [
      `save_summary.php?action=get_config&t=${Date.now()}`,
      `api/config?t=${Date.now()}`
    ];
    for (const url of apiFallbackUrls) {
      try {
        const res = await fetch(url);
        if (res.ok) {
          const data = await res.json().catch(() => null);
          if (data && data.config) {
            state.configSource = data.filename || data.activeConfig || 'quizz.conf';
            return data.config;
          }
        }
      } catch (_) {}
    }

    state.configSource = I18n.t('quizz.default_builtin_config', null, 'built-in default');
    return getDefaultConfigText();
  }

  function getDefaultConfigText() {
    return `
[test]
title = Kryptologia
subject = Kryptologia
version = ${window.__APP_VERSION__}
time_minutes = 30
points_per_question = 2
shuffle_questions = yes
shuffle_answers = yes
show_answers_in_summary = yes
question_version = json
block_repeat_ip = no
max_attempts_per_ip = 1
maintenance_mode = no
maintenance_image = UnderConstruction.png
allow_student_select_config = no

[files]
LAB2_90_30_pytania_proste.json = 2
LAB3_90_30_pytania_proste.json = 2
LAB4_90_30_pytania_proste.json = 2
LAB5_90_30_pytania_proste.json = 2
LAB6_90_30_pytania_proste.json = 2
LAB7_90_30_pytania_proste.json = 2
LAB8_90_30_pytania_proste.json = 2

[grades]
2.0 = 0
3.0 = 50%
3.5 = 60%
4.0 = 70%
4.5 = 80%
5.0 = 90%
`;
  }

  function parseConfig(text) {
    const res = {
      title: 'Kryptologia',
      subject: 'Kryptologia',
      version: window.__APP_VERSION__,
      hasExplicitSubject: false,
      maintenanceMode: false,
      quizLocked: false,
      availableFrom: '',
      availableTo: '',
      availableFromRaw: '',
      availableToRaw: '',
      maintenanceImage: 'UnderConstruction.png',
      allowStudentSelectConfig: false,
      showDescription: false,
      allowChangeLanguage: true,
      password: '',
      passwordRequired: false,
      studentGroup: '',
      lockStudentGroup: false,
      description: '',
      timeMinutes: 30,
      pointsPerQuestion: 2,
      shuffleQuestions: true,
      shuffleAnswers: true,
      showAnswersInSummary: true,
      questionVersion: 'json',
      blockRepeatIp: false,
      blockRepeatStudentId: false,
      maxAttemptsPerIp: 1,
      showRuleTestDataset: true,
      showRuleQuestionRandomization: true,
      showRuleShuffleAnswers: true,
      showRuleIpLimit: true,
      showRuleIndexLimit: true,
      showRuleGradeScale: true,
      showRuleAvailability: true,
      files: {},
      open_files: {},
      modules: {},
      grades: {}
    };

    let section = 'main';
    for (const rawLine of text.split(/\r?\n/)) {
      const line = rawLine.trim();
      if (!line || line.startsWith('#') || line.startsWith(';')) continue;
      if (line.startsWith('[') && line.endsWith(']')) {
        section = line.slice(1, -1).trim().toLowerCase();
        continue;
      }
      const eq = line.indexOf('=');
      if (eq < 0) continue;
      const key = line.slice(0, eq).trim();
      let val = line.slice(eq + 1).trim().replace(/\s+[#;].*$/, '').trim();
      if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
        val = val.slice(1, -1);
      }

      if (section === 'test' || section === 'main') {
        const lk = key.toLowerCase();
        if (lk === 'subject') {
          res.subject = val;
          res.hasExplicitSubject = true;
        }
        if (lk === 'title') {
          res.title = val;
          if (!res.hasExplicitSubject) {
            if (/^Quiz kontrolny z\s+(.+)$/i.test(val)) {
              res.subject = val.replace(/^Quiz kontrolny z\s+/i, '');
            } else {
              res.subject = val;
            }
          }
        }
        // The service version is defined only in version.php.
        if (lk === 'version') res.version = window.__APP_VERSION__;
        if (lk === 'time_minutes') res.timeMinutes = Math.max(0, parseInt(val, 10) || 0);
        if (lk === 'points_per_question') res.pointsPerQuestion = Math.max(0.1, parseFloat(val) || 2);
        if (lk === 'shuffle_questions') res.shuffleQuestions = /^(1|true|yes|tak|y)$/i.test(val);
        if (lk === 'shuffle_answers') res.shuffleAnswers = /^(1|true|yes|tak|y)$/i.test(val);
        if (lk === 'show_answers_in_summary') res.showAnswersInSummary = /^(1|true|yes|tak|y)$/i.test(val);
        if (lk === 'question_version') res.questionVersion = val.toLowerCase();
        if (lk === 'block_repeat_ip') res.blockRepeatIp = /^(1|true|yes|tak|y)$/i.test(val);
        if (lk === 'block_repeat_student_id' || lk === 'block_student_id' || lk === 'block_repeat_album') {
          res.blockRepeatStudentId = /^(1|true|yes|tak|y)$/i.test(val);
        }
        if (lk === 'max_attempts_per_ip' || lk === 'attempts_per_ip' || lk === 'max_attempts' || lk === 'allowed_attempts_per_ip') {
          res.maxAttemptsPerIp = Math.max(1, parseInt(val, 10) || 1);
        }
        if (lk === 'show_rule_test_dataset') res.showRuleTestDataset = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_question_randomization') res.showRuleQuestionRandomization = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_shuffle_answers') res.showRuleShuffleAnswers = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_ip_limit') res.showRuleIpLimit = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_index_limit') res.showRuleIndexLimit = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_grade_scale') res.showRuleGradeScale = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'show_rule_availability') res.showRuleAvailability = /^(1|true|yes|tak|on|y)$/i.test(val);
        if (lk === 'maintenance_mode' || lk === 'maintenance' || lk === 'maintance_mode') {
          res.maintenanceMode = /^(1|true|yes|tak|y|on|aktywny|włączony)$/i.test(val);
        }
        if (lk === 'quiz_locked' || lk === 'test_locked' || lk === 'locked') {
          res.quizLocked = /^(1|true|yes|tak|y|on|aktywny|włączony)$/i.test(val);
        }
        if (lk === 'available_from' || lk === 'availability_from' || lk === 'date_from' || lk === 'start_date' || lk === 'valid_from') {
          res.availableFromRaw = val;
          const p = parseAvailabilityDateTime(val);
          res.availableFrom = (p.valid && !p.empty) ? p.formatted : '';
        }
        if (lk === 'available_to' || lk === 'available_until' || lk === 'availability_to' || lk === 'date_to' || lk === 'end_date' || lk === 'valid_to' || lk === 'valid_until') {
          res.availableToRaw = val;
          const p = parseAvailabilityDateTime(val);
          res.availableTo = (p.valid && !p.empty) ? p.formatted : '';
        }
        if (lk === 'maintenance_image' || lk === 'maintenance_img' || lk === 'maintance_image') {
          res.maintenanceImage = val;
        }
        if (lk === 'allow_student_select_config' || lk === 'allow_student_config' || lk === 'student_select_config') {
          res.allowStudentSelectConfig = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'show_description' || lk === 'show_quiz_info') {
          res.showDescription = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'allow_change_language' || lk === 'allow_language_change' || lk === 'enable_language_change') {
          res.allowChangeLanguage = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'password') {
          res.password = val;
        }
        if (lk === 'password_required') {
          res.passwordRequired = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'student_group' || lk === 'group') {
          res.studentGroup = val;
        }
        if (lk === 'lock_student_group' || lk === 'lock_group') {
          res.lockStudentGroup = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'uppercase_student_name' || lk === 'uppercase_name' || lk === 'student_name_uppercase') {
          res.uppercaseStudentName = /^(1|true|yes|tak|on|y)$/i.test(val);
        }
        if (lk === 'description') {
          res.description = val.replace(/\\n/g, '\n');
        }
      } else if (section === 'files') {
        const count = parseInt(val, 10);
        if (count > 0) res.files[key] = count;
      } else if (section === 'open_files' || section === 'files_open') {
        const count = parseInt(val, 10);
        if (count > 0) res.open_files[key] = count;
      } else if (section === 'modules') {
        const count = parseInt(val, 10);
        if (count > 0) res.modules[key] = count;
      } else if (section === 'grades') {
        if (/^[0-9]+(\.[0-9]+)?$/.test(key)) {
          res.grades[key] = val;
        }
      }
    }

    if (!Object.keys(res.grades).length) {
      res.grades = { '2.0': '0', '3.0': '50%', '3.5': '60%', '4.0': '70%', '4.5': '80%', '5.0': '90%' };
    }

    return res;
  }

  function renderRules() {
    const cfg = state.cfg;
    let totalQuestions = 0;

    const closedQuestionsCount = Object.values(cfg.files || {}).reduce((s, c) => s + (parseInt(c, 10) || 0), 0);
    const openQuestionsCount = Object.values(cfg.open_files || {}).reduce((s, c) => s + (parseInt(c, 10) || 0), 0);

    if (closedQuestionsCount > 0 || openQuestionsCount > 0) {
      totalQuestions = closedQuestionsCount + openQuestionsCount;
    } else if (Object.keys(cfg.modules || {}).length) {
      totalQuestions = Object.values(cfg.modules).reduce((s, c) => s + (parseInt(c, 10) || 0), 0);
    }

    const maxPoints = totalQuestions * cfg.pointsPerQuestion;
    const ptsUnit = I18n.t('quizz.points_unit', null, 'pts');
    const timeText = cfg.timeMinutes > 0 ? I18n.t('quizz.duration_minutes', {minutes: cfg.timeMinutes}) : I18n.t('quizz.no_time_limit');
    const yesText = I18n.t('common.yes', null, 'yes');
    const noText = I18n.t('common.no', null, 'no');

    const rows = [
      [I18n.t('quizz.subject', null, 'Subject'), cfg.subject || cfg.title || '-']
    ];
    if (cfg.showRuleTestDataset !== false) {
      rows.push([I18n.t('quizz.student_dataset_label', null, 'Test Dataset'), state.configSource || 'quizz.conf']);
    }
    const availRule = formatAvailabilityRuleText(cfg);
    if (availRule && cfg.showRuleAvailability !== false) {
      rows.push([I18n.t('quizz.rule_availability', null, 'Availability window'), availRule]);
    }
    rows.push(
      [I18n.t('quizz.rule_questions_count', null, 'Questions count'), I18n.t('quizz.questions_unit', {count: totalQuestions})],
      [I18n.t('quizz.rule_duration', null, 'Time limit'), timeText],
      [I18n.t('quizz.points_per_q', null, 'Points per question'), `${cfg.pointsPerQuestion} ${ptsUnit}`],
      [I18n.t('quizz.rule_max_points', null, 'Maximum points'), `${maxPoints.toFixed(1)} ${ptsUnit}`]
    );

    if (cfg.showRuleQuestionRandomization !== false) {
      rows.push([I18n.t('quizz.rule_shuffle_questions', null, 'Question randomization'), cfg.shuffleQuestions ? yesText : noText]);
    }
    if (cfg.showRuleShuffleAnswers !== false) {
      rows.push([I18n.t('quizz.shuffle_answers', null, 'Shuffle answer choices'), cfg.shuffleAnswers ? yesText : noText]);
    }
    if (cfg.showRuleIpLimit !== false) {
      rows.push([I18n.t('quizz.rule_ip_block', null, 'IP attempt limit'), cfg.blockRepeatIp ? I18n.t('quizz.ip_block_enabled', {max: cfg.maxAttemptsPerIp || 1}) : I18n.t('quizz.ip_block_disabled', null, 'disabled')]);
    }
    if (cfg.showRuleIndexLimit !== false) {
      rows.push([I18n.t('quizz.index_limit', null, 'Index Number attempt limit'), cfg.blockRepeatStudentId ? I18n.t('quizz.index_block_yes', null, 'Yes (one attempt)') : I18n.t('quizz.no_limit', null, 'No limit')]);
    }

    $('#rulesList').innerHTML = rows.map(([label, val]) => `
      <div class="rule-row"><span>${escapeHtml(label)}</span><strong>${escapeHtml(val)}</strong></div>
    `).join('');

    // Skala ocen
    const gradeScaleBlock = $('#gradeScaleBlock');
    if (gradeScaleBlock) gradeScaleBlock.hidden = cfg.showRuleGradeScale === false;
    const chips = Object.entries(cfg.grades)
      .filter(([g]) => /^[0-9]+(\.[0-9]+)?$/.test(g))
      .map(([g, val]) => {
        let thresh = 0;
        if (val.endsWith('%')) {
          thresh = (maxPoints * parseFloat(val.slice(0, -1))) / 100;
        } else {
          thresh = parseFloat(val) || 0;
        }
        const fromText = I18n.t('stats.grade_from', null, 'from');
        return `<span class="scale-chip"><strong>${escapeHtml(g)}</strong> ${escapeHtml(fromText)} ${thresh.toFixed(1)} ${escapeHtml(ptsUnit)} (${escapeHtml(val)})</span>`;
      });

    $('#gradeChips').innerHTML = chips.join('');
    if ($('#configNote')) {
      $('#configNote').textContent = '';
      $('#configNote').style.display = 'none';
    }
  }

  async function checkIpAccess(configName = '') {
    try {
      const langParam = encodeURIComponent(window.__I18N_LANG__ || 'EN');
      const targetCfg = configName || state.configSource || '';
      const quizParam = targetCfg ? `&quiz=${encodeURIComponent(targetCfg)}` : '';
      const candidates = [
        `save_summary.php?action=check_ip&lang=${langParam}${quizParam}&t=${Date.now()}`,
        `api/quiz_access?lang=${langParam}${quizParam}&t=${Date.now()}`,
        `api/check_ip?lang=${langParam}${quizParam}&t=${Date.now()}`
      ];
      for (const url of candidates) {
        try {
          const res = await fetch(url);
          if (!res.ok) {
            if (res.status === 503) {
              showMaintenanceScreen();
              return { maintenance: true };
            }
            continue;
          }
          const data = await res.json();
          if (data && typeof data.serverTimeTs === 'number') {
            state.serverOffsetMs = (data.serverTimeTs * 1000) - Date.now();
          }
          if (data && (data.maintenance || data.maintenanceMode)) {
            showMaintenanceScreen(data.message, data.maintenanceImage);
            return data;
          }
          if (data && data.quizLocked) {
            if (!state.cfg) state.cfg = {};
            state.cfg.quizLocked = true;
            syncQuizLockUi(data.quizLockedMessage);
          }
          if (data && typeof data.availabilityAllowed === 'boolean') {
            syncQuizAvailabilityUi(data);
            scheduleAvailabilityTimer();
          }
          if (data && data.blocked) {
            state.ipBlocked = true;
            const notice = $('#ipNotice');
            if (notice) {
              notice.hidden = false;
              const maxAtt = data.maxAttemptsPerIp || (state.cfg ? state.cfg.maxAttemptsPerIp : 1) || 1;
              const attempts = data.attempts !== undefined ? data.attempts : maxAtt;
              notice.textContent = I18n.t('quizz.ip_attempts_used', {attempts: attempts, max: maxAtt, ip: data.ip || ''});
            }
            refreshStartButtonDisabled();
            return data;
          }
          return data;
        } catch (e) {}
      }
    } catch (e) {
      // Ignorujemy błędy sprawdzania w trybie bez serwera
    }
    return null;
  }

  function showMaintenanceScreen(customMsg, customImg) {
    if ($('#screen-start')) $('#screen-start').hidden = true;
    if ($('#screen-quiz')) $('#screen-quiz').hidden = true;
    if ($('#screen-result')) $('#screen-result').hidden = true;
    if ($('#screen-error')) $('#screen-error').hidden = true;
    const maintScreen = $('#screen-maintenance');
    if (maintScreen) {
      maintScreen.hidden = false;
      const subj = (state.cfg && (state.cfg.subject || state.cfg.title)) || ($('#headerTitle') ? $('#headerTitle').textContent : 'Kryptologia');
      const ver = window.__APP_VERSION__;
      if ($('#maintSubject')) $('#maintSubject').textContent = subj;
      if ($('#maintVersion')) $('#maintVersion').textContent = /^wersja\s+/i.test(ver) ? ver : I18n.t('common.version', {version: ver});

      let displayMsg = customMsg;
      if (!displayMsg ||
          displayMsg === 'Serwer quizu jest w trybie przerwy technicznej.' ||
          displayMsg.includes('trybie przerwy technicznej')) {
        displayMsg = I18n.t('quizz.server_in_maintenance');
      }
      if (displayMsg && $('#maintCustomMsg')) {
        $('#maintCustomMsg').textContent = displayMsg;
        $('#maintCustomMsg').hidden = false;
      }
      const maintImg = $('#maintImg');
      if (maintImg) {
        const domSrc = maintImg.getAttribute('src') || '';
        const isDomSrcDefault = !domSrc || domSrc === 'UnderConstruction.png' || domSrc.endsWith('/UnderConstruction.png');
        const candidateImg = (customImg && String(customImg).trim()) ||
                             (state.cfg && state.cfg.maintenanceImage && String(state.cfg.maintenanceImage).trim()) ||
                             (!isDomSrcDefault ? domSrc : '') ||
                             'UnderConstruction.png';

        delete maintImg.dataset.fallbackTried;
        if (maintImg.getAttribute('src') !== candidateImg) {
          maintImg.src = candidateImg;
        }
        maintImg.style.display = 'block';
        if ($('#maintFallbackGraphic')) $('#maintFallbackGraphic').style.display = 'none';
      }
    }

    if (!state.cfg && !customImg) {
      loadConfigText().then(text => {
        if (text) {
          state.cfg = parseConfig(text);
          if (state.cfg) {
            const subj = (state.cfg.subject || state.cfg.title);
            if (subj && $('#maintSubject')) $('#maintSubject').textContent = subj;
            if (state.cfg.version && $('#maintVersion')) {
              $('#maintVersion').textContent = /^wersja\s+/i.test(state.cfg.version) ? state.cfg.version : I18n.t('common.version', {version: state.cfg.version});
            }
            if (state.cfg.maintenanceImage) {
              const cfgImg = String(state.cfg.maintenanceImage).trim();
              const mImg = $('#maintImg');
              if (cfgImg && mImg && mImg.getAttribute('src') !== cfgImg) {
                delete mImg.dataset.fallbackTried;
                mImg.src = cfgImg;
              }
            }
          }
        }
      }).catch(() => {});
    }
  }

  function onLocalFilesSelected(event) {
    const files = Array.from(event.target.files);
    if (!files.length) return;

    let loaded = 0;
    files.forEach((file) => {
      const reader = new FileReader();
      reader.onload = (e) => {
        try {
          if (file.name.endsWith('.json')) {
            state.manualFilesData[file.name] = JSON.parse(e.target.result);
          } else {
            state.manualFilesData[file.name] = e.target.result;
          }
          loaded += 1;
          if (loaded === files.length) {
            alert(I18n.t('quizz.questions_loaded_success', {loaded: loaded}));
          }
        } catch (err) {
          console.error('Błąd czytania pliku:', file.name, err);
        }
      };
      reader.readAsText(file, 'utf-8');
    });
  }

  function sanitizeStudentInput(val, maxLen = 60, isName = false) {
    if (typeof val !== 'string') return '';
    // 1. Zamiana znaków nowej linii, tabulacji i znaków kontrolnych na spację (ochrona przed CRLF/Log Injection)
    let clean = val.replace(/[\r\n\t\x00-\x1F\x7F]+/g, ' ');
    // 2. Usunięcie tagów HTML (np. <script> lub <...>)
    clean = clean.replace(/<[^>]*>/g, '');
    // 3. Dozwolone znaki w zależności od typu pola
    if (isName) {
      // Dla imienia i nazwiska: tylko litery (w tym polskie diakrytyki), spacje, myślnik i apostrof
      clean = clean.replace(/[^A-Za-zĄĆĘŁŃÓŚŹŻąćęłńóśźż\s\-']/g, '');
    } else {
      // Dla numeru albumu i grupy: litery, cyfry, spacje, myślnik, kropka, ukośnik
      clean = clean.replace(/[^A-Za-z0-9ĄĆĘŁŃÓŚŹŻąćęłńóśźż\s\-_./]/g, '');
    }
    // 4. Normalizacja wielokrotnych spacji do pojedynczej oraz obcięcie brzegów
    clean = clean.replace(/\s+/g, ' ').trim();
    // 5. Ochrona przed CSV / Formula Injection na początku tekstu (=, +, -, @)
    if (/^[=+\-@]/.test(clean)) {
      clean = clean.replace(/^[=+\-@]+/, '').trim();
    }
    // 6. Ograniczenie maksymalnej długości
    return clean.slice(0, maxLen);
  }

  async function onStartSubmit(event) {
    event.preventDefault();
    const rawFirst = $('#firstName').value;
    const rawLast = $('#lastName').value;
    const rawId = $('#studentId').value;
    const rawGroup = $('#studentGroup').value;

    let firstName = sanitizeStudentInput(rawFirst, 50, true);
    let lastName = sanitizeStudentInput(rawLast, 60, true);
    const studentId = sanitizeStudentInput(rawId, 25, false);
    const group = sanitizeStudentInput(rawGroup, 30, false);

    if (state.cfg && state.cfg.uppercaseStudentName) {
      firstName = firstName.toLocaleUpperCase();
      lastName = lastName.toLocaleUpperCase();
    }

    // Aktualizacja pól oczyszczonymi wartościami
    $('#firstName').value = firstName;
    $('#lastName').value = lastName;
    $('#studentId').value = studentId;
    $('#studentGroup').value = group;

    if (!firstName || !lastName || firstName.length < 3 || lastName.length < 3) {
      $('#startError').textContent = I18n.t(
        'quizz.enter_valid_name',
        null,
        'Please enter a valid student name and surname (min. 3 characters, no special characters).'
      );
      return;
    }
    if (!studentId || studentId === '-') {
      $('#startError').textContent = I18n.t(
        'quizz.enter_valid_student_id',
        null,
        'Please enter your Student ID / Index Number.'
      );
      return;
    }

    const enteredPass = ($('#quizPassword') ? $('#quizPassword').value : '').trim();
    if (state.cfg && state.cfg.passwordRequired && enteredPass === '') {
      $('#startError').textContent = I18n.t('quizz.quiz_password_error');
      return;
    }
    $('#startError').textContent = '';

    state.student = {
      firstName,
      lastName,
      fullName: `${firstName} ${lastName}`,
      studentId: studentId || '-',
      group: group || '-'
    };

    if (state.cfg && state.cfg.maintenanceMode) {
      showMaintenanceScreen(null, state.cfg.maintenanceImage);
      return;
    }

    if (state.cfg && state.cfg.quizLocked) {
      syncQuizLockUi();
      $('#startError').textContent = I18n.t('quizz.quiz_locked_notice', null, 'This quiz is currently locked by the instructor and cannot be started.');
      return;
    }

    if (state.cfg) {
      const availNow = evaluateQuizAvailability(state.cfg);
      if (!availNow.allowed) {
        syncQuizAvailabilityUi();
        $('#startError').textContent = formatAvailabilityNoticeText(availNow);
        return;
      }
    }

    $('#startBtn').disabled = true;
    $('#startBtn').textContent = I18n.t('quizz.preparing_questions');

    try {
      await loadAndPrepareQuestions(enteredPass);
      startQuizSession();
    } catch (err) {
      $('#startBtn').disabled = false;
      $('#startBtn').textContent = I18n.t('quizz.start_quiz_btn');
      if (!state.errorShown) {
        $('#startError').textContent = I18n.t('quizz.questions_load_error', {error: err.message || err});
      }
      state.errorShown = false;
    }
  }

  async function loadAndPrepareQuestions(enteredPassword) {
    const cfg = state.cfg;

    if (location.protocol === 'file:') {
      // Tryb lokalny (file://): brak backendu - używamy danych wgranych ręcznie.
      await loadLocalQuestions(cfg);
      return;
    }

    const payload = {
      action: 'quiz_start',
      student: state.student,
      config: state.configSource || '',
      password: enteredPassword || ''
    };

    const res = await fetch('save_summary.php?action=quiz_start', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Quizz-Lang': window.__I18N_LANG__ || 'EN'
      },
      body: JSON.stringify(payload)
    });

    let data = null;
    try {
      data = await res.json();
    } catch (_) {
      data = null;
    }

    if (!data || !data.ok) {
      const errMsg = (data && data.error) ? data.error : I18n.t('quizz.questions_contact_admin');
      if (data && data.maintenance) {
        state.errorShown = true;
        showMaintenanceScreen(errMsg, data.maintenanceImage);
      } else if (data && data.quizLocked) {
        state.errorShown = true;
        if (state.cfg) state.cfg.quizLocked = true;
        syncQuizLockUi(errMsg);
        $('#startError').textContent = errMsg;
      } else if (data && data.availabilityBlocked) {
        state.errorShown = true;
        if (typeof data.serverTimeTs === 'number') {
          state.serverOffsetMs = (data.serverTimeTs * 1000) - Date.now();
        }
        syncQuizAvailabilityUi({
          availabilityAllowed: false,
          availabilityStatus: data.availabilityStatus || 'expired',
          availableFrom: data.availableFrom || '',
          availableTo: data.availableTo || '',
          availabilityMessage: errMsg
        });
        scheduleAvailabilityTimer();
        $('#startError').textContent = errMsg;
      } else if (data && (data.ipBlocked || data.studentBlocked)) {
        state.errorShown = true;
        $('#startError').textContent = errMsg;
      }
      throw new Error(errMsg);
    }

    state.attemptToken = data.token || '';
    if (data.student) {
      state.student = data.student;
    }

    const questions = Array.isArray(data.questions) ? data.questions : [];
    state.questions = questions.map((q, idx) => ({
      index: (typeof q.index === 'number') ? q.index : idx,
      id: q.id,
      module: q.module,
      level: q.level,
      taskNum: q.taskNum,
      type: q.type,
      question: q.question,
      options: Array.isArray(q.options) ? q.options : [],
      displayOptions: Array.isArray(q.displayOptions) ? q.displayOptions : (Array.isArray(q.options) ? q.options : [])
    }));

    if (!state.questions.length) {
      throw new Error(I18n.t('quizz.questions_contact_admin'));
    }
  }

  async function loadLocalQuestions(cfg) {
    const pickedQuestions = [];
    let fileTargets = {};

    if (cfg.files && Object.keys(cfg.files).length > 0) {
      fileTargets = { ...cfg.files };
    } else if (!cfg.open_files || Object.keys(cfg.open_files).length === 0) {
      for (const [mod, count] of Object.entries(cfg.modules)) {
        const perLevel = Math.max(1, Math.floor(count / 3));
        const num = (mod.toUpperCase() === 'POLITYKA') ? '120' : '90';
        fileTargets[`${mod}_${num}_30_pytania_proste.json`] = perLevel;
        fileTargets[`${mod}_${num}_40_pytania_proste.json`] = perLevel;
        fileTargets[`${mod}_${num}_50_pytania_proste.json`] = count - 2 * perLevel;
      }
    }

    for (const [fileName, neededCount] of Object.entries(fileTargets)) {
      if (neededCount <= 0) continue;
      const questionsInFile = await fetchFileQuestions(fileName);
      if (!questionsInFile || !questionsInFile.length) continue;
      const shuffled = shuffleArray([...questionsInFile]);
      pickedQuestions.push(...shuffled.slice(0, neededCount));
    }

    if (cfg.open_files && typeof cfg.open_files === 'object') {
      for (const [fileName, neededCount] of Object.entries(cfg.open_files)) {
        if (neededCount <= 0) continue;
        const questionsInFile = await fetchFileQuestions(fileName);
        if (!questionsInFile || !questionsInFile.length) continue;
        const shuffled = shuffleArray([...questionsInFile]);
        pickedQuestions.push(...shuffled.slice(0, neededCount));
      }
    }

    if (!pickedQuestions.length) {
      throw new Error(I18n.t('quizz.questions_contact_admin'));
    }

    state.questions = cfg.shuffleQuestions ? shuffleArray(pickedQuestions) : pickedQuestions;

    state.questions.forEach((q, idx) => {
      q.index = idx;
      if (q.type === 'open') {
        q.displayOptions = [];
        q.correctDisplayIndices = [];
        q.correctDisplayIndex = -1;
        return;
      }
      const isMulti = q.type === 'multi';
      if (cfg.shuffleAnswers) {
        const hasPoints = Array.isArray(q.points) && q.points.length === q.options.length;
        const optionsWithFlag = q.options.map((opt, oidx) => ({
          text: opt,
          isCorrect: q.correctIndices ? q.correctIndices.includes(oidx) : (opt === q.correctAnswer),
          point: hasPoints ? Number(q.points[oidx]) : null
        }));
        const shuffledOpts = shuffleArray(optionsWithFlag);
        q.displayOptions = shuffledOpts.map((o) => o.text);
        if (hasPoints) {
          q.displayPoints = shuffledOpts.map((o) => o.point);
        }
        if (isMulti) {
          q.correctDisplayIndices = shuffledOpts.map((o, sidx) => o.isCorrect ? sidx : -1).filter(i => i >= 0);
          q.correctDisplayIndex = q.correctDisplayIndices[0] ?? 0;
        } else {
          q.correctDisplayIndex = shuffledOpts.findIndex((o) => o.isCorrect);
          q.correctDisplayIndices = [q.correctDisplayIndex];
        }
      } else {
        q.displayOptions = [...q.options];
        if (Array.isArray(q.points) && q.points.length === q.options.length) {
          q.displayPoints = q.points.map(Number);
        }
        if (isMulti) {
          q.correctDisplayIndices = q.correctIndices ? [...q.correctIndices] : [0];
          q.correctDisplayIndex = q.correctDisplayIndices[0] ?? 0;
        } else {
          q.correctDisplayIndex = q.options.findIndex((o) => o === q.correctAnswer);
          if (q.correctDisplayIndex < 0 && q.correctIndices) q.correctDisplayIndex = q.correctIndices[0] ?? 0;
          q.correctDisplayIndices = [q.correctDisplayIndex];
        }
      }
    });
  }

  async function fetchFileQuestions(fileName) {
    // Sprawdzenie pamięci manualnej (protokół file://)
    if (state.manualFilesData[fileName]) {
      return parseQuestionsFromData(fileName, state.manualFilesData[fileName]);
    }

    const cleanName = fileName.replace(/^questions\//, '');
    const endpoints = [
      // 1. questions/ subdirectory (when the server exposes it directly or locally)
      `questions/${cleanName}?t=${Date.now()}`,
      // 2. Direct path in the current directory (backward compatibility)
      `${cleanName}?t=${Date.now()}`
    ];

    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });
        if (res.status === 503) {
          showMaintenanceScreen(null, state.cfg ? state.cfg.maintenanceImage : null);
          throw new Error(I18n.t('quizz.server_in_maintenance'));
        }
        if (res.ok) {
          if (cleanName.endsWith('.json')) {
            const json = await res.json();
            return parseQuestionsFromData(cleanName, json);
          } else {
            const text = await res.text();
            return parseQuestionsFromData(cleanName, text);
          }
        }
      } catch (err) {
        // Kontynuuj próbę z kolejnym adresem
      }
    }

    console.warn(`Nie można pobrać ${fileName}`);
    return [];
  }

  function parseQuestionsFromData(fileName, data) {
    const m = fileName.match(/^([A-Za-z0-9]+)_(\d+)_(\d{2})_pytania(?:_(.+))?\.(json|txt)$/);
    const moduleName = m ? m[1] : 'LAB';
    let levelName = (typeof data === 'string' && m) ? (parseInt(m[3], 10) / 10).toFixed(1) : '3.0';

    let rawQuestions = [];
    let fileShortName = '';
    let fileFullName = '';
    let fileVersion = '';

    if (Array.isArray(data)) {
      rawQuestions = data;
    } else if (data && typeof data === 'object') {
      fileShortName = data.short_name || data.shortName || data.nazwa_skrocona || '';
      fileFullName = data.full_name || data.fullName || data.nazwa_pelna || '';
      fileVersion = data.version || data.wersja || '';
      const rawLvl = data.level !== undefined ? data.level : data.poziom;
      if (rawLvl !== undefined && rawLvl !== null && String(rawLvl).trim() !== '') {
        const parsedLvl = Number(String(rawLvl).trim().replace(',', '.'));
        if (Number.isFinite(parsedLvl) && parsedLvl >= 0) {
          levelName = parsedLvl.toFixed(1);
        }
      }
      if (Array.isArray(data.questions)) {
        rawQuestions = data.questions;
      } else if (Array.isArray(data.pytania)) {
        rawQuestions = data.pytania;
      }
    }

    if (rawQuestions.length > 0) {
      const effModule = fileShortName || moduleName;
      return rawQuestions.map((item, idx) => {
        const qText = item.question || item.pytanie || '';
        const isOpen = item.type === 'open' || item.typ === 'open' || (item.answer != null && !item.answers && !item.options && !item.odpowiedzi) || (item.odpowiedz != null && !item.answers && !item.options && !item.odpowiedzi);

        if (isOpen) {
          const modelAnswer = item.answer || item.odpowiedz || item.modelAnswer || '';
          return {
            id: `${effModule}-${levelName}-${idx + 1}`,
            file: fileName,
            fileShortName: effModule,
            fileFullName: fileFullName || '',
            fileVersion: fileVersion || '',
            module: effModule,
            level: levelName,
            taskNum: item.task_number || item.taskNumber || item.numer_zadania || (idx + 1),
            type: 'open',
            question: qText,
            options: [],
            correctIndices: [],
            correctAnswer: modelAnswer,
            modelAnswer: modelAnswer
          };
        }

        const options = item.answers || item.odpowiedzi || item.options || [];
        const isMulti = item.type === 'multi' || item.typ === 'multi' || Array.isArray(item.correct_answers) || Array.isArray(item.correctAnswers) || Array.isArray(item.poprawne_odpowiedzi) || (Array.isArray(item.correct_answer) && item.correct_answer.length > 1) || (Array.isArray(item.poprawna_odpowiedz) && item.poprawna_odpowiedz.length > 1);

        let correctIndices = [];
        if (isMulti) {
          const raw = Array.isArray(item.correct_answers) ? item.correct_answers : (Array.isArray(item.correctAnswers) ? item.correctAnswers : (Array.isArray(item.poprawne_odpowiedzi) ? item.poprawne_odpowiedzi : (Array.isArray(item.correct_answer) ? item.correct_answer : (Array.isArray(item.poprawna_odpowiedz) ? item.poprawna_odpowiedz : [0]))));
          correctIndices = raw.map(Number);
        } else {
          const rawVal = item.correct_answer != null ? item.correct_answer : (item.correctAnswer != null ? item.correctAnswer : item.poprawna_odpowiedz);
          const rawIdx = (rawVal != null && !Array.isArray(rawVal)) ? parseInt(rawVal, 10) : 0;
          correctIndices = [rawIdx];
        }

        const correctText = isMulti ?
          correctIndices.map(i => options[i] || '').filter(Boolean).join('; ') :
          (options[correctIndices[0]] || options[0] || '');

        const rawPts = Array.isArray(item.points) && item.points.length === options.length && item.points.every(v => Number.isFinite(Number(v)))
          ? item.points.map(Number)
          : [];

        return {
          id: `${effModule}-${levelName}-${idx + 1}`,
          file: fileName,
          fileShortName: effModule,
          fileFullName: fileFullName || '',
          fileVersion: fileVersion || '',
          module: effModule,
          level: levelName,
          taskNum: item.task_number || item.taskNumber || item.numer_zadania || 1,
          type: isMulti ? 'multi' : 'single',
          question: qText,
          options: options,
          correctIndices: correctIndices,
          points: rawPts,
          correctAnswer: correctText
        };
      });
    }

    if (typeof data === 'string') {
      const allLines = data.split(/\r?\n/);
      for (const l of allLines) {
        const tr = l.trim();
        if (!tr) continue;
        if (!tr.startsWith('#')) break;
        const b = tr.replace(/^#+\s*/, '');
        if (/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i.test(b)) {
          fileShortName = b.match(/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i.test(b)) {
          fileFullName = b.match(/^(?:nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:wersja|version)\s*[:=]\s*(.+)$/i.test(b)) {
          fileVersion = b.match(/^(?:wersja|version)\s*[:=]\s*(.+)$/i)[1].trim();
        }
      }
      const effModule = fileShortName || moduleName;

      const rawBlocks = data.trim().split(/\n\s*\n/).filter(Boolean);
      const blocks = rawBlocks.filter((b) => {
        const nonCommentLines = b.split(/\r?\n/).map((l) => l.trim()).filter((l) => l && !l.startsWith('#'));
        return nonCommentLines.length > 0;
      });
      const result = [];

      for (let i = 0; i < blocks.length; i++) {
        const lines = blocks[i].split(/\r?\n/).map((l) => l.trim()).filter((l) => l && !l.startsWith('#'));
        if (lines.length >= 2) {
          let taskNum = i + 1;
          let qNum = i + 1;
          let qText = '';
          let lineIdx = 0;

          if (lines[lineIdx] && lines[lineIdx].startsWith('[')) {
            const mTask = lines[lineIdx].match(/^\[(?:zadanie\s*)?(\d+)\]$/i);
            if (mTask) taskNum = parseInt(mTask[1], 10);
            lineIdx++;
          }

          if (lineIdx < lines.length) {
            const line = lines[lineIdx];
            const mQ = line.match(/^\((\d+)\)\s*(.*)$/) || line.match(/^(\d+)[\.\)]\s*(.*)$/);
            if (mQ) {
              qNum = parseInt(mQ[1], 10);
              qText = mQ[2].trim() || `Question ${qNum}`;
            } else {
              qText = line;
            }
            lineIdx++;
          }

          const rawAnswers = lines.slice(lineIdx);
          const options = [];
          const correctIndices = [];

          rawAnswers.forEach((ans) => {
            let isCorrect = false;
            let cleanAns = ans;
            if (/^[\*\+]\s*/.test(cleanAns) || /^\[(?:x|\+)\]\s*/i.test(cleanAns) || /^\(\*\)\s*/.test(cleanAns)) {
              isCorrect = true;
              cleanAns = cleanAns.replace(/^[\*\+]\s*/, '').replace(/^\[(?:x|\+)\]\s*/i, '').replace(/^\(\*\)\s*/, '');
            }
            cleanAns = cleanAns.replace(/^[A-Ha-h][\.\)]\s*/, '').trim();
            if (cleanAns) {
              options.push(cleanAns);
              if (isCorrect) correctIndices.push(options.length - 1);
            }
          });

          if (!options.length) {
            continue;
          }

          const isMulti = correctIndices.length > 1;
          const corrIdx = correctIndices.length > 0 ? correctIndices[0] : 0;
          const correctText = options[corrIdx] || options[0];

          result.push({
            id: `${effModule}-${levelName}-${taskNum}-${qNum}`,
            file: fileName,
            fileShortName: effModule,
            fileFullName: fileFullName || '',
            fileVersion: fileVersion || '',
            module: effModule,
            level: levelName,
            taskNum: taskNum,
            question: qText,
            options: options,
            correctAnswer: correctText,
            correctIndices: correctIndices.length > 0 ? correctIndices : [0],
            type: isMulti ? 'multi' : 'single'
          });
        }
      }
      return result;
    }

    return [];
  }
  window.parseQuestionsFromData = parseQuestionsFromData;

  function getAnsweredCount() {
    if (!state.answers) return 0;
    let count = 0;
    for (const k in state.answers) {
      const a = state.answers[k];
      if (a !== undefined && (!Array.isArray(a) || a.length > 0) && (typeof a !== 'string' || a.trim().length > 0)) {
        count++;
      }
    }
    return count;
  }

  function notifySessionStart() {
    if (!state.sessionId) return;
    const cfgName = state.configSource || 'quizz.conf';
    const subjName = (state.cfg && (state.cfg.subject || state.cfg.title)) || 'Kryptologia';
    const quizSlug = cfgName.replace(/\.(conf|ini)$/i, '').replace(/^quizz_summary_?/, '') || 'quizz';

    const payload = {
      action: 'session_start',
      sessionId: state.sessionId,
      quiz: quizSlug,
      quizName: subjName,
      student: {
        fullName: (state.student && state.student.fullName) || 'Student',
        studentId: (state.student && state.student.studentId) || '-',
        group: (state.student && state.student.group) || '-'
      },
      startedAt: Math.floor((state.startedAt || Date.now()) / 1000),
      totalQuestions: (state.questions && state.questions.length) || 0,
      timeLimitSeconds: state.timeLimitSeconds || 0,
      currentQuestion: (state.currentIndex || 0) + 1,
      answeredCount: getAnsweredCount()
    };

    fetch('save_summary.php?action=session_start', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).catch(() => {});
  }

  function sendSessionPing() {
    if (!state.sessionId || state.submitted) return;
    const payload = {
      action: 'session_ping',
      sessionId: state.sessionId,
      currentQuestion: (state.currentIndex || 0) + 1,
      answeredCount: getAnsweredCount()
    };

    fetch('save_summary.php?action=session_ping', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    }).catch(() => {});
  }

  function startSessionPing() {
    stopSessionPing();
    state.pingIntervalId = setInterval(sendSessionPing, 15000);
  }

  function stopSessionPing() {
    if (state.pingIntervalId) {
      clearInterval(state.pingIntervalId);
      state.pingIntervalId = null;
    }
  }

  function startQuizSession() {
    if (state.availabilityTimerId) {
      clearTimeout(state.availabilityTimerId);
      state.availabilityTimerId = null;
    }
    state.sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    state.startedAt = Date.now();
    state.timeLimitSeconds = state.cfg.timeMinutes > 0 ? state.cfg.timeMinutes * 60 : 0;
    state.currentIndex = 0;
    state.answers = {};
    state.submitted = false;
    state.autoSubmitted = false;

    $('#topStudent').textContent = state.student.fullName;
    $('#topbarStatus').hidden = false;
    $('#screen-start').hidden = true;
    $('#screen-quiz').hidden = false;

    renderPalette();
    renderCurrentQuestion();
    startTimer();
    saveSession();
    notifySessionStart();
    startSessionPing();
  }

  function renderPalette() {
    const grid = $('#paletteGrid');
    grid.innerHTML = state.questions.map((_, idx) => `
      <button type="button" class="palette-btn" data-index="${idx}">${idx + 1}</button>
    `).join('');

    grid.querySelectorAll('.palette-btn').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        const idx = parseInt(e.target.dataset.index, 10);
        goToQuestion(idx);
      });
    });
    updatePaletteStatus();
  }

  function updatePaletteStatus() {
    const buttons = $$('.palette-btn', $('#paletteGrid'));
    let answeredCount = 0;

    buttons.forEach((btn, idx) => {
      btn.classList.remove('is-current', 'is-answered');
      if (idx === state.currentIndex) {
        btn.classList.add('is-current');
      }
      const ans = state.answers[idx];
      const hasAnswer = (ans !== undefined) && (!Array.isArray(ans) || ans.length > 0) && (typeof ans !== 'string' || ans.trim().length > 0);
      if (hasAnswer) {
        btn.classList.add('is-answered');
        answeredCount += 1;
      }
    });

    $('#answeredProgress').textContent = I18n.t('quizz.answered_count', { answered: answeredCount, total: state.questions.length });
  }

  function goToQuestion(index) {
    if (index < 0 || index >= state.questions.length) return;
    state.currentIndex = index;
    renderCurrentQuestion();
    updatePaletteStatus();
    sendSessionPing();
  }

  function renderCurrentQuestion() {
    const q = state.questions[state.currentIndex];
    if (!q) return;

    const isOpen = q.type === 'open';
    const isMulti = q.type === 'multi';
    const choiceText = isOpen ?
      I18n.t('quizz.open_question', null, 'Open question') :
      (isMulti ? I18n.t('quizz.multiple_choice') : I18n.t('quizz.single_choice'));
    const levelText = I18n.t('quizz.level_label', { level: q.level });
    $('#questionCounter').textContent = I18n.t('quizz.question_counter', { current: state.currentIndex + 1, total: state.questions.length });
    $('#moduleBadge').textContent = `${q.module} - ${levelText} • ${choiceText}`;
    $('#questionText').textContent = q.question;

    const list = $('#optionsList');
    const openBox = $('#openAnswerContainer');
    const openInput = $('#studentOpenAnswer');

    if (isOpen) {
      if (list) list.style.display = 'none';
      if (openBox) {
        openBox.style.display = 'block';
        const userAns = state.answers[state.currentIndex];
        openInput.value = (typeof userAns === 'string') ? userAns : '';
        openInput.oninput = () => {
          const val = openInput.value;
          if (val && val.trim().length > 0) {
            state.answers[state.currentIndex] = val;
          } else {
            delete state.answers[state.currentIndex];
          }
          updatePaletteStatus();
          saveSession();
          sendSessionPing();
        };
      }
    } else {
      if (openBox) openBox.style.display = 'none';
      if (list) {
        list.style.display = '';
        const userAns = state.answers[state.currentIndex];

        list.innerHTML = q.displayOptions.map((opt, idx) => {
          const isSelected = isMulti ?
            (Array.isArray(userAns) && userAns.includes(idx)) :
            (userAns === idx);

          const letter = String.fromCharCode(65 + idx);
          const indicator = isMulti ?
            `<span class="option-checkbox" style="margin-right:10px;font-size:1.15rem;font-weight:700;line-height:1">${isSelected ? '☑' : '☐'}</span>` :
            `<span class="option-letter">${letter}</span>`;

          return `
            <div class="option-item ${isSelected ? 'is-selected' : ''}" data-idx="${idx}" tabindex="0" role="${isMulti ? 'checkbox' : 'radio'}" aria-checked="${isSelected}">
              ${indicator}
              ${isMulti ? `<span class="option-letter" style="margin-right:8px">${letter}</span>` : ''}
              <span class="option-content">${escapeHtml(opt)}</span>
            </div>
          `;
        }).join('');

        list.querySelectorAll('.option-item').forEach((item) => {
          item.addEventListener('click', (e) => {
            const idx = parseInt(item.dataset.idx, 10);
            selectAnswer(idx);
          });
          item.addEventListener('keydown', (e) => {
            if (e.key === ' ' || e.key === 'Enter') {
              e.preventDefault();
              const idx = parseInt(item.dataset.idx, 10);
              selectAnswer(idx);
            }
          });
        });
      }
    }

    $('#prevBtn').disabled = state.currentIndex === 0;
    $('#nextBtn').disabled = state.currentIndex === state.questions.length - 1;
  }

  function selectAnswer(answerIndex) {
    const q = state.questions[state.currentIndex];
    if (!q) return;

    if (q.type === 'multi') {
      let current = Array.isArray(state.answers[state.currentIndex]) ? [...state.answers[state.currentIndex]] : [];
      const pos = current.indexOf(answerIndex);
      if (pos >= 0) {
        current.splice(pos, 1);
      } else {
        current.push(answerIndex);
      }
      current.sort((a, b) => a - b);
      if (current.length > 0) {
        state.answers[state.currentIndex] = current;
      } else {
        delete state.answers[state.currentIndex];
      }
    } else {
      state.answers[state.currentIndex] = answerIndex;
    }

    renderCurrentQuestion();
    updatePaletteStatus();
    saveSession();
    sendSessionPing();
  }

  function startTimer() {
    if (state.timeLimitSeconds <= 0) {
      const noLimitLbl = I18n.t('quizz.no_time_limit', null, 'no time limit');
      const topTimer = $('#topTimer');
      if (topTimer) topTimer.textContent = noLimitLbl;
      const timerBig = $('#timerBig');
      if (timerBig) timerBig.textContent = noLimitLbl;
      const pbar = $('#progressBar');
      if (pbar) pbar.style.width = '100%';
      return;
    }

    updateTimerDisplay();
    clearInterval(state.timerId);
    state.timerId = setInterval(() => {
      const elapsed = Math.floor((Date.now() - state.startedAt) / 1000);
      const remaining = Math.max(0, state.timeLimitSeconds - elapsed);
      updateTimerDisplay(remaining);

      if (remaining <= 0) {
        clearInterval(state.timerId);
        state.autoSubmitted = true;
        submitQuiz(true);
      }
    }, 1000);
  }

  function updateTimerDisplay(remainingSeconds = state.timeLimitSeconds) {
    const minutes = Math.floor(remainingSeconds / 60);
    const seconds = remainingSeconds % 60;
    const text = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

    const topTimer = $('#topTimer');
    if (topTimer) {
      topTimer.textContent = text;
      if (remainingSeconds <= 60) {
        topTimer.className = 'topbar-timer is-danger';
      } else if (remainingSeconds <= 300) {
        topTimer.className = 'topbar-timer is-warning';
      } else {
        topTimer.className = 'topbar-timer';
      }
    }

    const timerBig = $('#timerBig');
    if (timerBig) {
      timerBig.textContent = text;
      if (remainingSeconds <= 60) {
        timerBig.style.color = '#b91c1c';
      } else if (remainingSeconds <= 300) {
        timerBig.style.color = '#b45309';
      } else {
        timerBig.style.color = 'var(--brand)';
      }
    }

    const pbar = $('#progressBar');
    if (pbar) {
      const fraction = state.timeLimitSeconds > 0 ? (remainingSeconds / state.timeLimitSeconds) : 1;
      pbar.style.width = `${Math.max(0, fraction * 100)}%`;
      if (remainingSeconds <= 60) {
        pbar.style.background = '#b91c1c';
      } else if (remainingSeconds <= 300) {
        pbar.style.background = '#b45309';
      } else {
        pbar.style.background = 'var(--brand)';
      }
    }
  }

  function confirmFinish() {
    const answered = Object.values(state.answers).filter(a => a !== undefined && (!Array.isArray(a) || a.length > 0) && (typeof a !== 'string' || a.trim().length > 0)).length;
    const total = state.questions.length;
    const remaining = total - answered;

    if (remaining > 0) {
      $('#modalTitle').textContent = I18n.t('quizz.confirm_finish_title');
      $('#modalMessage').textContent = I18n.t('quizz.confirm_finish_unanswered', { count: remaining });
    } else {
      $('#modalTitle').textContent = I18n.t('quizz.confirm_finish_title');
      $('#modalMessage').textContent = I18n.t('quizz.confirm_finish_msg');
    }

    $('#confirmModal').hidden = false;
  }

  async function submitQuiz(isAuto = false) {
    if (state.submitting) return;
    state.submitting = true;
    clearInterval(state.timerId);
    stopSessionPing();
    state.submitted = true;
    state.finishedAt = Date.now();
    sessionStorage.removeItem(SESSION_KEY);

    $('#topbarStatus').hidden = true;
    $('#screen-quiz').hidden = true;
    $('#screen-result').hidden = false;

    if (location.protocol === 'file:') {
      // Local (file://) mode: no backend, grade the quiz in the browser.
      calculateAndDisplayLocalResults();
      return;
    }

    if (!state.attemptToken) {
      // HTTP mode without a server attempt token (e.g. a restored legacy
      // session). Never grade locally over HTTP: the answer key is not
      // exposed to the browser and a local score would not be persisted.
      const statusEl = $('#saveServerStatus');
      if (statusEl) {
        statusEl.textContent = I18n.t('api.quiz_session_expired', null, 'The quiz session has expired or was already finished.');
        statusEl.style.color = 'var(--danger)';
      }
      return;
    }

    const grading = await submitQuizToServer(isAuto);
    if (grading) {
      displayGrading(grading);
    } else {
      // Serwer nie potwierdził zapisu - pokazujemy komunikat, bez ujawniania klucza.
      const statusEl = $('#saveServerStatus');
      if (statusEl) {
        statusEl.textContent = I18n.t('quizz.result_save_failed', null, 'Failed to save the result on the server.');
        statusEl.style.color = 'var(--danger)';
      }
    }
  }

  async function submitQuizToServer(isAuto) {
    const statusEl = $('#saveServerStatus');
    if (statusEl) {
      statusEl.textContent = I18n.t('quizz.saving_result_server');
      statusEl.style.color = '';
    }

    const answers = {};
    if (state.answers) {
      for (const key of Object.keys(state.answers)) {
        const a = state.answers[key];
        if (a === undefined || a === null) continue;
        if (typeof a === 'string' && a.trim() === '') continue;
        if (Array.isArray(a) && a.length === 0) continue;
        answers[key] = a;
      }
    }

    const payload = {
      action: 'quiz_submit',
      token: state.attemptToken,
      student: state.student,
      sessionId: state.sessionId || '',
      autoSubmitted: !!isAuto,
      answers
    };

    const langCode = window.__I18N_LANG__ || 'EN';
    try {
      const res = await fetch(`save_summary.php?action=quiz_submit&lang=${encodeURIComponent(langCode)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Quizz-Lang': langCode },
        body: JSON.stringify(payload)
      });
      const data = await res.json().catch(() => null);
      if (res.ok && data && data.ok && data.grading) {
        if (statusEl) {
          statusEl.textContent = I18n.t('quizz.result_saved_server');
          statusEl.style.color = 'var(--success)';
        }
        return data.grading;
      }
      if (statusEl) {
        statusEl.textContent = (data && data.error) ? data.error : I18n.t('quizz.result_save_failed');
        statusEl.style.color = 'var(--danger)';
      }
      return null;
    } catch (err) {
      if (statusEl) {
        statusEl.textContent = I18n.t('quizz.result_save_failed');
        statusEl.style.color = 'var(--danger)';
      }
      return null;
    }
  }

  function displayGrading(g) {
    const ptsUnit = I18n.t('quizz.points_unit', null, 'pts');
    const points = Number(g.points) || 0;
    const maxPoints = Number(g.maxPoints) || 0;
    const percentage = Number(g.percentage) || 0;

    $('#resultScore').textContent = `${points.toFixed(1)} / ${maxPoints.toFixed(1)} ${ptsUnit}`;
    $('#resultPercent').textContent = `${percentage.toFixed(1)}% ${I18n.t('quizz.of_points', null, 'of points')}`;
    $('#resultStudentInfo').textContent = `${state.student.fullName} | ${I18n.t('quizz.student_id', null, 'ID')}: ${state.student.studentId} | ${I18n.t('quizz.student_group', null, 'Group')}: ${state.student.group}`;

    $('#resultGradeNum').textContent = g.grade;
    $('#resultGradeLabel').textContent = `${gradeName(g.grade)} ${g.passed ? I18n.t('quizz.passed', null, '(passed)') : I18n.t('quizz.failed', null, '(failed)')}`.trim();

    const heroBox = $('#resultHero');
    const gradeBox = $('#resultGradeBox');
    heroBox.className = `result-hero ${g.passed ? 'passed' : 'failed'}`;
    gradeBox.className = `grade-box ${g.passed ? 'passed' : 'failed'}`;

    $('#statCorrect').textContent = g.correct;
    $('#statWrong').textContent = g.wrong;
    $('#statUnanswered').textContent = g.unanswered;

    const durationSec = Number(g.durationSeconds) || 0;
    const durationMin = Math.floor(durationSec / 60);
    const durationRemSec = durationSec % 60;
    $('#statDuration').textContent = `${durationMin}m ${durationRemSec}s`;

    const moduleStats = g.modules || {};
    $('#moduleStatsBody').innerHTML = Object.entries(moduleStats).map(([mod, s]) => {
      const pct = s.maxPoints > 0 ? (s.points / s.maxPoints) * 100 : 0;
      return `
        <tr>
          <td><strong>${escapeHtml(mod)}</strong></td>
          <td>${s.total}</td>
          <td style="color:var(--success);font-weight:700">${s.correct}</td>
          <td style="color:var(--danger)">${s.wrong}</td>
          <td>${s.unanswered}</td>
          <td><strong>${(Number(s.points) || 0).toFixed(1)} / ${(Number(s.maxPoints) || 0).toFixed(1)}</strong></td>
          <td>${pct.toFixed(0)}%</td>
        </tr>
      `;
    }).join('');

    if (g.showAnswersInSummary && Array.isArray(g.questions)) {
      $('#reviewCard').hidden = false;
      renderReview(g.questions);
    } else {
      $('#reviewCard').hidden = true;
    }
  }

  function formatLocalDateTime(ts) {
    if (!ts) return '';
    const d = new Date(ts);
    if (isNaN(d.getTime())) return '';
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  }

  function calculateAndDisplayLocalResults() {
    const cfg = state.cfg;
    const totalQ = state.questions.length;
    let correctCount = 0;
    let wrongCount = 0;
    let unansweredCount = 0;

    const moduleStats = {};
    const questionDetails = [];

    state.questions.forEach((q, idx) => {
      const isOpen = q.type === 'open';
      const isMulti = q.type === 'multi';
      const userAns = state.answers[idx];
      let hasAnswer = false;
      let qPoints = 0;
      let status = 'unanswered';
      let selectedText = null;
      let correctText = '';

      if (isOpen) {
        hasAnswer = typeof userAns === 'string' && userAns.trim().length > 0;
        selectedText = hasAnswer ? userAns.trim() : null;
        correctText = q.modelAnswer || q.correctAnswer || '';
        if (!hasAnswer) {
          unansweredCount += 1;
          status = 'unanswered';
          qPoints = 0;
        } else {
          status = 'open';
          qPoints = 0;
        }
      } else if (isMulti) {
        const selectedArr = Array.isArray(userAns) ? userAns : [];
        hasAnswer = selectedArr.length > 0;
        const correctArr = q.correctDisplayIndices || [];
        const cCount = correctArr.length;
        const wCount = Math.max(1, q.displayOptions.length - cCount);

        correctText = correctArr.map(i => `${String.fromCharCode(65 + i)}) ${q.displayOptions[i]}`).join('; ');
        selectedText = hasAnswer ? selectedArr.map(i => `${String.fromCharCode(65 + i)}) ${q.displayOptions[i]}`).join('; ') : null;

        if (!hasAnswer) {
          unansweredCount += 1;
          status = 'unanswered';
          qPoints = 0;
        } else {
          const ptsArr = Array.isArray(q.displayPoints) && q.displayPoints.length === q.displayOptions.length ? q.displayPoints.map(Number) : [];
          let positiveTotal = 0;
          let sumAll = 0;
          let validWeights = ptsArr.length === q.displayOptions.length && q.displayOptions.length > 0;
          if (validWeights) {
            ptsArr.forEach((w, oidx) => {
              if (!Number.isFinite(w)) { validWeights = false; return; }
              sumAll += w;
              if (w > 0) positiveTotal += w;
              const isCorr = correctArr.includes(oidx);
              if (isCorr ? (w <= 0) : (w > 0)) validWeights = false;
            });
            if (positiveTotal <= 0 || Math.abs(sumAll) > 0.001) validWeights = false;
          }

          if (validWeights) {
            let sumSelected = 0;
            selectedArr.forEach(sIdx => {
              if (sIdx >= 0 && sIdx < ptsArr.length) sumSelected += ptsArr[sIdx];
            });
            qPoints = Math.max(0, Math.round((cfg.pointsPerQuestion * (sumSelected / positiveTotal)) * 100) / 100);
          } else {
            let pts = 0;
            selectedArr.forEach(sIdx => {
              if (correctArr.includes(sIdx)) {
                pts += (cfg.pointsPerQuestion / cCount);
              } else {
                pts -= (cfg.pointsPerQuestion / wCount);
              }
            });
            qPoints = Math.max(0, Math.round(pts * 100) / 100);
          }
          if (qPoints > cfg.pointsPerQuestion) qPoints = cfg.pointsPerQuestion;

          if (Math.abs(qPoints - cfg.pointsPerQuestion) < 0.01) {
            qPoints = cfg.pointsPerQuestion;
            correctCount += 1;
            status = 'correct';
          } else if (qPoints > 0) {
            status = 'partial';
          } else {
            wrongCount += 1;
            status = 'wrong';
          }
        }
      } else {
        const selectedIndex = userAns;
        hasAnswer = selectedIndex !== undefined && typeof selectedIndex === 'number';
        const isCorrect = hasAnswer && selectedIndex === q.correctDisplayIndex;

        correctText = (q.correctDisplayIndex >= 0 && q.displayOptions[q.correctDisplayIndex]) ? q.displayOptions[q.correctDisplayIndex] : q.correctAnswer;
        selectedText = hasAnswer ? q.displayOptions[selectedIndex] : null;

        if (!hasAnswer) {
          unansweredCount += 1;
          status = 'unanswered';
          qPoints = 0;
        } else if (isCorrect) {
          correctCount += 1;
          status = 'correct';
          qPoints = cfg.pointsPerQuestion;
        } else {
          wrongCount += 1;
          status = 'wrong';
          qPoints = 0;
        }
      }

      // Statystyka modułu
      if (!moduleStats[q.module]) {
        moduleStats[q.module] = { total: 0, correct: 0, wrong: 0, unanswered: 0, points: 0, maxPoints: 0 };
      }
      moduleStats[q.module].total += 1;
      moduleStats[q.module].maxPoints += cfg.pointsPerQuestion;
      moduleStats[q.module].points += qPoints;
      if (status === 'correct') {
        moduleStats[q.module].correct += 1;
      } else if (status === 'unanswered') {
        moduleStats[q.module].unanswered += 1;
      } else if (status === 'open') {
        // Pytanie otwarte oczekuje na weryfikację
      } else {
        moduleStats[q.module].wrong += 1;
      }

      questionDetails.push({
        number: idx + 1,
        id: q.id,
        module: q.module,
        level: q.level,
        type: isOpen ? 'open' : (isMulti ? 'multi' : 'single'),
        question: q.question,
        options: isOpen ? [] : q.displayOptions,
        selectedIndex: isOpen ? -1 : (isMulti ? userAns : (hasAnswer ? userAns : -1)),
        selectedAnswer: selectedText,
        studentAnswerText: isOpen ? (selectedText || '') : '',
        correctIndex: isOpen ? -1 : (isMulti ? q.correctDisplayIndices : q.correctDisplayIndex),
        correctAnswer: correctText,
        modelAnswer: isOpen ? (q.modelAnswer || correctText) : '',
        status: status,
        points: qPoints,
        maxPoints: cfg.pointsPerQuestion
      });
    });

    const totalPoints = questionDetails.reduce((sum, item) => sum + item.points, 0);
    const maxPoints = totalQ * cfg.pointsPerQuestion;
    const percentage = maxPoints > 0 ? (totalPoints / maxPoints) * 100 : 0;

    // Ustalenie oceny
    const gradeInfo = determineGrade(totalPoints, maxPoints, cfg.grades);

    // Prezentacja wyników
    const ptsUnit = I18n.t('quizz.points_unit', null, 'pts');
    $('#resultScore').textContent = `${totalPoints.toFixed(1)} / ${maxPoints.toFixed(1)} ${ptsUnit}`;
    $('#resultPercent').textContent = `${percentage.toFixed(1)}% ${I18n.t('quizz.of_points', null, 'of points')}`;
    $('#resultStudentInfo').textContent = `${state.student.fullName} | ${I18n.t('quizz.student_id', null, 'ID')}: ${state.student.studentId} | ${I18n.t('quizz.student_group', null, 'Group')}: ${state.student.group}`;

    $('#resultGradeNum').textContent = gradeInfo.grade;
    $('#resultGradeLabel').textContent = `${gradeName(gradeInfo.grade)} ${gradeInfo.passed ? I18n.t('quizz.passed', null, '(passed)') : I18n.t('quizz.failed', null, '(failed)')}`.trim();

    const heroBox = $('#resultHero');
    const gradeBox = $('#resultGradeBox');
    heroBox.className = `result-hero ${gradeInfo.passed ? 'passed' : 'failed'}`;
    gradeBox.className = `grade-box ${gradeInfo.passed ? 'passed' : 'failed'}`;

    $('#statCorrect').textContent = correctCount;
    $('#statWrong').textContent = wrongCount;
    $('#statUnanswered').textContent = unansweredCount;

    const durationSec = Math.floor((state.finishedAt - state.startedAt) / 1000);
    const durationMin = Math.floor(durationSec / 60);
    const durationRemSec = durationSec % 60;
    $('#statDuration').textContent = `${durationMin}m ${durationRemSec}s`;

    // Tabela modułów
    $('#moduleStatsBody').innerHTML = Object.entries(moduleStats).map(([mod, s]) => {
      const pct = s.maxPoints > 0 ? (s.points / s.maxPoints) * 100 : 0;
      return `
        <tr>
          <td><strong>${escapeHtml(mod)}</strong></td>
          <td>${s.total}</td>
          <td style="color:var(--success);font-weight:700">${s.correct}</td>
          <td style="color:var(--danger)">${s.wrong}</td>
          <td>${s.unanswered}</td>
          <td><strong>${s.points.toFixed(1)} / ${s.maxPoints.toFixed(1)}</strong></td>
          <td>${pct.toFixed(0)}%</td>
        </tr>
      `;
    }).join('');

    // Przegląd pytań
    if (cfg.showAnswersInSummary) {
      $('#reviewCard').hidden = false;
      renderReview(questionDetails);
    } else {
      $('#reviewCard').hidden = true;
    }

    // W trybie lokalnym (file://) zapis na serwer nie jest dostępny.
    const statusEl = $('#saveServerStatus');
    if (statusEl) {
      statusEl.textContent = I18n.t('quizz.result_saved_local', null, 'Result saved locally (offline mode).');
      statusEl.style.color = 'var(--muted)';
    }
  }

  function determineGrade(points, maxPoints, grades) {
    const list = Object.entries(grades).map(([g, raw]) => {
      let thresh = 0;
      if (raw.endsWith('%')) {
        thresh = (maxPoints * parseFloat(raw.slice(0, -1))) / 100;
      } else {
        thresh = parseFloat(raw) || 0;
      }
      return { grade: g, threshold: thresh };
    }).sort((a, b) => b.threshold - a.threshold);

    for (const item of list) {
      if (points >= item.threshold - 0.001) {
        return { grade: item.grade, passed: parseFloat(item.grade) >= 3.0 };
      }
    }
    return { grade: '2.0', passed: false };
  }

  function renderReview(details) {
    const container = $('#reviewContainer');
    container.innerHTML = details.map((d) => {
      const isOpen = d.type === 'open';
      const isMulti = d.type === 'multi';
      const ptsUnit = I18n.t('quizz.points_unit', null, 'pts');

      if (isOpen) {
        let statusLabel = '';
        if (d.status === 'open') {
          statusLabel = I18n.t('quizz.status_open_submitted', null, 'Answer submitted (pending review)');
        } else {
          statusLabel = `${I18n.t('quizz.no_answer', null, 'No answer')} (0 ${ptsUnit})`;
        }

        const studentAns = d.studentAnswerText || d.selectedAnswer;

        return `
          <article class="review-item status-${d.status}">
            <div class="review-meta">
              <span><strong>${I18n.t('editor.question_num', {number: d.number})}</strong> (${escapeHtml(d.module)} - ${I18n.t('quizz.level', null, 'level')} ${escapeHtml(d.level)} • ${I18n.t('quizz.open_question', null, 'Open question')})</span>
              <span>${statusLabel}</span>
            </div>
            <div style="font-weight:700;margin-bottom:8px">${escapeHtml(d.question)}</div>
            <div style="margin-top:10px;padding:12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:0 !important;">
              <div style="font-size:0.85rem;font-weight:700;color:var(--text);margin-bottom:4px;">
                ${I18n.t('quizz.student_answer', null, 'Your answer:')}
              </div>
              <div style="white-space:pre-wrap;font-size:0.95rem;color:#0f172a;">${escapeHtml(studentAns || I18n.t('quizz.no_answer', null, 'No answer'))}</div>
            </div>
            ${d.modelAnswer ? `
            <div style="margin-top:10px;padding:12px;background:#f0fdf4;border:1px solid #86efac;border-radius:0 !important;">
              <div style="font-size:0.85rem;font-weight:700;color:#166534;margin-bottom:4px;">
                ${I18n.t('quizz.model_answer', null, 'Model answer / evaluation criteria:')}
              </div>
              <div style="white-space:pre-wrap;font-size:0.95rem;color:#14532d;">${escapeHtml(d.modelAnswer)}</div>
            </div>` : ''}
          </article>
        `;
      }

      const optionsHtml = d.options.map((opt, oidx) => {
        const isCorrect = isMulti ?
          (Array.isArray(d.correctIndex) && d.correctIndex.includes(oidx)) :
          (oidx === d.correctIndex);
        const isSelected = isMulti ?
          (Array.isArray(d.selectedIndex) && d.selectedIndex.includes(oidx)) :
          (oidx === d.selectedIndex);

        const classes = ['review-opt'];
        if (isCorrect) classes.push('is-correct');
        if (isSelected && !isCorrect) classes.push('is-wrong-selected');

        let tag = '';
        if (isCorrect && isSelected) tag = `<span class="tag-correct">${I18n.t('quizz.tag_your_answer_correct')}</span>`;
        else if (isCorrect) tag = `<span class="tag-correct">${I18n.t('quizz.status_correct')}</span>`;
        else if (isSelected) tag = `<span class="tag-wrong">${I18n.t('quizz.tag_your_answer_wrong')}</span>`;

        return `
          <li class="${classes.join(' ')}">
            <span style="font-weight:700;width:20px">${String.fromCharCode(65 + oidx)}.</span>
            <span style="flex:1 1 auto">${escapeHtml(opt)}</span>
            ${tag}
          </li>
        `;
      }).join('');

      let statusLabel = '';
      if (d.status === 'correct') statusLabel = `${I18n.t('quizz.status_correct')} (+${d.points} ${ptsUnit})`;
      else if (d.status === 'partial') statusLabel = I18n.t('quizz.status_partially_correct', {points: d.points});
      else if (d.status === 'wrong') statusLabel = I18n.t('quizz.status_wrong', {points: d.points});
      else statusLabel = `${I18n.t('quizz.no_answer', null, 'No answer')} (0 ${ptsUnit})`;

      return `
        <article class="review-item status-${d.status}">
          <div class="review-meta">
            <span><strong>${I18n.t('editor.question_num', {number: d.number})}</strong> (${escapeHtml(d.module)} - ${I18n.t('quizz.level', null, 'level')} ${escapeHtml(d.level)} • ${isMulti ? I18n.t('quizz.multiple_choice', null, 'Multiple choice') : I18n.t('quizz.single_choice', null, 'Single choice')})</span>
            <span>${statusLabel}</span>
          </div>
          <div style="font-weight:700;margin-bottom:8px">${escapeHtml(d.question)}</div>
          <ul class="review-options">${optionsHtml}</ul>
        </article>
      `;
    }).join('');
  }

  function toggleReview() {
    const container = $('#reviewContainer');
    const btn = $('#toggleReviewBtn');
    const isHidden = container.hidden;
    container.hidden = !isHidden;
    btn.textContent = isHidden ? I18n.t('quizz.toggle_review_hide') : I18n.t('quizz.toggle_review_show');
  }

  function saveSession() {
    try {
      const data = {
        sessionId: state.sessionId,
        student: state.student,
        startedAt: state.startedAt,
        timeLimitSeconds: state.timeLimitSeconds,
        currentIndex: state.currentIndex,
        answers: state.answers,
        questions: state.questions,
        attemptToken: state.attemptToken
      };
      sessionStorage.setItem(SESSION_KEY, JSON.stringify(data));
    } catch (e) {
      // Ignorujemy błędy sessionStorage
    }
  }

  function checkResumeSession() {
    try {
      const raw = sessionStorage.getItem(SESSION_KEY);
      if (!raw) return;
      const data = JSON.parse(raw);
      if (data && data.startedAt && Array.isArray(data.questions) && data.questions.length) {
        $('#resumeNotice').hidden = false;
        $('#resumeText').textContent = I18n.t('quizz.resume_session_detected', {name: data.student ? data.student.fullName : ''});
      }
    } catch (e) {
      // ignore
    }
  }

  function resumeSession() {
    try {
      if (state.availabilityTimerId) {
        clearTimeout(state.availabilityTimerId);
        state.availabilityTimerId = null;
      }
      const raw = sessionStorage.getItem(SESSION_KEY);
      if (!raw) return;
      const data = JSON.parse(raw);

      state.sessionId = data.sessionId || ('sess_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9));
      state.student = data.student;
      state.startedAt = data.startedAt;
      state.timeLimitSeconds = data.timeLimitSeconds;
      state.currentIndex = data.currentIndex || 0;
      state.answers = data.answers || {};
      state.questions = data.questions;
      state.attemptToken = data.attemptToken || '';

      $('#resumeNotice').hidden = true;
      $('#topStudent').textContent = state.student.fullName;
      $('#topbarStatus').hidden = false;
      $('#screen-start').hidden = true;
      $('#screen-quiz').hidden = false;

      renderPalette();
      renderCurrentQuestion();
      startTimer();
      notifySessionStart();
      startSessionPing();
    } catch (e) {
      discardSession();
    }
  }

  function discardSession() {
    sessionStorage.removeItem(SESSION_KEY);
    $('#resumeNotice').hidden = true;
  }

  function showError(msg) {
    $('#errorMessage').textContent = msg;
    $('#screen-start').hidden = true;
    $('#screen-quiz').hidden = true;
    $('#screen-result').hidden = true;
    $('#screen-error').hidden = false;
  }

  function shuffleArray(arr) {
    for (let i = arr.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [arr[i], arr[j]] = [arr[j], arr[i]];
    }
    return arr;
  }

  function escapeHtml(val) {
    return String(val == null ? '' : val).replace(/[&<>"']/g, (c) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    }[c]));
  }
})();
</script>
</body>
</html>
