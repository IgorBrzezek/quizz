<?php
declare(strict_types=1);

require_once __DIR__ . '/../i18n.php';
require_once __DIR__ . '/additional_questions_lib.php';
I18nManager::init('EN');

// ==============================================================================
// configurator.php - Panel konfiguratora quizu
// Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
// ==============================================================================

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/auth.php';
quiz_admin_require();

$baseDir = dirname(__DIR__);
$confDir = $baseDir . '/config_files';
$questionsDir = $baseDir . '/questions';

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $h, string $n): bool { return $n === '' || (strlen($h) >= strlen($n) && substr_compare($h, $n, -strlen($n)) === 0); }
}
if (!function_exists('str_contains')) {
    function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; }
}

function cfg_get_active_config_name(string $confDir, string $baseDir): string {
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

function cfg_get_global_maintenance_status(string $confDir, string $baseDir): array {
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

function cfg_resolve_conf_path(string $confFile, string $confDir, string $baseDir): string {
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

$activeConfigName = cfg_get_active_config_name($confDir, $baseDir);
$requestedFile = trim($_GET['file'] ?? $_GET['conf'] ?? '');
$currentLoaded = ($requestedFile !== '' && preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $requestedFile))
    ? $requestedFile
    : $activeConfigName;

$currentLoadedPath = cfg_resolve_conf_path($currentLoaded, $confDir, $baseDir);
$configText = file_exists($currentLoadedPath) ? (@file_get_contents($currentLoadedPath) ?: '') : '';
if ($configText === '' && file_exists($confDir . '/quizz.conf')) {
    $currentLoaded = 'quizz.conf';
    $currentLoadedPath = $confDir . '/quizz.conf';
    $configText = @file_get_contents($currentLoadedPath) ?: '';
}

// Skanowanie plików konfiguracyjnych
$configsList = [];
$filesMap = [];
if (is_dir($confDir)) {
    foreach (glob($confDir . '/*.conf') ?: [] as $fp) $filesMap[basename($fp)] = $fp;
}
foreach (glob($baseDir . '/*.conf') ?: [] as $fp) {
    $b = basename($fp);
    if (!isset($filesMap[$b])) $filesMap[$b] = $fp;
}
ksort($filesMap);

foreach ($filesMap as $b => $fp) {
    $content = @file_get_contents($fp) ?: '';
    $subject = ucwords(str_replace(['.conf', '_'], ['', ' '], $b));
    $title = $subject;
    $version = QUIZZ_APP_VERSION;
    $allowStudent = false;
    $maint = false;
    $maintImg = 'UnderConstruction.png';
    $qCount = 0;
    $moduleQCount = 0;
    $inFiles = false;
    $refFiles = [];

    foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
        $line = trim($line);
        if (!$line || str_starts_with($line, '#') || str_starts_with($line, ';')) continue;
        if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
            $sec = strtolower(trim(substr($line, 1, -1)));
            $inFiles = ($sec === 'files' || $sec === 'open_files');
            continue;
        }
        if ($inFiles && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $qCount += (int)trim(preg_replace('/\s+[#;].*$/', '', $v));
            $refFiles[] = trim($k);
        } elseif (($sec ?? '') === 'modules' && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $moduleQCount += (int)trim(preg_replace('/\s+[#;].*$/', '', $v));
        } elseif (($sec ?? '') === 'test' && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $lk = strtolower(trim($k));
            $lv = trim(preg_replace('/\s+[#;].*$/', '', trim($v)));
            if ((str_starts_with($lv, '"') && str_ends_with($lv, '"')) || (str_starts_with($lv, "'") && str_ends_with($lv, "'"))) $lv = substr($lv, 1, -1);
            if ($lk === 'subject') $subject = $lv;
            elseif ($lk === 'title') $title = $lv;
            elseif ($lk === 'version') $version = QUIZZ_APP_VERSION;
            elseif (in_array($lk, ['maintenance_mode', 'maintenance', 'maintance_mode'], true)) $maint = in_array(strtolower($lv), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
            elseif (in_array($lk, ['maintenance_image', 'maintenance_img', 'maintance_image'], true)) $maintImg = $lv;
            elseif ($lk === 'allow_student_select_config') $allowStudent = in_array(strtolower($lv), ['1', 'true', 'yes', 'tak', 'on'], true);
            elseif ($lk === 'allow_change_language' || $lk === 'allow_language_change' || $lk === 'enable_language_change') $allowLang = in_array(strtolower($lv), ['1', 'true', 'yes', 'tak', 'on'], true);
        }
    }

    $totalQuestions = 0;
    foreach ($refFiles as $rf) {
        $rfBase = basename($rf);
        foreach ([$questionsDir . '/' . $rfBase, $baseDir . '/' . $rfBase] as $targetFile) {
            if (is_file($targetFile)) {
                $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
                if ($ext === 'json') {
                    $rawJson = @file_get_contents($targetFile);
                    $dec = json_decode($rawJson, true);
                    if (is_array($dec)) {
                        if (isset($dec['pytania']) && is_array($dec['pytania'])) {
                            $totalQuestions += count($dec['pytania']);
                        } elseif (isset($dec['questions']) && is_array($dec['questions'])) {
                            $totalQuestions += count($dec['questions']);
                        } elseif (isset($dec[0])) {
                            $totalQuestions += count($dec);
                        }
                    }
                } elseif ($ext === 'txt') {
                    $rawTxt = @file_get_contents($targetFile);
                    $noComments = preg_replace('/^#.*$/m', '', $rawTxt);
                    $blks = preg_split('/\n\s*\n/', trim($noComments));
                    if (is_array($blks)) $totalQuestions += count(array_filter($blks, 'trim'));
                }
                break;
            }
        }
    }

    $configsList[] = [
        'filename' => $b,
        'subject' => $subject,
        'title' => $title,
        'version' => $version,
        'allowStudentSelectConfig' => $allowStudent,
        'maintenanceMode' => $maint,
        'maintenanceImage' => $maintImg,
        'questionCount' => ($qCount > 0 ? $qCount : $moduleQCount),
        'totalQuestions' => ($totalQuestions > 0 ? $totalQuestions : ($qCount > 0 ? $qCount : $moduleQCount)),
        'size' => filesize($fp),
        'updatedAt' => date('Y-m-d H:i:s', filemtime($fp)),
        'isActive' => ($b === $activeConfigName)
    ];
}

function cfg_normalize_level($raw, string $default = '3.0'): string {
    if ($raw === null || $raw === '') return $default;
    $s = trim(str_replace(',', '.', (string)$raw));
    if (!is_numeric($s)) return $default;
    $val = (float)$s;
    if ($val < 0) return $default;
    return number_format($val, 1, '.', '');
}

function cfg_normalize_source($raw, string $default = 'exercises'): string {
    if ($raw === null || $raw === '') return $default;
    $s = strtolower(trim((string)$raw));
    if (in_array($s, ['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'], true)) return 'lectures';
    if (in_array($s, ['e', 'exercise', 'exercises', 'zadanie', 'zadania'], true)) return 'exercises';
    return $default;
}

// Skanowanie plików pytań
$allFiles = [];
if (is_dir($questionsDir)) {
    foreach (glob($questionsDir . '/*.json') ?: [] as $fp) {
        $b = basename($fp);
        $m = [];
        preg_match('/^([A-Za-z0-9]+)_/i', $b, $m);
        $mod = !empty($m[1]) ? strtoupper($m[1]) : $b;
        $lvl = '3.0';
        $src = 'exercises';
        $cnt = 100;
        $isOpen = false;
        $shortName = '';
        $fullName = '';
        $version = '1.0.0';
        $fileDate = date('Y-m-d', @filemtime($fp) ?: time());
        $lang = '';
        try {
            $rawJson = @file_get_contents($fp);
            if ($rawJson) {
                $dec = json_decode($rawJson, true);
                if (is_array($dec)) {
                    $lvl = cfg_normalize_level($dec['level'] ?? $dec['poziom'] ?? null, '3.0');
                    $src = cfg_normalize_source($dec['source'] ?? $dec['zrodlo'] ?? null, 'exercises');
                    $cat = strtolower((string)($dec['category'] ?? $dec['kind'] ?? $dec['rodzaj'] ?? $dec['type'] ?? $dec['typ'] ?? ''));
                    if (in_array($cat, ['open', 'otwarte', 'otwarty'], true)) {
                        $isOpen = true;
                    }
                    $qList = null;
                    if (isset($dec['pytania']) && is_array($dec['pytania'])) {
                        $qList = $dec['pytania'];
                    } elseif (isset($dec['questions']) && is_array($dec['questions'])) {
                        $qList = $dec['questions'];
                    } elseif (isset($dec[0])) {
                        $qList = $dec;
                    }
                    if (is_array($qList)) {
                        $cnt = count($qList);
                        if (!$isOpen && $cnt > 0) {
                            $hasAnyQuestion = false;
                            $allQuestionsOpen = true;
                            foreach ($qList as $pq) {
                                if (!is_array($pq)) continue;
                                $hasAnyQuestion = true;
                                $pqType = strtolower((string)($pq['type'] ?? $pq['typ'] ?? ''));
                                $pqIsOpen = ($pqType === 'open')
                                    || ((isset($pq['answer']) || isset($pq['odpowiedz'])) && !isset($pq['answers']) && !isset($pq['odpowiedzi']) && !isset($pq['options']));
                                if (!$pqIsOpen) {
                                    $allQuestionsOpen = false;
                                    break;
                                }
                            }
                            if ($hasAnyQuestion && $allQuestionsOpen) {
                                $isOpen = true;
                            }
                        }
                    }
                    $shortName = (string)($dec['short_name'] ?? $dec['shortName'] ?? $dec['nazwa_skrocona'] ?? '');
                    $fullName = (string)($dec['full_name'] ?? $dec['fullName'] ?? $dec['nazwa_pelna'] ?? '');
                    $version = (string)($dec['version'] ?? $dec['wersja'] ?? '1.0.0');
                    $fileDate = (string)($dec['date'] ?? $dec['data'] ?? $fileDate);
                    $lang = strtoupper(trim((string)($dec['language'] ?? $dec['lang'] ?? '')));
                }
            }
        } catch (Throwable $e) {}
        if ($shortName !== '' && empty($m[1])) {
            $mod = $shortName;
        }
        $qTypes = aq_detect_file_question_types($fp);
        $isOpen = $qTypes['is_open'];
        $allFiles[] = [
            'name' => $b,
            'format' => 'json',
            'module' => $mod,
            'level' => $lvl,
            'source' => $src,
            'count' => $cnt,
            'size' => filesize($fp),
            'short_name' => $shortName,
            'full_name' => $fullName,
            'version' => $version,
            'date' => $fileDate,
            'language' => $lang,
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'is_open' => $isOpen,
            'has_single' => $qTypes['has_single'],
            'has_multi' => $qTypes['has_multi'],
            'has_open' => $qTypes['has_open'],
            'category' => $qTypes['category'],
            'type' => $qTypes['category'],
            'typ' => $isOpen ? 'open' : 'closed'
        ];
    }
    foreach (glob($questionsDir . '/*.txt') ?: [] as $fp) {
        $b = basename($fp);
        if (str_contains($b, 'summary') || str_contains($b, 'stat') || str_contains($b, 'registry')) continue;
        $m = [];
        preg_match('/^([A-Za-z0-9]+)_(\d+)_(\d{2})_pytania(?:_(.+))?\.txt$/i', $b, $m);
        $mod = !empty($m[1]) ? strtoupper($m[1]) : $b;
        $lvl = !empty($m[3]) ? number_format(((float)$m[3]) / 10, 1) : '3.0';
        $cnt = 0;
        $raw = @file_get_contents($fp);
        if ($raw !== false) {
            $noComments = preg_replace('/^#.*$/m', '', $raw);
            $cnt = count(array_filter(preg_split('/\n\s*\n/', trim($noComments))));
        }
        $txtTypes = aq_detect_file_question_types($fp);
        $lang = preg_match('/_EN(?:[._-]|$)/i', $b) ? 'EN' : 'PL';
        $allFiles[] = [
            'name' => $b,
            'format' => 'txt',
            'module' => $mod,
            'level' => $lvl,
            'source' => 'exercises',
            'count' => $cnt,
            'size' => filesize($fp),
            'language' => $lang,
            'is_open' => $txtTypes['is_open'],
            'has_single' => $txtTypes['has_single'],
            'has_multi' => $txtTypes['has_multi'],
            'has_open' => $txtTypes['has_open'],
            'category' => $txtTypes['category'],
            'type' => $txtTypes['category'],
            'typ' => $txtTypes['is_open'] ? 'open' : 'closed'
        ];
    }
}

// Skanowanie grafik
$imagesList = [];
foreach (['*.png', '*.jpg', '*.jpeg', '*.webp', '*.svg', '*.gif'] as $pattern) {
    foreach (glob($baseDir . '/' . $pattern) ?: [] as $fp) {
        $bn = basename($fp);
        if (!in_array($bn, $imagesList, true)) $imagesList[] = $bn;
    }
}
sort($imagesList);

$globalMaint = cfg_get_global_maintenance_status($confDir, $baseDir);
$isGlobalMaint = (bool)$globalMaint['maintenance'];
$globalMaintImage = (string)($globalMaint['image'] ?? 'UnderConstruction.png');

$initialData = [
    'activeConfigName' => $activeConfigName,
    'currentLoadedFilename' => $currentLoaded,
    'configText' => $configText,
    'configs' => $configsList,
    'files' => $allFiles,
    'images' => $imagesList,
    'isGlobalMaintenance' => $isGlobalMaint,
    'maintenanceImage' => $globalMaintImage,
    'configVersion' => QUIZZ_APP_VERSION
];
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
<meta name="csrf-token" content="<?= htmlspecialchars(quiz_admin_csrf_token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<title><?= htmlspecialchars(__t('configurator.page_title', [], 'Quiz Parameters Configurator - Admin Panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></title>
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
  max-width: 1240px;
  margin: 0 auto;
  padding: 0 20px;
}

header.topbar {
  background: var(--brand);
  color: #ffffff;
  padding: 14px 0;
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

.topbar-actions {
  display: flex;
  flex-direction: column;
  gap: 6px;
  align-items: stretch;
  width: 100%;
  max-width: 920px;
}

.topbar-row {
  width: 100%;
}

.topbar-row-1 {
  display: flex;
  align-items: center;
  gap: 6px;
  width: 100%;
}

.topbar-row-1 .lang-selector-wrap {
  flex: 0 0 auto;
  height: 35px;
}

.topbar-row-1-buttons {
  display: flex;
  gap: 6px;
  flex: 1 1 auto;
  min-width: 0;
}

/* Language selector in topbar */
.lang-selector-wrap {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(255, 255, 255, 0.15);
  border: 1px solid rgba(255, 255, 255, 0.35);
  padding: 4px 8px;
  color: #ffffff;
  font-size: 0.84rem;
  vertical-align: middle;
  transition: background 0.15s ease, border-color 0.15s ease;
}

.lang-selector-wrap:hover {
  background: rgba(255, 255, 255, 0.25);
  border-color: rgba(255, 255, 255, 0.6);
}

.lang-selector-icon {
  font-size: 1rem;
  line-height: 1;
  display: inline-block;
  opacity: 0.95;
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

.topbar-row-2 {
  display: flex;
  gap: 6px;
  width: 100%;
}

/* Przyciski w górnym menu - prostokątne, bez border-radius, zwięzłe i eleganckie */
.topbar-actions .btn {
  border-radius: 0 !important;
  font-size: 0.77rem;
  padding: 0 4px !important;
  height: 35px;
  gap: 4px;
  font-weight: 600;
  line-height: 1.2;
  letter-spacing: 0.01em;
  border: 1px solid transparent;
  white-space: nowrap;
  box-shadow: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-align: center;
  text-decoration: none;
  box-sizing: border-box;
  overflow: hidden;
  text-overflow: ellipsis;
  flex: 1 1 auto;
  width: auto;
  min-width: 0;
}

/* Grupa 1: Zapis i tryb pracy serwera */
.btn-top-maint {
  background: #f0fdf4;
  color: #166534;
  border-color: #bbf7d0;
  font-weight: 700 !important;
}
.btn-top-maint:hover {
  background: #dcfce7;
  color: #14532d;
}
.btn-top-maint.is-active {
  background: #fef2f2 !important;
  color: #991b1b !important;
  border-color: #fecaca !important;
}
.btn-top-maint.is-active:hover {
  background: #fee2e2 !important;
  color: #7f1d1d !important;
}

.btn-top-save-all {
  background: #16a34a !important;
  color: #ffffff !important;
  border-color: #15803d !important;
  font-weight: 700 !important;
  transition: all 0.2s ease;
}
.btn-top-save-all:hover {
  background: #15803d !important;
  border-color: #166534 !important;
}
.btn-top-save-all.is-dirty {
  background: #dc2626 !important;
  border-color: #b91c1c !important;
  color: #ffffff !important;
}
.btn-top-save-all.is-dirty:hover {
  background: #b91c1c !important;
  border-color: #991b1b !important;
}
.btn-top-save-all.is-saved {
  background: #16a34a !important;
  border-color: #15803d !important;
  color: #ffffff !important;
}
.btn-top-save-all.is-saved:hover {
  background: #15803d !important;
  border-color: #166534 !important;
}

.btn-top-save-conf {
  background: #0284c7 !important;
  color: #ffffff !important;
  border-color: #0369a1 !important;
  font-weight: 600 !important;
}
.btn-top-save-conf:hover {
  background: #0369a1 !important;
  border-color: #075985 !important;
}

.btn-top-new-quiz {
  background: #6366f1 !important;
  color: #ffffff !important;
  border-color: #4f46e5 !important;
  font-weight: 700 !important;
}
.btn-top-new-quiz:hover {
  background: #4f46e5 !important;
  border-color: #4338ca !important;
  color: #ffffff !important;
}

.btn-top-user {
  background: #0f766e !important;
  color: #ffffff !important;
  border-color: #115e59 !important;
  font-weight: 700 !important;
}
.btn-top-user:hover {
  background: #115e59 !important;
  border-color: #134e4a !important;
  color: #ffffff !important;
}

.btn-top-refresh {
  background: #334155 !important;
  color: #f1f5f9 !important;
  border-color: #475569 !important;
}
.btn-top-refresh:hover {
  background: #475569 !important;
  color: #ffffff !important;
}

.brand-active-config {
  font-size: 0.88rem;
  color: #e2e8f0;
  font-weight: 600;
  margin-top: 4px;
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.brand-active-config strong {
  color: #ffffff;
  background: #0f172a;
  padding: 2px 8px;
  border: 1px solid #334155;
  font-family: var(--mono);
  font-size: 0.90rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.topbar-dirty-badge {
  padding: 3px 10px;
  font-weight: 700;
  font-size: 0.80rem;
  display: inline-flex;
  align-items: center;
  border-radius: 0 !important;
  letter-spacing: 0.02em;
  line-height: 1.2;
  transition: all 0.2s ease;
  white-space: nowrap;
}

.topbar-dirty-badge.is-dirty {
  background: #dc2626 !important;
  color: #ffffff !important;
  border: 1px solid #b91c1c !important;
}

.topbar-dirty-badge.is-saved {
  background: #16a34a !important;
  color: #ffffff !important;
  border: 1px solid #15803d !important;
}

/* Grupa 2: Baza danych, analityka i nawigacja */
.btn-top-reset {
  background: #dc2626 !important;
  color: #ffffff !important;
  border-color: #b91c1c !important;
  font-weight: 700 !important;
}
.btn-top-reset:hover {
  background: #b91c1c !important;
  border-color: #991b1b !important;
}

.btn-top-editor {
  background: #4f46e5 !important;
  color: #ffffff !important;
  border-color: #4338ca !important;
}
.btn-top-editor:hover {
  background: #4338ca !important;
  border-color: #3730a3 !important;
}

.btn-top-converter {
  background: #3730a3 !important;
  color: #ffffff !important;
  border-color: #312e81 !important;
  font-weight: 600 !important;
}
.btn-top-converter:hover {
  background: #312e81 !important;
  border-color: #1e1b4b !important;
  color: #ffffff !important;
}

.btn-top-qlist {
  background: #0f766e !important;
  color: #ffffff !important;
  border-color: #115e59 !important;
  font-weight: 600 !important;
}
.btn-top-qlist:hover {
  background: #115e59 !important;
  border-color: #134e4a !important;
  color: #ffffff !important;
}

.btn-top-stats {
  background: #2563eb !important;
  color: #ffffff !important;
  border-color: #1d4ed8 !important;
}
.btn-top-stats:hover {
  background: #1d4ed8 !important;
  border-color: #1e40af !important;
}

.btn-top-quiz {
  background: #ffffff !important;
  color: #1e3a8a !important;
  border-color: #ffffff !important;
  font-weight: 700 !important;
}
.btn-top-quiz:hover {
  background: #f8fafc !important;
  color: #172554 !important;
}

.btn-top-quiz-tab {
  background: rgba(255, 255, 255, 0.1) !important;
  color: #e2e8f0 !important;
  border-color: rgba(255, 255, 255, 0.35) !important;
}
.btn-top-quiz-tab:hover {
  background: rgba(255, 255, 255, 0.22) !important;
  color: #ffffff !important;
}

@media (max-width: 960px) {
  .topbar-actions {
    max-width: 100%;
  }
  .topbar-row-1 {
    flex-wrap: wrap;
  }
  .topbar-row-1-buttons {
    flex-wrap: wrap;
  }
  .topbar-row-2 {
    flex-wrap: wrap;
  }
}

@media (max-width: 640px) {
  .topbar-row-1 {
    flex-wrap: wrap;
  }
  .topbar-row-1-buttons {
    flex-wrap: wrap;
  }
  .topbar-row-2 {
    flex-wrap: wrap;
  }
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

.btn-success {
  background: var(--success);
  color: #ffffff;
  border-color: var(--success);
}

.btn-success:hover {
  background: #166534;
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

.btn-sm {
  padding: 4px 8px;
  font-size: 0.78rem;
}

main.wrap {
  padding-top: 24px;
  padding-bottom: 48px;
}

.hero {
  margin-bottom: 24px;
  padding-bottom: 16px;
  border-bottom: 1px solid var(--line);
}

.hero h2 {
  margin: 0 0 6px 0;
  font-size: 1.5rem;
  font-weight: 700;
}

.hero p {
  margin: 0;
  color: var(--muted);
  font-size: 0.95rem;
}

.card {
  background: var(--panel);
  border: 1px solid var(--line);
  padding: 20px;
  margin-bottom: 24px;
}

.card-title {
  margin-top: 0;
  margin-bottom: 14px;
  font-size: 1.15rem;
  font-weight: 700;
  padding-bottom: 8px;
  border-bottom: 1px solid var(--line);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.form-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
}

.form-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.form-field label {
  font-size: 0.85rem;
  font-weight: 600;
  color: var(--text);
}

.form-field .hint {
  font-size: 0.76rem;
  color: var(--muted);
}

input[type="text"],
input[type="number"],
select,
textarea {
  width: 100%;
  padding: 8px 10px;
  font-family: inherit;
  font-size: 0.9rem;
  border: 1px solid var(--line-strong);
  background: #ffffff;
  color: var(--text);
}

input:focus,
select:focus,
textarea:focus {
  outline: 2px solid var(--accent);
  outline-offset: -1px;
}

.metrics-bar {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px;
  margin-bottom: 24px;
}

.metric-box {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 14px;
  border-left: 4px solid var(--accent);
}

.metric-label {
  font-size: 0.76rem;
  text-transform: uppercase;
  color: var(--muted);
  font-weight: 700;
  letter-spacing: 0.04em;
}

.metric-val {
  font-size: 1.6rem;
  font-weight: 800;
  color: var(--brand);
  margin-top: 2px;
}

.metric-sub {
  font-size: 0.78rem;
  color: var(--muted);
  margin-top: 2px;
}

.toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  padding: 12px 14px;
  background: #f8fafc;
  border: 1px solid var(--line);
  margin-bottom: 14px;
}

.toolbar-left,
.toolbar-right {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.filter-tabs {
  display: flex;
  border: 1px solid var(--line-strong);
}

.tab-btn {
  background: #ffffff;
  border: none;
  padding: 6px 12px;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  color: var(--muted);
}

.tab-btn:not(:last-child) {
  border-right: 1px solid var(--line-strong);
}

.tab-btn.active {
  background: var(--brand);
  color: #ffffff;
}

.table-wrap {
  overflow-x: auto;
  border: 1px solid var(--line);
  background: #ffffff;
  max-height: 520px;
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.88rem;
}

th, td {
  padding: 8px 12px;
  text-align: left;
  border-bottom: 1px solid var(--line);
}

th {
  background: #f1f5f9;
  font-weight: 700;
  font-size: 0.8rem;
  color: var(--muted);
  position: sticky;
  top: 0;
  z-index: 1;
}

tbody tr:hover {
  background: #f8fafc;
}

tr.is-selected {
  background: #f0fdf4;
}

/* Styl zwijania kart */
.collapsible-title {
  cursor: pointer;
  user-select: none;
  transition: background 0.15s ease;
}
.collapsible-title:hover {
  opacity: 0.9;
}
.collapse-icon {
  display: inline-block;
  transition: transform 0.2s ease;
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--muted);
}
.is-collapsed .collapse-icon {
  transform: rotate(-90deg);
}
.is-collapsed .card-content {
  display: none !important;
}

/* Styl estetycznych kafelków z checkboxami */
.checkbox-card {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 12px 14px;
  background: #f8fafc;
  border: 1px solid var(--line);
  cursor: pointer;
  user-select: none;
  transition: all 0.15s ease;
}
.checkbox-card:hover {
  background: #f1f5f9;
  border-color: #cbd5e1;
}
.checkbox-card.is-checked {
  background: #f0fdf4;
  border-color: #86efac;
}
.checkbox-card input[type="checkbox"] {
  width: 18px;
  height: 18px;
  margin-top: 2px;
  accent-color: #16a34a;
  cursor: pointer;
  flex-shrink: 0;
}
.checkbox-card-title {
  font-size: 0.88rem;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 2px;
}
.checkbox-card-hint {
  font-size: 0.76rem;
  color: var(--muted);
  line-height: 1.35;
}

.stepper {
  display: inline-flex;
  align-items: center;
  border: 1px solid var(--line-strong);
}

.stepper-btn {
  background: #f1f5f9;
  border: none;
  width: 28px;
  height: 28px;
  cursor: pointer;
  font-weight: 700;
  color: var(--text);
  display: grid;
  place-items: center;
}

.stepper-btn:hover {
  background: #e2e8f0;
}

.stepper input {
  width: 52px;
  height: 28px;
  border: none;
  border-left: 1px solid var(--line-strong);
  border-right: 1px solid var(--line-strong);
  text-align: center;
  font-weight: 700;
  padding: 0;
}

.tag-badge {
  display: inline-block;
  padding: 2px 6px;
  font-size: 0.72rem;
  font-weight: 700;
  border: 1px solid var(--line);
}

.tag-json {
  background: #dbeafe;
  color: #1e40af;
  border-color: #93c5fd;
}

.tag-txt {
  background: #f1f5f9;
  color: #475569;
}

.grades-table td {
  padding: 6px 10px;
}

.grades-table input {
  max-width: 110px;
}

.preview-pre {
  background: #0f172a;
  color: #f8fafc;
  padding: 14px;
  font-family: var(--mono);
  font-size: 0.82rem;
  line-height: 1.45;
  overflow: auto;
  max-height: 380px;
  white-space: pre;
  border: 1px solid #1e293b;
}

.notice {
  padding: 12px 14px;
  margin-bottom: 16px;
  border-left: 4px solid var(--accent);
  background: #f8fafc;
  font-size: 0.88rem;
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

footer.footer {
  background: #ffffff;
  border-top: 1px solid var(--line);
  padding: 18px 0;
  color: var(--muted);
  font-size: 0.84rem;
  text-align: center;
}
footer.footer a,
footer.footer a:hover {
  color: inherit;
  text-decoration: none;
}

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
  max-width: 760px;
  width: 100%;
  max-height: 85vh;
  display: flex;
  flex-direction: column;
  border: 1px solid var(--line-strong);
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.modal-header {
  padding: 14px 18px;
  border-bottom: 1px solid var(--line);
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.modal-header h3 {
  margin: 0;
  font-size: 1.1rem;
}

.modal-body {
  padding: 18px;
  overflow-y: auto;
  font-size: 0.9rem;
}

.modal-footer {
  padding: 12px 18px;
  border-top: 1px solid var(--line);
  background: #f8fafc;
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

/* ==============================================================================
   Consistent top-bar navigation buttons (matching the configurator look)
   ============================================================================== */
header.topbar .topbar-actions .btn-nav,
header.topbar .topbar-actions .btn-logout {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 34px !important;
  padding: 0 13px !important;
  font-size: 0.78rem !important;
  font-weight: 700 !important;
  line-height: 1.2;
  white-space: nowrap;
  border-radius: 0 !important;
  box-shadow: 0 1px 3px rgba(0,0,0,.15) !important;
  transition: filter .15s ease, background .15s ease, border-color .15s ease;
}
header.topbar .topbar-actions .btn-nav { color:#ffffff !important; border:1px solid transparent !important; }
header.topbar .topbar-actions .btn-nav:hover { filter: brightness(.92); }
header.topbar .topbar-actions .btn-nav-configurator { background:#1d4ed8 !important; border-color:#1e40af !important; }
header.topbar .topbar-actions .btn-nav-editor       { background:#4f46e5 !important; border-color:#4338ca !important; }
header.topbar .topbar-actions .btn-nav-stats        { background:#2563eb !important; border-color:#1d4ed8 !important; }
header.topbar .topbar-actions .btn-nav-converter    { background:#3730a3 !important; border-color:#312e81 !important; }
header.topbar .topbar-actions .btn-nav-qlist        { background:#0f766e !important; border-color:#115e59 !important; }
header.topbar .topbar-actions .btn-nav-quiz         { background:#ffffff !important; color:#1e3a8a !important; border-color:#ffffff !important; }
header.topbar .topbar-actions .btn-nav-quiz:hover   { filter:none; background:#f1f5f9 !important; color:#172554 !important; }
header.topbar .topbar-actions .btn-logout {
  background:#dc2626 !important;
  color:#ffffff !important;
  border:1px solid #b91c1c !important;
}
header.topbar .topbar-actions .btn-logout:hover {
  filter: brightness(.92);
  background:#b91c1c !important;
  border-color:#991b1b !important;
}

/* Non-EN languages have longer button labels: avoid ellipsis clipping and wrap cleanly */
html:not([lang="en"]) .topbar-actions {
  max-width: 100%;
}
html:not([lang="en"]) .topbar-row-1,
html:not([lang="en"]) .topbar-row-1-buttons,
html:not([lang="en"]) .topbar-row-2 {
  flex-wrap: wrap;
}
html:not([lang="en"]) .topbar-actions .btn {
  overflow: visible;
  text-overflow: clip;
  flex: 1 0 auto;
  min-width: max-content;
  padding: 0 10px !important;
}
html:not([lang="en"]) header.topbar .topbar-actions .btn-logout {
  height: 35px !important;
  padding: 0 13px !important;
}
@media (max-width: 520px) {
  html:not([lang="en"]) .topbar-actions .btn {
    white-space: normal;
    min-width: 0;
    height: auto;
    min-height: 35px;
    padding: 6px 10px !important;
  }
  html:not([lang="en"]) header.topbar .topbar-actions .btn-logout {
    height: auto !important;
    min-height: 35px;
    padding: 6px 13px !important;
  }
}

</style>
<script>
  window.__INITIAL_DATA__ = <?= json_encode($initialData, JSON_UNESCAPED_UNICODE) ?>;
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
        <h1 class="brand-title" id="topSubject">Kryptologia</h1>
        <small class="brand-version" id="topVersion"><?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></small>
        <div class="brand-active-config">
          <span><?= htmlspecialchars(__t('common.active_config')) ?>: <strong id="lblActiveConfigTop">quizz.conf</strong></span>
          <span id="confDirtyTop" class="topbar-dirty-badge is-saved"><?= htmlspecialchars(__t('common.config_saved')) ?></span>
        </div>
      </div>
    </div>
    <div class="topbar-actions">
      <!-- Wiersz 1: Język, Tryb techniczny, Zapis aktywnej konf, Zapis samej konf, Nowy Quizz -->
      <div class="topbar-row topbar-row-1">
        <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
        <div class="topbar-row-1-buttons">
          <button type="button" class="btn btn-top-maint <?= $isGlobalMaint ? 'is-active' : '' ?>" id="btnToggleMaintenanceTop" title="<?= htmlspecialchars(__t($isGlobalMaint ? 'configurator.maint_active_title' : 'configurator.btn_maint_title')) ?>">
            <?= htmlspecialchars(__t('configurator.opt_maintenance_mode_title', [], 'Maintenance mode')) ?>: <span id="lblMaintenanceTop"><?= htmlspecialchars(__t($isGlobalMaint ? 'configurator.maint_on' : 'configurator.maint_off')) ?></span>
          </button>
          <button type="button" class="btn btn-top-save-all" id="btnSaveServerConfTop" title="<?= htmlspecialchars(__t('configurator.btn_save_server_title')) ?>">
            <?= htmlspecialchars(__t('configurator.save_active_conf')) ?>
          </button>
          <button type="button" class="btn btn-top-save-conf" id="btnSaveConfigOnlyTop" title="<?= htmlspecialchars(__t('configurator.btn_save_conf_title')) ?>">
            <?= htmlspecialchars(__t('configurator.save_conf_only')) ?>
          </button>
          <button type="button" class="btn btn-top-new-quiz" id="btnNewQuizTop" title="<?= htmlspecialchars(__t('configurator.btn_new_quiz_title')) ?>">
            <?= htmlspecialchars(__t('configurator.new_quiz_btn')) ?>
          </button>
          <button type="button" class="btn btn-top-user" id="btnUserAccountTop" title="<?= htmlspecialchars(__t('user.modal_title', [], 'Administrator account')) ?>">
            <?= htmlspecialchars(__t('nav.user', [], 'User')) ?>
          </button>
        </div>
      </div>

      <!-- Wiersz 2: Przyciski modułów i nawigacji (Odśwież, Reset bazy, Edytor, Statystyki, Konwerter, Lista pytań, Quiz, Nowa karta) -->
      <div class="topbar-row topbar-row-2">
        <button type="button" class="btn btn-top-refresh" id="reloadFilesBtn" title="<?= htmlspecialchars(__t('configurator.btn_refresh_title')) ?>">
          <?= htmlspecialchars(__t('configurator.refresh_files')) ?>
        </button>
        <button type="button" class="btn btn-top-reset" id="btnResetStatsTop" title="<?= htmlspecialchars(__t('configurator.btn_reset_stats_title')) ?>">
          <?= htmlspecialchars(__t('configurator.reset_stats')) ?>
        </button>
        <a href="edit.php" class="btn btn-top-editor" title="<?= htmlspecialchars(__t('configurator.btn_editor_title')) ?>">
          <?= htmlspecialchars(__t('nav.editor')) ?>
        </a>
        <a href="stats.php" class="btn btn-top-stats" title="<?= htmlspecialchars(__t('configurator.btn_stats_title')) ?>">
          <?= htmlspecialchars(__t('nav.stats')) ?>
        </a>
        <a href="convert.php" target="_blank" class="btn btn-top-converter" id="linkOpenConverter" title="<?= htmlspecialchars(__t('configurator.btn_converter_title')) ?>">
          <?= htmlspecialchars(__t('nav.converter')) ?>
        </a>
        <a href="../qlist/qlist.php" class="btn btn-top-qlist" id="linkOpenQlist" title="<?= htmlspecialchars(__t('nav.question_list', [], 'Question List')) ?>">
          <?= htmlspecialchars(__t('nav.question_list', [], 'Question List')) ?>
        </a>
        <a href="../quizz.php" class="btn btn-top-quiz" id="linkGoQuizz" title="<?= htmlspecialchars(__t('configurator.btn_quiz_title')) ?>">
          <?= htmlspecialchars(__t('nav.run_quiz')) ?>
        </a>
        <a href="../quizz.php" target="_blank" class="btn btn-top-quiz-tab" id="linkOpenQuizzTab" title="<?= htmlspecialchars(__t('configurator.btn_quiz_tab_title')) ?>">
          <?= htmlspecialchars(__t('nav.quiz_new_tab')) ?>
        </a>
        <a href="logout.php" class="btn btn-logout" title="<?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?>"><?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?></a>
      </div>
    </div>
  </div>
</header>

<main class="wrap">
  <div class="hero">
    <h2><?= htmlspecialchars(__t('configurator.hero_title')) ?></h2>
    <p><?= htmlspecialchars(__t('configurator.hero_desc')) ?></p>
  </div>

  <div id="statusNotice" class="notice" hidden></div>

  <!-- Wskaźniki na żywo -->
  <div class="metrics-bar">
    <div class="metric-box">
      <div class="metric-label"><?= htmlspecialchars(__t('configurator.metric_files')) ?></div>
      <div class="metric-val" id="metricFiles">0</div>
      <div class="metric-sub" id="metricFilesSub"><?= htmlspecialchars(__t('configurator.metric_files_sub', ['total' => 0])) ?></div>
    </div>
    <div class="metric-box">
      <div class="metric-label"><?= htmlspecialchars(__t('configurator.metric_questions')) ?></div>
      <div class="metric-val" id="metricQuestions">0</div>
      <div class="metric-sub" id="metricQuestionsSub"><?= htmlspecialchars(__t('configurator.metric_questions_sub', ['count' => 0])) ?></div>
    </div>
    <div class="metric-box">
      <div class="metric-label"><?= htmlspecialchars(__t('configurator.metric_max_score')) ?></div>
      <div class="metric-val" id="metricMaxPoints">0 <?= htmlspecialchars(__t('quizz.points_unit')) ?></div>
      <div class="metric-sub" id="metricPointsPerQ">2 <?= htmlspecialchars(__t('quizz.points_unit')) ?></div>
    </div>
    <div class="metric-box">
      <div class="metric-label"><?= htmlspecialchars(__t('configurator.metric_pass_threshold')) ?></div>
      <div class="metric-val" id="metricPassPoints">0 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></div>
      <div class="metric-sub" id="metricPassPercent">50% <?= htmlspecialchars(__t('configurator.metric_max_pct', [], 'of maximum')) ?></div>
    </div>
    <div class="metric-box">
      <div class="metric-label"><?= htmlspecialchars(__t('configurator.metric_est_time')) ?></div>
      <div class="metric-val" id="metricTime">30 min</div>
      <div class="metric-sub" id="metricTimePerQ"><?= htmlspecialchars(__t('configurator.metric_time_per_q_hint', ['sec' => 45], 'approx. 45s per question')) ?></div>
    </div>
  </div>

  <!-- Zarządzanie profilami konfiguracji (Zapis / Odczyt wielu konfiguracji) -->
  <div class="card" style="border-left: 4px solid var(--primary); background: #f8fafc; margin-bottom: 20px;">
    <div class="card-title" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span style="font-size:1.05rem;font-weight:700"><?= htmlspecialchars(__t('configurator.manage_configs_title')) ?></span>
        <span id="badgeActiveConfig" style="background:#0284c7;color:#ffffff;font-size:0.75rem;padding:3px 8px;font-weight:700"><?= htmlspecialchars(__t('configurator.active_in_quiz')) ?> <strong id="lblActiveConfigBadge">quizz.conf</strong></span>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <button type="button" class="btn btn-sm btn-primary" id="btnNewQuizCard" title="<?= htmlspecialchars(__t('configurator.new_quiz_title', [], 'Create new empty quiz')) ?>" style="background:#6366f1;border-color:#4f46e5;color:#ffffff;font-weight:700">+ <?= htmlspecialchars(__t('configurator.new_quiz_btn')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnRefreshConfigsList" title="<?= htmlspecialchars(__t('configurator.refresh_configs_title', [], 'Refresh configuration files list on server')) ?>"><?= htmlspecialchars(__t('configurator.refresh_files')) ?></button>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(320px, 1fr));gap:14px;margin-top:10px">
      <!-- Panel 1: Wczytanie konfiguracji z serwera lub dysku -->
      <div style="background:#ffffff;border:1px solid var(--line);padding:14px">
        <label for="serverConfigSelect" style="font-weight:700;font-size:0.86rem;margin-bottom:6px;display:block">
          <?= htmlspecialchars(__t('configurator.load_server_conf_label')) ?>
        </label>
        <div style="display:flex;gap:6px;margin-bottom:6px">
          <select id="serverConfigSelect" style="flex:1;padding:6px 8px;font-size:0.86rem;font-weight:600">
            <option value="quizz.conf">quizz.conf <?= htmlspecialchars(__t('configurator.default_config_suffix', [], '(Default)')) ?></option>
          </select>
          <button type="button" class="btn btn-primary btn-sm" id="btnLoadSelectedConfig"><?= htmlspecialchars(__t('configurator.load_btn')) ?></button>
        </div>
        <div style="font-size:0.78rem;color:#0284c7;font-weight:600;margin-bottom:8px">
          <?= htmlspecialchars(__t('configurator.load_auto_active_hint')) ?>
        </div>
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-top:6px">
          <label for="fileUploadInput" class="btn btn-ghost btn-sm" style="cursor:pointer;font-size:0.8rem">
            <?= htmlspecialchars(__t('configurator.load_disk_conf_btn')) ?>
          </label>
          <button type="button" class="btn btn-ghost btn-sm" id="btnSetActiveForQuiz" title="<?= htmlspecialchars(__t('configurator.set_active_title')) ?>" style="font-size:0.8rem;color:#0369a1;font-weight:700">
            <?= htmlspecialchars(__t('configurator.set_active_btn')) ?>
          </button>
        </div>
      </div>

      <!-- Panel 2: Zapis pod wybraną nazwą -->
      <div style="background:#ffffff;border:1px solid var(--line);padding:14px">
        <label for="cfgTargetFilename" style="font-weight:700;font-size:0.86rem;margin-bottom:6px;display:block">
          <?= htmlspecialchars(__t('configurator.save_as_new_title')) ?>
        </label>
        <div style="display:flex;gap:6px;margin-bottom:6px">
          <input type="text" id="cfgTargetFilename" value="quizz.conf" placeholder="<?= htmlspecialchars(__t('configurator.new_conf_placeholder', [], 'e.g. new_name.conf')) ?>" style="flex:1;padding:6px 8px;font-size:0.86rem;font-weight:700">
          <button type="button" class="btn btn-success btn-sm" id="btnSaveConfigNamed"><?= htmlspecialchars(__t('configurator.save_new_file_btn')) ?></button>
        </div>
        <div style="margin-top:8px;margin-bottom:6px;display:flex;flex-direction:column;gap:6px">
          <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:0.86rem;cursor:pointer;user-select:none">
            <input type="checkbox" id="chkSetNewConfigActive" checked style="accent-color:#16a34a;width:18px;height:18px;cursor:pointer">
            <span><?= htmlspecialchars(__t('configurator.make_config_active', [], 'Make this configuration active')) ?></span>
          </label>
          <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:0.86rem;cursor:pointer;user-select:none">
            <input type="checkbox" id="chkNamedOverwrite" style="width:18px;height:18px;cursor:pointer">
            <span><?= htmlspecialchars(__t('configurator.overwrite_without_prompt')) ?></span>
          </label>
        </div>
        <div id="lblNewConfigHelp" style="font-size:0.78rem;color:var(--muted)">
          <?= htmlspecialchars(__t('configurator.save_new_config_hint', [], 'Saving under a new name will create a file on server and set it as active quiz configuration for students.')) ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Pasek sterowania zwijaniem okien konfiguratora -->
  <div style="display:flex;justify-content:flex-end;align-items:center;margin-bottom:14px">
    <button type="button" class="btn btn-sm btn-ghost" id="btnToggleAllCards" style="background:#ffffff;border:1px solid var(--line);box-shadow:0 1px 3px rgba(0,0,0,0.06);font-weight:700;display:inline-flex;align-items:center;gap:6px;padding:6px 14px">
      <span id="iconToggleAll" style="font-size:0.95rem">📁</span>
      <span id="lblToggleAll"><?= htmlspecialchars(__t('configurator.collapse_expand_all')) ?></span>
    </button>
  </div>

  <!-- Sekcja 1: Podstawowe parametry testu -->
  <div class="card collapsible-card" id="cardSec1">
    <div class="card-title collapsible-title">
      <span><?= htmlspecialchars(__t('configurator.section_test_params')) ?></span>
      <span class="collapse-icon">▼</span>
    </div>
    <div class="card-content">
      <div class="form-grid">
        <div class="form-field">
          <label for="cfgSubject"><?= htmlspecialchars(__t('configurator.subject_name_label')) ?></label>
          <input type="text" id="cfgSubject" value="Kryptologia" placeholder="<?= htmlspecialchars(__t('configurator.subject_placeholder', [], 'e.g. Cryptology')) ?>">
          <input type="hidden" id="cfgTitle" value="Kryptologia">
          <span class="hint"><?= htmlspecialchars(__t('configurator.subject_name_hint')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgTimeMinutes"><?= htmlspecialchars(__t('configurator.time_minutes_label')) ?></label>
          <input type="number" id="cfgTimeMinutes" min="0" max="360" value="30">
          <span class="hint"><?= htmlspecialchars(__t('configurator.time_minutes_hint')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgPointsPerQ"><?= htmlspecialchars(__t('configurator.points_per_q_label')) ?></label>
          <input type="number" id="cfgPointsPerQ" min="0.1" step="0.5" value="2">
          <span class="hint"><?= htmlspecialchars(__t('configurator.points_per_q_hint')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgQuestionVersion"><?= htmlspecialchars(__t('configurator.question_version_label')) ?></label>
          <select id="cfgQuestionVersion">
            <option value="json" selected>json - <?= htmlspecialchars(__t('configurator.ver_json_opt', [], 'JSON database files (*.json) [recommended]')) ?></option>
            <option value="txt_proste">txt - <?= htmlspecialchars(__t('configurator.ver_txt_opt', [], 'TXT database files (*.txt)')) ?></option>
            <option value="v2">v2 - <?= htmlspecialchars(__t('configurator.ver_v2_opt', [], 'simplified TXT version (*_pytania_v2.txt)')) ?></option>
            <option value="full">full - <?= htmlspecialchars(__t('configurator.ver_full_opt', [], 'full TXT version (*_pytania.txt)')) ?></option>
          </select>
          <span class="hint"><?= htmlspecialchars(__t('configurator.question_version_hint')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgMaxAttemptsPerIp"><?= htmlspecialchars(__t('configurator.max_ip_attempts_label')) ?></label>
          <input type="number" id="cfgMaxAttemptsPerIp" min="1" max="100" value="1" placeholder="<?= htmlspecialchars(__t('configurator.eg_one', [], 'e.g. 1')) ?>">
          <span class="hint"><?= htmlspecialchars(__t('configurator.max_ip_attempts_hint')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgPassword"><?= htmlspecialchars(__t('configurator.quiz_password')) ?></label>
          <input type="text" id="cfgPassword" value="" placeholder="<?= htmlspecialchars(__t('configurator.password_placeholder')) ?>">
          <span class="hint"><?= htmlspecialchars(__t('configurator.quiz_password_help')) ?></span>
        </div>

        <div class="form-field">
          <label for="cfgStudentGroup"><?= htmlspecialchars(__t('configurator.student_group', [], 'Student group')) ?></label>
          <input type="text" id="cfgStudentGroup" value="" placeholder="<?= htmlspecialchars(__t('configurator.student_group_placeholder', [], 'e.g. CS-101 (leave empty if student enters manually)')) ?>">
          <span class="hint"><?= htmlspecialchars(__t('configurator.student_group_help', [], 'Fixed student group for this quiz.')) ?></span>
        </div>

        <div style="grid-column: 1 / -1; background: #ffffff; border: 1px solid var(--line); padding: 14px; border-radius: 0;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px">
            <span style="font-weight:700;font-size:0.95rem;color:var(--brand)"><?= htmlspecialchars(__t('configurator.availability_window_title', [], 'Quiz availability window (start date and time)')) ?></span>
            <span id="availabilityStateBadge" style="font-size:0.72rem;font-weight:800;padding:2px 8px;border:1px solid #cbd5e1;background:#f1f5f9;color:#475569;letter-spacing:0.04em;border-radius:0"><?= htmlspecialchars(__t('configurator.availability_badge_always', [], 'Always available')) ?></span>
          </div>
          <div class="hint" style="margin-bottom:12px">
            <?= htmlspecialchars(__t('configurator.availability_window_hint', [], 'Optional time window (DD-MM-YYYY HH:MM, server time) during which students can start the quiz. Once started before the deadline, the attempt continues for the full time limit.')) ?>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:14px">
            <div class="form-field">
              <label for="cfgAvailableFrom"><?= htmlspecialchars(__t('configurator.available_from_label', [], 'Available from (DD-MM-YYYY HH:MM)')) ?></label>
              <div style="display:flex;align-items:center;gap:6px">
                <input type="text" id="cfgAvailableFrom" value="" placeholder="DD-MM-YYYY HH:MM" maxlength="16" autocomplete="off" style="flex:1;min-width:0;border-radius:0">
                <input type="datetime-local" id="cfgAvailableFromPicker" title="<?= htmlspecialchars(__t('configurator.availability_picker_title', [], 'Pick date and time')) ?>" style="width:38px;min-width:38px;padding:4px;border-radius:0;cursor:pointer">
                <button type="button" class="btn btn-sm btn-ghost" id="btnClearAvailableFrom" style="border:1px solid var(--line);border-radius:0;padding:6px 10px"><?= htmlspecialchars(__t('configurator.availability_clear_btn', [], 'Clear')) ?></button>
              </div>
              <span class="hint"><?= htmlspecialchars(__t('configurator.available_from_hint', [], 'Earliest date and time a student may start the quiz. Leave empty for no start limit.')) ?></span>
            </div>

            <div class="form-field">
              <label for="cfgAvailableTo"><?= htmlspecialchars(__t('configurator.available_to_label', [], 'Available until (DD-MM-YYYY HH:MM)')) ?></label>
              <div style="display:flex;align-items:center;gap:6px">
                <input type="text" id="cfgAvailableTo" value="" placeholder="DD-MM-YYYY HH:MM" maxlength="16" autocomplete="off" style="flex:1;min-width:0;border-radius:0">
                <input type="datetime-local" id="cfgAvailableToPicker" title="<?= htmlspecialchars(__t('configurator.availability_picker_title', [], 'Pick date and time')) ?>" style="width:38px;min-width:38px;padding:4px;border-radius:0;cursor:pointer">
                <button type="button" class="btn btn-sm btn-ghost" id="btnClearAvailableTo" style="border:1px solid var(--line);border-radius:0;padding:6px 10px"><?= htmlspecialchars(__t('configurator.availability_clear_btn', [], 'Clear')) ?></button>
              </div>
              <span class="hint"><?= htmlspecialchars(__t('configurator.available_to_hint', [], 'Latest date and time a student may start the quiz. Leave empty for no end limit.')) ?></span>
            </div>
          </div>
        </div>

        <div class="form-field" style="grid-column: 1 / -1;">
          <label for="cfgDescription"><?= htmlspecialchars(__t('configurator.quiz_description_field', [], 'Quiz description (instructions for students)')) ?></label>
          <textarea id="cfgDescription" rows="3" placeholder="<?= htmlspecialchars(__t('configurator.description_placeholder')) ?>"></textarea>
          <span class="hint"><?= htmlspecialchars(__t('configurator.description_hint')) ?></span>
        </div>

        <!-- Estetyczna lista opcji dwuwartościowych z checkboxami -->
        <div style="grid-column: 1 / -1; margin-top: 10px; background: #ffffff; border: 1px solid var(--line); padding: 16px;">
          <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 12px; color: var(--brand); display:flex; align-items:center; justify-content:space-between">
            <span><?= htmlspecialchars(__t('configurator.options_switches_title')) ?></span>
            <span style="font-size:0.78rem;font-weight:normal;color:var(--muted)"><?= htmlspecialchars(__t('configurator.switches_legend', [], 'Checked = yes, unchecked = no')) ?></span>
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(310px, 1fr));gap:12px">
            <!-- 1. Losowanie kolejności pytań -->
            <label class="checkbox-card is-checked" for="cfgShuffleQuestions">
              <input type="checkbox" id="cfgShuffleQuestions" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.shuffle_questions_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.shuffle_questions_hint')) ?></div>
              </div>
            </label>

            <!-- 2. Losowanie kolejności odpowiedzi -->
            <label class="checkbox-card is-checked" for="cfgShuffleAnswers">
              <input type="checkbox" id="cfgShuffleAnswers" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.shuffle_answers_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.opt_shuffle_answers_hint')) ?></div>
              </div>
            </label>

            <!-- 3. Pokazuj pytania i odpowiedzi w podsumowaniu -->
            <label class="checkbox-card is-checked" for="cfgShowSummary">
              <input type="checkbox" id="cfgShowSummary" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_summary_answers_label')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.opt_show_summary_hint')) ?></div>
              </div>
            </label>

            <!-- 4. Wybór konfiguracji przez studenta w quizie -->
            <label class="checkbox-card" for="cfgAllowStudentSelectConfig">
              <input type="checkbox" id="cfgAllowStudentSelectConfig">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.allow_student_config_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.allow_student_config_hint')) ?></div>
              </div>
            </label>

            <!-- 5. Blokada ponownego wykonania z tego samego IP -->
            <label class="checkbox-card" for="cfgBlockIp">
              <input type="checkbox" id="cfgBlockIp">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.block_repeat_ip_label')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.block_repeat_ip_hint')) ?></div>
              </div>
            </label>

            <!-- 6. Blokada ponownego wykonania quizu ze względu na numer indeksu [NOWA OPCJA] -->
            <label class="checkbox-card" for="cfgBlockStudentId">
              <input type="checkbox" id="cfgBlockStudentId">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.block_student_id_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.block_student_id_hint')) ?></div>
              </div>
            </label>

            <!-- 7. Maintenance mode (Przerwa techniczna) -->
            <label class="checkbox-card <?= $isGlobalMaint ? 'is-checked' : '' ?>" for="cfgMaintenanceMode" style="border-left:3px solid #f59e0b">
              <input type="checkbox" id="cfgMaintenanceMode" <?= $isGlobalMaint ? 'checked' : '' ?>>
              <div>
                <div class="checkbox-card-title" style="display:flex;align-items:center;gap:6px">
                  <span id="maintStatusDot" style="width:9px;height:9px;border-radius:50%;background:<?= $isGlobalMaint ? '#ef4444' : '#10b981' ?>;display:inline-block"></span>
                  <?= htmlspecialchars(__t('configurator.opt_maintenance_mode_title', [], 'Maintenance mode (Technical break)')) ?>
                </div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.maintenance_mode_hint')) ?></div>
              </div>
            </label>

            <!-- 8. Pokazuj informacje o quizie w oknie głównym quizu -->
            <label class="checkbox-card is-checked" for="cfgShowDescription">
              <input type="checkbox" id="cfgShowDescription" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_description_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.show_description_hint')) ?></div>
              </div>
            </label>

            <!-- 9. Wybór języka w interfejsie quizu -->
            <label class="checkbox-card is-checked" for="cfgAllowChangeLanguage">
              <input type="checkbox" id="cfgAllowChangeLanguage" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.allow_change_language_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.allow_change_language_hint')) ?></div>
              </div>
            </label>

            <!-- 10. Blokada edycji grupy przez studenta -->
            <label class="checkbox-card" for="cfgLockStudentGroup">
              <input type="checkbox" id="cfgLockStudentGroup">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.lock_student_group_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.lock_student_group_hint')) ?></div>
              </div>
            </label>

            <!-- 11. Zmiana liter imienia i nazwiska studenta na duże -->
            <label class="checkbox-card" for="cfgUppercaseStudentName">
              <input type="checkbox" id="cfgUppercaseStudentName">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.uppercase_student_name_title')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.uppercase_student_name_hint')) ?></div>
              </div>
            </label>

            <!-- 12. Dodatkowe pytania po quizie (ocena 2.0, tylko w statystykach) -->
            <label class="checkbox-card" for="cfgAdditionalQuestionsEnabled">
              <input type="checkbox" id="cfgAdditionalQuestionsEnabled">
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.additional_q_title', [], 'Additional questions after quiz (grade 2.0)')) ?></div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.additional_q_hint', [], 'Allows the administrator in Statistics to run an additional questions session for a student with grade 2.0 (additional_questions_enabled = yes).')) ?></div>
              </div>
            </label>
            <!-- 13. Blokada uruchomienia tego wybranego quizu (ON / OFF) -->
            <label class="checkbox-card" for="cfgQuizLocked" style="border-left:3px solid #dc2626">
              <input type="checkbox" id="cfgQuizLocked">
              <div>
                <div class="checkbox-card-title" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
                  <span><?= htmlspecialchars(__t('configurator.quiz_locked_title', [], 'Lock this quiz (ON / OFF)')) ?></span>
                  <span id="quizLockedStateBadge" style="font-size:0.72rem;font-weight:800;padding:2px 8px;border:1px solid #cbd5e1;background:#f1f5f9;color:#475569;letter-spacing:0.04em"><?= htmlspecialchars(__t('configurator.lock_state_off', [], 'OFF')) ?></span>
                </div>
                <div class="checkbox-card-hint"><?= htmlspecialchars(__t('configurator.quiz_locked_hint', [], 'Prevents launching this specific quiz even if a student knows the password. Saved to the .conf file independently of global Maintenance mode (quiz_locked = on / off).')) ?></div>
              </div>
            </label>
          </div>
        </div>

        <!-- Widoczność poszczególnych linii w oknie "Test Parameters and Rules" quizu -->
        <div style="grid-column: 1 / -1; margin-top: 10px; background: #ffffff; border: 1px solid var(--line); padding: 16px;">
          <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 6px; color: var(--brand);">
            <?= htmlspecialchars(__t('configurator.rules_visibility_title')) ?>
          </div>
          <div class="hint" style="margin-bottom: 12px;">
            <?= htmlspecialchars(__t('configurator.rules_visibility_hint')) ?>
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(310px, 1fr));gap:12px">
            <label class="checkbox-card is-checked" for="cfgShowRuleTestDataset">
              <input type="checkbox" id="cfgShowRuleTestDataset" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_test_dataset_title', [], 'Test Dataset')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleQuestionRandomization">
              <input type="checkbox" id="cfgShowRuleQuestionRandomization" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_question_randomization_title')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleShuffleAnswers">
              <input type="checkbox" id="cfgShowRuleShuffleAnswers" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_shuffle_answers_title')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleIpLimit">
              <input type="checkbox" id="cfgShowRuleIpLimit" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_ip_limit_title')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleIndexLimit">
              <input type="checkbox" id="cfgShowRuleIndexLimit" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_index_limit_title')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleGradeScale">
              <input type="checkbox" id="cfgShowRuleGradeScale" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_grade_scale_title')) ?></div>
              </div>
            </label>

            <label class="checkbox-card is-checked" for="cfgShowRuleAvailability">
              <input type="checkbox" id="cfgShowRuleAvailability" checked>
              <div>
                <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.show_rule_availability_title', [], 'Availability window')) ?></div>
              </div>
            </label>
          </div>
        </div>

        <!-- Konfiguracja liczby dodatkowych pytań -->
        <div id="additionalQuestionsConfigBox" class="form-field" style="background:#f8fafc;padding:14px;border:1px solid var(--line);border-left:3px solid var(--brand);grid-column: 1 / -1;">
          <div style="font-weight:700;font-size:0.86rem;color:var(--brand);margin-bottom:10px">
            <?= htmlspecialchars(__t('configurator.additional_q_panel_title', [], 'Additional questions counts (Statistics admin session only):')) ?>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:12px">
            <div>
              <label for="cfgAdditionalMultiCount" style="display:block;font-size:0.82rem;font-weight:700;margin-bottom:4px">
                <?= htmlspecialchars(__t('configurator.additional_q_multi_label', [], 'Additional Multi questions:')) ?>
              </label>
              <input type="number" id="cfgAdditionalMultiCount" min="0" max="50" value="0" style="width:100%" disabled>
            </div>
            <div>
              <label for="cfgAdditionalSingleCount" style="display:block;font-size:0.82rem;font-weight:700;margin-bottom:4px">
                <?= htmlspecialchars(__t('configurator.additional_q_single_label', [], 'Additional Single questions:')) ?>
              </label>
              <input type="number" id="cfgAdditionalSingleCount" min="0" max="50" value="0" style="width:100%" disabled>
            </div>
            <div>
              <label for="cfgAdditionalOpenCount" style="display:block;font-size:0.82rem;font-weight:700;margin-bottom:4px">
                <?= htmlspecialchars(__t('configurator.additional_q_open_label', [], 'Additional Open questions:')) ?>
              </label>
              <input type="number" id="cfgAdditionalOpenCount" min="0" max="50" value="0" style="width:100%" disabled>
            </div>
          </div>
          <span class="hint" style="display:block;margin-top:8px">
            <?= htmlspecialchars(__t('configurator.additional_q_panel_hint', [], 'These questions are hidden in the student quiz. They are drawn in Statistics only for students with grade 2.0 without repeating quiz questions.')) ?>
          </span>
          <div id="additionalQuestionsAvailHint" style="margin-top:6px;font-size:0.78rem;font-weight:600;color:var(--brand)"></div>
        </div>

        <!-- Konfiguracja obrazka strony maintenance -->
        <div class="form-field" style="background:#f8fafc;padding:14px;border:1px solid var(--line);grid-column: 1 / -1;">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
            <label for="cfgMaintenanceImage" style="font-weight:700;font-size:0.86rem;margin:0">
              <?= htmlspecialchars(__t('configurator.maint_image_label')) ?>
            </label>
            <button type="button" class="btn btn-sm <?= $isGlobalMaint ? 'btn-dark' : 'btn-ghost' ?>" id="btnToggleMaintenanceInline" style="font-size:0.8rem;<?= $isGlobalMaint ? 'background:#991b1b;color:#ffffff;' : '' ?>">
              <?= htmlspecialchars(__t('configurator.opt_maintenance_mode_title', [], 'Maintenance mode')) ?>: <?= htmlspecialchars(__t($isGlobalMaint ? 'configurator.maint_on' : 'configurator.maint_off')) ?>
            </button>
          </div>
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
            <input type="text" id="cfgMaintenanceImage"
                   value="UnderConstruction.png"
                   placeholder="<?= htmlspecialchars(__t('configurator.maint_image_placeholder', [], 'e.g. UnderConstruction.png or https://...')) ?>"
                   style="flex:1;min-width:260px;padding:6px 8px;font-size:0.85rem;font-weight:600">
            <input type="file" id="cfgMaintenanceImageFileInput" accept="image/jpeg,image/webp,image/png,image/svg+xml,image/gif" style="display:none">
            <button type="button" class="btn btn-sm btn-secondary" id="btnBrowseMaintImage" title="<?= htmlspecialchars(__t('configurator.load_disk_image_title', [], 'Load image file (JPG/WEBP/PNG) from disk')) ?>">
              <?= htmlspecialchars(__t('configurator.load_from_disk_btn', [], 'Load from disk')) ?>
            </button>
          </div>
          <span class="hint" style="display:block;margin-bottom:8px">
            <?= htmlspecialchars(__t('configurator.maint_image_hint')) ?>
          </span>

          <!-- Podgląd wybranej grafiki maintenance na żywo -->
          <div id="maintImgPreviewBox" style="background:#f8fafc;border:1px solid var(--line);border-radius:0 !important;padding:10px 12px;margin-top:8px;max-width:520px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;font-size:0.8rem;">
              <span style="font-weight:700;color:var(--muted);"><?= htmlspecialchars(__t('configurator.preview_image_label', [], 'Graphic preview:')) ?></span>
              <span id="maintImgTypeBadge" style="background:#ecfdf5;color:#065f46;font-size:0.75rem;padding:2px 8px;border-radius:0 !important;font-weight:600;"><?= htmlspecialchars(__t('configurator.server_local_file', [], 'Server local file')) ?></span>
            </div>
            <div style="text-align:center;background:#ffffff;border:1px dashed #cbd5e1;border-radius:0 !important;padding:8px;min-height:90px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;">
              <img id="maintImgPreview"
                   src="../UnderConstruction.png"
                   alt="<?= htmlspecialchars(__t('configurator.maint_preview_alt', [], 'Maintenance break image preview')) ?>"
                   style="max-width:100%;max-height:160px;height:auto;object-fit:contain;display:block;border-radius:0 !important;box-shadow:0 1px 4px rgba(0,0,0,0.08);">
              <div id="maintImgPreviewError" style="display:none;color:#dc2626;font-size:0.82rem;padding:10px;text-align:center;">
                <?= htmlspecialchars(__t('configurator.maint_load_err', [], 'Failed to load graphic from specified URL or file.')) ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Sekcja 2: Wybór plików pytań i alokacja liczby pytań -->
  <div class="card collapsible-card" id="cardSec2">
    <div class="card-title collapsible-title">
      <div>
        <span><?= htmlspecialchars(__t('configurator.section_files_title')) ?></span>
        <span style="font-size:0.82rem;font-weight:normal;color:var(--muted);margin-left:8px"><?= htmlspecialchars(__t('configurator.section_files_sub')) ?></span>
      </div>
      <span class="collapse-icon">▼</span>
    </div>
    <div class="card-content">
      <!-- Wykrywanie i wybór plików pytań z dysku/serwera -->
      <div style="background:#f1f5f9;border:1px solid var(--line);padding:10px 14px;margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <label for="detectPatternInput" style="font-weight:700;font-size:0.86rem"><?= htmlspecialchars(__t('configurator.pattern_detect_label')) ?></label>
          <button type="button" class="btn btn-dark btn-sm" id="btnSelectDiskFiles" title="<?= htmlspecialchars(__t('configurator.btn_select_disk_files')) ?>">
            <?= htmlspecialchars(__t('configurator.btn_select_disk_files')) ?>
          </button>
          <input type="file" id="diskQuestionsInput" multiple accept=".json,.txt" style="display:none">
          <input type="text" id="detectPatternInput" value="*.json" style="width:160px" placeholder="<?= htmlspecialchars(__t('configurator.pattern_placeholder', [], 'e.g. *.json, *.txt or *')) ?>">
          <button type="button" class="btn btn-primary btn-sm" id="btnDetectFiles"><?= htmlspecialchars(__t('configurator.btn_detect_files', [], 'Detect files')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="btnDetectAll"><?= htmlspecialchars(__t('configurator.btn_detect_all', [], 'All files (*.*)')) ?></button>
          <a href="convert.php" class="btn btn-ghost btn-sm" title="<?= htmlspecialchars(__t('configurator.btn_converter_title')) ?>"><?= htmlspecialchars(__t('nav.converter')) ?></a>
          <a href="../qlist/qlist.php" class="btn btn-ghost btn-sm" title="<?= htmlspecialchars(__t('nav.question_list', [], 'Question List')) ?>"><?= htmlspecialchars(__t('nav.question_list', [], 'Question List')) ?></a>
        </div>
        <div id="detectStatusText" style="font-size:0.82rem;color:var(--muted)">
          <?= htmlspecialchars(__t('configurator.detected_on_server_prefix', [], 'Detected on server:')) ?> <strong id="detectedCountLabel">0</strong> <?= htmlspecialchars(__t('configurator.files_count_unit', [], 'files')) ?>
        </div>
      </div>

      <!-- Szybkie profile poziomów trudności -->
      <div style="background:#e8f4fd;border:1px solid #b6d4fe;padding:10px 14px;margin-bottom:14px;border-radius:0 !important;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
          <span style="font-weight:700;font-size:0.86rem;color:#084298"><?= htmlspecialchars(__t('configurator.quick_profile_label', [], 'Quick profile:')) ?></span>
          <button type="button" class="btn btn-sm btn-primary" id="btnPreset7Labs"><?= htmlspecialchars(__t('configurator.preset_quick_set', [], 'Quick set (2 q. each)')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnPresetLevel30"><?= htmlspecialchars(__t('configurator.preset_lvl_30', [], 'Level 3.0')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnPresetLevel40"><?= htmlspecialchars(__t('configurator.preset_lvl_40', [], 'Level 4.0')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnPresetLevel50"><?= htmlspecialchars(__t('configurator.preset_lvl_50', [], 'Level 5.0')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnPresetAll36"><?= htmlspecialchars(__t('configurator.preset_all_files', [], 'All detected files')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnPresetClearAll"><?= htmlspecialchars(__t('configurator.preset_clear_all', [], 'Clear selection (0)')) ?></button>
        </div>
        <div style="font-size:0.82rem;color:#084298">
          <?= htmlspecialchars(__t('configurator.quick_profile_hint', [], 'Quick question allocation for detected database files.')) ?>
        </div>
      </div>

      <!-- Filtry języka plików pytań -->
      <div style="background:#f0fdf4;border:1px solid #bbf7d0;padding:10px 14px;margin-bottom:14px;border-radius:0 !important;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
        <span style="font-weight:700;font-size:0.86rem;color:#166534"><?= htmlspecialchars(__t('configurator.language_filter_label', [], 'Language:')) ?></span>
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:var(--text)">
          <?= htmlspecialchars(__t('configurator.language_filter_closed', [], 'Multi/Single:')) ?>
          <select id="closedLanguageFilter" title="<?= htmlspecialchars(__t('configurator.language_filter_label', [], 'Language:')) ?>" style="padding:5px 8px;font-size:0.82rem;font-weight:600;border:1px solid var(--line-strong);background:#ffffff">
            <option value="all"><?= htmlspecialchars(__t('common.all', [], 'All')) ?></option>
          </select>
        </label>
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:var(--text)">
          <?= htmlspecialchars(__t('configurator.language_filter_open', [], 'Open:')) ?>
          <select id="openLanguageFilter" title="<?= htmlspecialchars(__t('configurator.language_filter_label', [], 'Language:')) ?>" style="padding:5px 8px;font-size:0.82rem;font-weight:600;border:1px solid var(--line-strong);background:#ffffff">
            <option value="all"><?= htmlspecialchars(__t('common.all', [], 'All')) ?></option>
          </select>
        </label>
      </div>

      <!-- Pasek narzędzi listy plików -->
      <div class="toolbar" id="closedFilesToolbar">
        <div class="toolbar-left" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <div class="filter-tabs">
            <button type="button" class="tab-btn active" data-filter="all" title="<?= htmlspecialchars(__t('configurator.tab_all_title', [], 'Show all question files in database')) ?>"><?= htmlspecialchars(__t('common.all', [], 'All')) ?> (<span id="countTabAll">0</span>)</button>
            <button type="button" class="tab-btn" data-filter="json" title="<?= htmlspecialchars(__t('configurator.tab_json_title', [], 'Filter only JSON files')) ?>"><?= htmlspecialchars(__t('configurator.tab_only_json', [], 'JSON only')) ?> (<span id="countTabJson">0</span>)</button>
            <button type="button" class="tab-btn" data-filter="txt" title="<?= htmlspecialchars(__t('configurator.tab_txt_title', [], 'Filter only TXT files')) ?>"><?= htmlspecialchars(__t('configurator.tab_only_txt', [], 'TXT only')) ?> (<span id="countTabTxt">0</span>)</button>
            <button type="button" class="tab-btn" data-filter="selected" title="<?= htmlspecialchars(__t('configurator.tab_selected_title', [], 'Show only files currently selected for the test')) ?>"><?= htmlspecialchars(__t('configurator.tab_selected', [], 'Selected')) ?> (<span id="countTabSelected">0</span>)</button>
          </div>
          <div style="position:relative;display:inline-flex;align-items:center">
            <input type="text" id="filterSearch" placeholder="<?= htmlspecialchars(__t('configurator.filter_placeholder')) ?>" style="width:200px;padding-right:26px">
            <button type="button" id="btnClearSearch" title="<?= htmlspecialchars(__t('configurator.clear_search_title', [], 'Clear search')) ?>" style="display:none;position:absolute;right:6px;background:none;border:none;cursor:pointer;color:var(--muted);font-weight:700;font-size:14px;line-height:1;padding:0">×</button>
          </div>
          <select id="closedSourceFilter" title="<?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>" style="padding:5px 8px;font-size:0.82rem;font-weight:600;border:1px solid var(--line-strong);background:#ffffff">
            <option value="all"><?= htmlspecialchars(__t('configurator.source_filter_all', [], 'All (L + E)')) ?></option>
            <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
            <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
          </select>
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:var(--text);cursor:pointer;user-select:none;padding:4px 8px;background:#ffffff;border:1px solid var(--line)">
            <input type="checkbox" id="chkClosedShowOnlyFilename" style="width:15px;height:15px;cursor:pointer;margin:0">
            <span><?= htmlspecialchars(__t('configurator.show_only_filename', [], 'Show only filename')) ?></span>
          </label>
        </div>

        <div class="toolbar-right">
          <button type="button" class="btn btn-ghost btn-sm" id="btnSelectAllJson"><?= htmlspecialchars(__t('configurator.select_all_json_btn', [], 'Select all JSON files (*.json)')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="btnSetBatchCount"><?= htmlspecialchars(__t('configurator.batch_set_label')) ?> <input type="number" id="batchCountInput" value="2" min="1" max="100" style="width:44px;margin:0 4px"> <?= htmlspecialchars(__t('quizz.questions_unit', [], 'questions')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="btnClearSelection" title="<?= htmlspecialchars(__t('configurator.deselect_all_btn')) ?>"><?= htmlspecialchars(__t('configurator.deselect_all_btn')) ?></button>
        </div>
      </div>

      <!-- Pasek statusu wyświetlanych plików -->
      <div id="filesTableStatus" style="font-size:0.84rem;padding:6px 12px;background:#f8fafc;border:1px solid var(--line);border-bottom:none;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <div>
          <?= __t('configurator.status_files_summary', ['visible' => '0', 'total' => '0', 'selected' => '0'], 'Showing: <strong id="lblVisibleCount" style="color:var(--text)">0</strong> of <strong id="lblTotalCount">0</strong> question files (<span id="lblSelectedCountInfo">0 selected for test</span>)') ?>
        </div>
        <div id="lblActiveFilterInfo" style="font-weight:600;color:var(--primary);font-size:0.82rem"></div>
      </div>

      <!-- Panel 2A: Pliki pytań zamkniętych ([files]) -->
      <div style="margin-top:12px;margin-bottom:8px;display:flex;align-items:center;justify-content:space-between">
        <h3 style="margin:0;font-size:0.98rem;color:var(--brand);font-weight:700">
          <?= htmlspecialchars(__t('configurator.sec_closed_files')) ?>
        </h3>
      </div>
      <div class="table-wrap" style="margin-bottom:24px">
        <table id="filesTable">
          <thead>
            <tr>
              <th style="width:40px;text-align:center">
                <input type="checkbox" id="selectAllCheckbox" title="<?= htmlspecialchars(__t('configurator.toggle_all_files_title', [], 'Select/deselect all visible files')) ?>">
              </th>
              <th style="width:48px;text-align:center"><?= htmlspecialchars(__t('common.number_sign', [], '#')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_filename')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_format')) ?></th>
              <th style="width:70px;text-align:center"><?= htmlspecialchars(__t('common.language', [], 'Language')) ?></th>
              <th style="width:68px;text-align:center"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?></th>
              <th style="width:58px;text-align:center"><?= htmlspecialchars(__t('configurator.col_type', [], 'Type')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_module')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_pool')) ?></th>
              <th style="width:160px"><?= htmlspecialchars(__t('configurator.col_draw')) ?></th>
              <th style="width:90px;text-align:center"><?= htmlspecialchars(__t('configurator.col_actions')) ?></th>
            </tr>
          </thead>
          <tbody id="filesTableBody">
            <tr>
              <td colspan="12" style="text-align:center;padding:24px;color:var(--muted)"><?= htmlspecialchars(__t('configurator.loading_files', [], 'Loading file list...')) ?></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Panel 2B: Pliki pytań otwartych ([open_files]) -->
      <div style="margin-top:20px;margin-bottom:8px;display:flex;align-items:center;justify-content:space-between">
        <h3 style="margin:0;font-size:0.98rem;color:#6b21a8;font-weight:700">
          <?= htmlspecialchars(__t('configurator.sec_open_files')) ?>
        </h3>
        <div style="font-size:0.82rem;color:var(--muted)">
          <?= htmlspecialchars(__t('configurator.open_files_desc', [], 'Descriptive questions with instructor answer key')) ?> (<span id="lblOpenFilesCount">0 <?= htmlspecialchars(__t('configurator.files_count_unit', [], 'files')) ?></span>)
        </div>
      </div>

      <!-- Pasek narzędzi listy plików otwartych (tylko JSON OPEN) -->
      <div class="toolbar" id="openFilesToolbar">
        <div class="toolbar-left" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <div class="filter-tabs">
            <button type="button" class="tab-btn active" data-filter="all" title="<?= htmlspecialchars(__t('configurator.tab_all_title', [], 'Show all question files in database')) ?>"><?= htmlspecialchars(__t('common.all', [], 'All')) ?> (<span id="countOpenTabAll">0</span>)</button>
            <button type="button" class="tab-btn" data-filter="selected" title="<?= htmlspecialchars(__t('configurator.tab_selected_title', [], 'Show only files currently selected for the test')) ?>"><?= htmlspecialchars(__t('configurator.tab_selected', [], 'Selected')) ?> (<span id="countOpenTabSelected">0</span>)</button>
          </div>
          <div style="position:relative;display:inline-flex;align-items:center">
            <input type="text" id="openFilterSearch" placeholder="<?= htmlspecialchars(__t('configurator.filter_placeholder')) ?>" style="width:200px;padding-right:26px">
            <button type="button" id="btnClearOpenSearch" title="<?= htmlspecialchars(__t('configurator.clear_search_title', [], 'Clear search')) ?>" style="display:none;position:absolute;right:6px;background:none;border:none;cursor:pointer;color:var(--muted);font-weight:700;font-size:14px;line-height:1;padding:0">×</button>
          </div>
          <select id="openSourceFilter" title="<?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>" style="padding:5px 8px;font-size:0.82rem;font-weight:600;border:1px solid var(--line-strong);background:#ffffff">
            <option value="all"><?= htmlspecialchars(__t('configurator.source_filter_all', [], 'All (L + E)')) ?></option>
            <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
            <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
          </select>
          <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:var(--text);cursor:pointer;user-select:none;padding:4px 8px;background:#ffffff;border:1px solid var(--line)">
            <input type="checkbox" id="chkOpenShowOnlyFilename" style="width:15px;height:15px;cursor:pointer;margin:0">
            <span><?= htmlspecialchars(__t('configurator.show_only_filename', [], 'Show only filename')) ?></span>
          </label>
        </div>

        <div class="toolbar-right">
          <button type="button" class="btn btn-ghost btn-sm" id="btnSetOpenBatchCount"><?= htmlspecialchars(__t('configurator.batch_set_label')) ?> <input type="number" id="openBatchCountInput" value="1" min="1" max="100" style="width:44px;margin:0 4px"> <?= htmlspecialchars(__t('quizz.questions_unit', [], 'questions')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="btnClearOpenSelection" title="<?= htmlspecialchars(__t('configurator.deselect_all_btn')) ?>"><?= htmlspecialchars(__t('configurator.deselect_all_btn')) ?></button>
        </div>
      </div>

      <!-- Pasek statusu wyświetlanych plików otwartych -->
      <div id="openFilesTableStatus" style="font-size:0.84rem;padding:6px 12px;background:#f8fafc;border:1px solid var(--line);border-bottom:none;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <div>
          <?= str_replace(
            ['lblVisibleCount', 'lblTotalCount', 'lblSelectedCountInfo'],
            ['lblOpenVisibleCount', 'lblOpenTotalCount', 'lblOpenSelectedCountInfo'],
            __t('configurator.status_files_summary', ['visible' => '0', 'total' => '0', 'selected' => '0'], 'Showing: <strong id="lblVisibleCount" style="color:var(--text)">0</strong> of <strong id="lblTotalCount">0</strong> question files (<span id="lblSelectedCountInfo">0 selected for test</span>)')
          ) ?>
        </div>
        <div id="lblOpenActiveFilterInfo" style="font-weight:600;color:var(--primary);font-size:0.82rem"></div>
      </div>

      <div class="table-wrap">
        <table id="openFilesTable">
          <thead>
            <tr>
              <th style="width:40px;text-align:center">
                <input type="checkbox" id="selectAllOpenCheckbox" title="<?= htmlspecialchars(__t('configurator.toggle_all_open_title', [], 'Select/deselect all open question files')) ?>">
              </th>
              <th style="width:48px;text-align:center"><?= htmlspecialchars(__t('common.number_sign', [], '#')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_filename')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_format')) ?></th>
              <th style="width:70px;text-align:center"><?= htmlspecialchars(__t('common.language', [], 'Language')) ?></th>
              <th style="width:68px;text-align:center"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_module')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_type', [], 'Type')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_pool')) ?></th>
              <th style="width:160px"><?= htmlspecialchars(__t('configurator.col_draw')) ?></th>
              <th style="width:90px;text-align:center"><?= htmlspecialchars(__t('configurator.col_actions')) ?></th>
            </tr>
          </thead>
          <tbody id="openFilesTableBody">
            <tr>
              <td colspan="11" style="text-align:center;padding:24px;color:var(--muted)"><?= htmlspecialchars(__t('configurator.loading_open_files', [], 'Loading open question files...')) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Sekcja 3: Skala ocen i progi punktowe -->
  <div class="card collapsible-card" id="cardSec3">
    <div class="card-title collapsible-title">
      <span><?= htmlspecialchars(__t('configurator.section_grades')) ?></span>
      <span class="collapse-icon">▼</span>
    </div>
    <div class="card-content">
      <p class="hint" style="margin-top:-6px;margin-bottom:14px"><?= htmlspecialchars(__t('configurator.grades_hint', [], 'Threshold value can be specified as a percentage (e.g. 50%) or as score points (e.g. 42). Grade 3.0 represents the passing threshold.')) ?></p>

      <div style="overflow-x:auto">
        <table class="grades-table" style="max-width:680px">
          <thead>
            <tr>
              <th><?= htmlspecialchars(__t('configurator.col_grade', [], 'Grade')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_grade_name', [], 'Grade designation')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_conf_threshold', [], 'Threshold in quizz.conf')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_calc_pts', [], 'Calculated threshold (points)')) ?></th>
              <th><?= htmlspecialchars(__t('configurator.col_calc_pct', [], 'Calculated threshold (%)')) ?></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>2.0</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_20_name', [], 'fail (unsatisfactory)')) ?></td>
              <td><input type="text" id="grade_20" value="0"></td>
              <td id="calc_20">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_20">0%</td>
            </tr>
            <tr>
              <td><strong>3.0</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_30_name', [], 'satisfactory (passing)')) ?></td>
              <td><input type="text" id="grade_30" value="50%"></td>
              <td id="calc_30">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_30">50%</td>
            </tr>
            <tr>
              <td><strong>3.5</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_35_name', [], 'satisfactory plus')) ?></td>
              <td><input type="text" id="grade_35" value="60%"></td>
              <td id="calc_35">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_35">60%</td>
            </tr>
            <tr>
              <td><strong>4.0</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_40_name', [], 'good')) ?></td>
              <td><input type="text" id="grade_40" value="70%"></td>
              <td id="calc_40">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_40">70%</td>
            </tr>
            <tr>
              <td><strong>4.5</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_45_name', [], 'good plus')) ?></td>
              <td><input type="text" id="grade_45" value="80%"></td>
              <td id="calc_45">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_45">80%</td>
            </tr>
            <tr>
              <td><strong>5.0</strong></td>
              <td><?= htmlspecialchars(__t('configurator.grade_50_name', [], 'very good')) ?></td>
              <td><input type="text" id="grade_50" value="90%"></td>
              <td id="calc_50">0.00 <?= htmlspecialchars(__t('quizz.points_unit', [], 'pts')) ?></td>
              <td id="pct_50">90%</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Sekcja 4: Wybór danych zapisywanych do statystyk ([stats_logging]) -->
  <div class="card collapsible-card" id="cardSec4StatsLogging">
    <div class="card-title collapsible-title">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span><?= htmlspecialchars(__t('configurator.section_stats_logging')) ?></span>
        <span style="font-size:0.75rem;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;padding:2px 8px;font-weight:700"><?= htmlspecialchars(__t('configurator.all_enabled_default', [], 'All enabled [default]')) ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:10px">
        <div style="display:flex;gap:6px" onclick="event.stopPropagation()">
          <button type="button" class="btn btn-sm btn-ghost" id="btnStatsSelectAll"><?= htmlspecialchars(__t('common.select_all', [], 'Select all')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnStatsDeselectAll"><?= htmlspecialchars(__t('common.deselect_all', [], 'Deselect all')) ?></button>
        </div>
        <span class="collapse-icon">▼</span>
      </div>
    </div>
    <div class="card-content">
      <p style="margin:0 0 14px 0;font-size:0.88rem;color:var(--muted)">
        <?= __t('configurator.stats_logging_desc', [], 'Select elements to record in the statistics database (<code>*.stat</code>) and student attempt reports. By default, all options are enabled in a new quiz.') ?>
      </p>

      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(310px, 1fr));gap:12px">
        <!-- 1. Imię i nazwisko studenta -->
        <label class="checkbox-card is-checked" for="log_save_student_name">
          <input type="checkbox" id="log_save_student_name" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_student_name_title', [], 'Student full name')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_student_name_hint', [], 'Saves student\'s full personal data (<code>save_student_name = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 2. Numer albumu / indeksu -->
        <label class="checkbox-card is-checked" for="log_save_student_id">
          <input type="checkbox" id="log_save_student_id" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_student_id_title', [], 'Student ID number')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_student_id_hint', [], 'Saves student ID for verification and printing (<code>save_student_id = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 3. Grupa / zespół studencki -->
        <label class="checkbox-card is-checked" for="log_save_student_group">
          <input type="checkbox" id="log_save_student_group" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_student_group_title', [], 'Student group / cohort')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_student_group_hint', [], 'Enables aggregation and comparison of results per group (<code>save_student_group = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 4. Adres IP studenta -->
        <label class="checkbox-card is-checked" for="log_save_ip">
          <input type="checkbox" id="log_save_ip" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_ip_title', [], 'Student IP address')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_ip_hint', [], 'Records IP address and attempt count from specific workstation (<code>save_ip = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 5. Znaczniki czasu -->
        <label class="checkbox-card is-checked" for="log_save_timestamps">
          <input type="checkbox" id="log_save_timestamps" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_timestamps_title', [], 'Timestamps (start / finish)')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_timestamps_hint', [], 'Records exact start and completion date and time (<code>save_timestamps = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 6. Czas trwania testu -->
        <label class="checkbox-card is-checked" for="log_save_duration">
          <input type="checkbox" id="log_save_duration" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_duration_title', [], 'Duration and completion pace')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_duration_hint', [], 'Saves total test duration and average time per question (<code>save_duration = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 7. Punkty i procenty -->
        <label class="checkbox-card is-checked" for="log_save_points">
          <input type="checkbox" id="log_save_points" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_points_title', [], 'Score obtained and maximum points')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_points_hint', [], 'Saves total score points and percentage result (<code>save_points = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 8. Ocena końcowa -->
        <label class="checkbox-card is-checked" for="log_save_grade">
          <input type="checkbox" id="log_save_grade" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_grade_title', [], 'Final grade and passing status')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_grade_hint', [], 'Saves calculated grade (2.0–5.0) and pass/fail status (<code>save_grade = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 9. Bilans odpowiedzi -->
        <label class="checkbox-card is-checked" for="log_save_answers_breakdown">
          <input type="checkbox" id="log_save_answers_breakdown" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_answers_breakdown_title', [], 'Answers breakdown (correct / incorrect / skipped)')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_answers_breakdown_hint', [], 'Counts exact number of correct, incorrect, and skipped responses (<code>save_answers_breakdown = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 10. Statystyki modułów -->
        <label class="checkbox-card is-checked" for="log_save_modules_stats">
          <input type="checkbox" id="log_save_modules_stats" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_modules_stats_title', [], 'Question accuracy by modules / files')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_modules_stats_hint', [], 'Records score summaries broken down by individual labs / modules (<code>save_modules_stats = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 11. Pełna treść pytań i opcji -->
        <label class="checkbox-card is-checked" for="log_save_detailed_questions">
          <input type="checkbox" id="log_save_detailed_questions" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_detailed_questions_title', [], 'Full text of test questions')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_detailed_questions_hint', [], 'Saves content of drawn questions for detailed review (<code>save_detailed_questions = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 12. Udzielone odpowiedzi studenta -->
        <label class="checkbox-card is-checked" for="log_save_student_answers">
          <input type="checkbox" id="log_save_student_answers" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_student_answers_title', [], 'Student submitted answers')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_student_answers_hint', [], 'Saves selected answer choices for each question (<code>save_student_answers = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 13. Klucz poprawnych odpowiedzi -->
        <label class="checkbox-card is-checked" for="log_save_correct_answers_key">
          <input type="checkbox" id="log_save_correct_answers_key" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_correct_answers_key_title', [], 'Answer key (correct options)')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_correct_answers_key_hint', [], 'Records designations of correct answer options (<code>save_correct_answers_key = yes</code>).') ?></div>
          </div>
        </label>

        <!-- 14. Generowanie pliku attempt_*.json -->
        <label class="checkbox-card is-checked" for="log_generate_attempt_json">
          <input type="checkbox" id="log_generate_attempt_json" checked>
          <div>
            <div class="checkbox-card-title"><?= htmlspecialchars(__t('configurator.log_generate_attempt_json_title', [], 'Individual attempt file (attempt_*.json)')) ?></div>
            <div class="checkbox-card-hint"><?= __t('configurator.log_generate_attempt_json_hint', [], 'Generates file enabling student exam printout to PDF (<code>generate_attempt_json = yes</code>).') ?></div>
          </div>
        </label>
      </div>
    </div>
  </div>

  <!-- Sekcja 5: Generowanie pliku i zapis -->
  <div class="card collapsible-card" id="cardSec5">
    <div class="card-title collapsible-title">
      <div>
        <span><?= __t('configurator.sec5_preview_title', ['file' => '<code id="lblSec4ConfName" style="color:#0284c7;font-size:1.02rem;background:#f0f9ff;padding:2px 6px;border:1px solid #bae6fd">quizz.conf</code>'], '5. Preview of generated file <code id="lblSec4ConfName" style="color:#0284c7;font-size:1.02rem;background:#f0f9ff;padding:2px 6px;border:1px solid #bae6fd">quizz.conf</code> and save') ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:10px">
        <div style="display:flex;gap:8px;flex-wrap:wrap" onclick="event.stopPropagation()">
          <button type="button" class="btn btn-sm btn-ghost" id="btnCopyConf"><?= htmlspecialchars(__t('common.copy_to_clipboard', [], 'Copy to clipboard')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnDownloadConf"><?= htmlspecialchars(__t('configurator.download_conf_btn', [], 'Download .conf file')) ?></button>
          <button type="button" class="btn btn-sm btn-ghost" id="btnSaveConfigOnly"><?= htmlspecialchars(__t('configurator.save_conf_only')) ?></button>
          <button type="button" class="btn btn-sm btn-success" id="btnSaveServerConf">
            <?= __t('configurator.save_server_active_btn', ['file' => '<strong id="lblBtnSaveServerConfName">quizz.conf</strong>'], 'Save configuration on server (to active file: <strong id="lblBtnSaveServerConfName">quizz.conf</strong>)') ?>
          </button>
        </div>
        <span class="collapse-icon">▼</span>
      </div>
    </div>
    <div class="card-content">
      <div style="margin: 0 0 12px 0;">
        <label style="font-size:0.86rem;font-weight:600;display:inline-flex;align-items:center;gap:8px;cursor:pointer">
          <input type="checkbox" id="cfgOmitFilesSection"> <?= htmlspecialchars(__t('configurator.omit_files_label', [], 'Save parameter configuration only (empty [files] section - quiz will select questions from modules or default pool)')) ?>
        </label>
      </div>

      <pre class="preview-pre" id="confPreview"><?= htmlspecialchars(__t('configurator.generating_preview', [], 'Generating preview...')) ?></pre>

      <div style="margin-top:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div style="display:flex;align-items:center;gap:10px">
          <label for="fileUploadInput" class="btn btn-ghost btn-sm" style="cursor:pointer"><?= htmlspecialchars(__t('configurator.load_existing_conf_disk', [], 'Load existing quizz.conf from disk')) ?></label>
          <input type="file" id="fileUploadInput" accept=".conf,.ini,.txt" style="display:none">
          <span class="hint" id="fileUploadName"></span>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <a href="../quizz.php" class="btn btn-dark"><?= htmlspecialchars(__t('configurator.run_quiz_with_conf', [], 'Run quiz with this configuration (quizz.php)')) ?></a>
          <a href="../quizz.php" target="_blank" class="btn btn-ghost"><?= htmlspecialchars(__t('nav.quiz_new_tab')) ?></a>
        </div>
      </div>
    </div>
  </div>

  <!-- Sekcja 6: Reset statystyk aktywnego quizu -->
  <div class="card collapsible-card" id="cardSec6" style="border-left: 4px solid var(--danger);">
    <div class="card-title collapsible-title" style="color:var(--danger)">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;flex:1">
        <span><?= htmlspecialchars(__t('configurator.sec6_reset_title', [], '6. Reset statistics of active quiz')) ?></span>
        <button type="button" class="btn btn-sm btn-danger" id="btnResetActiveQuizStats" style="font-weight:700;border-radius:0 !important" title="<?= htmlspecialchars(__t('configurator.btn_reset_stats_title')) ?>" onclick="event.stopPropagation()">
          <?= htmlspecialchars(__t('configurator.reset_stats')) ?> (<span id="lblResetActiveConfName">quizz.conf</span>)
        </button>
      </div>
      <span class="collapse-icon" style="margin-left:10px">▼</span>
    </div>
    <div class="card-content">
      <p style="margin: 0 0 12px 0; font-size: 0.9rem; color: var(--text);">
        <?= __t('configurator.reset_stats_desc', ['file' => '<span id="lblResetActiveStatName">quizz.stat</span>'], 'This operation resets only the JSON statistics file (<span id="lblResetActiveStatName">quizz.stat</span>) for the active quiz. The question database in questions/ and quiz configuration remain completely untouched.') ?>
      </p>
      <div style="font-size: 0.82rem; color: var(--muted); background: #fef2f2; border: 1px solid #fecaca; padding: 10px 14px;">
        <strong><?= htmlspecialchars(__t('common.notice', [], 'Notice:')) ?></strong> <?= htmlspecialchars(__t('configurator.reset_stats_info', [], 'After clearing statistics, students will be able to retake the active quiz with a fresh attempt counter.')) ?>
      </div>
    </div>
  </div>
</main>

<!-- Modal podglądu pytań -->
<div class="modal" id="previewModal" role="dialog" aria-modal="true" hidden>
  <div class="modal-panel" style="max-width:850px">
    <div class="modal-header">
      <h3 id="modalFileTitle"><?= htmlspecialchars(__t('configurator.modal_preview_title', [], 'Question database file preview and editor')) ?></h3>
      <button type="button" class="btn btn-sm btn-ghost" id="closeModalBtn">X</button>
    </div>

    <!-- Panel edycji metadanych pliku pytań JSON -->
    <div id="modalMetaPanel" style="background:#f8fafc;border-bottom:1px solid var(--line);padding:14px 20px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;flex-wrap:wrap;gap:8px">
        <div style="font-size:0.88rem;font-weight:700;color:var(--brand)">
          <?= htmlspecialchars(__t('configurator.meta_panel_title', [], 'Question file metadata (database editing):')) ?>
        </div>
        <div style="font-size:0.76rem;color:var(--muted)">
          <?= __t('configurator.meta_version_hint', [], 'Question database version automatically increments by +0.0.1 on each save.') ?>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(170px, 1fr));gap:10px;margin-bottom:10px">
        <div>
          <label for="metaShortName" style="font-size:0.75rem;font-weight:700;color:var(--muted);display:block;margin-bottom:3px"><?= htmlspecialchars(__t('configurator.meta_short_label', [], 'Short code / tag:')) ?></label>
          <input type="text" id="metaShortName" placeholder="<?= htmlspecialchars(__t('configurator.meta_short_name_placeholder', [], 'e.g. LAB2, POLICY')) ?>" style="font-size:0.82rem;padding:5px 8px;font-weight:700">
        </div>
        <div>
          <label for="metaFullName" style="font-size:0.75rem;font-weight:700;color:var(--muted);display:block;margin-bottom:3px"><?= htmlspecialchars(__t('configurator.meta_full_label', [], 'Full name / topic:')) ?></label>
          <input type="text" id="metaFullName" placeholder="<?= htmlspecialchars(__t('configurator.meta_full_name_placeholder', [], 'e.g. Laboratory 2 - Fundamentals...')) ?>" style="font-size:0.82rem;padding:5px 8px">
        </div>
        <div>
          <label for="metaVersion" style="font-size:0.75rem;font-weight:700;color:var(--muted);display:block;margin-bottom:3px"><?= htmlspecialchars(__t('configurator.meta_ver_label', [], 'Question version:')) ?></label>
          <input type="text" id="metaVersion" placeholder="1.0.0" style="font-size:0.82rem;padding:5px 8px;font-weight:700">
        </div>
        <div>
          <label for="metaDate" style="font-size:0.75rem;font-weight:700;color:var(--muted);display:block;margin-bottom:3px"><?= htmlspecialchars(__t('configurator.meta_date_label', [], 'Database date:')) ?></label>
          <input type="date" id="metaDate" style="font-size:0.82rem;padding:5px 8px">
        </div>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <div id="metaSaveNotice" style="font-size:0.8rem;color:#16a34a;font-weight:600"></div>
        <button type="button" class="btn btn-sm btn-success" id="btnSaveQuestionMeta" style="font-weight:700">
          💾 <?= htmlspecialchars(__t('configurator.meta_save_btn', [], 'Save changes to file (bump version by 0.0.1)')) ?>
        </button>
      </div>
    </div>

    <div class="modal-body" id="modalFileContent">
      <?= htmlspecialchars(__t('common.loading', [], 'Loading...')) ?>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-primary btn-sm" id="closeModalFooterBtn"><?= htmlspecialchars(__t('common.close', [], 'Close')) ?></button>
    </div>
  </div>
</div>

<!-- Modal tworzenia nowego pustego quizu -->
<div class="modal" id="newQuizModal" role="dialog" aria-modal="true" hidden>
  <div class="modal-panel" style="max-width:580px;border-top:4px solid #6366f1">
    <div class="modal-header">
      <h3 style="display:flex;align-items:center;gap:8px;color:#312e81;margin:0">
        <span><?= htmlspecialchars(__t('configurator.new_quiz_modal_title')) ?></span>
      </h3>
      <button type="button" class="btn btn-sm btn-ghost" id="closeNewQuizModalBtn" title="<?= htmlspecialchars(__t('common.close', [], 'Close')) ?>">X</button>
    </div>
    <div style="padding:18px 20px">
      <p style="font-size:0.88rem;color:#475569;margin-top:0;margin-bottom:14px;line-height:1.45">
        <?= htmlspecialchars(__t('configurator.new_quiz_modal_desc', [], 'This form creates a new empty quiz configuration profile (with no questions assigned). Once created, you can select questions from the table below and configure test options.')) ?>
      </p>

      <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:16px">
        <div>
          <label for="newQuizSubject" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
            <?= htmlspecialchars(__t('configurator.new_quiz_subject_label')) ?>
          </label>
          <input type="text" id="newQuizSubject" placeholder="<?= htmlspecialchars(__t('configurator.new_quiz_subject_placeholder', [], 'e.g. New Quiz, Cryptology - Test')) ?>" value="<?= htmlspecialchars(__t('configurator.new_quiz_default_title', [], 'New Quiz')) ?>" style="width:100%;font-size:0.88rem;padding:7px 10px;font-weight:600;box-sizing:border-box">
        </div>

        <div>
          <label for="newQuizFilename" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
            <?= htmlspecialchars(__t('configurator.new_quiz_filename_label')) ?>
          </label>
          <input type="text" id="newQuizFilename" placeholder="quizz_new.conf" value="quizz_new.conf" style="width:100%;font-size:0.88rem;padding:7px 10px;font-family:monospace;font-weight:600;box-sizing:border-box">
          <small style="font-size:0.75rem;color:var(--muted);display:block;margin-top:3px"><?= __t('configurator.new_quiz_save_path_hint', [], 'File will be saved in the config_files/ directory on the server.') ?></small>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div>
            <label for="newQuizTime" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('configurator.time_minutes_label')) ?>
            </label>
            <input type="number" id="newQuizTime" min="1" max="300" value="30" style="width:100%;font-size:0.88rem;padding:6px 8px;box-sizing:border-box">
          </div>
          <div>
            <label for="newQuizPoints" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('configurator.points_per_q_label')) ?>
            </label>
            <input type="number" id="newQuizPoints" min="0.5" max="100" step="0.5" value="1" style="width:100%;font-size:0.88rem;padding:6px 8px;box-sizing:border-box">
          </div>
        </div>

        <div style="background:#f1f5f9;border:1px solid #cbd5e1;padding:10px 12px;margin-top:4px;display:flex;flex-direction:column;gap:8px">
          <label style="display:flex;align-items:center;gap:8px;font-size:0.85rem;font-weight:600;cursor:pointer;margin:0">
            <input type="checkbox" id="chkNewQuizSetActive" checked style="width:16px;height:16px">
            <span><?= htmlspecialchars(__t('configurator.new_quiz_set_active_label', [], 'Set as active quiz for students immediately after creation')) ?></span>
          </label>
          <label style="display:flex;align-items:center;gap:8px;font-size:0.85rem;font-weight:600;cursor:pointer;margin:0">
            <input type="checkbox" id="chkNewQuizOverwrite" style="width:16px;height:16px">
            <span><?= htmlspecialchars(__t('configurator.overwrite_without_prompt')) ?></span>
          </label>
        </div>
      </div>
    </div>
    <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:12px 20px;border-top:1px solid var(--line)">
      <button type="button" class="btn btn-ghost" id="btnCancelNewQuizModal"><?= htmlspecialchars(__t('common.cancel', [], 'Cancel')) ?></button>
      <button type="button" class="btn btn-primary" id="btnConfirmNewQuizModal" style="background:#6366f1;border-color:#4f46e5;font-weight:700">
        <?= htmlspecialchars(__t('configurator.create_quiz_btn')) ?>
      </button>
    </div>
  </div>
</div>

<!-- Modal zarządzania kontem administratora panelu -->
<div class="modal" id="userAccountModal" role="dialog" aria-modal="true" aria-labelledby="userAccountModalTitle" hidden>
  <div class="modal-panel" style="max-width:560px;border-top:4px solid #0f766e">
    <div class="modal-header">
      <h3 id="userAccountModalTitle" style="display:flex;align-items:center;gap:8px;color:#115e59;margin:0">
        <span><?= htmlspecialchars(__t('user.modal_title', [], 'Administrator account')) ?></span>
      </h3>
      <button type="button" class="btn btn-sm btn-ghost" id="closeUserAccountModalBtn" title="<?= htmlspecialchars(__t('common.close', [], 'Close')) ?>">X</button>
    </div>
    <form id="userAccountForm" autocomplete="off" novalidate>
      <div style="padding:18px 20px">
        <p style="font-size:0.88rem;color:#475569;margin-top:0;margin-bottom:14px;line-height:1.45">
          <?= htmlspecialchars(__t('user.modal_desc', [], 'Change the single administrator sign-in name and password. The current password is required for every change.')) ?>
        </p>

        <div style="background:#f0fdfa;border:1px solid #99f6e4;padding:9px 12px;margin-bottom:14px;font-size:0.85rem;color:#115e59">
          <strong><?= htmlspecialchars(__t('user.current_user', [], 'Signed in as')) ?>:</strong>
          <span id="userCurrentName"><?= htmlspecialchars(quiz_admin_credentials()['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        </div>

        <div style="display:flex;flex-direction:column;gap:12px">
          <div>
            <label for="userAccountUsername" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('user.username_label', [], 'User name')) ?>
            </label>
            <input type="text" id="userAccountUsername" name="username" autocomplete="username" required maxlength="64" minlength="3" spellcheck="false" style="width:100%;font-size:0.9rem;padding:8px 10px;font-weight:600;box-sizing:border-box">
            <small style="font-size:0.75rem;color:var(--muted);display:block;margin-top:3px"><?= htmlspecialchars(__t('user.username_hint', [], '3-64 characters: letters, digits, dots, hyphens or underscores.')) ?></small>
          </div>

          <div>
            <label for="userAccountCurrentPassword" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('user.current_password_label', [], 'Current password')) ?>
            </label>
            <input type="password" id="userAccountCurrentPassword" name="currentPassword" autocomplete="current-password" required style="width:100%;font-size:0.9rem;padding:8px 10px;box-sizing:border-box">
          </div>

          <div>
            <label for="userAccountNewPassword" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('user.new_password_label', [], 'New password')) ?>
            </label>
            <input type="password" id="userAccountNewPassword" name="newPassword" autocomplete="new-password" maxlength="200" style="width:100%;font-size:0.9rem;padding:8px 10px;box-sizing:border-box">
            <small style="font-size:0.75rem;color:var(--muted);display:block;margin-top:3px"><?= htmlspecialchars(__t('user.new_password_hint', [], 'At least 12 characters. Leave blank to keep the current password.')) ?></small>
          </div>

          <div>
            <label for="userAccountConfirmPassword" style="font-size:0.8rem;font-weight:700;color:var(--text);display:block;margin-bottom:4px">
              <?= htmlspecialchars(__t('user.confirm_password_label', [], 'Confirm new password')) ?>
            </label>
            <input type="password" id="userAccountConfirmPassword" name="confirmPassword" autocomplete="new-password" maxlength="200" style="width:100%;font-size:0.9rem;padding:8px 10px;box-sizing:border-box">
          </div>
        </div>

        <div id="userAccountNotice" role="status" aria-live="polite" style="display:none;margin-top:14px;padding:9px 12px;font-size:0.85rem;border:1px solid transparent"></div>
      </div>
      <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:12px 20px;border-top:1px solid var(--line)">
        <button type="button" class="btn btn-ghost" id="btnCancelUserAccount"><?= htmlspecialchars(__t('common.cancel', [], 'Cancel')) ?></button>
        <button type="submit" class="btn btn-primary" id="btnSaveUserAccount" style="background:#0f766e;border-color:#115e59;font-weight:700">
          <?= htmlspecialchars(__t('user.save_btn', [], 'Save changes')) ?>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal kontroli brakujących plików pytań przy odczycie konfiguracji -->
<div class="modal" id="missingFilesModal" role="dialog" aria-modal="true" hidden>
  <div class="modal-panel" style="max-width:650px;border-top:4px solid #f59e0b">
    <div class="modal-header">
      <h3 style="display:flex;align-items:center;gap:8px;color:#b45309">
        <?= htmlspecialchars(__t('configurator.missing_modal_title', [], 'Question bank check: Missing files detected')) ?>
      </h3>
      <button type="button" class="btn btn-sm btn-ghost" id="closeMissingModalBtn">X</button>
    </div>
    <div style="padding:16px 20px">
      <div id="missingModalSummary" style="font-size:0.92rem;margin-bottom:12px;line-height:1.5">
      </div>
      <div style="max-height:220px;overflow-y:auto;background:#fff1f2;border:1px solid #fecdd3;padding:10px 14px;margin-bottom:14px">
        <div style="font-weight:700;font-size:0.82rem;color:#9f1239;margin-bottom:6px"><?= htmlspecialchars(__t('configurator.missing_files_list_title', [], 'List of missing files on server:')) ?></div>
        <ul id="missingFilesList" style="margin:0;padding-left:18px;color:#be123c;font-family:monospace;font-size:0.84rem">
        </ul>
      </div>
      <div style="font-size:0.82rem;color:var(--muted);background:#f8fafc;border:1px solid var(--line);padding:8px 12px">
        <strong><?= htmlspecialchars(__t('common.tip', [], 'Tip:')) ?></strong> <?= __t('configurator.missing_modal_tip', [], 'Questions from missing files cannot be drawn in the quiz until they are uploaded to the questions/ folder on the server.') ?>
      </div>
    </div>
    <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:12px 20px;border-top:1px solid var(--line)">
      <button type="button" class="btn btn-ghost" id="btnCancelMissingModal"><?= htmlspecialchars(__t('common.cancel', [], 'Cancel')) ?></button>
      <button type="button" class="btn btn-primary" id="btnProceedMissingModal"><?= htmlspecialchars(__t('configurator.missing_modal_proceed', [], 'I understand, load available files')) ?></button>
    </div>
  </div>
</div>

<footer class="footer">
  <div class="wrap">
    (c) <a href="https://github.com/IgorBrzezek" target="_blank" rel="noopener noreferrer">Igor Brzeżek</a> - <a href="https://netstudio.net.pl/" target="_blank" rel="noopener noreferrer">NETStudio Sp. z o.o.</a> | <?= htmlspecialchars(__t('common.quizz_configurator', [], 'Quiz Configurator')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?>
  </div>
</footer>

<script>
(() => {
  'use strict';

  const state = {
    files: [],
    selectedCounts: {},
    selectedOpenCounts: {},
    activeFilter: 'all',
    searchQuery: '',
    closedSourceFilter: 'all',
    closedLanguageFilter: 'all',
    closedShowOnlyFilename: false,
    activeOpenFilter: 'all',
    openSearchQuery: '',
    openSourceFilter: 'all',
    openLanguageFilter: 'all',
    openShowOnlyFilename: false,
    configLoaded: null,
    isDirty: false,
    availableConfigs: [],
    activeConfigName: 'quizz.conf',
    configVersion: window.__APP_VERSION__,
    currentLoadedFilename: 'quizz.conf',
    serverImages: [],
    pendingMissingModalAction: null
  };

  const DEFAULT_JSON_FILES = [];

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    function normalizeLevelValue(raw, fallback = '3.0') {
    if (raw === null || raw === undefined || raw === '') return fallback;
    const s = String(raw).trim().replace(',', '.');
    const num = Number(s);
    if (!Number.isFinite(num) || num < 0) return fallback;
    return num.toFixed(1);
  }

  function normalizeSourceValue(raw, fallback = 'exercises') {
    if (raw === null || raw === undefined || raw === '') return fallback;
    const s = String(raw).trim().toLowerCase();
    if (['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'].includes(s)) return 'lectures';
    if (['e', 'exercise', 'exercises', 'zadanie', 'zadania'].includes(s)) return 'exercises';
    return fallback;
  }

  function renderSourceBadgeHtml(rawSource) {
    const src = normalizeSourceValue(rawSource, 'exercises');
    if (src === 'lectures') {
      const lbl = I18n.t('configurator.source_lectures', null, 'L - LECTURES');
      return `<span class="badge" title="${escapeHtml(lbl)}" style="display:inline-block;min-width:24px;text-align:center;background:#fef3c7;color:#92400e;border:1px solid #fde68a;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">L</span>`;
    }
    const lbl = I18n.t('configurator.source_exercises', null, 'E - EXERCISES');
    return `<span class="badge" title="${escapeHtml(lbl)}" style="display:inline-block;min-width:24px;text-align:center;background:#dcfce7;color:#166534;border:1px solid #bbf7d0;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">E</span>`;
  }

  function renderQuestionTypeBadgeHtml(file) {
    const rawType = (file && (file.type || file.category)) ? String(file.type || file.category).trim().toLowerCase() : '';
    const hasMulti = Boolean(file && file.has_multi);
    const hasSingle = Boolean(file && file.has_single);
    const name = (file && file.name) ? String(file.name) : '';

    let mode = '';
    if (rawType === 'multi' || (hasMulti && !hasSingle)) {
      mode = 'multi';
    } else if (rawType === 'single' || (hasSingle && !hasMulti)) {
      mode = 'single';
    } else if (rawType === 'mixed' || (hasMulti && hasSingle)) {
      mode = 'mixed';
    } else if (/_multi(?:[._-]|$)/i.test(name)) {
      mode = 'multi';
    } else if (/_single(?:[._-]|$)/i.test(name)) {
      mode = 'single';
    }

    if (mode === 'multi') {
      const lbl = I18n.t('stats.badge_multi_title', null, 'Multiple choice question');
      return `<span class="badge" title="${escapeHtml(lbl)}" style="display:inline-block;min-width:24px;text-align:center;background:#ede9fe;color:#5b21b6;border:1px solid #ddd6fe;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">M</span>`;
    }
    if (mode === 'single') {
      const lbl = I18n.t('stats.badge_single_title', null, 'Single choice question');
      return `<span class="badge" title="${escapeHtml(lbl)}" style="display:inline-block;min-width:24px;text-align:center;background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">S</span>`;
    }
    if (mode === 'mixed') {
      const lbl = I18n.t('configurator.badge_mixed_title', null, 'Mixed (Multi / Single)');
      return `<span class="badge" title="${escapeHtml(lbl)}" style="display:inline-block;min-width:28px;text-align:center;background:#ffedd5;color:#9a3412;border:1px solid #fed7aa;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">M/S</span>`;
    }
    return `<span class="badge" title="${escapeHtml(I18n.t('common.unknown', null, 'Unknown'))}" style="display:inline-block;min-width:24px;text-align:center;background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;font-weight:700;padding:2px 6px;border-radius:0 !important;white-space:nowrap">-</span>`;
  }

  function renderLanguageBadgeHtml(file) {
    const name = (file && file.name) ? String(file.name) : '';
    const raw = (file && (file.language || file.lang)) ? String(file.language || file.lang).trim().toLowerCase() : '';
    let lang = 'MULTI';
    if (['pl', 'pol', 'polski', 'polish'].includes(raw)) lang = 'PL';
    else if (['en', 'eng', 'english', 'angielski'].includes(raw)) lang = 'EN';
    else if (!raw) lang = /_EN(?:[._-]|$)/i.test(name) ? 'EN' : 'PL';
    const title = I18n.t('editor.meta_language_label', null, 'Language') + ': ' + lang;
    return `<span class="badge" title="${escapeHtml(title)}" style="display:inline-block;background:#e2e8f0;color:#334155;border:1px solid #cbd5e1;font-weight:700;padding:2px 5px;border-radius:0 !important;font-size:0.7rem;margin-right:4px;white-space:nowrap">${escapeHtml(lang)}</span>`;
  }

  // Language of the question file, taken directly from the JSON "language" field.
  // Missing field or malformed value renders as U (Unknown).
  function questionFileLanguage(file) {
    const raw = (file && (file.language || file.lang)) ? String(file.language || file.lang).trim().toUpperCase() : '';
    if (!/^[A-Z]{2,5}$/.test(raw)) return 'Unknown';
    return raw;
  }

  function renderLanguageColumnHtml(file) {
    const lang = questionFileLanguage(file);
    if (lang === 'Unknown') {
      const title = I18n.t('common.unknown', null, 'Unknown');
      return `<span class="badge" title="${escapeHtml(title)}" style="display:inline-block;min-width:26px;text-align:center;background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;font-weight:700;padding:2px 6px;border-radius:0 !important">U</span>`;
    }
    const title = I18n.t('common.language', null, 'Language') + ': ' + lang;
    return `<span class="badge" title="${escapeHtml(title)}" style="display:inline-block;min-width:26px;text-align:center;background:#e2e8f0;color:#334155;border:1px solid #cbd5e1;font-weight:700;padding:2px 6px;border-radius:0 !important">${escapeHtml(lang)}</span>`;
  }

  function isOpenQuestionFile(f) {
    if (!f) return false;
    const fmt = (f.format || '').toLowerCase();
    const name = (f.name || '').toLowerCase();
    if (fmt && fmt !== 'json') return false;
    if (!fmt && name && !name.endsWith('.json')) return false;
    if (typeof f.is_open === 'boolean') return f.is_open;
    return f.typ === 'open' || f.type === 'open' || name.includes('_open');
  }

  function markConfDirty() {
    state.isDirty = true;
    const tag = $('#confDirtyTop');
    if (tag) {
      tag.className = 'topbar-dirty-badge is-dirty';
      tag.style.setProperty('display', 'inline-flex', 'important');
      tag.style.setProperty('background', '#dc2626', 'important');
      tag.style.setProperty('color', '#ffffff', 'important');
      tag.style.setProperty('border', '1px solid #b91c1c', 'important');
      tag.textContent = I18n.t('common.unsaved_changes', null, 'Unsaved changes');
    }
    const btn = $('#btnSaveServerConfTop');
    if (btn) {
      btn.classList.add('is-dirty');
      btn.classList.remove('is-saved');
      btn.style.setProperty('background', '#dc2626', 'important');
      btn.style.setProperty('border-color', '#b91c1c', 'important');
      btn.style.setProperty('color', '#ffffff', 'important');
      btn.style.setProperty('box-shadow', '0 0 0 3px rgba(220, 38, 38, 0.45)', 'important');
      btn.textContent = I18n.t('configurator.save_active_conf', null, 'Save active configuration');
    }
    const totalQ = (Object.values(state.selectedCounts || {}).reduce((sum, v) => sum + (parseInt(v, 10) || 0), 0)) +
                   (Object.values(state.selectedOpenCounts || {}).reduce((sum, v) => sum + (parseInt(v, 10) || 0), 0));
    const selectedF = (Object.values(state.selectedCounts || {}).filter((v) => (parseInt(v, 10) || 0) > 0).length) +
                      (Object.values(state.selectedOpenCounts || {}).filter((v) => (parseInt(v, 10) || 0) > 0).length);
    if (typeof updateCurrentConfigInDropdown === 'function') {
      updateCurrentConfigInDropdown(totalQ, selectedF);
    }
  }

  function clearConfDirty() {
    state.isDirty = false;
    const tag = $('#confDirtyTop');
    if (tag) {
      tag.className = 'topbar-dirty-badge is-saved';
      tag.style.setProperty('display', 'inline-flex', 'important');
      tag.style.setProperty('background', '#16a34a', 'important');
      tag.style.setProperty('color', '#ffffff', 'important');
      tag.style.setProperty('border', '1px solid #15803d', 'important');
      tag.textContent = I18n.t('common.config_saved', null, 'Configuration saved');
    }
    const btn = $('#btnSaveServerConfTop');
    if (btn) {
      btn.classList.add('is-saved');
      btn.classList.remove('is-dirty');
      btn.style.setProperty('background', '#16a34a', 'important');
      btn.style.setProperty('border-color', '#15803d', 'important');
      btn.style.setProperty('color', '#ffffff', 'important');
      btn.style.setProperty('box-shadow', 'none', 'important');
      btn.textContent = I18n.t('configurator.save_active_conf', null, 'Save active configuration');
    }
    const totalQ = (Object.values(state.selectedCounts || {}).reduce((sum, v) => sum + (parseInt(v, 10) || 0), 0)) +
                   (Object.values(state.selectedOpenCounts || {}).reduce((sum, v) => sum + (parseInt(v, 10) || 0), 0));
    const selectedF = (Object.values(state.selectedCounts || {}).filter((v) => (parseInt(v, 10) || 0) > 0).length) +
                      (Object.values(state.selectedOpenCounts || {}).filter((v) => (parseInt(v, 10) || 0) > 0).length);
    if (typeof updateCurrentConfigInDropdown === 'function') {
      updateCurrentConfigInDropdown(totalQ, selectedF);
    }
  }

  function parseAvailabilityDateTime(raw) {
    const clean = String(raw || '').trim();
    if (!clean) {
      return { empty: true, valid: true, ts: null, formatted: '', isoLocal: '' };
    }
    let day = 0, month = 0, year = 0, hour = 0, minute = 0;
    let m = clean.match(/^(\d{2})[-.](\d{2})[-.](\d{4})\s+(\d{2}):(\d{2})(?::\d{2})?$/);
    if (m) {
      day = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      year = parseInt(m[3], 10);
      hour = parseInt(m[4], 10);
      minute = parseInt(m[5], 10);
    } else {
      m = clean.match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})(?::\d{2})?$/);
      if (!m) {
        return { empty: false, valid: false, ts: null, formatted: '', isoLocal: '' };
      }
      year = parseInt(m[1], 10);
      month = parseInt(m[2], 10);
      day = parseInt(m[3], 10);
      hour = parseInt(m[4], 10);
      minute = parseInt(m[5], 10);
    }
    if (year < 1970 || year > 2100 || month < 1 || month > 12 || day < 1 || day > 31 || hour < 0 || hour > 23 || minute < 0 || minute > 59) {
      return { empty: false, valid: false, ts: null, formatted: '', isoLocal: '' };
    }
    const dt = new Date(year, month - 1, day, hour, minute, 0, 0);
    if (
      isNaN(dt.getTime())
      || dt.getFullYear() !== year
      || dt.getMonth() !== month - 1
      || dt.getDate() !== day
      || dt.getHours() !== hour
      || dt.getMinutes() !== minute
    ) {
      return { empty: false, valid: false, ts: null, formatted: '', isoLocal: '' };
    }
    const pad = (n) => String(n).padStart(2, '0');
    return {
      empty: false,
      valid: true,
      ts: dt.getTime(),
      formatted: `${pad(day)}-${pad(month)}-${year} ${pad(hour)}:${pad(minute)}`,
      isoLocal: `${year}-${pad(month)}-${pad(day)}T${pad(hour)}:${pad(minute)}`
    };
  }

  function syncAvailabilityPickerFromText(textId, pickerId) {
    const textEl = $('#' + textId);
    const pickerEl = $('#' + pickerId);
    if (!textEl || !pickerEl) return;
    const parsed = parseAvailabilityDateTime(textEl.value);
    pickerEl.value = (parsed.valid && !parsed.empty) ? parsed.isoLocal : '';
  }

  function updateAvailabilityBadge() {
    const badge = $('#availabilityStateBadge');
    const fromEl = $('#cfgAvailableFrom');
    const toEl = $('#cfgAvailableTo');
    if (!badge || !fromEl || !toEl) return;
    const f = parseAvailabilityDateTime(fromEl.value);
    const t = parseAvailabilityDateTime(toEl.value);
    const setBadge = (text, bg, fg, border) => {
      badge.textContent = text;
      badge.style.background = bg;
      badge.style.color = fg;
      badge.style.borderColor = border;
    };
    if (!f.valid || !t.valid || (f.ts !== null && t.ts !== null && f.ts >= t.ts)) {
      setBadge(I18n.t('configurator.availability_badge_invalid', null, 'Invalid date/range'), '#fee2e2', '#991b1b', '#fecaca');
      return;
    }
    if (f.empty && t.empty) {
      setBadge(I18n.t('configurator.availability_badge_always', null, 'Always available'), '#f1f5f9', '#475569', '#cbd5e1');
      return;
    }
    const now = Date.now();
    if (f.ts !== null && now < f.ts) {
      setBadge(I18n.t('configurator.availability_badge_scheduled', null, 'Scheduled'), '#fef3c7', '#92400e', '#fde68a');
      return;
    }
    if (t.ts !== null && now >= t.ts) {
      setBadge(I18n.t('configurator.availability_badge_ended', null, 'Ended'), '#fee2e2', '#991b1b', '#fecaca');
      return;
    }
    setBadge(I18n.t('configurator.availability_badge_active', null, 'Open now'), '#dcfce7', '#166534', '#bbf7d0');
  }

  function bindAvailabilityControls() {
    const pairs = [
      { textId: 'cfgAvailableFrom', pickerId: 'cfgAvailableFromPicker', clearId: 'btnClearAvailableFrom' },
      { textId: 'cfgAvailableTo', pickerId: 'cfgAvailableToPicker', clearId: 'btnClearAvailableTo' }
    ];
    for (const p of pairs) {
      const textEl = $('#' + p.textId);
      const pickerEl = $('#' + p.pickerId);
      const clearEl = $('#' + p.clearId);
      if (textEl) {
        textEl.addEventListener('blur', () => {
          const parsed = parseAvailabilityDateTime(textEl.value);
          if (parsed.valid && !parsed.empty) {
            textEl.value = parsed.formatted;
          }
          syncAvailabilityPickerFromText(p.textId, p.pickerId);
          updateAvailabilityBadge();
          generateConfPreview();
        });
        textEl.addEventListener('input', () => {
          syncAvailabilityPickerFromText(p.textId, p.pickerId);
          updateAvailabilityBadge();
        });
      }
      if (pickerEl) {
        pickerEl.addEventListener('change', () => {
          if (textEl) {
            const parsed = parseAvailabilityDateTime(pickerEl.value);
            textEl.value = (parsed.valid && !parsed.empty) ? parsed.formatted : '';
            updateAvailabilityBadge();
            updateCalculations();
            markConfDirty();
          }
        });
      }
      if (clearEl) {
        clearEl.addEventListener('click', () => {
          if (textEl) textEl.value = '';
          if (pickerEl) pickerEl.value = '';
          updateAvailabilityBadge();
          updateCalculations();
          markConfDirty();
        });
      }
    }
  }

  function updateQuizLockedBadge() {
    const cb = $('#cfgQuizLocked');
    const badge = $('#quizLockedStateBadge');
    if (!cb || !badge) return;
    const isOn = !!cb.checked;
    badge.textContent = isOn ? I18n.t('configurator.lock_state_on', null, 'ON') : I18n.t('configurator.lock_state_off', null, 'OFF');
    badge.style.background = isOn ? '#fee2e2' : '#f1f5f9';
    badge.style.borderColor = isOn ? '#ef4444' : '#cbd5e1';
    badge.style.color = isOn ? '#991b1b' : '#475569';
  }

  function updateCheckboxCardState(input) {
    if (!input) return;
    const card = input.closest('.checkbox-card');
    if (card) {
      card.classList.toggle('is-checked', !!input.checked);
    }
    if (input.id === 'cfgQuizLocked') {
      updateQuizLockedBadge();
    }
  }

  function setupCollapsibleCards() {
    // 1. Zwijanie poszczególnych kart po kliknięciu w nagłówek
    $$('.collapsible-card').forEach((card) => {
      const header = card.querySelector('.collapsible-title');
      if (header && !header.dataset.collapseBound) {
        header.dataset.collapseBound = 'true';
        header.addEventListener('click', (e) => {
          if (e.target.closest('button, input, select, a, textarea')) return;
          card.classList.toggle('is-collapsed');
          const isCollapsed = card.classList.contains('is-collapsed');
          const icon = card.querySelector('.collapse-icon');
          if (icon) {
            icon.textContent = isCollapsed ? '▶' : '▼';
          }
        });
      }
    });

    // 2. Przycisk "Zwiń / rozwiń wszystko" na samej górze
    const btnToggleAll = $('#btnToggleAllCards');
    if (btnToggleAll && !btnToggleAll.dataset.toggleBound) {
      btnToggleAll.dataset.toggleBound = 'true';
      btnToggleAll.addEventListener('click', () => {
        const cards = $$('.collapsible-card');
        const anyExpanded = cards.some(c => !c.classList.contains('is-collapsed'));
        const shouldCollapse = anyExpanded;

        cards.forEach((c) => {
          c.classList.toggle('is-collapsed', shouldCollapse);
          const icon = c.querySelector('.collapse-icon');
          if (icon) {
            icon.textContent = shouldCollapse ? '▶' : '▼';
          }
        });

        const lbl = $('#lblToggleAll');
        const iconAll = $('#iconToggleAll');
        if (lbl) lbl.textContent = shouldCollapse ? I18n.t('configurator.expand_all_windows', null, 'Expand all cards') : I18n.t('configurator.collapse_all_windows', null, 'Collapse all cards');
        if (iconAll) iconAll.textContent = shouldCollapse ? '📂' : '📁';
      });
    }
  }

  function setupUserAccountModal() {
    const modal = $('#userAccountModal');
    const openBtn = $('#btnUserAccountTop');
    const form = $('#userAccountForm');
    if (!modal || !openBtn || !form || openBtn.dataset.bound === 'true') return;
    openBtn.dataset.bound = 'true';

    const usernameInput = $('#userAccountUsername');
    const currentPasswordInput = $('#userAccountCurrentPassword');
    const newPasswordInput = $('#userAccountNewPassword');
    const confirmPasswordInput = $('#userAccountConfirmPassword');
    const notice = $('#userAccountNotice');
    const saveBtn = $('#btnSaveUserAccount');
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? (csrfMeta.getAttribute('content') || '') : '';

    function setNotice(message, kind) {
      if (!notice) return;
      const styles = {
        success: ['#ecfdf5', '#6ee7b7', '#065f46'],
        danger: ['#fef2f2', '#fca5a5', '#991b1b'],
        warning: ['#fffbeb', '#fcd34d', '#92400e']
      };
      const s = styles[kind] || styles.danger;
      notice.textContent = message;
      notice.style.display = 'block';
      notice.style.background = s[0];
      notice.style.borderColor = s[1];
      notice.style.color = s[2];
    }

    function clearNotice() {
      if (!notice) return;
      notice.textContent = '';
      notice.style.display = 'none';
    }

    function closeModal() {
      modal.hidden = true;
      form.reset();
      clearNotice();
    }

    async function loadAccount() {
      try {
        const r = await fetch('user_admin.php', {
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          }
        });
        if (r.status === 401) {
          window.location.href = 'login.php';
          return;
        }
        const data = await r.json();
        if (data && data.ok) {
          if (usernameInput) usernameInput.value = data.username || '';
          if (data.storageReady === false) {
            setNotice(I18n.t('user.warning_storage', null, 'The credential store is not writable. Changes cannot be saved until config_files/ is writable by the web server.'), 'warning');
          }
        }
      } catch (err) {
        // The form still works; the save request reports the real error.
      }
      if (usernameInput) usernameInput.focus();
    }

    if (openBtn) {
      openBtn.addEventListener('click', () => {
        clearNotice();
        if (form) form.reset();
        if (usernameInput) {
          const currentName = $('#userCurrentName');
          usernameInput.value = currentName ? currentName.textContent.trim() : '';
        }
        modal.hidden = false;
        loadAccount();
      });
    }

    const closeBtn = $('#closeUserAccountModalBtn');
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    const cancelBtn = $('#btnCancelUserAccount');
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !modal.hidden) closeModal();
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      clearNotice();
      const username = usernameInput ? usernameInput.value.trim() : '';
      const currentPassword = currentPasswordInput ? currentPasswordInput.value : '';
      const newPassword = newPasswordInput ? newPasswordInput.value : '';
      const confirmPassword = confirmPasswordInput ? confirmPasswordInput.value : '';

      if (!username || !currentPassword) {
        setNotice(I18n.t('user.error_fields_required', null, 'Enter the user name and the current password.'), 'danger');
        return;
      }
      if (newPassword !== confirmPassword) {
        setNotice(I18n.t('user.error_password_mismatch', null, 'The new passwords do not match.'), 'danger');
        return;
      }

      const originalText = saveBtn ? saveBtn.textContent : '';
      if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.textContent = I18n.t('common.saving', null, 'Saving...');
      }

      try {
        const r = await fetch('user_admin.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrfToken
          },
          body: JSON.stringify({
            csrf: csrfToken,
            username: username,
            currentPassword: currentPassword,
            newPassword: newPassword,
            confirmPassword: confirmPassword
          })
        });
        if (r.status === 401) {
          window.location.href = 'login.php';
          return;
        }
        let data = {};
        try {
          data = await r.json();
        } catch (err) {
          data = {};
        }
        if (!r.ok || !data.ok) {
          setNotice(data.error || I18n.t('user.error_generic', null, 'The account could not be updated.'), 'danger');
          return;
        }

        const currentName = $('#userCurrentName');
        if (currentName) currentName.textContent = data.username || username;
        if (currentPasswordInput) currentPasswordInput.value = '';
        if (newPasswordInput) newPasswordInput.value = '';
        if (confirmPasswordInput) confirmPasswordInput.value = '';
        setNotice(data.message || I18n.t('user.saved', null, 'Account details updated. Use the new credentials at the next sign-in.'), 'success');
        if (data.passwordChanged) {
          // Keep the modal open briefly so the confirmation is readable.
          window.setTimeout(() => {
            if (!modal.hidden) closeModal();
          }, 1800);
        }
      } catch (err) {
        setNotice(I18n.t('user.error_generic', null, 'The account could not be updated.'), 'danger');
      } finally {
        if (saveBtn) {
          saveBtn.disabled = false;
          saveBtn.textContent = originalText || I18n.t('user.save_btn', null, 'Save changes');
        }
      }
    });
  }

  function setupStatsLoggingControls() {
    // Synchronizacja kliknięć w kafelki checkboxów w Sekcji 1 i Sekcji 4
    $$('.checkbox-card input[type="checkbox"]').forEach((cb) => {
      updateCheckboxCardState(cb);
      if (!cb.dataset.cardStateBound) {
        cb.dataset.cardStateBound = 'true';
        cb.addEventListener('change', () => {
          updateCheckboxCardState(cb);
          updateCalculations();
          markConfDirty();
        });
      }
    });

    const btnAll = $('#btnStatsSelectAll');
    if (btnAll && !btnAll.dataset.bound) {
      btnAll.dataset.bound = 'true';
      btnAll.addEventListener('click', () => {
        $$('#cardSec4StatsLogging input[type="checkbox"]').forEach((cb) => {
          cb.checked = true;
          updateCheckboxCardState(cb);
        });
        updateCalculations();
        markConfDirty();
      });
    }

    const btnNone = $('#btnStatsDeselectAll');
    if (btnNone && !btnNone.dataset.bound) {
      btnNone.dataset.bound = 'true';
      btnNone.addEventListener('click', () => {
        $$('#cardSec4StatsLogging input[type="checkbox"]').forEach((cb) => {
          cb.checked = false;
          updateCheckboxCardState(cb);
        });
        updateCalculations();
        markConfDirty();
      });
    }
  }

  document.addEventListener('DOMContentLoaded', init);

  async function init() {
    bindEvents();
    bindAvailabilityControls();
    setupCollapsibleCards();
    setupStatsLoggingControls();
    setupUserAccountModal();
    if (window.__INITIAL_DATA__) {
      state.files = window.__INITIAL_DATA__.files || [];
      state.availableConfigs = window.__INITIAL_DATA__.configs || [];
      state.activeConfigName = window.__INITIAL_DATA__.activeConfigName || 'quizz.conf';
      state.currentLoadedFilename = window.__INITIAL_DATA__.currentLoadedFilename || state.activeConfigName;
      state.serverImages = window.__INITIAL_DATA__.images || [];
      state.configVersion = window.__INITIAL_DATA__.configVersion || window.__APP_VERSION__;
      state.isGlobalMaintenance = Boolean(window.__INITIAL_DATA__.isGlobalMaintenance);
      state.globalMaintenanceImage = window.__INITIAL_DATA__.maintenanceImage || 'UnderConstruction.png';
      if ($('#cfgMaintenanceImage')) $('#cfgMaintenanceImage').value = state.globalMaintenanceImage;

      if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = state.currentLoadedFilename;
      updateConfigsDropdown();
      if (window.__INITIAL_DATA__.configText) {
        checkMissingFilesAndApply(window.__INITIAL_DATA__.configText, state.currentLoadedFilename, true);
      }
      state.configLoaded = true;
      renderFilesTable();
      updateCalculations();
      updateMaintenanceVisuals(state.isGlobalMaintenance);
      updateMaintImagePreview($('#cfgMaintenanceImage') ? $('#cfgMaintenanceImage').value : state.globalMaintenanceImage);
      clearConfDirty();
      return;
    }

    await loadFileList();
    await loadConfigsList();
    await loadInitialConfig();
    try {
      const maintRes = await fetch('save_config.php?action=get_maintenance&t=' + Date.now());
      if (maintRes.ok) {
        const maintData = await maintRes.json();
        if (maintData && maintData.ok) {
          state.isGlobalMaintenance = Boolean(maintData.maintenance);
          state.globalMaintenanceImage = maintData.image || 'UnderConstruction.png';
          if ($('#cfgMaintenanceImage')) $('#cfgMaintenanceImage').value = state.globalMaintenanceImage;
        }
      }
    } catch (_) {}
    renderFilesTable();
    updateCalculations();
    updateMaintenanceVisuals(state.isGlobalMaintenance);
    updateMaintImagePreview($('#cfgMaintenanceImage') ? $('#cfgMaintenanceImage').value : (state.globalMaintenanceImage || 'UnderConstruction.png'));
    clearConfDirty();
  }

  function bindEvents() {
    bindTableEvents();
    bindOpenTableEvents();

    // Zakładki filtrów (pliki zamknięte)
    $$('#closedFilesToolbar .tab-btn').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        $$('#closedFilesToolbar .tab-btn').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        state.activeFilter = btn.dataset.filter;
        // Kliknięcie w 'Wszystkie' lub zmianę zakładki czyści pole wyszukiwania, by zawsze pokazać pełną zawartość
        if (state.activeFilter === 'all' || $('#filterSearch').value) {
          $('#filterSearch').value = '';
          state.searchQuery = '';
          const btnClear = $('#btnClearSearch');
          if (btnClear) btnClear.style.display = 'none';
        }
        renderFilesTable();
      });
    });

    // Zakładki filtrów (pliki otwarte)
    $$('#openFilesToolbar .tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        $$('#openFilesToolbar .tab-btn').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        state.activeOpenFilter = btn.dataset.filter;
        if (state.activeOpenFilter === 'all' || ($('#openFilterSearch') && $('#openFilterSearch').value)) {
          if ($('#openFilterSearch')) $('#openFilterSearch').value = '';
          state.openSearchQuery = '';
          const btnClear = $('#btnClearOpenSearch');
          if (btnClear) btnClear.style.display = 'none';
        }
        renderOpenFilesTable();
      });
    });

    // Wyszukiwanie plików otwartych po fragmencie nazwy
    const openFilterInput = $('#openFilterSearch');
    const btnClearOpenSearch = $('#btnClearOpenSearch');
    if (openFilterInput) {
      openFilterInput.addEventListener('input', (e) => {
        state.openSearchQuery = e.target.value.trim().toLowerCase();
        if (btnClearOpenSearch) btnClearOpenSearch.style.display = state.openSearchQuery ? 'inline-block' : 'none';
        renderOpenFilesTable();
      });
    }
    if (btnClearOpenSearch) {
      btnClearOpenSearch.addEventListener('click', () => {
        if (openFilterInput) openFilterInput.value = '';
        state.openSearchQuery = '';
        btnClearOpenSearch.style.display = 'none';
        renderOpenFilesTable();
      });
    }

    const chkClosedOnlyFn = $('#chkClosedShowOnlyFilename');
    if (chkClosedOnlyFn) {
      chkClosedOnlyFn.addEventListener('change', (e) => {
        state.closedShowOnlyFilename = Boolean(e.target.checked);
        renderFilesTable();
      });
    }

    const chkOpenOnlyFn = $('#chkOpenShowOnlyFilename');
    if (chkOpenOnlyFn) {
      chkOpenOnlyFn.addEventListener('change', (e) => {
        state.openShowOnlyFilename = Boolean(e.target.checked);
        renderOpenFilesTable();
      });
    }

    const closedSourceSel = $('#closedSourceFilter');
    if (closedSourceSel) {
      closedSourceSel.addEventListener('change', (e) => {
        state.closedSourceFilter = e.target.value || 'all';
        renderFilesTable();
      });
    }

    const openSourceSel = $('#openSourceFilter');
    if (openSourceSel) {
      openSourceSel.addEventListener('change', (e) => {
        state.openSourceFilter = e.target.value || 'all';
        renderOpenFilesTable();
      });
    }

    const closedLangSel = $('#closedLanguageFilter');
    if (closedLangSel) {
      closedLangSel.addEventListener('change', (e) => {
        state.closedLanguageFilter = e.target.value || 'all';
        renderFilesTable();
      });
    }

    const openLangSel = $('#openLanguageFilter');
    if (openLangSel) {
      openLangSel.addEventListener('change', (e) => {
        state.openLanguageFilter = e.target.value || 'all';
        renderOpenFilesTable();
      });
    }

    // Wyszukiwanie
    const filterInput = $('#filterSearch');
    const btnClearSearch = $('#btnClearSearch');
    if (filterInput) {
      filterInput.addEventListener('input', (e) => {
        state.searchQuery = e.target.value.trim().toLowerCase();
        if (btnClearSearch) btnClearSearch.style.display = state.searchQuery ? 'inline-block' : 'none';
        renderFilesTable();
      });
    }
    if (btnClearSearch) {
      btnClearSearch.addEventListener('click', () => {
        if (filterInput) filterInput.value = '';
        state.searchQuery = '';
        btnClearSearch.style.display = 'none';
        renderFilesTable();
      });
    }

    // Zaznacz wszystkie
    $('#selectAllCheckbox').addEventListener('change', (e) => {
      const checked = e.target.checked;
      const visible = getFilteredFiles();
      const batchInput = $('#batchCountInput');
      const defaultCount = Math.max(1, parseInt(batchInput ? batchInput.value : 2, 10) || 2);

      if (!checked) {
        // Jeśli odznaczamy na zakładce 'Wszystkie' lub 'Wybrane' (bez filtra szukania) -> czyścimy cały wybór
        if ((state.activeFilter === 'all' || state.activeFilter === 'selected') && !state.searchQuery) {
          state.selectedCounts = {};
        } else {
          visible.forEach((f) => {
            const canonical = getCanonicalFileName(f.name);
            delete state.selectedCounts[canonical];
            delete state.selectedCounts[f.name];
          });
        }
      } else {
        visible.forEach((f) => {
          const canonical = getCanonicalFileName(f.name);
          state.selectedCounts[canonical] = defaultCount;
        });
      }
      renderFilesTable();
      updateCalculations();
      markConfDirty();
    });

    // Zaznacz wszystkie pliki otwarte
    const selectAllOpenCb = $('#selectAllOpenCheckbox');
    if (selectAllOpenCb) {
      selectAllOpenCb.addEventListener('change', (e) => {
        const checked = e.target.checked;
        const visible = getFilteredOpenFiles();
        const batchInput = $('#openBatchCountInput');
        const defaultCount = Math.max(1, parseInt(batchInput ? batchInput.value : 1, 10) || 1);

        if (!checked) {
          if ((state.activeOpenFilter === 'all' || state.activeOpenFilter === 'selected') && !state.openSearchQuery) {
            state.selectedOpenCounts = {};
          } else {
            visible.forEach((f) => {
              const canonical = getCanonicalFileName(f.name);
              delete state.selectedOpenCounts[canonical];
              delete state.selectedOpenCounts[f.name];
            });
          }
        } else {
          visible.forEach((f) => {
            const canonical = getCanonicalFileName(f.name);
            state.selectedOpenCounts[canonical] = defaultCount;
          });
        }
        renderOpenFilesTable();
        updateCalculations();
        markConfDirty();
      });
    }

    const btnSetOpenBatch = $('#btnSetOpenBatchCount');
    if (btnSetOpenBatch) {
      btnSetOpenBatch.addEventListener('click', () => {
        const val = Math.max(1, parseInt($('#openBatchCountInput') ? $('#openBatchCountInput').value : 1, 10) || 1);
        const visible = getFilteredOpenFiles();
        visible.forEach((f) => {
          const canonical = getCanonicalFileName(f.name);
          if ((state.selectedOpenCounts[canonical] || state.selectedOpenCounts[f.name] || 0) > 0) {
            state.selectedOpenCounts[canonical] = Math.min(f.count || 100, val);
          }
        });
        renderOpenFilesTable();
        updateCalculations();
        markConfDirty();
      });
    }

    const btnClearOpenSel = $('#btnClearOpenSelection');
    if (btnClearOpenSel) {
      btnClearOpenSel.addEventListener('click', () => {
        state.selectedOpenCounts = {};
        renderOpenFilesTable();
        updateCalculations();
        markConfDirty();
      });
    }

    // Przyciski akcji
    $('#btnSelectAllJson').addEventListener('click', () => {
      state.files.forEach((f) => {
        if (f.format === 'json') {
          state.selectedCounts[f.name] = 2;
        }
      });
      renderFilesTable();
      updateCalculations();
      markConfDirty();
    });

    $('#btnSetBatchCount').addEventListener('click', () => {
      const val = Math.max(1, parseInt($('#batchCountInput').value, 10) || 2);
      const visible = getFilteredFiles();
      visible.forEach((f) => {
        if (state.selectedCounts[f.name] > 0) {
          state.selectedCounts[f.name] = Math.min(f.count || 100, val);
        }
      });
      renderFilesTable();
      updateCalculations();
      markConfDirty();
    });

    $('#btnClearSelection').addEventListener('click', () => {
      state.selectedCounts = {};
      state.selectedOpenCounts = {};
      renderFilesTable();
      updateCalculations();
      markConfDirty();
    });

    $('#reloadFilesBtn').addEventListener('click', async () => {
      const pattern = $('#detectPatternInput') ? $('#detectPatternInput').value.trim() : '';
      await loadFileList(pattern);
      // Również ponownie odczytaj katalog config_files/ z serwera, aby nowo
      // wgrany plik .conf pojawił się na liście bez przeładowania okna.
      await loadConfigsList();
      renderFilesTable();
      updateCalculations();
      showNotice(I18n.t('configurator.files_refreshed_notice', null, 'File list has been refreshed.'), 'success');
    });

    // Obsługa przycisku "Wybierz pliki" z dysku
    const btnSelectDiskFiles = $('#btnSelectDiskFiles');
    const diskQuestionsInput = $('#diskQuestionsInput');
    if (btnSelectDiskFiles && diskQuestionsInput) {
      btnSelectDiskFiles.addEventListener('click', () => {
        diskQuestionsInput.click();
      });
      diskQuestionsInput.addEventListener('change', onDiskQuestionsSelected);
    }

    const btnDetect = $('#btnDetectFiles');
    if (btnDetect) {
      btnDetect.addEventListener('click', async () => {
        const pattern = $('#detectPatternInput').value.trim() || '*.json';
        await loadFileList(pattern);
        renderFilesTable();
        updateCalculations();
        showNotice(I18n.t('configurator.detected_pattern_notice', {count: state.files.length, pattern: pattern}, `Detected ${state.files.length} files matching '${pattern}'.`), 'success');
      });
    }

    const btnDetectAll = $('#btnDetectAll');
    if (btnDetectAll) {
      btnDetectAll.addEventListener('click', async () => {
        $('#detectPatternInput').value = '*.*';
        await loadFileList('*.*');
        renderFilesTable();
        updateCalculations();
        showNotice(I18n.t('configurator.detected_all_notice', {count: state.files.length}, `Detected all question files: ${state.files.length} files.`), 'success');
      });
    }

    // Szybkie profile poziomów trudności
    const btnPreset7Labs = $('#btnPreset7Labs');
    if (btnPreset7Labs) {
      btnPreset7Labs.addEventListener('click', () => {
        state.selectedCounts = {};
        const batchVal = Math.max(1, parseInt($('#batchCountInput') ? $('#batchCountInput').value : 2, 10) || 2);
        const preferred = [
          'LAB2_90_30_pytania_proste.json',
          'LAB3_90_30_pytania_proste.json',
          'LAB4_90_30_pytania_proste.json',
          'LAB5_90_30_pytania_proste.json',
          'LAB6_90_30_pytania_proste.json',
          'POLITYKA_120_30_pytania_proste.json'
        ];
        const targetFiles = [];
        preferred.forEach((pName) => {
          const f = state.files ? state.files.find((item) => item.name.toLowerCase() === pName.toLowerCase()) : null;
          if (f) targetFiles.push(f);
        });
        if (!targetFiles.length && state.files && state.files.length) {
          const candidates = state.files.filter((f) => f.format === 'json');
          targetFiles.push(...(candidates.length ? candidates.slice(0, 6) : state.files.slice(0, 6)));
        }
        if (targetFiles.length > 0) {
          targetFiles.forEach((f) => {
            state.selectedCounts[f.name] = batchVal;
          });
        }
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        if (targetFiles.length > 0) {
          showNotice(I18n.t('configurator.quick_set_applied', {files: targetFiles.length, count: batchVal, total: targetFiles.length * batchVal}), 'success');
        } else {
          showNotice(I18n.t('configurator.quick_set_empty', null, 'No available files to select for quick set.'), 'warning');
        }
      });
    }

    const btnPresetLevel30 = $('#btnPresetLevel30');
    if (btnPresetLevel30) {
      btnPresetLevel30.addEventListener('click', () => {
        state.selectedCounts = {};
        let count = 0;
        state.files.forEach((f) => {
          if (!isOpenQuestionFile(f) && normalizeLevelValue(f.level, '') === '3.0') {
            state.selectedCounts[f.name] = 1;
            count++;
          }
        });
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        if (count > 0) {
          showNotice(I18n.t('configurator.preset_applied', {lvl: '3.0', count: count}), 'success');
        } else {
          showNotice(I18n.t('configurator.preset_not_found', {lvl: '3.0'}, 'No Level 3.0 files found among detected files.'), 'warning');
        }
      });
    }

    const btnPresetLevel40 = $('#btnPresetLevel40');
    if (btnPresetLevel40) {
      btnPresetLevel40.addEventListener('click', () => {
        state.selectedCounts = {};
        let count = 0;
        state.files.forEach((f) => {
          if (!isOpenQuestionFile(f) && normalizeLevelValue(f.level, '') === '4.0') {
            state.selectedCounts[f.name] = 1;
            count++;
          }
        });
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        if (count > 0) {
          showNotice(I18n.t('configurator.preset_applied', {lvl: '4.0', count: count}), 'success');
        } else {
          showNotice(I18n.t('configurator.preset_not_found', {lvl: '4.0'}, 'No Level 4.0 files found among detected files.'), 'warning');
        }
      });
    }

    const btnPresetLevel50 = $('#btnPresetLevel50');
    if (btnPresetLevel50) {
      btnPresetLevel50.addEventListener('click', () => {
        state.selectedCounts = {};
        let count = 0;
        state.files.forEach((f) => {
          if (!isOpenQuestionFile(f) && normalizeLevelValue(f.level, '') === '5.0') {
            state.selectedCounts[f.name] = 1;
            count++;
          }
        });
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        if (count > 0) {
          showNotice(I18n.t('configurator.preset_applied', {lvl: '5.0', count: count}), 'success');
        } else {
          showNotice(I18n.t('configurator.preset_not_found', {lvl: '5.0'}, 'No Level 5.0 files found among detected files.'), 'warning');
        }
      });
    }

    const btnPresetAll36 = $('#btnPresetAll36');
    if (btnPresetAll36) {
      btnPresetAll36.addEventListener('click', () => {
        const val = Math.max(1, parseInt($('#batchCountInput')?.value, 10) || 1);
        state.selectedCounts = {};
        state.files.forEach((f) => {
          if (isOpenQuestionFile(f)) return;
          state.selectedCounts[f.name] = val;
        });
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        const count = Object.keys(state.selectedCounts).length;
        if (count > 0) {
          showNotice(I18n.t('configurator.all_files_selected_notice', {count: count, val: val, total: count * val}), 'success');
        } else {
          showNotice(I18n.t('configurator.no_files_detected_notice', null, 'No detected files available to select.'), 'warning');
        }
      });
    }

    const btnPresetClearAll = $('#btnPresetClearAll');
    if (btnPresetClearAll) {
      btnPresetClearAll.addEventListener('click', () => {
        state.selectedCounts = {};
        state.selectedOpenCounts = {};
        renderFilesTable();
        updateCalculations();
        markConfDirty();
        showNotice(I18n.t('configurator.selection_cleared_notice', null, 'Selection cleared (0 questions).'), 'info');
      });
    }

    // Zmiany w polach testu, ocen i nazwy pliku
    const allConfigInputs = [
      'cfgTargetFilename', 'cfgSubject', 'cfgTitle', 'cfgAllowStudentSelectConfig',
      'cfgDescription', 'cfgShowDescription', 'cfgAllowChangeLanguage', 'cfgPassword',
      'cfgStudentGroup', 'cfgLockStudentGroup', 'cfgUppercaseStudentName', 'cfgQuizLocked',
      'cfgAvailableFrom', 'cfgAvailableTo', 'cfgShowRuleAvailability',
      'cfgAdditionalQuestionsEnabled', 'cfgAdditionalMultiCount', 'cfgAdditionalSingleCount', 'cfgAdditionalOpenCount',
      'cfgTimeMinutes', 'cfgPointsPerQ', 'cfgQuestionVersion', 'cfgShuffleQuestions',
      'cfgShuffleAnswers', 'cfgShowSummary', 'cfgBlockIp', 'cfgMaxAttemptsPerIp',
      'cfgMaintenanceImage', 'cfgOmitFilesSection',
      'grade_20', 'grade_30', 'grade_35', 'grade_40', 'grade_45', 'grade_50',
      'batchCountInput'
    ];
    for (const id of allConfigInputs) {
      const el = $(`#${id}`);
      if (el) {
        ['input', 'change'].forEach((evtName) => {
          el.addEventListener(evtName, () => {
            if (id === 'cfgSubject' && $('#cfgTitle')) {
              $('#cfgTitle').value = el.value.trim();
            }
            if (id === 'cfgAdditionalQuestionsEnabled') {
              updateAdditionalQuestionsPanelState();
            }
            if (id !== 'cfgTargetFilename' && id !== 'batchCountInput') {
              updateCalculations();
            } else {
              generateConfPreview();
            }
            markConfDirty();
          });
        });
      }
    }

    // Uniwersalny nasłuch zdarzeń input i change na całym formularzu
    document.addEventListener('input', (e) => {
      if (e.target && (e.target.id === 'filterSearch' || e.target.id === 'openFilterSearch' || e.target.id === 'openBatchCountInput')) return;
      if (e.target && e.target.closest('#configForm, #filesTableContainer, #presetsContainer, .topbar-actions, .section, table')) {
        markConfDirty();
      }
    });
    document.addEventListener('change', (e) => {
      if (e.target && (e.target.id === 'filterSearch' || e.target.id === 'openFilterSearch' || e.target.id === 'openBatchCountInput' || e.target.id === 'chkClosedShowOnlyFilename' || e.target.id === 'chkOpenShowOnlyFilename' || e.target.id === 'closedSourceFilter' || e.target.id === 'openSourceFilter')) return;
      if (e.target && e.target.closest('#configForm, #filesTableContainer, #presetsContainer, .topbar-actions, .section, table')) {
        markConfDirty();
      }
    });

    // Opcja zapisu samej konfiguracji (pominięcie sekcji [files])
    const chkOmitFiles = $('#cfgOmitFilesSection');
    if (chkOmitFiles) {
      chkOmitFiles.addEventListener('change', () => {
        updateCalculations();
        markConfDirty();
      });
    }

    // Przełącznik Maintenance mode dla całego serwisu (natychmiastowy, bez zapisu do pliku quizu)
    const toggleMaintenanceMode = async () => {
      const btnTop = $('#btnToggleMaintenanceTop');
      const inlineBtn = $('#btnToggleMaintenanceInline');
      const cb = $('#cfgMaintenanceMode');
      if (btnTop) btnTop.disabled = true;
      if (inlineBtn) inlineBtn.disabled = true;

      const next = !state.isGlobalMaintenance;

      const maintImageValue = ($('#cfgMaintenanceImage') && $('#cfgMaintenanceImage').value.trim())
        ? $('#cfgMaintenanceImage').value.trim()
        : (state.globalMaintenanceImage || 'UnderConstruction.png');

      try {
        const endpoints = [
          'save_config.php?action=toggle_maintenance',
          'api/toggle_maintenance',
          '../save_summary.php?action=toggle_maintenance',
          'save_summary.php?action=toggle_maintenance'
        ];
        let resData = null;
        for (const ep of endpoints) {
          try {
            const res = await fetch(ep, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ maintenance: next, image: maintImageValue })
            });
            if (res.ok) {
              resData = await res.json();
              if (resData && resData.ok) break;
            }
          } catch (_) {}
        }

        if (resData && resData.ok) {
          state.isGlobalMaintenance = Boolean(resData.maintenance);
          if (resData.image) state.globalMaintenanceImage = resData.image;
          updateMaintenanceVisuals(state.isGlobalMaintenance);
          showNotice(state.isGlobalMaintenance
            ? I18n.t('configurator.maint_enabled_notice', null, 'Maintenance mode has been ENABLED for the entire service.')
            : I18n.t('configurator.maint_disabled_notice', null, 'Maintenance mode has been DISABLED for the entire service.'),
            state.isGlobalMaintenance ? 'warning' : 'success'
          );
        } else {
          showNotice(I18n.t('configurator.maint_toggle_error', null, 'Failed to update maintenance mode on server.'), 'danger');
        }
      } catch (err) {
        showNotice('Network error', 'danger');
      } finally {
        if (btnTop) btnTop.disabled = false;
        if (inlineBtn) inlineBtn.disabled = false;
      }
    };

    const selectMaint = $('#cfgMaintenanceMode');
    if (selectMaint) {
      selectMaint.addEventListener('change', () => {
        toggleMaintenanceMode();
      });
    }

    const btnToggleTop = $('#btnToggleMaintenanceTop');
    if (btnToggleTop) btnToggleTop.addEventListener('click', toggleMaintenanceMode);

    const btnToggleInline = $('#btnToggleMaintenanceInline');
    if (btnToggleInline) btnToggleInline.addEventListener('click', toggleMaintenanceMode);

    // Modal
    $('#closeModalBtn').addEventListener('click', closeModal);
    $('#closeModalFooterBtn').addEventListener('click', closeModal);
    $('#previewModal').addEventListener('click', (e) => {
      if (e.target === $('#previewModal')) closeModal();
    });

    // Zapis zmian metadanych pliku bazy pytań
    const btnSaveMeta = $('#btnSaveQuestionMeta');
    if (btnSaveMeta) {
      btnSaveMeta.addEventListener('click', async () => {
        const fileName = state.currentPreviewFile;
        if (!fileName) return;

        const shortName = $('#metaShortName').value.trim();
        const fullName = $('#metaFullName').value.trim();
        const ver = $('#metaVersion').value.trim();
        const dt = $('#metaDate').value.trim() || new Date().toISOString().slice(0, 10);

        btnSaveMeta.disabled = true;
        const noticeEl = $('#metaSaveNotice');
        if (noticeEl) noticeEl.innerHTML = '<span style="color:var(--primary)">' + escapeHtml(I18n.t('configurator.saving_meta_notice', null, 'Saving question database and bumping version...')) + '</span>';

        try {
          const payload = {
            action: 'save_question_file',
            file: fileName,
            nazwa_skrocona: shortName,
            nazwa_pelna: fullName,
            wersja: ver,
            data: dt
          };

          const r = await fetch('save_config.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
          });
          const res = await r.json();

          if (res.ok) {
            const newVer = res.new_version || res.version || ver;
            $('#metaVersion').value = newVer;
            if (noticeEl) {
              noticeEl.innerHTML = `<span style="color:#16a34a">&#10004; ` + I18n.t('configurator.meta_saved_badge', {version: escapeHtml(newVer), date: escapeHtml(dt)}, `Saved! Version: <strong>v${escapeHtml(newVer)}</strong> (date: ${escapeHtml(dt)})`) + `</span>`;
            }

            // Zaktualizuj wpis w state.files
            if (state.files) {
              const f = state.files.find((item) => item.name.toLowerCase() === fileName.toLowerCase());
              if (f) {
                f.nazwa_skrocona = shortName;
                f.nazwa_pelna = fullName;
                f.wersja = newVer;
                f.data = dt;
                f.module = shortName;
              }
            }
            renderFilesTable();
            showNotice(I18n.t('configurator.meta_updated_notice', {file: fileName, version: newVer}, `Updated metadata for file ${fileName} to version v${newVer}.`), 'success');
          } else {
            if (noticeEl) noticeEl.innerHTML = `<span style="color:var(--danger)">${escapeHtml(I18n.t('common.error', null, 'Error'))}: ${escapeHtml(res.error || I18n.t('common.save_failed', null, 'Save failed'))}</span>`;
          }
        } catch (err) {
          if (noticeEl) noticeEl.innerHTML = `<span style="color:var(--danger)">${escapeHtml(I18n.t('common.network_error', null, 'Network error'))}: ${escapeHtml(err.message)}</span>`;
        } finally {
          btnSaveMeta.disabled = false;
        }
      });
    }

    // Zarządzanie wieloma plikami konfiguracji
    const btnRefreshConfigs = $('#btnRefreshConfigsList');
    if (btnRefreshConfigs) {
      btnRefreshConfigs.addEventListener('click', async () => {
        await loadConfigsList();
        showNotice(I18n.t('configurator.configs_refreshed_notice', null, 'Configuration list has been refreshed.'), 'info');
      });
    }

    // Zmiana w liście wyboru konfiguracji z serwera - natychmiastowe wczytanie konfiguracji do edytora i uaktywnienie
    const selConfigDropdown = $('#serverConfigSelect');
    if (selConfigDropdown) {
      selConfigDropdown.addEventListener('change', async () => {
        const val = selConfigDropdown.value;
        if (val) {
          if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = val;
          showNotice(I18n.t('configurator.loading_config_notice', {file: val}, `Loading configuration '${val}' from server...`), 'info');
          await loadNamedConfigFromServer(val, true);
        }
      });
    }

    const btnLoadSelected = $('#btnLoadSelectedConfig');
    if (btnLoadSelected) {
      btnLoadSelected.addEventListener('click', async () => {
        const sel = $('#serverConfigSelect');
        const filename = sel ? sel.value : '';
        if (!filename) return;
        showNotice(I18n.t('configurator.loading_config_to_editor_notice', {file: filename}, `Loading configuration '${filename}' from server into editor...`), 'info');
        await loadNamedConfigFromServer(filename, true);
      });
    }

    const btnSetActive = $('#btnSetActiveForQuiz');
    if (btnSetActive) {
      btnSetActive.addEventListener('click', async () => {
        const sel = $('#serverConfigSelect');
        let filename = (sel ? sel.value : '').trim();
        const currentTarget = ($('#cfgTargetFilename') ? $('#cfgTargetFilename').value.trim() : '');

        if (!filename && currentTarget) {
          filename = currentTarget;
        }

        if (!filename) {
          showNotice(I18n.t('configurator.select_config_warning', null, 'Select a configuration file from the list or load a file from disk.'), 'warning');
          return;
        }

        if (!filename.endsWith('.conf') && !filename.endsWith('.ini')) {
          filename += '.conf';
        }

        const isCurrentLoaded = state.currentLoadedFilename && (state.currentLoadedFilename.toLowerCase() === filename.toLowerCase());
        if (state.isDirty && isCurrentLoaded) {
          showNotice(I18n.t('configurator.saving_and_activating_notice', {file: filename}, `Saving and activating configuration '${filename}' on server...`), 'info');
          await saveConfToServer(false, filename, true);
        } else {
          showNotice(I18n.t('configurator.activating_config_notice', {file: filename}, `Activating configuration '${filename}' on server...`), 'info');
          const ok = await setActiveConfigOnServer(filename, false);
          if (ok) {
            state.activeConfigName = filename;
            state.currentLoadedFilename = filename;
            if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = filename;
            await loadNamedConfigFromServer(filename, true);
            updateAllActiveConfigLabels(filename);
            await loadConfigsList();
            clearConfDirty();
            showNotice(I18n.t('configurator.set_active_success_notice', {file: filename}, `Configuration '${filename}' has been successfully set as active for the quiz.`), 'success');
          }
        }
      });
    }

    const chkSetActiveNew = $('#chkSetNewConfigActive');
    const lblNewHelp = $('#lblNewConfigHelp');
    if (chkSetActiveNew && lblNewHelp) {
      chkSetActiveNew.addEventListener('change', () => {
        if (chkSetActiveNew.checked) {
          lblNewHelp.textContent = I18n.t('configurator.save_new_config_hint', null, 'Saving under a new name will create the file on the server and set it as active for students.');
        } else {
          lblNewHelp.textContent = I18n.t('configurator.save_as_new_desc', null, 'Saving under a new name creates a file on the server and preserves current active configuration.');
        }
      });
    }

    const btnSaveNamed = $('#btnSaveConfigNamed');
    if (btnSaveNamed) {
      btnSaveNamed.addEventListener('click', async () => {
        let fname = ($('#cfgTargetFilename') ? $('#cfgTargetFilename').value.trim() : '') || 'quizz.conf';
        if (!fname.endsWith('.conf') && !fname.endsWith('.ini')) {
          fname += '.conf';
        }
        const chkActive = $('#chkSetNewConfigActive');
        const makeActive = chkActive ? chkActive.checked : true;
        const chkOverwrite = $('#chkNamedOverwrite');
        const overwriteWithoutAsking = chkOverwrite ? chkOverwrite.checked : false;

        if (!overwriteWithoutAsking) {
          const exists = await checkConfigExistsOnServer(fname);
          if (exists) {
            const confirmed = confirm(I18n.t('configurator.file_exists_confirm', {file: fname}, `File '${fname}' already exists on the server.\n\nAre you sure you want to overwrite it?`));
            if (!confirmed) {
              return;
            }
          }
        }

        await saveConfToServer(false, fname, makeActive);
      });
    }

    // Obsługa tworzenia nowego pustego quizu
    const btnNewQuizTop = $('#btnNewQuizTop');
    if (btnNewQuizTop) btnNewQuizTop.addEventListener('click', openNewQuizModal);
    const btnNewQuizCard = $('#btnNewQuizCard');
    if (btnNewQuizCard) btnNewQuizCard.addEventListener('click', openNewQuizModal);
    const btnCloseNewQuiz = $('#closeNewQuizModalBtn');
    if (btnCloseNewQuiz) btnCloseNewQuiz.addEventListener('click', closeNewQuizModal);
    const btnCancelNewQuiz = $('#btnCancelNewQuizModal');
    if (btnCancelNewQuiz) btnCancelNewQuiz.addEventListener('click', closeNewQuizModal);
    const btnConfirmNewQuiz = $('#btnConfirmNewQuizModal');
    if (btnConfirmNewQuiz) btnConfirmNewQuiz.addEventListener('click', handleCreateNewQuiz);

    const inputNewSubj = $('#newQuizSubject');
    const inputNewFile = $('#newQuizFilename');
    [inputNewSubj, inputNewFile].forEach((inp) => {
      if (inp) {
        inp.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') {
            e.preventDefault();
            handleCreateNewQuiz();
          }
        });
      }
    });

    // When the configuration filename field receives focus, select only the
    // base name (without the file extension) so the user can retype it easily.
    if (inputNewFile) {
      inputNewFile.addEventListener('focus', () => {
        const value = inputNewFile.value;
        const dot = value.lastIndexOf('.');
        if (dot > 0) {
          // Defer so a mouse click does not override the selection on focus.
          setTimeout(() => inputNewFile.setSelectionRange(0, dot), 0);
        }
      });
    }

    // Obsługa grafiki strony przerwy technicznej (Maintenance mode)
    const inputMaintImg = $('#cfgMaintenanceImage');
    if (inputMaintImg) {
      inputMaintImg.addEventListener('input', () => {
        markConfDirty();
        generateConfPreview();
        updateMaintImagePreview(inputMaintImg.value);
      });
      inputMaintImg.addEventListener('change', () => {
        markConfDirty();
        generateConfPreview();
        updateMaintImagePreview(inputMaintImg.value);
      });
    }

    const btnBrowseImg = $('#btnBrowseMaintImage');
    const fileInputImg = $('#cfgMaintenanceImageFileInput');
    if (btnBrowseImg && fileInputImg) {
      btnBrowseImg.addEventListener('click', () => {
        fileInputImg.click();
      });

      fileInputImg.addEventListener('change', async (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;

        showNotice(`Przetwarzanie obrazu ${file.name}...`, 'info');
        const reader = new FileReader();
        reader.onload = async (ev) => {
          const dataUrl = ev.target.result;
          let uploaded = false;

          // Próba wgrania na serwer
          const uploadEndpoints = [
            'save_config.php?action=upload_image',
            'api/upload_image',
            '../save_summary.php?action=upload_image',
            'save_summary.php?action=upload_image'
          ];
          for (const ep of uploadEndpoints) {
            try {
              const res = await fetch(ep, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ filename: file.name, data: dataUrl })
              });
              if (res.ok) {
                const resData = await res.json();
                if (resData && resData.ok) {
                  uploaded = true;
                  if (inputMaintImg) inputMaintImg.value = resData.filename || file.name;
                  showNotice(I18n.t('configurator.image_uploaded_notice', {file: resData.filename || file.name}, `Image ${resData.filename || file.name} has been uploaded to the server.`), 'success');
                  break;
                }
              }
            } catch (_) {}
          }

          if (!uploaded) {
            if (inputMaintImg) inputMaintImg.value = file.name;
            showNotice(I18n.t('configurator.maint_local_image_notice', {file: file.name}, `Set local image file: ${file.name}`), 'info');
          }

          markConfDirty();
          generateConfPreview();
          updateMaintImagePreview(inputMaintImg ? inputMaintImg.value : file.name);
          fileInputImg.value = '';
        };
        reader.readAsDataURL(file);
      });
    }

    // Modal kontroli brakujących plików
    const btnCloseMissing = $('#closeMissingModalBtn');
    if (btnCloseMissing) btnCloseMissing.addEventListener('click', closeMissingModal);
    const btnCancelMissing = $('#btnCancelMissingModal');
    if (btnCancelMissing) btnCancelMissing.addEventListener('click', closeMissingModal);
    const btnProceedMissing = $('#btnProceedMissingModal');
    if (btnProceedMissing) {
      btnProceedMissing.addEventListener('click', () => {
        if (typeof state.pendingMissingModalAction === 'function') {
          const act = state.pendingMissingModalAction;
          closeMissingModal();
          act();
        } else {
          closeMissingModal();
        }
      });
    }

    // Zmiana w polu wyboru zezwolenia dla studenta
    const selAllowStudent = $('#cfgAllowStudentSelectConfig');
    if (selAllowStudent) {
      selAllowStudent.addEventListener('change', () => {
        updateCalculations();
        markConfDirty();
      });
    }

    // Zapis i eksport
    $('#btnCopyConf').addEventListener('click', copyConfToClipboard);
    $('#btnDownloadConf').addEventListener('click', downloadConf);
    $('#btnSaveServerConf').addEventListener('click', async () => {
      const curFile = ($('#cfgTargetFilename') && $('#cfgTargetFilename').value.trim()) ? $('#cfgTargetFilename').value.trim() : (state.currentLoadedFilename || state.activeConfigName || 'quizz.conf');
      await saveConfToServer(false, curFile, true);
    });
    const btnSaveServerConfTop = $('#btnSaveServerConfTop');
    if (btnSaveServerConfTop) {
      btnSaveServerConfTop.addEventListener('click', async () => {
        const curFile = ($('#cfgTargetFilename') && $('#cfgTargetFilename').value.trim()) ? $('#cfgTargetFilename').value.trim() : (state.currentLoadedFilename || state.activeConfigName || 'quizz.conf');
        await saveConfToServer(false, curFile, true);
      });
    }
    const btnSaveConfigOnlyTop = $('#btnSaveConfigOnlyTop');
    if (btnSaveConfigOnlyTop) {
      btnSaveConfigOnlyTop.addEventListener('click', async () => {
        const curFile = ($('#cfgTargetFilename') && $('#cfgTargetFilename').value.trim()) ? $('#cfgTargetFilename').value.trim() : (state.currentLoadedFilename || state.activeConfigName || 'quizz.conf');
        await saveConfToServer(true, curFile, true);
      });
    }
    const btnSaveConfigOnly = $('#btnSaveConfigOnly');
    if (btnSaveConfigOnly) {
      btnSaveConfigOnly.addEventListener('click', async () => {
        const curFile = state.currentLoadedFilename || ($('#cfgTargetFilename') ? $('#cfgTargetFilename').value.trim() : '') || state.activeConfigName || 'quizz.conf';
        await saveConfToServer(true, curFile, true);
      });
    }

    // Reset statystyk aktywnego quizu
    const btnResetTop = $('#btnResetStatsTop');
    if (btnResetTop) btnResetTop.addEventListener('click', promptResetActiveStats);
    const btnResetActive = $('#btnResetActiveQuizStats');
    if (btnResetActive) btnResetActive.addEventListener('click', promptResetActiveStats);

    // Bezpieczne przejście do quizu - auto-zapis jeśli konfiguracja zmieniona
    const linkGoQuizz = $('#linkGoQuizz');
    if (linkGoQuizz) {
      linkGoQuizz.addEventListener('click', async (e) => {
        if (state.isDirty) {
          e.preventDefault();
          const targetHref = linkGoQuizz.getAttribute('href');
          showNotice(I18n.t('configurator.saving_before_quiz_notice', null, 'Saving modified configuration before launching quiz...'), 'info');
          await saveConfToServer();
          window.location.href = targetHref;
        }
      });
    }

    const linkOpenQuizzTab = $('#linkOpenQuizzTab');
    if (linkOpenQuizzTab) {
      linkOpenQuizzTab.addEventListener('click', async (e) => {
        if (state.isDirty) {
          e.preventDefault();
          const targetHref = linkOpenQuizzTab.getAttribute('href');
          showNotice(I18n.t('configurator.saving_before_quiz_notice', null, 'Saving modified configuration before launching quiz...'), 'info');
          await saveConfToServer();
          window.open(targetHref, '_blank');
        }
      });
    }

    // Wczytanie z dysku
    $('#fileUploadInput').addEventListener('change', onFileUpload);
  }

  async function loadInitialConfig() {
    await loadServerImages();
    const candidates = [
      'save_config.php?action=get_config',
      'api/config',
      '../save_summary.php?action=get_config',
      'save_summary.php?action=get_config'
    ];
    for (const p of candidates) {
      try {
        const sep = p.includes('?') ? '&' : '?';
        const res = await fetch(`${p}${sep}t=${Date.now()}`);
        if (!res.ok) continue;
        if (p.includes('get_config') || p.includes('api/config')) {
          const data = await res.json();
          if (data && data.config) {
            state.activeConfigName = data.activeConfig || data.filename || 'quizz.conf';
            state.currentLoadedFilename = data.filename || state.activeConfigName;
            if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = state.currentLoadedFilename;
            updateConfigsDropdown();
            checkMissingFilesAndApply(data.config, state.currentLoadedFilename, true);
            state.configLoaded = true;
            return;
          }
        } else {
          const text = await res.text();
          if (text && text.includes('[')) {
            state.currentLoadedFilename = p.includes('questions.conf') ? 'questions.conf' : 'quizz.conf';
            state.activeConfigName = state.currentLoadedFilename;
            if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = state.currentLoadedFilename;
            updateConfigsDropdown();
            checkMissingFilesAndApply(text, state.currentLoadedFilename, true);
            state.configLoaded = true;
            return;
          }
        }
      } catch (err) {}
    }
  }

  function parseAndApplyConfig(text) {
    // Resetujemy stan zaznaczonych plików przed zaaplikowaniem wczytanej konfiguracji
    state.selectedCounts = {};
    state.selectedOpenCounts = {};
    const parsedFiles = {};
    const parsedOpenFiles = {};
    const parsedModules = {};

    if ($('#cfgPassword')) $('#cfgPassword').value = '';
    if ($('#cfgStudentGroup')) $('#cfgStudentGroup').value = '';
    if ($('#cfgLockStudentGroup')) {
      $('#cfgLockStudentGroup').checked = false;
      updateCheckboxCardState($('#cfgLockStudentGroup'));
    }
    if ($('#cfgQuizLocked')) {
      $('#cfgQuizLocked').checked = false;
      updateCheckboxCardState($('#cfgQuizLocked'));
    }
    if ($('#cfgAvailableFrom')) $('#cfgAvailableFrom').value = '';
    if ($('#cfgAvailableTo')) $('#cfgAvailableTo').value = '';
    if ($('#cfgAvailableFromPicker')) $('#cfgAvailableFromPicker').value = '';
    if ($('#cfgAvailableToPicker')) $('#cfgAvailableToPicker').value = '';
    updateAvailabilityBadge();
    if ($('#cfgUppercaseStudentName')) {
      $('#cfgUppercaseStudentName').checked = false;
      updateCheckboxCardState($('#cfgUppercaseStudentName'));
    }
    if ($('#cfgAdditionalQuestionsEnabled')) {
      $('#cfgAdditionalQuestionsEnabled').checked = false;
      updateCheckboxCardState($('#cfgAdditionalQuestionsEnabled'));
    }
    if ($('#cfgAdditionalMultiCount')) $('#cfgAdditionalMultiCount').value = '0';
    if ($('#cfgAdditionalSingleCount')) $('#cfgAdditionalSingleCount').value = '0';
    if ($('#cfgAdditionalOpenCount')) $('#cfgAdditionalOpenCount').value = '0';
    updateAdditionalQuestionsPanelState();
    if ($('#cfgDescription')) $('#cfgDescription').value = '';
    if ($('#cfgShowDescription')) {
      $('#cfgShowDescription').checked = false;
      updateCheckboxCardState($('#cfgShowDescription'));
    }
    ['cfgShowRuleTestDataset', 'cfgShowRuleQuestionRandomization', 'cfgShowRuleShuffleAnswers', 'cfgShowRuleIpLimit', 'cfgShowRuleIndexLimit', 'cfgShowRuleGradeScale', 'cfgShowRuleAvailability'].forEach((id) => {
      const el = $('#' + id);
      if (el) {
        el.checked = true;
        updateCheckboxCardState(el);
      }
    });
    if ($('#cfgAllowChangeLanguage')) {
      $('#cfgAllowChangeLanguage').checked = true;
      updateCheckboxCardState($('#cfgAllowChangeLanguage'));
    }

    // Domyślnie wszystkie opcje rejestracji statystyk są zaznaczone
    document.querySelectorAll('#cardSec4StatsLogging input[type="checkbox"]').forEach((cb) => {
      cb.checked = true;
      updateCheckboxCardState(cb);
    });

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
          if ($('#cfgSubject')) $('#cfgSubject').value = val;
          if ($('#cfgTitle')) $('#cfgTitle').value = val;
        } else if (lk === 'title') {
          let cleanSubj = val;
          if (/^Quiz kontrolny z\s+(.+)$/i.test(val)) {
            cleanSubj = val.replace(/^Quiz kontrolny z\s+/i, '');
          }
          if ($('#cfgSubject') && (!$('#cfgSubject').value || $('#cfgSubject').value === 'Kryptologia' || $('#cfgSubject').value === 'Quiz kontrolny z kryptologii')) {
            $('#cfgSubject').value = cleanSubj;
          }
          if ($('#cfgTitle')) $('#cfgTitle').value = cleanSubj;
        } else if (lk === 'version') {
          // The service version is defined only in version.php.
          state.configVersion = window.__APP_VERSION__;
          if ($('#cfgVersion')) $('#cfgVersion').value = window.__APP_VERSION__;
        } else if (lk === 'time_minutes') {
          $('#cfgTimeMinutes').value = val;
        } else if (lk === 'points_per_question') {
          $('#cfgPointsPerQ').value = val;
        } else if (lk === 'question_version') {
          $('#cfgQuestionVersion').value = val;
        } else if (lk === 'shuffle_questions') {
          const isY = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgShuffleQuestions');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'shuffle_answers') {
          const isY = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgShuffleAnswers');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_answers_in_summary') {
          const isY = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgShowSummary');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'block_repeat_ip') {
          const isY = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgBlockIp');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'block_repeat_student_id' || lk === 'block_repeat_student' || lk === 'block_student_id') {
          const isY = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgBlockStudentId');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'max_attempts_per_ip' || lk === 'attempts_per_ip' || lk === 'max_attempts' || lk === 'allowed_attempts_per_ip') {
          const attempts = parseInt(val, 10);
          if ($('#cfgMaxAttemptsPerIp')) $('#cfgMaxAttemptsPerIp').value = attempts > 0 ? attempts : 1;
        } else if (lk === 'maintenance_mode' || lk === 'maintenance' || lk === 'maintance_mode') {
          // Ignored: Maintenance mode is global for the entire service and not part of quiz configs
        } else if (lk === 'maintenance_image' || lk === 'maintance_image' || lk === 'maintenance_img') {
          // Ignored: Maintenance image is global for the entire service
        } else if (lk === 'allow_student_select_config' || lk === 'allow_student_config' || lk === 'student_select_config') {
          const isAllow = /^(1|true|yes|tak|y)$/i.test(val);
          const el = $('#cfgAllowStudentSelectConfig');
          if (el) { el.checked = isAllow; updateCheckboxCardState(el); }
        } else if (lk === 'show_description' || lk === 'show_quiz_info') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowDescription');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_test_dataset') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleTestDataset');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_question_randomization') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleQuestionRandomization');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_shuffle_answers') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleShuffleAnswers');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_ip_limit') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleIpLimit');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_index_limit') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleIndexLimit');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_grade_scale') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleGradeScale');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'show_rule_availability') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgShowRuleAvailability');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'allow_change_language' || lk === 'allow_language_change' || lk === 'enable_language_change') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgAllowChangeLanguage');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'password') {
          if ($('#cfgPassword')) $('#cfgPassword').value = val;
        } else if (lk === 'student_group' || lk === 'group') {
          if ($('#cfgStudentGroup')) $('#cfgStudentGroup').value = val;
        } else if (lk === 'lock_student_group' || lk === 'lock_group') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgLockStudentGroup');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'quiz_locked' || lk === 'test_locked' || lk === 'locked') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgQuizLocked');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'available_from' || lk === 'availability_from' || lk === 'date_from' || lk === 'start_date' || lk === 'valid_from') {
          const parsedDt = parseAvailabilityDateTime(val);
          if ($('#cfgAvailableFrom')) $('#cfgAvailableFrom').value = (parsedDt.valid && !parsedDt.empty) ? parsedDt.formatted : val;
          syncAvailabilityPickerFromText('cfgAvailableFrom', 'cfgAvailableFromPicker');
          updateAvailabilityBadge();
        } else if (lk === 'available_to' || lk === 'available_until' || lk === 'availability_to' || lk === 'date_to' || lk === 'end_date' || lk === 'valid_to' || lk === 'valid_until') {
          const parsedDt = parseAvailabilityDateTime(val);
          if ($('#cfgAvailableTo')) $('#cfgAvailableTo').value = (parsedDt.valid && !parsedDt.empty) ? parsedDt.formatted : val;
          syncAvailabilityPickerFromText('cfgAvailableTo', 'cfgAvailableToPicker');
          updateAvailabilityBadge();
        } else if (lk === 'uppercase_student_name' || lk === 'uppercase_name' || lk === 'student_name_uppercase') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgUppercaseStudentName');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
        } else if (lk === 'additional_questions_enabled') {
          const isY = /^(1|true|yes|tak|y|on)$/i.test(val);
          const el = $('#cfgAdditionalQuestionsEnabled');
          if (el) { el.checked = isY; updateCheckboxCardState(el); }
          updateAdditionalQuestionsPanelState();
        } else if (lk === 'additional_questions_multi') {
          const cnt = Math.max(0, parseInt(val, 10) || 0);
          if ($('#cfgAdditionalMultiCount')) $('#cfgAdditionalMultiCount').value = String(cnt);
        } else if (lk === 'additional_questions_single') {
          const cnt = Math.max(0, parseInt(val, 10) || 0);
          if ($('#cfgAdditionalSingleCount')) $('#cfgAdditionalSingleCount').value = String(cnt);
        } else if (lk === 'additional_questions_open') {
          const cnt = Math.max(0, parseInt(val, 10) || 0);
          if ($('#cfgAdditionalOpenCount')) $('#cfgAdditionalOpenCount').value = String(cnt);
        } else if (lk === 'description') {
          const descUnescaped = val.replace(/\\n/g, '\n');
          if ($('#cfgDescription')) $('#cfgDescription').value = descUnescaped;
        }
      } else if (section === 'stats_logging') {
        const isTrue = /^(1|true|yes|tak|y)$/i.test(val);
        const lk = key.toLowerCase();
        let el = $(`#log_${lk}`);
        if (!el) {
          const aliases = {
            'save_ip_address': '#log_save_ip',
            'save_total_score': '#log_save_points',
            'save_correct_incorrect_count': '#log_save_answers_breakdown',
            'save_modules_summary': '#log_save_modules_stats',
            'save_questions_text': '#log_save_detailed_questions',
            'save_user_answers': '#log_save_student_answers',
            'save_attempt_json': '#log_generate_attempt_json'
          };
          if (aliases[lk]) el = $(aliases[lk]);
        }
        if (el) {
          el.checked = isTrue;
          updateCheckboxCardState(el);
        }
      } else if (section === 'files') {
        const count = parseInt(val, 10);
        if (count > 0) {
          const canonical = getCanonicalFileName(key);
          parsedFiles[canonical] = count;
          if (state.files && !state.files.some(f => f.name.toLowerCase() === canonical.toLowerCase())) {
            state.files.push({
              name: canonical,
              format: canonical.endsWith('.txt') ? 'txt' : 'json',
              module: (canonical.match(/^([A-Za-z0-9]+)_/i) || ['', 'MOD'])[1].toUpperCase(),
              level: '3.0',
              count: 100
            });
          }
        }
      } else if (section === 'open_files') {
        const count = parseInt(val, 10);
        if (count > 0) {
          const canonical = getCanonicalFileName(key);
          parsedOpenFiles[canonical] = count;
          if (state.files && !state.files.some(f => f.name.toLowerCase() === canonical.toLowerCase())) {
            state.files.push({
              name: canonical,
              format: 'json',
              module: (canonical.match(/^([A-Za-z0-9]+)_/i) || ['', 'OPEN'])[1].toUpperCase(),
              level: '3.0',
              count: 100,
              is_open: true,
              typ: 'open'
            });
          }
        }
      } else if (section === 'modules') {
        const count = parseInt(val, 10);
        if (count > 0) {
          parsedModules[key.toUpperCase()] = count;
        }
      } else if (section === 'grades') {
        const gradeKey = key.replace('.', '');
        const gradeEl = $(`#grade_${gradeKey}`);
        if (gradeEl) gradeEl.value = val;
      }
    }

    if (Object.keys(parsedFiles).length > 0) {
      state.selectedCounts = parsedFiles;
      if ($('#cfgOmitFilesSection')) $('#cfgOmitFilesSection').checked = false;
    } else if (Object.keys(parsedModules).length > 0) {
      // Jeśli plik nie definiuje sekcji [files], lecz moduły [modules] - dobieramy pliki odpowiadające modułom
      for (const [mod, count] of Object.entries(parsedModules)) {
        const matchingFiles = state.files.filter((f) => f.module && f.module.toUpperCase() === mod);
        if (matchingFiles.length > 0) {
          const perLevel = Math.max(1, Math.floor(count / 3));
          const num = (mod === 'POLITYKA') ? '120' : '90';
          const f30 = matchingFiles.find(f => f.name.includes(`${num}_30_`)) || matchingFiles[0];
          const f40 = matchingFiles.find(f => f.name.includes(`${num}_40_`)) || (matchingFiles[1] || matchingFiles[0]);
          const f50 = matchingFiles.find(f => f.name.includes(`${num}_50_`)) || (matchingFiles[2] || matchingFiles[0]);
          if (f30) state.selectedCounts[f30.name] = perLevel;
          if (f40) state.selectedCounts[f40.name] = perLevel;
          if (f50) state.selectedCounts[f50.name] = count - 2 * perLevel;
        }
      }
      if ($('#cfgOmitFilesSection')) $('#cfgOmitFilesSection').checked = false;
    }

    state.selectedOpenCounts = parsedOpenFiles;

    updateMaintImagePreview($('#cfgMaintenanceImage') ? $('#cfgMaintenanceImage').value : 'UnderConstruction.png');
  }

  function getCanonicalFileName(name) {
    if (!name) return '';
    const clean = String(name).replace(/^(questions\/|\.\/questions\/|\/questions\/)/i, '').trim();
    if (state.files && state.files.length) {
      const found = state.files.find((f) => f.name.toLowerCase() === clean.toLowerCase());
      if (found) return found.name;
    }
    return clean;
  }

  function canonicalizeSelectedCounts() {
    if (!state.selectedCounts) return;
    const cleanCounts = {};
    for (const [k, v] of Object.entries(state.selectedCounts)) {
      const val = parseInt(v, 10) || 0;
      if (val > 0) {
        const canonical = getCanonicalFileName(k);
        cleanCounts[canonical] = Math.max(cleanCounts[canonical] || 0, val);
      }
    }
    state.selectedCounts = cleanCounts;
  }

  function wildcardToRegExp(pattern) {
    const escaped = pattern
      .replace(/[.+^${}()|[\]\\]/g, '\\$&')
      .replace(/\*/g, '.*')
      .replace(/\?/g, '.')
      .replace(/[-_]/g, '[-_]');
    return new RegExp(`^${escaped}$`, 'i');
  }

  async function loadFileList(pattern = '') {
    state.files = [];
    const queryParam = pattern ? `&pattern=${encodeURIComponent(pattern)}` : '';
    const queryParamFirst = pattern ? `?pattern=${encodeURIComponent(pattern)}` : '';

    // Próba 1: API save_config.php, quizz_server.py lub save_summary.php
    for (const endpoint of [
      `save_config.php?action=list_files${queryParam}`,
      `../save_summary.php?action=list_files${queryParam}`,
      `save_summary.php?action=list_files${queryParam}`,
      `api/files${queryParamFirst}`,
      'questions_manifest.json',
      '../questions_manifest.json'
    ]) {
      try {
        const sep = endpoint.includes('?') ? '&' : '?';
        const res = await fetch(`${endpoint}${sep}t=${Date.now()}`);
        if (!res.ok) continue;
        const data = await res.json();
        if (data && (data.jsonFiles || data.json_files || data.txtFiles || data.txt_files || data.files)) {
          let jsons = data.jsonFiles || data.json_files || (data.files ? data.files.filter((f) => f.format === 'json') : []);
          let txts = data.txtFiles || data.txt_files || (data.files ? data.files.filter((f) => f.format === 'txt') : []);

          if (pattern) {
            const re = wildcardToRegExp(pattern);
            jsons = jsons.filter((f) => re.test(f.name));
            txts = txts.filter((f) => re.test(f.name));
          }

          state.files = [...jsons, ...txts];
          canonicalizeSelectedCounts();
          if (state.files.length > 0 || !endpoint.includes('manifest')) {
            break;
          }
        }
      } catch (e) {
        // próbujemy kolejny endpoint
      }
    }

    // Fallback: jeśli serwer nie zwrócił plików, utwórz wpisy na podstawie wyboru w konfiguracji
    if (!state.files.length && Object.keys(state.selectedCounts).length > 0) {
      state.files = Object.keys(state.selectedCounts).map((name) => {
        const m = name.match(/^([A-Za-z0-9]+)/i);
        const mod = m ? m[1].toUpperCase() : I18n.t('configurator.badge_file', null, 'FILE');
        return {
          name,
          format: name.endsWith('.txt') ? 'txt' : 'json',
          module: mod,
          level: '3.0',
          count: 100
        };
      });
    }

    const detectedLabel = $('#detectedCountLabel');
    if (detectedLabel) {
      detectedLabel.textContent = state.files.length;
    }

    refreshLanguageFilters();
    updateCounters();
  }

  function fillLanguageSelect(sel, files, current) {
    if (!sel) return current;
    const langs = Array.from(new Set((files || []).map((f) => questionFileLanguage(f)))).sort((a, b) => {
      if (a === 'Unknown') return 1;
      if (b === 'Unknown') return -1;
      return a.localeCompare(b);
    });
    let html = `<option value="all">${escapeHtml(I18n.t('common.all', null, 'All'))}</option>`;
    for (const l of langs) {
      const label = (l === 'Unknown') ? I18n.t('common.unknown', null, 'Unknown') : l;
      html += `<option value="${escapeHtml(l)}">${escapeHtml(label)}</option>`;
    }
    sel.innerHTML = html;
    let value = current || 'all';
    if (value !== 'all' && !langs.includes(value)) value = 'all';
    sel.value = value;
    return value;
  }

  // Wypelnia listy wyboru jezyka: osobno dla plikow multi/single i open.
  // Domyslnie ustawione na "All", czyli pokazuja wszystko.
  function refreshLanguageFilters() {
    const all = state.files || [];
    const closedFiles = all.filter((f) => !isOpenQuestionFile(f));
    const openFiles = all.filter((f) => isOpenQuestionFile(f));
    state.closedLanguageFilter = fillLanguageSelect($('#closedLanguageFilter'), closedFiles, state.closedLanguageFilter);
    state.openLanguageFilter = fillLanguageSelect($('#openLanguageFilter'), openFiles, state.openLanguageFilter);
  }

  function getFilteredFiles() {
    return state.files.filter((f) => {
      if (isOpenQuestionFile(f)) return false;
      if (state.activeFilter === 'json' && f.format !== 'json') return false;
      if (state.activeFilter === 'txt' && f.format !== 'txt') return false;
      if (state.closedSourceFilter !== 'all' && normalizeSourceValue(f.source, 'exercises') !== state.closedSourceFilter) return false;
      if (state.closedLanguageFilter !== 'all' && questionFileLanguage(f) !== state.closedLanguageFilter) return false;
      const canonical = getCanonicalFileName(f.name);
      const isSel = (state.selectedCounts[canonical] || state.selectedCounts[f.name] || 0) > 0;
      if (state.activeFilter === 'selected' && !isSel) return false;
      if (state.searchQuery) {
        const matchName = f.name.toLowerCase().includes(state.searchQuery);
        const matchModule = (f.module || '').toLowerCase().includes(state.searchQuery);
        if (!matchName && !matchModule) return false;
      }
      return true;
    });
  }

  function updateCounters() {
    const closedFiles = state.files ? state.files.filter((f) => !isOpenQuestionFile(f)) : [];
    const totalAll = closedFiles.length;
    const totalJson = closedFiles.filter((f) => f.format === 'json').length;
    const totalTxt = closedFiles.filter((f) => f.format === 'txt').length;
    const totalSelected = Object.keys(state.selectedCounts || {}).filter((k) => (state.selectedCounts[k] || 0) > 0).length;

    const elAll = $('#countTabAll');
    if (elAll) elAll.textContent = totalAll;
    const elJson = $('#countTabJson');
    if (elJson) elJson.textContent = totalJson;
    const elTxt = $('#countTabTxt');
    if (elTxt) elTxt.textContent = totalTxt;
    const elSel = $('#countTabSelected');
    if (elSel) elSel.textContent = totalSelected;
  }

  let tableLastRowIdx = -1;

  function bindTableEvents() {
    const tbody = $('#filesTableBody');
    if (!tbody || tbody.__delegatedBound) return;
    tbody.__delegatedBound = true;

    // Obsługa zmiany checkboxa .file-select-cb
    tbody.addEventListener('change', (e) => {
      const cb = e.target.closest('.file-select-cb');
      if (cb) {
        const rawName = cb.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const batchInput = $('#batchCountInput');
        const defaultCount = Math.max(1, parseInt(batchInput ? batchInput.value : 2, 10) || 2);
        const currentCount = state.selectedCounts[fileName] || state.selectedCounts[rawName] || 0;
        const nextVal = cb.checked ? (currentCount > 0 ? currentCount : defaultCount) : 0;

        if (nextVal > 0) {
          state.selectedCounts[fileName] = nextVal;
        } else {
          delete state.selectedCounts[fileName];
          delete state.selectedCounts[rawName];
        }

        const row = cb.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', nextVal > 0);
          const stInput = row.querySelector('.stepper-input');
          if (stInput) stInput.value = nextVal;
        }

        if (state.activeFilter === 'selected') {
          renderFilesTable();
        }
        updateCalculations();
        markConfDirty();
      }
    });

    // Obsługa kliknięć w wiersze, przyciski +, -, preview
    tbody.addEventListener('click', (e) => {
      // 1. Przycisk minus (-)
      const btnDec = e.target.closest('.btn-dec');
      if (btnDec) {
        e.stopPropagation();
        const rawName = btnDec.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const current = state.selectedCounts[fileName] || state.selectedCounts[rawName] || 0;
        const next = Math.max(0, current - 1);

        if (next > 0) {
          state.selectedCounts[fileName] = next;
        } else {
          delete state.selectedCounts[fileName];
          delete state.selectedCounts[rawName];
        }

        const row = btnDec.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', next > 0);
          const cb = row.querySelector('.file-select-cb');
          if (cb) cb.checked = (next > 0);
          const stInput = row.querySelector('.stepper-input');
          if (stInput) stInput.value = next;
        }

        if (state.activeFilter === 'selected') {
          renderFilesTable();
        }
        updateCalculations();
        markConfDirty();
        return;
      }

      // 2. Przycisk plus (+)
      const btnInc = e.target.closest('.btn-inc');
      if (btnInc) {
        e.stopPropagation();
        const rawName = btnInc.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const fileObj = state.files.find((f) => f.name === fileName || f.name.toLowerCase() === fileName.toLowerCase());
        const maxQ = fileObj ? (fileObj.count || 100) : 100;
        const current = state.selectedCounts[fileName] || state.selectedCounts[rawName] || 0;
        const next = Math.min(maxQ, current + 1);
        state.selectedCounts[fileName] = next;

        const row = btnInc.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', next > 0);
          const cb = row.querySelector('.file-select-cb');
          if (cb) cb.checked = (next > 0);
          const stInput = row.querySelector('.stepper-input');
          if (stInput) stInput.value = next;
        }

        updateCalculations();
        markConfDirty();
        return;
      }

      // 3. Przycisk Podgląd
      const btnPrev = e.target.closest('.btn-preview');
      if (btnPrev) {
        e.stopPropagation();
        showFilePreview(btnPrev.dataset.file);
        return;
      }

      // 4. Kliknięcie wiersza tabeli
      const row = e.target.closest('tr');
      if (!row || !row.dataset.file) return;
      if (e.target.closest('input') || e.target.closest('button') || e.target.closest('.stepper')) return;

      const rawName = row.dataset.file;
      const fName = getCanonicalFileName(rawName);
      const batchInput = $('#batchCountInput');
      const defaultPerQ = batchInput ? parseInt(batchInput.value, 10) || 2 : 2;
      const allRows = Array.from(tbody.querySelectorAll('tr'));
      const idx = allRows.indexOf(row);

      if (e.shiftKey && tableLastRowIdx >= 0) {
        const start = Math.min(tableLastRowIdx, idx);
        const end = Math.max(tableLastRowIdx, idx);
        for (let i = start; i <= end; i++) {
          const targetRaw = allRows[i].dataset.file;
          const targetName = getCanonicalFileName(targetRaw);
          if (targetName) state.selectedCounts[targetName] = defaultPerQ;
        }
        renderFilesTable();
      } else {
        const cur = state.selectedCounts[fName] || state.selectedCounts[rawName] || 0;
        const next = cur > 0 ? 0 : defaultPerQ;
        if (next > 0) {
          state.selectedCounts[fName] = next;
        } else {
          delete state.selectedCounts[fName];
          delete state.selectedCounts[rawName];
        }
        tableLastRowIdx = idx;

        row.classList.toggle('is-selected', next > 0);
        const cb = row.querySelector('.file-select-cb');
        if (cb) cb.checked = (next > 0);
        const stInput = row.querySelector('.stepper-input');
        if (stInput) stInput.value = next;

        if (state.activeFilter === 'selected') {
          renderFilesTable();
        }
      }
      updateCalculations();
      markConfDirty();
    });

    // Obsługa wpisywania do stepper-input
    tbody.addEventListener('input', (e) => {
      const input = e.target.closest('.stepper-input');
      if (input) {
        const rawName = input.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const fileObj = state.files.find((f) => f.name === fileName || f.name.toLowerCase() === fileName.toLowerCase());
        const maxQ = fileObj ? (fileObj.count || 100) : 100;
        let val = parseInt(input.value, 10);
        if (isNaN(val) || val < 0) val = 0;
        if (val > maxQ) val = maxQ;
        if (val > 0) {
          state.selectedCounts[fileName] = val;
        } else {
          delete state.selectedCounts[fileName];
          delete state.selectedCounts[rawName];
        }

        const row = input.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', val > 0);
          const cb = row.querySelector('.file-select-cb');
          if (cb) cb.checked = (val > 0);
        }
        if (state.activeFilter === 'selected') {
          renderFilesTable();
        }
        updateCalculations();
        markConfDirty();
      }
    });
  }

  function renderFilesTable() {
    const tbody = $('#filesTableBody');
    if (!tbody) return;
    const files = getFilteredFiles();
    updateCounters();

    const selectAllCb = $('#selectAllCheckbox');
    if (selectAllCb) {
      selectAllCb.checked = files.length > 0 && files.every((f) => {
        const canonical = getCanonicalFileName(f.name);
        return (state.selectedCounts[canonical] || state.selectedCounts[f.name] || 0) > 0;
      });
    }

    // Pasek statusu widocznych plików
    const totalCount = state.files ? state.files.length : 0;
    const totalSelected = Object.keys(state.selectedCounts || {}).filter((k) => (state.selectedCounts[k] || 0) > 0).length;
    const lblVis = $('#lblVisibleCount');
    if (lblVis) lblVis.textContent = files.length;
    const lblTot = $('#lblTotalCount');
    if (lblTot) lblTot.textContent = totalCount;
    const lblSel = $('#lblSelectedCountInfo');
    if (lblSel) lblSel.textContent = I18n.t('configurator.selected_files_info', {count: totalSelected}, `${totalSelected} selected for test`);
    const lblFilter = $('#lblActiveFilterInfo');
    if (lblFilter) {
      const parts = [];
      if (state.activeFilter === 'json') parts.push(I18n.t('configurator.tab_only_json', null, 'JSON only'));
      else if (state.activeFilter === 'txt') parts.push(I18n.t('configurator.tab_only_txt', null, 'TXT only'));
      else if (state.activeFilter === 'selected') parts.push(I18n.t('configurator.tab_selected', null, 'Selected'));
      if (state.closedSourceFilter === 'lectures') parts.push(I18n.t('configurator.source_lectures', null, 'L - LECTURES'));
      else if (state.closedSourceFilter === 'exercises') parts.push(I18n.t('configurator.source_exercises', null, 'E - EXERCISES'));
      if (state.searchQuery) parts.push(I18n.t('configurator.filter_search_prefix', null, 'search') + `: "${state.searchQuery}"`);
      if (parts.length > 0) {
        lblFilter.textContent = I18n.t('configurator.active_filter_label', {filter: parts.join(', ')}, `Active filter: ${parts.join(', ')}`);
        lblFilter.style.display = 'block';
      } else {
        lblFilter.textContent = '';
        lblFilter.style.display = 'none';
      }
    }

    if (!files.length) {
      tbody.innerHTML = '<tr><td colspan="12" style="text-align:center;padding:24px;color:var(--muted)">' + escapeHtml(I18n.t('configurator.no_matching_files', null, 'No files matching the selected criteria.')) + '</td></tr>';
      bindTableEvents();
      renderOpenFilesTable();
      return;
    }

    tbody.innerHTML = files.map((file, idx) => {
      const canonicalName = getCanonicalFileName(file.name);
      const count = state.selectedCounts[canonicalName] || state.selectedCounts[file.name] || 0;
      const isSelected = count > 0;
      const isJson = file.format === 'json';
      const maxCount = file.count || 100;
      const shortName = file.nazwa_skrocona || file.module || '-';
      const fullName = file.nazwa_pelna || file.name;
      const ver = file.wersja ? `v${file.wersja}` : 'v1.0.0';
      const dt = file.data ? file.data : '';
      const languageBadge = renderLanguageBadgeHtml(file);
      const nameCellHtml = state.closedShowOnlyFilename
        ? `${languageBadge}<code>${escapeHtml(file.name)}</code>`
        : `${languageBadge}<strong>${escapeHtml(fullName)}</strong>
            <div style="font-size:0.75rem;color:var(--muted);margin-top:2px">
              <code>${escapeHtml(file.name)}</code>${dt ? ' &bull; ' + escapeHtml(I18n.t('common.date_label', null, 'Date:')) + ' ' + escapeHtml(dt) : ''}
            </div>`;

      return `
        <tr class="${isSelected ? 'is-selected' : ''}" data-file="${escapeHtml(file.name)}" style="cursor:pointer">
          <td style="text-align:center">
            <input type="checkbox" class="file-select-cb" data-file="${escapeHtml(file.name)}" ${isSelected ? 'checked' : ''}>
          </td>
          <td style="text-align:center;color:var(--muted);font-size:0.82rem;font-weight:600">${idx + 1}</td>
          <td>${nameCellHtml}</td>
          <td><span class="tag-badge ${isJson ? 'tag-json' : 'tag-txt'}">${isJson ? 'JSON' : 'TXT'}</span></td>
          <td style="text-align:center">${renderLanguageColumnHtml(file)}</td>
          <td style="text-align:center">${renderSourceBadgeHtml(file.source)}</td>
          <td style="text-align:center">${renderQuestionTypeBadgeHtml(file)}</td>
          <td>
            <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:700;padding:2px 6px;border-radius:0 !important">${escapeHtml(shortName)}</span>
            <span class="badge" style="background:#f1f5f9;color:#475569;font-size:0.72rem;margin-left:4px;padding:2px 4px;border-radius:0 !important">${escapeHtml(ver)}</span>
          </td>
          <td>${escapeHtml(file.level || '-')}</td>
          <td>${file.count || 100}</td>
          <td>
            <div class="stepper">
              <button type="button" class="stepper-btn btn-dec" data-file="${escapeHtml(file.name)}">-</button>
              <input type="number" class="stepper-input" data-file="${escapeHtml(file.name)}" min="0" max="${maxCount}" value="${count}">
              <button type="button" class="stepper-btn btn-inc" data-file="${escapeHtml(file.name)}">+</button>
            </div>
          </td>
          <td style="text-align:center">
            <button type="button" class="btn btn-ghost btn-sm btn-preview" data-file="${escapeHtml(file.name)}">${escapeHtml(I18n.t('configurator.preview_btn', null, 'Preview'))}</button>
          </td>
        </tr>
      `;
    }).join('');

    bindTableEvents();
    renderOpenFilesTable();
  }

  function getFilteredOpenFiles() {
    return (state.files || []).filter((f) => {
      if (!isOpenQuestionFile(f)) return false;
      if (state.openSourceFilter !== 'all' && normalizeSourceValue(f.source, 'exercises') !== state.openSourceFilter) return false;
      if (state.openLanguageFilter !== 'all' && questionFileLanguage(f) !== state.openLanguageFilter) return false;
      const canonical = getCanonicalFileName(f.name);
      const isSel = (state.selectedOpenCounts[canonical] || state.selectedOpenCounts[f.name] || 0) > 0;
      if (state.activeOpenFilter === 'selected' && !isSel) return false;
      if (state.openSearchQuery) {
        const q = state.openSearchQuery;
        const matchName = (f.name || '').toLowerCase().includes(q);
        const matchModule = (f.module || '').toLowerCase().includes(q);
        const matchShort = (f.nazwa_skrocona || f.short_name || '').toLowerCase().includes(q);
        const matchFull = (f.nazwa_pelna || f.full_name || '').toLowerCase().includes(q);
        if (!matchName && !matchModule && !matchShort && !matchFull) return false;
      }
      return true;
    });
  }

  function updateOpenStatusUi(visibleOpenFiles) {
    const allOpenFiles = state.files ? state.files.filter(isOpenQuestionFile) : [];
    const totalAll = allOpenFiles.length;
    const totalSelected = Object.keys(state.selectedOpenCounts || {}).filter((k) => (state.selectedOpenCounts[k] || 0) > 0).length;
    const visible = Array.isArray(visibleOpenFiles) ? visibleOpenFiles : getFilteredOpenFiles();

    const elAll = $('#countOpenTabAll');
    if (elAll) elAll.textContent = totalAll;
    const elSel = $('#countOpenTabSelected');
    if (elSel) elSel.textContent = totalSelected;

    const countLabel = $('#lblOpenFilesCount');
    if (countLabel) countLabel.textContent = `${totalAll} ` + (totalAll === 1 ? I18n.t('common.file', null, 'file') : I18n.t('configurator.files_count_unit', null, 'files'));

    const lblVis = $('#lblOpenVisibleCount');
    if (lblVis) lblVis.textContent = visible.length;
    const lblTot = $('#lblOpenTotalCount');
    if (lblTot) lblTot.textContent = totalAll;
    const lblSelInfo = $('#lblOpenSelectedCountInfo');
    if (lblSelInfo) lblSelInfo.textContent = I18n.t('configurator.selected_files_info', {count: totalSelected}, `${totalSelected} selected for test`);

    const lblFilter = $('#lblOpenActiveFilterInfo');
    if (lblFilter) {
      const parts = [];
      if (state.activeOpenFilter === 'selected') parts.push(I18n.t('configurator.tab_selected', null, 'Selected'));
      if (state.openSourceFilter === 'lectures') parts.push(I18n.t('configurator.source_lectures', null, 'L - LECTURES'));
      else if (state.openSourceFilter === 'exercises') parts.push(I18n.t('configurator.source_exercises', null, 'E - EXERCISES'));
      if (state.openSearchQuery) parts.push(I18n.t('configurator.filter_search_prefix', null, 'search') + `: "${state.openSearchQuery}"`);
      if (parts.length > 0) {
        lblFilter.textContent = I18n.t('configurator.active_filter_label', {filter: parts.join(', ')}, `Active filter: ${parts.join(', ')}`);
        lblFilter.style.display = 'block';
      } else {
        lblFilter.textContent = '';
        lblFilter.style.display = 'none';
      }
    }

    const selectAllCb = $('#selectAllOpenCheckbox');
    if (selectAllCb) {
      selectAllCb.checked = visible.length > 0 && visible.every((f) => {
        const canonical = getCanonicalFileName(f.name);
        return (state.selectedOpenCounts[canonical] || state.selectedOpenCounts[f.name] || 0) > 0;
      });
    }
  }

  function bindOpenTableEvents() {
    const tbody = $('#openFilesTableBody');
    if (!tbody || tbody.__delegatedBound) return;
    tbody.__delegatedBound = true;

    tbody.addEventListener('change', (e) => {
      const cb = e.target.closest('.open-file-select-cb');
      if (cb) {
        const rawName = cb.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const batchInput = $('#openBatchCountInput');
        const defaultCount = Math.max(1, parseInt(batchInput ? batchInput.value : 1, 10) || 1);
        const currentCount = state.selectedOpenCounts[fileName] || state.selectedOpenCounts[rawName] || 0;
        const nextVal = cb.checked ? (currentCount > 0 ? currentCount : defaultCount) : 0;

        if (nextVal > 0) {
          state.selectedOpenCounts[fileName] = nextVal;
        } else {
          delete state.selectedOpenCounts[fileName];
          delete state.selectedOpenCounts[rawName];
        }

        const row = cb.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', nextVal > 0);
          const stInput = row.querySelector('.open-stepper-input');
          if (stInput) stInput.value = nextVal;
        }

        if (state.activeOpenFilter === 'selected') {
          renderOpenFilesTable();
        } else {
          updateOpenStatusUi();
        }
        updateCalculations();
        markConfDirty();
      }
    });

    tbody.addEventListener('click', (e) => {
      const btnDec = e.target.closest('.btn-open-dec');
      if (btnDec) {
        e.stopPropagation();
        const rawName = btnDec.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const current = state.selectedOpenCounts[fileName] || state.selectedOpenCounts[rawName] || 0;
        const next = Math.max(0, current - 1);

        if (next > 0) {
          state.selectedOpenCounts[fileName] = next;
        } else {
          delete state.selectedOpenCounts[fileName];
          delete state.selectedOpenCounts[rawName];
        }

        const row = btnDec.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', next > 0);
          const cb = row.querySelector('.open-file-select-cb');
          if (cb) cb.checked = next > 0;
          const stInput = row.querySelector('.open-stepper-input');
          if (stInput) stInput.value = next;
        }

        if (state.activeOpenFilter === 'selected') {
          renderOpenFilesTable();
        } else {
          updateOpenStatusUi();
        }
        updateCalculations();
        markConfDirty();
        return;
      }

      const btnInc = e.target.closest('.btn-open-inc');
      if (btnInc) {
        e.stopPropagation();
        const rawName = btnInc.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const f = state.files.find(item => item.name === fileName || item.name === rawName);
        const maxCount = f ? (f.count || 100) : 100;
        const current = state.selectedOpenCounts[fileName] || state.selectedOpenCounts[rawName] || 0;
        const next = Math.min(maxCount, current + 1);

        state.selectedOpenCounts[fileName] = next;

        const row = btnInc.closest('tr');
        if (row) {
          row.classList.add('is-selected');
          const cb = row.querySelector('.open-file-select-cb');
          if (cb) cb.checked = true;
          const stInput = row.querySelector('.open-stepper-input');
          if (stInput) stInput.value = next;
        }

        updateOpenStatusUi();
        updateCalculations();
        markConfDirty();
        return;
      }

      const btnPrev = e.target.closest('.btn-preview');
      if (btnPrev) {
        e.stopPropagation();
        const rawName = btnPrev.dataset.file;
        showFilePreview(rawName);
        return;
      }

      const row = e.target.closest('tr');
      if (row && !e.target.closest('input, button, a')) {
        const cb = row.querySelector('.open-file-select-cb');
        if (cb) {
          cb.checked = !cb.checked;
          cb.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
    });

    tbody.addEventListener('input', (e) => {
      const input = e.target.closest('.open-stepper-input');
      if (input) {
        const rawName = input.dataset.file;
        const fileName = getCanonicalFileName(rawName);
        const f = state.files.find(item => item.name === fileName || item.name === rawName);
        const maxCount = f ? (f.count || 100) : 100;
        let val = parseInt(input.value, 10);
        if (isNaN(val) || val < 0) val = 0;
        if (val > maxCount) val = maxCount;
        input.value = val;

        if (val > 0) {
          state.selectedOpenCounts[fileName] = val;
        } else {
          delete state.selectedOpenCounts[fileName];
          delete state.selectedOpenCounts[rawName];
        }

        const row = input.closest('tr');
        if (row) {
          row.classList.toggle('is-selected', val > 0);
          const cb = row.querySelector('.open-file-select-cb');
          if (cb) cb.checked = val > 0;
        }

        if (state.activeOpenFilter === 'selected') {
          renderOpenFilesTable();
        } else {
          updateOpenStatusUi();
        }
        updateCalculations();
        markConfDirty();
      }
    });
  }

  function renderOpenFilesTable() {
    const tbody = $('#openFilesTableBody');
    if (!tbody) return;
    const allOpenCount = (state.files || []).filter(isOpenQuestionFile).length;
    const openFiles = getFilteredOpenFiles();
    updateOpenStatusUi(openFiles);

    if (!openFiles.length) {
      const emptyMsg = allOpenCount > 0
        ? I18n.t('configurator.no_matching_files', null, 'No files matching the selected criteria.')
        : I18n.t('configurator.no_open_files', null, 'No open question files detected in questions/. You can create them in the Editor.');
      tbody.innerHTML = '<tr><td colspan="11" style="text-align:center;padding:24px;color:var(--muted)">' + escapeHtml(emptyMsg) + '</td></tr>';
      bindOpenTableEvents();
      return;
    }

    tbody.innerHTML = openFiles.map((file, idx) => {
      const canonicalName = getCanonicalFileName(file.name);
      const count = state.selectedOpenCounts[canonicalName] || state.selectedOpenCounts[file.name] || 0;
      const isSelected = count > 0;
      const maxCount = file.count || 100;
      const shortName = file.nazwa_skrocona || file.module || 'OPEN';
      const fullName = file.nazwa_pelna || file.name;
      const ver = file.wersja ? `v${file.wersja}` : 'v1.0.0';
      const dt = file.data ? file.data : '';
      const languageBadge = renderLanguageBadgeHtml(file);
      const nameCellHtml = state.openShowOnlyFilename
        ? `${languageBadge}<code>${escapeHtml(file.name)}</code>`
        : `${languageBadge}<strong>${escapeHtml(fullName)}</strong>
            <div style="font-size:0.75rem;color:var(--muted);margin-top:2px">
              <code>${escapeHtml(file.name)}</code>${dt ? ' &bull; ' + escapeHtml(I18n.t('common.date_label', null, 'Date:')) + ' ' + escapeHtml(dt) : ''}
            </div>`;

      return `
        <tr class="${isSelected ? 'is-selected' : ''}" data-file="${escapeHtml(file.name)}" style="cursor:pointer">
          <td style="text-align:center">
            <input type="checkbox" class="open-file-select-cb" data-file="${escapeHtml(file.name)}" ${isSelected ? 'checked' : ''}>
          </td>
          <td style="text-align:center;color:var(--muted);font-size:0.82rem;font-weight:600">${idx + 1}</td>
          <td>${nameCellHtml}</td>
          <td><span class="tag-badge tag-json">JSON</span></td>
          <td style="text-align:center">${renderLanguageColumnHtml(file)}</td>
          <td style="text-align:center">${renderSourceBadgeHtml(file.source)}</td>
          <td>
            <span class="badge" style="background:#f3e8ff;color:#6b21a8;font-weight:700;padding:2px 6px;border-radius:0 !important">${escapeHtml(shortName)}</span>
            <span class="badge" style="background:#f1f5f9;color:#475569;font-size:0.72rem;margin-left:4px;padding:2px 4px;border-radius:0 !important">${escapeHtml(ver)}</span>
          </td>
          <td><span class="badge" style="background:#fae8ff;color:#86198f;font-weight:700;padding:2px 6px;border-radius:0 !important">${escapeHtml(I18n.t('editor.badge_open', null, 'Open'))}</span></td>
          <td>${file.count || 100}</td>
          <td>
            <div class="stepper">
              <button type="button" class="stepper-btn btn-open-dec" data-file="${escapeHtml(file.name)}">-</button>
              <input type="number" class="stepper-input open-stepper-input" data-file="${escapeHtml(file.name)}" min="0" max="${maxCount}" value="${count}">
              <button type="button" class="stepper-btn btn-open-inc" data-file="${escapeHtml(file.name)}">+</button>
            </div>
          </td>
          <td style="text-align:center">
            <button type="button" class="btn btn-ghost btn-sm btn-preview" data-file="${escapeHtml(file.name)}">${escapeHtml(I18n.t('configurator.preview_btn', null, 'Preview'))}</button>
          </td>
        </tr>
      `;
    }).join('');

    bindOpenTableEvents();
  }

  function updateCurrentConfigInDropdown(totalQuestions, selectedFilesCount) {
    const sel = $('#serverConfigSelect');
    if (!sel) return;
    const current = state.currentLoadedFilename || state.activeConfigName || 'quizz.conf';
    const opt = Array.from(sel.options).find(o => o.value.toLowerCase() === current.toLowerCase());
    if (opt) {
      const isAct = current.toLowerCase() === (state.activeConfigName || '').toLowerCase();
      const statusText = isAct ? I18n.t('configurator.status_active', null, 'active') : I18n.t('configurator.status_inactive', null, 'inactive');
      const subj = ($('#cfgSubject') ? $('#cfgSubject').value.trim() : '') || 'Kryptologia';
      const dirtyTag = state.isDirty ? ' (' + I18n.t('common.unsaved_changes', null, 'unsaved changes') + ')' : '';

      let poolInSelectedFiles = 0;
      if (state.selectedCounts && state.files) {
        for (const [fname, cnt] of Object.entries(state.selectedCounts)) {
          if (parseInt(cnt, 10) > 0) {
            const f = state.files.find(file => file.name.toLowerCase() === fname.toLowerCase());
            poolInSelectedFiles += (f && f.count) ? f.count : parseInt(cnt, 10);
          }
        }
      }
      if (state.selectedOpenCounts && state.files) {
        for (const [fname, cnt] of Object.entries(state.selectedOpenCounts)) {
          if (parseInt(cnt, 10) > 0) {
            const f = state.files.find(file => file.name.toLowerCase() === fname.toLowerCase());
            poolInSelectedFiles += (f && f.count) ? f.count : parseInt(cnt, 10);
          }
        }
      }

      let qInfo = `${totalQuestions} ` + I18n.t('quizz.questions_unit', null, 'questions');
      if (poolInSelectedFiles > totalQuestions) {
        qInfo = `${totalQuestions} ` + I18n.t('quizz.questions_unit', null, 'questions') + ` (` + I18n.t('configurator.col_pool', null, 'pool') + `: ${poolInSelectedFiles})`;
      }
      opt.textContent = `${current} - ${subj} (${qInfo}), ${statusText}${dirtyTag}`;
    }
  }

  function updateCalculations() {
    if (state.selectedCounts) {
      for (const [k, v] of Object.entries(state.selectedCounts)) {
        if ((parseInt(v, 10) || 0) <= 0) {
          delete state.selectedCounts[k];
        }
      }
    }
    if (state.selectedOpenCounts) {
      for (const [k, v] of Object.entries(state.selectedOpenCounts)) {
        if ((parseInt(v, 10) || 0) <= 0) {
          delete state.selectedOpenCounts[k];
        }
      }
    }

    let selectedFilesCount = 0;
    let totalQuestions = 0;
    const shouldOmitFiles = $('#cfgOmitFilesSection') && $('#cfgOmitFilesSection').checked;

    if (!shouldOmitFiles) {
      for (const [name, count] of Object.entries(state.selectedCounts || {})) {
        const c = parseInt(count, 10) || 0;
        if (c > 0) {
          selectedFilesCount += 1;
          totalQuestions += c;
        }
      }
      for (const [name, count] of Object.entries(state.selectedOpenCounts || {})) {
        const c = parseInt(count, 10) || 0;
        if (c > 0) {
          selectedFilesCount += 1;
          totalQuestions += c;
        }
      }
    }

    const pointsPerQEl = $('#cfgPointsPerQ');
    const pointsPerQ = Math.max(0.1, parseFloat(pointsPerQEl ? pointsPerQEl.value : 2) || 2);
    const maxPoints = totalQuestions * pointsPerQ;
    const timeMinEl = $('#cfgTimeMinutes');
    const timeMinutes = Math.max(0, parseInt(timeMinEl ? timeMinEl.value : 0, 10) || 0);

    // Przeliczenia ocen
    const grades = {
      '20': ($('#grade_20') ? $('#grade_20').value : '0').trim(),
      '30': ($('#grade_30') ? $('#grade_30').value : '50%').trim(),
      '35': ($('#grade_35') ? $('#grade_35').value : '60%').trim(),
      '40': ($('#grade_40') ? $('#grade_40').value : '70%').trim(),
      '45': ($('#grade_45') ? $('#grade_45').value : '80%').trim(),
      '50': ($('#grade_50') ? $('#grade_50').value : '90%').trim()
    };

    let passPoints = 0;
    let passPercentText = '50%';
    const ptsUnit = I18n.t('quizz.points_unit', null, 'pts');

    for (const [k, raw] of Object.entries(grades)) {
      let thresh = 0;
      let pct = 0;
      if (raw.endsWith('%')) {
        const num = parseFloat(raw.slice(0, -1)) || 0;
        thresh = (maxPoints * num) / 100;
        pct = num;
      } else {
        thresh = parseFloat(raw) || 0;
        pct = maxPoints > 0 ? (thresh / maxPoints) * 100 : 0;
      }

      const calcEl = $(`#calc_${k}`);
      if (calcEl) calcEl.textContent = `${thresh.toFixed(2)} ${ptsUnit}`;
      const pctEl = $(`#pct_${k}`);
      if (pctEl) pctEl.textContent = `${pct.toFixed(0)}%`;

      if (k === '30') {
        passPoints = thresh;
        passPercentText = `${pct.toFixed(0)}% ` + I18n.t('configurator.metric_pass_pct_suffix', null, 'of maximum');
      }
    }

    // Metryki - bezpieczna i natychmiastowa aktualizacja
    const mf = $('#metricFiles');
    if (mf) mf.textContent = selectedFilesCount;
    const mfSub = $('#metricFilesSub');
    if (mfSub) mfSub.textContent = I18n.t('configurator.metric_files_sub', {total: state.files ? state.files.length : 0});

    const mq = $('#metricQuestions');
    if (mq) mq.textContent = totalQuestions;
    const mqSub = $('#metricQuestionsSub');
    if (mqSub) mqSub.textContent = I18n.t('configurator.metric_questions_sub', {count: totalQuestions});

    const mp = $('#metricMaxPoints');
    if (mp) mp.textContent = `${maxPoints.toFixed(1)} ${ptsUnit}`;
    const mpPerQ = $('#metricPointsPerQ');
    if (mpPerQ) mpPerQ.textContent = `${pointsPerQ} ${ptsUnit}`;

    const mPass = $('#metricPassPoints');
    if (mPass) mPass.textContent = `${passPoints.toFixed(1)} ${ptsUnit}`;
    const mPassPct = $('#metricPassPercent');
    if (mPassPct) mPassPct.textContent = passPercentText;

    const mTime = $('#metricTime');
    const mTimeSub = $('#metricTimePerQ');
    if (mTime) {
      if (timeMinutes > 0 && totalQuestions > 0) {
        const secPerQ = Math.round((timeMinutes * 60) / totalQuestions);
        mTime.textContent = `${timeMinutes} min`;
        if (mTimeSub) mTimeSub.textContent = I18n.t('configurator.metric_time_per_q', {sec: secPerQ}, `approx. ${secPerQ}s per question`);
      } else if (timeMinutes === 0) {
        mTime.textContent = I18n.t('configurator.time_no_limit', null, 'no limit');
        if (mTimeSub) mTimeSub.textContent = I18n.t('configurator.time_no_limit_hint', null, 'no time limit');
      } else {
        mTime.textContent = `${timeMinutes} min`;
        if (mTimeSub) mTimeSub.textContent = '-';
      }
    }

    const subjVal = ($('#cfgSubject') ? $('#cfgSubject').value.trim() : '') || 'Kryptologia';
    const verVal = state.configVersion || ($('#cfgVersion') ? $('#cfgVersion').value.trim() : '') || window.__APP_VERSION__;
    if ($('#cfgTitle')) $('#cfgTitle').value = subjVal;
    if ($('#topSubject')) $('#topSubject').textContent = subjVal;
    if ($('#topVersion')) $('#topVersion').textContent = /^version\s+/i.test(verVal) || /^wersja\s+/i.test(verVal) ? verVal : I18n.t('configurator.top_version_label', {version: verVal}, `Version ${verVal}`);

    updateMaintenanceVisuals(state.isGlobalMaintenance);

    // Zsynchronizuj stan zaznacz wszystkie (selectAllCheckbox)
    const selectAllCb = $('#selectAllCheckbox');
    if (selectAllCb) {
      const visible = getFilteredFiles();
      selectAllCb.checked = visible.length > 0 && visible.every((f) => {
        const canonical = getCanonicalFileName(f.name);
        return (state.selectedCounts[canonical] || state.selectedCounts[f.name] || 0) > 0;
      });
    }

    // Aktualizacja liczników zakładek
    updateCounters();
    const lblSel = $('#lblSelectedCountInfo');
    if (lblSel) lblSel.textContent = I18n.t('configurator.selected_files_info', {count: selectedFilesCount}, `${selectedFilesCount} selected for test`);

    // Aktualizacja dostępności pól dodatkowych pytań w zależności od kategorii wybranych w quizie
    updateAdditionalQuestionsPanelState();

    // Podgląd pliku .conf
    generateConfPreview();

    // Aktualizacja etykiety w liście wyboru konfiguracji z serwera
    updateCurrentConfigInDropdown(totalQuestions, selectedFilesCount);

    // Diagnostyka stanu konfiguratora
    window.__quizConfigState = state;
  }

  function updateMaintenanceVisuals(isMaint) {
    const topBtn = $('#btnToggleMaintenanceTop');
    const topLbl = $('#lblMaintenanceTop');
    const inlineBtn = $('#btnToggleMaintenanceInline');
    const statusDot = $('#maintStatusDot');
    const selectEl = $('#cfgMaintenanceMode');

    if (selectEl) {
      if (selectEl.type === 'checkbox') {
        if (selectEl.checked !== Boolean(isMaint)) {
          selectEl.checked = Boolean(isMaint);
        }
        updateCheckboxCardState(selectEl);
      } else {
        selectEl.value = isMaint ? 'yes' : 'no';
      }
    }

    if (isMaint) {
      if (topBtn) {
        topBtn.classList.add('is-active');
        topBtn.style.background = '#fef2f2';
        topBtn.style.color = '#991b1b';
        topBtn.style.borderColor = '#fecaca';
        topBtn.title = I18n.t('configurator.maint_active_title', null, 'Maintenance mode is ACTIVE (students see technical break page). Click to disable.');
      }
      if (topLbl) topLbl.textContent = I18n.t('configurator.maint_on', null, 'ENABLED');
      if (statusDot) statusDot.style.background = '#ef4444';
      if (inlineBtn) {
        inlineBtn.textContent = I18n.t('configurator.opt_maintenance_mode_title', null, 'Maintenance mode') + ': ' + I18n.t('configurator.maint_on', null, 'ENABLED');
        inlineBtn.className = 'btn btn-sm btn-dark';
        inlineBtn.style.background = '#991b1b';
        inlineBtn.style.color = '#ffffff';
      }
    } else {
      if (topBtn) {
        topBtn.classList.remove('is-active');
        topBtn.style.background = '#f0fdf4';
        topBtn.style.color = '#166534';
        topBtn.style.borderColor = '#bbf7d0';
        topBtn.title = I18n.t('configurator.btn_maint_title');
      }
      if (topLbl) topLbl.textContent = I18n.t('configurator.maint_off', null, 'DISABLED');
      if (statusDot) statusDot.style.background = '#10b981';
      if (inlineBtn) {
        inlineBtn.textContent = I18n.t('configurator.opt_maintenance_mode_title', null, 'Maintenance mode') + ': ' + I18n.t('configurator.maint_off', null, 'DISABLED');
        inlineBtn.className = 'btn btn-sm btn-ghost';
        inlineBtn.style.background = '';
        inlineBtn.style.color = '';
      }
    }
  }

  function generateConfText(omitFiles = false, explicitTargetFilename = '') {
    const shouldOmitFiles = omitFiles || ($('#cfgOmitFilesSection') && $('#cfgOmitFilesSection').checked);
    const subject = $('#cfgSubject') ? $('#cfgSubject').value.trim() : ($('#cfgTitle') ? $('#cfgTitle').value.trim() : '');
    const version = state.configVersion || ($('#cfgVersion') ? $('#cfgVersion').value.trim() : '') || window.__APP_VERSION__;
    const rawTime = parseInt($('#cfgTimeMinutes').value, 10);
    const timeMin = isNaN(rawTime) ? 0 : rawTime;
    const rawPts = parseFloat($('#cfgPointsPerQ').value);
    const pointsPerQ = isNaN(rawPts) ? 0 : rawPts;
    const qVersion = $('#cfgQuestionVersion').value;
    const shuffleQ = ($('#cfgShuffleQuestions') && $('#cfgShuffleQuestions').checked) ? 'yes' : 'no';
    const shuffleA = ($('#cfgShuffleAnswers') && $('#cfgShuffleAnswers').checked) ? 'yes' : 'no';
    const showSummary = ($('#cfgShowSummary') && $('#cfgShowSummary').checked) ? 'yes' : 'no';
    const blockIp = ($('#cfgBlockIp') && $('#cfgBlockIp').checked) ? 'yes' : 'no';
    const blockStudent = ($('#cfgBlockStudentId') && $('#cfgBlockStudentId').checked) ? 'yes' : 'no';
    const maxAttempts = parseInt($('#cfgMaxAttemptsPerIp') ? $('#cfgMaxAttemptsPerIp').value : 1, 10) || 1;
    const allowStudent = ($('#cfgAllowStudentSelectConfig') && $('#cfgAllowStudentSelectConfig').checked) ? 'yes' : 'no';
    const showDesc = ($('#cfgShowDescription') && $('#cfgShowDescription').checked) ? 'yes' : 'no';
    const showRuleTestDataset = ($('#cfgShowRuleTestDataset') && $('#cfgShowRuleTestDataset').checked) ? 'on' : 'off';
    const showRuleQuestionRandomization = ($('#cfgShowRuleQuestionRandomization') && $('#cfgShowRuleQuestionRandomization').checked) ? 'on' : 'off';
    const showRuleShuffleAnswers = ($('#cfgShowRuleShuffleAnswers') && $('#cfgShowRuleShuffleAnswers').checked) ? 'on' : 'off';
    const showRuleIpLimit = ($('#cfgShowRuleIpLimit') && $('#cfgShowRuleIpLimit').checked) ? 'on' : 'off';
    const showRuleIndexLimit = ($('#cfgShowRuleIndexLimit') && $('#cfgShowRuleIndexLimit').checked) ? 'on' : 'off';
    const showRuleGradeScale = ($('#cfgShowRuleGradeScale') && $('#cfgShowRuleGradeScale').checked) ? 'on' : 'off';
    const showRuleAvailability = ($('#cfgShowRuleAvailability') && $('#cfgShowRuleAvailability').checked) ? 'on' : 'off';
    const allowChangeLang = ($('#cfgAllowChangeLanguage') && $('#cfgAllowChangeLanguage').checked) ? 'yes' : 'no';
    const quizPass = ($('#cfgPassword') ? $('#cfgPassword').value.trim() : '');
    const studentGrp = ($('#cfgStudentGroup') ? $('#cfgStudentGroup').value.trim() : '');
    const lockStudentGrp = ($('#cfgLockStudentGroup') && $('#cfgLockStudentGroup').checked) ? 'yes' : 'no';
    const uppercaseStudentName = ($('#cfgUppercaseStudentName') && $('#cfgUppercaseStudentName').checked) ? 'yes' : 'no';
    const quizLocked = ($('#cfgQuizLocked') && $('#cfgQuizLocked').checked) ? 'on' : 'off';
    const rawAvailableFrom = $('#cfgAvailableFrom') ? $('#cfgAvailableFrom').value.trim() : '';
    const parsedAvailFrom = parseAvailabilityDateTime(rawAvailableFrom);
    const availableFrom = (parsedAvailFrom.valid && !parsedAvailFrom.empty) ? parsedAvailFrom.formatted : rawAvailableFrom;
    const rawAvailableTo = $('#cfgAvailableTo') ? $('#cfgAvailableTo').value.trim() : '';
    const parsedAvailTo = parseAvailabilityDateTime(rawAvailableTo);
    const availableTo = (parsedAvailTo.valid && !parsedAvailTo.empty) ? parsedAvailTo.formatted : rawAvailableTo;
    const avail = getQuizAvailableQuestionTypes();
    const additionalEnabled = ($('#cfgAdditionalQuestionsEnabled') && $('#cfgAdditionalQuestionsEnabled').checked) ? 'yes' : 'no';
    const additionalMulti = avail.hasMulti ? Math.max(0, parseInt($('#cfgAdditionalMultiCount') ? $('#cfgAdditionalMultiCount').value : 0, 10) || 0) : 0;
    const additionalSingle = avail.hasSingle ? Math.max(0, parseInt($('#cfgAdditionalSingleCount') ? $('#cfgAdditionalSingleCount').value : 0, 10) || 0) : 0;
    const additionalOpen = avail.hasOpen ? Math.max(0, parseInt($('#cfgAdditionalOpenCount') ? $('#cfgAdditionalOpenCount').value : 0, 10) || 0) : 0;
    const descRaw = $('#cfgDescription') ? $('#cfgDescription').value.trim() : '';
    const descEscaped = descRaw.replace(/\r\n/g, '\n').replace(/\r/g, '\n').replace(/\n/g, '\\n');
    const targetFile = explicitTargetFilename || state.currentLoadedFilename || ($('#cfgTargetFilename') ? $('#cfgTargetFilename').value.trim() : '') || state.activeConfigName || 'quizz.conf';

    const lines = [];
    lines.push('# ============================================================================');
    lines.push(`# ${targetFile} - Quiz Configuration: ${subject}`);
    lines.push(`# Version ${version} | (c) Igor Brzeżek - NETStudio Sp. z o.o.`);
    lines.push('# ============================================================================');
    lines.push('');
    lines.push('[test]');
    lines.push(`title = ${subject}`);
    lines.push(`subject = ${subject}`);
    lines.push(`version = ${version}`);
    lines.push(`time_minutes = ${timeMin}`);
    lines.push(`points_per_question = ${pointsPerQ}`);
    lines.push(`shuffle_questions = ${shuffleQ}`);
    lines.push(`shuffle_answers = ${shuffleA}`);
    lines.push(`show_answers_in_summary = ${showSummary}`);
    lines.push(`question_version = ${qVersion}`);
    lines.push(`block_repeat_ip = ${blockIp}`);
    lines.push(`block_repeat_student_id = ${blockStudent}`);
    lines.push(`max_attempts_per_ip = ${maxAttempts > 0 ? maxAttempts : 1}`);
    lines.push(`allow_student_select_config = ${allowStudent}`);
    lines.push(`show_description = ${showDesc}`);
    lines.push(`show_rule_test_dataset = ${showRuleTestDataset}`);
    lines.push(`show_rule_question_randomization = ${showRuleQuestionRandomization}`);
    lines.push(`show_rule_shuffle_answers = ${showRuleShuffleAnswers}`);
    lines.push(`show_rule_ip_limit = ${showRuleIpLimit}`);
    lines.push(`show_rule_index_limit = ${showRuleIndexLimit}`);
    lines.push(`show_rule_grade_scale = ${showRuleGradeScale}`);
    lines.push(`show_rule_availability = ${showRuleAvailability}`);
    lines.push(`allow_change_language = ${allowChangeLang}`);
    lines.push(`password = ${quizPass}`);
    lines.push(`student_group = ${studentGrp}`);
    lines.push(`lock_student_group = ${lockStudentGrp}`);
    lines.push(`uppercase_student_name = ${uppercaseStudentName}`);
    lines.push(`quiz_locked = ${quizLocked}`);
    lines.push(`available_from = ${availableFrom}`);
    lines.push(`available_to = ${availableTo}`);
    lines.push(`additional_questions_enabled = ${additionalEnabled}`);
    lines.push(`additional_questions_multi = ${additionalMulti}`);
    lines.push(`additional_questions_single = ${additionalSingle}`);
    lines.push(`additional_questions_open = ${additionalOpen}`);
    lines.push(`description = ${descEscaped}`);
    lines.push('');
    lines.push('# ============================================================================');
    lines.push('# QUESTION FILES ([files])');
    lines.push('# Specific JSON or TXT question files and question draw quotas.');
    lines.push('# ============================================================================');
    lines.push('[files]');

    // Quiz writes selected files
    const selectedEntries = shouldOmitFiles ? [] : Object.entries(state.selectedCounts)
      .filter(([name, count]) => count > 0)
      .sort((a, b) => a[0].localeCompare(b[0], undefined, { numeric: true }));

    if (selectedEntries.length) {
      for (const [name, count] of selectedEntries) {
        lines.push(`${name} = ${count}`);
      }
    } else {
      lines.push('# No files selected - quiz will use [modules] configuration');
    }

    lines.push('');
    lines.push('# ============================================================================');
    lines.push('# OPEN QUESTION FILES ([open_files])');
    lines.push('# Specific open question files and question draw quotas.');
    lines.push('# ============================================================================');
    lines.push('[open_files]');

    const openEntries = shouldOmitFiles ? [] : Object.entries(state.selectedOpenCounts || {})
      .filter(([name, count]) => count > 0)
      .sort((a, b) => a[0].localeCompare(b[0], undefined, { numeric: true }));

    if (openEntries.length) {
      for (const [name, count] of openEntries) {
        lines.push(`${name} = ${count}`);
      }
    } else {
      lines.push('# No open question files selected');
    }

    lines.push('');
    lines.push('# ============================================================================');
    lines.push('# MODULES ([modules])');
    lines.push('# Used alternatively when [files] section is empty.');
    lines.push('# ============================================================================');
    lines.push('[modules]');

    // Module aggregation
    const moduleTotals = {};
    for (const [name, count] of selectedEntries) {
      const f = state.files.find((item) => item.name === name);
      const mod = f ? f.module : name.split('_')[0];
      moduleTotals[mod] = (moduleTotals[mod] || 0) + count;
    }

    if (Object.keys(moduleTotals).length) {
      for (const [mod, cnt] of Object.entries(moduleTotals)) {
        lines.push(`${mod} = ${cnt}`);
      }
    } else if (shouldOmitFiles) {
      lines.push('LAB2 = 6');
      lines.push('LAB3 = 6');
      lines.push('LAB4 = 6');
      lines.push('LAB5 = 6');
      lines.push('LAB7 = 6');
      lines.push('LAB8 = 6');
      lines.push('LAB9 = 6');
    } else {
      lines.push('# No modules');
    }

    lines.push('');
    lines.push('# ============================================================================');
    lines.push('# GRADE SCORE THRESHOLDS ([grades])');
    lines.push('# ============================================================================');
    lines.push('[grades]');
    lines.push(`2.0 = ${$('#grade_20').value.trim() || '0'}`);
    lines.push(`3.0 = ${$('#grade_30').value.trim() || '50%'}`);
    lines.push(`3.5 = ${$('#grade_35').value.trim() || '60%'}`);
    lines.push(`4.0 = ${$('#grade_40').value.trim() || '70%'}`);
    lines.push(`4.5 = ${$('#grade_45').value.trim() || '80%'}`);
    lines.push(`5.0 = ${$('#grade_50').value.trim() || '90%'}`);
    lines.push('');
    lines.push('# ============================================================================');
    lines.push('# STATISTICS LOGGING ([stats_logging])');
    lines.push('# Defines which data is persisted in the *.stat file and generated JSON attempt report.');
    lines.push('# ============================================================================');
    lines.push('[stats_logging]');
    const logCheckboxes = [
      { key: 'save_student_name', id: 'log_save_student_name' },
      { key: 'save_student_id', id: 'log_save_student_id' },
      { key: 'save_student_group', id: 'log_save_student_group' },
      { key: 'save_ip', id: 'log_save_ip' },
      { key: 'save_timestamps', id: 'log_save_timestamps' },
      { key: 'save_duration', id: 'log_save_duration' },
      { key: 'save_points', id: 'log_save_points' },
      { key: 'save_grade', id: 'log_save_grade' },
      { key: 'save_answers_breakdown', id: 'log_save_answers_breakdown' },
      { key: 'save_modules_stats', id: 'log_save_modules_stats' },
      { key: 'save_detailed_questions', id: 'log_save_detailed_questions' },
      { key: 'save_student_answers', id: 'log_save_student_answers' },
      { key: 'save_correct_answers_key', id: 'log_save_correct_answers_key' },
      { key: 'generate_attempt_json', id: 'log_generate_attempt_json' }
    ];
    for (const item of logCheckboxes) {
      const el = $(`#${item.id}`);
      const val = (el && el.checked) ? 'yes' : 'no';
      lines.push(`${item.key} = ${val}`);
    }
    lines.push('');

    return lines.join('\n');
  }

  function generateConfPreview() {
    $('#confPreview').textContent = generateConfText();
  }

  async function showFilePreview(fileName) {
    $('#modalFileTitle').textContent = I18n.t('configurator.preview_modal_file_title', {file: fileName}, `Question preview: ${fileName}`);
    $('#modalFileContent').innerHTML = '<p>' + escapeHtml(I18n.t('configurator.loading_questions_from_file', null, 'Loading questions from file...')) + '</p>';
    $('#previewModal').hidden = false;

    const cleanName = fileName.replace(/^questions\//, '');
    state.currentPreviewFile = cleanName;

    const candidates = [
      `save_config.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      `../save_summary.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      cleanName,
      `questions/${cleanName}`,
      `../questions/${cleanName}`,
      `save_summary.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`
    ];

    try {
      let res = null;
      for (const p of candidates) {
        try {
          const r = await fetch(`${p}${p.includes('?') ? '&' : '?'}t=${Date.now()}`, {
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });
          if (r.ok) {
            res = r;
            break;
          }
        } catch (e) {}
      }
      if (!res) throw new Error(I18n.t('configurator.loading_files', null, 'Error loading file'));

      if (fileName.endsWith('.json')) {
        const data = await res.json();
        let items = [];
        let shortName = '';
        let fullName = '';
        let ver = '1.0.0';
        let dt = new Date().toISOString().slice(0, 10);

        if (Array.isArray(data)) {
          items = data;
        } else if (data && typeof data === 'object') {
          items = Array.isArray(data.questions) ? data.questions : (Array.isArray(data.pytania) ? data.pytania : []);
          shortName = data.short_name || data.shortName || data.nazwa_skrocona || '';
          fullName = data.full_name || data.fullName || data.nazwa_pelna || '';
          ver = data.version || data.wersja || '1.0.0';
          dt = data.date || data.data || dt;
        }

        const fileObj = state.files ? state.files.find((f) => f.name.toLowerCase() === cleanName.toLowerCase()) : null;
        if (!shortName && fileObj) shortName = fileObj.short_name || fileObj.nazwa_skrocona || fileObj.module || '';
        if (!fullName && fileObj) fullName = fileObj.full_name || fileObj.nazwa_pelna || cleanName;
        if ((!ver || ver === '1.0.0') && fileObj && (fileObj.version || fileObj.wersja)) ver = fileObj.version || fileObj.wersja;
        if (fileObj && (fileObj.date || fileObj.data)) dt = fileObj.date || fileObj.data;

        const metaPanel = $('#modalMetaPanel');
        if (metaPanel) metaPanel.style.display = 'block';
        if ($('#metaShortName')) $('#metaShortName').value = shortName;
        if ($('#metaFullName')) $('#metaFullName').value = fullName;
        if ($('#metaVersion')) $('#metaVersion').value = ver;
        if ($('#metaDate')) $('#metaDate').value = dt;
        if ($('#metaSaveNotice')) $('#metaSaveNotice').textContent = '';

        if (!Array.isArray(items) || !items.length) {
          $('#modalFileContent').innerHTML = '<p>' + escapeHtml(I18n.t('configurator.file_empty_notice', null, 'The file contains no questions or has an empty question pool.')) + '</p>';
          return;
        }

        const previewList = items.slice(0, 5).map((q, idx) => {
          const ansArr = q.answers || q.odpowiedzi || q.options || [];
          const taskNum = q.task_number || q.numer_zadania || 1;
          const qText = q.question || q.pytanie || '';
          const isOpen = q.type === 'open' || q.typ === 'open' || (q.answer != null && !ansArr.length);

          if (isOpen) {
            const modelAns = q.answer || q.odpowiedz || '';
            return `
              <div style="margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--line)">
                <div style="font-size:0.78rem;color:var(--muted)">${I18n.t('configurator.question_preview_index', {index: idx + 1, task: taskNum}, `Question ${idx + 1} (task ${taskNum})`)} [OPEN]</div>
                <div style="font-weight:700;margin:4px 0">${escapeHtml(qText)}</div>
                <div style="margin-top:6px;font-size:0.84rem;color:#0369a1;background:#f0f9ff;padding:6px 10px;border-left:3px solid #0284c7"><strong>${escapeHtml(I18n.t('common.answer', null, 'Answer'))}:</strong> ${escapeHtml(modelAns)}</div>
              </div>
            `;
          }

          const isMulti = q.type === 'multi' || q.typ === 'multi' || Array.isArray(q.correct_answers) || Array.isArray(q.poprawne_odpowiedzi);
          const corrList = Array.isArray(q.correct_answers) ? q.correct_answers : (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [q.correct_answer ?? q.poprawna_odpowiedz ?? 0])));

          const answers = ansArr.map((ans, aidx) => {
            const isCorrect = corrList.includes(aidx);
            return `<li style="padding:3px 0;color:${isCorrect ? 'var(--success)' : 'inherit'};font-weight:${isCorrect ? '700' : 'normal'}">${String.fromCharCode(65 + aidx)}. ${escapeHtml(ans)} ${isCorrect ? ' (' + I18n.t('configurator.correct_answer_tag', null, 'correct') + ')' : ''}</li>`;
          }).join('');

          return `
            <div style="margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--line)">
              <div style="font-size:0.78rem;color:var(--muted)">${I18n.t('configurator.question_preview_index', {index: idx + 1, task: taskNum}, `Question ${idx + 1} (task ${taskNum})`)} ${isMulti ? '[MULTI]' : ''}</div>
              <div style="font-weight:700;margin:4px 0">${escapeHtml(qText)}</div>
              <ol style="margin:4px 0 0 18px;padding:0">${answers}</ol>
            </div>
          `;
        }).join('');

        $('#modalFileContent').innerHTML = `
          <div style="margin-bottom:12px;color:var(--muted);font-size:0.84rem">${I18n.t('configurator.total_questions_in_file', {count: items.length}, `Total questions in file: <strong>${items.length}</strong>. Below is a preview of the first 5 questions:`)}</div>
          ${previewList}
        `;
      } else {
        const metaPanel = $('#modalMetaPanel');
        if (metaPanel) metaPanel.style.display = 'none';
        const text = await res.text();
        $('#modalFileContent').innerHTML = `<pre style="font-size:0.82rem;white-space:pre-wrap;background:#f8fafc;padding:12px;border:1px solid var(--line)">${escapeHtml(text.slice(0, 2500))}</pre>`;
      }
    } catch (err) {
      $('#modalFileContent').innerHTML = '<p style="color:var(--danger)">' + escapeHtml(I18n.t('configurator.file_load_failed', {error: err.message}, `Failed to load file: ${err.message}`)) + '</p>';
    }
  }

  function closeModal() {
    $('#previewModal').hidden = true;
  }

  function updateAllActiveConfigLabels(filename) {
    const clean = (filename || 'quizz.conf').trim();
    state.activeConfigName = clean;

    const badge = $('#lblActiveConfigBadge');
    if (badge) badge.textContent = clean;

    const top = $('#lblActiveConfigTop');
    if (top) top.textContent = clean;

    const sec4 = $('#lblSec4ConfName');
    if (sec4) sec4.textContent = clean;

    const btnSaveName = $('#lblBtnSaveServerConfName');
    if (btnSaveName) {
      btnSaveName.textContent = clean;
    } else {
      const btnSave = $('#btnSaveServerConf');
      if (btnSave) btnSave.innerHTML = I18n.t('configurator.save_server_active_btn', {file: '<strong>' + escapeHtml(clean) + '</strong>'}, `Save configuration on server (to active file: <strong>${escapeHtml(clean)}</strong>)`);
    }

    const btnSaveTop = $('#btnSaveServerConfTop');
    if (btnSaveTop) {
      btnSaveTop.textContent = I18n.t('configurator.save_active_conf', null, 'Save active configuration');
      btnSaveTop.title = I18n.t('configurator.btn_save_server_title', null, 'Save current configuration on server to active file') + ` (${clean})`;
    }

    const btnSaveOnly = $('#btnSaveConfigOnly');
    if (btnSaveOnly) btnSaveOnly.textContent = I18n.t('configurator.save_conf_only', null, 'Save configuration parameters only');

    const btnSaveOnlyTop = $('#btnSaveConfigOnlyTop');
    if (btnSaveOnlyTop) btnSaveOnlyTop.textContent = I18n.t('configurator.save_conf_only', null, 'Save configuration parameters only');

    const lblReset = $('#lblResetActiveConfName');
    if (lblReset) lblReset.textContent = clean;

    const lblResetStat = $('#lblResetActiveStatName');
    if (lblResetStat) lblResetStat.textContent = clean.replace(/\.(conf|ini)$/i, '') + '.stat';
  }

  function updateMaintImagePreview(src) {
    const previewImg = $('#maintImgPreview');
    const errBox = $('#maintImgPreviewError');
    const badge = $('#maintImgTypeBadge');
    if (!previewImg) return;

    const cleanSrc = (src || '').trim();
    if (!cleanSrc) {
      if (errBox) {
        errBox.textContent = I18n.t('configurator.no_graphic_selected', null, 'No graphic selected (default UnderConstruction.png will be used)');
        errBox.style.display = 'block';
      }
      previewImg.style.display = 'none';
      if (badge) {
        badge.textContent = I18n.t('configurator.badge_no_image', null, 'No image');
        badge.style.background = '#fef3c7';
        badge.style.color = '#92400e';
      }
      return;
    }

    const isUrl = /^(https?:|\/\/|data:|blob:)/i.test(cleanSrc);
    if (badge) {
      if (isUrl) {
        badge.textContent = I18n.t('configurator.external_url_badge', null, 'External URL');
        badge.style.background = '#e0f2fe';
        badge.style.color = '#0369a1';
      } else {
        badge.textContent = I18n.t('configurator.badge_server_local_file', null, 'Server local file');
        badge.style.background = '#ecfdf5';
        badge.style.color = '#065f46';
      }
    }

    let actualSrc = cleanSrc;
    if (!isUrl) {
      // Jeśli jesteśmy w podkatalogu /panel/, względna ścieżka do głównego katalogu to ../
      if (location.pathname.includes('/panel/') || !location.pathname.endsWith('/')) {
        actualSrc = '../' + cleanSrc.replace(/^\/+/, '');
      }
    }

    if (errBox) errBox.style.display = 'none';
    previewImg.style.display = 'block';

    previewImg.onerror = () => {
      previewImg.style.display = 'none';
      if (errBox) {
        errBox.textContent = I18n.t('configurator.graphic_load_failed', {src: cleanSrc}, `Cannot load graphic: "${cleanSrc}". Ensure URL or file is valid and accessible.`);
        errBox.style.display = 'block';
      }
      if (badge) {
        badge.textContent = I18n.t('common.error', null, 'Error');
        badge.style.background = '#fee2e2';
        badge.style.color = '#991b1b';
      }
    };
    previewImg.onload = () => {
      previewImg.style.display = 'block';
      if (errBox) errBox.style.display = 'none';
    };

    previewImg.src = actualSrc;
  }
  async function loadServerImages() {}

  function copyConfToClipboard() {
    const text = generateConfText();
    const confName = state.activeConfigName || 'quizz.conf';
    navigator.clipboard.writeText(text).then(() => {
      showNotice(I18n.t('configurator.conf_copied_notice', {config: confName}, `Copied ${confName} content to clipboard.`), 'success');
    }).catch(() => {
      showNotice(I18n.t('configurator.clipboard_error_notice', null, 'Failed to copy to clipboard. Please copy text from preview box manually.'), 'warning');
    });
  }

  function downloadConf() {
    const text = generateConfText();
    const confName = state.activeConfigName || 'quizz.conf';
    const blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = confName;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
    showNotice(I18n.t('configurator.download_started_notice', {file: confName}, `Started downloading file ${confName}.`), 'success');
  }

  async function saveConfToServer(omitFiles = false, customFilename = '', customSetActive = null) {
    const targetFile = (customFilename || state.currentLoadedFilename || ($('#cfgTargetFilename') ? $('#cfgTargetFilename').value.trim() : '') || state.activeConfigName || 'quizz.conf').trim();
    const cleanFilename = targetFile.endsWith('.conf') || targetFile.endsWith('.ini') ? targetFile : `${targetFile}.conf`;
    const text = generateConfText(omitFiles, cleanFilename);

    // Walidacja konfiguracji przed wysłaniem na serwer
    const val = validateQuizConfig(text);
    if (!val.ok) {
      showNotice(I18n.t('configurator.validation_error_notice', {errors: val.errors.join(' ')}, `Configuration validation error: ${val.errors.join(' ')}`), 'danger');
      return false;
    }

    const setActive = (customSetActive !== null)
      ? customSetActive
      : (cleanFilename === state.activeConfigName || cleanFilename === state.currentLoadedFilename || cleanFilename === 'quizz.conf');

    const btn = $('#btnSaveServerConf');
    const btnTop = $('#btnSaveServerConfTop');
    const btnNamed = $('#btnSaveConfigNamed');
    const btnConfOnly = $('#btnSaveConfigOnly');
    const btnConfOnlyTop = $('#btnSaveConfigOnlyTop');

    [btn, btnTop, btnNamed, btnConfOnly, btnConfOnlyTop].forEach((b) => {
      if (b) b.disabled = true;
    });
    const savingLabel = I18n.t('configurator.saving_state', null, 'Saving...');
    if (btn) btn.textContent = savingLabel;
    if (btnTop) btnTop.textContent = savingLabel;
    if (btnNamed) btnNamed.textContent = savingLabel;

    const endpoints = [
      'save_config.php',
      'api/save_config',
      'save_summary.php?action=save_config',
      '../save_summary.php?action=save_config'
    ];
    let saved = false;
    let message = '';

    const payload = {
      config: text,
      filename: cleanFilename,
      setActive: setActive
    };

    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok) {
          saved = true;
          message = data.message || I18n.t('configurator.conf_saved_active', {file: cleanFilename}, `Configuration successfully saved to file ${cleanFilename}.`);
          state.currentLoadedFilename = cleanFilename;
          if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = cleanFilename;
          if (setActive) {
            state.activeConfigName = data.activeConfig || cleanFilename;
          }
          break;
        }
      } catch (e) {}
    }

    [btn, btnTop, btnNamed, btnConfOnly, btnConfOnlyTop].forEach((b) => {
      if (b) b.disabled = false;
    });
    updateAllActiveConfigLabels(state.activeConfigName);
    if (btnNamed) btnNamed.textContent = I18n.t('configurator.save_new_file_btn', null, 'Save as new file');

    if (saved) {
      clearConfDirty();
      if (!setActive) {
        showNotice(I18n.t('configurator.conf_saved_inactive', {file: cleanFilename, active: state.activeConfigName}, `Saved file '${cleanFilename}' on server. Active configuration remains: '${state.activeConfigName}'.`), 'success');
      } else {
        showNotice(I18n.t('configurator.conf_saved_active', {file: cleanFilename}, `Successfully saved active configuration '${cleanFilename}' on server.`), 'success');
      }
      await loadConfigsList();
      clearConfDirty();
    } else {
      showNotice(I18n.t('configurator.save_error_notice', null, 'Error: Failed to save configuration on server. Check write permissions.'), 'error');
    }
    return saved;
  }

  async function loadConfigsList() {
    const endpoints = [
      'save_config.php?action=list_configs',
      'api/configs',
      'api/list_configs',
      '../save_summary.php?action=list_configs',
      'save_summary.php?action=list_configs'
    ];
    for (const ep of endpoints) {
      try {
        const res = await fetch(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`);
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok && Array.isArray(data.configs)) {
          state.availableConfigs = data.configs;
          state.activeConfigName = data.activeConfig || state.activeConfigName || 'quizz.conf';
          updateConfigsDropdown();
          return;
        }
      } catch (e) {}
    }
  }

  function updateConfigsDropdown() {
    const sel = $('#serverConfigSelect');
    if (!sel) return;
    const active = state.activeConfigName || 'quizz.conf';

    updateAllActiveConfigLabels(active);

    if (!state.availableConfigs || !state.availableConfigs.length) {
      sel.innerHTML = `<option value="${escapeHtml(active)}" selected>${escapeHtml(active)} - ` + escapeHtml(I18n.t('configurator.active_in_quiz', null, 'Active in quiz')) + `</option>`;
      return;
    }

    const hasActiveInList = state.availableConfigs.some((c) => c.filename.toLowerCase() === active.toLowerCase());
    const configsToRender = [...state.availableConfigs];
    if (!hasActiveInList && active) {
      configsToRender.unshift({
        filename: active,
        subject: 'Kryptologia',
        questionCount: 0,
        totalQuestions: 0,
        isActive: true
      });
    }

    const targetVal = state.currentLoadedFilename || sel.value || active;

    sel.innerHTML = configsToRender.map((c) => {
      const isAct = c.filename.toLowerCase() === active.toLowerCase();
      const statusText = isAct ? I18n.t('configurator.status_active', null, 'active') : I18n.t('configurator.status_inactive', null, 'inactive');
      const subj = c.subject || c.title || 'Kryptologia';
      const qSelected = c.questionCount || 0;
      let qTotal = c.totalQuestions || 0;
      let qInfo = `${qSelected} ` + I18n.t('quizz.questions_unit', null, 'questions');
      if (qTotal > qSelected) {
        qInfo = `${qSelected} ` + I18n.t('quizz.questions_unit', null, 'questions') + ` (` + I18n.t('configurator.col_pool', null, 'pool') + `: ${qTotal})`;
      }
      const label = `${c.filename} - ${subj} (${qInfo}), ${statusText}`;
      const isSelected = (c.filename.toLowerCase() === targetVal.toLowerCase());
      return `<option value="${escapeHtml(c.filename)}" ${isSelected ? 'selected' : ''}>${escapeHtml(label)}</option>`;
    }).join('');

    if ([...sel.options].some((o) => o.value.toLowerCase() === targetVal.toLowerCase())) {
      sel.value = targetVal;
    } else {
      sel.value = active;
    }
  }

  async function loadNamedConfigFromServer(filename, makeActive = false) {
    if (!filename) return false;
    let clean = filename.trim();
    if (!clean.endsWith('.conf') && !clean.endsWith('.ini')) {
      clean += '.conf';
    }

    const endpoints = [
      `save_config.php?action=get_config&file=${encodeURIComponent(clean)}`,
      `/panel/save_config.php?action=get_config&file=${encodeURIComponent(clean)}`,
      `api/config?file=${encodeURIComponent(clean)}`,
      `/api/config?file=${encodeURIComponent(clean)}`,
      `/panel/api/config?file=${encodeURIComponent(clean)}`,
      `../save_summary.php?action=get_config&file=${encodeURIComponent(clean)}`,
      `save_summary.php?action=get_config&file=${encodeURIComponent(clean)}`
    ];
    let loadedContent = null;
    for (const ep of endpoints) {
      try {
        const res = await fetch(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`);
        if (!res.ok) continue;
        if (ep.includes('get_config') || ep.includes('config')) {
          const data = await res.json();
          if (data && data.config) {
            loadedContent = data.config;
            break;
          }
        } else {
          const txt = await res.text();
          if (txt && txt.includes('[')) {
            loadedContent = txt;
            break;
          }
        }
      } catch (e) {}
    }

    if (loadedContent !== null) {
      state.currentLoadedFilename = clean;
      if (makeActive) {
        state.activeConfigName = clean;
        await setActiveConfigOnServer(clean, false);
      }
      if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = clean;
      const sel = $('#serverConfigSelect');
      if (sel) sel.value = clean;

      checkMissingFilesAndApply(loadedContent, clean, false);
      updateAllActiveConfigLabels(makeActive ? clean : state.activeConfigName);
      await loadConfigsList();
      clearConfDirty();
      return true;
    }
    showNotice(I18n.t('configurator.load_fail_notice', {file: clean}, `Failed to load configuration '${clean}' from server.`), 'danger');
    return false;
  }

  async function setActiveConfigOnServer(filename, notify = true) {
    if (!filename) return false;
    let clean = filename.trim();
    if (!clean.endsWith('.conf') && !clean.endsWith('.ini')) {
      clean += '.conf';
    }

    const endpoints = [
      'save_config.php?action=set_active_config',
      '/panel/save_config.php?action=set_active_config',
      '/api/set_active_config',
      '/panel/api/set_active_config',
      'api/set_active_config',
      '../save_summary.php?action=set_active_config',
      'save_summary.php?action=set_active_config'
    ];
    let ok = false;
    let msg = '';
    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ filename: clean })
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok) {
          ok = true;
          msg = data.message || I18n.t('configurator.set_active_success_notice', {file: clean}, `Set ${clean} as active quiz configuration.`);
          state.activeConfigName = data.activeConfig || clean;
          break;
        }
      } catch (e) {}
    }
    if (ok) {
      updateAllActiveConfigLabels(state.activeConfigName);
      await loadConfigsList();
      clearConfDirty();
      if (notify) showNotice(msg, 'success');
    } else {
      if (notify) showNotice(I18n.t('configurator.set_active_fail_notice', {file: clean}, `Error setting active configuration '${clean}' on server.`), 'danger');
    }
    return ok;
  }

  function showMissingFilesModal({ sourceName, subject, totalRequired, foundCount, missing, onProceed }) {
    const modal = $('#missingFilesModal');
    const summary = $('#missingModalSummary');
    const list = $('#missingFilesList');
    if (!modal || !summary || !list) {
      if (onProceed) onProceed();
      return;
    }

    summary.innerHTML = `
      <div style="margin-bottom:8px">${I18n.t('configurator.loading_config_details', {source: escapeHtml(sourceName), subject: escapeHtml(subject)}, `Configuration being loaded: <strong>${escapeHtml(sourceName)}</strong> (Subject: <strong>${escapeHtml(subject)}</strong>)`)}</div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;font-size:0.86rem;margin-top:6px">
        <span style="background:#e2e8f0;padding:3px 8px;font-weight:600">${I18n.t('configurator.missing_files_defined', {count: totalRequired}, `Defined in file: <strong>${totalRequired}</strong> question files`)}</span>
        <span style="background:#dcfce7;color:#166534;padding:3px 8px;font-weight:600">${I18n.t('configurator.found_on_server', {count: foundCount}, `Found on server: <strong>${foundCount}</strong>`)}</span>
        <span style="background:#fee2e2;color:#991b1b;padding:3px 8px;font-weight:700">${I18n.t('configurator.missing_files_missing', {count: missing.length}, `Missing from database: <strong>${missing.length}</strong>`)}</span>
      </div>
    `;

    list.innerHTML = missing.map((m) => `
      <li style="margin-bottom:6px">
        <strong>${escapeHtml(m.name)}</strong> (${I18n.t('configurator.missing_file_required_q', {count: m.count}, `required in test: ${m.count} questions`)})
        <span style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:1px 6px;font-size:0.75rem;margin-left:6px;font-weight:700">${I18n.t('configurator.missing_file_badge', null, 'missing file on server')}</span>
      </li>
    `).join('');

    state.pendingMissingModalAction = onProceed;
    modal.hidden = false;
  }

  function closeMissingModal() {
    const modal = $('#missingFilesModal');
    if (modal) modal.hidden = true;
    state.pendingMissingModalAction = null;
  }

  function openNewQuizModal() {
    const modal = $('#newQuizModal');
    if (!modal) return;
    let base = 'quizz_nowy';
    let fname = `${base}.conf`;
    let i = 2;
    const existing = (state.availableConfigs || []).map(c => typeof c === 'string' ? c.toLowerCase() : ((c && c.filename) ? c.filename.toLowerCase() : ''));
    while (existing.includes(fname.toLowerCase())) {
      fname = `${base}_${i}.conf`;
      i++;
    }
    if ($('#newQuizFilename')) $('#newQuizFilename').value = fname;
    if ($('#newQuizSubject')) $('#newQuizSubject').value = I18n.t('configurator.new_quiz_default_title', null, 'New Quiz');
    if ($('#newQuizTime')) $('#newQuizTime').value = 30;
    if ($('#newQuizPoints')) $('#newQuizPoints').value = 1;
    if ($('#chkNewQuizSetActive')) $('#chkNewQuizSetActive').checked = true;
    if ($('#chkNewQuizOverwrite')) $('#chkNewQuizOverwrite').checked = false;
    modal.hidden = false;
    setTimeout(() => {
      if ($('#newQuizSubject')) $('#newQuizSubject').focus();
    }, 50);
  }

  function closeNewQuizModal() {
    const modal = $('#newQuizModal');
    if (modal) modal.hidden = true;
  }

  async function checkConfigExistsOnServer(filename) {
    if (!filename) return false;
    let clean = filename.trim().toLowerCase();
    if (!clean.endsWith('.conf') && !clean.endsWith('.ini')) {
      clean += '.conf';
    }
    const inList = (state.availableConfigs || []).some((c) => {
      const fn = (typeof c === 'string' ? c : (c && c.filename ? c.filename : '')).trim().toLowerCase();
      return fn === clean;
    });
    if (inList) return true;

    try {
      const res = await fetch(`save_config.php?action=get_config&file=${encodeURIComponent(clean)}&t=${Date.now()}`);
      if (res.ok) {
        const data = await res.json();
        if (data && data.ok && data.config) return true;
      }
    } catch (e) {}
    return false;
  }

  async function handleCreateNewQuiz() {
    const subjInput = $('#newQuizSubject');
    const fileInput = $('#newQuizFilename');
    const timeInput = $('#newQuizTime');
    const ptsInput = $('#newQuizPoints');
    const chkActive = $('#chkNewQuizSetActive');
    const chkOverwrite = $('#chkNewQuizOverwrite');

    let subject = (subjInput ? subjInput.value.trim() : '') || I18n.t('configurator.new_quiz_default_title', null, 'New Quiz');
    let filename = (fileInput ? fileInput.value.trim() : '') || 'quizz_nowy.conf';
    if (!filename.endsWith('.conf') && !filename.endsWith('.ini')) {
      filename += '.conf';
    }
    const timeMin = parseInt(timeInput ? timeInput.value : 30, 10) || 30;
    const points = parseFloat(ptsInput ? ptsInput.value : 1) || 1;
    const makeActive = chkActive ? chkActive.checked : true;
    const overwriteWithoutAsking = chkOverwrite ? chkOverwrite.checked : false;

    // Jeśli opcja "Nadpisz bez pytania" nie jest zaznaczona, a plik istnieje - pytaj o potwierdzenie
    if (!overwriteWithoutAsking) {
      const exists = await checkConfigExistsOnServer(filename);
      if (exists) {
        const confirmed = confirm(I18n.t('configurator.file_exists_confirm', {file: filename}, `File '${filename}' already exists on the server.\n\nAre you sure you want to overwrite it?`));
        if (!confirmed) {
          return;
        }
      }
    }

    // Resetuj stan pytań na pusty (zarówno pliki zamknięte, jak i otwarte)
    state.selectedCounts = {};
    state.selectedOpenCounts = {};

    // Ustaw pola formularza
    if ($('#cfgSubject')) $('#cfgSubject').value = subject;
    if ($('#cfgTitle')) $('#cfgTitle').value = subject;
    if ($('#topSubject')) $('#topSubject').textContent = subject;
    if ($('#cfgTimeMinutes')) $('#cfgTimeMinutes').value = timeMin;
    if ($('#cfgPointsPerQ')) $('#cfgPointsPerQ').value = points;
    if ($('#cfgQuestionVersion')) $('#cfgQuestionVersion').value = 'json';
    if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = filename;
    if ($('#cfgDescription')) $('#cfgDescription').value = '';
    if ($('#cfgShowDescription')) {
      $('#cfgShowDescription').checked = false;
      updateCheckboxCardState($('#cfgShowDescription'));
    }
    ['cfgShowRuleTestDataset', 'cfgShowRuleQuestionRandomization', 'cfgShowRuleShuffleAnswers', 'cfgShowRuleIpLimit', 'cfgShowRuleIndexLimit', 'cfgShowRuleGradeScale', 'cfgShowRuleAvailability'].forEach((id) => {
      const el = $('#' + id);
      if (el) {
        el.checked = true;
        updateCheckboxCardState(el);
      }
    });
    if ($('#cfgAllowChangeLanguage')) {
      $('#cfgAllowChangeLanguage').checked = true;
      updateCheckboxCardState($('#cfgAllowChangeLanguage'));
    }
    updateMaintenanceVisuals(state.isGlobalMaintenance);
    if ($('#cfgMaintenanceImage')) $('#cfgMaintenanceImage').value = 'UnderConstruction.png';
    if ($('#cfgAllowStudentSelectConfig')) {
      $('#cfgAllowStudentSelectConfig').checked = false;
      updateCheckboxCardState($('#cfgAllowStudentSelectConfig'));
    }
    if ($('#cfgShuffleQuestions')) {
      $('#cfgShuffleQuestions').checked = true;
      updateCheckboxCardState($('#cfgShuffleQuestions'));
    }
    if ($('#cfgShuffleAnswers')) {
      $('#cfgShuffleAnswers').checked = true;
      updateCheckboxCardState($('#cfgShuffleAnswers'));
    }
    if ($('#cfgShowSummary')) {
      $('#cfgShowSummary').checked = true;
      updateCheckboxCardState($('#cfgShowSummary'));
    }
    if ($('#cfgBlockIp')) {
      $('#cfgBlockIp').checked = true;
      updateCheckboxCardState($('#cfgBlockIp'));
    }
    if ($('#cfgBlockStudentId')) {
      $('#cfgBlockStudentId').checked = true;
      updateCheckboxCardState($('#cfgBlockStudentId'));
    }
    if ($('#cfgQuizLocked')) {
      $('#cfgQuizLocked').checked = false;
      updateCheckboxCardState($('#cfgQuizLocked'));
    }
    if ($('#cfgAvailableFrom')) $('#cfgAvailableFrom').value = '';
    if ($('#cfgAvailableTo')) $('#cfgAvailableTo').value = '';
    if ($('#cfgAvailableFromPicker')) $('#cfgAvailableFromPicker').value = '';
    if ($('#cfgAvailableToPicker')) $('#cfgAvailableToPicker').value = '';
    updateAvailabilityBadge();
    if ($('#cfgAdditionalQuestionsEnabled')) {
      $('#cfgAdditionalQuestionsEnabled').checked = false;
      updateCheckboxCardState($('#cfgAdditionalQuestionsEnabled'));
    }
    if ($('#cfgAdditionalMultiCount')) $('#cfgAdditionalMultiCount').value = '0';
    if ($('#cfgAdditionalSingleCount')) $('#cfgAdditionalSingleCount').value = '0';
    if ($('#cfgAdditionalOpenCount')) $('#cfgAdditionalOpenCount').value = '0';
    updateAdditionalQuestionsPanelState();
    if ($('#cfgMaxAttemptsPerIp')) $('#cfgMaxAttemptsPerIp').value = 1;
    if ($('#cfgOmitFilesSection')) $('#cfgOmitFilesSection').checked = false;

    // Oceny
    if ($('#grade_20')) $('#grade_20').value = '0';
    if ($('#grade_30')) $('#grade_30').value = '50%';
    if ($('#grade_35')) $('#grade_35').value = '60%';
    if ($('#grade_40')) $('#grade_40').value = '70%';
    if ($('#grade_45')) $('#grade_45').value = '80%';
    if ($('#grade_50')) $('#grade_50').value = '90%';

    // Rejestracja statystyk
    $$('.stats-log-cb').forEach(cb => cb.checked = true);

    // Aktualizuj interfejs
    renderFilesTable();
    updateCalculations();
    generateConfPreview();

    closeNewQuizModal();

    // Zapisz nowy pusty plik konfiguracyjny na serwerze
    showNotice(`Tworzenie nowego pustego quizu '${filename}'...`, 'info');
    await saveConfToServer(false, filename, makeActive);
    state.currentLoadedFilename = filename;
    if (makeActive) {
      state.activeConfigName = filename;
    }
    updateAllActiveConfigLabels(state.activeConfigName);
    await loadConfigsList();
    const sel = $('#serverConfigSelect');
    if (sel) sel.value = filename;
    clearConfDirty();

    showNotice(I18n.t('configurator.new_quiz_created_notice', {file: filename, subject: subject}, `Created new empty quiz '${filename}' (${subject}). Select question files in the table below.`), 'success');
  }

  function getQuizAvailableQuestionTypes() {
    const shouldOmitFiles = $('#cfgOmitFilesSection') && $('#cfgOmitFilesSection').checked;
    const result = { hasMulti: false, hasSingle: false, hasOpen: false, hasAnyFiles: false };
    if (shouldOmitFiles) {
      return result;
    }

    const findFileMeta = (fname) => {
      const lower = String(fname || '').toLowerCase();
      return (state.files || []).find((item) => String(item.name || '').toLowerCase() === lower) || null;
    };

    for (const [fname, rawCnt] of Object.entries(state.selectedCounts || {})) {
      if ((parseInt(rawCnt, 10) || 0) <= 0) continue;
      result.hasAnyFiles = true;
      const f = findFileMeta(fname);
      if (f) {
        if (f.has_multi !== undefined || f.has_single !== undefined || f.has_open !== undefined) {
          if (f.has_multi) result.hasMulti = true;
          if (f.has_single) result.hasSingle = true;
          if (f.has_open) result.hasOpen = true;
        } else {
          const cat = String(f.category || f.type || f.typ || '').toLowerCase();
          if (f.is_open || cat === 'open') result.hasOpen = true;
          else if (cat === 'multi') result.hasMulti = true;
          else result.hasSingle = true;
        }
      } else {
        result.hasSingle = true;
      }
    }

    for (const [fname, rawCnt] of Object.entries(state.selectedOpenCounts || {})) {
      if ((parseInt(rawCnt, 10) || 0) <= 0) continue;
      result.hasAnyFiles = true;
      result.hasOpen = true;
      const f = findFileMeta(fname);
      if (f) {
        if (f.has_multi) result.hasMulti = true;
        if (f.has_single) result.hasSingle = true;
      }
    }

    return result;
  }

  function updateAdditionalQuestionsPanelState() {
    const enabled = Boolean($('#cfgAdditionalQuestionsEnabled') && $('#cfgAdditionalQuestionsEnabled').checked);
    const avail = getQuizAvailableQuestionTypes();
    const box = $('#additionalQuestionsConfigBox');

    const fieldMap = [
      { id: 'cfgAdditionalMultiCount', allowed: avail.hasMulti, labelKey: 'configurator.additional_q_type_multi', labelDef: 'Multi' },
      { id: 'cfgAdditionalSingleCount', allowed: avail.hasSingle, labelKey: 'configurator.additional_q_type_single', labelDef: 'Single' },
      { id: 'cfgAdditionalOpenCount', allowed: avail.hasOpen, labelKey: 'configurator.additional_q_type_open', labelDef: 'Open' }
    ];

    const activeLabels = [];
    fieldMap.forEach(({ id, allowed, labelKey, labelDef }) => {
      const el = $(`#${id}`);
      if (allowed) {
        activeLabels.push(I18n.t(labelKey, null, labelDef));
      }
      if (!el) return;
      const fieldEnabled = enabled && allowed;
      el.disabled = !fieldEnabled;
      if (!allowed && el.value !== '0') {
        el.value = '0';
      }
      el.style.opacity = allowed ? '1' : '0.55';
    });

    const availHint = $('#additionalQuestionsAvailHint');
    if (availHint) {
      if (activeLabels.length > 0) {
        availHint.textContent = I18n.t(
          'configurator.additional_q_avail_hint',
          { types: activeLabels.join(', ') },
          `Categories present in this quiz: ${activeLabels.join(', ')}. Fields for absent categories remain disabled.`
        );
        availHint.style.color = 'var(--brand)';
      } else {
        availHint.textContent = I18n.t(
          'configurator.additional_q_none_selected',
          null,
          'Select question files in the quiz tables below to unlock additional question counts for matching categories.'
        );
        availHint.style.color = 'var(--warning)';
      }
    }

    if (box) {
      box.style.opacity = enabled ? '1' : '0.75';
    }
  }

  function validateQuizConfig(text) {
    const errors = [];
    const warnings = [];
    const info = {
      title: '',
      subject: '',
      timeMinutes: 0,
      pointsPerQuestion: 0,
      availableFrom: '',
      availableTo: '',
      filesCount: 0,
      totalQuestions: 0,
      missingFiles: [],
      grades: {}
    };

    if (!text || typeof text !== 'string' || !text.trim()) {
      errors.push(I18n.t('configurator.err_empty_conf', null, 'Configuration content is empty.'));
      return { ok: false, errors, warnings, info };
    }

    let section = 'main';
    const parsedFiles = {};
    const parsedOpenFiles = {};
    const parsedModules = {};
    const parsedGrades = {};

    for (const rawLine of text.split(/\r?\n/)) {
      const line = rawLine.trim();
      if (!line || line.startsWith('#') || line.startsWith(';')) continue;
      if (line.startsWith('[') && line.endsWith(']')) {
        section = line.slice(1, -1).trim().toLowerCase();
        continue;
      }
      const eq = line.indexOf('=');
      if (eq < 0) {
        warnings.push(I18n.t('configurator.warn_line_no_equals', {line: line}, `Skipped invalid line without '=': "${line}"`));
        continue;
      }
      const key = line.slice(0, eq).trim();
      let val = line.slice(eq + 1).trim().replace(/\s+[#;].*$/, '').trim();
      if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
        val = val.slice(1, -1);
      }

      if (section === 'test' || section === 'main') {
        const lk = key.toLowerCase();
        if (lk === 'subject') info.subject = val;
        if (lk === 'title') info.title = val;
        if (lk === 'time_minutes') info.timeMinutes = parseInt(val, 10) || 0;
        if (lk === 'points_per_question') info.pointsPerQuestion = parseFloat(val) || 0;
        if (lk === 'available_from' || lk === 'availability_from' || lk === 'date_from' || lk === 'start_date' || lk === 'valid_from') info.availableFrom = val;
        if (lk === 'available_to' || lk === 'available_until' || lk === 'availability_to' || lk === 'date_to' || lk === 'end_date' || lk === 'valid_to' || lk === 'valid_until') info.availableTo = val;
      } else if (section === 'files') {
        const cnt = parseInt(val, 10);
        if (isNaN(cnt) || cnt <= 0) {
          warnings.push(I18n.t('configurator.warn_invalid_q_count', {key: key, val: val}, `Question file '${key}' has invalid question count: '${val}'.`));
        } else {
          parsedFiles[key] = cnt;
          info.totalQuestions += cnt;
        }
      } else if (section === 'open_files' || section === 'files_open') {
        const cnt = parseInt(val, 10);
        if (isNaN(cnt) || cnt <= 0) {
          warnings.push(I18n.t('configurator.warn_invalid_q_count', {key: key, val: val}, `Question file '${key}' has invalid question count: '${val}'.`));
        } else {
          parsedOpenFiles[key] = cnt;
          info.totalQuestions += cnt;
        }
      } else if (section === 'modules') {
        const cnt = parseInt(val, 10);
        if (isNaN(cnt) || cnt <= 0) {
          warnings.push(I18n.t('configurator.warn_invalid_mod_count', {key: key, val: val}, `Module '${key}' has invalid question count: '${val}'.`));
        } else {
          parsedModules[key] = cnt;
        }
      } else if (section === 'grades') {
        parsedGrades[key] = val;
      }
    }

    info.filesCount = Object.keys(parsedFiles).length + Object.keys(parsedOpenFiles).length;
    info.grades = parsedGrades;

    if (!info.title && !info.subject) {
      errors.push(I18n.t('configurator.err_no_subject', null, 'Missing quiz subject/title (title/subject in [test] section).'));
    }
    if (info.timeMinutes < 0) {
      errors.push(I18n.t('configurator.err_negative_time', null, 'Quiz duration (time_minutes) cannot be negative.'));
    }
    if (info.pointsPerQuestion <= 0) {
      errors.push(I18n.t('configurator.err_points_zero', null, 'Points per question (points_per_question) must be greater than 0.'));
    }
    const parsedFrom = parseAvailabilityDateTime(info.availableFrom);
    const parsedTo = parseAvailabilityDateTime(info.availableTo);
    if (!parsedFrom.valid) {
      errors.push(I18n.t('configurator.err_invalid_available_from', null, "Invalid 'Available from' date/time. Use DD-MM-YYYY HH:MM format."));
    }
    if (!parsedTo.valid) {
      errors.push(I18n.t('configurator.err_invalid_available_to', null, "Invalid 'Available until' date/time. Use DD-MM-YYYY HH:MM format."));
    }
    if (parsedFrom.valid && parsedTo.valid && parsedFrom.ts !== null && parsedTo.ts !== null && parsedFrom.ts >= parsedTo.ts) {
      errors.push(I18n.t('configurator.err_available_range', null, "'Available from' must be earlier than 'Available until'."));
    }

    if (info.filesCount === 0 && Object.keys(parsedModules).length === 0) {
      warnings.push(I18n.t('configurator.warn_no_files', null, 'No question files selected in [files] section or modules in [modules].'));
    } else if (info.filesCount > 0 && state.files && state.files.length) {
      for (const [fname, needed] of Object.entries(parsedFiles)) {
        const found = state.files.find(f => f.name.toLowerCase() === fname.toLowerCase());
        if (!found) {
          info.missingFiles.push({ name: fname, count: needed });
        } else if (found.count && needed > found.count) {
          warnings.push(I18n.t('configurator.warn_not_enough_q', {file: fname, needed: needed, count: found.count}, `File '${fname}': requested ${needed} questions, but only ${found.count} available in pool.`));
        }
      }
      for (const [fname, needed] of Object.entries(parsedOpenFiles)) {
        const found = state.files.find(f => f.name.toLowerCase() === fname.toLowerCase());
        if (!found) {
          info.missingFiles.push({ name: fname, count: needed });
        } else if (found.count && needed > found.count) {
          warnings.push(I18n.t('configurator.warn_not_enough_q', {file: fname, needed: needed, count: found.count}, `File '${fname}': requested ${needed} questions, but only ${found.count} available in pool.`));
        }
      }
      if (info.missingFiles.length > 0) {
        warnings.push(I18n.t('configurator.warn_missing_files_detected', {count: info.missingFiles.length}, `Detected ${info.missingFiles.length} missing question files on server.`));
      }
    }

    // Walidacja ocen
    const reqGrades = ['2.0', '3.0', '3.5', '4.0', '4.5', '5.0'];
    let prevVal = -1;
    for (const g of reqGrades) {
      if (parsedGrades[g] !== undefined) {
        const raw = parsedGrades[g].trim();
        let numVal = parseFloat(raw.replace('%', ''));
        if (isNaN(numVal)) {
          errors.push(I18n.t('configurator.err_invalid_grade_thresh', {grade: g, raw: raw}, `Invalid threshold for grade ${g}: '${raw}'.`));
        } else if (numVal < prevVal) {
          warnings.push(I18n.t('configurator.warn_grades_not_monotonic', {grade: g, raw: raw}, `Grade thresholds do not increase monotonically: grade ${g} (${raw}) is lower than previous.`));
        }
        prevVal = numVal;
      }
    }

    return {
      ok: errors.length === 0,
      errors,
      warnings,
      info
    };
  }

  function checkMissingFilesAndApply(text, sourceName = '', isInitial = false) {
    const val = validateQuizConfig(text);
    parseAndApplyConfig(text);
    renderFilesTable();
    updateCalculations();
    generateConfPreview();
    if (!isInitial) {
      markConfDirty();
      const filesCount = Object.keys(state.selectedCounts).length + Object.keys(state.selectedOpenCounts || {}).length;
      const totalQ = Object.values(state.selectedCounts).reduce((a, b) => a + (parseInt(b, 10) || 0), 0)
        + Object.values(state.selectedOpenCounts || {}).reduce((a, b) => a + (parseInt(b, 10) || 0), 0);
      const filesMsg = filesCount > 0 ? ` (` + I18n.t('configurator.files_and_questions_msg', {questions: totalQ, files: filesCount}, `${totalQ} questions in ${filesCount} files`) + `)` : ` (` + I18n.t('configurator.empty_quiz_msg', null, 'empty quiz') + `)`;
      if (!val.ok) {
        showNotice(I18n.t('configurator.load_validation_errors', {name: sourceName || I18n.t('common.file', null, 'file'), errors: val.errors.join('; ')}, `Loaded '${sourceName || 'file'}', but validation errors detected: ${val.errors.join('; ')}`), 'danger');
      } else if (val.warnings.length > 0) {
        showNotice(I18n.t('configurator.load_warnings_notice', {name: sourceName || I18n.t('common.file', null, 'file'), files: filesMsg, warnings: val.warnings.join('; ')}, `Loaded '${sourceName || 'file'}'${filesMsg}. Warnings: ${val.warnings.join('; ')}`), 'warning');
      } else {
        showNotice(I18n.t('configurator.load_success_notice', {name: sourceName || I18n.t('common.file', null, 'file'), files: filesMsg}, `Successfully loaded and validated configuration '${sourceName || 'file'}'${filesMsg}.`), 'success');
      }
    }
  }

  async function promptResetActiveStats() {
    const activeConf = state.activeConfigName || 'quizz.conf';
    const activeStem = activeConf.replace(/\.(conf|ini)$/i, '');
    const statFile = activeStem + '.stat';
    const choice = confirm(
      I18n.t('configurator.reset_stats_confirm', {conf: activeConf, stat: statFile},
      `Are you sure you want to reset statistics for the active quiz?\n\n` +
      `Configuration file: ${activeConf}\n` +
      `Statistics file: ${statFile}\n\n` +
      `Question database in questions/ remains intact.\n\n` +
      `[OK] -> Reset statistics\n` +
      `[Cancel] -> Cancel operation`)
    );
    if (!choice) return;
    await resetStatsAndLogs(activeConf);
  }

  async function resetStatsAndLogs(targetQuiz = '') {
    const activeConf = targetQuiz || state.activeConfigName || 'quizz.conf';
    const activeStem = activeConf.replace(/\.(conf|ini)$/i, '');
    const statFile = activeStem + '.stat';

    try {
      showNotice(I18n.t('configurator.resetting_stats_notice', {conf: activeConf, stat: statFile}, `Resetting statistics for quiz '${activeConf}' (${statFile})...`), "info");
      const endpoints = [
        `save_config.php?action=reset_stats&quiz=${encodeURIComponent(activeConf)}`,
        `/panel/save_config.php?action=reset_stats&quiz=${encodeURIComponent(activeConf)}`,
        `../save_summary.php?action=reset_stats&quiz=${encodeURIComponent(activeConf)}`,
        `/api/reset_stats?quiz=${encodeURIComponent(activeConf)}`,
        `/panel/api/reset_stats?quiz=${encodeURIComponent(activeConf)}`,
        "save_config.php",
        "../save_summary.php"
      ];
      let ok = false;
      let respMsg = "";

      for (const ep of endpoints) {
        try {
          const res = await fetch(ep, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ action: "reset_stats", quiz: activeConf })
          });
          if (res.ok) {
            const data = await res.json().catch(() => null);
            if (data && data.ok) {
              ok = true;
              respMsg = data.message || I18n.t('configurator.stats_reset_success', {conf: activeConf, stat: statFile}, `Statistics for quiz '${activeConf}' (${statFile}) have been successfully reset.`);
              break;
            }
          }
        } catch (_) {}
      }

      if (!ok) {
        for (const ep of [
          `save_config.php?action=reset_stats&quiz=${encodeURIComponent(activeConf)}`,
          `../save_summary.php?action=reset_stats&quiz=${encodeURIComponent(activeConf)}`,
          `/api/reset_stats?quiz=${encodeURIComponent(activeConf)}`
        ]) {
          try {
            const res = await fetch(ep);
            if (res.ok) {
              const data = await res.json().catch(() => null);
              if (data && data.ok) {
                ok = true;
                respMsg = data.message || I18n.t('configurator.stats_reset_success', {conf: activeConf, stat: statFile}, `Statistics for quiz '${activeConf}' (${statFile}) have been successfully reset.`);
                break;
              }
            }
          } catch (_) {}
        }
      }

      if (ok) {
        showNotice(respMsg, "success");
        alert(respMsg);
      } else {
        showNotice(I18n.t('configurator.reset_stats_fail_alert', null, 'Failed to reset statistics on server.'), 'danger');
        alert(I18n.t('configurator.reset_stats_fail_alert', null, 'Failed to reset statistics on server. Please verify file write permissions.'));
      }
    } catch (err) {
      showNotice(I18n.t('common.error', null, 'Error') + ": " + (err.message || err), "danger");
    }
  }

  async function onDiskQuestionsSelected(event) {
    const files = Array.from(event.target.files);
    if (!files.length) return;

    let selectedNames = [];
    let invalidFiles = [];
    const batchInput = $('#batchCountInput');
    const defaultPerQ = batchInput ? parseInt(batchInput.value, 10) || 2 : 2;

    for (const file of files) {
      const fname = file.name;
      const ext = fname.split('.').pop().toLowerCase();

      // Akceptujemy wyłącznie formaty baz pytań: JSON i TXT
      if (ext !== 'json' && ext !== 'txt') {
        invalidFiles.push(fname);
        continue;
      }

      // Odrzucenie plików konfiguracji, raportów i rejestru
      if (fname === 'quizz_registry.json' || fname === 'quizz_summary.txt' || fname === 'quizz.conf' || fname === 'questions.conf' || fname === 'questions_manifest.json' || fname.startsWith('.')) {
        invalidFiles.push(fname);
        continue;
      }

      // Sprawdzenie czy plik jest już na liście
      let existing = state.files.find((f) => f.name.toLowerCase() === fname.toLowerCase());

      if (!existing) {
        let qCount = 0;
        let isOpenFile = false;
        let hasSingle = false;
        let hasMulti = false;
        let hasOpen = false;
        let lev = '3.0';
        let parsedSource = 'exercises';
        let parsedShort = '';
        let parsedFull = '';
        try {
          const text = await file.text();
          if (ext === 'json') {
            const parsed = JSON.parse(text);
            const rawList = Array.isArray(parsed) ? parsed : (parsed.questions || parsed.pytania || []);
            qCount = rawList.length || 1;
            if (parsed && !Array.isArray(parsed)) {
              lev = normalizeLevelValue(parsed.level ?? parsed.poziom, '3.0');
              parsedSource = normalizeSourceValue(parsed.source ?? parsed.zrodlo, 'exercises');
              parsedShort = parsed.short_name || parsed.shortName || parsed.nazwa_skrocona || '';
              parsedFull = parsed.full_name || parsed.fullName || parsed.nazwa_pelna || '';
            }
            const cat = String((parsed && (parsed.category || parsed.kind || parsed.rodzaj || parsed.type || parsed.typ)) || '').toLowerCase();
            if (Array.isArray(rawList) && rawList.length > 0) {
              rawList.forEach(q => {
                if (!q || typeof q !== 'object') return;
                const qt = String(q.type || q.typ || '').toLowerCase();
                const hasOpts = (q.answers !== undefined || q.odpowiedzi !== undefined || q.options !== undefined);
                if (qt === 'open' || (!hasOpts && (q.answer !== undefined || q.odpowiedz !== undefined || q.modelAnswer !== undefined))) {
                  hasOpen = true;
                } else if (
                  qt === 'multi' ||
                  Array.isArray(q.correct_answers) ||
                  Array.isArray(q.correctAnswers) ||
                  Array.isArray(q.poprawne_odpowiedzi) ||
                  (Array.isArray(q.correct_answer) && q.correct_answer.length > 1) ||
                  (Array.isArray(q.poprawna_odpowiedz) && q.poprawna_odpowiedz.length > 1)
                ) {
                  hasMulti = true;
                } else {
                  hasSingle = true;
                }
              });
            } else {
              if (['open', 'otwarte', 'otwarty'].includes(cat)) hasOpen = true;
              else if (cat === 'multi') hasMulti = true;
              else hasSingle = true;
            }
            isOpenFile = hasOpen && !hasSingle && !hasMulti;
          } else {
            const blocks = text.trim().split(/\n\s*\n/).filter(Boolean);
            qCount = blocks.length;
            blocks.forEach(blk => {
              const corrCnt = blk.split(/\r?\n/).filter(l => /^\s*(\*|\+|\[(?:x|\+)\]|\(\*\))/i.test(l)).length;
              if (corrCnt > 1) hasMulti = true;
              else hasSingle = true;
            });
            const mTxt = fname.match(/^([A-Za-z0-9]+)_.*?(\d{2})/i);
            if (mTxt && mTxt[2]) lev = (parseInt(mTxt[2], 10) / 10).toFixed(1);
          }
        } catch (_) {
          qCount = 10;
          hasSingle = true;
        }

        const m = fname.match(/^([A-Za-z0-9]+)/i);
        const mod = parsedShort || (m ? m[1].toUpperCase() : I18n.t('configurator.badge_file', null, 'FILE'));
        const detCat = isOpenFile ? 'open' : (hasMulti && !hasSingle && !hasOpen ? 'multi' : (hasSingle && !hasMulti && !hasOpen ? 'single' : 'mixed'));

        existing = {
          name: fname,
          format: ext,
          module: mod,
          level: lev,
          source: parsedSource,
          nazwa_skrocona: parsedShort,
          nazwa_pelna: parsedFull,
          count: qCount || 10,
          size: file.size,
          isFromDisk: true,
          is_open: isOpenFile,
          has_single: hasSingle,
          has_multi: hasMulti,
          has_open: hasOpen,
          category: detCat,
          type: detCat,
          typ: isOpenFile ? 'open' : 'closed'
        };
        state.files.push(existing);
      }

      // Zaznaczenie pliku w konfiguracji
      const isFileOpen = isOpenQuestionFile(existing);
      if (isFileOpen) {
        state.selectedOpenCounts[existing.name] = state.selectedOpenCounts[existing.name] || 1;
      } else {
        state.selectedCounts[existing.name] = state.selectedCounts[existing.name] || defaultPerQ;
      }
      selectedNames.push(existing.name);
    }

    event.target.value = '';

    renderFilesTable();
    updateCalculations();
    markConfDirty();

    if (selectedNames.length > 0) {
      showNotice(I18n.t('configurator.disk_files_selected_notice', {count: selectedNames.length}, `Selected from disk (questions folder): ${selectedNames.length} question files. Marked for test.`), 'success');
    }
    if (invalidFiles.length > 0) {
      alert(I18n.t('configurator.invalid_files_skipped', {files: invalidFiles.join('\n')}, `Skipped non-question database files or system files:\n${invalidFiles.join('\n')}\n\nPlease select only valid question files from questions folder.`));
    }
  }

  function onFileUpload(event) {
    const file = event.target.files[0];
    if (!file) return;
    if ($('#fileUploadName')) $('#fileUploadName').textContent = file.name;
    if ($('#cfgTargetFilename')) $('#cfgTargetFilename').value = file.name;
    state.currentLoadedFilename = file.name;
    const reader = new FileReader();
    reader.onload = (e) => {
      const text = e.target.result;
      checkMissingFilesAndApply(text, file.name, false);
      markConfDirty();

      // Dodaj plik do selektora na liście, aby użytkownik widział wczytany plik
      const sel = $('#serverConfigSelect');
      if (sel) {
        let opt = Array.from(sel.options).find((o) => o.value.toLowerCase() === file.name.toLowerCase());
        if (!opt) {
          opt = document.createElement('option');
          opt.value = file.name;
          opt.textContent = `${file.name} - ` + I18n.t('configurator.loaded_from_disk_unsaved', null, '(loaded from disk, not saved on server)');
          sel.prepend(opt);
        }
        sel.value = opt.value;
      }
      showNotice(I18n.t('configurator.disk_conf_loaded_notice', {file: file.name}, `Loaded file '${file.name}' from disk. Click 'Assign as active for quiz' or 'Save as new file' to persist on server.`), 'info');
    };
    reader.readAsText(file, 'utf-8');
    event.target.value = '';
  }

  function showNotice(msg, type = 'success') {
    const el = $('#statusNotice');
    el.hidden = false;
    el.className = `notice notice-${type}`;
    el.textContent = msg;
    clearTimeout(showNotice._timer);
    showNotice._timer = setTimeout(() => {
      el.hidden = true;
    }, 6000);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, (char) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    }[char]));
  }
})();
</script>
</body>
</html>
