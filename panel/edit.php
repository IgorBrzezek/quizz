<?php
declare(strict_types=1);

require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');

// ==============================================================================
// edit.php - Edytor bazy pytań
// Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
// ==============================================================================

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $h, string $n): bool { return $n === '' || (strlen($h) >= strlen($n) && substr_compare($h, $n, -strlen($n)) === 0); }
}
if (!function_exists('str_contains')) {
    function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; }
}

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/auth.php';
quiz_admin_require();

$baseDir = dirname(__DIR__);
$questionsDir = $baseDir . '/questions';
$confDir = $baseDir . '/config_files';

// Aktywna konfiguracja
$activeConfigName = 'quizz.conf';
$activeJsonCandidates = [
    $confDir . '/active_config.json',
    $baseDir . '/active_config.json'
];
foreach ($activeJsonCandidates as $ajc) {
    if (file_exists($ajc)) {
        $rawAct = @file_get_contents($ajc);
        if ($rawAct) {
            $dataAct = json_decode($rawAct, true);
            if (is_array($dataAct) && !empty($dataAct['active_config'])) {
                $c = basename((string)$dataAct['active_config']);
                if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $c)) {
                    $activeConfigName = $c;
                    break;
                }
            }
        }
    }
}
if (!empty($_GET['conf'])) {
    $c = basename((string)$_GET['conf']);
    if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $c)) {
        $activeConfigName = $c;
    }
}

// Ścieżka do aktywnego pliku conf
$activeConfPath = $confDir . '/' . $activeConfigName;
if (!file_exists($activeConfPath) && file_exists($baseDir . '/' . $activeConfigName)) {
    $activeConfPath = $baseDir . '/' . $activeConfigName;
}

// Parsowanie sekcji [files] w aktywnej konfiguracji
$activeConfFilesMap = [];
if (file_exists($activeConfPath)) {
    $lines = preg_split('/\r\n|\r|\n/', (string)@file_get_contents($activeConfPath)) ?: [];
    $inFiles = false;
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || str_starts_with($line, '#') || str_starts_with($line, ';')) continue;
        if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
            $inFiles = (strtolower(trim(substr($line, 1, -1))) === 'files');
            continue;
        }
        if ($inFiles && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $fn = basename(trim($k));
            if ($fn !== '') {
                $activeConfFilesMap[$fn] = (int)trim(preg_replace('/\s+[#;].*$/', '', $v));
            }
        }
    }
}

// Skanowanie katalogu questions/
$allFiles = [];
$activeQuizFiles = [];

if (is_dir($questionsDir)) {
    // Pliki JSON
    $jsonGlobs = glob($questionsDir . '/*.json') ?: [];
    natcasesort($jsonGlobs);
    foreach ($jsonGlobs as $fp) {
        $b = basename($fp);
        if ($b === 'package.json' || $b === 'questions_manifest.json') continue;
        $cnt = 0;
        $shortName = '';
        $fullName = '';
        $version = '1.0.0';
        $fileDate = date('Y-m-d');
        $level = '3.0';
        $source = 'exercises';
        $language = '';

        $raw = @file_get_contents($fp);
        if ($raw !== false) {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                $qList = $data['questions'] ?? $data['pytania'] ?? null;
                if (is_array($qList)) {
                    $cnt = count($qList);
                    $shortName = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
                    $fullName = (string)($data['full_name'] ?? $data['fullName'] ?? $data['nazwa_pelna'] ?? '');
                    $version = (string)($data['version'] ?? $data['wersja'] ?? '1.0.0');
                    $fileDate = (string)($data['date'] ?? $data['data'] ?? date('Y-m-d'));
                    $language = (string)($data['language'] ?? $data['lang'] ?? '');
                    $rawLvl = $data['level'] ?? $data['poziom'] ?? null;
                    if ($rawLvl !== null && $rawLvl !== '') {
                        $lvlNorm = trim(str_replace(',', '.', (string)$rawLvl));
                        if (is_numeric($lvlNorm) && (float)$lvlNorm >= 0) {
                            $level = sprintf('%.1f', (float)$lvlNorm);
                        }
                    }
                    $rawSrc = strtolower(trim((string)($data['source'] ?? $data['zrodlo'] ?? '')));
                    if (in_array($rawSrc, ['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'], true)) {
                        $source = 'lectures';
                    }
                } else {
                    $cnt = count($data);
                }
            }
        }

        if ($shortName === '') {
            if (preg_match('/^([A-Za-z0-9]+)_/i', $b, $m)) {
                $shortName = strtoupper($m[1]);
            } else {
                $shortName = pathinfo($b, PATHINFO_FILENAME);
            }
        }
        if ($fullName === '') {
            $fullName = $b;
        }
        $language = strtoupper(trim($language));

        $srcBadgeLabel = $source === 'lectures' ? 'L' : 'E';
        $item = [
            'name' => $b,
            'format' => 'json',
            'count' => $cnt,
            'size' => filesize($fp),
            'short_name' => $shortName,
            'full_name' => $fullName,
            'version' => $version,
            'date' => $fileDate,
            'level' => $level,
            'source' => $source,
            'language' => $language,
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => ($fullName !== $b ? "{$fullName} ({$b})" : $b) . " [" . ($language !== '' ? $language : 'Unknown') . " | {$srcBadgeLabel} | " . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . " | v{$version}]"
        ];
        $allFiles[] = $item;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }

    // TXT files
    $txtGlobs = glob($questionsDir . '/*.txt') ?: [];
    natcasesort($txtGlobs);
    foreach ($txtGlobs as $fp) {
        $b = basename($fp);
        if (str_contains($b, 'summary') || str_contains($b, 'stat') || str_contains($b, 'registry')) continue;
        $cnt = 0;
        $raw = @file_get_contents($fp);
        $shortName = '';
        $fullName = $b;
        $version = '1.0.0';
        $fileDate = date('Y-m-d', filemtime($fp));
        $level = '3.0';
        $source = 'exercises';
        $language = '';
        if ($raw !== false) {
            if (preg_match_all('/^#\s*([^:]+):\s*(.*)$/m', $raw, $mHdrs, PREG_SET_ORDER)) {
                foreach ($mHdrs as $h) {
                    $k = function_exists('mb_strtolower') ? mb_strtolower(trim($h[1])) : strtolower(trim($h[1]));
                    $v = trim($h[2]);
                    if (str_contains($k, 'skrócona') || str_contains($k, 'skrocona') || str_contains($k, 'short') || $k === 'kod') $shortName = $v;
                    elseif (str_contains($k, 'pełna') || str_contains($k, 'pelna') || str_contains($k, 'full') || $k === 'nazwa' || $k === 'title') $fullName = $v;
                    elseif (str_contains($k, 'wersja') || $k === 'version') $version = $v;
                    elseif (str_contains($k, 'data') || $k === 'date') $fileDate = $v;
                    elseif (str_contains($k, 'language') || str_contains($k, 'jezyk') || str_contains($k, 'język')) $language = $v;
                }
            }
            $noComments = preg_replace('/^#.*$/m', '', $raw);
            $blocks = preg_split('/\n\s*\n/', trim($noComments));
            $cnt = $blocks ? count(array_filter($blocks, 'strlen')) : 0;
        }
        if (!$shortName) {
            if (preg_match('/^([A-Za-z0-9]+)_/i', $b, $m)) {
                $shortName = strtoupper($m[1]);
            } else {
                $shortName = pathinfo($b, PATHINFO_FILENAME);
            }
        }
        $language = strtoupper(trim($language));
        $item = [
            'name' => $b,
            'format' => 'txt',
            'count' => $cnt,
            'size' => filesize($fp),
            'short_name' => $shortName,
            'full_name' => $fullName,
            'version' => $version,
            'date' => $fileDate,
            'level' => $level,
            'source' => $source,
            'language' => $language,
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => "{$b} [" . ($language !== '' ? $language : 'Unknown') . " | TXT | " . __t('configurator.source_exercises', [], 'E - EXERCISES') . " | " . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . " | v{$version}]"
        ];
        $allFiles[] = $item;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }
}

// Zliczenie formatów plików
$jsonCount = 0;
$txtCount = 0;
foreach ($allFiles as $f) {
    if (($f['format'] ?? '') === 'json') $jsonCount++;
    elseif (($f['format'] ?? '') === 'txt') $txtCount++;
}
$allCount = count($allFiles);

// Ustalenie domyślnie zaznaczonego pliku
$defaultSelectedFile = '';
if (!empty($_GET['file'])) {
    $reqFile = basename((string)$_GET['file']);
    foreach ($allFiles as $f) {
        if ($f['name'] === $reqFile) {
            $defaultSelectedFile = $reqFile;
            break;
        }
    }
}
if ($defaultSelectedFile === '') {
    if (!empty($activeQuizFiles)) {
        $defaultSelectedFile = $activeQuizFiles[0]['name'];
    } elseif (!empty($allFiles)) {
        $defaultSelectedFile = $allFiles[0]['name'];
    }
}

$initialEdit = [
    'files' => $allFiles,
    'activeQuizFiles' => $activeQuizFiles,
    'activeConfig' => $activeConfigName,
    'defaultSelectedFile' => $defaultSelectedFile
];
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(__t('editor.title_tag', [], 'Question Database Editor - Admin Panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="../images/favicon-32x32.png">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
<style>
* {
  box-sizing: border-box;
  border-radius: 0 !important;
}

[hidden] {
  display: none !important;
}

:root {
  --bg: #f8fafc;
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

.wrap {
  max-width: 1400px;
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
  font-size: 0.78rem;
  color: #cbd5e1;
  line-height: 1.2;
}

.topbar-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

header.topbar .topbar-actions .btn {
  font-weight: 700;
  border-radius: 0 !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
  transition: all 0.18s ease-in-out;
}

header.topbar .topbar-actions .btn-white {
  background: #ffffff !important;
  color: var(--brand) !important;
  border: 1px solid #ffffff !important;
}

header.topbar .topbar-actions .btn-white:hover {
  background: #f1f5f9 !important;
  color: #0f172a !important;
  border-color: #cbd5e1 !important;
  box-shadow: 0 3px 8px rgba(0, 0, 0, 0.22) !important;
}

header.topbar .topbar-actions .btn-ghost {
  background: rgba(255, 255, 255, 0.12) !important;
  color: #ffffff !important;
  border: 1px solid rgba(255, 255, 255, 0.45) !important;
}

header.topbar .topbar-actions .btn-ghost:hover {
  background: #ffffff !important;
  color: #0f172a !important;
  border-color: #ffffff !important;
  box-shadow: 0 3px 8px rgba(0, 0, 0, 0.22) !important;
}

header.topbar .topbar-actions .btn-primary {
  background: #2563eb !important;
  color: #ffffff !important;
  border: 1px solid #3b82f6 !important;
}

header.topbar .topbar-actions .btn-primary:hover {
  background: #1d4ed8 !important;
  color: #ffffff !important;
  border-color: #60a5fa !important;
  box-shadow: 0 3px 8px rgba(0, 0, 0, 0.22) !important;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 7px 14px;
  font-size: 0.88rem;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  border: 1px solid transparent;
  transition: background 0.15s, border-color 0.15s, color 0.15s;
  background: #ffffff;
  color: var(--text);
}

.btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.btn-primary {
  background: var(--accent);
  color: #ffffff;
  border-color: var(--accent);
}

.btn-primary:hover:not(:disabled) {
  background: #1d4ed8;
}

.btn-open {
  background: #ede9fe;
  color: #6d28d9;
  border-color: #c4b5fd;
  font-weight: 700;
}

.btn-open:hover:not(:disabled) {
  background: #ddd6fe;
  color: #5b21b6;
  border-color: #a78bfa;
}

.btn-dark {
  background: var(--brand);
  color: #ffffff;
  border-color: var(--brand);
}

.btn-dark:hover:not(:disabled) {
  background: var(--brand-dark);
}

.btn-success {
  background: var(--success);
  color: #ffffff;
  border-color: var(--success);
}

.btn-success:hover:not(:disabled) {
  background: #166534;
}

.btn-danger {
  background: var(--danger);
  color: #ffffff;
  border-color: var(--danger);
}

.btn-danger:hover:not(:disabled) {
  background: #991b1b;
}

.btn-ghost {
  background: transparent;
  border-color: var(--line-strong);
  color: var(--text);
}

.btn-ghost:hover:not(:disabled) {
  background: #f1f5f9;
}

.btn-white {
  background: #ffffff;
  color: var(--brand);
  border-color: #ffffff;
}

.btn-white:hover:not(:disabled) {
  background: #f8fafc;
}

.btn-sm {
  padding: 4px 8px;
  font-size: 0.8rem;
}

/* PASEK ZARZĄDZANIA PLIKIEM */
.file-bar {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 12px 18px;
  margin: 20px 0 16px 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}

.file-bar-left {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  width: 100%;
}

.file-bar-badges {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.file-bar-right {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding-top: 10px;
  border-top: 1px solid var(--line);
}

.file-bar .btn {
  height: 36px;
  padding: 0 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  line-height: 1;
  white-space: nowrap;
  margin: 0;
}

.file-bar select {
  height: 36px;
  box-sizing: border-box;
}

.select-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: nowrap;
  white-space: nowrap;
  flex-shrink: 0;
}

.select-wrap label {
  font-size: 0.82rem;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--muted);
  white-space: nowrap;
  flex-shrink: 0;
}

/* PRZYCISKI FORMATU PLIKU (WSZYSTKIE, JSON, TXT) */
.file-format-tabs {
  display: inline-flex;
  align-items: stretch;
  border: 1px solid var(--line-strong);
  background: #ffffff;
  position: relative;
  z-index: 5;
  box-shadow: 0 1px 2px rgba(0,0,0,0.05);
  flex-shrink: 0;
}

.btn-file-filter {
  height: 36px;
  padding: 0 10px;
  background: #ffffff;
  border: none;
  border-right: 1px solid var(--line);
  color: var(--muted);
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer !important;
  pointer-events: auto !important;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  line-height: 1;
  transition: all 0.15s ease;
  user-select: none;
  outline: none;
  white-space: nowrap;
  flex-shrink: 0;
}

.btn-file-filter * {
  pointer-events: none !important;
}

.btn-file-filter:last-child {
  border-right: none;
}

.btn-file-filter:hover:not(.active) {
  background: #e2e8f0;
  color: var(--brand);
}

.btn-file-filter.active {
  background: var(--brand);
  color: #ffffff;
  font-weight: 800;
}

.btn-file-filter .filter-count {
  font-size: 0.72rem;
  padding: 2px 5px;
  background: rgba(0, 0, 0, 0.08);
  font-family: var(--mono);
}

.btn-file-filter.active .filter-count {
  background: rgba(255, 255, 255, 0.28);
  color: #ffffff;
}

/* POLE SZYBKIEGO FILTROWANIA PLIKÓW */
.file-search-wrap {
  position: relative;
  display: inline-flex;
  align-items: center;
  flex-shrink: 0;
}

#fileFilterInput {
  height: 36px;
  width: 170px;
  padding: 4px 26px 4px 10px;
  font-size: 0.85rem;
  border: 1px solid var(--line-strong);
  box-sizing: border-box;
  background: #ffffff;
  flex-shrink: 0;
}

#fileFilterInput:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 1px var(--accent);
}

.btn-clear-filter {
  position: absolute;
  right: 6px;
  top: 50%;
  transform: translateY(-50%);
  background: transparent;
  border: none;
  font-size: 0.85rem;
  color: var(--muted);
  cursor: pointer;
  padding: 2px 4px;
  line-height: 1;
}

.btn-clear-filter:hover {
  color: var(--danger);
}

#fileSelector {
  height: 36px;
  width: 320px;
  min-width: 320px;
  max-width: 320px;
  font-weight: 600;
  box-sizing: border-box;
  flex-shrink: 0;
  text-overflow: ellipsis;
}

#fileFilterMatchCount {
  font-size: 0.78rem;
  color: var(--muted);
  font-weight: 600;
  white-space: nowrap;
  display: inline-block;
  min-width: 60px;
  width: 60px;
  text-align: center;
  flex-shrink: 0;
  font-variant-numeric: tabular-nums;
}

/* PANEL METADANYCH PLIKU */
.file-meta-bar {
  background: #ffffff;
  border: 1px solid var(--line);
  border-top: none;
  padding: 12px 18px;
  margin-bottom: 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  box-sizing: border-box;
  min-height: 52px;
}

.file-meta-left {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  flex: 1;
}

#fileMetaShort {
  width: 90px;
  flex: 0 0 90px;
  font-size: 0.82rem;
  padding: 4px 8px;
  font-weight: 700;
  border: 1px solid var(--line);
}

#fileMetaFull {
  width: 320px;
  flex: 1 1 320px;
  font-size: 0.82rem;
  padding: 4px 8px;
  border: 1px solid var(--line);
}

#fileMetaVersion {
  width: 65px;
  flex: 0 0 65px;
  font-size: 0.82rem;
  padding: 4px 8px;
  font-weight: 700;
  border: 1px solid var(--line);
}

#fileMetaDate {
  width: 130px;
  flex: 0 0 130px;
  font-size: 0.82rem;
  padding: 4px 8px;
  border: 1px solid var(--line);
}

#fileMetaLevel {
  width: 78px;
  flex: 0 0 78px;
  font-size: 0.82rem;
  padding: 4px 6px;
  font-weight: 700;
  border: 1px solid var(--line);
}

#fileMetaSource {
  width: 145px;
  flex: 0 0 145px;
  font-size: 0.82rem;
  padding: 4px 6px;
  font-weight: 700;
  border: 1px solid var(--line);
}

#fileMetaLanguage {
  width: 145px;
  flex: 0 0 145px;
  font-size: 0.82rem;
  padding: 4px 6px;
  font-weight: 700;
  border: 1px solid var(--line);
}

select, input[type="text"], input[type="number"], textarea {
  font-family: inherit;
  font-size: 0.9rem;
  padding: 7px 10px;
  border: 1px solid var(--line-strong);
  background: #ffffff;
  color: var(--text);
  outline: none;
}

select:focus, input:focus, textarea:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 1px var(--accent);
}

.file-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  background: #f1f5f9;
  border: 1px solid var(--line);
  font-size: 0.82rem;
  font-family: var(--mono);
  min-width: 340px;
  box-sizing: border-box;
  justify-content: flex-start;
}

.status-indicator {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.82rem;
  font-weight: 700;
  padding: 4px 10px;
}

.status-saved {
  background: #f0fdf4;
  color: #166534;
  border: 1px solid #bbf7d0;
}

.status-dirty {
  background: #fffbeb;
  color: #92400e;
  border: 1px solid #fde68a;
}

/* ALERT / NOTYFIKACJA */
.notice {
  padding: 10px 14px;
  margin-bottom: 16px;
  font-size: 0.9rem;
  border: 1px solid transparent;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.notice-success {
  background: #f0fdf4;
  color: #166534;
  border-color: #bbf7d0;
}

.notice-warning {
  background: #fffbeb;
  color: #92400e;
  border-color: #fde68a;
}

.notice-danger {
  background: #fef2f2;
  color: #991b1b;
  border-color: #fecaca;
}

.notice-info {
  background: #eff6ff;
  color: #1e40af;
  border-color: #bfdbfe;
}

/* GŁÓWNY UKŁAD SPLIT: 2 KOLUMNY */
.editor-layout {
  display: grid;
  grid-template-columns: 340px 1fr;
  gap: 20px;
  align-items: start;
  margin-bottom: 40px;
}

@media (max-width: 980px) {
  .editor-layout {
    grid-template-columns: 1fr;
  }
}

/* LEWA KOLUMNA: LISTA PYTAŃ */
.sidebar-panel {
  background: #ffffff;
  border: 1px solid var(--line);
  display: flex;
  flex-direction: column;
  max-height: calc(100vh - 180px);
  position: sticky;
  top: 16px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}

.sidebar-header {
  padding: 12px 14px;
  border-bottom: 1px solid var(--line);
  background: #f8fafc;
}

.sidebar-title {
  margin: 0 0 8px 0;
  font-size: 0.95rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sidebar-search {
  width: 100%;
  font-size: 0.85rem;
  padding: 6px 8px;
}

.sidebar-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border-bottom: 1px solid var(--line);
  background: #ffffff;
  box-sizing: border-box;
}

.sidebar-toolbar > div {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  flex: 1 0 100%;
}

.sidebar-toolbar > .btn {
  flex: 1 1 auto;
  white-space: nowrap;
  max-width: 100%;
}

.question-list {
  overflow-y: auto;
  flex: 1;
  list-style: none;
  margin: 0;
  padding: 0;
}

.q-item {
  padding: 10px 14px;
  border-bottom: 1px solid var(--line);
  cursor: pointer;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  transition: background 0.1s;
}

.q-item:hover {
  background: #f8fafc;
}

.q-item.active {
  background: var(--brand-light);
  border-left: 4px solid var(--brand);
}

.q-item-num {
  font-weight: 800;
  font-size: 0.88rem;
  color: var(--brand);
  min-width: 28px;
}

.q-item-body {
  flex: 1;
  min-width: 0;
}

.q-item-text {
  font-size: 0.84rem;
  font-weight: 600;
  color: var(--text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  margin-bottom: 3px;
}

.q-item-sub {
  font-size: 0.74rem;
  color: var(--muted);
  display: flex;
  align-items: center;
  gap: 8px;
}

.q-badge {
  padding: 1px 5px;
  font-size: 0.72rem;
  font-weight: 700;
  background: #e2e8f0;
  color: #334155;
}

.q-badge-open {
  background: #ede9fe !important;
  color: #6d28d9 !important;
}

.q-badge-single {
  background: #e0f2fe !important;
  color: #0369a1 !important;
}

.q-badge-multi {
  background: #fef3c7 !important;
  color: #b45309 !important;
}

.q-badge-correct {
  background: #dcfce7;
  color: #15803d;
}

.q-badge-warn {
  background: #fee2e2;
  color: #b91c1c;
}

.sidebar-footer {
  padding: 10px 14px;
  border-top: 1px solid var(--line);
  background: #f8fafc;
  display: flex;
  gap: 8px;
}

/* PRAWA KOLUMNA: FORMULARZ EDYCJI */
.main-panel {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 20px 24px;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}

.tab-nav {
  display: flex;
  border-bottom: 2px solid var(--line);
  margin-bottom: 20px;
  gap: 4px;
}

.tab-link {
  background: transparent;
  border: none;
  border-bottom: 3px solid transparent;
  padding: 8px 16px;
  font-weight: 700;
  font-size: 0.9rem;
  cursor: pointer;
  color: var(--muted);
  margin-bottom: -2px;
}

.tab-link.active {
  color: var(--brand);
  border-bottom-color: var(--brand);
  background: #f8fafc;
}

.q-edit-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 20px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--line);
  flex-wrap: wrap;
}

.q-edit-title {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 800;
}

.q-meta-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  align-items: end;
  gap: 14px;
  margin-bottom: 20px;
  background: #f8fafc;
  padding: 12px 16px;
  border: 1px solid var(--line);
}

.q-meta-grid .form-group {
  height: 100%;
  justify-content: space-between;
  min-width: 0;
}

.q-meta-grid input[type="number"],
.q-meta-grid select {
  width: 100%;
  height: 36px;
  box-sizing: border-box;
}

.q-meta-grid .q-correct-letter {
  display: flex;
  align-items: center;
  height: 36px;
  font-weight: 700;
  color: var(--success);
  font-size: 1rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

@media (max-width: 820px) {
  .q-meta-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.form-group label {
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--text);
  text-transform: uppercase;
  letter-spacing: 0.02em;
}

.q-textarea {
  width: 100%;
  min-height: 90px;
  resize: vertical;
  font-size: 0.96rem;
  line-height: 1.5;
  font-family: inherit;
}

.answers-section {
  margin-top: 24px;
}

.answers-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
  gap: 12px;
  flex-wrap: wrap;
}

.answers-title {
  margin: 0;
  font-size: 1rem;
  font-weight: 800;
}

.answers-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.ans-row {
  display: flex;
  align-items: stretch;
  gap: 10px;
  border: 1px solid var(--line);
  background: #ffffff;
  padding: 10px;
  transition: border-color 0.15s, background 0.15s;
}

.ans-row.is-correct {
  border: 2px solid var(--success);
  background: #f0fdf4;
}

.ans-radio-label {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0 8px;
  cursor: pointer;
  background: #f8fafc;
  border: 1px solid var(--line);
  user-select: none;
}

.ans-radio-label input[type="radio"] {
  cursor: pointer;
  width: 18px;
  height: 18px;
  accent-color: var(--success);
}

.ans-letter {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  font-weight: 800;
  font-size: 1rem;
  color: var(--brand);
  background: #eff6ff;
  border: 1px solid #bfdbfe;
}

.ans-input-wrap {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.ans-input {
  width: 100%;
  font-size: 0.92rem;
  padding: 8px 10px;
}

.ans-badge {
  align-self: flex-start;
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--success);
}

.ans-actions {
  display: flex;
  align-items: center;
  gap: 4px;
}

/* PODGLĄD W CZASIE RZECZYWISTYM */
.preview-box {
  margin-top: 30px;
  border: 1px solid var(--line);
  background: #f8fafc;
  padding: 18px 20px;
}

.preview-kicker {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--muted);
  letter-spacing: 0.05em;
  margin-bottom: 8px;
}

.preview-question {
  font-size: 1.05rem;
  font-weight: 700;
  color: var(--text);
  margin-bottom: 14px;
}

.preview-options {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.preview-option-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 12px;
  background: #ffffff;
  border: 1px solid var(--line);
  font-size: 0.9rem;
}

.preview-option-item.highlight-correct {
  border-color: var(--success);
  background: #f0fdf4;
  font-weight: 600;
}

/* KOD JSON VIEW */
.json-editor-wrap {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.json-textarea {
  width: 100%;
  min-height: 480px;
  font-family: var(--mono);
  font-size: 0.88rem;
  line-height: 1.45;
  white-space: pre;
  tab-size: 2;
}

/* MODAL */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  z-index: 1000;
}

.modal-card {
  background: #ffffff;
  border: 1px solid var(--line);
  max-width: 580px;
  width: 100%;
  padding: 24px;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
}

.modal-title {
  margin-top: 0;
  margin-bottom: 12px;
  font-size: 1.25rem;
  font-weight: 800;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}

/* STOPKA */
footer.footer {
  border-top: 1px solid var(--line);
  padding: 16px 0;
  color: var(--muted);
  font-size: 0.82rem;
  text-align: center;
  background: #ffffff;
}
footer.footer a,
footer.footer a:hover {
  color: inherit;
  text-decoration: none;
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

/* Ensure non-EN button labels wrap cleanly without clipping or overflowing narrow containers */
html:not([lang="en"]) .sidebar-toolbar > .btn {
  white-space: normal;
  min-height: 30px;
  text-align: center;
}
@media (max-width: 520px) {
  html:not([lang="en"]) header.topbar .topbar-actions .btn-nav,
  html:not([lang="en"]) header.topbar .topbar-actions .btn-logout {
    white-space: normal;
    height: auto !important;
    min-height: 34px;
    padding: 6px 13px !important;
    text-align: center;
  }
}

</style>
<script>
  window.__INITIAL_FILES__ = <?= json_encode($initialEdit, JSON_UNESCAPED_UNICODE) ?>;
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
        <h1 class="brand-title" id="topSubject"><?= htmlspecialchars(__t('editor.brand_title')) ?></h1>
        <small class="brand-version" id="topVersion"><?= htmlspecialchars(__t('common.admin_panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></small>
        <div class="brand-active-config" style="font-size:0.8rem;color:#cbd5e1;margin-top:2px">
          <span><?= htmlspecialchars(__t('common.active_config')) ?>: <a href="configurator.php" style="color:#ffffff;font-weight:700;text-decoration:underline" title="<?= htmlspecialchars(__t('common.open_in_configurator', [], 'Open in configurator')) ?>"><strong id="lblActiveConfigTop">quizz.conf</strong></a></span>
        </div>
      </div>
    </div>
    <div class="topbar-actions">
      <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
      <a href="configurator.php" class="btn btn-nav btn-nav-configurator"><?= htmlspecialchars(__t('nav.configurator')) ?></a>
      <a href="edit.php" class="btn btn-nav btn-nav-editor"><?= htmlspecialchars(__t('nav.editor')) ?></a>
      <a href="stats.php" class="btn btn-nav btn-nav-stats"><?= htmlspecialchars(__t('nav.stats')) ?></a>
      <a href="convert.php" class="btn btn-nav btn-nav-converter"><?= htmlspecialchars(__t('nav.converter')) ?></a>
      <a href="../qlist/qlist.php" class="btn btn-nav btn-nav-qlist"><?= htmlspecialchars(__t('nav.question_list')) ?></a>
      <a href="../quizz.php" target="_blank" class="btn btn-nav btn-nav-quiz"><?= htmlspecialchars(__t('nav.run_quiz')) ?> ↗</a>
      <a href="logout.php" class="btn btn-logout" title="<?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?>"><?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?></a>
    </div>
  </div>
</header>

<main class="wrap">
  <!-- Pasek pliku pytań -->
  <div class="file-bar">
    <div class="select-wrap">
      <label for="fileSelector"><?= htmlspecialchars(__t('editor.file_label')) ?></label>

      <!-- Przyciski wyboru formatu: Wszystkie, JSON, TXT -->
      <div class="file-format-tabs" role="group" aria-label="<?= htmlspecialchars(__t('editor.filter_format_label')) ?>">
        <button type="button" class="btn-file-filter active" data-format="all" id="btnFilterFormatAll" title="<?= htmlspecialchars(__t('editor.filter_all_title')) ?>">
          <?= htmlspecialchars(__t('editor.all_files')) ?> <span class="filter-count" id="cntAllFiles"><?= $allCount ?></span>
        </button>
        <button type="button" class="btn-file-filter" data-format="json" id="btnFilterFormatJson" title="<?= htmlspecialchars(__t('editor.filter_json_title')) ?>">
          JSON <span class="filter-count" id="cntJsonFiles"><?= $jsonCount ?></span>
        </button>
        <button type="button" class="btn-file-filter" data-format="txt" id="btnFilterFormatTxt" title="<?= htmlspecialchars(__t('editor.filter_txt_title')) ?>">
          TXT <span class="filter-count" id="cntTxtFiles"><?= $txtCount ?></span>
        </button>
      </div>

      <!-- Pole wyszukiwania / filtrowania po nazwie lub fragmencie -->
      <div class="file-search-wrap">
        <input type="text" id="fileFilterInput" placeholder="<?= htmlspecialchars(__t('editor.search_file_placeholder')) ?>" title="<?= htmlspecialchars(__t('editor.search_file_title')) ?>">
        <button type="button" id="btnClearFileFilter" title="<?= htmlspecialchars(__t('editor.clear_filter_title')) ?>" class="btn-clear-filter" hidden>✕</button>
      </div>

      <select id="fileSourceFilter" title="<?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>" style="font-size:0.82rem;font-weight:600;padding:6px 8px;border:1px solid var(--line-strong);background:#ffffff">
        <option value="all"><?= htmlspecialchars(__t('configurator.source_filter_all', [], 'All (L + E)')) ?></option>
        <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
        <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
      </select>

      <!-- Rozwijana lista plików -->
      <select id="fileSelector">
        <?php if (empty($allFiles)): ?>
          <option value=""><?= htmlspecialchars(__t('converter.no_files_detected', [], 'No files detected in questions/')) ?></option>
        <?php else: ?>
          <?php if (!empty($activeQuizFiles)): ?>
            <optgroup label="⭐ <?= htmlspecialchars(__t('common.active_config')) ?> (<?= htmlspecialchars($activeConfigName) ?>)">
              <?php foreach ($activeQuizFiles as $f): ?>
                <option value="<?= htmlspecialchars($f['name']) ?>" <?= ($f['name'] === $defaultSelectedFile ? 'selected="selected"' : '') ?>>
                  <?= htmlspecialchars($f['label']) ?><?= ($f['draw_count'] ? (" — " . htmlspecialchars(__t('editor.draws_count', ['count' => $f['draw_count']]))) : '') ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
          <optgroup label="📁 <?= htmlspecialchars(__t('editor.all_files')) ?> (<?= count($allFiles) ?>)">
            <?php foreach ($allFiles as $f): ?>
              <option value="<?= htmlspecialchars($f['name']) ?>" <?= ($f['name'] === $defaultSelectedFile && empty($activeQuizFiles) ? 'selected="selected"' : '') ?>>
                <?= htmlspecialchars($f['label']) ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
      </select>

      <span id="fileFilterMatchCount" title="<?= htmlspecialchars(__t('editor.filter_match_title')) ?>"></span>
    </div>

    <div class="file-bar-right">
      <button type="button" class="btn btn-dark" id="btnSaveServer" title="<?= htmlspecialchars(__t('editor.btn_save_server_title')) ?>">
        <?= htmlspecialchars(__t('editor.save_server_btn')) ?>
      </button>
      <button type="button" class="btn btn-primary" id="btnSaveAs" title="<?= htmlspecialchars(__t('editor.btn_save_as_title')) ?>">
        <?= htmlspecialchars(__t('editor.save_as_btn')) ?>
      </button>
      <button type="button" class="btn btn-ghost" id="btnNewFile" title="<?= htmlspecialchars(__t('editor.btn_new_file_title')) ?>">
        <?= htmlspecialchars(__t('editor.new_file_btn')) ?>
      </button>
      <button type="button" class="btn btn-ghost" id="btnDownloadJson" title="<?= htmlspecialchars(__t('editor.btn_download_title')) ?>">
        <?= htmlspecialchars(__t('editor.download_file_btn')) ?>
      </button>
      <label class="btn btn-ghost" style="cursor:pointer" title="<?= htmlspecialchars(__t('editor.btn_load_disk_title')) ?>">
        <?= htmlspecialchars(__t('editor.load_disk_btn')) ?>
        <input type="file" id="fileUploadInput" accept=".json,.txt" style="display:none">
      </label>
      <button type="button" class="btn btn-ghost" id="btnReloadFile" title="<?= htmlspecialchars(__t('editor.btn_reload_title')) ?>">
        <?= htmlspecialchars(__t('common.refresh')) ?>
      </button>
      <button type="button" class="btn btn-ghost" id="btnValidateAll" title="<?= htmlspecialchars(__t('editor.btn_validate_all_title')) ?>">
        <?= htmlspecialchars(__t('editor.btn_validate_all')) ?>
      </button>

      <span class="file-badge" id="fileInfoBadge">questions/ —</span>
      <span class="status-indicator status-saved" id="saveStatusIndicator"><?= htmlspecialchars(__t('editor.status_saved')) ?></span>
    </div>
  </div>

  <!-- Panel metadanych pliku bazy pytań -->
  <div id="fileMetaBar" class="file-meta-bar">
    <div class="file-meta-left">
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaShort" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('editor.meta_short_label')) ?></label>
        <input type="text" id="fileMetaShort" placeholder="<?= htmlspecialchars(__t('editor.meta_short_placeholder')) ?>">
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex:1">
        <label for="fileMetaFull" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('editor.meta_full_label')) ?></label>
        <input type="text" id="fileMetaFull" placeholder="<?= htmlspecialchars(__t('editor.meta_full_placeholder')) ?>">
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaVersion" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('common.version_label')) ?></label>
        <input type="text" id="fileMetaVersion" placeholder="1.0.0">
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaDate" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('common.date_label')) ?></label>
        <input type="date" id="fileMetaDate">
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaLevel" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?>:</label>
        <select id="fileMetaLevel">
          <option value="3.0">3.0</option>
          <option value="4.0">4.0</option>
          <option value="5.0">5.0</option>
          <option value="0.0">0.0</option>
        </select>
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaSource" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>:</label>
        <select id="fileMetaSource">
          <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
          <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
        </select>
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-shrink:0">
        <label for="fileMetaLanguage" style="font-size:0.78rem;font-weight:700;color:var(--muted);white-space:nowrap"><?= htmlspecialchars(__t('editor.meta_language_label', [], 'Language:')) ?></label>
        <select id="fileMetaLanguage">
          <?php foreach (I18nManager::$supportedLanguages as $langCode => $langInfo): ?>
          <option value="<?= htmlspecialchars($langCode) ?>"><?= htmlspecialchars($langCode . ' - ' . $langInfo['native']) ?></option>
          <?php endforeach; ?>
          <option value="MULTI">MULTI</option>
        </select>
      </div>
    </div>
    <div style="font-size:0.75rem;color:var(--muted);white-space:nowrap;flex-shrink:0">
      <?= __t('editor.meta_version_hint') ?>
    </div>
  </div>

  <!-- Baner powiadomień -->
  <div id="noticeBanner" class="notice" hidden></div>

  <!-- Główny edytor dwukolumnowy -->
  <div class="editor-layout">
    <!-- LEWA STRONA: Nawigator pytań -->
    <aside class="sidebar-panel">
      <div class="sidebar-header">
        <div class="sidebar-title">
          <span id="sidebarQuestionsTitle"><?= htmlspecialchars(__t('editor.questions_in_file', ['count' => 0])) ?></span>
          <span id="totalQuestionsCount" style="display:none">0</span>
          <span style="font-size:0.75rem;color:var(--muted);font-weight:normal" id="moduleLevelInfo">-</span>
        </div>
        <input type="text" class="sidebar-search" id="questionSearch" placeholder="<?= htmlspecialchars(__t('editor.filter_q_placeholder')) ?>">
      </div>

      <div class="sidebar-toolbar">
        <div style="display:flex;gap:4px">
          <button type="button" class="btn btn-sm btn-dark" id="btnAddQuestionSingle" title="<?= htmlspecialchars(__t('editor.add_single_q_title', [], 'Dodaj pytanie jednokrotnego wyboru (Single)')) ?>">+ Single</button>
          <button type="button" class="btn btn-sm btn-primary" id="btnAddQuestionMulti" title="<?= htmlspecialchars(__t('editor.add_multi_q_title', [], 'Dodaj pytanie wielokrotnego wyboru (Multi)')) ?>">+ Multi</button>
          <button type="button" class="btn btn-sm btn-open" id="btnAddQuestionOpen" title="<?= htmlspecialchars(__t('editor.add_open_q_title', [], 'Dodaj pytanie otwarte (Open)')) ?>">+ Open</button>
        </div>
        <button type="button" class="btn btn-sm btn-ghost" id="btnDuplicateCurrent" title="<?= htmlspecialchars(__t('editor.duplicate')) ?>">
          <?= htmlspecialchars(__t('editor.duplicate')) ?>
        </button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnRenumber" title="<?= htmlspecialchars(__t('editor.btn_renumber_title')) ?>">
          <?= htmlspecialchars(__t('editor.btn_renumber')) ?>
        </button>
      </div>

      <ul class="question-list" id="questionList">
        <!-- Renderowane dynamicznie -->
      </ul>

      <div class="sidebar-footer">
        <button type="button" class="btn btn-sm btn-ghost" style="width:100%" id="btnDeleteCurrent" title="<?= htmlspecialchars(__t('editor.btn_delete_q_title')) ?>">
          <?= htmlspecialchars(__t('editor.delete_question_btn')) ?>
        </button>
      </div>
    </aside>

    <!-- PRAWA STRONA: Właściwy formularz edycji -->
    <section class="main-panel">
      <div class="tab-nav">
        <button type="button" class="tab-link active" id="tabVisual"><?= htmlspecialchars(__t('editor.tab_form')) ?></button>
        <button type="button" class="tab-link" id="tabJson"><?= htmlspecialchars(__t('editor.tab_json')) ?></button>
      </div>

      <!-- KARTA 1: WIZUALNA -->
      <div id="viewVisual">
        <div class="q-edit-header">
          <div>
            <h2 class="q-edit-title" id="currentQHeading"><?= htmlspecialchars(__t('editor.question_num', ['number' => 1])) ?></h2>
            <span style="font-size:0.82rem;color:var(--muted)"><?= htmlspecialchars(__t('editor.q_edit_subtitle')) ?></span>
          </div>
          <div style="display:flex;gap:6px">
            <button type="button" class="btn btn-sm btn-ghost" id="btnMoveUp" title="▲ <?= htmlspecialchars(__t('editor.btn_move_up')) ?>">▲ <?= htmlspecialchars(__t('editor.btn_move_up')) ?></button>
            <button type="button" class="btn btn-sm btn-ghost" id="btnMoveDown" title="▼ <?= htmlspecialchars(__t('editor.btn_move_down')) ?>">▼ <?= htmlspecialchars(__t('editor.btn_move_down')) ?></button>
          </div>
        </div>

        <div class="q-meta-grid">
          <div class="form-group">
            <label for="inputTaskNum"><?= htmlspecialchars(__t('editor.task_num_label')) ?></label>
            <input type="number" id="inputTaskNum" min="1" value="1">
          </div>
          <div class="form-group">
            <label for="inputQuestionNum"><?= htmlspecialchars(__t('editor.question_num_label')) ?></label>
            <input type="number" id="inputQuestionNum" min="1" value="1">
          </div>
          <div class="form-group">
            <label for="selectQuestionType"><?= htmlspecialchars(__t('editor.question_type_label')) ?></label>
            <select id="selectQuestionType" style="font-weight:700">
              <option value="single"><?= htmlspecialchars(__t('editor.type_single')) ?></option>
              <option value="multi"><?= htmlspecialchars(__t('editor.type_multi')) ?></option>
              <option value="open"><?= htmlspecialchars(__t('editor.question_type_open')) ?></option>
            </select>
          </div>
          <div class="form-group">
            <label><?= htmlspecialchars(__t('editor.correct_ans_label')) ?></label>
            <span class="q-correct-letter" id="lblCorrectLetter"><?= htmlspecialchars(__t('editor.variant_letter', ['letter' => 'A'])) ?></span>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:20px">
          <label for="inputQuestionText"><?= htmlspecialchars(__t('editor.q_text_label')) ?></label>
          <textarea id="inputQuestionText" class="q-textarea" rows="5" placeholder="<?= htmlspecialchars(__t('editor.q_text_placeholder')) ?>"></textarea>
        </div>

        <!-- Sekcja odpowiedzi dla pytania otwartego -->
        <div id="openAnswerSection" style="margin-bottom:20px;display:none;">
          <label for="inputOpenAnswer" style="font-weight:700;display:block;margin-bottom:6px">
            <?= htmlspecialchars(__t('editor.model_answer_label')) ?>
            <span style="font-weight:normal;color:var(--muted);font-size:0.85rem;margin-left:6px"><?= htmlspecialchars(__t('editor.model_ans_sub')) ?></span>
          </label>
          <textarea id="inputOpenAnswer" class="q-textarea" rows="15" placeholder="<?= htmlspecialchars(__t('editor.model_answer_placeholder')) ?>" style="min-height:220px;resize:vertical;"></textarea>
          <div style="font-size:0.8rem;color:var(--muted);margin-top:4px">
            <?= htmlspecialchars(__t('editor.open_answer_help')) ?>
          </div>
        </div>

        <!-- Sekcja odpowiedzi -->
        <div class="answers-section">
          <div class="answers-header">
            <div>
              <h3 class="answers-title"><?= htmlspecialchars(__t('editor.answers_heading')) ?></h3>
              <span style="font-size:0.82rem;color:var(--muted)" id="lblAnswersHelp"><?= htmlspecialchars(__t('editor.answers_help_single')) ?></span>
            </div>
            <div style="display:flex;gap:6px">
              <button type="button" class="btn btn-sm btn-ghost" id="btnAddOption">+ <?= htmlspecialchars(__t('editor.add_answer_btn')) ?></button>
              <button type="button" class="btn btn-sm btn-ghost" id="btnShuffleOptions" title="<?= htmlspecialchars(__t('editor.btn_shuffle_title')) ?>"><?= htmlspecialchars(__t('editor.btn_shuffle_options')) ?></button>
            </div>
          </div>

          <div id="moodleScoringInfo" class="notice notice-info" style="margin-bottom:12px;font-size:0.82rem" hidden></div>

          <div class="answers-list" id="answersList">
            <!-- Renderowane dynamicznie -->
          </div>
        </div>

        <!-- Symulacja quizu na żywo -->
        <div class="preview-box">
          <div class="preview-kicker"><?= htmlspecialchars(__t('editor.live_preview')) ?></div>
          <div class="preview-question" id="previewQText"><?= htmlspecialchars(__t('editor.preview_placeholder')) ?></div>
          <div class="preview-options" id="previewOptionsList"></div>
        </div>
      </div>

      <!-- KARTA 2: KOD JSON -->
      <div id="viewJson" hidden>
        <div class="json-editor-wrap">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <span style="font-size:0.85rem;color:var(--muted)"><?= htmlspecialchars(__t('editor.json_help')) ?></span>
            <div style="display:flex;gap:6px">
              <button type="button" class="btn btn-sm btn-ghost" id="btnFormatJson"><?= htmlspecialchars(__t('editor.format_json')) ?></button>
              <button type="button" class="btn btn-sm btn-dark" id="btnApplyJson"><?= htmlspecialchars(__t('editor.btn_apply_json')) ?></button>
            </div>
          </div>
          <textarea id="jsonEditorArea" class="json-textarea" spellcheck="false"></textarea>
          <div id="jsonErrorBox" class="notice notice-danger" hidden></div>
        </div>
      </div>
    </section>
  </div>
</main>

<!-- Modal: Nowy plik pytań -->
<div id="modalNewFile" class="modal-overlay" hidden>
  <div class="modal-card">
    <h3 class="modal-title"><?= htmlspecialchars(__t('editor.modal_new_file_header')) ?></h3>
    <div class="form-group" style="margin-bottom:14px">
      <label for="newFileName"><?= htmlspecialchars(__t('editor.new_file_name_label')) ?></label>
      <input type="text" id="newFileName" value="LAB13_90_30_pytania_proste.json" placeholder="<?= htmlspecialchars(__t('editor.new_file_placeholder')) ?>">
      <span style="font-size:0.78rem;color:var(--muted)"><?= htmlspecialchars(__t('editor.new_file_hint')) ?></span>
    </div>

    <div class="form-group" style="margin-bottom:14px">
      <label for="newFileTemplate"><?= htmlspecialchars(__t('editor.template_label')) ?></label>
      <select id="newFileTemplate">
        <option value="empty_single"><?= htmlspecialchars(__t('editor.tmpl_empty_single')) ?></option>
        <option value="empty_multi"><?= htmlspecialchars(__t('editor.tmpl_empty_multi')) ?></option>
        <option value="empty_open"><?= htmlspecialchars(__t('editor.tmpl_empty_open')) ?></option>
        <option value="copy_current"><?= htmlspecialchars(__t('editor.tmpl_copy_current')) ?></option>
      </select>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="btnCancelNewFile"><?= htmlspecialchars(__t('common.cancel')) ?></button>
      <button type="button" class="btn btn-dark" id="btnConfirmNewFile"><?= htmlspecialchars(__t('editor.btn_create_save')) ?></button>
    </div>
  </div>
</div>

<!-- Modal: Zapisz jako nowy plik -->
<div id="modalSaveAs" class="modal-overlay" hidden>
  <div class="modal-card" style="max-width:540px">
    <h3 class="modal-title"><?= htmlspecialchars(__t('editor.modal_save_as_header')) ?></h3>
    <p style="font-size:0.85rem;color:var(--muted);margin-bottom:14px">
      <?= __t('editor.save_as_description_html') ?> (<strong id="saveAsQuestionCount">0</strong>)
    </p>

    <div class="form-group" style="margin-bottom:12px">
      <label for="saveAsFileName"><?= htmlspecialchars(__t('editor.save_as_name_label')) ?></label>
      <input type="text" id="saveAsFileName" placeholder="<?= htmlspecialchars(__t('editor.new_file_placeholder')) ?>" style="font-weight:700">
      <span style="font-size:0.75rem;color:var(--muted)"><?= htmlspecialchars(__t('editor.save_as_ext_hint')) ?></span>
    </div>

    <div class="form-group" style="margin-bottom:12px">
      <label for="saveAsFormat"><?= htmlspecialchars(__t('editor.save_as_format_label')) ?></label>
      <select id="saveAsFormat">
        <option value="json"><?= htmlspecialchars(__t('editor.format_json_desc')) ?></option>
        <option value="txt"><?= htmlspecialchars(__t('editor.format_txt_desc')) ?></option>
      </select>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:10px;margin-bottom:12px">
      <div class="form-group">
        <label for="saveAsMetaShort"><?= htmlspecialchars(__t('editor.meta_short_label')) ?></label>
        <input type="text" id="saveAsMetaShort" placeholder="<?= htmlspecialchars(__t('editor.meta_short_placeholder')) ?>">
      </div>
      <div class="form-group">
        <label for="saveAsMetaVersion"><?= htmlspecialchars(__t('common.version_label')) ?></label>
        <input type="text" id="saveAsMetaVersion" value="1.0.0">
      </div>
      <div class="form-group">
        <label for="saveAsMetaLevel"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?>:</label>
        <select id="saveAsMetaLevel">
          <option value="3.0">3.0</option>
          <option value="4.0">4.0</option>
          <option value="5.0">5.0</option>
          <option value="0.0">0.0</option>
        </select>
      </div>
      <div class="form-group">
        <label for="saveAsMetaSource"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>:</label>
        <select id="saveAsMetaSource">
          <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
          <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
        </select>
      </div>
    </div>

    <div class="form-group" style="margin-bottom:16px">
      <label for="saveAsMetaFull"><?= htmlspecialchars(__t('editor.meta_full_label')) ?></label>
      <input type="text" id="saveAsMetaFull" placeholder="<?= htmlspecialchars(__t('editor.meta_full_placeholder')) ?>">
    </div>

    <div style="margin-bottom:16px">
      <label style="display:flex;align-items:center;gap:8px;font-size:0.85rem;cursor:pointer">
        <input type="checkbox" id="saveAsSwitchFile" checked style="width:16px;height:16px">
        <span><?= htmlspecialchars(__t('editor.switch_after_save')) ?></span>
      </label>
    </div>

    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="btnCancelSaveAs"><?= htmlspecialchars(__t('common.cancel')) ?></button>
      <button type="button" class="btn btn-primary" id="btnConfirmSaveAs"><?= htmlspecialchars(__t('editor.save_as_btn')) ?></button>
    </div>
  </div>
</div>

<!-- Modal: Walidacja pytań -->
<div id="modalValidation" class="modal-overlay" hidden>
  <div class="modal-card" style="max-width:680px">
    <h3 class="modal-title"><?= htmlspecialchars(__t('editor.modal_val_header')) ?></h3>
    <div id="validationResults" style="max-height:400px;overflow-y:auto;font-size:0.9rem"></div>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="btnCloseValidation"><?= htmlspecialchars(__t('common.close')) ?></button>
    </div>
  </div>
</div>

<footer class="footer">
  <div class="wrap">
    (c) <a href="https://github.com/IgorBrzezek" target="_blank" rel="noopener noreferrer">Igor Brzeżek</a> - <a href="https://netstudio.net.pl/" target="_blank" rel="noopener noreferrer">NETStudio Sp. z o.o.</a> | <?= htmlspecialchars(__t('editor.brand_title')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?>
  </div>
</footer>

<script>
(() => {
  'use strict';

  const $ = (sel) => document.querySelector(sel);
  const $$ = (sel) => Array.from(document.querySelectorAll(sel));

  const state = {
    files: [],
    currentFileName: '',
    fileFormatFilter: 'all', // 'all', 'json', 'txt'
    fileSearchQuery: '',
    fileSourceFilter: 'all',
    meta: {
      nazwa_skrocona: '',
      nazwa_pelna: '',
      wersja: '1.0.0',
      data: new Date().toISOString().slice(0, 10),
      level: '3.0',
      source: 'exercises',
      language: 'PL'
    },
    questions: [],
    currentIndex: 0,
    isDirty: false,
    searchQuery: '',
    activeTab: 'visual'
  };

  const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
  window.state = state;

  function normalizeSourceValue(raw, fallback = 'exercises') {
    if (raw === null || raw === undefined || raw === '') return fallback;
    const s = String(raw).trim().toLowerCase();
    if (['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'].includes(s)) return 'lectures';
    if (['e', 'exercise', 'exercises', 'zadanie', 'zadania'].includes(s)) return 'exercises';
    return fallback;
  }

  const SUPPORTED_QUESTION_LANGUAGES = <?= json_encode(array_merge(array_keys(I18nManager::$supportedLanguages), ['MULTI']), JSON_UNESCAPED_SLASHES) ?>;

  function normalizeQuestionLanguage(raw, fileName = '') {
    if (raw !== null && raw !== undefined && String(raw).trim() !== '') {
      const s = String(raw).trim().toLowerCase();
      const upper = s.toUpperCase();
      if (SUPPORTED_QUESTION_LANGUAGES.includes(upper)) return upper;
      const aliases = {
        pl: 'PL', pol: 'PL', polski: 'PL', polish: 'PL',
        en: 'EN', eng: 'EN', english: 'EN', angielski: 'EN',
        sk: 'SK', slk: 'SK', slo: 'SK', slovak: 'SK', slowacki: 'SK', 'słowacki': 'SK', 'slovenčina': 'SK',
        cs: 'CS', cz: 'CS', ces: 'CS', cze: 'CS', czech: 'CS', czeski: 'CS', 'čeština': 'CS',
        de: 'DE', deu: 'DE', ger: 'DE', german: 'DE', niemiecki: 'DE', deutsch: 'DE',
        fr: 'FR', fra: 'FR', fre: 'FR', french: 'FR', francuski: 'FR', 'français': 'FR',
        ua: 'UA', uk: 'UA', ukr: 'UA', ukrainian: 'UA', 'ukraiński': 'UA', ukrainski: 'UA', 'українська': 'UA',
        ru: 'RU', rus: 'RU', russian: 'RU', rosyjski: 'RU', 'русский': 'RU',
        multi: 'MULTI', multilingual: 'MULTI', 'wielojęzyczny': 'MULTI', wielojezyczny: 'MULTI'
      };
      if (aliases[s]) return aliases[s];
      return 'MULTI';
    }
    const fm = String(fileName || '').match(/_(EN|PL|SK|CS|DE|FR|UA|RU|MULTI)(?:[._-]|$)/i);
    return fm ? fm[1].toUpperCase() : 'PL';
  }

  // Language shown in file lists, taken directly from the JSON "language" field.
  // Missing field or malformed value renders as Unknown.
  function questionFileLanguageLabel(file) {
    const raw = (file && (file.language || file.lang)) ? String(file.language || file.lang).trim().toUpperCase() : '';
    return /^[A-Z]{2,5}$/.test(raw) ? raw : 'Unknown';
  }

  function formatSourceBadgeText(raw) {
    return normalizeSourceValue(raw, 'exercises') === 'lectures'
      ? I18n.t('configurator.source_lectures', null, 'L - LECTURES')
      : I18n.t('configurator.source_exercises', null, 'E - EXERCISES');
  }

  function formatSourceShortCode(raw) {
    return normalizeSourceValue(raw, 'exercises') === 'lectures' ? 'L' : 'E';
  }

  function safeEndpoint(ep) {
    if (!ep) return ep;
    if (/^https?:\/\//i.test(ep)) return ep;
    const base = window.location.origin + window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/') + 1);
    if (ep.startsWith('/')) {
      return window.location.origin + ep;
    }
    return base + ep;
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  async function loadActiveConfigBadge() {
    const endpoints = [
      'save_config.php?action=active_config',
      '/panel/save_config.php?action=active_config',
      '/api/active_config',
      'api/active_config',
      'save_config.php?action=list_configs',
      '../save_summary.php?action=active_config'
    ];
    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`), {
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && (data.activeConfig || data.filename)) {
          const act = data.activeConfig || data.filename;
          const top = $('#lblActiveConfigTop');
          if (top) top.textContent = act;
          break;
        }
      } catch (e) {}
    }
  }

  async function init() {
    bindEvents();
    loadActiveConfigBadge();

    // Sprawdź czy mamy wstrzyknięte dane plików z PHP
    if (window.__INITIAL_FILES__ && Array.isArray(window.__INITIAL_FILES__.files) && window.__INITIAL_FILES__.files.length) {
      state.files = [...window.__INITIAL_FILES__.files];
    }

    // Sprawdź czy w URL przekazano import z sesji (?import=session) lub plik ?file=...
    const urlParams = new URLSearchParams(window.location.search);
    const paramImport = urlParams.get('import');
    if (paramImport === 'session') {
      const stored = sessionStorage.getItem('editor_import_data');
      const storedName = sessionStorage.getItem('editor_import_filename') || 'konwertowane_pytania.json';
      if (stored) {
        try {
          const parsed = JSON.parse(stored);
          parseLoadedContent(parsed, storedName);
          state.currentFileName = storedName;
          if ($('#fileInfoBadge')) $('#fileInfoBadge').textContent = `questions/${storedName} (${I18n.t('editor.imported_badge')})`;
          markDirty();
          renderAll();
          showNotice(I18n.t('editor.imported_notice', { count: state.questions.length }), 'success');
          return;
        } catch (e) {}
      }
    }

    const sel = $('#fileSelector');
    const paramFile = urlParams.get('file');
    let targetFile = paramFile;
    if (!targetFile && sel && sel.value) {
      targetFile = sel.value;
    }
    if (!targetFile && window.__INITIAL_FILES__ && window.__INITIAL_FILES__.defaultSelectedFile) {
      targetFile = window.__INITIAL_FILES__.defaultSelectedFile;
    }
    if (!targetFile && state.files && state.files.length > 0) {
      targetFile = state.files[0].name;
    }

    if (targetFile) {
      await selectAndLoadFile(targetFile);
    } else {
      loadSampleInitial();
    }

    // Asynchroniczna synchronizacja w tle (bez nadpisywania wyrenderowanego selecta)
    loadAvailableFiles(false);
  }

  function bindEvents() {
    // Filtrowanie formatu (Wszystkie / JSON / TXT)
    $$('.btn-file-filter').forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        e.stopPropagation();
        $$('.btn-file-filter').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        state.fileFormatFilter = btn.dataset.format || 'all';
        await applyFileFilters(true);
      });
    });

    // Filtrowanie tekstowe po nazwach i ich fragmentach
    const filterInput = $('#fileFilterInput');
    const clearBtn = $('#btnClearFileFilter');
    if (filterInput) {
      filterInput.addEventListener('input', async (e) => {
        const val = e.target.value.trim();
        state.fileSearchQuery = val.toLowerCase();
        if (clearBtn) clearBtn.hidden = (val === '');
        await applyFileFilters(false);
      });

      filterInput.addEventListener('keydown', async (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          const sel = $('#fileSelector');
          if (sel && sel.value && sel.value !== state.currentFileName) {
            await selectAndLoadFile(sel.value);
          }
        }
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', async () => {
        if (filterInput) {
          filterInput.value = '';
          filterInput.focus();
        }
        state.fileSearchQuery = '';
        clearBtn.hidden = true;
        await applyFileFilters(false);
      });
    }

    const sourceFilterSel = $('#fileSourceFilter');
    if (sourceFilterSel) {
      sourceFilterSel.addEventListener('change', async (e) => {
        state.fileSourceFilter = e.target.value || 'all';
        await applyFileFilters(true);
      });
    }

    // Zmiana pliku z rozwijanej listy - natychmiastowe ładowanie pytań
    const handleFileSelectionChange = async (e) => {
      const fname = e.target.value;
      if (!fname || fname === state.currentFileName) return;
      if (state.isDirty) {
        if (!confirm(I18n.t('editor.confirm_unsaved_switch'))) {
          $('#fileSelector').value = state.currentFileName;
          return;
        }
      }
      await selectAndLoadFile(fname);
    };
    $('#fileSelector').addEventListener('change', handleFileSelectionChange);
    $('#fileSelector').addEventListener('input', handleFileSelectionChange);

    // Zdarzenia pól metadanych pliku
    ['fileMetaShort', 'fileMetaFull', 'fileMetaVersion', 'fileMetaDate', 'fileMetaLevel', 'fileMetaSource', 'fileMetaLanguage'].forEach((id) => {
      const el = $(`#${id}`);
      if (el) {
        const evtName = (el.tagName === 'SELECT') ? 'change' : 'input';
        el.addEventListener(evtName, () => {
          if ($('#fileMetaShort')) state.meta.short_name = state.meta.nazwa_skrocona = $('#fileMetaShort').value.trim();
          if ($('#fileMetaFull')) state.meta.full_name = state.meta.nazwa_pelna = $('#fileMetaFull').value.trim();
          if ($('#fileMetaVersion')) state.meta.version = state.meta.wersja = $('#fileMetaVersion').value.trim();
          if ($('#fileMetaDate')) state.meta.date = state.meta.data = $('#fileMetaDate').value.trim();
          if ($('#fileMetaLevel')) state.meta.level = $('#fileMetaLevel').value;
          if ($('#fileMetaSource')) state.meta.source = normalizeSourceValue($('#fileMetaSource').value, 'exercises');
          if ($('#fileMetaLanguage')) state.meta.language = normalizeQuestionLanguage($('#fileMetaLanguage').value, state.currentFileName);
          markDirty();
          syncJsonArea();
          renderSidebarInfo();
        });
      }
    });

    // Zapis pliku
    $('#btnSaveServer').addEventListener('click', saveCurrentFileToServer);
    if ($('#btnSaveAs')) {
      $('#btnSaveAs').addEventListener('click', openSaveAsModal);
    }
    if ($('#btnCancelSaveAs')) {
      $('#btnCancelSaveAs').addEventListener('click', () => { $('#modalSaveAs').hidden = true; });
    }
    if ($('#btnConfirmSaveAs')) {
      $('#btnConfirmSaveAs').addEventListener('click', onConfirmSaveAs);
    }
    if ($('#saveAsFormat')) {
      $('#saveAsFormat').addEventListener('change', onSaveAsFormatChange);
    }

    window.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        saveCurrentFileToServer();
      }
    });

    // Przyciski paska plików
    $('#btnReloadFile').addEventListener('click', () => {
      if (state.isDirty && !confirm(I18n.t('editor.confirm_reload'))) return;
      if (state.currentFileName) selectAndLoadFile(state.currentFileName);
    });

    $('#btnDownloadJson').addEventListener('click', downloadCurrentJson);
    $('#fileUploadInput').addEventListener('change', onUploadFromDisk);
    $('#btnValidateAll').addEventListener('click', runValidation);

    // Modal nowego pliku
    $('#btnNewFile').addEventListener('click', () => { $('#modalNewFile').hidden = false; });
    $('#btnCancelNewFile').addEventListener('click', () => { $('#modalNewFile').hidden = true; });
    $('#btnConfirmNewFile').addEventListener('click', onCreateNewFile);

    // Modal walidacji
    $('#btnCloseValidation').addEventListener('click', () => { $('#modalValidation').hidden = true; });

    // Wyszukiwarka w sidebarze
    $('#questionSearch').addEventListener('input', (e) => {
      state.searchQuery = e.target.value.trim().toLowerCase();
      renderQuestionList();
    });

    // Edycja kodu JSON na żywo w textarea
    if ($('#jsonEditorArea')) {
      $('#jsonEditorArea').addEventListener('input', () => {
        markDirty();
        try {
          JSON.parse($('#jsonEditorArea').value);
          if ($('#jsonErrorBox')) $('#jsonErrorBox').hidden = true;
        } catch (err) {
          if ($('#jsonErrorBox')) {
            $('#jsonErrorBox').hidden = false;
            $('#jsonErrorBox').textContent = I18n.t('editor.json_syntax_error', { error: err.message });
          }
        }
      });
    }

    // Akcje na pytaniach (Single, Multi, Open)
    if ($('#btnAddQuestionSingle')) {
      $('#btnAddQuestionSingle').addEventListener('click', () => addNewQuestion('single'));
    }
    if ($('#btnAddQuestionMulti')) {
      $('#btnAddQuestionMulti').addEventListener('click', () => addNewQuestion('multi'));
    }
    if ($('#btnAddQuestionOpen')) {
      $('#btnAddQuestionOpen').addEventListener('click', () => addNewQuestion('open'));
    }
    if ($('#btnAddQuestion')) {
      $('#btnAddQuestion').addEventListener('click', () => addNewQuestion());
    }

    // Zmiana typu pytania w formularzu
    if ($('#selectQuestionType')) {
      $('#selectQuestionType').addEventListener('change', (e) => {
        const q = getCurrentQuestion();
        if (!q) return;
        const newType = e.target.value;
        if (newType === 'open') {
          q.typ = 'open';
          q.type = 'open';
          if (q.odpowiedz === undefined) {
            q.odpowiedz = I18n.t('editor.sample_open_answer');
          }
        } else if (newType === 'multi') {
          q.typ = 'multi';
          q.type = 'multi';
          if (!Array.isArray(q.odpowiedzi) || q.odpowiedzi.length < 2) {
            q.odpowiedzi = [I18n.t('editor.sample_choice_a_correct'), I18n.t('editor.sample_choice_b_correct'), I18n.t('editor.sample_choice_c'), I18n.t('editor.sample_choice_d')];
          }
          if (!Array.isArray(q.poprawne_odpowiedzi)) {
            const base = (typeof q.poprawna_odpowiedz === 'number') ? [q.poprawna_odpowiedz] : [0];
            q.poprawne_odpowiedzi = base;
          }
          q.poprawna_odpowiedz = q.poprawne_odpowiedzi;
        } else {
          q.typ = 'single';
          q.type = 'single';
          if (!Array.isArray(q.odpowiedzi) || q.odpowiedzi.length < 2) {
            q.odpowiedzi = [I18n.t('editor.sample_choice_a_correct'), I18n.t('editor.sample_choice_b'), I18n.t('editor.sample_choice_c'), I18n.t('editor.sample_choice_d')];
          }
          q.poprawna_odpowiedz = (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 0) ? q.poprawne_odpowiedzi[0] : (typeof q.poprawna_odpowiedz === 'number' ? q.poprawna_odpowiedz : 0);
          delete q.poprawne_odpowiedzi;
        }
        markDirty();
        renderCurrentQuestionForm();
        renderLivePreview();
        renderQuestionList();
      });
    }

    $('#btnDuplicateCurrent').addEventListener('click', duplicateCurrentQuestion);
    $('#btnDeleteCurrent').addEventListener('click', deleteCurrentQuestion);
    $('#btnRenumber').addEventListener('click', renumberQuestions);
    $('#btnMoveUp').addEventListener('click', () => moveQuestion(-1));
    $('#btnMoveDown').addEventListener('click', () => moveQuestion(1));

    // Formularz pytania
    $('#inputQuestionText').addEventListener('input', (e) => {
      const q = getCurrentQuestion();
      if (!q) return;
      q.pytanie = e.target.value;
      markDirty();
      updateSidebarActiveItem();
      renderLivePreview();
    });

    const inputOpenAnswer = $('#inputOpenAnswer');
    if (inputOpenAnswer) {
      inputOpenAnswer.addEventListener('input', (e) => {
        const q = getCurrentQuestion();
        if (!q) return;
        q.odpowiedz = e.target.value;
        markDirty();
        renderLivePreview();
        renderQuestionList();
      });
    }

    $('#inputTaskNum').addEventListener('input', (e) => {
      const q = getCurrentQuestion();
      if (!q) return;
      q.numer_zadania = parseInt(e.target.value, 10) || 1;
      markDirty();
    });

    $('#inputQuestionNum').addEventListener('input', (e) => {
      const q = getCurrentQuestion();
      if (!q) return;
      q.numer_pytania = parseInt(e.target.value, 10) || (state.currentIndex + 1);
      markDirty();
      updateSidebarActiveItem();
    });

    $('#btnAddOption').addEventListener('click', addAnswerOption);
    $('#btnShuffleOptions').addEventListener('click', shuffleOptions);

    // Zakładki formularz / json
    $('#tabVisual').addEventListener('click', () => switchTab('visual'));
    $('#tabJson').addEventListener('click', () => switchTab('json'));

    $('#btnFormatJson').addEventListener('click', formatJsonArea);
    $('#btnApplyJson').addEventListener('click', applyJsonToState);

    // Ostrzeżenie przed opuszczeniem
    window.addEventListener('beforeunload', (e) => {
      if (state.isDirty) {
        e.preventDefault();
        e.returnValue = I18n.t('editor.unsaved_changes_warning');
      }
    });
  }

  async function applyFileFilters(autoLoad = false) {
    const sel = $('#fileSelector');
    if (!sel) return;

    const query = (state.fileSearchQuery || '').trim().toLowerCase();
    const format = state.fileFormatFilter || 'all';
    const srcFilter = state.fileSourceFilter || 'all';

    const all = (Array.isArray(state.files) && state.files.length) ? state.files : ((window.__INITIAL_FILES__ && window.__INITIAL_FILES__.files) || []);
    const activeFilesList = (window.__INITIAL_FILES__ && window.__INITIAL_FILES__.activeQuizFiles) || [];
    const activeFilesMap = new Map();
    activeFilesList.forEach(f => activeFilesMap.set(f.name, f));

    // Zliczanie formatów
    let totalJson = 0;
    let totalTxt = 0;
    all.forEach(f => {
      const isJ = f.format === 'json' || f.name.toLowerCase().endsWith('.json');
      const isT = f.format === 'txt' || f.name.toLowerCase().endsWith('.txt');
      if (isJ) totalJson++;
      else if (isT) totalTxt++;
    });
    if ($('#cntAllFiles')) $('#cntAllFiles').textContent = all.length;
    if ($('#cntJsonFiles')) $('#cntJsonFiles').textContent = totalJson;
    if ($('#cntTxtFiles')) $('#cntTxtFiles').textContent = totalTxt;

    // Filtrowanie listy plików
    const matched = all.filter(f => {
      // Filtr formatu
      if (format === 'json') {
        const isJson = f.format === 'json' || f.name.toLowerCase().endsWith('.json');
        if (!isJson) return false;
      } else if (format === 'txt') {
        const isTxt = f.format === 'txt' || f.name.toLowerCase().endsWith('.txt');
        if (!isTxt) return false;
      }

      if (srcFilter !== 'all' && normalizeSourceValue(f.source, 'exercises') !== srcFilter) {
        return false;
      }

      // Filtr wyszukiwania tekstowego po nazwach i ich fragmentach
      if (query !== '') {
        const n = (f.name || '').toLowerCase();
        const np = (f.nazwa_pelna || '').toLowerCase();
        const ns = (f.nazwa_skrocona || '').toLowerCase();
        const lbl = (f.label || '').toLowerCase();
        if (!n.includes(query) && !np.includes(query) && !ns.includes(query) && !lbl.includes(query)) {
          return false;
        }
      }

      return true;
    });

    // Aktualizacja wskaźnika dopasowań
    const matchCountEl = $('#fileFilterMatchCount');
    if (matchCountEl) {
      if (query !== '' || format !== 'all' || srcFilter !== 'all') {
        matchCountEl.textContent = `(${matched.length}/${all.length})`;
        matchCountEl.style.color = matched.length ? 'var(--brand)' : 'var(--danger)';
      } else {
        matchCountEl.textContent = `(${all.length})`;
        matchCountEl.style.color = 'var(--muted)';
      }
    }

    const currentVal = state.currentFileName || sel.value;
    sel.innerHTML = '';

    if (!matched.length) {
      const opt = document.createElement('option');
      opt.value = '';
      opt.disabled = true;
      opt.selected = true;
      opt.textContent = I18n.t('editor.no_files_matching', { format: format.toUpperCase(), query: query });
      sel.appendChild(opt);
      return;
    }

    // Podział na pliki aktywnego quizu i pozostałe
    const matchedActive = matched.filter(f => activeFilesMap.has(f.name));
    const matchedOther = matched.filter(f => !activeFilesMap.has(f.name));

    if (matchedActive.length) {
      const optGroupActive = document.createElement('optgroup');
      const confName = (window.__INITIAL_FILES__ && window.__INITIAL_FILES__.activeConfig) || 'quizz.conf';
      optGroupActive.label = '⭐ ' + I18n.t('editor.files_in_active_config', { config: confName, count: matchedActive.length });
      matchedActive.forEach(f => {
        const opt = document.createElement('option');
        opt.value = f.name;
        const verText = f.wersja ? `v${f.wersja}` : 'v1.0.0';
        const srcText = formatSourceShortCode(f.source);
        const langText = questionFileLanguageLabel(f);
        const label = f.nazwa_pelna && f.nazwa_pelna !== f.name ? `${f.nazwa_pelna} (${f.name})` : f.name;
        const actF = activeFilesMap.get(f.name);
        const draw = f.draw_count ? ' — ' + I18n.t('editor.draws_count', { count: f.draw_count }) : (actF && actF.draw_count ? ' — ' + I18n.t('editor.draws_count', { count: actF.draw_count }) : '');
        opt.textContent = `${label} [${langText} | ${srcText} | ${f.count || '?'} ${I18n.t('editor.questions_unit')} | ${verText}]${draw}`;
        if (f.name === currentVal) opt.selected = true;
        optGroupActive.appendChild(opt);
      });
      sel.appendChild(optGroupActive);
    }

    if (matchedOther.length) {
      const optGroupOther = document.createElement('optgroup');
      optGroupOther.label = matchedActive.length ? '📁 ' + I18n.t('editor.other_files_in_questions', { count: matchedOther.length }) : '📁 ' + I18n.t('editor.files_in_questions', { count: matchedOther.length });
      matchedOther.forEach(f => {
        const opt = document.createElement('option');
        opt.value = f.name;
        const verText = f.wersja ? `v${f.wersja}` : 'v1.0.0';
        const srcText = formatSourceShortCode(f.source);
        const langText = questionFileLanguageLabel(f);
        const label = f.nazwa_pelna && f.nazwa_pelna !== f.name ? `${f.nazwa_pelna} (${f.name})` : f.name;
        opt.textContent = `${label} [${langText} | ${srcText} | ${f.count || '?'} ${I18n.t('editor.questions_unit')} | ${verText}]`;
        if (f.name === currentVal) opt.selected = true;
        optGroupOther.appendChild(opt);
      });
      sel.appendChild(optGroupOther);
    }

    // Utrzymanie zaznaczenia lub natychmiastowe automatyczne załadowanie
    const currentMatches = matched.some(f => f.name === currentVal);
    if (currentMatches) {
      sel.value = currentVal;
    } else if (matched.length > 0) {
      const targetFile = matched[0].name;
      sel.value = targetFile;
      if (autoLoad) {
        await selectAndLoadFile(targetFile);
      }
    }
  }

  async function loadAvailableFiles(rebuildSelect = true) {
    const endpoints = [
      'save_config.php?action=list_files',
      '../save_config.php?action=list_files',
      'save_summary.php?action=list_files',
      '../save_summary.php?action=list_files',
      'api/files',
      '/api/files'
    ];

    let fileList = [];
    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`), {
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && (data.jsonFiles || data.json_files || data.txtFiles || data.txt_files || data.files)) {
          const jsons = data.jsonFiles || data.json_files || (data.files ? data.files.filter(f => f.format === 'json') : []);
          const txts = data.txtFiles || data.txt_files || (data.files ? data.files.filter(f => f.format === 'txt') : []);
          fileList = [...jsons, ...txts];
          if (fileList.length) break;
        } else if (Array.isArray(data) && data.length) {
          fileList = data;
          break;
        }
      } catch (err) {}
    }

    if (fileList.length) {
      state.files = fileList.sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
    } else if (!state.files.length && window.__INITIAL_FILES__ && window.__INITIAL_FILES__.files && window.__INITIAL_FILES__.files.length) {
      state.files = [...window.__INITIAL_FILES__.files];
    }

    if (rebuildSelect || state.fileSearchQuery || state.fileFormatFilter !== 'all') {
      applyFileFilters();
    } else {
      // Tylko zaktualizuj liczniki
      const all = state.files;
      let totalJson = 0;
      let totalTxt = 0;
      all.forEach(f => {
        const isJ = f.format === 'json' || f.name.toLowerCase().endsWith('.json');
        const isT = f.format === 'txt' || f.name.toLowerCase().endsWith('.txt');
        if (isJ) totalJson++;
        else if (isT) totalTxt++;
      });
      if ($('#cntAllFiles')) $('#cntAllFiles').textContent = all.length;
      if ($('#cntJsonFiles')) $('#cntJsonFiles').textContent = totalJson;
      if ($('#cntTxtFiles')) $('#cntTxtFiles').textContent = totalTxt;
      const matchCountEl = $('#fileFilterMatchCount');
      if (matchCountEl) matchCountEl.textContent = `(${all.length})`;
    }
  }

  async function selectAndLoadFile(fileName) {
    state.currentFileName = fileName;
    const sel = $('#fileSelector');
    if (sel && sel.value !== fileName) {
      sel.value = fileName;
    }
    if ($('#fileInfoBadge')) {
      $('#fileInfoBadge').textContent = `questions/${fileName}`;
    }

    showNotice(I18n.t('editor.loading_file', { file: fileName }), 'info');

    const cleanName = fileName.replace(/^questions\//, '');
    const endpoints = [
      `save_config.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      `../save_config.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      `save_summary.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      `../save_summary.php?action=get_question_file&file=${encodeURIComponent(cleanName)}`,
      `api/get_question_file?file=${encodeURIComponent(cleanName)}`,
      `/api/get_question_file?file=${encodeURIComponent(cleanName)}`,
      `questions/${cleanName}`,
      `../questions/${cleanName}`
    ];

    let content = null;
    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(`${ep}${ep.includes('?') ? '&' : '?'}t=${Date.now()}`), {
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) continue;
        if (cleanName.endsWith('.json')) {
          content = await res.json();
        } else {
          content = await res.text();
        }
        if (content) break;
      } catch (e) {}
    }

    if (!content) {
      showNotice(I18n.t('editor.file_fetch_error', { file: fileName }), 'danger');
      return;
    }

    parseLoadedContent(content, fileName);
    state.currentIndex = 0;
    setDirty(false);
    renderAll();
    showNotice(I18n.t('editor.file_loaded_success', { file: fileName, count: state.questions.length }), 'success');
  }

  function parseLoadedContent(content, fileName) {
    let rawQuestions = [];
    const cleanName = (fileName || '').replace(/^questions\//, '');
    const m = cleanName.match(/^([A-Za-z0-9]+)_/);
    const defaultShort = m ? m[1].toUpperCase() : 'MOD';

    if (content && typeof content === 'object' && !Array.isArray(content)) {
      rawQuestions = Array.isArray(content.questions) ? content.questions : (Array.isArray(content.pytania) ? content.pytania : []);
      const shortVal = content.short_name || content.shortName || content.nazwa_skrocona || defaultShort;
      const fullVal = content.full_name || content.fullName || content.nazwa_pelna || cleanName;
      const verVal = content.version || content.wersja || '1.0.0';
      const dateVal = content.date || content.data || new Date().toISOString().slice(0, 10);
      const catVal = content.category || content.kind || content.rodzaj || content.type || content.typ || '';
      const rawLvl = content.level !== undefined ? content.level : content.poziom;
      let lvlVal = '3.0';
      if (rawLvl !== undefined && rawLvl !== null && String(rawLvl).trim() !== '') {
        const numLvl = Number(String(rawLvl).trim().replace(',', '.'));
        if (Number.isFinite(numLvl) && numLvl >= 0) lvlVal = numLvl.toFixed(1);
      }
      const srcVal = normalizeSourceValue(content.source ?? content.zrodlo, 'exercises');
      const langVal = normalizeQuestionLanguage(content.language ?? content.lang ?? content.jezyk ?? content.jezyk_pytan, cleanName);
      state.meta = {
        short_name: shortVal,
        full_name: fullVal,
        version: verVal,
        date: dateVal,
        level: lvlVal,
        source: srcVal,
        language: langVal,
        category: catVal,
        type: catVal,
        nazwa_skrocona: shortVal,
        nazwa_pelna: fullVal,
        wersja: verVal,
        data: dateVal,
        rodzaj: catVal
      };
    } else if (Array.isArray(content)) {
      rawQuestions = content;
      state.meta = {
        short_name: defaultShort,
        full_name: cleanName,
        version: '1.0.0',
        date: new Date().toISOString().slice(0, 10),
        level: '3.0',
        source: 'exercises',
        language: normalizeQuestionLanguage(null, cleanName),
        nazwa_skrocona: defaultShort,
        nazwa_pelna: cleanName,
        wersja: '1.0.0',
        data: new Date().toISOString().slice(0, 10)
      };
    } else if (typeof content === 'string') {
      // Zaawansowany parser formatu TXT quizu (wspiera formaty z [zadanie], (pytanie), metadanymi # i wariantami poprawności)
      const allLines = content.split(/\r?\n/);
      let parsedShort = defaultShort;
      let parsedFull = cleanName;
      let parsedVer = '1.0.0';
      let parsedDate = new Date().toISOString().slice(0, 10);
      let parsedLanguage = normalizeQuestionLanguage(null, cleanName);

      for (const l of allLines) {
        const tr = l.trim();
        if (!tr) continue;
        if (!tr.startsWith('#')) break;
        const b = tr.replace(/^#+\s*/, '');
        if (/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i.test(b)) {
          parsedShort = b.match(/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i.test(b)) {
          parsedFull = b.match(/^(?:nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:wersja|version)\s*[:=]\s*(.+)$/i.test(b)) {
          parsedVer = b.match(/^(?:wersja|version)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:data|date)\s*[:=]\s*(.+)$/i.test(b)) {
          parsedDate = b.match(/^(?:data|date)\s*[:=]\s*(.+)$/i)[1].trim();
        } else if (/^(?:language|lang|jezyk|język)\s*[:=]\s*(.+)$/i.test(b)) {
          parsedLanguage = normalizeQuestionLanguage(b.match(/^(?:language|lang|jezyk|język)\s*[:=]\s*(.+)$/i)[1].trim(), cleanName);
        }
      }

      const rawBlocks = content.trim().split(/\r?\n\s*\r?\n/).filter(Boolean);
      const blocks = rawBlocks.filter(b => {
        const nonCommentLines = b.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
        return nonCommentLines.length > 0;
      });

      rawQuestions = blocks.map((block, idx) => {
        const rawLines = block.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
        let taskNum = 1;
        let qNum = idx + 1;
        let qText = '';
        const answers = [];
        const correctIndices = [];

        let lineIdx = 0;
        // Sprawdź znacznik zadania w formacie [1] lub [zadanie 1]
        if (lineIdx < rawLines.length && /^\[(?:\s*zadanie\s*)?(\d+)\]$/i.test(rawLines[lineIdx])) {
          const mTask = rawLines[lineIdx].match(/^\[(?:\s*zadanie\s*)?(\d+)\]$/i);
          if (mTask) taskNum = parseInt(mTask[1], 10);
          lineIdx++;
        }

        // Treść pytania: może zaczynać się od (1), 1., 1) lub być zwykłym tekstem
        if (lineIdx < rawLines.length) {
          const line = rawLines[lineIdx];
          const mQ = line.match(/^\((\d+)\)\s*(.*)$/) || line.match(/^(\d+)[\.\)]\s*(.*)$/);
          if (mQ) {
            qNum = parseInt(mQ[1], 10);
            qText = mQ[2].trim() || I18n.t('editor.question_title_default', { number: qNum });
          } else {
            qText = line;
          }
          lineIdx++;
        }
        if (!qText) qText = I18n.t('editor.question_title_default', { number: idx + 1 });

        // Odpowiedzi
        let ansPos = 0;
        while (lineIdx < rawLines.length) {
          let ansLine = rawLines[lineIdx];
          let isCorrect = false;

          // Wykrywanie oznaczenia poprawności np. *, (*), [x], (+), [poprawna]
          if (/^[\*\+]\s*/.test(ansLine) || /^\(\*\)\s*/.test(ansLine) || /^\[(?:x|\+)\]\s*/i.test(ansLine)) {
            isCorrect = true;
            ansLine = ansLine.replace(/^[\*\+]\s*/, '').replace(/^\(\*\)\s*/, '').replace(/^\[(?:x|\+)\]\s*/i, '');
          }

          // Usunięcie ewentualnych liter A), B), a., itp.
          ansLine = ansLine.replace(/^[A-Ha-h][\.\)]\s*/, '').trim();

          if (ansLine !== '') {
            answers.push(ansLine);
            if (isCorrect) correctIndices.push(ansPos);
            ansPos++;
          }
          lineIdx++;
        }

        while (answers.length < 4) {
          answers.push('');
        }

        const isMulti = correctIndices.length > 1;
        const finalCorrect = correctIndices.length > 0 ? (isMulti ? correctIndices : correctIndices[0]) : 0;

        return {
          numer_zadania: taskNum,
          numer_pytania: qNum,
          typ: isMulti ? 'multi' : 'single',
          type: isMulti ? 'multi' : 'single',
          pytanie: qText,
          odpowiedzi: answers,
          poprawna_odpowiedz: finalCorrect,
          poprawne_odpowiedzi: isMulti ? correctIndices : undefined
        };
      });
      state.meta = {
        nazwa_skrocona: parsedShort,
        nazwa_pelna: parsedFull,
        wersja: parsedVer,
        data: parsedDate,
        language: parsedLanguage
      };
    } else {
      rawQuestions = [];
      state.meta = {
        nazwa_skrocona: defaultShort,
        nazwa_pelna: cleanName,
        wersja: '1.0.0',
        data: new Date().toISOString().slice(0, 10),
        language: normalizeQuestionLanguage(null, cleanName)
      };
    }

    const isFileOpen = (content && (content.category === 'open' || content.rodzaj === 'open' || content.typ === 'open' || content.type === 'open'));
    state.questions = rawQuestions.map((item, idx) => {
      const taskNum = item.task_number || item.taskNumber || item.numer_zadania || 1;
      const qNum = item.question_number || item.questionNumber || item.numer_pytania || (idx + 1);
      const qText = item.question || item.pytanie || '';
      const isOpen = item.type === 'open' || item.typ === 'open' || (item.answer != null && !Array.isArray(item.answers) && !Array.isArray(item.odpowiedzi) && !Array.isArray(item.options)) || (item.odpowiedz != null && !Array.isArray(item.answers) && !Array.isArray(item.odpowiedzi) && !Array.isArray(item.options)) || (isFileOpen && !item.answers && !item.odpowiedzi && !item.options);

      if (isOpen) {
        const modelAns = (typeof item.answer === 'string' ? item.answer : (typeof item.odpowiedz === 'string' ? item.odpowiedz : ''));
        return {
          task_number: taskNum,
          numer_zadania: taskNum,
          question_number: qNum,
          numer_pytania: qNum,
          type: 'open',
          typ: 'open',
          question: qText,
          pytanie: qText,
          answer: modelAns,
          odpowiedz: modelAns
        };
      }

      const isMulti = item.type === 'multi' || item.typ === 'multi' || Array.isArray(item.correct_answers) || Array.isArray(item.correctAnswers) || Array.isArray(item.poprawne_odpowiedzi) || (Array.isArray(item.correct_answer) && item.correct_answer.length > 1) || (Array.isArray(item.poprawna_odpowiedz) && item.poprawna_odpowiedz.length > 1);
      const rawCorr = Array.isArray(item.correct_answers) ? item.correct_answers : (Array.isArray(item.correctAnswers) ? item.correctAnswers : (Array.isArray(item.poprawne_odpowiedzi) ? item.poprawne_odpowiedzi : (Array.isArray(item.correct_answer) ? item.correct_answer : (Array.isArray(item.poprawna_odpowiedz) ? item.poprawna_odpowiedz : null))));
      const correctAnswers = isMulti ?
        (rawCorr ? rawCorr.map(Number) : [0]) :
        [(item.correct_answer != null && !Array.isArray(item.correct_answer)) ? parseInt(item.correct_answer, 10) : ((item.poprawna_odpowiedz != null && !Array.isArray(item.poprawna_odpowiedz)) ? parseInt(item.poprawna_odpowiedz, 10) : 0)];

      const options = Array.isArray(item.answers) ? [...item.answers] : (Array.isArray(item.odpowiedzi) ? [...item.odpowiedzi] : (Array.isArray(item.options) ? [...item.options] : ['', '', '', '']));

      return {
        task_number: taskNum,
        numer_zadania: taskNum,
        question_number: qNum,
        numer_pytania: qNum,
        type: isMulti ? 'multi' : 'single',
        typ: isMulti ? 'multi' : 'single',
        question: qText,
        pytanie: qText,
        answers: options,
        odpowiedzi: options,
        correct_answer: isMulti ? correctAnswers : correctAnswers[0],
        poprawna_odpowiedz: isMulti ? correctAnswers : correctAnswers[0],
        correct_answers: isMulti ? correctAnswers : undefined,
        poprawne_odpowiedzi: isMulti ? correctAnswers : undefined
      };
    });

    if (!state.questions.length) {
      state.questions.push(createEmptyQuestion(1, 1, isFileOpen ? 'open' : 'single'));
    }

    updateMetaFieldsUi();
  }

  function updateMetaFieldsUi() {
    const bar = $('#fileMetaBar');
    if (bar) bar.style.display = 'flex';

    if ($('#fileMetaShort')) $('#fileMetaShort').value = state.meta.nazwa_skrocona || '';
    if ($('#fileMetaFull')) $('#fileMetaFull').value = state.meta.nazwa_pelna || '';
    if ($('#fileMetaVersion')) $('#fileMetaVersion').value = state.meta.wersja || '1.0.0';
    if ($('#fileMetaDate')) $('#fileMetaDate').value = state.meta.data || new Date().toISOString().slice(0, 10);
    if ($('#fileMetaLevel')) $('#fileMetaLevel').value = state.meta.level || '3.0';
    if ($('#fileMetaSource')) $('#fileMetaSource').value = normalizeSourceValue(state.meta.source, 'exercises');
    if ($('#fileMetaLanguage')) $('#fileMetaLanguage').value = normalizeQuestionLanguage(state.meta.language, state.currentFileName);
  }

  function createEmptyQuestion(taskNum = 1, qNum = 1, type = 'single') {
    if (type === 'open') {
      return {
        numer_zadania: taskNum,
        numer_pytania: qNum,
        typ: 'open',
        type: 'open',
        pytanie: '',
        odpowiedz: I18n.t('editor.sample_open_answer')
      };
    }
    if (type === 'multi') {
      return {
        numer_zadania: taskNum,
        numer_pytania: qNum,
        typ: 'multi',
        type: 'multi',
        pytanie: '',
        odpowiedzi: [
          I18n.t('editor.sample_choice_a_correct'),
          I18n.t('editor.sample_choice_b_correct'),
          I18n.t('editor.sample_choice_c_wrong'),
          I18n.t('editor.sample_choice_d_wrong')
        ],
        poprawne_odpowiedzi: [0, 1],
        poprawna_odpowiedz: [0, 1]
      };
    }
    return {
      numer_zadania: taskNum,
      numer_pytania: qNum,
      typ: 'single',
      type: 'single',
      pytanie: '',
      odpowiedzi: [
        I18n.t('editor.sample_choice_a_correct'),
        I18n.t('editor.sample_choice_b'),
        I18n.t('editor.sample_choice_c'),
        I18n.t('editor.sample_choice_d')
      ],
      poprawna_odpowiedz: 0
    };
  }

  function loadSampleInitial() {
    state.currentFileName = 'nowy_plik_pytan.json';
    state.questions = [createEmptyQuestion(1, 1, 'single')];
    state.currentIndex = 0;
    setDirty(false);
    renderAll();
  }

  function getCurrentQuestion() {
    return state.questions[state.currentIndex] || null;
  }

  function renderAll() {
    renderSidebarInfo();
    renderQuestionList();
    renderCurrentQuestionForm();
    renderLivePreview();
    syncJsonArea();
  }

  function renderSidebarInfo() {
    const count = state.questions.length;
    if ($('#totalQuestionsCount')) {
      $('#totalQuestionsCount').textContent = count;
    }
    if ($('#sidebarQuestionsTitle')) {
      $('#sidebarQuestionsTitle').textContent = I18n.t('editor.questions_in_file', { count: count }, `Questions in file (${count})`);
    }
    const m = state.currentFileName.match(/^(LAB\d+|[A-Z0-9]+)_/i);
    const mod = state.meta.nazwa_skrocona || (m ? m[1].toUpperCase() : '-');
    const lvl = state.meta.level || '3.0';
    const srcText = formatSourceBadgeText(state.meta.source);
    const ver = state.meta.wersja ? ` (v${state.meta.wersja})` : '';
    $('#moduleLevelInfo').textContent = `${I18n.t('editor.module_info_prefix')} ${mod} | ${lvl} | ${srcText}${ver}`;
    if ($('#fileInfoBadge')) {
      $('#fileInfoBadge').textContent = `questions/${state.currentFileName || '—'}`;
    }
  }

  function renderQuestionList() {
    const list = $('#questionList');
    list.innerHTML = '';

    const filtered = state.questions.map((q, idx) => ({ q, idx })).filter(({ q, idx }) => {
      if (!state.searchQuery) return true;
      const text = (q.pytanie || '').toLowerCase();
      const ans = (q.odpowiedzi || []).join(' ').toLowerCase();
      const openAns = (q.odpowiedz || '').toLowerCase();
      const num = `#${idx + 1}`;
      return text.includes(state.searchQuery) || ans.includes(state.searchQuery) || openAns.includes(state.searchQuery) || num.includes(state.searchQuery);
    });

    if (!filtered.length) {
      list.innerHTML = `<li style="padding:16px;text-align:center;color:var(--muted);font-size:0.85rem">${escapeHtml(I18n.t('editor.no_matching_questions'))}</li>`;
      return;
    }

    filtered.forEach(({ q, idx }) => {
      const li = document.createElement('li');
      li.className = `q-item ${idx === state.currentIndex ? 'active' : ''}`;
      li.dataset.index = idx;

      const isOpen = q.typ === 'open';
      const isMulti = q.typ === 'multi';
      const correctArr = isOpen ? [] : (isMulti ?
        (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0])) :
        [(q.poprawna_odpowiedz != null ? q.poprawna_odpowiedz : 0)]);

      const correctLetters = correctArr.map(i => LETTERS[i] || (i + 1)).join(', ');

      const isValid = isOpen ?
        (Boolean(q.pytanie && q.pytanie.trim() !== '') && Boolean(q.odpowiedz && q.odpowiedz.trim() !== '')) :
        ((q.pytanie && q.pytanie.trim() !== '') &&
         (q.odpowiedzi && q.odpowiedzi.length >= 2) &&
         q.odpowiedzi.every(a => a && a.trim() !== '') &&
         correctArr.length > 0 &&
         (!isMulti || correctArr.length < q.odpowiedzi.length));

      let badgeTypeHtml = '';
      if (isOpen) {
        badgeTypeHtml = `<span class="q-badge q-badge-open" style="background:#ede9fe;color:#6d28d9;font-weight:700">${escapeHtml(I18n.t('editor.badge_open', null, 'Open'))}</span>`;
      } else if (isMulti) {
        badgeTypeHtml = `<span class="q-badge q-badge-multi" style="background:#fef3c7;color:#b45309;font-weight:700">${escapeHtml(I18n.t('editor.badge_multi', null, 'Multi'))}</span>`;
      } else {
        badgeTypeHtml = `<span class="q-badge q-badge-single" style="background:#e0f2fe;color:#0369a1;font-weight:700">${escapeHtml(I18n.t('editor.badge_single', null, 'Single'))}</span>`;
      }

      let badgeStatusHtml = '';
      if (isOpen) {
        badgeStatusHtml = `<span class="q-badge ${isValid ? 'q-badge-correct' : 'q-badge-warn'}">${isValid ? escapeHtml(I18n.t('editor.badge_pattern_ok', null, 'Model OK')) : escapeHtml(I18n.t('editor.badge_pattern_missing', null, 'Missing model'))}</span>`;
      } else {
        badgeStatusHtml = `<span class="q-badge ${isValid ? 'q-badge-correct' : 'q-badge-warn'}">${isValid ? `${escapeHtml(I18n.t('editor.badge_ans_prefix', null, 'Ans:'))} ${correctLetters}` : escapeHtml(I18n.t('editor.badge_needs_fill', null, 'Needs completion'))}</span>`;
      }

      const extraText = isOpen ? I18n.t('editor.open_answer_desc', null, 'Descriptive / Open answer') : `${(q.odpowiedzi || []).length} ${I18n.t('editor.variants_label', null, 'variants')}`;

      li.innerHTML = `
        <span class="q-item-num">#${idx + 1}</span>
        <div class="q-item-body">
          <div class="q-item-text">${escapeHtml(q.pytanie.trim() || `— [${I18n.t('editor.empty_question_placeholder')}] —`)}</div>
          <div class="q-item-sub">
            ${badgeTypeHtml}
            ${badgeStatusHtml}
            <span>${extraText}</span>
          </div>
        </div>
      `;

      li.addEventListener('click', () => {
        state.currentIndex = idx;
        renderQuestionList();
        renderCurrentQuestionForm();
        renderLivePreview();
      });

      list.appendChild(li);
    });
  }

  function updateSidebarActiveItem() {
    const activeLi = $('#questionList .q-item.active');
    if (!activeLi) return;
    const q = getCurrentQuestion();
    if (!q) return;

    const textEl = activeLi.querySelector('.q-item-text');
    if (textEl) {
      textEl.textContent = q.pytanie.trim() || `— [${I18n.t('editor.empty_question_placeholder')}] —`;
    }
  }

  function renderCurrentQuestionForm() {
    const q = getCurrentQuestion();
    if (!q) return;

    const isOpen = q.typ === 'open';
    const isMulti = q.typ === 'multi';
    const typeLabel = isOpen ? I18n.t('editor.question_type_open') : (isMulti ? I18n.t('editor.type_multi') : I18n.t('editor.type_single'));
    $('#currentQHeading').textContent = I18n.t('editor.current_q_heading', { current: state.currentIndex + 1, total: state.questions.length, type: typeLabel });
    $('#inputTaskNum').value = q.numer_zadania || 1;
    $('#inputQuestionNum').value = q.numer_pytania || (state.currentIndex + 1);
    $('#inputQuestionText').value = q.pytanie || '';
    if ($('#selectQuestionType')) {
      $('#selectQuestionType').value = isOpen ? 'open' : (isMulti ? 'multi' : 'single');
    }

    const openSection = $('#openAnswerSection');
    const answersSection = $('.answers-section');
    if (isOpen) {
      if (openSection) openSection.style.display = 'block';
      if (answersSection) answersSection.style.display = 'none';
      if ($('#inputOpenAnswer')) $('#inputOpenAnswer').value = q.odpowiedz || '';
    } else {
      if (openSection) openSection.style.display = 'none';
      if (answersSection) answersSection.style.display = 'block';
    }

    updateCorrectLabel();
    if (!isOpen) {
      renderAnswersList();
    }
  }

  function updateCorrectLabel() {
    const q = getCurrentQuestion();
    if (!q) return;
    if (q.typ === 'open') {
      $('#lblCorrectLetter').textContent = I18n.t('editor.open_pattern_label');
      return;
    }
    const isMulti = q.typ === 'multi';
    if (isMulti) {
      const arr = Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0]);
      const letters = arr.map(i => LETTERS[i] || (i + 1)).join(', ');
      $('#lblCorrectLetter').textContent = `${I18n.t('editor.variants_prefix')} ${letters || I18n.t('editor.none_label')}`;
    } else {
      const l = LETTERS[q.poprawna_odpowiedz] || '?';
      $('#lblCorrectLetter').textContent = I18n.t('editor.variant_with_index', { letter: l, index: q.poprawna_odpowiedz });
    }
  }

  function renderAnswersList() {
    const q = getCurrentQuestion();
    const container = $('#answersList');
    container.innerHTML = '';
    if (!q || !Array.isArray(q.odpowiedzi)) return;

    const isMulti = q.typ === 'multi';
    const correctArr = isMulti ?
      (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0])) :
      [];

    // Informacja o punktacji
    const infoBox = $('#moodleScoringInfo');
    if (infoBox) {
      if (isMulti) {
        const cCount = correctArr.length;
        const wCount = q.odpowiedzi.length - cCount;
        const posPct = cCount > 0 ? (100 / cCount).toFixed(1) : '0';
        const negPct = wCount > 0 ? (100 / wCount).toFixed(1) : '0';

        infoBox.hidden = false;
        if (wCount <= 0) {
          infoBox.className = 'notice notice-warning';
          infoBox.innerHTML = I18n.t('editor.moodle_all_correct_warn');
        } else if (cCount <= 0) {
          infoBox.className = 'notice notice-danger';
          infoBox.innerHTML = I18n.t('editor.moodle_no_correct_warn');
        } else {
          infoBox.className = 'notice notice-info';
          infoBox.innerHTML = I18n.t('editor.moodle_scoring_html', { count: cCount, weight: posPct });
        }
        if ($('#lblAnswersHelp')) {
          $('#lblAnswersHelp').textContent = I18n.t('editor.answers_help_multi');
        }
      } else {
        infoBox.hidden = true;
        if ($('#lblAnswersHelp')) {
          $('#lblAnswersHelp').textContent = I18n.t('editor.answers_help_single');
        }
      }
    }

    q.odpowiedzi.forEach((ansText, ansIdx) => {
      const isCorrect = isMulti ? correctArr.includes(ansIdx) : (q.poprawna_odpowiedz === ansIdx);
      const letter = LETTERS[ansIdx] || `${ansIdx + 1}`;

      const row = document.createElement('div');
      row.className = `ans-row ${isCorrect ? 'is-correct' : ''}`;

      const inputControl = isMulti ?
        `<input type="checkbox" class="ans-checkbox" ${isCorrect ? 'checked' : ''} data-index="${ansIdx}">` :
        `<input type="radio" name="correctRadio" ${isCorrect ? 'checked' : ''} data-index="${ansIdx}">`;

      row.innerHTML = `
        <label class="ans-radio-label" title="${I18n.t('editor.ans_radio_title')}">
          ${inputControl}
        </label>
        <div class="ans-letter">${letter}</div>
        <div class="ans-input-wrap">
          <input type="text" class="ans-input" value="${escapeHtml(ansText)}" placeholder="${escapeHtml(I18n.t('editor.ans_input_placeholder', { letter: letter }))}" data-index="${ansIdx}">
          ${isCorrect ? `<span class="ans-badge">${I18n.t('editor.ans_badge_correct')}</span>` : ''}
        </div>
        <div class="ans-actions">
          <button type="button" class="btn btn-sm btn-ghost btn-del-ans" data-index="${ansIdx}" title="${I18n.t('editor.ans_del_title')}" ${q.odpowiedzi.length <= 2 ? 'disabled' : ''}>✕</button>
        </div>
      `;

      // Obsługa wyboru / zaznaczenia poprawnej odpowiedzi
      const ctrl = row.querySelector(isMulti ? 'input[type="checkbox"]' : 'input[type="radio"]');
      ctrl.addEventListener('change', () => {
        if (isMulti) {
          if (ctrl.checked) {
            if (!correctArr.includes(ansIdx)) correctArr.push(ansIdx);
          } else {
            const idxPos = correctArr.indexOf(ansIdx);
            if (idxPos >= 0) correctArr.splice(idxPos, 1);
          }
          correctArr.sort((a, b) => a - b);
          q.poprawne_odpowiedzi = [...correctArr];
          q.poprawna_odpowiedz = [...correctArr];
        } else {
          q.poprawna_odpowiedz = ansIdx;
        }
        markDirty();
        updateCorrectLabel();
        renderAnswersList();
        renderLivePreview();
        renderQuestionList();
      });

      // Obsługa wpisywania tekstu odpowiedzi
      const input = row.querySelector('.ans-input');
      input.addEventListener('input', (e) => {
        q.odpowiedzi[ansIdx] = e.target.value;
        markDirty();
        renderLivePreview();
      });

      // Usunięcie wariantu
      const btnDel = row.querySelector('.btn-del-ans');
      btnDel.addEventListener('click', () => {
        if (q.odpowiedzi.length <= 2) return;
        q.odpowiedzi.splice(ansIdx, 1);
        if (isMulti) {
          q.poprawne_odpowiedzi = (q.poprawne_odpowiedzi || [])
            .filter(i => i !== ansIdx)
            .map(i => i > ansIdx ? i - 1 : i);
          if (q.poprawne_odpowiedzi.length === 0) q.poprawne_odpowiedzi = [0];
          q.poprawna_odpowiedz = q.poprawne_odpowiedzi;
        } else {
          if (q.poprawna_odpowiedz >= q.odpowiedzi.length) {
            q.poprawna_odpowiedz = q.odpowiedzi.length - 1;
          } else if (q.poprawna_odpowiedz > ansIdx) {
            q.poprawna_odpowiedz -= 1;
          }
        }
        markDirty();
        renderAnswersList();
        renderLivePreview();
      });

      container.appendChild(row);
    });
  }

  function addAnswerOption() {
    const q = getCurrentQuestion();
    if (!q) return;
    if (q.odpowiedzi.length >= 8) {
      alert(I18n.t('editor.max_choices_alert'));
      return;
    }
    const nextLetter = LETTERS[q.odpowiedzi.length] || 'X';
    q.odpowiedzi.push(I18n.t('editor.variant_letter', { letter: nextLetter }));
    markDirty();
    renderAnswersList();
    renderLivePreview();
  }

  function shuffleOptions() {
    const q = getCurrentQuestion();
    if (!q || q.odpowiedzi.length < 2) return;

    const isMulti = q.typ === 'multi';
    if (!isMulti) {
      const correctText = q.odpowiedzi[q.poprawna_odpowiedz];
      const items = [...q.odpowiedzi];
      for (let i = items.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [items[i], items[j]] = [items[j], items[i]];
      }
      q.odpowiedzi = items;
      q.poprawna_odpowiedz = items.indexOf(correctText);
    } else {
      const correctArr = Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : [0];
      const correctTexts = correctArr.map(i => q.odpowiedzi[i]);
      const items = [...q.odpowiedzi];
      for (let i = items.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [items[i], items[j]] = [items[j], items[i]];
      }
      q.odpowiedzi = items;
      const newCorrectArr = correctTexts.map(t => items.indexOf(t)).filter(i => i >= 0).sort((a, b) => a - b);
      q.poprawne_odpowiedzi = newCorrectArr;
      q.poprawna_odpowiedz = newCorrectArr;
    }

    markDirty();
    renderAnswersList();
    renderLivePreview();
    showNotice(I18n.t('editor.options_shuffled_notice'), 'info');
  }

  function renderLivePreview() {
    const q = getCurrentQuestion();
    if (!q) return;

    const isOpen = q.typ === 'open';
    const isMulti = q.typ === 'multi';
    $('#previewQText').textContent = q.pytanie.trim() ? `${I18n.t('editor.question_title_default', { number: state.currentIndex + 1 })}: ${q.pytanie}` : I18n.t('editor.preview_placeholder');

    const listEl = $('#previewOptionsList');
    listEl.innerHTML = '';

    if (isOpen) {
      listEl.innerHTML = `
        <div style="margin-top:8px;padding:12px;background:#f8fafc;border:1px solid var(--line);">
          <div style="font-size:0.85rem;font-weight:700;color:var(--muted);margin-bottom:6px">${escapeHtml(I18n.t('editor.student_answer_field_label'))}</div>
          <textarea disabled class="form-control" rows="5" placeholder="${escapeHtml(I18n.t('editor.student_open_ans_placeholder'))}" style="width:100%;resize:none;font-size:0.9rem;border-radius:0 !important;background:#fff;"></textarea>
          <div style="margin-top:10px;padding:8px 12px;background:#f0fdf4;border-left:3px solid var(--success);font-size:0.85rem;">
            <strong style="color:var(--success)">${escapeHtml(I18n.t('editor.model_answer_heading'))}</strong><br>
            <div style="white-space:pre-wrap;color:var(--text);margin-top:4px">${escapeHtml(q.odpowiedz || I18n.t('editor.no_model_answer_defined'))}</div>
          </div>
        </div>
      `;
      return;
    }

    const correctArr = isMulti ?
      (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0])) :
      [(q.poprawna_odpowiedz != null ? q.poprawna_odpowiedz : 0)];

    (q.odpowiedzi || []).forEach((ans, idx) => {
      const isCorrect = correctArr.includes(idx);
      const letter = LETTERS[idx] || `${idx + 1}`;
      const div = document.createElement('div');
      div.className = `preview-option-item ${isCorrect ? 'highlight-correct' : ''}`;
      const indicator = isMulti ? (isCorrect ? '☑' : '☐') : (isCorrect ? '◉' : '○');
      div.innerHTML = `
        <span style="font-weight:700;color:var(--brand)">${indicator} ${letter})</span>
        <span style="flex:1">${escapeHtml(ans || '—')}</span>
        ${isCorrect ? `<span style="font-size:0.75rem;color:var(--success);font-weight:700">${escapeHtml(I18n.t('editor.correct_bracket_label'))}</span>` : ''}
      `;
      listEl.appendChild(div);
    });
  }

  function addNewQuestion(type = null) {
    if (!type) {
      const cur = getCurrentQuestion();
      type = cur ? cur.typ : 'single';
    }
    const nextTask = state.questions.length > 0 ? (state.questions[state.questions.length - 1].numer_zadania || 1) : 1;
    const newQ = createEmptyQuestion(nextTask, state.questions.length + 1, type);
    state.questions.push(newQ);
    state.currentIndex = state.questions.length - 1;
    markDirty();
    renderAll();
    // Przewiń listę na dół
    const list = $('#questionList');
    list.scrollTop = list.scrollHeight;
    $('#inputQuestionText').focus();
    const typeLabel = type === 'open' ? I18n.t('editor.question_type_open', null, 'Open question') : (type === 'multi' ? I18n.t('editor.type_multi', null, 'Multiple choice (Multi)') : I18n.t('editor.type_single', null, 'Single choice (Single)'));
    showNotice(I18n.t('editor.added_new_q_notice', { num: state.questions.length, type: typeLabel }, `Added new question #${state.questions.length} (${typeLabel}).`), 'info');
  }

  function duplicateCurrentQuestion() {
    const q = getCurrentQuestion();
    if (!q) return;
    const isOpen = q.typ === 'open';
    const isMulti = q.typ === 'multi';
    const copy = {
      numer_zadania: q.numer_zadania || 1,
      numer_pytania: state.questions.length + 1,
      typ: q.typ,
      type: q.type || q.typ,
      pytanie: `${q.pytanie} (${I18n.t('editor.copy_suffix')})`
    };
    if (isOpen) {
      copy.odpowiedz = q.odpowiedz || '';
    } else {
      copy.odpowiedzi = [...(q.odpowiedzi || [])];
      copy.poprawna_odpowiedz = isMulti ? [...(q.poprawne_odpowiedzi || q.poprawna_odpowiedz || [0])] : q.poprawna_odpowiedz;
      if (isMulti) {
        copy.poprawne_odpowiedzi = [...(q.poprawne_odpowiedzi || q.poprawna_odpowiedz || [0])];
      }
    }
    state.questions.splice(state.currentIndex + 1, 0, copy);
    state.currentIndex += 1;
    markDirty();
    renderAll();
    showNotice(I18n.t('editor.question_duplicated_notice', { number: state.currentIndex + 1 }), 'info');
  }

  function deleteCurrentQuestion() {
    if (state.questions.length <= 1) {
      alert(I18n.t('editor.min_questions_alert'));
      return;
    }
    if (!confirm(I18n.t('editor.confirm_delete_q', {num: state.currentIndex + 1}))) return;

    state.questions.splice(state.currentIndex, 1);
    if (state.currentIndex >= state.questions.length) {
      state.currentIndex = state.questions.length - 1;
    }
    markDirty();
    renderAll();
    showNotice(I18n.t('editor.q_deleted_notice'), 'warning');
  }

  function renumberQuestions() {
    state.questions.forEach((q, idx) => {
      q.numer_pytania = idx + 1;
    });
    markDirty();
    renderAll();
    showNotice(I18n.t('editor.q_renumbered_notice', {count: state.questions.length}), 'success');
  }

  function moveQuestion(delta) {
    const target = state.currentIndex + delta;
    if (target < 0 || target >= state.questions.length) return;

    const temp = state.questions[state.currentIndex];
    state.questions[state.currentIndex] = state.questions[target];
    state.questions[target] = temp;

    state.currentIndex = target;
    markDirty();
    renderAll();
  }

  function switchTab(tab) {
    if (tab === 'visual') {
      // Jeśli użytkownik wraca z zakładki JSON na wizualną, automatycznie synchronizujemy zmiany z JSON
      if (state.activeTab === 'json') {
        const rawJson = ($('#jsonEditorArea') ? $('#jsonEditorArea').value : '').trim();
        if (rawJson) {
          try {
            const parsed = JSON.parse(rawJson);
            parseLoadedContent(parsed, state.currentFileName);
          } catch (err) {
            if (!confirm(I18n.t('editor.confirm_discard_json_syntax_error', { error: err.message }))) {
              return;
            }
          }
        }
      }
      state.activeTab = 'visual';
      $('#tabVisual').classList.add('active');
      $('#tabJson').classList.remove('active');
      $('#viewVisual').hidden = false;
      $('#viewJson').hidden = true;
      renderCurrentQuestionForm();
      renderLivePreview();
    } else {
      state.activeTab = 'json';
      $('#tabVisual').classList.remove('active');
      $('#tabJson').classList.add('active');
      $('#viewVisual').hidden = true;
      $('#viewJson').hidden = false;
      syncJsonArea();
    }
  }

  function syncJsonArea() {
    const isFileOpen = state.questions.every(q => q.typ === 'open') || state.meta.rodzaj === 'open' || state.meta.typ === 'open';
    const cleanedQuestions = state.questions.map(q => {
      if (q.typ === 'open') {
        return {
          numer_zadania: q.numer_zadania || 1,
          numer_pytania: q.numer_pytania || 1,
          typ: 'open',
          type: 'open',
          pytanie: q.pytanie || '',
          odpowiedz: q.odpowiedz || ''
        };
      }
      return q;
    });

    const outObj = {
      short_name: state.meta.short_name || state.meta.nazwa_skrocona || '',
      full_name: state.meta.full_name || state.meta.nazwa_pelna || state.currentFileName || '',
      version: state.meta.version || state.meta.wersja || '1.0.0',
      date: state.meta.date || state.meta.data || new Date().toISOString().slice(0, 10),
      level: state.meta.level || '3.0',
      source: normalizeSourceValue(state.meta.source, 'exercises'),
      language: normalizeQuestionLanguage(state.meta.language, state.currentFileName),
      ...(isFileOpen ? { category: 'open', type: 'open' } : {}),
      questions: cleanedQuestions
    };
    $('#jsonEditorArea').value = JSON.stringify(outObj, null, 2);
    $('#jsonErrorBox').hidden = true;
  }

  function formatJsonArea() {
    try {
      const parsed = JSON.parse($('#jsonEditorArea').value);
      $('#jsonEditorArea').value = JSON.stringify(parsed, null, 2);
      $('#jsonErrorBox').hidden = true;
      showNotice(I18n.t('editor.json_format_valid'), 'success');
    } catch (err) {
      $('#jsonErrorBox').hidden = false;
      $('#jsonErrorBox').textContent = I18n.t('editor.json_syntax_error', { error: err.message });
    }
  }

  function applyJsonToState() {
    try {
      const parsed = JSON.parse($('#jsonEditorArea').value);
      if (!Array.isArray(parsed) && (!parsed || typeof parsed !== 'object')) {
        throw new Error(I18n.t('editor.json_root_structure_error'));
      }
      parseLoadedContent(parsed, state.currentFileName);
      markDirty();
      switchTab('visual');
      renderAll();
      showNotice(I18n.t('editor.json_applied_notice', { count: state.questions.length }), 'success');
    } catch (err) {
      $('#jsonErrorBox').hidden = false;
      $('#jsonErrorBox').textContent = I18n.t('editor.json_apply_error', { error: err.message });
    }
  }

  function generateTxtFromQuestions(questions, meta = null) {
    if (!Array.isArray(questions)) return '';
    const m = meta || state.meta || {};
    const shortName = m.short_name || m.shortName || m.nazwa_skrocona || 'MOD';
    const fullName = m.full_name || m.fullName || m.nazwa_pelna || (I18n.t('editor.brand_title') || 'Test question bank');
    const ver = m.version || m.wersja || '1.0.0';
    const dt = m.date || m.data || new Date().toISOString().slice(0, 10);
    const lang = normalizeQuestionLanguage(m.language, '');

    const header = [
      `# Short name: ${shortName}`,
      `# Full name: ${fullName}`,
      `# Version: ${ver}`,
      `# Date: ${dt}`,
      `# Language: ${lang}`,
      ''
    ].join('\n');

    const blocks = questions.map((q, idx) => {
      const task = q.task_number || q.numer_zadania || 1;
      const qNum = q.question_number || q.numer_pytania || (idx + 1);
      const text = (q.question || q.pytanie || I18n.t('editor.question_title_default', { number: qNum })).trim();
      const options = Array.isArray(q.answers) ? q.answers : (Array.isArray(q.odpowiedzi) ? q.odpowiedzi : (q.options || []));
      const isMulti = q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correct_answers) && q.correct_answers.length > 1) || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);
      const correctList = isMulti ?
        (Array.isArray(q.correct_answers) ? q.correct_answers.map(Number) : (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi.map(Number) : (Array.isArray(q.correct_answer) ? q.correct_answer.map(Number) : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz.map(Number) : [0])))) :
        [(typeof q.correct_answer === 'number' ? q.correct_answer : (typeof q.poprawna_odpowiedz === 'number' ? q.poprawna_odpowiedz : 0))];

      const lines = [
        `[${task}]`,
        `(${qNum})${text}`
      ];

      if (q.typ === 'open') {
        if (q.odpowiedz && q.odpowiedz.trim()) {
          lines.push(`*${q.odpowiedz.trim()}`);
        }
        return lines.join('\n');
      }

      if (!isMulti) {
        const corrIdx = correctList[0] ?? 0;
        const corrText = (options[corrIdx] || options[0] || '').trim();
        if (corrText) lines.push(`*${corrText}`);
        options.forEach((opt, optIdx) => {
          if (optIdx === corrIdx) return;
          const optText = (opt || '').trim();
          if (optText) lines.push(optText);
        });
      } else {
        options.forEach((opt, optIdx) => {
          const optText = (opt || '').trim();
          if (!optText) return;
          const isCorr = correctList.includes(optIdx);
          lines.push(isCorr ? `*${optText}` : optText);
        });
      }

      return lines.join('\n');
    });

    return header + '\n' + blocks.join('\n\n') + '\n';
  }

  function openSaveAsModal() {
    // Jeśli użytkownik jest na zakładce JSON, zsynchronizujmy JSON przed otwarciem modalu
    if (state.activeTab === 'json') {
      try {
        const parsed = JSON.parse($('#jsonEditorArea').value);
        parseLoadedContent(parsed, state.currentFileName);
      } catch (err) {
        showNotice(I18n.t('editor.json_syntax_error_before_save', { error: err.message }), 'danger');
        return;
      }
    }

    const cur = state.currentFileName || 'pytania.json';
    const isJson = cur.endsWith('.json');
    const baseWithoutExt = cur.replace(/\.(json|txt)$/i, '');
    const suggested = `${baseWithoutExt}_${I18n.t('editor.copy_suffix')}.${isJson ? 'json' : 'txt'}`;

    if ($('#saveAsFileName')) $('#saveAsFileName').value = suggested;
    if ($('#saveAsFormat')) $('#saveAsFormat').value = isJson ? 'json' : 'txt';
    if ($('#saveAsMetaShort')) $('#saveAsMetaShort').value = state.meta.nazwa_skrocona || '';
    if ($('#saveAsMetaFull')) $('#saveAsMetaFull').value = state.meta.nazwa_pelna ? `${state.meta.nazwa_pelna} (${I18n.t('editor.copy_suffix')})` : '';
    if ($('#saveAsMetaVersion')) $('#saveAsMetaVersion').value = '1.0.0';
    if ($('#saveAsMetaLevel')) $('#saveAsMetaLevel').value = state.meta.level || '3.0';
    if ($('#saveAsMetaSource')) $('#saveAsMetaSource').value = normalizeSourceValue(state.meta.source, 'exercises');
    if ($('#saveAsQuestionCount')) $('#saveAsQuestionCount').textContent = `${state.questions.length} ${I18n.t('editor.questions_unit')}`;
    if ($('#modalSaveAs')) {
      $('#modalSaveAs').hidden = false;
      $('#saveAsFileName').focus();
      $('#saveAsFileName').select();
    }
  }

  function onSaveAsFormatChange(e) {
    const fmt = e.target.value;
    const input = $('#saveAsFileName');
    if (!input) return;
    const curVal = input.value.trim();
    if (!curVal) return;
    const base = curVal.replace(/\.(json|txt)$/i, '');
    input.value = `${base}.${fmt}`;
  }

  async function onConfirmSaveAs() {
    const fileNameInput = $('#saveAsFileName') ? $('#saveAsFileName').value.trim() : '';
    if (!fileNameInput) {
      alert(I18n.t('editor.alert_specify_target_file'));
      return;
    }
    const cleanFileName = fileNameInput.replace(/^questions\//, '');
    if (!/^[A-Za-z0-9_.-]+\.(json|txt)$/i.test(cleanFileName)) {
      alert(I18n.t('editor.alert_invalid_filename'));
      return;
    }

    const fmt = ($('#saveAsFormat') && $('#saveAsFormat').value) || (cleanFileName.endsWith('.json') ? 'json' : 'txt');
    const shortName = ($('#saveAsMetaShort') && $('#saveAsMetaShort').value.trim()) || state.meta.nazwa_skrocona || cleanFileName.replace(/\.(json|txt)$/i, '').split('_')[0].toUpperCase();
    const fullName = ($('#saveAsMetaFull') && $('#saveAsMetaFull').value.trim()) || state.meta.nazwa_pelna || cleanFileName;
    const ver = ($('#saveAsMetaVersion') && $('#saveAsMetaVersion').value.trim()) || '1.0.0';
    const lvl = ($('#saveAsMetaLevel') && $('#saveAsMetaLevel').value) || state.meta.level || '3.0';
    const src = normalizeSourceValue(($('#saveAsMetaSource') && $('#saveAsMetaSource').value) || state.meta.source, 'exercises');
    const lang = normalizeQuestionLanguage(state.meta.language, cleanFileName);
    const dateVal = new Date().toISOString().slice(0, 10);
    const switchFile = $('#saveAsSwitchFile') ? $('#saveAsSwitchFile').checked : true;

    const btn = $('#btnConfirmSaveAs');
    if (btn) {
      btn.disabled = true;
      btn.textContent = I18n.t('editor.btn_saving');
    }

    const isFileOpenSaveAs = state.questions.every(q => (q.type === 'open' || q.typ === 'open')) || state.meta.category === 'open' || state.meta.rodzaj === 'open' || state.meta.type === 'open' || state.meta.typ === 'open';
    const payload = (fmt === 'json' || cleanFileName.endsWith('.json')) ? {
      action: 'save_question_file',
      file: cleanFileName,
      short_name: shortName,
      full_name: fullName,
      version: ver,
      date: dateVal,
      level: lvl,
      source: src,
      language: lang,
      nazwa_skrocona: shortName,
      nazwa_pelna: fullName,
      wersja: ver,
      data: dateVal,
      force_exact_version: true,
      content: {
        short_name: shortName,
        full_name: fullName,
        version: ver,
        date: dateVal,
        level: lvl,
        source: src,
        language: lang,
        ...(isFileOpenSaveAs ? { category: 'open', type: 'open' } : {}),
        questions: state.questions
      }
    } : {
      action: 'save_question_file',
      file: cleanFileName,
      language: lang,
      nazwa_skrocona: shortName,
      nazwa_pelna: fullName,
      wersja: ver,
      data: dateVal,
      content: generateTxtFromQuestions(state.questions, {
        nazwa_skrocona: shortName,
        nazwa_pelna: fullName,
        wersja: ver,
        data: dateVal,
        language: lang
      })
    };

    let ok = false;
    let respMsg = '';
    const endpoints = [
      'save_config.php?action=save_question_file',
      '../save_config.php?action=save_question_file',
      'save_summary.php?action=save_question_file',
      '../save_summary.php?action=save_question_file'
    ];

    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(ep), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: JSON.stringify(payload)
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok) {
          ok = true;
          respMsg = data.message || I18n.t('editor.file_created_notice', {file: cleanFileName});
          break;
        }
      } catch (e) {}
    }

    if (btn) {
      btn.disabled = false;
      btn.textContent = I18n.t('editor.save_as_btn');
    }

    if (!ok) {
      alert(I18n.t('editor.alert_save_error'));
      return;
    }

    if ($('#modalSaveAs')) $('#modalSaveAs').hidden = true;
    showNotice(respMsg, 'success');

    // Odśwież listę plików z serwera
    await loadAvailableFiles(true);

    if (switchFile) {
      state.currentFileName = cleanFileName;
      state.meta.short_name = state.meta.nazwa_skrocona = shortName;
      state.meta.full_name = state.meta.nazwa_pelna = fullName;
      state.meta.version = state.meta.wersja = ver;
      state.meta.date = state.meta.data = dateVal;
      state.meta.level = lvl;
      state.meta.source = src;
      state.meta.language = lang;
      if ($('#fileMetaShort')) $('#fileMetaShort').value = shortName;
      if ($('#fileMetaFull')) $('#fileMetaFull').value = fullName;
      if ($('#fileMetaVersion')) $('#fileMetaVersion').value = ver;
      if ($('#fileMetaDate')) $('#fileMetaDate').value = dateVal;
      if ($('#fileMetaLevel')) $('#fileMetaLevel').value = lvl;
      if ($('#fileMetaSource')) $('#fileMetaSource').value = src;
      if ($('#fileMetaLanguage')) $('#fileMetaLanguage').value = lang;
      if ($('#fileInfoBadge')) $('#fileInfoBadge').textContent = `questions/${cleanFileName}`;
      if ($('#fileSelector')) $('#fileSelector').value = cleanFileName;
      setDirty(false);
      renderAll();
    }
  }

  async function saveCurrentFileToServer() {
    if (!state.currentFileName) {
      alert(I18n.t('editor.alert_no_file_selected'));
      return;
    }

    // Jeśli jesteśmy na zakładce JSON, zsynchronizujmy stan z kodu JSON w textarea
    if (state.activeTab === 'json') {
      try {
        const parsed = JSON.parse($('#jsonEditorArea').value);
        parseLoadedContent(parsed, state.currentFileName);
      } catch (err) {
        alert(I18n.t('editor.alert_json_syntax_save_error', { error: err.message }));
        return;
      }
    }

    const btn = $('#btnSaveServer');
    btn.disabled = true;
    btn.textContent = I18n.t('editor.btn_saving');

    const isJson = state.currentFileName.endsWith('.json');
    const metaShort = ($('#fileMetaShort')?.value.trim()) || state.meta.short_name || state.meta.nazwa_skrocona || '';
    const metaFull = ($('#fileMetaFull')?.value.trim()) || state.meta.full_name || state.meta.nazwa_pelna || state.currentFileName;
    const metaVer = ($('#fileMetaVersion')?.value.trim()) || state.meta.version || state.meta.wersja || '1.0.0';
    const metaDate = ($('#fileMetaDate')?.value.trim()) || state.meta.date || state.meta.data || new Date().toISOString().slice(0, 10);
    const metaLevel = ($('#fileMetaLevel')?.value) || state.meta.level || '3.0';
    const metaSource = normalizeSourceValue(($('#fileMetaSource')?.value) || state.meta.source, 'exercises');
    const metaLanguage = normalizeQuestionLanguage(($('#fileMetaLanguage')?.value) || state.meta.language, state.currentFileName);
    state.meta.short_name = state.meta.nazwa_skrocona = metaShort;
    state.meta.full_name = state.meta.nazwa_pelna = metaFull;
    state.meta.version = state.meta.wersja = metaVer;
    state.meta.date = state.meta.data = metaDate;
    state.meta.level = metaLevel;
    state.meta.source = metaSource;
    state.meta.language = metaLanguage;

    const isFileOpen = state.questions.every(q => (q.type === 'open' || q.typ === 'open')) || state.meta.category === 'open' || state.meta.rodzaj === 'open' || state.meta.type === 'open' || state.meta.typ === 'open';
    const cleanedQuestions = state.questions.map(q => {
      const isQOpen = q.type === 'open' || q.typ === 'open';
      const taskNum = q.task_number || q.numer_zadania || 1;
      const qNum = q.question_number || q.numer_pytania || 1;
      const qText = q.question || q.pytanie || '';

      if (isQOpen) {
        return {
          task_number: taskNum,
          question_number: qNum,
          type: 'open',
          question: qText,
          answer: q.answer || q.odpowiedz || ''
        };
      }

      const isMulti = q.type === 'multi' || q.typ === 'multi';
      const ansArr = q.answers || q.odpowiedzi || [];
      const corrArr = q.correct_answers || q.poprawne_odpowiedzi || (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0]));
      const corrSingle = (q.correct_answer != null && !Array.isArray(q.correct_answer)) ? q.correct_answer : ((q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? q.poprawna_odpowiedz : 0);

      return {
        task_number: taskNum,
        question_number: qNum,
        type: isMulti ? 'multi' : 'single',
        question: qText,
        answers: ansArr,
        correct_answer: isMulti ? corrArr : corrSingle,
        ...(isMulti ? { correct_answers: corrArr } : {})
      };
    });

    const payload = isJson ? {
      action: 'save_question_file',
      file: state.currentFileName,
      short_name: metaShort,
      full_name: metaFull,
      version: metaVer,
      date: metaDate,
      level: metaLevel,
      source: metaSource,
      language: metaLanguage,
      category: isFileOpen ? 'open' : undefined,
      type: isFileOpen ? 'open' : undefined,
      nazwa_skrocona: metaShort,
      nazwa_pelna: metaFull,
      wersja: metaVer,
      data: metaDate,
      rodzaj: isFileOpen ? 'open' : undefined,
      content: {
        short_name: metaShort,
        full_name: metaFull,
        version: metaVer,
        date: metaDate,
        level: metaLevel,
        source: metaSource,
        language: metaLanguage,
        ...(isFileOpen ? { category: 'open', type: 'open' } : {}),
        questions: cleanedQuestions
      }
    } : {
      action: 'save_question_file',
      file: state.currentFileName,
      language: metaLanguage,
      short_name: metaShort,
      full_name: metaFull,
      version: metaVer,
      date: metaDate,
      nazwa_skrocona: metaShort,
      nazwa_pelna: metaFull,
      wersja: metaVer,
      data: metaDate,
      content: generateTxtFromQuestions(state.questions, state.meta)
    };

    const endpoints = [
      'save_config.php?action=save_question_file',
      '../save_config.php?action=save_question_file',
      'save_summary.php?action=save_question_file',
      '../save_summary.php?action=save_question_file',
      '/api/save_question_file',
      'api/save_question_file'
    ];

    let saved = false;
    let message = '';

    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(ep), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: JSON.stringify(payload)
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok) {
          saved = true;
          const newVer = data.new_version || data.wersja || data.version;
          if (newVer) {
            state.meta.wersja = newVer;
            if ($('#fileMetaVersion')) $('#fileMetaVersion').value = newVer;
          }
          if (data.data) {
            state.meta.data = data.data;
            if ($('#fileMetaDate')) $('#fileMetaDate').value = data.data;
          }
          message = data.message || I18n.t('editor.file_saved_notice', {file: state.currentFileName});
          break;
        }
      } catch (err) {}
    }

    btn.disabled = false;
    btn.textContent = I18n.t('editor.save_server_btn');

    if (saved) {
      setDirty(false);
      renderSidebarInfo();
      syncJsonArea();
      showNotice(message, 'success');
      loadAvailableFiles().then(() => {
        if ($('#fileSelector')) $('#fileSelector').value = state.currentFileName;
      });
    } else {
      showNotice(I18n.t('editor.server_save_error_hint'), 'danger');
    }
  }

  async function onCreateNewFile() {
    const rawName = $('#newFileName').value.trim();
    if (!rawName) {
      alert(I18n.t('editor.alert_specify_new_file_name'));
      return;
    }

    let fname = rawName;
    if (!fname.endsWith('.json') && !fname.endsWith('.txt')) {
      fname += '.json';
    }

    const templateType = $('#newFileTemplate').value;
    let initialQuestions = [];

    if (templateType === 'copy_current' && state.questions.length) {
      initialQuestions = JSON.parse(JSON.stringify(state.questions));
    } else if (templateType === 'empty_open') {
      initialQuestions = [createEmptyQuestion(1, 1, 'open')];
      state.meta.rodzaj = 'open';
      state.meta.typ = 'open';
    } else if (templateType === 'empty_multi') {
      initialQuestions = [createEmptyQuestion(1, 1, 'multi')];
    } else {
      initialQuestions = [createEmptyQuestion(1, 1, 'single')];
    }

    $('#modalNewFile').hidden = true;

    // Zapisz od razu na serwerze
    state.currentFileName = fname;
    state.questions = initialQuestions;
    state.currentIndex = 0;

    showNotice(I18n.t('editor.creating_saving_file', { file: `questions/${fname}` }), 'info');
    await saveCurrentFileToServer();
    await loadAvailableFiles();
    $('#fileSelector').value = fname;
    renderAll();
  }

  function downloadCurrentJson() {
    const isJson = (state.currentFileName || '').endsWith('.json');
    let out;
    const isFileOpen = state.questions.every(q => (q.type === 'open' || q.typ === 'open')) || state.meta.category === 'open' || state.meta.rodzaj === 'open' || state.meta.type === 'open' || state.meta.typ === 'open';
    const cleanedQuestions = state.questions.map(q => {
      const isQOpen = q.type === 'open' || q.typ === 'open';
      const taskNum = q.task_number || q.numer_zadania || 1;
      const qNum = q.question_number || q.numer_pytania || 1;
      const qText = q.question || q.pytanie || '';

      if (isQOpen) {
        return {
          task_number: taskNum,
          question_number: qNum,
          type: 'open',
          question: qText,
          answer: q.answer || q.odpowiedz || ''
        };
      }

      const isMulti = q.type === 'multi' || q.typ === 'multi';
      const ansArr = q.answers || q.odpowiedzi || [];
      const corrArr = q.correct_answers || q.poprawne_odpowiedzi || (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0]));
      const corrSingle = (q.correct_answer != null && !Array.isArray(q.correct_answer)) ? q.correct_answer : ((q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? q.poprawna_odpowiedz : 0);

      return {
        task_number: taskNum,
        question_number: qNum,
        type: isMulti ? 'multi' : 'single',
        question: qText,
        answers: ansArr,
        correct_answer: isMulti ? corrArr : corrSingle,
        ...(isMulti ? { correct_answers: corrArr } : {})
      };
    });

    if (isJson) {
      out = {
        short_name: state.meta.short_name || state.meta.nazwa_skrocona || '',
        full_name: state.meta.full_name || state.meta.nazwa_pelna || state.currentFileName,
        version: state.meta.version || state.meta.wersja || '1.0.0',
        date: state.meta.date || state.meta.data || new Date().toISOString().slice(0, 10),
        level: state.meta.level || '3.0',
        source: normalizeSourceValue(state.meta.source, 'exercises'),
        language: normalizeQuestionLanguage(state.meta.language, state.currentFileName),
        ...(isFileOpen ? { category: 'open', type: 'open' } : {}),
        questions: cleanedQuestions
      };
    } else {
      out = cleanedQuestions;
    }
    const jsonStr = JSON.stringify(out, null, 2);
    const blob = new Blob([jsonStr], { type: 'application/json;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = state.currentFileName || 'pytania.json';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
    showNotice(I18n.t('editor.downloaded_file_notice', { file: a.download }), 'info');
  }

  function onUploadFromDisk(event) {
    const file = event.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (e) => {
      try {
        const text = e.target.result;
        if (file.name.endsWith('.json')) {
          const parsed = JSON.parse(text);
          parseLoadedContent(parsed, file.name);
        } else {
          parseLoadedContent(text, file.name);
        }
        state.currentFileName = file.name;
        const sel = $('#fileSelector');
        if (sel) {
          let opt = Array.from(sel.options).find(o => o.value === file.name);
          if (!opt) {
            opt = document.createElement('option');
            opt.value = file.name;
            opt.textContent = `${file.name} [${state.questions.length} ${I18n.t('editor.questions_unit')}]`;
            sel.prepend(opt);
          }
          sel.value = file.name;
        }
        $('#fileInfoBadge').textContent = `questions/${file.name} (${I18n.t('editor.loaded_locally_badge')})`;
        markDirty();
        renderAll();
        showNotice(I18n.t('editor.loaded_from_disk_notice', { file: file.name, count: state.questions.length }), 'warning');
      } catch (err) {
        alert(I18n.t('editor.file_read_error', { error: err.message }));
      }
    };
    reader.readAsText(file, 'utf-8');
    event.target.value = '';
  }

  function runValidation() {
    const issues = [];
    state.questions.forEach((q, idx) => {
      const qNum = idx + 1;
      const isOpen = q.typ === 'open';
      const isMulti = q.typ === 'multi';

      if (!q.pytanie || !q.pytanie.trim()) {
        issues.push({ qNum, type: 'danger', msg: I18n.t('editor.val_err_no_text', null, 'Question text cannot be empty.') });
      }

      if (isOpen) {
        if (!q.odpowiedz || !q.odpowiedz.trim()) {
          issues.push({ qNum, type: 'warning', msg: I18n.t('editor.val_warn_no_open_ans', null, 'No model answer provided for open question.') });
        }
        return;
      }

      if (!Array.isArray(q.odpowiedzi) || q.odpowiedzi.length < 2) {
        issues.push({ qNum, type: 'danger', msg: I18n.t('editor.val_err_few_options', null, 'Too few answer options (min. 2 required).') });
      } else {
        q.odpowiedzi.forEach((ans, aIdx) => {
          if (!ans || !ans.trim()) {
            issues.push({ qNum, type: 'warning', msg: I18n.t('editor.val_warn_empty_choice', { choice: LETTERS[aIdx] || (aIdx + 1) }) });
          }
        });
        // Sprawdź duplikaty odpowiedzi
        const set = new Set(q.odpowiedzi.map(a => a.trim().toLowerCase()));
        if (set.size < q.odpowiedzi.length) {
          issues.push({ qNum, type: 'warning', msg: I18n.t('editor.val_warn_duplicate_choices') });
        }
      }

      if (isMulti) {
        const corr = Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : []);
        if (corr.length === 0) {
          issues.push({ qNum, type: 'danger', msg: I18n.t('editor.val_err_multi_no_correct') });
        }
        if (corr.length >= q.odpowiedzi.length) {
          issues.push({ qNum, type: 'warning', msg: I18n.t('editor.val_warn_multi_all_correct') });
        }
      } else {
        if (q.poprawna_odpowiedz == null || q.poprawna_odpowiedz < 0 || q.poprawna_odpowiedz >= q.odpowiedzi.length) {
          issues.push({ qNum, type: 'danger', msg: I18n.t('editor.val_err_invalid_correct_idx') });
        }
      }
    });

    const resDiv = $('#validationResults');
    if (!issues.length) {
      resDiv.innerHTML = `
        <div class="notice notice-success">
          ${I18n.t('editor.modal_val_all_ok', {count: state.questions.length})}
        </div>
      `;
    } else {
      resDiv.innerHTML = `
        <div class="notice notice-warning" style="margin-bottom:12px">
          ${I18n.t('editor.modal_val_issues_found', {count: issues.length, total: state.questions.length})}
        </div>
        <ul style="padding-left:20px;line-height:1.7">
          ${issues.map(iss => `
            <li style="color:${iss.type === 'danger' ? 'var(--danger)' : 'var(--warning)'}">
              <strong>${I18n.t('editor.question_num', {number: iss.qNum})}:</strong> ${escapeHtml(iss.msg)}
              <a href="javascript:void(0)" onclick="window.__jumpToQuestion(${iss.qNum - 1})" style="margin-left:6px;font-size:0.8rem">&rarr;</a>
            </li>
          `).join('')}
        </ul>
      `;
    }

    $('#modalValidation').hidden = false;
  }

  window.__jumpToQuestion = (idx) => {
    $('#modalValidation').hidden = true;
    state.currentIndex = idx;
    renderAll();
  };

  function markDirty() {
    setDirty(true);
  }

  function setDirty(isDirty) {
    state.isDirty = isDirty;
    const ind = $('#saveStatusIndicator');
    if (isDirty) {
      ind.textContent = I18n.t('editor.status_unsaved');
      ind.className = 'status-indicator status-dirty';
    } else {
      ind.textContent = I18n.t('editor.status_saved');
      ind.className = 'status-indicator status-saved';
    }
  }

  function showNotice(msg, type = 'info') {
    const el = $('#noticeBanner');
    el.hidden = false;
    el.className = `notice notice-${type}`;
    el.innerHTML = `<span>${escapeHtml(msg)}</span><button type="button" class="btn btn-sm btn-ghost" onclick="this.parentElement.hidden=true">✕</button>`;
  }

  function escapeHtml(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }
})();
</script>
</body>
</html>
