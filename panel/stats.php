<?php
declare(strict_types=1);

require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');

// ==============================================================================
// stats.php - Panel statystyk quizu
// Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
// ==============================================================================

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Content-Type: text/html; charset=UTF-8');

require_once __DIR__ . '/auth.php';
quiz_admin_require();

$baseDir = dirname(__DIR__);
$statDir = $baseDir . '/stat';
if (!is_dir($statDir)) {
    @mkdir($statDir, 0775, true);
}
$questionsDir = $baseDir . '/questions';
$confDir = $baseDir . '/config_files';

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }
}

function stats_get_active_config(string $confDir, string $baseDir): string {
    $activeJsonCandidates = [$confDir . '/active_config.json', $baseDir . '/active_config.json'];
    foreach ($activeJsonCandidates as $activeJson) {
        if (file_exists($activeJson)) {
            $raw = @file_get_contents($activeJson);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data['active_config'])) {
                    return basename((string)$data['active_config']);
                }
            }
        }
    }
    return 'quizz.conf';
}

$activeConfig = stats_get_active_config($confDir, $baseDir);
$activeSlug = preg_replace('/\.(conf|ini)$/i', '', $activeConfig);
$activeSlug = preg_replace('/^quizz_stats_?/i', '', $activeSlug);
$activeSlug = preg_replace('/^stats_?/i', '', $activeSlug);
$activeSlug = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $activeSlug));
if (!$activeSlug) $activeSlug = 'quizz';

// Pobierz listę wszystkich quizów posiadających statystyki w katalogu stat/ (lub fallback questions/)
$allQuizzes = [];
$statFiles = glob($statDir . '/*.stat') ?: [];
if (empty($statFiles)) {
    $statFiles = glob($questionsDir . '/*.stat') ?: [];
}
foreach ($statFiles as $sf) {
    $bn = basename($sf, '.stat');
    $slug = ($bn === 'quizz') ? 'quizz' : $bn;
    $allQuizzes[] = [
        'slug' => $slug,
        'title' => ucwords(str_replace(['_', '-'], ' ', $slug)),
        'statFile' => basename($sf),
        'isActive' => ($slug === $activeSlug || ($slug === 'quizz' && $activeSlug === 'quizz'))
    ];
}

$initialStats = [
    'allQuizzes' => $allQuizzes,
    'activeQuizSlug' => $activeSlug,
    'selectedQuizSlug' => $activeSlug
];
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(__t('stats.page_title', [], 'Statystyki quizu - Panel administratora')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></title>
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
  max-width: 1360px;
  margin: 0 auto;
  padding: 0 20px;
}

/* TOPBAR */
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

.topbar-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

header.topbar .topbar-actions .btn {
  font-weight: 700;
  border-radius: 4px;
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

header.topbar .topbar-actions .btn-warning {
  background: #d97706 !important;
  color: #ffffff !important;
  border: 1px solid #f59e0b !important;
}

header.topbar .topbar-actions .btn-warning:hover {
  background: #b45309 !important;
  color: #ffffff !important;
  border-color: #fbbf24 !important;
  box-shadow: 0 3px 8px rgba(0, 0, 0, 0.22) !important;
}

header.topbar .topbar-actions .btn-danger {
  background: #dc2626 !important;
  color: #ffffff !important;
  border: 1px solid #ef4444 !important;
}

header.topbar .topbar-actions .btn-danger:hover {
  background: #b91c1c !important;
  color: #ffffff !important;
  border-color: #f87171 !important;
  box-shadow: 0 3px 8px rgba(0, 0, 0, 0.22) !important;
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

/* BUTTONS */
.btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 14px;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  border: 1px solid transparent;
  text-decoration: none;
  background: #e2e8f0;
  color: var(--text);
  transition: all 0.15s ease;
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

/* HERO */
.hero {
  padding: 24px 0 16px 0;
}

.hero h2 {
  margin: 0 0 4px 0;
  font-size: 1.5rem;
  font-weight: 800;
  color: var(--brand);
}

.hero p {
  margin: 0;
  color: var(--muted);
  font-size: 0.92rem;
}

/* STATUS BANNER */
.status-bar {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 10px 16px;
  margin-bottom: 20px;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  justify-content: flex-start;
  gap: 4px;
  font-size: 0.85rem;
}

.status-indicator {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
}

.status-quiz-fullname {
  font-weight: 700;
  font-size: 0.95rem;
  color: var(--text);
  line-height: 1.35;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.status-meta {
  font-size: 0.82rem;
  line-height: 1.4;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.status-dot {
  width: 9px;
  height: 9px;
  background: var(--success);
  display: inline-block;
}

/* ASPECT SELECTOR TOOLBAR */
.aspect-toolbar {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 14px 18px;
  margin-bottom: 20px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.aspect-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;
}

.aspect-tabs {
  display: flex;
  gap: 0;
  border: 1px solid var(--line-strong);
  overflow: hidden;
}

.aspect-btn {
  padding: 6px 14px;
  background: #ffffff;
  border: none;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  color: var(--muted);
  border-right: 1px solid var(--line);
}
.aspect-btn:last-child {
  border-right: none;
}
.aspect-btn.active {
  background: var(--brand);
  color: #ffffff;
}

.live-pulse-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: #dcfce7;
  color: #15803d;
  border: 1px solid #86efac;
  padding: 2px 8px;
  font-size: 0.74rem;
  font-weight: 800;
  letter-spacing: 0.5px;
  text-transform: uppercase;
}
.live-pulse-dot {
  width: 8px;
  height: 8px;
  border-radius: 50% !important;
  background: #15803d;
  box-shadow: 0 0 0 0 rgba(21, 128, 61, 0.7);
  animation: live-pulse-anim 1.8s infinite;
}
@keyframes live-pulse-anim {
  0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(21, 128, 61, 0.7); }
  70% { transform: scale(1.1); box-shadow: 0 0 0 6px rgba(21, 128, 61, 0); }
  100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(21, 128, 61, 0); }
}
.progress-live {
  background: #e2e8f0;
  height: 7px;
  width: 100%;
  max-width: 140px;
  overflow: hidden;
  margin-top: 4px;
}
.progress-live-bar {
  background: #2563eb;
  height: 100%;
  transition: width 0.3s ease;
}

.filters-row {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.form-select, .form-input {
  padding: 6px 10px;
  border: 1px solid var(--line-strong);
  font-size: 0.84rem;
  background: #ffffff;
  color: var(--text);
  font-family: inherit;
}
.form-select:focus, .form-input:focus {
  outline: 2px solid var(--accent);
}

/* KPI METRIC CARDS */
.kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 14px;
  margin-bottom: 24px;
}

.kpi-card {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 16px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  border-top: 3px solid var(--brand);
  transition: transform 0.15s ease;
}

.kpi-card.kpi-accent { border-top-color: var(--accent); }
.kpi-card.kpi-success { border-top-color: var(--success); }
.kpi-card.kpi-warning { border-top-color: var(--warning); }
.kpi-card.kpi-danger { border-top-color: var(--danger); }

.kpi-label {
  font-size: 0.76rem;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--muted);
  letter-spacing: 0.04em;
}

.kpi-value {
  font-size: 1.85rem;
  font-weight: 900;
  color: var(--brand);
  font-family: var(--mono);
  margin: 4px 0 2px 0;
  line-height: 1.1;
}

.kpi-sub {
  font-size: 0.78rem;
  color: var(--muted);
  line-height: 1.3;
}

.progress-mini {
  width: 100%;
  height: 6px;
  background: #e2e8f0;
  margin-top: 8px;
  overflow: hidden;
}
.progress-mini-bar {
  height: 100%;
  background: var(--success);
}

/* CHARTS SECTION */
.charts-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(460px, 1fr));
  gap: 20px;
  margin-bottom: 24px;
}

@media (max-width: 768px) {
  .charts-grid {
    grid-template-columns: 1fr;
  }
}

.card {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 20px;
  margin-bottom: 24px;
}

.card-title {
  margin-top: 0;
  margin-bottom: 14px;
  font-size: 1.1rem;
  font-weight: 700;
  padding-bottom: 8px;
  border-bottom: 2px solid var(--brand);
  color: var(--brand);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.card-title-sub {
  font-size: 0.8rem;
  font-weight: normal;
  color: var(--muted);
}

/* GRADE FILTER TOOLBAR */
.grade-filter-toolbar {
  margin-bottom: 12px;
  padding: 8px 14px;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  border-left: 3px solid var(--brand);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
}

.grade-filter-group {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}

.grade-filter-label {
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--brand);
  white-space: nowrap;
}

.grade-filter-buttons {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

.grade-filter-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  font-size: 0.8rem;
  font-weight: 700;
  font-family: inherit;
  background: #ffffff;
  color: var(--text);
  border: 1px solid #cbd5e1;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  line-height: 1.3;
}

.grade-filter-btn:hover {
  background: #eff6ff;
  border-color: #93c5fd;
  color: var(--brand);
}

.grade-filter-btn:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 1px;
}

.grade-filter-btn.is-empty {
  opacity: 0.65;
}

.grade-filter-btn.is-empty:hover {
  opacity: 1;
}

.grade-filter-btn.active {
  background: var(--brand);
  color: #ffffff;
  border-color: var(--brand);
  opacity: 1;
}

.grade-filter-btn.active:hover {
  background: var(--brand-dark);
  border-color: var(--brand-dark);
  color: #ffffff;
}

.grade-filter-swatch {
  width: 9px;
  height: 9px;
  display: inline-block;
  flex-shrink: 0;
  border: 1px solid rgba(15, 23, 42, 0.2);
}

.grade-filter-btn.active .grade-filter-swatch {
  border-color: rgba(255, 255, 255, 0.85);
}

.grade-filter-value {
  font-family: var(--mono);
  font-weight: 800;
}

.grade-filter-btn[data-grade="all"] .grade-filter-value {
  font-family: inherit;
}

.grade-filter-count {
  display: inline-block;
  padding: 1px 6px;
  font-size: 0.72rem;
  font-weight: 700;
  font-family: var(--mono);
  background: #e2e8f0;
  color: var(--text);
  line-height: 1.25;
}

.grade-filter-btn.active .grade-filter-count {
  background: rgba(255, 255, 255, 0.22);
  color: #ffffff;
}

.grade-filter-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.btn-additional-questions {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 12px;
  font-size: 0.8rem;
  font-weight: 700;
  font-family: inherit;
  background: #1e3a8a;
  color: #ffffff;
  border: 1px solid #172554;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
  line-height: 1.3;
}

.btn-additional-questions:hover:not(:disabled) {
  background: #1d4ed8;
  border-color: #1e40af;
  color: #ffffff;
}

.btn-additional-questions:disabled {
  background: #e2e8f0;
  color: #64748b;
  border-color: #cbd5e1;
  cursor: not-allowed;
  opacity: 0.75;
}

#resultsTableBody tr[data-row-key] {
  cursor: pointer;
}

table.data-table tr.focused-row td {
  background: #fef9c3 !important;
}

table.data-table tr.focused-row:hover td {
  background: #fef08a !important;
}

table.data-table tr.focused-row td:first-child {
  border-left: 3px solid #d97706;
}

.badge-additional-session {
  background: #ede9fe;
  color: #5b21b6;
  border: 1px solid #c4b5fd;
  font-size: 0.7rem;
  font-weight: 700;
  padding: 1px 5px;
  margin-left: 4px;
}

.add-q-card {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-left: 4px solid var(--brand);
  padding: 14px 16px;
  margin-bottom: 14px;
}

.add-q-card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  padding-bottom: 8px;
  margin-bottom: 10px;
  border-bottom: 1px solid #e2e8f0;
}

.add-q-text {
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--text);
  margin-bottom: 10px;
  line-height: 1.45;
}

.add-q-options-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.add-q-opt-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  padding: 7px 10px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  cursor: pointer;
  font-size: 0.88rem;
  line-height: 1.4;
}

.add-q-opt-row:hover {
  background: #f8fafc;
}

.add-q-opt-row.is-correct {
  background: #f0fdf4;
  border-color: #86efac;
}

.add-q-opt-row.is-selected {
  outline: 2px solid #2563eb;
  outline-offset: -1px;
}

.add-q-opt-left {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  flex: 1;
}

.add-q-correct-pill {
  background: #dcfce7;
  color: #15803d;
  border: 1px solid #86efac;
  padding: 1px 6px;
  font-size: 0.72rem;
  font-weight: 700;
  white-space: nowrap;
}

.add-q-preview-bar {
  background: #eff6ff;
  border: 1px solid #93c5fd;
  padding: 12px 16px;
  margin-top: 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
}

.chart-container {
  position: relative;
  width: 100%;
  min-height: 260px;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* TABLES */
.table-wrap {
  overflow-x: auto;
  border: 1px solid var(--line);
  background: #ffffff;
}

table.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
  text-align: left;
}

table.data-table th {
  background: #f1f5f9;
  padding: 6px 8px;
  font-size: 0.8rem;
  font-weight: 700;
  border-bottom: 2px solid var(--line-strong);
  color: var(--muted);
  cursor: pointer;
  user-select: none;
  white-space: nowrap;
}
table.data-table th:hover {
  background: #e2e8f0;
  color: var(--text);
}

table.data-table th.sort-asc::after {
  content: " ▲";
  font-size: 0.72rem;
  color: var(--accent);
}
table.data-table th.sort-desc::after {
  content: " ▼";
  font-size: 0.72rem;
  color: var(--accent);
}

table.data-table td {
  padding: 4px 8px;
  border-bottom: 1px solid var(--line);
  vertical-align: middle;
  line-height: 1.25;
  white-space: nowrap;
}

table.data-table tr:hover td {
  background: #f8fafc;
}

table.data-table tr.selected-row td {
  background: #eff6ff !important;
}

table.data-table tr.selected-row:hover td {
  background: #dbeafe !important;
}

/* Zwijanie kolumn w szerokości (Column width collapse) */
.btn-col-toggle-width {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: 1px solid transparent;
  cursor: pointer;
  padding: 0 3px;
  margin-left: 4px;
  font-size: 0.72rem;
  color: var(--muted);
  opacity: 0.45;
  transition: opacity 0.15s, color 0.15s, background 0.15s;
  border-radius: 0 !important;
  vertical-align: middle;
  line-height: 1;
}
th:hover .btn-col-toggle-width {
  opacity: 1;
}
.btn-col-toggle-width:hover {
  color: #dc2626;
  background: #fee2e2;
  border-color: #fca5a5;
}

#resultsTable.col-collapse-id .col-id,
#resultsTable.col-collapse-finishedAt .col-finishedAt,
#resultsTable.col-collapse-quiz .col-quiz,
#resultsTable.col-collapse-student .col-student,
#resultsTable.col-collapse-studentId .col-studentId,
#resultsTable.col-collapse-group .col-group,
#resultsTable.col-collapse-points .col-points,
#resultsTable.col-collapse-percentage .col-percentage,
#resultsTable.col-collapse-grade .col-grade,
#resultsTable.col-collapse-durationSeconds .col-durationSeconds,
#resultsTable.col-collapse-correct .col-correct,
#resultsTable.col-collapse-ip .col-ip,
#resultsTable.col-collapse-repeatAttempt .col-repeatAttempt,
#resultsTable.col-collapse-actions .col-actions {
  display: none !important;
}

/* BADGES */
.badge {
  display: inline-block;
  padding: 1px 6px;
  font-size: 0.75rem;
  font-weight: 700;
  vertical-align: middle;
  line-height: 1.2;
}
.badge-grade {
  font-family: var(--mono);
  font-weight: 800;
  padding: 1px 6px;
}
.badge-grade-50 { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
.badge-grade-45 { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
.badge-grade-40 { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
.badge-grade-35 { background: #fef9c3; color: #854d0e; border: 1px solid #fde047; }
.badge-grade-30 { background: #fef08a; color: #854d0e; border: 1px solid #facc15; }
.badge-grade-20 { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }

.badge-pass { background: var(--success-bg); color: var(--success); border: 1px solid #bbf7d0; }
.badge-fail { background: var(--danger-bg); color: var(--danger); border: 1px solid #fecaca; }
.badge-repeat { background: var(--warning-bg); color: var(--warning); border: 1px solid #fde68a; }

/* BADGES TYPU PYTANIA (zbieżne z edytorem) */
.q-badge {
  display: inline-block;
  padding: 2px 7px;
  font-size: 0.73rem;
  font-weight: 700;
  text-transform: none;
  border-radius: 0 !important;
  line-height: 1.3;
}
.q-badge-single {
  background: #e0f2fe !important;
  color: #0369a1 !important;
  border: 1px solid #bae6fd !important;
}
.q-badge-multi {
  background: #fef3c7 !important;
  color: #b45309 !important;
  border: 1px solid #fde68a !important;
}
.q-badge-open {
  background: #ede9fe !important;
  color: #6d28d9 !important;
  border: 1px solid #c4b5fd !important;
}
.q-badge-unchecked {
  background: #fee2e2 !important;
  color: #b91c1c !important;
  border: 1px solid #f87171 !important;
  font-weight: 800;
  letter-spacing: 0.2px;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  font-size: 0.74rem;
  border-radius: 0 !important;
}
.q-badge-checked {
  background: #dcfce7 !important;
  color: #15803d !important;
  border: 1px solid #86efac !important;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  font-size: 0.74rem;
  border-radius: 0 !important;
}

/* MODAL */
.modal {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.65);
  display: grid;
  place-items: center;
  z-index: 1000;
  padding: 20px;
}

.modal[hidden] {
  display: none !important;
}

.modal-panel {
  background: #ffffff;
  border: 2px solid var(--brand);
  width: 100%;
  max-width: 1040px;
  max-height: 90vh;
  display: flex;
  flex-direction: column;
}

.modal-header {
  padding: 12px 18px;
  background: var(--brand);
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.modal-header h3 {
  margin: 0;
  font-size: 1rem;
}

.modal-toolbar {
  padding: 8px 16px;
  background: #f1f5f9;
  border-bottom: 1px solid var(--line);
  display: flex;
  gap: 10px;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
}

.modal-body {
  padding: 20px;
  overflow-y: auto;
  background: #f8fafc;
  color: var(--text);
  line-height: 1.5;
}

.modal-raw-body {
  padding: 16px;
  overflow-y: auto;
  font-family: var(--mono);
  font-size: 0.82rem;
  background: #0f172a;
  color: #f8fafc;
  white-space: pre-wrap;
  line-height: 1.45;
  display: none;
}

.modal-footer {
  padding: 10px 16px;
  border-top: 1px solid var(--line);
  background: #ffffff;
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  align-items: center;
}

/* ARKUSZ EGZAMINACYJNY (DO PODGLĄDU I DRUKU PDF) */
.exam-paper {
  background: #ffffff;
  border: 1px solid var(--line);
  padding: 28px;
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
}

.exam-header {
  border-bottom: 2px solid var(--brand);
  padding-bottom: 16px;
  margin-bottom: 20px;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 20px;
}

.exam-title-box h1 {
  margin: 0 0 4px 0;
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--brand);
  letter-spacing: -0.3px;
}
.exam-title-box p {
  margin: 0;
  font-size: 0.88rem;
  color: var(--muted);
}

.exam-meta-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 12px;
  background: #f8fafc;
  border: 1px solid var(--line);
  padding: 14px 18px;
  margin-bottom: 20px;
}

.exam-meta-item {
  font-size: 0.85rem;
}
.exam-meta-label {
  font-size: 0.72rem;
  text-transform: uppercase;
  font-weight: 700;
  color: var(--muted);
  display: block;
  margin-bottom: 2px;
}
.exam-meta-val {
  font-weight: 700;
  color: var(--text);
}

.exam-kpi-bar {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 10px;
  margin-bottom: 24px;
}

.exam-kpi-box {
  background: #ffffff;
  border: 2px solid var(--line);
  padding: 10px 14px;
  text-align: center;
}
.exam-kpi-box.is-pass {
  border-color: #86efac;
  background: #f0fdf4;
}
.exam-kpi-box.is-fail {
  border-color: #fca5a5;
  background: #fef2f2;
}
.exam-kpi-box .exam-kpi-num {
  font-size: 1.35rem;
  font-weight: 900;
  line-height: 1.2;
}
.exam-kpi-box .exam-kpi-lbl {
  font-size: 0.72rem;
  text-transform: uppercase;
  font-weight: 700;
  color: var(--muted);
}

.exam-q-box {
  background: #ffffff;
  border: 1px solid var(--line);
  margin-bottom: 16px;
  padding: 16px;
  break-inside: avoid;
  page-break-inside: avoid;
}
.exam-q-box.q-correct,
.exam-q-box.exam-q-correct {
  border-left: 5px solid var(--success) !important;
}
.exam-q-box.q-wrong,
.exam-q-box.exam-q-wrong {
  border-left: 5px solid var(--danger) !important;
}
.exam-q-box.exam-q-partial {
  border-left: 5px solid #d97706 !important;
}
.exam-q-box.q-unanswered {
  border-left: 5px solid #94a3b8 !important;
}
.exam-q-box.exam-q-open {
  border-left: 5px solid #8b5cf6 !important;
}
.exam-q-box.exam-q-open.exam-q-unchecked {
  border-left: 6px solid #dc2626 !important;
  background: #fee2e2 !important;
  border: 1px solid #ef4444 !important;
}
.exam-q-box.exam-q-open.exam-q-checked {
  border-left: 6px solid #16a34a !important;
  background: #f0fdf4 !important;
  border: 1px solid #86efac !important;
}

.exam-q-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 0.82rem;
  margin-bottom: 8px;
  padding-bottom: 6px;
  border-bottom: 1px dashed var(--line);
}
.exam-q-title {
  font-weight: 700;
  font-size: 0.95rem;
  margin-bottom: 12px;
  color: var(--text);
  line-height: 1.45;
}

.exam-options-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.exam-opt {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 8px 12px;
  font-size: 0.86rem;
  border: 1px solid var(--line);
  background: #ffffff;
}

.exam-opt.student-correct {
  background: #dcfce7 !important;
  border-color: #86efac !important;
  font-weight: 600;
}
.exam-opt.student-wrong {
  background: #fee2e2 !important;
  border-color: #fca5a5 !important;
  font-weight: 600;
}
.exam-opt.correct-key {
  border: 2px solid #22c55e !important;
  font-weight: 600;
}

.exam-opt-badge {
  font-size: 0.7rem;
  font-weight: 800;
  text-transform: uppercase;
  padding: 2px 6px;
  margin-left: auto;
  white-space: nowrap;
}
.badge-opt-ok { background: #15803d; color: #ffffff; }
.badge-opt-err { background: #b91c1c; color: #ffffff; }
.badge-opt-ans { background: #2563eb; color: #ffffff; }

.exam-signature-box {
  display: none;
  margin-top: 40px;
  padding-top: 20px;
  border-top: 2px dashed #94a3b8;
}

/* FOOTER */
footer.footer {
  background: #0f172a;
  color: #94a3b8;
  padding: 16px 0;
  font-size: 0.8rem;
  text-align: center;
  margin-top: 36px;
}
footer.footer a,
footer.footer a:hover {
  color: inherit;
  text-decoration: none;
}

/* PRINT STYLES DLA WYDRUKU PDF */
@media print {
  @page {
    size: A4 portrait;
    margin: 10mm 10mm 12mm 10mm;
  }
  
  /* Ukryj elementy nawigacji, toolbarów i przycisków */
  header.topbar,
  .aspect-toolbar,
  .status-bar,
  .topbar-actions,
  .bulk-toolbar,
  .col-chk,
  th.col-chk,
  td.col-chk,
  footer.footer,
  .modal-header,
  .modal-toolbar,
  .modal-footer,
  .no-print,
  button,
  .btn,
  input,
  select {
    display: none !important;
  }

  body {
    background: #ffffff !important;
    color: #000000 !important;
    font-size: 10pt !important;
  }

  /* TRYB 1: Druk raportu zbiorczego panelu statystyk (gdy modal jest ZAMKNIĘTY) */
  body:not(.modal-open) #summaryModal {
    display: none !important;
  }

  body:not(.modal-open) .wrap {
    max-width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
  }

  body:not(.modal-open) .hero,
  body:not(.modal-open) .kpi-grid,
  body:not(.modal-open) .charts-grid,
  body:not(.modal-open) #studentsSection,
  body:not(.modal-open) #ipsSection {
    display: block !important;
    background: #ffffff !important;
    box-shadow: none !important;
    border: 1px solid #cbd5e1 !important;
    margin-bottom: 14px !important;
    break-inside: avoid;
    page-break-inside: avoid;
  }

  body:not(.modal-open) .kpi-grid {
    display: grid !important;
    grid-template-columns: repeat(4, 1fr) !important;
    gap: 8px !important;
  }

  body:not(.modal-open) .charts-grid {
    display: grid !important;
    grid-template-columns: 1fr 1fr !important;
    gap: 12px !important;
  }

  body:not(.modal-open) .card {
    border: 1px solid #cbd5e1 !important;
    box-shadow: none !important;
    padding: 12px !important;
  }

  body:not(.modal-open) .table-wrap {
    overflow: visible !important;
  }

  body:not(.modal-open) .data-table {
    width: 100% !important;
    border-collapse: collapse !important;
  }

  body:not(.modal-open) .data-table th,
  body:not(.modal-open) .data-table td {
    border: 1px solid #cbd5e1 !important;
    padding: 4px 6px !important;
    font-size: 8.5pt !important;
    color: #000000 !important;
  }

  body:not(.modal-open) .badge {
    border: 1px solid #94a3b8 !important;
    color: #000000 !important;
    background: transparent !important;
  }

  /* TRYB 2: Druk pojedynczej lub wielu prac studentów (gdy modal jest OTWARTY) */
  body.modal-open .hero,
  body.modal-open .kpi-grid,
  body.modal-open .charts-grid,
  body.modal-open #studentsSection,
  body.modal-open #ipsSection {
    display: none !important;
  }

  /* Only the exam paper modal is printed - the grading and batch-progress
     modals must never be appended after the paper signature. */
  body.modal-open .wrap {
    display: none !important;
  }

  body.modal-open .modal {
    display: none !important;
  }

  body.modal-open #summaryModal {
    position: static !important;
    inset: auto !important;
    background: #ffffff !important;
    display: block !important;
    padding: 0 !important;
    margin: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    z-index: 1 !important;
  }

  /* Always print the exam paper (with the signature block last), never the raw view. */
  body.modal-open #summaryModal #modalPaperContainer {
    display: block !important;
  }

  body.modal-open #summaryModal #modalRawContent {
    display: none !important;
  }

  body.modal-open .modal-panel {
    border: none !important;
    box-shadow: none !important;
    max-width: 100% !important;
    max-height: none !important;
    height: auto !important;
    overflow: visible !important;
    padding: 0 !important;
    margin: 0 !important;
  }

  body.modal-open .modal-body {
    padding: 0 !important;
    background: #ffffff !important;
    overflow: visible !important;
    max-height: none !important;
  }

  .exam-paper {
    border: none !important;
    box-shadow: none !important;
    padding: 0 !important;
    margin: 0 !important;
    page-break-inside: auto;
  }

  /* Wymuszenie nowej strony PDF dla każdego arkusza egzaminacyjnego */
  .exam-paper-page-break {
    page-break-before: always !important;
    break-before: page !important;
    display: block !important;
    height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    border: none !important;
    visibility: hidden !important;
  }

  .exam-section-block {
    break-inside: avoid !important;
    page-break-inside: avoid !important;
  }

  .exam-q-box {
    break-inside: avoid !important;
    page-break-inside: avoid !important;
    border: 1px solid #cbd5e1 !important;
    margin-bottom: 10px !important;
    padding: 8px 12px !important;
  }

  .exam-signature-box {
    display: flex !important;
    justify-content: space-between;
    align-items: flex-end;
    margin-top: 24px;
    padding-top: 14px;
    break-inside: avoid !important;
    page-break-inside: avoid !important;
  }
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

/* Keep wrapped non-EN topbar button rows right-aligned and readable */
html:not([lang="en"]) header.topbar .topbar-actions > div {
  justify-content: flex-end;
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
  window.__INITIAL_STATS__ = <?= json_encode($initialStats, JSON_UNESCAPED_UNICODE) ?>;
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
        <h1 class="brand-title" id="topSubject"><?= htmlspecialchars(__t('stats.brand_title')) ?></h1>
        <small class="brand-version" id="topVersion"><?= htmlspecialchars(__t('common.admin_panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></small>
      </div>
    </div>
    <div class="topbar-actions" style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
      <!-- Linia 1: Język, Nawigacja i wczytywanie lokalne -->
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
        <a href="configurator.php" class="btn btn-nav btn-nav-configurator"><?= htmlspecialchars(__t('nav.configurator')) ?></a>
        <a href="edit.php" class="btn btn-nav btn-nav-editor"><?= htmlspecialchars(__t('nav.editor')) ?></a>
        <a href="stats.php" class="btn btn-nav btn-nav-stats"><?= htmlspecialchars(__t('nav.stats')) ?></a>
        <a href="convert.php" class="btn btn-nav btn-nav-converter"><?= htmlspecialchars(__t('nav.converter')) ?></a>
        <a href="../qlist/qlist.php" class="btn btn-nav btn-nav-qlist"><?= htmlspecialchars(__t('nav.question_list')) ?></a>
        <a href="../quizz.php" target="_blank" class="btn btn-nav btn-nav-quiz"><?= htmlspecialchars(__t('nav.run_quiz')) ?> ↗</a>
        <a href="logout.php" class="btn btn-logout" title="<?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?>"><?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?></a>
        <label class="btn btn-ghost" style="cursor:pointer" title="<?= htmlspecialchars(__t('stats.load_local_stat_title', [], 'Load local statistics file (*.stat or *.json)')) ?>">
          <?= htmlspecialchars(__t('stats.load_disk_stat')) ?>
          <input type="file" id="localFileInput" accept=".stat,.json,.txt,.log" style="display:none">
        </label>
      </div>

      <!-- Linia 2: Wybór quizu, odświeżanie, wybiórczy reset, globalny reset -->
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <div style="display:flex;align-items:center;gap:6px;background:rgba(255,255,255,0.15);padding:3px 8px;border:1px solid rgba(255,255,255,0.3)">
          <span style="font-size:0.75rem;font-weight:700;text-transform:uppercase;color:#ffffff;letter-spacing:0.5px"><?= htmlspecialchars(__t('stats.select_quiz_label')) ?></span>
          <select id="selectQuizStats" class="form-select" style="min-width:280px;font-weight:600;padding:4px 8px;border-radius:0 !important;background:#ffffff;color:#0f172a" title="<?= htmlspecialchars(__t('stats.select_quiz_title', [], 'Select quiz for statistics analysis (default: active)')) ?>">
            <option value=""><?= htmlspecialchars(__t('stats.loading_quizzes', [], 'Loading quizzes (default: active)...')) ?></option>
          </select>
        </div>
        <button type="button" class="btn btn-primary" id="btnRefresh" style="border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_refresh_title', [], 'Fetch freshest data from server')) ?>"><?= htmlspecialchars(__t('common.refresh')) ?></button>
        <button type="button" class="btn btn-warning" id="btnResetSelectedQuiz" style="border-radius:0 !important;font-weight:700;background:#d97706;border-color:#b45309;color:#ffffff" title="<?= htmlspecialchars(__t('stats.btn_reset_quiz_title', [], 'Clear statistics, test logs and IP registry for selected quiz')) ?>"><?= htmlspecialchars(__t('stats.reset_selected_quiz')) ?></button>
        <button type="button" class="btn btn-danger" id="btnResetAllStats" style="border-radius:0 !important;font-weight:700;background:#dc2626;border-color:#b91c1c;color:#ffffff" title="<?= htmlspecialchars(__t('stats.btn_reset_all_title', [], 'Clear statistics, logs and IP registry for ALL quizzes at once (question pool intact)')) ?>"><?= htmlspecialchars(__t('stats.reset_all_stats')) ?></button>
      </div>
    </div>
  </div>
</header>

<main class="wrap">
  <div class="hero">
    <h2><?= htmlspecialchars(__t('stats.hero_title')) ?></h2>
    <p><?= htmlspecialchars(__t('stats.hero_desc')) ?></p>
  </div>

  <!-- Pasek stanu pliku i synchronizacji -->
  <div class="status-bar">
    <div class="status-indicator">
      <span class="status-dot" id="statusDot"></span>
      <span id="statusText"><?= htmlspecialchars(__t('stats.loading_data')) ?></span>
    </div>
    <div class="status-quiz-fullname" id="lblQuizFullName">-</div>
    <div class="status-meta" style="color:var(--muted)" id="statusMeta">
      <?= htmlspecialchars(__t('stats.analyzed_quiz', [], 'Analizowany quiz:')) ?> <strong id="lblActiveQuiz" style="color:var(--primary)">-</strong> | <?= htmlspecialchars(__t('common.active_config')) ?>: <strong id="lblConfigName">-</strong> | <?= htmlspecialchars(__t('stats.stats_file', [], 'Plik statystyk (JSON):')) ?> <strong id="lblFileName">-</strong> | <?= htmlspecialchars(__t('stats.last_update', [], 'Ostatnia aktualizacja:')) ?> <span id="lblLastUpdate">-</span>
    </div>
  </div>

  <!-- Pasek sterowania aspektem i filtrami -->
  <div class="aspect-toolbar">
    <div class="aspect-row">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span style="font-weight:700;font-size:0.82rem;text-transform:uppercase;color:var(--muted)"><?= htmlspecialchars(__t('stats.aspect_title')) ?></span>
        <div class="aspect-tabs">
          <button type="button" class="aspect-btn active" data-aspect="all"><?= htmlspecialchars(__t('stats.aspect_all')) ?></button>
          <button type="button" class="aspect-btn" data-aspect="live">
            <span class="live-pulse-dot" style="display:inline-block;margin-right:4px"></span>
            <?= htmlspecialchars(__t('stats.aspect_live')) ?>
            <span class="badge" id="liveBadgeAspectCount" style="margin-left:4px;background:#15803d;color:#ffffff;padding:1px 6px;border-radius:10px;font-size:0.72rem;font-weight:700">0</span>
          </button>
          <button type="button" class="aspect-btn" data-aspect="points"><?= htmlspecialchars(__t('stats.aspect_points')) ?></button>
          <button type="button" class="aspect-btn" data-aspect="percentage"><?= htmlspecialchars(__t('stats.aspect_percentage')) ?></button>
          <button type="button" class="aspect-btn" data-aspect="grades"><?= htmlspecialchars(__t('stats.aspect_grades')) ?></button>
          <button type="button" class="aspect-btn" data-aspect="duration"><?= htmlspecialchars(__t('stats.aspect_duration')) ?></button>
          <button type="button" class="aspect-btn" data-aspect="ips"><?= htmlspecialchars(__t('stats.aspect_ips')) ?></button>
        </div>
      </div>

      <div style="display:flex;gap:8px">
        <button type="button" class="btn btn-sm btn-primary" id="btnDownloadJson" title="<?= htmlspecialchars(__t('stats.btn_download_json_title', [], 'Download complete statistics in JSON format')) ?>">JSON</button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnExportCsv" title="<?= htmlspecialchars(__t('stats.btn_export_csv_title', [], 'Export results table to CSV file')) ?>">CSV</button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnPrint" title="<?= htmlspecialchars(__t('stats.print_report_title', [], 'Print report or save to PDF')) ?>"><?= htmlspecialchars(__t('stats.btn_print_pdf', [], 'Print / PDF')) ?></button>
      </div>
    </div>

    <div class="filters-row">
      <label style="font-size:0.82rem;font-weight:600;display:flex;align-items:center;gap:6px">
        <?= htmlspecialchars(__t('stats.th_group', [], 'Group')) ?>:
        <select id="filterGroup" class="form-select">
          <option value="all"><?= htmlspecialchars(__t('stats.filter_all_groups')) ?></option>
        </select>
      </label>

      <label style="font-size:0.82rem;font-weight:600;display:flex;align-items:center;gap:6px">
        <?= htmlspecialchars(__t('stats.filter_passing_label', [], 'Status:')) ?>
        <select id="filterStatus" class="form-select">
          <option value="all"><?= htmlspecialchars(__t('stats.filter_all_students')) ?></option>
          <option value="unchecked"><?= htmlspecialchars(__t('stats.filter_unchecked_open', [], 'Requires manual grading (open)')) ?></option>
          <option value="passed"><?= htmlspecialchars(__t('stats.filter_passed_only')) ?></option>
          <option value="failed"><?= htmlspecialchars(__t('stats.filter_failed_only')) ?></option>
          <option value="repeat"><?= htmlspecialchars(__t('stats.filter_repeat_only')) ?></option>
        </select>
      </label>

      <div style="flex:1 1 240px;display:flex;align-items:center;gap:6px">
        <input type="text" id="searchInput" class="form-input" style="width:100%" placeholder="<?= htmlspecialchars(__t('stats.search_placeholder')) ?>">
      </div>
    </div>
  </div>

  <!-- KAFELKI METRYK KLUCZOWYCH (KPI) -->
  <div class="kpi-grid" id="kpiGrid">
    <div class="kpi-card kpi-accent">
      <div class="kpi-label"><?= htmlspecialchars(__t('stats.total_attempts')) ?></div>
      <div class="kpi-value" id="kpiTotalTests">0</div>
      <div class="kpi-sub" id="kpiUniqueStudents"><?= htmlspecialchars(__t('stats.unique_students_count', ['count' => 0])) ?></div>
    </div>

    <div class="kpi-card kpi-success">
      <div class="kpi-label"><?= htmlspecialchars(__t('stats.pass_rate')) ?></div>
      <div class="kpi-value" id="kpiPassRate">0%</div>
      <div class="kpi-sub" id="kpiPassCounts"><?= htmlspecialchars(__t('stats.pass_counts_summary', ['passed' => 0, 'failed' => 0], '0 passed / 0 failed')) ?></div>
      <div class="progress-mini"><div class="progress-mini-bar" id="kpiPassBar" style="width:0%"></div></div>
    </div>

    <div class="kpi-card">
      <div class="kpi-label" id="lblMean"><?= htmlspecialchars(__t('stats.mean_score')) ?></div>
      <div class="kpi-value" id="kpiMean">0.0</div>
      <div class="kpi-sub" id="kpiMeanSub"><?= htmlspecialchars(__t('stats.kpi_mean_sub_full', ['grade' => '-', 'time' => '-'], 'Grades: - | Time: -')) ?></div>
    </div>

    <div class="kpi-card">
      <div class="kpi-label" id="lblMedian"><?= htmlspecialchars(__t('stats.kpi_median')) ?></div>
      <div class="kpi-value" id="kpiMedian">0.0</div>
      <div class="kpi-sub" id="kpiMedianSub"><?= htmlspecialchars(__t('stats.kpi_median_sub_full', ['grade' => '-', 'time' => '-'], 'Grades: - | Time: -')) ?></div>
    </div>

    <div class="kpi-card kpi-success">
      <div class="kpi-label" id="lblMax"><?= htmlspecialchars(__t('stats.lbl_max_pct', [], 'Maximum (%)')) ?></div>
      <div class="kpi-value" id="kpiMax">0.0</div>
      <div class="kpi-sub" id="kpiMaxSub"><?= htmlspecialchars(__t('stats.highest_score')) ?></div>
    </div>

    <div class="kpi-card kpi-danger">
      <div class="kpi-label" id="lblMin"><?= htmlspecialchars(__t('stats.lbl_min_pct', [], 'Minimum (%)')) ?></div>
      <div class="kpi-value" id="kpiMin">0.0</div>
      <div class="kpi-sub" id="kpiMinSub"><?= htmlspecialchars(__t('stats.lowest_score')) ?></div>
    </div>
  </div>

  <!-- SEKCJA: AKTUALNIE TRWAJĄCE SESJE QUIZÓW (LIVE) -->
  <div class="card" id="liveSessionsSection" style="margin-bottom:24px;border:1px solid #86efac;background:#ffffff">
    <div class="card-title" style="border-bottom:1px solid #bbf7d0;background:#f0fdf4;padding:10px 16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <div class="live-pulse-badge">
          <span class="live-pulse-dot"></span>
          <span><?= htmlspecialchars(__t('stats.live_badge')) ?></span>
          <span id="liveActiveCountBadge" style="background:#15803d;color:#ffffff;padding:1px 7px;border-radius:8px;font-size:0.72rem;margin-left:2px">0</span>
        </div>
        <span style="font-weight:700;font-size:1rem;color:var(--text)"><?= htmlspecialchars(__t('stats.live_sessions_title')) ?></span>
        <span class="card-title-sub" style="color:var(--muted);font-size:0.8rem"><?= htmlspecialchars(__t('stats.live_sessions_desc')) ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap" class="no-print">
        <label style="font-size:0.8rem;font-weight:600;display:flex;align-items:center;gap:6px;cursor:pointer;user-select:none;color:var(--muted)">
          <input type="checkbox" id="chkAutoRefreshLive" checked style="accent-color:var(--success)">
          <?= htmlspecialchars(__t('stats.auto_refresh_label')) ?>
        </label>
        <button type="button" class="btn btn-sm btn-outline" id="btnRefreshLiveSessions" style="font-size:0.8rem;padding:4px 10px;border-color:#86efac;color:#15803d;font-weight:600;background:#ffffff;display:flex;align-items:center;gap:5px" title="<?= htmlspecialchars(__t('stats.refresh_now')) ?>">
          🔄 <?= htmlspecialchars(__t('common.refresh')) ?>
        </button>
      </div>
    </div>

    <div class="table-wrap">
      <table class="data-table" id="liveSessionsTable">
        <thead>
          <tr>
            <th style="width:40px;text-align:center">#</th>
            <th><?= htmlspecialchars(__t('stats.col_student')) ?></th>
            <th><?= htmlspecialchars(__t('stats.col_id')) ?></th>
            <th><?= htmlspecialchars(__t('stats.col_group')) ?></th>
            <th><?= htmlspecialchars(__t('stats.th_quiz', [], 'Quiz')) ?></th>
            <th><?= htmlspecialchars(__t('stats.col_ip')) ?></th>
            <th><?= htmlspecialchars(__t('stats.col_started_at')) ?></th>
            <th><?= htmlspecialchars(__t('stats.col_elapsed_time')) ?></th>
            <th style="min-width:160px"><?= htmlspecialchars(__t('stats.col_progress')) ?></th>
            <th style="min-width:140px"><?= htmlspecialchars(__t('stats.col_last_ping')) ?></th>
          </tr>
        </thead>
        <tbody id="liveSessionsTableBody">
          <tr><td colspan="10" style="text-align:center;padding:20px;color:var(--muted)"><?= htmlspecialchars(__t('stats.no_active_sessions')) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- SEKCJA WYKRESÓW GRAFICZNYCH -->
  <div class="charts-grid" id="chartsSection">
    <!-- Wykres 1: Rozkład ocen (Donut Chart) -->
    <div class="card" style="margin-bottom:0">
      <div class="card-title">
        <span><?= htmlspecialchars(__t('stats.grades_distribution')) ?></span>
        <span class="card-title-sub" id="chartGradesSub"><?= htmlspecialchars(__t('stats.donut_sub')) ?></span>
      </div>
      <div class="chart-container" id="donutContainer">
        <!-- Generowany dynamicznie SVG -->
      </div>
      <div id="donutLegend" style="margin-top:14px;display:flex;justify-content:center;gap:12px;flex-wrap:wrap;font-size:0.8rem"></div>
    </div>

    <!-- Wykres 2: Rozkład wyników (Bar Chart) -->
    <div class="card" style="margin-bottom:0">
      <div class="card-title">
        <span id="barChartTitle"><?= htmlspecialchars(__t('stats.percentage_dist')) ?></span>
        <div style="display:flex;gap:6px">
          <select id="barChartMetricSelect" class="form-select" style="font-size:0.78rem;padding:2px 6px">
            <option value="percentage"><?= htmlspecialchars(__t('stats.opt_percentages')) ?></option>
            <option value="files"><?= htmlspecialchars(__t('stats.opt_files')) ?></option>
            <option value="grades"><?= htmlspecialchars(__t('stats.opt_grades', [], 'Number of grades')) ?></option>
            <option value="duration"><?= htmlspecialchars(__t('stats.opt_duration')) ?></option>
            <option value="modules"><?= htmlspecialchars(__t('stats.opt_modules')) ?></option>
          </select>
        </div>
      </div>
      <div class="chart-container" id="barContainer">
        <!-- Generowany dynamicznie SVG -->
      </div>
    </div>
  </div>

  <!-- SEKCJA DODATKOWYCH ANALIZ PORÓWNAWCZYCH -->
  <div id="comparisonSection" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(420px, 1fr));gap:20px;margin-bottom:24px">
    <!-- Porównanie 1: Grupy studenckie -->
    <div class="card" style="margin-bottom:0">
      <div class="card-title">
        <div>
          <span><?= htmlspecialchars(__t('stats.group_comparison')) ?></span>
          <span class="card-title-sub"><?= htmlspecialchars(__t('stats.group_comparison_sub')) ?></span>
        </div>
      </div>
      <div class="table-wrap" style="max-height:280px;overflow-y:auto">
        <table class="table" style="font-size:0.84rem">
          <thead>
            <tr>
              <th><?= htmlspecialchars(__t('stats.th_group', [], 'Group')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_attempts')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_avg_percent')) ?></th>
              <th style="width:130px;text-align:center"><?= htmlspecialchars(__t('stats.th_pass_rate')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_avg_time')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_mode', [], 'Mode')) ?></th>
            </tr>
          </thead>
          <tbody id="groupsComparisonBody">
            <tr><td colspan="6" style="text-align:center;padding:16px;color:var(--muted)"><?= htmlspecialchars(__t('stats.no_data', [], 'No data')) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Porównanie 2: Korelacja czasu do wyników -->
    <div class="card" style="margin-bottom:0">
      <div class="card-title">
        <div>
          <span><?= htmlspecialchars(__t('stats.time_analysis')) ?></span>
          <span class="card-title-sub"><?= htmlspecialchars(__t('stats.time_analysis_sub')) ?></span>
        </div>
      </div>
      <div class="table-wrap" style="max-height:280px;overflow-y:auto">
        <table class="table" style="font-size:0.84rem">
          <thead>
            <tr>
              <th><?= htmlspecialchars(__t('stats.th_time_range')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_attempts')) ?></th>
              <th style="text-align:center"><?= htmlspecialchars(__t('stats.th_avg_percent')) ?></th>
              <th style="width:120px;text-align:center"><?= htmlspecialchars(__t('stats.th_pass_rate', [], 'Pass rate')) ?></th>
              <th><?= htmlspecialchars(__t('stats.th_didactic_conclusion', [], 'Didactic conclusion')) ?></th>
            </tr>
          </thead>
          <tbody id="timeCorrelationBody">
            <tr><td colspan="5" style="text-align:center;padding:16px;color:var(--muted)"><?= htmlspecialchars(__t('common.no_data', [], 'No data')) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TABELA WYNIKÓW STUDENTÓW -->
  <div class="card" id="studentsSection">
    <div class="card-title">
      <div>
        <span><?= htmlspecialchars(__t('stats.student_results_title')) ?></span>
        <span class="card-title-sub" id="tableCountSub"><?= htmlspecialchars(__t('stats.entries_count', ['count' => 0], '(0 entries)')) ?></span>
      </div>
      <div style="font-size:0.8rem;font-weight:normal;color:var(--muted)">
        <?= htmlspecialchars(__t('stats.sort_help')) ?>
      </div>
    </div>

    <!-- Grade scale (grade -> threshold) of the currently selected quiz -->
    <div class="grade-scale-box no-print" id="gradeScaleBox" style="margin-bottom:12px;padding:8px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:0 !important;display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:0.85rem">
      <span style="font-weight:700;color:var(--brand)"><?= htmlspecialchars(__t('stats.grade_scale_label', [], 'Grade scale:')) ?></span>
      <span id="gradeScaleValues" style="font-family:var(--mono);color:var(--text)">&mdash;</span>
    </div>

    <!-- Pasek akcji masowych dla zaznaczonych podejść -->
    <div class="bulk-toolbar no-print" id="bulkToolbar" style="margin-bottom:12px;padding:8px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:0 !important;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
      <div style="display:flex;align-items:center;gap:10px;font-size:0.85rem">
        <span style="font-weight:700;color:var(--brand)"><?= htmlspecialchars(__t('stats.selected_count', [], 'Wybrano pozycji:')) ?> <span id="selectedCountBadge" style="background:#2563eb;color:#ffffff;padding:2px 8px;border-radius:0 !important;font-size:0.8rem;font-family:var(--mono)">0</span></span>
        <button type="button" class="btn btn-sm btn-ghost" id="btnSelectAllFiltered" style="font-size:0.75rem;padding:3px 8px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_select_visible_title', [], 'Zaznacz wszystkie widoczne pozycje')) ?>"><?= htmlspecialchars(__t('stats.btn_select_visible', [], 'Zaznacz widoczne')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnClearSelection" style="font-size:0.75rem;padding:3px 8px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_deselect_all_title', [], 'Odznacz wszystkie pozycje')) ?>"><?= htmlspecialchars(__t('stats.btn_deselect_all', [], 'Odznacz wszystkie')) ?></button>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <!-- Przycisk i menu zwijania kolumn w szerokości -->
        <div class="dropdown-columns" style="position:relative;display:inline-block">
          <button type="button" class="btn btn-sm btn-ghost" id="btnToggleColumnsMenu" style="font-size:0.8rem;padding:4px 10px;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important;display:flex;align-items:center;gap:6px;font-weight:600" title="<?= htmlspecialchars(__t('stats.btn_columns_title', [], 'Manage view and column widths')) ?>">
            <span>👁️ <?= htmlspecialchars(__t('stats.btn_columns', [], 'Kolumny')) ?></span>
            <span id="columnsVisibleCountBadge" style="background:#e2e8f0;color:var(--text);padding:1px 5px;font-size:0.72rem;font-weight:700">14/14</span>
            <span style="font-size:0.7rem">▼</span>
          </button>
          <div id="columnsDropdownMenu" class="dropdown-menu-custom no-print" style="display:none;position:absolute;top:100%;right:0;z-index:200;min-width:240px;background:#ffffff;border:1px solid #cbd5e1;box-shadow:0 4px 14px rgba(0,0,0,0.15);padding:8px;margin-top:4px">
            <div style="display:flex;align-items:center;justify-content:space-between;padding-bottom:6px;margin-bottom:6px;border-bottom:1px solid var(--line);font-size:0.75rem;font-weight:700;color:var(--muted)">
              <span><?= htmlspecialchars(__t('stats.btn_columns', [], 'Kolumny')) ?></span>
              <button type="button" class="btn btn-sm btn-ghost" id="btnShowAllColumns" style="padding:1px 6px;font-size:0.72rem;border-radius:0 !important"><?= htmlspecialchars(__t('stats.show_all_cols', [], 'Show all')) ?></button>
            </div>
            <div id="columnsCheckboxList" style="display:flex;flex-direction:column;gap:5px;max-height:300px;overflow-y:auto;font-size:0.8rem"></div>
          </div>
        </div>

        <div style="display:flex;align-items:center;gap:6px">
          <label for="printPdfModeSelect" style="font-size:0.8rem;font-weight:600;color:var(--text);white-space:nowrap" title="<?= htmlspecialchars(__t('stats.pdf_print_mode')) ?>"><?= htmlspecialchars(__t('stats.pdf_print_mode')) ?></label>
          <select id="printPdfModeSelect" class="form-select" style="font-size:0.8rem;padding:4px 8px;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important;font-weight:600;color:var(--brand)">
            <option value="combined"><?= htmlspecialchars(__t('stats.pdf_mode_combined')) ?></option>
            <option value="separate"><?= htmlspecialchars(__t('stats.pdf_mode_separate')) ?></option>
          </select>
        </div>
        <label style="font-size:0.8rem;display:flex;align-items:center;gap:5px;cursor:pointer;font-weight:600;color:var(--brand)" title="<?= htmlspecialchars(__t('stats.save_to_tests_title', [], 'Save PDF files directly on server in tests/ directory')) ?>">
          <input type="checkbox" id="chkSaveToTests" checked>
          <span><?= htmlspecialchars(__t('stats.save_to_tests', [], 'Zapisz w tests/')) ?></span>
        </label>
        <button type="button" class="btn btn-sm btn-primary" id="btnPrintSelected" style="background:#2563eb;color:#ffffff;font-weight:600;padding:4px 12px;font-size:0.8rem;display:flex;align-items:center;gap:5px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_print_selected_title', [], 'Print exam sheets according to selected mode')) ?>">
          <?= htmlspecialchars(__t('stats.btn_print_combined', [], '🖨️ Drukuj zaznaczone (1 plik PDF)')) ?>
        </button>
        <button type="button" class="btn btn-sm btn-success" id="btnExportSelectedCsv" style="background:#15803d;color:#ffffff;font-weight:600;padding:4px 12px;font-size:0.8rem;display:flex;align-items:center;gap:5px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_export_selected_csv_title', [], 'Export detailed questions and answers of selected students to a single CSV file')) ?>">
          <?= htmlspecialchars(__t('stats.btn_export_csv', [], '📊 Eksportuj pytania zaznaczonych do CSV')) ?>
        </button>
      </div>
    </div>

    <!-- Grade filter toolbar (3rd header line above results list) -->
    <div class="grade-filter-toolbar no-print" id="gradeFilterToolbar">
      <div class="grade-filter-group">
        <span class="grade-filter-label"><?= htmlspecialchars(__t('stats.grade_filter_label', [], 'Filter by grade:')) ?></span>
        <div class="grade-filter-buttons" id="gradeFilterButtons" role="group" aria-label="<?= htmlspecialchars(__t('stats.grade_filter_aria', [], 'Filter student results by grade')) ?>">
          <button type="button" class="grade-filter-btn active" data-grade="all" aria-pressed="true">
            <span class="grade-filter-value"><?= htmlspecialchars(__t('stats.grade_filter_all', [], 'All')) ?></span>
            <span class="grade-filter-count">0</span>
          </button>
        </div>
      </div>
      <div class="grade-filter-actions" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <span id="btnAdditionalQuestionsWrap" style="display:inline-flex;align-items:center" title="<?= htmlspecialchars(__t('stats.btn_additional_questions_disabled_select', [], 'Select one student with grade 2.0 in the results list to enable additional questions')) ?>">
          <button type="button" class="btn-additional-questions" id="btnAdditionalQuestions" disabled title="<?= htmlspecialchars(__t('stats.btn_additional_questions_disabled_select', [], 'Select one student with grade 2.0 in the results list to enable additional questions')) ?>">
            <span>➕ <?= htmlspecialchars(__t('stats.btn_additional_questions', [], 'Additional questions')) ?></span>
          </button>
        </span>
        <span id="additionalQuestionsHint" style="font-size:0.78rem;font-weight:600;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;padding:4px 8px;border-radius:0 !important" hidden></span>
      </div>
    </div>

    <div class="table-wrap">
      <table class="data-table" id="resultsTable">
        <thead>
          <tr>
            <th class="col-chk no-print" style="width:36px;text-align:center"><input type="checkbox" id="chkSelectAllRecords" title="<?= htmlspecialchars(__t('stats.select_all_title', [], 'Select / deselect all')) ?>"></th>
            <th data-col="id" class="col-id" style="width:45px">
              <span class="th-label">#</span>
              <button type="button" class="btn-col-toggle-width" data-col="id" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="finishedAt" class="col-finishedAt">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_datetime', [], 'Data i czas')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="finishedAt" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="quiz" class="col-quiz">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_quiz', [], 'Quiz')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="quiz" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="student" class="col-student">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_student', [], 'Student')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="student" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="studentId" class="col-studentId" title="<?= htmlspecialchars(__t('stats.th_album_title', [], 'Numer indeksu studenta')) ?>">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_album', [], 'Indeks')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="studentId" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="group" class="col-group">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_group', [], 'Grupa')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="group" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="points" class="col-points">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_points', [], 'Punkty')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="points" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="percentage" class="col-percentage">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_percentage', [], 'Procent')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="percentage" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="grade" class="col-grade">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_grade', [], 'Ocena')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="grade" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="durationSeconds" class="col-durationSeconds">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_duration', [], 'Czas')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="durationSeconds" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="correct" class="col-correct">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_correct_wrong', [], 'Corr. / Wrong')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="correct" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="ip" class="col-ip">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_ip', [], 'Adres IP')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="ip" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th data-col="repeatAttempt" class="col-repeatAttempt">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_attempt_num', [], 'Attempt')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="repeatAttempt" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
            <th class="col-actions" style="width:190px;text-align:center">
              <span class="th-label"><?= htmlspecialchars(__t('stats.th_actions', [], 'Actions / Paper')) ?></span>
              <button type="button" class="btn-col-toggle-width" data-col="actions" title="<?= htmlspecialchars(__t('stats.btn_collapse_col', [], 'Collapse column width')) ?>">⇥</button>
            </th>
          </tr>
        </thead>
        <tbody id="resultsTableBody">
          <tr><td colspan="15" style="text-align:center;padding:24px;color:var(--muted)"><?= htmlspecialchars(__t('stats.loading_results', [], 'Loading results...')) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- TABELA REJESTRU ADRESÓW IP -->
  <div class="card" id="ipsSection">
    <div class="card-title">
      <div>
        <span><?= htmlspecialchars(__t('stats.ip_registry_title', [], 'IP Address Registry & Attempt Verification')) ?></span>
        <span class="card-title-sub" id="ipCountSub"><?= htmlspecialchars(__t('stats.ip_count_sub', ['count' => 0], '(0 IP addresses)')) ?></span>
      </div>
      <div style="font-size:0.8rem;font-weight:normal;color:var(--muted)">
        <?= htmlspecialchars(__t('stats.ip_registry_help', [], 'Detection of multiple attempts and shared workstations')) ?>
      </div>
    </div>

    <div class="table-wrap">
      <table class="data-table" id="ipsTable">
        <thead>
          <tr>
            <th data-col="ip"><?= htmlspecialchars(__t('stats.th_ip', [], 'IP Address')) ?></th>
            <th data-col="attempts"><?= htmlspecialchars(__t('stats.th_ip_attempts', [], 'Attempts')) ?></th>
            <th data-col="studentCount"><?= htmlspecialchars(__t('stats.th_student_count', [], 'Student count')) ?></th>
            <th><?= htmlspecialchars(__t('stats.th_ip_students', [], 'Registered students from this IP')) ?></th>
            <th data-col="points"><?= htmlspecialchars(__t('stats.th_points_ratio', [], 'Points (earned / max)')) ?></th>
            <th data-col="durationSeconds"><?= htmlspecialchars(__t('stats.col_time', [], 'Test time')) ?></th>
            <th data-col="firstCompletedAt"><?= htmlspecialchars(__t('stats.th_first_attempt', [], 'First attempt')) ?></th>
            <th data-col="lastCompletedAt"><?= htmlspecialchars(__t('stats.th_last_attempt', [], 'Last attempt')) ?></th>
            <th data-col="status"><?= htmlspecialchars(__t('stats.th_security_status', [], 'Security status')) ?></th>
          </tr>
        </thead>
        <tbody id="ipsTableBody">
          <tr><td colspan="9" style="text-align:center;padding:24px;color:var(--muted)"><?= htmlspecialchars(__t('stats.loading_ip_registry', [], 'Loading IP registry...')) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>
</main>

<!-- Modal podglądu pełnego podsumowania i pracy studenta z wydrukiem PDF -->
<div class="modal" id="summaryModal" role="dialog" aria-modal="true" hidden style="display:none">
  <div class="modal-panel">
    <div class="modal-header">
      <h3 id="modalTitle"><?= htmlspecialchars(__t('stats.modal_exam_paper_title', [], 'Student Answer Sheet & Grading')) ?></h3>
      <button type="button" class="btn btn-sm btn-ghost" id="modalCloseBtn" style="color:#ffffff">✕</button>
    </div>
    <div class="modal-toolbar no-print">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <button type="button" class="btn btn-sm btn-primary" id="btnModalPrintPdf" style="font-weight:700;background:#2563eb;color:#ffffff;border-color:#1d4ed8;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.single_print_pdf_btn', [], 'Print to PDF / Save as PDF')) ?>"><?= htmlspecialchars(__t('stats.single_print_pdf_btn', [], '🖨️ Print to PDF / Save as PDF')) ?></button>
        <button type="button" class="btn btn-sm btn-primary" id="btnModalSaveTestsPdf" style="font-weight:700;background:#4338ca;color:#ffffff;border-color:#3730a3;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_save_pdf_tests', [], 'Save PDF on server (tests/)')) ?>">💾 <?= htmlspecialchars(__t('stats.btn_save_pdf_tests', [], 'Save PDF on server (tests/)')) ?></button>
        <button type="button" class="btn btn-sm btn-success" id="btnModalExportCsv" style="font-weight:700;background:#15803d;color:#ffffff;border-color:#166534;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_export_csv_title', [], 'Export results table to CSV file')) ?>"><?= htmlspecialchars(__t('stats.single_export_csv_btn', [], '📊 Export this paper to CSV')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnCopyModal" style="border-radius:0 !important"><?= htmlspecialchars(__t('stats.copy_text', [], 'Copy text')) ?></button>
        <button type="button" class="btn btn-sm btn-outline-primary" id="btnModalSwitchToGrading" style="font-weight:700;background:#eff6ff;color:#1d4ed8;border:1px solid #93c5fd;border-radius:0 !important;display:none" title="<?= htmlspecialchars(__t('stats.btn_switch_to_grading', [], '📝 Grade open questions')) ?>"><?= htmlspecialchars(__t('stats.btn_switch_to_grading', [], '📝 Grade open questions')) ?></button>
      </div>
      <div>
        <button type="button" class="btn btn-sm btn-ghost" id="btnToggleModalView" style="border-radius:0 !important"><?= htmlspecialchars(__t('stats.show_raw_json', [], 'Show raw text / JSON')) ?></button>
      </div>
    </div>
    <!-- Pasek asystenta druku do osobnych plików PDF -->
    <div id="modalSeparateBar" class="no-print" style="display:none;background:#eff6ff;border-bottom:1px solid #bfdbfe;padding:10px 16px;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
      <div style="font-size:0.85rem">
        <span style="display:inline-block;background:#2563eb;color:#ffffff;font-weight:700;font-size:0.75rem;padding:2px 8px;border-radius:0 !important;margin-right:8px"><?= htmlspecialchars(__t('stats.separate_pdf_mode_badge', [], 'Separate PDF Mode')) ?></span>
        <?= __t('stats.paper_of_count', ['current' => '1', 'total' => '1'], 'Paper <strong id="sepCurrentIndex" style="font-family:var(--mono)">1</strong> of <strong id="sepTotalCount" style="font-family:var(--mono)">1</strong>:') ?> 
        <strong id="sepStudentName" style="color:var(--brand);font-size:0.95rem">Jan Kowalski</strong> 
        <span id="sepStudentAlbum" style="color:var(--muted);font-family:var(--mono);font-size:0.85rem">(album: 123456)</span>
      </div>
      <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
        <button type="button" class="btn btn-sm btn-ghost" id="btnSepPrev" style="font-size:0.78rem;border-radius:0 !important" title="<?= htmlspecialchars(__t('common.prev', [], 'Previous')) ?>">◀ <?= htmlspecialchars(__t('common.prev', [], 'Previous')) ?></button>
        <button type="button" class="btn btn-sm btn-primary" id="btnSepPrintCurrent" style="font-weight:700;background:#2563eb;color:#ffffff;font-size:0.8rem;padding:4px 12px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.single_save_pdf_btn', [], 'Print / Save this PDF')) ?>"><?= htmlspecialchars(__t('stats.single_save_pdf_btn', [], '🖨️ Save this PDF')) ?></button>
        <button type="button" class="btn btn-sm btn-primary" id="btnSepSaveServer" style="font-weight:700;background:#4338ca;color:#ffffff;font-size:0.8rem;padding:4px 12px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.single_save_tests_btn', [], 'Save in tests/')) ?>"><?= htmlspecialchars(__t('stats.single_save_tests_btn', [], '💾 Save in tests/')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnSepNext" style="font-size:0.78rem;border-radius:0 !important" title="<?= htmlspecialchars(__t('common.next', [], 'Next')) ?>"><?= htmlspecialchars(__t('common.next', [], 'Next')) ?> ▶</button>
        <button type="button" class="btn btn-sm btn-success" id="btnSepAutoAll" style="font-weight:700;background:#15803d;color:#ffffff;font-size:0.8rem;padding:4px 12px;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_generate_separate_tests', [], 'Generate separate PDFs on server (tests/)')) ?>">⚡ <?= htmlspecialchars(__t('stats.btn_generate_separate_tests', [], 'Generate separate PDFs on server (tests/)')) ?></button>
      </div>
    </div>
    <div class="modal-body" id="modalPaperContainer">
      <!-- Tu dynamicznie generowany estetyczny arkusz pracy studenta -->
    </div>
    <div class="modal-raw-body" id="modalRawContent"></div>
    <div class="modal-footer no-print">
      <span style="font-size:0.8rem;color:var(--muted);margin-right:auto" id="modalFooterMeta"></span>
      <button type="button" class="btn btn-white btn-sm" id="modalCloseFooterBtn" style="border-radius:0 !important"><?= htmlspecialchars(__t('common.close', [], 'Close')) ?></button>
    </div>
  </div>
</div>

<!-- Modal dedykowany do oceny pytań otwartych -->
<div class="modal" id="gradingModal" role="dialog" aria-modal="true" hidden style="display:none">
  <div class="modal-panel" style="max-width:960px">
    <div class="modal-header" style="background:#0f172a;color:#ffffff;display:flex;justify-content:space-between;align-items:center;padding:12px 18px">
      <div style="display:flex;align-items:center;gap:10px">
        <span style="font-size:1.25rem">📝</span>
        <h3 id="gradingModalTitle" style="margin:0;font-size:1.15rem;font-weight:800;color:#ffffff"><?= htmlspecialchars(__t('stats.grading_modal_title', [], 'Open Questions Grading')) ?></h3>
      </div>
      <button type="button" class="btn btn-sm btn-ghost" id="gradingModalCloseBtn" style="color:#ffffff;font-size:1.2rem;line-height:1;padding:4px 8px;border-radius:0 !important">✕</button>
    </div>
    <div class="modal-toolbar no-print" style="background:#f8fafc;border-bottom:1px solid #cbd5e1;padding:10px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div id="gradingModalStudentMeta" style="font-size:0.88rem;color:var(--text)"></div>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <button type="button" class="btn btn-sm btn-ghost" id="btnGradingOpenPaper" style="font-size:0.82rem;font-weight:600;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important" title="<?= htmlspecialchars(__t('stats.btn_switch_to_paper', [], 'Full paper / Print PDF')) ?>"><?= htmlspecialchars(__t('stats.btn_switch_to_paper', [], '📄 Full paper / Print PDF')) ?></button>
        <button type="button" class="btn btn-sm btn-success" id="btnGradingSaveAll" style="font-size:0.82rem;font-weight:700;border-radius:0 !important;background:#15803d;color:#ffffff;border:1px solid #166534;cursor:pointer" title="<?= htmlspecialchars(__t('stats.btn_save_all_grades', [], 'Save all grades')) ?>">💾 <?= htmlspecialchars(__t('stats.btn_save_all_grades', [], 'Save all grades')) ?></button>
      </div>
    </div>
    <div class="modal-body" id="gradingModalBody" style="padding:18px 20px;max-height:72vh;overflow-y:auto;background:#f8fafc">
      <!-- Dynamic list of open questions to evaluate -->
    </div>
    <div class="modal-footer no-print" style="background:#ffffff;border-top:1px solid #cbd5e1;padding:10px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
      <div id="gradingModalFooterSummary" style="font-size:0.88rem;color:var(--text);font-weight:600"></div>
      <div style="display:flex;gap:8px">
        <button type="button" class="btn btn-white btn-sm" id="gradingModalCloseFooterBtn" style="border-radius:0 !important"><?= htmlspecialchars(__t('common.close', [], 'Close')) ?></button>
        <button type="button" class="btn btn-sm" id="btnGradingSubmitClose" style="border-radius:0 !important;background:#15803d;color:#ffffff;border:1px solid #166534;font-weight:700" title="<?= htmlspecialchars(__t('stats.btn_submit_grade_close_title', [], 'Save open question grades and close the window')) ?>"><?= htmlspecialchars(__t('stats.btn_submit_grade_close', [], 'Submit grade & Close')) ?></button>
      </div>
    </div>
  </div>
</div>

<!-- Modal automatycznego masowego generowania osobnych plików PDF na serwerze -->
<div class="modal" id="batchPdfProgressModal" role="dialog" aria-modal="true" hidden style="display:none">
  <div class="modal-panel" style="max-width:680px">
    <div class="modal-header">
      <h3 id="batchPdfTitle"><?= htmlspecialchars(__t('stats.batch_modal_title', [], 'Generating separate PDF files for each student')) ?></h3>
      <button type="button" class="btn btn-sm btn-ghost" id="batchPdfCloseTopBtn" style="color:#ffffff;border-radius:0 !important">✕</button>
    </div>
    <div class="modal-body" style="padding:22px">
      <div id="batchPdfSpinnerArea" style="margin-bottom:16px">
        <div style="font-size:0.95rem;font-weight:700;color:var(--text);margin-bottom:10px" id="batchPdfStatusText"><?= htmlspecialchars(__t('stats.batch_modal_progress', ['total' => '...'], 'Preparing papers...')) ?></div>
        <div style="background:#e2e8f0;height:16px;width:100%;border:1px solid #cbd5e1;overflow:hidden;border-radius:0 !important">
          <div id="batchPdfProgressBar" style="background:#2563eb;height:100%;width:0%;transition:width 0.25s ease"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:0.82rem;color:var(--muted);margin-top:6px;font-family:var(--mono)">
          <span id="batchPdfCounterText">0 / 0</span>
          <span id="batchPdfPercentText">0%</span>
        </div>
      </div>

      <div id="batchPdfResultsArea" style="display:none;margin-top:16px">
        <div style="padding:10px 14px;background:#f0fdf4;border:1px solid #86efac;color:#166534;font-weight:700;margin-bottom:12px;border-radius:0 !important" id="batchPdfSuccessMsg">
          <?= htmlspecialchars(__t('stats.batch_modal_success_desc', ['count' => ''], 'Successfully generated and saved PDF files on server in tests/ directory.')) ?>
        </div>
        <div id="batchPdfCombinedBox" style="display:none;margin-bottom:14px;padding:12px;background:#eff6ff;border:1px solid #93c5fd;border-radius:0 !important">
          <div style="font-size:0.88rem;font-weight:700;color:#1e40af;margin-bottom:6px" id="batchPdfCombinedTitle"><?= htmlspecialchars(__t('stats.combined_pdf_box_title', [], 'Plik zbiorczy (wszystkie prace w jednym dokumencie PDF):')) ?></div>
          <div id="batchPdfCombinedLinkArea" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px"></div>
        </div>
        <div style="font-size:0.85rem;font-weight:700;margin-bottom:6px;color:var(--text)"><?= htmlspecialchars(__t('stats.single_pdf_saved_heading', [], 'Individual PDF files saved on server in tests/ directory:')) ?></div>
        <div id="batchPdfFilesList" style="max-height:240px;overflow-y:auto;border:1px solid #cbd5e1;background:#f8fafc;padding:8px 12px;font-size:0.85rem"></div>
      </div>
    </div>
    <div class="modal-footer no-print" style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
      <button type="button" class="btn btn-sm btn-primary" id="btnDownloadCombinedPdf" style="display:none;background:#2563eb;color:#ffffff;border-radius:0 !important">📑 <?= htmlspecialchars(__t('stats.download_combined_pdf', [], 'Pobierz jeden zbiorczy PDF')) ?></button>
      <button type="button" class="btn btn-sm btn-success" id="btnDownloadAllPdfZip" style="display:none;background:#15803d;color:#ffffff;border-radius:0 !important">📦 <?= htmlspecialchars(__t('stats.download_all_zip', [], 'Pobierz wszystkie jako ZIP')) ?></button>
      <button type="button" class="btn btn-sm btn-white" id="batchPdfCloseBtn" style="border-radius:0 !important"><?= htmlspecialchars(__t('common.close', [], 'Close')) ?></button>
    </div>
  </div>
</div>

<!-- Modal sesji dodatkowych pytań (dla studentów z oceną 2.0) -->
<div class="modal" id="additionalQuestionsModal" role="dialog" aria-modal="true" hidden style="display:none">
  <div class="modal-panel" style="max-width:960px">
    <div class="modal-header" style="background:#1e3a8a">
      <h3 id="additionalQuestionsModalTitle">➕ <?= htmlspecialchars(__t('stats.add_q_modal_title', [], 'Additional Questions Session (Grade 2.0)')) ?></h3>
      <button type="button" class="btn btn-sm btn-ghost" id="additionalQuestionsCloseBtn" style="color:#ffffff">✕</button>
    </div>
    <div class="modal-toolbar no-print" style="justify-content:space-between;background:#f8fafc;border-bottom:1px solid #cbd5e1">
      <div id="additionalQuestionsStudentBar" style="font-size:0.86rem;line-height:1.45"></div>
      <div style="display:flex;gap:8px;align-items:center">
        <button type="button" class="btn btn-sm btn-ghost" id="btnRedrawAdditionalQuestions" style="border:1px solid #cbd5e1;background:#ffffff;font-weight:700">
          🔄 <?= htmlspecialchars(__t('stats.add_q_redraw_btn', [], 'Re-draw questions')) ?>
        </button>
      </div>
    </div>
    <div class="modal-body" id="additionalQuestionsBody" style="background:#f8fafc;padding:18px;max-height:62vh;overflow-y:auto">
      <div style="text-align:center;padding:30px;color:var(--muted)"><?= htmlspecialchars(__t('stats.add_q_loading', [], 'Drawing non-repeating additional questions...')) ?></div>
    </div>
    <div class="modal-footer no-print" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;background:#ffffff;border-top:2px solid var(--brand)">
      <div id="additionalQuestionsPreviewSummary" style="font-size:0.86rem;flex:1"></div>
      <div style="display:flex;gap:8px;align-items:center">
        <button type="button" class="btn btn-sm btn-success" id="btnSaveAdditionalQuestions" style="font-weight:700;padding:6px 18px;background:#15803d;color:#ffffff;border:1px solid #166534;cursor:pointer">
          💾 <?= htmlspecialchars(__t('stats.add_q_save_btn', [], 'Save')) ?>
        </button>
        <button type="button" class="btn btn-sm btn-white" id="additionalQuestionsCloseFooterBtn" style="border:1px solid #cbd5e1">
          <?= htmlspecialchars(__t('common.close', [], 'Close')) ?>
        </button>
      </div>
    </div>
  </div>
</div>

<footer class="footer">
  <div class="wrap">
    (c) <a href="https://github.com/IgorBrzezek" target="_blank" rel="noopener noreferrer">Igor Brzeżek</a> - <a href="https://netstudio.net.pl/" target="_blank" rel="noopener noreferrer">NETStudio Sp. z o.o.</a> | <?= htmlspecialchars(__t('stats.brand_title')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?>
  </div>
</footer>

<script>
(() => {
  'use strict';

  const GRADE_COLORS = {
    '5.0': '#3b82f6',
    '4.5': '#06b6d4',
    '4.0': '#10b981',
    '3.5': '#84cc16',
    '3.0': '#f59e0b',
    '2.0': '#ef4444',
    'brak': '#94a3b8'
  };

  const PTS_UNIT = I18n.t('quizz.points_unit', null, 'pts');
  const state = {
    rawRecords: [],
    ipRegistry: {},
    filteredRecords: [],
    selectedRecordIds: new Set(),
    separatePrintQueue: [],
    separatePrintIndex: 0,
    currentAspect: 'all',
    filterGroup: 'all',
    filterStatus: 'all',
    filterGrade: 'all',
    focusedRecordKey: null,
    searchQuery: '',
    sortCol: 'id',
    sortAsc: true,
    ipSortCol: 'attempts',
    ipSortAsc: false,
    barChartMetric: 'percentage',
    activeModalText: '',
    activeSessions: [],
    quizGrades: {},
    additionalQuestionsConfig: { enabled: false, multi: 0, single: 0, open: 0 },
    additionalQuestionsConfigsByQuiz: {},
    activeAdditionalSession: null,
    liveAutoRefresh: true,
    liveTimerId: null,
    quizMetaCache: null
  };

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  document.addEventListener('DOMContentLoaded', init);

  async function init() {
    bindEvents();
    updatePrintButtonTooltip();
    setupColumnsManager();
    if (window.__INITIAL_STATS__) {
      state.allQuizzes = window.__INITIAL_STATS__.allQuizzes || [];
      state.activeQuizSlug = window.__INITIAL_STATS__.activeQuizSlug || 'quizz';
      state.selectedQuizSlug = window.__INITIAL_STATS__.selectedQuizSlug || state.activeQuizSlug;
      populateQuizDropdown();
    }
    await loadStatsData();
    await loadActiveSessions();
    startLiveAutoRefresh();
  }

  function bindEvents() {
    $('#btnRefresh').addEventListener('click', () => {
      state.quizMetaCache = null;
      loadStatsData();
      loadActiveSessions();
    });

    const chkLive = $('#chkAutoRefreshLive');
    if (chkLive) {
      chkLive.addEventListener('change', (e) => {
        state.liveAutoRefresh = e.target.checked;
      });
    }

    const btnRefLive = $('#btnRefreshLiveSessions');
    if (btnRefLive) {
      btnRefLive.addEventListener('click', () => {
        loadActiveSessions();
      });
    }

    // Zakładki aspektu
    $$('.aspect-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        $$('.aspect-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        state.currentAspect = btn.dataset.aspect;
        applyFiltersAndRender();
      });
    });

    // Filtry
    $('#filterGroup').addEventListener('change', (e) => {
      state.filterGroup = e.target.value;
      applyFiltersAndRender();
    });

    $('#filterStatus').addEventListener('change', (e) => {
      state.filterStatus = e.target.value;
      applyFiltersAndRender();
    });

    $('#searchInput').addEventListener('input', (e) => {
      state.searchQuery = e.target.value.toLowerCase().trim();
      applyFiltersAndRender();
    });

    // Zmiana metryki wykresu słupkowego
    $('#barChartMetricSelect').addEventListener('change', (e) => {
      state.barChartMetric = e.target.value;
      renderBarChart();
    });

    // Sortowanie tabeli wyników
    $$('#resultsTable th[data-col]').forEach(th => {
      th.addEventListener('click', () => {
        const col = th.dataset.col;
        if (state.sortCol === col) {
          state.sortAsc = !state.sortAsc;
        } else {
          state.sortCol = col;
          state.sortAsc = true;
        }
        updateTableSortHeaders();
        renderResultsTable();
      });
    });

    // Sortowanie tabeli IP
    $$('#ipsTable th[data-col]').forEach(th => {
      th.addEventListener('click', () => {
        const col = th.dataset.col;
        if (state.ipSortCol === col) {
          state.ipSortAsc = !state.ipSortAsc;
        } else {
          state.ipSortCol = col;
          state.ipSortAsc = !state.ipSortAsc;
        }
        renderIpsTable();
      });
    });

    // Eksport CSV, JSON i druk raportu głównego
    $('#btnExportCsv').addEventListener('click', exportToCsv);
    const btnDownJson = $('#btnDownloadJson');
    if (btnDownJson) {
      btnDownJson.addEventListener('click', downloadStatsJson);
    }
    $('#btnPrint').addEventListener('click', () => {
      const modal = $('#summaryModal');
      if (!modal || modal.hidden || modal.style.display === 'none') {
        document.body.classList.remove('modal-open');
      }
      window.print();
    });

    // Zaznaczanie podejść i akcje masowe (druk PDF / eksport CSV)
    const chkSelectAll = $('#chkSelectAllRecords');
    if (chkSelectAll) {
      chkSelectAll.addEventListener('change', (e) => {
        toggleSelectAll(e.target.checked);
      });
    }

    const btnSelAll = $('#btnSelectAllFiltered');
    if (btnSelAll) {
      btnSelAll.addEventListener('click', () => toggleSelectAll(true));
    }

    const btnClrSel = $('#btnClearSelection');
    if (btnClrSel) {
      btnClrSel.addEventListener('click', () => {
        state.selectedRecordIds.clear();
        state.focusedRecordKey = null;
        renderResultsTable();
        updateSelectionUi();
      });
    }

    $('#btnAdditionalQuestions')?.addEventListener('click', openAdditionalQuestionsModal);
    $('#additionalQuestionsCloseBtn')?.addEventListener('click', closeAdditionalQuestionsModal);
    $('#additionalQuestionsCloseFooterBtn')?.addEventListener('click', closeAdditionalQuestionsModal);
    $('#additionalQuestionsModal')?.addEventListener('click', (e) => {
      if (e.target === $('#additionalQuestionsModal')) closeAdditionalQuestionsModal();
    });
    $('#btnRedrawAdditionalQuestions')?.addEventListener('click', () => {
      if (state.activeAdditionalSession && state.activeAdditionalSession.record) {
        loadAdditionalQuestionsForRecord(state.activeAdditionalSession.record);
      }
    });
    $('#btnSaveAdditionalQuestions')?.addEventListener('click', saveAdditionalQuestionsSession);

    const selPrintMode = $('#printPdfModeSelect');
    if (selPrintMode) {
      selPrintMode.addEventListener('change', updatePrintButtonTooltip);
    }

    const btnPrintSel = $('#btnPrintSelected');
    if (btnPrintSel) {
      btnPrintSel.addEventListener('click', printSelectedAttempts);
    }

    const btnExpSel = $('#btnExportSelectedCsv');
    if (btnExpSel) {
      btnExpSel.addEventListener('click', exportSelectedAttemptsCsv);
    }

    // Przyciski asystenta druku do osobnych plików PDF
    const btnSepPrev = $('#btnSepPrev');
    if (btnSepPrev) {
      btnSepPrev.addEventListener('click', () => {
        if (state.separatePrintIndex > 0) {
          state.separatePrintIndex--;
          renderCurrentSeparateStudent(false);
        }
      });
    }

    const btnSepNext = $('#btnSepNext');
    if (btnSepNext) {
      btnSepNext.addEventListener('click', () => {
        if (state.separatePrintQueue && state.separatePrintIndex < state.separatePrintQueue.length - 1) {
          state.separatePrintIndex++;
          renderCurrentSeparateStudent(false);
        }
      });
    }

    const btnSepPrintCur = $('#btnSepPrintCurrent');
    if (btnSepPrintCur) {
      btnSepPrintCur.addEventListener('click', () => {
        printCurrentSeparateStudent();
      });
    }

    const btnSepSaveServer = $('#btnSepSaveServer');
    if (btnSepSaveServer) {
      btnSepSaveServer.addEventListener('click', saveActiveAttemptPdfServer);
    }

    const btnModalSaveServer = $('#btnModalSaveTestsPdf');
    if (btnModalSaveServer) {
      btnModalSaveServer.addEventListener('click', saveActiveAttemptPdfServer);
    }

    const btnSepAuto = $('#btnSepAutoAll');
    if (btnSepAuto) {
      btnSepAuto.addEventListener('click', () => {
        if (state.separatePrintQueue && state.separatePrintQueue.length > 0) {
          generateAllSeparatePdfsServer(state.separatePrintQueue.map(q => q.item));
        } else {
          runSequentialPrintAll();
        }
      });
    }

    const closeBatchModal = () => {
      const m = $('#batchPdfProgressModal');
      if (m) { m.hidden = true; m.style.display = 'none'; document.body.classList.remove('modal-open'); }
    };
    const btnBatchClose = $('#batchPdfCloseBtn');
    if (btnBatchClose) btnBatchClose.addEventListener('click', closeBatchModal);
    const btnBatchCloseTop = $('#batchPdfCloseTopBtn');
    if (btnBatchCloseTop) btnBatchCloseTop.addEventListener('click', closeBatchModal);

    const btnZip = $('#btnDownloadAllPdfZip');
    if (btnZip) {
      btnZip.addEventListener('click', downloadTestsZip);
    }

    const btnComb = $('#btnDownloadCombinedPdf');
    if (btnComb) {
      btnComb.addEventListener('click', () => {
        if (state.lastCombinedPdf && state.lastCombinedPdf.filename) {
          downloadTestFile(state.lastCombinedPdf.filename, false);
        } else {
          alert(I18n.t('stats.no_combined_pdf_alert', null, 'No combined PDF file generated.'));
        }
      });
    }

    const batchResultsArea = $('#batchPdfResultsArea');
    if (batchResultsArea) {
      batchResultsArea.addEventListener('click', (e) => {
        const btnView = e.target.closest('.btn-view-pdf');
        if (btnView) {
          const file = btnView.dataset.file;
          if (file) downloadTestFile(file, true);
          return;
        }
        const btnDl = e.target.closest('.btn-dl-pdf');
        if (btnDl) {
          const file = btnDl.dataset.file;
          if (file) downloadTestFile(file, false);
          return;
        }
      });
    }

    // Wybór quizu w statystykach
    const selQuiz = $('#selectQuizStats');
    if (selQuiz) {
      selQuiz.addEventListener('change', (e) => {
        state.filterGrade = 'all';
        loadStatsData(e.target.value);
      });
    }

    // Reset wybranego quizu
    const btnResetSel = $('#btnResetSelectedQuiz');
    if (btnResetSel) {
      btnResetSel.addEventListener('click', resetSelectedQuizStats);
    }

    // Reset wszystkich quizów (globalny)
    const btnResetAll = $('#btnResetAllStats');
    if (btnResetAll) {
      btnResetAll.addEventListener('click', resetAllQuizzesStats);
    }

    // Kompatybilność wsteczna jeśli element istnieje
    const btnResetOld = $('#btnResetStats');
    if (btnResetOld) {
      btnResetOld.addEventListener('click', resetSelectedQuizStats);
    }

    // Wczytanie z pliku lokalnego
    $('#localFileInput').addEventListener('change', onLocalFileSelected);

    // Modal
    $('#modalCloseBtn').addEventListener('click', closeModal);
    $('#modalCloseFooterBtn').addEventListener('click', closeModal);
    $('#summaryModal').addEventListener('click', (e) => {
      if (e.target === $('#summaryModal')) closeModal();
    });

    // Modal oceny pytań otwartych
    $('#gradingModalCloseBtn')?.addEventListener('click', closeGradingModal);
    $('#gradingModalCloseFooterBtn')?.addEventListener('click', closeGradingModal);
    $('#btnGradingSubmitClose')?.addEventListener('click', submitGradingAndClose);
    $('#gradingModal')?.addEventListener('click', (e) => {
      if (e.target === $('#gradingModal')) closeGradingModal();
    });
    $('#btnGradingOpenPaper')?.addEventListener('click', () => {
      closeGradingModal();
      if (state.activeGradingItem) openStudentAttempt(state.activeGradingItem);
    });
    $('#btnCopyModal').addEventListener('click', () => {
      if (navigator.clipboard && state.activeModalText) {
        navigator.clipboard.writeText(state.activeModalText).then(() => {
          $('#btnCopyModal').textContent = I18n.t('stats.copied_btn', null, 'Copied!');
          setTimeout(() => { $('#btnCopyModal').textContent = I18n.t('stats.copy_text_btn', null, 'Copy text'); }, 1500);
        });
      }
    });

    const btnPrintPdf = $('#btnModalPrintPdf');
    if (btnPrintPdf) {
      btnPrintPdf.addEventListener('click', () => {
        window.print();
      });
    }

    const btnModalCsv = $('#btnModalExportCsv');
    if (btnModalCsv) {
      btnModalCsv.addEventListener('click', async () => {
        const oldHtml = btnModalCsv.innerHTML;
        btnModalCsv.disabled = true;
        btnModalCsv.innerHTML = '⏳ ' + escapeHtml(I18n.t('stats.generating_csv', null, 'Generating CSV...'));
        try {
          if (state.activeAttemptRecord) {
            await exportStudentAttemptCsv(state.activeAttemptRecord, state.activeAttemptData);
          } else if (state.separatePrintQueue && state.separatePrintQueue.length > 0) {
            await exportSelectedAttemptsCsv(state.separatePrintQueue.map(q => q.item));
          } else if (state.selectedRecordIds && state.selectedRecordIds.size > 0) {
            await exportSelectedAttemptsCsv();
          } else {
            alert(I18n.t('stats.no_records_to_export', null, 'No records to export.'));
          }
        } catch (e) {
          console.error(e);
          alert(I18n.t('common.error', null, 'Error') + ': ' + (e.message || e));
        } finally {
          btnModalCsv.disabled = false;
          btnModalCsv.innerHTML = oldHtml;
        }
      });
    }

    const btnToggleView = $('#btnToggleModalView');
    if (btnToggleView) {
      btnToggleView.addEventListener('click', () => {
        const rawEl = $('#modalRawContent');
        const paperEl = $('#modalPaperContainer');
        if (rawEl.style.display === 'block') {
          rawEl.style.display = 'none';
          paperEl.style.display = 'block';
          btnToggleView.textContent = I18n.t('stats.show_raw_json', null, 'Show raw text / JSON');
        } else {
          rawEl.style.display = 'block';
          paperEl.style.display = 'none';
          btnToggleView.textContent = I18n.t('stats.show_exam_sheet', null, 'Show exam sheet');
        }
      });
    }
  }

  function downloadStatsJson() {
    const dataToExport = state.rawStatsData || {
      version: window.__APP_VERSION__,
      quiz: state.selectedQuiz,
      configFile: state.activeConfigFile || `${state.selectedQuiz}.conf`,
      subject: state.selectedQuiz,
      updatedAt: new Date().toISOString(),
      summary: state.rawSummary || {},
      records: state.rawRecords || [],
      ipRegistry: state.ipRegistry || {}
    };
    const jsonStr = JSON.stringify(dataToExport, null, 2);
    const blob = new Blob([jsonStr], { type: 'application/json;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    const fName = state.statsFileName || (state.selectedQuiz ? `${state.selectedQuiz.replace(/\.(conf|ini)$/i, '')}.stat` : 'quizz.stat');
    a.download = fName;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  function setQuizFullNameLine(text) {
    const el = $('#lblQuizFullName');
    if (!el) return;
    const value = text || '-';
    el.textContent = value;
    el.title = value;
  }

  async function loadQuizMetaCache() {
    if (state.quizMetaCache) return state.quizMetaCache;
    const map = {};
    try {
      const res = await fetch(`save_config.php?action=list_configs&t=${Date.now()}`);
      if (res.ok) {
        const data = await res.json();
        if (data && data.ok && Array.isArray(data.configs)) {
          data.configs.forEach((c) => {
            if (c && c.filename) {
              map[String(c.filename).toLowerCase()] = c;
            }
          });
        }
      }
    } catch (_) {}
    state.quizMetaCache = map;
    return map;
  }

  async function updateQuizFullNameLine(quizObj, data) {
    const hasExplicitQuiz = Boolean(
      (data && (data.configFile || data.subject || data.quizName || data.title)) ||
      (quizObj && (quizObj.configFile || quizObj.subject || quizObj.title))
    );
    if (state.selectedQuiz === 'all' && !hasExplicitQuiz) {
      const allOpt = $('#selectQuizStats option[value="all"]');
      setQuizFullNameLine(allOpt ? allOpt.textContent : I18n.t('stats.all_quizzes_combined', null, 'All quizzes (combined)'));
      return;
    }

    const configFile = (quizObj && quizObj.configFile) || (data && data.configFile) || state.activeConfigFile || '';
    let subject = (data && (data.subject || data.quizName)) || (quizObj && quizObj.subject) || '';
    let title = (data && data.title) || (quizObj && quizObj.title) || '';

    if (configFile) {
      const cache = await loadQuizMetaCache();
      const meta = cache[String(configFile).toLowerCase()];
      if (meta) {
        subject = meta.subject || subject;
        title = meta.title || title;
      }
    }

    if (!subject) subject = (quizObj && quizObj.name) || state.selectedQuiz || '';
    if (!title) title = subject;

    let fullName = title || subject;
    if (subject && title && String(subject).toLowerCase() !== String(title).toLowerCase()) {
      fullName = `${subject} (${title})`;
    }
    setQuizFullNameLine(fullName);
  }

  function populateQuizDropdown(quizzes, selectedSlug) {
    const sel = $('#selectQuizStats');
    if (!sel) return;

    if (!Array.isArray(quizzes) || quizzes.length === 0) {
      sel.innerHTML = '<option value="quizz">Kryptologia (quizz.stat)</option>';
      return;
    }

    const optionsHtml = [];
    optionsHtml.push(`<option value="all" ${selectedSlug === 'all' ? 'selected' : ''}>${escapeHtml(I18n.t('stats.all_quizzes_combined', null, 'All quizzes (combined)'))}</option>`);

    quizzes.forEach(q => {
      const isSel = (q.slug === selectedSlug || q.id === selectedSlug);
      const activeMark = q.isActive ? '[AKTYWNY] ' : '';
      const recsBadge = (q.recordCount !== undefined) ? I18n.t('stats.stat_records_badge', {count: q.recordCount}, ` [${q.recordCount} attempts]`) : '';
      const name = q.name || q.slug || 'quizz';
      optionsHtml.push(`<option value="${escapeHtml(q.slug)}" ${isSel ? 'selected' : ''}>${activeMark}${escapeHtml(name)}${recsBadge}</option>`);
    });

    sel.innerHTML = optionsHtml.join('');
  }

  async function resetSelectedQuizStats() {
    const sel = $('#selectQuizStats');
    const slug = sel ? sel.value : (state.selectedQuiz || 'quizz');

    if (slug === 'all') {
      return resetAllQuizzesStats();
    }

    const currentQuizObj = (state.availableQuizzes || []).find(q => q.slug === slug);
    const quizName = currentQuizObj ? currentQuizObj.name : slug;

    const confirmed = confirm(
      I18n.t('stats.confirm_reset_quiz', {slug: quizName}, `Are you sure you want to clear statistics, logs and IP registry for the selected quiz:\n\n» ${quizName}\n\nThis will:\n- Reset statistics file (*.stat) and IP registry for this quiz\n- Remove student attempt history for this quiz\n- Unblock students for this quiz.\n\nQuestion files (*.json, *.txt) and other quiz statistics will remain UNTOUCHED.\n\nContinue?`)
    );
    if (!confirmed) return;

    $('#statusDot').style.background = '#f59e0b';
    $('#statusText').textContent = I18n.t('stats.reset_all_in_progress', null, `Clearing data for quiz '${slug}'...`);

    const endpoints = [
      `save_config.php?action=reset_stats&quiz=${encodeURIComponent(slug)}`,
      `../save_summary.php?action=reset_stats&quiz=${encodeURIComponent(slug)}`,
      `/api/reset_stats?quiz=${encodeURIComponent(slug)}`,
      'save_config.php',
      '../save_summary.php'
    ];

    let ok = false;
    let respMsg = '';

    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'reset_stats', quiz: slug })
        });
        if (res.ok) {
          const data = await res.json().catch(() => null);
          if (data && data.ok) {
            ok = true;
            respMsg = data.message;
            break;
          }
        }
      } catch (_) {}
    }

    if (!ok) {
      for (const ep of [`save_config.php?action=reset_stats&quiz=${encodeURIComponent(slug)}`, `../save_summary.php?action=reset_stats&quiz=${encodeURIComponent(slug)}`, `/api/reset_stats?quiz=${encodeURIComponent(slug)}`]) {
        try {
          const res = await fetch(ep);
          if (res.ok) {
            const data = await res.json().catch(() => null);
            if (data && data.ok) {
              ok = true;
              respMsg = data.message;
              break;
            }
          }
        } catch (_) {}
      }
    }

    if (ok) {
      alert(respMsg || I18n.t('stats.reset_quiz_success', {slug: slug}, `Successfully reset data for quiz '${slug}'.`));
      state.rawRecords = [];
      state.ipRegistry = {};
      state.filterGrade = 'all';
      await loadStatsData(slug);
    } else {
      alert(I18n.t('stats.reset_quiz_fail', {slug: slug}, `Failed to clear statistics for quiz '${slug}'. Check write permissions on server.`));
      $('#statusDot').style.background = 'var(--danger)';
      $('#statusText').textContent = I18n.t('common.error', null, 'Error');
    }
  }

  async function resetAllQuizzesStats() {
    const confirmed = confirm(
      I18n.t('stats.confirm_reset_all', null, "WARNING: RESET ALL STATISTICS\n\nAre you sure you want to clear statistics, IP registries and logs for ALL quizzes at once?\n\nThis will:\n- Clear statistics files (*.stat) of all quizzes\n- Reset IP registries of all configurations\n- Remove history of all student attempts.\n\nQuestion files (*.json, *.txt) will remain COMPLETELY UNTOUCHED.\n\nThis operation is irreversible. Continue?")
    );
    if (!confirmed) return;

    $('#statusDot').style.background = '#f59e0b';
    $('#statusText').textContent = I18n.t('stats.reset_all_in_progress', null, 'Clearing statistics for all quizzes...');

    const endpoints = [
      'save_config.php?action=reset_stats&quiz=all',
      '../save_summary.php?action=reset_stats&quiz=all',
      '/api/reset_stats?quiz=all',
      'save_config.php',
      '../save_summary.php'
    ];

    let ok = false;
    let respMsg = '';

    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'reset_stats', quiz: 'all' })
        });
        if (res.ok) {
          const data = await res.json().catch(() => null);
          if (data && data.ok) {
            ok = true;
            respMsg = data.message;
            break;
          }
        }
      } catch (_) {}
    }

    if (!ok) {
      for (const ep of ['save_config.php?action=reset_stats&quiz=all', '../save_summary.php?action=reset_stats&quiz=all', '/api/reset_stats?quiz=all']) {
        try {
          const res = await fetch(ep);
          if (res.ok) {
            const data = await res.json().catch(() => null);
            if (data && data.ok) {
              ok = true;
              respMsg = data.message;
              break;
            }
          }
        } catch (_) {}
      }
    }

    if (ok) {
      alert(respMsg || I18n.t('stats.reset_all_success', null, 'Successfully reset all statistics, logs and IP registries.'));
      state.rawRecords = [];
      state.ipRegistry = {};
      state.filterGrade = 'all';
      await loadStatsData('all');
    } else {
      alert(I18n.t('stats.reset_all_fail', null, 'Failed to clear statistics. Check write permissions on server.'));
      $('#statusDot').style.background = 'var(--danger)';
      $('#statusText').textContent = I18n.t('common.error', null, 'Error');
    }
  }

  function toggleSelectAll(select) {
    const visible = getVisibleResultsRecords();
    if (select) {
      visible.forEach(r => state.selectedRecordIds.add(r.id));
    } else {
      visible.forEach(r => state.selectedRecordIds.delete(r.id));
    }
    renderResultsTable();
    updateSelectionUi();
  }

  function updateSelectionUi() {
    const totalSelected = state.selectedRecordIds.size;
    const badge = $('#selectedCountBadge');
    if (badge) badge.textContent = String(totalSelected);

    const visible = getVisibleResultsRecords();
    const chkAll = $('#chkSelectAllRecords');
    if (chkAll) {
      if (visible.length === 0) {
        chkAll.checked = false;
        chkAll.indeterminate = false;
      } else {
        const visibleSelected = visible.filter(r => state.selectedRecordIds.has(r.id)).length;
        if (visibleSelected === 0) {
          chkAll.checked = false;
          chkAll.indeterminate = false;
        } else if (visibleSelected === visible.length) {
          chkAll.checked = true;
          chkAll.indeterminate = false;
        } else {
          chkAll.checked = false;
          chkAll.indeterminate = true;
        }
      }
    }

    updateAdditionalQuestionsButtonState();
  }

  async function loadStatsData(requestedQuiz = null) {
    state.selectedRecordIds.clear();
    state.focusedRecordKey = null;
    updateSelectionUi();
    $('#statusDot').style.background = '#f59e0b';
    $('#statusText').textContent = I18n.t('stats.loading_data', null, 'Loading data from server...');

    // Jeśli requestedQuiz nie jest podany i state.selectedQuiz nie jest jeszcze ustawiony (pierwsze załadowanie),
    // targetQuiz pozostaje pusty (""), dzięki czemu serwer domyślnie zwróci statystyki dla AKTYWNEJ konfiguracji!
    const targetQuiz = (requestedQuiz !== null) ? requestedQuiz : (state.selectedQuiz || '');

    const quizQuery = targetQuiz ? `&quiz=${encodeURIComponent(targetQuiz)}` : '';
    const quizQueryFirst = targetQuiz ? `?quiz=${encodeURIComponent(targetQuiz)}` : '';

    const endpoints = [
      `save_config.php?action=get_stats${quizQuery}`,
      `api/stats${quizQueryFirst}`,
      `../save_summary.php?action=get_stats${quizQuery}`,
      `save_summary.php?action=get_stats${quizQuery}`,
      '../questions/quizz_stats.json',
      'questions/quizz_stats.json',
      'quizz_stats.json',
      '../quizz_stats.json',
      '../questions/quizz_registry.json',
      'questions/quizz_registry.json',
      'quizz_registry.json',
      '../quizz_registry.json'
    ];

    let loaded = false;
    for (const ep of endpoints) {
      try {
        const sep = ep.includes('?') ? '&' : '?';
        const res = await fetch(`${ep}${sep}t=${Date.now()}`);
        if (!res.ok) continue;
        const data = await res.json();
        if (data && (data.ok || (typeof data === 'object' && !Array.isArray(data)))) {
          state.rawRecords = data.records || [];
          state.rawSummary = data.summary || {};
          state.rawStatsData = data;
          state.ipRegistry = data.ipRegistry || (data.records ? {} : data);
          state.selectedQuiz = data.selectedQuiz || targetQuiz || 'quizz';
          state.activeConfigFile = data.activeConfig || `${state.selectedQuiz}.conf`;
          state.statsFileName = data.statsFile || (state.selectedQuiz === 'quizz' ? 'quizz_stats.json' : `quizz_stats_${state.selectedQuiz}.json`);
          state.availableQuizzes = data.availableQuizzes || [];
          state.quizGrades = data.grades || {};
          state.additionalQuestionsConfig = data.additionalQuestionsConfig || { enabled: false, multi: 0, single: 0, open: 0 };
          state.additionalQuestionsConfigsByQuiz = data.additionalQuestionsConfigsByQuiz || {};

          populateQuizDropdown(state.availableQuizzes, state.selectedQuiz);

          if (Array.isArray(state.rawRecords) && state.rawRecords.length > 0) {
            state.rawRecords.forEach(r => {
              if (r.points === null || r.percentage === null || r.correct === null) {
                // Odzyskiwanie danych z rejestru ipRegistry w razie wcześniejszego zapisu z wyłączonymi flagami
                if (state.ipRegistry && typeof state.ipRegistry === 'object') {
                  for (const info of Object.values(state.ipRegistry)) {
                    const tests = Array.isArray(info.tests) ? info.tests : [];
                    for (const t of tests) {
                      if ((t.student && t.student === r.student) || (t.album && t.album === r.studentId) || (t.finishedAt && t.finishedAt === r.finishedAt)) {
                        if (r.points === null && t.points != null) r.points = t.points;
                        if (r.maxPoints === null && t.maxPoints != null) r.maxPoints = t.maxPoints;
                        if (r.percentage === null && t.percentage != null) r.percentage = t.percentage;
                        if (r.correct === null && t.correct != null) r.correct = t.correct;
                        if (r.wrong === null && t.wrong != null) r.wrong = t.wrong;
                        if (r.unanswered === null && t.unanswered != null) r.unanswered = t.unanswered;
                        if ((!r.grade || r.grade === '-') && t.grade) r.grade = t.grade;
                        if (r.passed === null && t.passed !== undefined) r.passed = t.passed;
                        break;
                      }
                    }
                  }
                }
                // Fallback from questions when aggregate values were omitted
                if ((r.points === null || r.percentage === null) && Array.isArray(r.questions) && r.questions.length > 0) {
                  let pts = 0, maxPts = 0, corr = 0, wr = 0;
                  const fallbackPerQ = (r.maxPoints != null && Number(r.maxPoints) > 0) ? (Number(r.maxPoints) / r.questions.length) : 1;
                  r.questions.forEach(q => {
                    const qm = (q.maxPoints != null && Number(q.maxPoints) > 0) ? Number(q.maxPoints) : fallbackPerQ;
                    const qp = (q.points != null && isFinite(Number(q.points))) ? Number(q.points) : (q.status === 'correct' ? qm : 0);
                    pts += qp;
                    maxPts += qm;
                    if (q.status === 'correct') corr++;
                    else if (q.status === 'wrong') wr++;
                  });
                  if (r.points === null) r.points = Math.round(pts * 100) / 100;
                  if (r.maxPoints === null) r.maxPoints = Math.round(maxPts * 100) / 100;
                  if (r.correct === null) r.correct = corr;
                  if (r.wrong === null) r.wrong = wr;
                  if (r.unanswered === null) r.unanswered = r.questions.length - corr - wr;
                  if (r.percentage === null && r.maxPoints > 0) r.percentage = Math.round((r.points / r.maxPoints) * 1000) / 10;
                }
              }
            });
          }

          if (state.rawRecords.length === 0 && Object.keys(state.ipRegistry).length > 0) {
            const recs = [];
            let rId = 1;
            Object.entries(state.ipRegistry).forEach(([ip, info]) => {
              const tests = Array.isArray(info.tests) ? info.tests : [];
              if (tests.length > 0) {
                tests.forEach(t => {
                  recs.push({
                    id: rId++,
                    quiz: state.selectedQuiz,
                    quizName: state.selectedQuiz,
                    student: t.student || 'Student',
                    studentId: t.album || '-',
                    group: t.group || '-',
                    startedAt: t.startedAt || info.startedAt || '',
                    finishedAt: t.finishedAt || info.lastCompletedAt || '',
                    durationSeconds: t.durationSeconds,
                    totalQuestions: t.totalQuestions || info.totalQuestions || null,
                    correct: t.correct ?? info.correct ?? null,
                    wrong: t.wrong ?? info.wrong ?? null,
                    unanswered: t.unanswered ?? info.unanswered ?? null,
                    avgTimePerQuestionSeconds: t.avgTimePerQuestionSeconds || info.avgTimePerQuestionSeconds || null,
                    avgTimePerQuestion: t.avgTimePerQuestion || info.avgTimePerQuestion || null,
                    points: t.points,
                    maxPoints: t.maxPoints,
                    percentage: t.percentage !== undefined ? t.percentage : ((t.points != null && t.maxPoints) ? Math.round((t.points / t.maxPoints) * 1000) / 10 : null),
                    grade: t.grade || (t.points != null ? '3.0' : 'brak'),
                    passed: t.passed !== undefined ? t.passed : (t.grade ? t.grade !== '2.0' : true),
                    ip: ip,
                    repeatAttempt: (t.attemptNumber || 1) > 1,
                    modules: {}
                  });
                });
              }
            });
            if (recs.length > 0) {
              state.rawRecords = recs;
            }
          }
          $('#lblFileName').textContent = state.statsFileName;
          if ($('#lblConfigName')) {
            const activeQuizObj = (state.availableQuizzes || []).find(q => q.slug === state.selectedQuiz);
            $('#lblConfigName').textContent = activeQuizObj ? (activeQuizObj.configFile || activeQuizObj.name) : state.activeConfigFile;
          }
          $('#lblLastUpdate').textContent = data.updatedAt || new Date().toLocaleString();
          const activeQuizObj = (state.availableQuizzes || []).find(q => q.slug === state.selectedQuiz);
          if ($('#lblActiveQuiz')) {
            $('#lblActiveQuiz').textContent = state.selectedQuiz === 'all' ? I18n.t('stats.all_quizzes_combined', null, 'All quizzes (combined)') : (activeQuizObj ? activeQuizObj.name : state.selectedQuiz);
          }
          await updateQuizFullNameLine(activeQuizObj, data);
          loaded = true;
          break;
        }
      } catch (err) {}
    }

    if (loaded) {
      $('#statusDot').style.background = 'var(--success)';
      $('#statusText').textContent = I18n.t('stats.status_loaded_records', {count: state.rawRecords.length}, `Successfully loaded ${state.rawRecords.length} records`);
      populateGroupFilter();
      applyFiltersAndRender();
      loadActiveSessions();
    } else {
      // Fallback: próba bezpośredniego odczytu pliku tekstowego jeśli dostępny
      tryDirectSummaryText();
    }
  }

  async function tryDirectSummaryText() {
    const candidates = [
      '../questions/quizz_summary.txt',
      'questions/quizz_summary.txt',
      'quizz_summary.txt',
      '../quizz_summary.txt'
    ];
    for (const p of candidates) {
      try {
        const res = await fetch(`${p}?t=${Date.now()}`);
        if (res.ok) {
          const txt = await res.text();
          if (txt && txt.trim()) {
            parseAndApplySummaryText(txt, p);
            return;
          }
        }
      } catch (err) {}
    }

    $('#statusDot').style.background = 'var(--danger)';
    $('#statusText').textContent = I18n.t('stats.status_no_api', null, 'No server API connection. Use "Load file from disk" button above to load a *.stat file.');
    renderEmptyState();
  }

  function onLocalFileSelected(e) {
    const file = e.target.files && e.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (evt) => {
      const content = evt.target.result;
      if (file.name.endsWith('.json') || file.name.endsWith('.stat')) {
        try {
          const data = JSON.parse(content);
          if (data && data.records) {
            state.rawRecords = data.records;
            state.rawSummary = data.summary || {};
            state.rawStatsData = data;
            state.ipRegistry = data.ipRegistry || {};
            state.quizGrades = data.grades || {};
            state.filterGrade = 'all';
            if (data.subject || data.quizName) {
              if ($('#lblActiveQuiz')) $('#lblActiveQuiz').textContent = data.quizName || data.subject;
            }
            if (data.configFile && $('#lblConfigName')) {
              $('#lblConfigName').textContent = data.configFile;
            }
            updateQuizFullNameLine(null, data);
          } else if (data && typeof data === 'object') {
            state.ipRegistry = data;
            const recs = [];
            let rId = 1;
            Object.entries(data).forEach(([ip, info]) => {
              const tests = Array.isArray(info.tests) ? info.tests : [];
              if (tests.length > 0) {
                tests.forEach(t => {
                  recs.push({
                    id: rId++,
                    student: t.student || 'Student',
                    studentId: t.album || '-',
                    group: t.group || '-',
                    finishedAt: t.finishedAt || info.lastCompletedAt || '',
                    durationSeconds: t.durationSeconds,
                    points: t.points,
                    maxPoints: t.maxPoints,
                    percentage: (t.points != null && t.maxPoints) ? Math.round((t.points / t.maxPoints) * 1000) / 10 : null,
                    grade: t.grade || (t.points != null ? '3.0' : 'brak'),
                    passed: t.grade ? t.grade !== '2.0' : true,
                    ip: ip,
                    modules: {}
                  });
                });
              } else if (info.students && info.students.length > 0) {
                info.students.forEach(st => {
                  recs.push({
                    id: rId++,
                    student: st,
                    studentId: '-',
                    group: '-',
                    finishedAt: info.lastCompletedAt || info.firstCompletedAt || '',
                    durationSeconds: info.durationSeconds,
                    points: info.points,
                    maxPoints: info.maxPoints,
                    percentage: (info.points != null && info.maxPoints) ? Math.round((info.points / info.maxPoints) * 1000) / 10 : null,
                    grade: '3.0',
                    passed: true,
                    ip: ip,
                    modules: {}
                  });
                });
              }
            });
            if (recs.length > 0) {
              state.rawRecords = recs;
            }
          }
          $('#lblFileName').textContent = file.name;
          $('#lblLastUpdate').textContent = new Date().toLocaleString();
          $('#statusDot').style.background = 'var(--success)';
          $('#statusText').textContent = I18n.t('stats.status_loaded_json', {name: file.name, count: state.rawRecords.length}, `Loaded from JSON file: ${file.name} (${state.rawRecords.length} records)`);
          populateGroupFilter();
          applyFiltersAndRender();
          return;
        } catch (err) {}
      }
      parseAndApplySummaryText(content, file.name);
    };
    reader.readAsText(file, 'utf-8');
  }

  function parseAndApplySummaryText(text, sourceName) {
    state.rawRecords = parseSummaryTextClient(text);
    state.quizGrades = {};
    state.filterGrade = 'all';
    $('#lblFileName').textContent = sourceName;
    $('#lblLastUpdate').textContent = new Date().toLocaleString();
    $('#statusDot').style.background = 'var(--success)';
    $('#statusText').textContent = I18n.t('stats.status_processed_local', {count: state.rawRecords.length, source: sourceName}, `Processed locally ${state.rawRecords.length} records (${sourceName})`);
    setQuizFullNameLine(sourceName);
    populateGroupFilter();
    applyFiltersAndRender();
  }

  function parseSummaryTextClient(text) {
    const lines = text.split(/\r?\n/);
    const blocks = [];
    let current = [];

    for (const line of lines) {
      current.push(line);
      if (line.includes('META_SERVER:')) {
        blocks.push(current.join('\n').trim());
        current = [];
      }
    }
    if (current.length && current.join('\n').trim()) {
      blocks.push(current.join('\n').trim());
    }

    const validBlocks = blocks.filter(b => {
      const clean = b.trim();
      if (!clean) return false;
      const bLines = clean.split('\n').map(l => l.trim()).filter(Boolean);
      if (bLines.length > 0 && bLines.every(l => l.startsWith('#'))) return false;
      const hasStudent = /Student\s*:\s*[^\r\n]+/i.test(clean);
      const hasMeta = clean.includes('META_SERVER:');
      if (!hasStudent && !hasMeta) return false;
      return true;
    });

    return validBlocks.map((block, idx) => {
      const mStudent = block.match(/Student\s*:\s*([^\r\n]+)/i);
      const student = mStudent ? mStudent[1].trim() : `Student #${idx + 1}`;

      const mAlbum = block.match(/(?:Numer\s+albumu|Album|Nr\s+albumu)\s*:\s*([^\r\n]+)/i);
      const album = mAlbum ? mAlbum[1].trim() : '-';

      const mGroup = block.match(/Grupa\s*:\s*([^\r\n]+)/i);
      const group = mGroup ? mGroup[1].trim() : '-';

      const mDur = block.match(/Czas\s+trwania\s*:\s*(\d+)/i);
      const durationSeconds = mDur ? parseInt(mDur[1], 10) : null;

      const mDate = block.match(/Data\s+zakończenia\s*:\s*([^\r\n]+)/i);
      const finishedAt = mDate ? mDate[1].trim() : '';

      let points = null, maxPoints = null;
      const mPts = block.match(/Punkty\s*:\s*([\d.,]+)\s*\/\s*([\d.,]+)/i);
      if (mPts) {
        points = parseFloat(mPts[1].replace(',', '.'));
        maxPoints = parseFloat(mPts[2].replace(',', '.'));
      } else {
        const mPtsSingle = block.match(/Punkty\s*:\s*([\d.,]+)/i);
        if (mPtsSingle) {
          points = parseFloat(mPtsSingle[1].replace(',', '.'));
          maxPoints = points;
        }
      }

      let percentage = null;
      const mPct = block.match(/Procent\s*:\s*([\d.,]+)/i);
      if (mPct) {
        percentage = parseFloat(mPct[1].replace(',', '.'));
      } else if (points !== null && maxPoints && maxPoints > 0) {
        percentage = Math.round((points / maxPoints) * 1000) / 10;
      }

      let grade = '3.0';
      const mGrd = block.match(/Ocena\s*:\s*([\d.,]+)/i);
      if (mGrd) {
        grade = mGrd[1].replace(',', '.');
      } else if (percentage !== null) {
        if (percentage >= 90) grade = '5.0';
        else if (percentage >= 80) grade = '4.5';
        else if (percentage >= 70) grade = '4.0';
        else if (percentage >= 60) grade = '3.5';
        else if (percentage >= 50) grade = '3.0';
        else grade = '2.0';
      }

      let passed = grade !== '2.0';
      if (block.toLowerCase().includes('(zaliczony)')) passed = true;
      else if (block.toLowerCase().includes('(niezaliczony)')) passed = false;

      const mCor = block.match(/Poprawne\s*:\s*(\d+)/i);
      const correct = mCor ? parseInt(mCor[1], 10) : null;

      const mWrg = block.match(/Błędne\s*:\s*(\d+)/i);
      const wrong = mWrg ? parseInt(mWrg[1], 10) : null;

      const mMeta = block.match(/META_SERVER:\s*(\{.*?\})/);
      let meta = {};
      if (mMeta) {
        try { meta = JSON.parse(mMeta[1]); } catch (e) {}
      }

      const mIp = block.match(/IP(?:\s+studenta)?\s*:\s*([^\r\n]+)/i);
      const ip = meta.ip || (mIp ? mIp[1].trim() : '127.0.0.1');
      const receivedAt = meta.receivedAt || finishedAt;
      const repeatAttempt = Boolean(meta.repeatAttempt);

      // Moduły
      const modules = {};
      const modRegex = /^([A-Za-z0-9_]+)\s*:\s*([\d.,]+)\/([\d.,]+)\s*pkt/gm;
      let mm;
      while ((mm = modRegex.exec(block)) !== null) {
        modules[mm[1]] = {
          points: parseFloat(mm[2].replace(',', '.')),
          maxPoints: parseFloat(mm[3].replace(',', '.'))
        };
      }

      return {
        id: idx + 1,
        student,
        studentId: album,
        group,
        finishedAt: finishedAt || receivedAt,
        receivedAt,
        durationSeconds,
        points,
        maxPoints,
        percentage,
        grade,
        passed,
        correct,
        wrong,
        ip,
        repeatAttempt,
        modules,
        rawText: block
      };
    });
  }

  function populateGroupFilter() {
    const groups = new Set();
    state.rawRecords.forEach(r => {
      if (r.group && r.group !== '-') groups.add(r.group);
    });

    const select = $('#filterGroup');
    const curVal = select.value;
    select.innerHTML = `<option value="all">${escapeHtml(I18n.t('stats.filter_all_groups', null, 'All groups'))}</option>` +
      Array.from(groups).sort().map(g => `<option value="${escapeHtml(g)}">${escapeHtml(I18n.t('stats.th_group', null, 'Group'))} ${escapeHtml(g)}</option>`).join('');
    if (groups.has(curVal)) select.value = curVal;
  }

  function applyFiltersAndRender() {
    let list = [...state.rawRecords];

    // Filtr grupy
    if (state.filterGroup !== 'all') {
      list = list.filter(r => r.group === state.filterGroup);
    }

    // Filtr statusu zaliczenia
    if (state.filterStatus === 'passed') {
      list = list.filter(r => r.passed);
    } else if (state.filterStatus === 'failed') {
      list = list.filter(r => !r.passed);
    } else if (state.filterStatus === 'repeat') {
      list = list.filter(r => r.repeatAttempt);
    } else if (state.filterStatus === 'unchecked') {
      list = list.filter(r => {
        const rQuestions = Array.isArray(r.questions) ? r.questions : [];
        return rQuestions.some(q => (q.type === 'open' || q.typ === 'open') && !q.checked && !q.isGraded && q.status !== 'graded' && q.status !== 'checked' && (!q.points || Number(q.points) <= 0));
      });
    }

    // Wyszukiwarka
    if (state.searchQuery) {
      const q = state.searchQuery;
      list = list.filter(r =>
        (r.student && r.student.toLowerCase().includes(q)) ||
        (r.studentId && r.studentId.toLowerCase().includes(q)) ||
        (r.group && r.group.toLowerCase().includes(q)) ||
        (r.ip && r.ip.toLowerCase().includes(q))
      );
    }

    state.filteredRecords = list;

    // Render poszczególnych sekcji
    renderKpis();
    renderDonutChart();
    renderBarChart();
    renderComparisonPanels();
    renderGradeFilterButtons();
    renderResultsTable();
    renderIpsTable();
    updateAspectVisibility();
  }

  function updateAspectVisibility() {
    const a = state.currentAspect;
    const chartsSec = $('#chartsSection');
    const compSec = $('#comparisonSection');
    const studentsSec = $('#studentsSection');
    const ipsSec = $('#ipsSection');
    const liveSec = $('#liveSessionsSection');

    if (a === 'all') {
      chartsSec.hidden = false;
      if (compSec) compSec.hidden = false;
      studentsSec.hidden = false;
      ipsSec.hidden = false;
      if (liveSec) liveSec.hidden = false;
    } else if (a === 'live') {
      chartsSec.hidden = true;
      if (compSec) compSec.hidden = true;
      studentsSec.hidden = true;
      ipsSec.hidden = true;
      if (liveSec) liveSec.hidden = false;
    } else if (a === 'ips') {
      chartsSec.hidden = true;
      if (compSec) compSec.hidden = true;
      studentsSec.hidden = true;
      ipsSec.hidden = false;
      if (liveSec) liveSec.hidden = true;
    } else {
      chartsSec.hidden = false;
      if (compSec) compSec.hidden = false;
      studentsSec.hidden = false;
      ipsSec.hidden = true;
      if (liveSec) liveSec.hidden = true;
      if (a === 'grades') {
        state.barChartMetric = 'grades';
        $('#barChartMetricSelect').value = 'grades';
      } else if (a === 'duration') {
        state.barChartMetric = 'duration';
        $('#barChartMetricSelect').value = 'duration';
      } else if (a === 'points' || a === 'percentage') {
        state.barChartMetric = 'percentage';
        $('#barChartMetricSelect').value = 'percentage';
      }
      renderBarChart();
    }
  }

  // PANELE ANALIZ PORÓWNAWCZYCH
  function renderComparisonPanels() {
    const list = state.filteredRecords;

    // 1. Porównanie grup studenckich
    const groupsBody = $('#groupsComparisonBody');
    if (groupsBody) {
      if (!list.length) {
        groupsBody.innerHTML = `<tr><td colspan="6" style="text-align:center;padding:16px;color:var(--muted)">${escapeHtml(I18n.t('stats.no_data', null, 'No data'))}</td></tr>`;
      } else {
        const groupMap = {};
        list.forEach(r => {
          const g = r.group && r.group.trim() !== '' ? r.group.trim() : I18n.t('stats.no_group_label', null, '(no group)');
          if (!groupMap[g]) {
            groupMap[g] = { attempts: 0, passed: 0, percentages: [], durations: [], grades: {} };
          }
          groupMap[g].attempts++;
          if (r.passed) groupMap[g].passed++;
          if (typeof r.percentage === 'number' && !isNaN(r.percentage)) {
            groupMap[g].percentages.push(r.percentage);
          }
          if (typeof r.durationSeconds === 'number' && !isNaN(r.durationSeconds) && r.durationSeconds > 0) {
            groupMap[g].durations.push(r.durationSeconds);
          }
          if (r.grade && r.grade !== '-') {
            groupMap[g].grades[r.grade] = (groupMap[g].grades[r.grade] || 0) + 1;
          }
        });

        const sortedGroups = Object.entries(groupMap).sort((a, b) => b[1].attempts - a[1].attempts);
        groupsBody.innerHTML = sortedGroups.map(([grpName, gData]) => {
          const avgPct = gData.percentages.length
            ? Math.round((gData.percentages.reduce((a, b) => a + b, 0) / gData.percentages.length) * 10) / 10
            : 0;
          const passRate = gData.attempts > 0 ? Math.round((gData.passed / gData.attempts) * 100) : 0;
          const avgDurSec = gData.durations.length
            ? Math.round(gData.durations.reduce((a, b) => a + b, 0) / gData.durations.length)
            : 0;
          const durText = avgDurSec > 0
            ? `${Math.floor(avgDurSec / 60)}m ${avgDurSec % 60}s`
            : '-';

          // Wyznaczenie dominanty oceny
          let topGrade = '-';
          let topGradeCount = 0;
          Object.entries(gData.grades).forEach(([grd, cnt]) => {
            if (cnt > topGradeCount) {
              topGradeCount = cnt;
              topGrade = grd;
            }
          });

          const barColor = passRate >= 60 ? 'var(--success)' : (passRate >= 40 ? 'var(--warning)' : 'var(--danger)');

          return `
            <tr>
              <td><span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:700">${escapeHtml(grpName)}</span></td>
              <td style="text-align:center;font-weight:600">${gData.attempts}</td>
              <td style="text-align:center;font-weight:700">${avgPct}%</td>
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <div style="flex:1;background:#e2e8f0;border-radius:4px;height:7px;overflow:hidden">
                    <div style="width:${passRate}%;background:${barColor};height:100%"></div>
                  </div>
                  <span style="font-weight:700;font-size:0.8rem;color:${barColor};min-width:32px;text-align:right">${passRate}%</span>
                </div>
              </td>
              <td style="text-align:center;font-family:var(--mono);font-size:0.8rem">${escapeHtml(durText)}</td>
              <td style="text-align:center">
                ${topGrade !== '-' ? `<span class="badge badge-grade badge-grade-${topGrade.replace('.', '')}">${topGrade}</span>` : '-'}
              </td>
            </tr>
          `;
        }).join('');
      }
    }

    // 2. Korelacja czasu do wyników
    const timeBody = $('#timeCorrelationBody');
    if (timeBody) {
      if (!list.length) {
        timeBody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:16px;color:var(--muted)"><?= htmlspecialchars(__t('common.no_data', [], 'No data')) ?></td></tr>';
      } else {
        const timeRanges = [
          { key: 'fast', label: I18n.t('stats.time_range_fast', null, '< 5 min (Express)'), filter: (s) => s < 300, note: I18n.t('stats.time_note_fast', null, 'Rushing and superficial reading of questions.') },
          { key: 'opt', label: I18n.t('stats.time_range_opt', null, '5 – 15 min (Optimal)'), filter: (s) => s >= 300 && s < 900, note: I18n.t('stats.time_note_opt', null, 'Balanced solving pace, good concentration.') },
          { key: 'mid', label: I18n.t('stats.time_range_mid', null, '15 – 25 min (Moderate)'), filter: (s) => s >= 900 && s < 1500, note: I18n.t('stats.time_note_mid', null, 'Thorough analysis of options, calm approach.') },
          { key: 'slow', label: I18n.t('stats.time_range_slow', null, '> 25 min (Extended)'), filter: (s) => s >= 1500, note: I18n.t('stats.time_note_slow', null, 'Time limit exhausted or difficulties with questions.') }
        ];

        timeBody.innerHTML = timeRanges.map((range) => {
          const matched = list.filter(r => typeof r.durationSeconds === 'number' && !isNaN(r.durationSeconds) && range.filter(r.durationSeconds));
          const count = matched.length;
          const share = list.length > 0 ? Math.round((count / list.length) * 100) : 0;
          const passedCount = matched.filter(r => r.passed).length;
          const passRate = count > 0 ? Math.round((passedCount / count) * 100) : 0;
          const avgPct = count > 0
            ? Math.round((matched.reduce((acc, r) => acc + (r.percentage || 0), 0) / count) * 10) / 10
            : 0;

          const barColor = passRate >= 60 ? 'var(--success)' : (passRate >= 40 ? 'var(--warning)' : 'var(--danger)');

          return `
            <tr>
              <td><strong>${escapeHtml(range.label)}</strong></td>
              <td style="text-align:center;font-weight:600">${count} <span style="font-size:0.75rem;color:var(--muted)">(${share}%)</span></td>
              <td style="text-align:center;font-weight:700">${count > 0 ? avgPct + '%' : '-'}</td>
              <td>
                ${count > 0 ? `
                  <div style="display:flex;align-items:center;gap:6px">
                    <div style="flex:1;background:#e2e8f0;border-radius:4px;height:7px;overflow:hidden">
                      <div style="width:${passRate}%;background:${barColor};height:100%"></div>
                    </div>
                    <span style="font-weight:700;font-size:0.8rem;color:${barColor};min-width:32px;text-align:right">${passRate}%</span>
                  </div>
                ` : '<span style="color:var(--muted);font-size:0.8rem">-</span>'}
              </td>
              <td style="font-size:0.78rem;color:var(--muted);line-height:1.3">${escapeHtml(range.note)}</td>
            </tr>
          `;
        }).join('');
      }
    }
  }

  // OBLICZENIA STATYSTYCZNE
  function calcStats(numbers) {
    if (!numbers.length) return { mean: 0, median: 0, min: 0, max: 0 };
    const sorted = [...numbers].sort((a, b) => a - b);
    const sum = sorted.reduce((acc, v) => acc + v, 0);
    const mean = sum / sorted.length;
    let median = 0;
    const mid = Math.floor(sorted.length / 2);
    if (sorted.length % 2 === 0) {
      median = (sorted[mid - 1] + sorted[mid]) / 2;
    } else {
      median = sorted[mid];
    }
    return {
      mean,
      median,
      min: sorted[0],
      max: sorted[sorted.length - 1]
    };
  }

  function renderKpis() {
    const list = state.filteredRecords;
    const total = list.length;
    const uniqueStudents = new Set(list.map(r => r.student).filter(Boolean)).size;

    $('#kpiTotalTests').textContent = total;
    $('#kpiUniqueStudents').textContent = I18n.t('stats.kpi_unique_students', {count: uniqueStudents}, `unique students: ${uniqueStudents}`);

    if (!total) {
      $('#kpiPassRate').textContent = '0%';
      $('#kpiPassCounts').textContent = I18n.t('stats.no_data_short', null, 'no data');
      $('#kpiPassBar').style.width = '0%';
      $('#kpiMean').textContent = '-';
      $('#kpiMedian').textContent = '-';
      $('#kpiMax').textContent = '-';
      $('#kpiMin').textContent = '-';
      if ($('#kpiMeanSub')) $('#kpiMeanSub').textContent = I18n.t('stats.no_data_short', null, 'no data');
      if ($('#kpiMedianSub')) $('#kpiMedianSub').textContent = I18n.t('stats.no_data_short', null, 'no data');
      if ($('#kpiMaxSub')) $('#kpiMaxSub').textContent = I18n.t('stats.no_data_short', null, 'no data');
      if ($('#kpiMinSub')) $('#kpiMinSub').textContent = I18n.t('stats.no_data_short', null, 'no data');
      return;
    }

    const passedCount = list.filter(r => r.passed).length;
    const failedCount = total - passedCount;
    const passPct = (passedCount / total) * 100;

    $('#kpiPassRate').textContent = `${passPct.toFixed(1)}%`;
    $('#kpiPassCounts').textContent = I18n.t('stats.pass_counts_summary', {passed: passedCount, failed: failedCount}, `${passedCount} passed / ${failedCount} failed`);
    $('#kpiPassBar').style.width = `${Math.min(100, Math.max(0, passPct))}%`;

    const a = state.currentAspect;
    let mainNumbers = [];
    let unit = '';
    let isDuration = false;

    if (a === 'points') {
      $('#lblMean').textContent = I18n.t('stats.lbl_mean_pts', null, 'Mean points');
      $('#lblMedian').textContent = I18n.t('stats.lbl_median_pts', null, 'Median points');
      $('#lblMax').textContent = I18n.t('stats.lbl_max_pts', null, 'Maximum points');
      $('#lblMin').textContent = I18n.t('stats.lbl_min_pts', null, 'Minimum points');
      mainNumbers = list.map(r => r.points).filter(v => v !== null && !isNaN(v));
      unit = ' ' + PTS_UNIT;
    } else if (a === 'grades') {
      $('#lblMean').textContent = I18n.t('stats.lbl_mean_grades', null, 'Grade average');
      $('#lblMedian').textContent = I18n.t('stats.lbl_median_grades', null, 'Median grade');
      $('#lblMax').textContent = I18n.t('stats.lbl_highest_grade', null, 'Highest grade');
      $('#lblMin').textContent = I18n.t('stats.lbl_lowest_grade', null, 'Lowest grade');
      mainNumbers = list.map(r => parseFloat(r.grade)).filter(v => !isNaN(v));
      unit = '';
    } else if (a === 'duration') {
      $('#lblMean').textContent = I18n.t('stats.lbl_mean_time', null, 'Average time');
      $('#lblMedian').textContent = I18n.t('stats.lbl_median_time', null, 'Median time');
      $('#lblMax').textContent = I18n.t('stats.lbl_longest_time', null, 'Longest time');
      $('#lblMin').textContent = I18n.t('stats.lbl_shortest_time', null, 'Shortest time');
      mainNumbers = list.map(r => r.durationSeconds).filter(v => v !== null && !isNaN(v));
      isDuration = true;
    } else {
      // Domyślnie procenty (%) lub all
      $('#lblMean').textContent = I18n.t('stats.lbl_mean_pct', null, 'Mean (%)');
      $('#lblMedian').textContent = I18n.t('stats.lbl_median_pct', null, 'Median (%)');
      $('#lblMax').textContent = I18n.t('stats.lbl_max_pct', null, 'Maximum (%)');
      $('#lblMin').textContent = I18n.t('stats.lbl_min_pct', null, 'Minimum (%)');
      mainNumbers = list.map(r => r.percentage).filter(v => v !== null && !isNaN(v));
      unit = '%';
    }

    const stats = calcStats(mainNumbers);

    if (isDuration) {
      $('#kpiMean').textContent = formatSeconds(Math.round(stats.mean));
      $('#kpiMedian').textContent = formatSeconds(Math.round(stats.median));
      $('#kpiMax').textContent = formatSeconds(stats.max);
      $('#kpiMin').textContent = formatSeconds(stats.min);

      const gradesList = list.map(r => parseFloat(r.grade)).filter(v => !isNaN(v));
      const gStats = calcStats(gradesList);
      $('#kpiMeanSub').textContent = I18n.t('stats.kpi_mean_grade_sub', {val: gStats.mean.toFixed(2)}, `Avg grade: ${gStats.mean.toFixed(2)}`);
      $('#kpiMedianSub').textContent = I18n.t('stats.kpi_median_grade_sub', {val: gStats.median.toFixed(1)}, `Med. grade: ${gStats.median.toFixed(1)}`);
      $('#kpiMaxSub').textContent = I18n.t('stats.kpi_max_duration_sub', null, 'maximum duration');
      $('#kpiMinSub').textContent = I18n.t('stats.kpi_min_duration_sub', null, 'minimum duration');
    } else {
      $('#kpiMean').textContent = `${stats.mean.toFixed(1)}${unit}`;
      $('#kpiMedian').textContent = `${stats.median.toFixed(1)}${unit}`;
      $('#kpiMax').textContent = `${stats.max.toFixed(1)}${unit}`;
      $('#kpiMin').textContent = `${stats.min.toFixed(1)}${unit}`;

      const durList = list.map(r => r.durationSeconds).filter(v => v !== null && !isNaN(v));
      const durStats = calcStats(durList);
      const gradesList = list.map(r => parseFloat(r.grade)).filter(v => !isNaN(v));
      const gStats = calcStats(gradesList);

      $('#kpiMeanSub').textContent = I18n.t('stats.kpi_mean_sub_full', {grade: gStats.mean.toFixed(2), time: formatSeconds(Math.round(durStats.mean))}, `Grades: ${gStats.mean.toFixed(2)} | Time: ${formatSeconds(Math.round(durStats.mean))}`);
      $('#kpiMedianSub').textContent = I18n.t('stats.kpi_median_sub_full', {grade: gStats.median.toFixed(1), time: formatSeconds(Math.round(durStats.median))}, `Grades: ${gStats.median.toFixed(1)} | Time: ${formatSeconds(Math.round(durStats.median))}`);
      $('#kpiMaxSub').textContent = I18n.t('stats.kpi_highest_score', null, 'highest score');
      $('#kpiMinSub').textContent = I18n.t('stats.kpi_lowest_score', null, 'lowest score');
    }
  }

  // WYKRES 1: DONUT CHART (Rozkład ocen)
  function renderDonutChart() {
    const list = state.filteredRecords;
    const container = $('#donutContainer');
    const legend = $('#donutLegend');

    if (!list.length) {
      container.innerHTML = '<div style="color:var(--muted)">' + escapeHtml(I18n.t('common.no_data', null, 'No data to display chart.')) + '</div>';
      legend.innerHTML = '';
      return;
    }

    const counts = { '5.0': 0, '4.5': 0, '4.0': 0, '3.5': 0, '3.0': 0, '2.0': 0 };
    list.forEach(r => {
      const g = r.grade || 'brak';
      if (counts[g] !== undefined) counts[g]++;
      else counts['brak'] = (counts['brak'] || 0) + 1;
    });

    const total = list.length;
    const size = 240;
    const cx = size / 2;
    const cy = size / 2;
    const rOuter = 95;
    const rInner = 60;

    let startAngle = -Math.PI / 2;
    const paths = [];

    const gradesOrder = ['5.0', '4.5', '4.0', '3.5', '3.0', '2.0'];
    const legendItems = [];

    gradesOrder.forEach(g => {
      const cnt = counts[g] || 0;
      if (cnt === 0) return;

      if (cnt === total) {
        const col = GRADE_COLORS[g] || '#94a3b8';
        const d = `M ${cx} ${cy - rOuter} A ${rOuter} ${rOuter} 0 1 1 ${cx} ${cy + rOuter} A ${rOuter} ${rOuter} 0 1 1 ${cx} ${cy - rOuter} M ${cx} ${cy - rInner} A ${rInner} ${rInner} 0 1 0 ${cx} ${cy + rInner} A ${rInner} ${rInner} 0 1 0 ${cx} ${cy - rInner} Z`;
        paths.push(`
          <path d="${d}" fill="${col}" stroke="#ffffff" stroke-width="2" style="cursor:pointer">
            <title>${escapeHtml(I18n.t('stats.chart_grade_tooltip', {grade: g, count: cnt, pct: '100'}, `Grade ${g}: ${cnt} students (100%)`))}</title>
          </path>
        `);
        legendItems.push(`
          <span style="display:inline-flex;align-items:center;gap:6px">
            <span style="width:12px;height:12px;background:${col};display:inline-block"></span>
            <strong>${g}</strong>: ${cnt} (100%)
          </span>
        `);
        return;
      }

      const angle = (cnt / total) * 2 * Math.PI;
      const endAngle = startAngle + angle;

      const x1 = cx + rOuter * Math.cos(startAngle);
      const y1 = cy + rOuter * Math.sin(startAngle);
      const x2 = cx + rOuter * Math.cos(endAngle);
      const y2 = cy + rOuter * Math.sin(endAngle);

      const x3 = cx + rInner * Math.cos(endAngle);
      const y3 = cy + rInner * Math.sin(endAngle);
      const x4 = cx + rInner * Math.cos(startAngle);
      const y4 = cy + rInner * Math.sin(startAngle);

      const largeArc = angle > Math.PI ? 1 : 0;
      const d = `M ${x1} ${y1} A ${rOuter} ${rOuter} 0 ${largeArc} 1 ${x2} ${y2} L ${x3} ${y3} A ${rInner} ${rInner} 0 ${largeArc} 0 ${x4} ${y4} Z`;
      const col = GRADE_COLORS[g] || '#94a3b8';
      const pct = ((cnt / total) * 100).toFixed(1);

      paths.push(`
        <path d="${d}" fill="${col}" stroke="#ffffff" stroke-width="2" style="cursor:pointer;transition:transform 0.15s">
          <title>${escapeHtml(I18n.t('stats.chart_grade_tooltip', {grade: g, count: cnt, pct: pct}, `Grade ${g}: ${cnt} students (${pct}%)`))}</title>
        </path>
      `);

      legendItems.push(`
        <span style="display:inline-flex;align-items:center;gap:6px">
          <span style="width:12px;height:12px;background:${col};display:inline-block"></span>
          <strong>${g}</strong>: ${cnt} (${pct}%)
        </span>
      `);

      startAngle = endAngle;
    });

    const passed = list.filter(r => r.passed).length;
    const passRate = ((passed / total) * 100).toFixed(0);

    container.innerHTML = `
      <svg width="${size}" height="${size}" viewBox="0 0 ${size} ${size}">
        ${paths.join('')}
        <text x="${cx}" y="${cy - 4}" text-anchor="middle" font-size="22" font-weight="900" fill="var(--brand)" font-family="var(--mono)">${passRate}%</text>
        <text x="${cx}" y="${cy + 14}" text-anchor="middle" font-size="10" font-weight="700" fill="var(--muted)">${escapeHtml(I18n.t('stats.col_pass_rate', null, 'PASS RATE'))}</text>
      </svg>
    `;

    legend.innerHTML = legendItems.join('');
  }

  // WYKRES 2: BAR CHART (Rozkład wyników, czasów lub ocen)
  function renderBarChart() {
    const list = state.filteredRecords;
    const container = $('#barContainer');
    const metric = state.barChartMetric;

    if (!list.length) {
      container.innerHTML = `<div style="color:var(--muted)">${escapeHtml(I18n.t('stats.no_chart_data', null, 'No data to draw chart.'))}</div>`;
      return;
    }

    let bins = [];
    let titleText = I18n.t('stats.chart_scores_title', null, 'Score distribution');

    if (metric === 'grades') {
      titleText = I18n.t('stats.grade_distribution', null, 'Grade distribution');
      const gradeCounts = { '2.0': 0, '3.0': 0, '3.5': 0, '4.0': 0, '4.5': 0, '5.0': 0 };
      list.forEach(r => {
        if (gradeCounts[r.grade] !== undefined) gradeCounts[r.grade]++;
      });
      bins = Object.entries(gradeCounts).map(([label, count]) => ({
        label: I18n.t('stats.chart_grade_label', {grade: label}, `Grade ${label}`),
        count,
        color: GRADE_COLORS[label] || 'var(--accent)'
      }));
    } else if (metric === 'duration') {
      titleText = I18n.t('stats.chart_mode_duration', null, 'Solving time (minutes)');
      const durBins = {
        '< 10m': 0,
        '10-15m': 0,
        '15-20m': 0,
        '20-25m': 0,
        '25-30m': 0,
        '> 30m': 0
      };
      list.forEach(r => {
        if (r.durationSeconds === null || isNaN(r.durationSeconds)) return;
        const m = r.durationSeconds / 60;
        if (m < 10) durBins['< 10m']++;
        else if (m < 15) durBins['10-15m']++;
        else if (m < 20) durBins['15-20m']++;
        else if (m < 25) durBins['20-25m']++;
        else if (m < 30) durBins['25-30m']++;
        else durBins['> 30m']++;
      });
      bins = Object.entries(durBins).map(([label, count]) => ({
        label,
        count,
        color: 'var(--accent)'
      }));
    } else if (metric === 'files') {
      titleText = I18n.t('stats.chart_mode_files', null, 'Pass rate by file / module (%)');
      const fileTotals = {};
      list.forEach(r => {
        if (!r.modules) return;
        Object.entries(r.modules).forEach(([mName, s]) => {
          if (!fileTotals[mName]) fileTotals[mName] = { correct: 0, total: 0 };
          const c = s.correct !== undefined ? s.correct : (s.points > 0 ? 1 : 0);
          const t = s.total !== undefined ? s.total : 1;
          fileTotals[mName].correct += c;
          fileTotals[mName].total += t;
        });
      });
      bins = Object.entries(fileTotals).map(([mName, s]) => {
        const pct = s.total > 0 ? Math.round((s.correct / s.total) * 100) : 0;
        return {
          label: mName,
          count: pct,
          displayVal: `${pct}%`,
          color: pct >= 60 ? 'var(--success)' : (pct >= 40 ? 'var(--warning)' : 'var(--danger)')
        };
      });
      bins.sort((a, b) => b.count - a.count);
    } else if (metric === 'modules') {
      titleText = I18n.t('stats.chart_mode_modules', null, 'Module effectiveness (%)');
      const modTotals = {};
      list.forEach(r => {
        if (!r.modules) return;
        Object.entries(r.modules).forEach(([mName, s]) => {
          if (!modTotals[mName]) modTotals[mName] = { pts: 0, max: 0 };
          modTotals[mName].pts += s.points || 0;
          modTotals[mName].max += s.maxPoints || 0;
        });
      });
      bins = Object.entries(modTotals).map(([mName, s]) => {
        const pct = s.max > 0 ? Math.round((s.pts / s.max) * 100) : 0;
        return {
          label: mName,
          count: pct,
          displayVal: `${pct}%`,
          color: pct >= 70 ? 'var(--success)' : (pct >= 50 ? 'var(--warning)' : 'var(--danger)')
        };
      });
      bins.sort((a, b) => b.count - a.count);
    } else {
      // Domyślnie: Przedziały procentowe wyników
      titleText = I18n.t('stats.chart_mode_percentage', null, 'Percentage score distribution');
      const pctBins = {
        '0-49% (ndst)': 0,
        '50-59%': 0,
        '60-69%': 0,
        '70-79%': 0,
        '80-89%': 0,
        '90-100%': 0
      };
      list.forEach(r => {
        if (r.percentage === null || isNaN(r.percentage)) return;
        const p = r.percentage;
        if (p < 50) pctBins['0-49% (ndst)']++;
        else if (p < 60) pctBins['50-59%']++;
        else if (p < 70) pctBins['60-69%']++;
        else if (p < 80) pctBins['70-79%']++;
        else if (p < 90) pctBins['80-89%']++;
        else pctBins['90-100%']++;
      });
      bins = Object.entries(pctBins).map(([label, count]) => ({
        label,
        count,
        color: label.includes('ndst') ? 'var(--danger)' : 'var(--accent)'
      }));
    }

    $('#barChartTitle').textContent = titleText;

    // Rysowanie wykresu SVG
    const width = 500;
    const height = 230;
    const padLeft = 40;
    const padRight = 20;
    const padTop = 25;
    const padBottom = 45;

    const maxCount = Math.max(1, ...bins.map(b => b.count));
    const plotW = width - padLeft - padRight;
    const plotH = height - padTop - padBottom;
    const n = bins.length;
    const barWidth = Math.max(16, Math.min(48, (plotW / n) * 0.65));
    const step = plotW / n;

    // Siatka Y
    const gridLines = [];
    const yTicks = 4;
    for (let i = 0; i <= yTicks; i++) {
      const val = Math.round((maxCount / yTicks) * i);
      const y = padTop + plotH - (i / yTicks) * plotH;
      gridLines.push(`
        <line x1="${padLeft}" y1="${y}" x2="${width - padRight}" y2="${y}" stroke="#e2e8f0" stroke-width="1" />
        <text x="${padLeft - 8}" y="${y + 4}" font-size="10" fill="var(--muted)" text-anchor="end">${val}</text>
      `);
    }

    // Słupki
    const bars = bins.map((b, idx) => {
      const bH = (b.count / maxCount) * plotH;
      const x = padLeft + idx * step + (step - barWidth) / 2;
      const y = padTop + plotH - bH;
      const labelText = b.displayVal !== undefined ? b.displayVal : b.count;

      return `
        <rect x="${x}" y="${y}" width="${barWidth}" height="${bH}" fill="${b.color}" rx="0">
          <title>${escapeHtml(b.label)}: ${b.count}</title>
        </rect>
        <text x="${x + barWidth / 2}" y="${y - 6}" font-size="11" font-weight="700" fill="var(--brand)" text-anchor="middle">${labelText}</text>
        <text x="${x + barWidth / 2}" y="${height - padBottom + 16}" font-size="9.5" font-weight="600" fill="var(--muted)" text-anchor="middle">${escapeHtml(b.label)}</text>
      `;
    });

    container.innerHTML = `
      <svg width="100%" height="100%" viewBox="0 0 ${width} ${height}" preserveAspectRatio="xMidYMid meet">
        ${gridLines.join('')}
        ${bars.join('')}
        <line x1="${padLeft}" y1="${padTop + plotH}" x2="${width - padRight}" y2="${padTop + plotH}" stroke="var(--line-strong)" stroke-width="1.5" />
      </svg>
    `;
  }

  // ==============================================================================
  // ZARZĄDZANIE WIDOKIEM I ZWIJANIEM KOLUMN W SZEROKOŚCI (Column width collapse)
  // ==============================================================================
  const ALL_COLUMNS = [
    { id: 'id', label: '#' },
    { id: 'finishedAt', label: I18n.t('stats.th_datetime', null, 'Data i czas') },
    { id: 'quiz', label: I18n.t('stats.th_quiz', null, 'Quiz') },
    { id: 'student', label: I18n.t('stats.th_student', null, 'Student') },
    { id: 'studentId', label: I18n.t('stats.th_album', null, 'Indeks') },
    { id: 'group', label: I18n.t('stats.th_group', null, 'Group') },
    { id: 'points', label: I18n.t('stats.th_points', null, 'Punkty') },
    { id: 'percentage', label: I18n.t('stats.th_percentage', null, 'Percent') },
    { id: 'grade', label: I18n.t('stats.th_grade', null, 'Ocena') },
    { id: 'durationSeconds', label: I18n.t('stats.th_duration', null, 'Czas') },
    { id: 'correct', label: I18n.t('stats.th_correct_wrong', null, 'Corr. / Wrong') },
    { id: 'ip', label: I18n.t('stats.th_ip', null, 'Adres IP') },
    { id: 'repeatAttempt', label: I18n.t('stats.th_attempt_num', null, 'Attempt') },
    { id: 'actions', label: I18n.t('stats.th_actions', null, 'Akcje / Praca') }
  ];

  function getCollapsedColumns() {
    if (!state.collapsedColumns) {
      state.collapsedColumns = new Set();
      try {
        const saved = JSON.parse(localStorage.getItem('quizz_stats_collapsed_cols') || '[]');
        if (Array.isArray(saved)) {
          saved.forEach(c => state.collapsedColumns.add(c));
        }
      } catch (e) {}
    }
    return state.collapsedColumns;
  }

  function applyColumnCollapsing() {
    const table = $('#resultsTable');
    if (!table) return;

    const collapsed = getCollapsedColumns();
    ALL_COLUMNS.forEach(col => {
      const isColCollapsed = collapsed.has(col.id);
      table.classList.toggle('col-collapse-' + col.id, isColCollapsed);

      const th = table.querySelector(`th[data-col="${col.id}"], th.col-${col.id}`);
      if (th) {
        th.classList.toggle('is-collapsed', isColCollapsed);
        const btn = th.querySelector('.btn-col-toggle-width');
        if (btn) {
          btn.textContent = isColCollapsed ? '◀▶' : '⇥';
          btn.title = isColCollapsed
            ? I18n.t('stats.btn_expand_col', null, 'Expand column width')
            : I18n.t('stats.btn_collapse_col', null, 'Collapse column width');
        }
      }
    });

    const badge = $('#columnsVisibleCountBadge');
    if (badge) {
      badge.textContent = `${ALL_COLUMNS.length - collapsed.size}/${ALL_COLUMNS.length}`;
    }

    renderColumnsDropdown();

    try {
      localStorage.setItem('quizz_stats_collapsed_cols', JSON.stringify(Array.from(collapsed)));
    } catch (e) {}
  }

  function toggleColumnCollapse(colId) {
    const collapsed = getCollapsedColumns();
    if (collapsed.has(colId)) {
      collapsed.delete(colId);
    } else {
      collapsed.add(colId);
    }
    applyColumnCollapsing();
  }

  function renderColumnsDropdown() {
    const container = $('#columnsCheckboxList');
    if (!container) return;

    const collapsed = getCollapsedColumns();
    container.innerHTML = ALL_COLUMNS.map(col => {
      const isChecked = !collapsed.has(col.id);
      return `
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;padding:2px 4px;font-size:0.8rem;user-select:none" title="${escapeHtml(col.label)}">
          <input type="checkbox" class="chk-toggle-col" data-col="${col.id}" ${isChecked ? 'checked' : ''} style="cursor:pointer">
          <span>${escapeHtml(col.label)}</span>
        </label>
      `;
    }).join('');

    $$('.chk-toggle-col', container).forEach(chk => {
      chk.addEventListener('change', (e) => {
        const colId = e.target.dataset.col;
        if (e.target.checked) {
          collapsed.delete(colId);
        } else {
          collapsed.add(colId);
        }
        applyColumnCollapsing();
      });
    });
  }

  function setupColumnsManager() {
    const btn = $('#btnToggleColumnsMenu');
    const dropdown = $('#columnsDropdownMenu');
    const btnShowAll = $('#btnShowAllColumns');

    if (btn && dropdown) {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
      });

      document.addEventListener('click', (e) => {
        if (!dropdown.contains(e.target) && !btn.contains(e.target)) {
          dropdown.style.display = 'none';
        }
      });
    }

    if (btnShowAll) {
      btnShowAll.addEventListener('click', () => {
        getCollapsedColumns().clear();
        applyColumnCollapsing();
      });
    }

    $$('#resultsTable thead .btn-col-toggle-width').forEach(b => {
      b.addEventListener('click', (e) => {
        e.stopPropagation();
        const colId = b.dataset.col;
        if (colId) toggleColumnCollapse(colId);
      });
    });

    applyColumnCollapsing();
  }

  // GRADE FILTER BAR FOR RESULTS TABLE
  const DEFAULT_GRADE_KEYS = ['2.0', '3.0', '3.5', '4.0', '4.5', '5.0'];

  function normalizeGradeKey(rawGrade) {
    if (rawGrade === null || rawGrade === undefined) return 'none';
    const str = String(rawGrade).trim().replace(',', '.');
    if (!str || str === '-' || str.toLowerCase() === 'brak' || str.toLowerCase() === 'none') {
      return 'none';
    }
    if (/^\d+$/.test(str)) {
      return Number(str).toFixed(1);
    }
    return str;
  }

  function getAvailableGradeKeys(records) {
    const baseKeys = (state.quizGrades && Object.keys(state.quizGrades).length > 0)
      ? Object.keys(state.quizGrades)
      : DEFAULT_GRADE_KEYS;

    const keySet = new Set();
    baseKeys.forEach(k => {
      const norm = normalizeGradeKey(k);
      if (norm !== 'none') keySet.add(norm);
    });

    let hasNone = false;
    (Array.isArray(records) ? records : []).forEach(r => {
      const norm = normalizeGradeKey(r.grade);
      if (norm === 'none') {
        hasNone = true;
      } else {
        keySet.add(norm);
      }
    });

    const sorted = Array.from(keySet).sort((a, b) => {
      const na = parseFloat(a);
      const nb = parseFloat(b);
      if (!isNaN(na) && !isNaN(nb)) return na - nb;
      if (!isNaN(na)) return -1;
      if (!isNaN(nb)) return 1;
      return a.localeCompare(b, undefined, { numeric: true });
    });

    if (hasNone) {
      sorted.push('none');
    }
    return sorted;
  }

  function getVisibleResultsRecords() {
    const list = Array.isArray(state.filteredRecords) ? state.filteredRecords : [];
    if (!state.filterGrade || state.filterGrade === 'all') {
      return [...list];
    }
    return list.filter(r => normalizeGradeKey(r.grade) === state.filterGrade);
  }

  function updateGradeFilterActiveState() {
    $$('#gradeFilterButtons .grade-filter-btn').forEach(btn => {
      const isActive = (btn.dataset.grade || 'all') === state.filterGrade;
      btn.classList.toggle('active', isActive);
      btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
    });
  }

  // Render the grade scale (grade -> threshold) of the currently selected quiz.
  function renderGradeScale() {
    const el = $('#gradeScaleValues');
    if (!el) return;

    const grades = (state.quizGrades && typeof state.quizGrades === 'object') ? state.quizGrades : {};
    const keys = Object.keys(grades);
    if (!keys.length) {
      el.textContent = '\u2014';
      return;
    }

    keys.sort((a, b) => {
      const na = parseFloat(String(a).replace(',', '.'));
      const nb = parseFloat(String(b).replace(',', '.'));
      if (!isNaN(na) && !isNaN(nb)) return na - nb;
      return String(a).localeCompare(String(b), undefined, { numeric: true });
    });

    el.textContent = keys.map(k => `${k} - ${grades[k]}`).join(',  ');
  }

  function renderGradeFilterButtons() {
    const container = $('#gradeFilterButtons');
    if (!container) return;

    renderGradeScale();

    const list = Array.isArray(state.filteredRecords) ? state.filteredRecords : [];
    const totalCount = list.length;
    const gradeCounts = {};
    list.forEach(r => {
      const gKey = normalizeGradeKey(r.grade);
      gradeCounts[gKey] = (gradeCounts[gKey] || 0) + 1;
    });

    const gradeKeys = getAvailableGradeKeys(list);
    if (state.filterGrade !== 'all' && !gradeKeys.includes(state.filterGrade)) {
      state.filterGrade = 'all';
    }

    const allLabel = I18n.t('stats.grade_filter_all', null, 'All');
    const allTitle = I18n.t('stats.grade_filter_all_title', { count: totalCount }, `Show full list of all students (${totalCount})`).replace('{count}', totalCount);
    const allActive = state.filterGrade === 'all';

    let html = `
      <button type="button" class="grade-filter-btn${allActive ? ' active' : ''}" data-grade="all" aria-pressed="${allActive ? 'true' : 'false'}" title="${escapeHtml(allTitle)}">
        <span class="grade-filter-value">${escapeHtml(allLabel)}</span>
        <span class="grade-filter-count">${totalCount}</span>
      </button>
    `;

    gradeKeys.forEach(gKey => {
      const cnt = gradeCounts[gKey] || 0;
      const isActive = state.filterGrade === gKey;
      const swatchColor = GRADE_COLORS[gKey] || (gKey === 'none' ? '#94a3b8' : '#64748b');
      const displayLabel = gKey === 'none'
        ? I18n.t('stats.grade_filter_none', null, 'No grade')
        : gKey;
      const btnTitle = I18n.t('stats.grade_filter_grade_title', { grade: displayLabel, count: cnt }, `Show only students with grade ${displayLabel} (${cnt})`)
        .replace('{grade}', displayLabel)
        .replace('{count}', cnt);

      html += `
        <button type="button" class="grade-filter-btn${isActive ? ' active' : ''}${cnt === 0 ? ' is-empty' : ''}" data-grade="${escapeHtml(gKey)}" aria-pressed="${isActive ? 'true' : 'false'}" title="${escapeHtml(btnTitle)}">
          <span class="grade-filter-swatch" style="background:${escapeHtml(swatchColor)}"></span>
          <span class="grade-filter-value">${escapeHtml(displayLabel)}</span>
          <span class="grade-filter-count">${cnt}</span>
        </button>
      `;
    });

    container.innerHTML = html;

    $$('.grade-filter-btn', container).forEach(btn => {
      btn.addEventListener('click', () => {
        state.filterGrade = btn.dataset.grade || 'all';
        updateGradeFilterActiveState();
        renderResultsTable();
      });
    });
  }

  // TABELA WYNIKÓW STUDENTÓW
  function renderResultsTable() {
    const list = getVisibleResultsRecords();
    $('#tableCountSub').textContent = I18n.t('stats.table_count_sub', { count: list.length }, `(${list.length} entries)`).replace('{count}', list.length);

    // Sortowanie
    const col = state.sortCol;
    const asc = state.sortAsc ? 1 : -1;

    list.sort((a, b) => {
      let va = a[col];
      let vb = b[col];

      if (va === null || va === undefined || va === '-') return 1;
      if (vb === null || vb === undefined || vb === '-') return -1;

      if (typeof va === 'number' && typeof vb === 'number') {
        return (va - vb) * asc;
      }
      return String(va).localeCompare(String(vb), undefined, { numeric: true }) * asc;
    });

    const tbody = $('#resultsTableBody');
    if (!list.length) {
      tbody.innerHTML = '<tr><td colspan="15" style="text-align:center;padding:24px;color:var(--muted)">' + escapeHtml(I18n.t('stats.no_filter_results', null, 'No results match the selected filter criteria.')) + '</td></tr>';
      updateSelectionUi();
      return;
    }

    tbody.innerHTML = list.map((r, i) => {
      const rowKey = getRecordUniqueKey(r);
      const isSelected = state.selectedRecordIds.has(r.id);
      const isFocused = state.focusedRecordKey === rowKey;
      const gBadge = `<span class="badge badge-grade badge-grade-${(r.grade || '').replace('.', '')}">${r.grade || '-'}</span>`;
      const passBadge = r.passed
        ? `<span class="badge badge-pass">${escapeHtml(I18n.t('stats.badge_pass', null, 'ZAL'))}</span>`
        : `<span class="badge badge-fail">${escapeHtml(I18n.t('stats.badge_fail', null, 'NZAL'))}</span>`;
      let gradeCellHtml = `${gBadge} ${passBadge}`;
      if (r.hasAdditionalSession || r.additionalSession) {
        const addSess = r.additionalSession || {};
        const initG = String(addSess.initialGrade || r.initialGrade || '2.0');
        const finalG = String(r.grade || addSess.finalGrade || '-');
        const initBadge = `<span class="badge badge-grade badge-grade-${initG.replace('.', '')}" style="opacity:0.75">${escapeHtml(initG)}</span>`;
        const finalBadge = `<span class="badge badge-grade badge-grade-${finalG.replace('.', '')}">${escapeHtml(finalG)}</span>`;
        const sessTooltip = I18n.t(
          'stats.add_q_session_tooltip',
          {
            initial: initG,
            final: finalG,
            pts: (r.points !== null && r.points !== undefined) ? Number(r.points).toFixed(1) : '-',
            max: (r.maxPoints !== null && r.maxPoints !== undefined) ? Number(r.maxPoints).toFixed(1) : '-',
            pct: (r.percentage !== null && r.percentage !== undefined) ? Number(r.percentage).toFixed(1) : '-'
          },
          `Additional questions session: initial grade ${initG} -> final grade ${finalG}`
        );
        const sessBadge = `<span class="badge badge-additional-session" title="${escapeHtml(sessTooltip)}">${escapeHtml(I18n.t('stats.add_q_session_badge', null, '+ Add. session'))}</span>`;
        gradeCellHtml = `${initBadge} <span style="font-weight:700;color:var(--muted)">-&gt;</span> ${finalBadge} ${passBadge} ${sessBadge}`;
      }
      const repeatTag = r.repeatAttempt
        ? `<span class="badge badge-repeat" title="${escapeHtml(I18n.t('stats.repeat_ip_title', null, 'Another attempt from this IP address'))}">${escapeHtml(I18n.t('stats.badge_repeat_attempt', null, 'REPEAT'))}</span>`
        : `<span style="color:var(--muted)">${escapeHtml(I18n.t('stats.badge_first_attempt', null, '1st attempt'))}</span>`;
      const ptsText = (r.points !== null) ? `${r.points.toFixed(1)}${r.maxPoints ? ' / ' + r.maxPoints.toFixed(1) : ''}` : '-';
      const pctText = (r.percentage !== null) ? `<strong>${r.percentage.toFixed(1)}%</strong>` : '-';
      const durText = r.durationSeconds ? formatSeconds(r.durationSeconds) : '-';
      const corText = (r.correct !== null && r.wrong !== null) ? `<span style="color:var(--success);font-weight:700">${r.correct}</span> / <span style="color:var(--danger)">${r.wrong}</span>` : '-';

      // Kolumna quizz: wyłącznie nazwa testu (bez załączania dodatkowych bloków pytań)
      const qLabel = r.quizName || r.quiz || 'quizz';
      const shortQuiz = qLabel.split('(')[0].trim();

      // Oznaczniki pytań otwartych
      const openStatus = getRecordOpenQuestionsStatus(r);
      const rOpen = openStatus.totalOpen;
      const rUnchecked = openStatus.ungradedOpen;

      let openStatusBadge = '';
      if (rOpen > 0) {
        if (rUnchecked > 0) {
          openStatusBadge = `<span class="badge" style="background:#fee2e2;color:#991b1b;border:1px solid #ef4444;font-size:0.7rem;font-weight:700;padding:1px 5px;border-radius:0 !important;margin-right:4px" title="${escapeHtml(I18n.t('stats.open_ungraded_tooltip', {count: rUnchecked}, `${rUnchecked} open questions awaiting manual review`))}">⚠️ ${rUnchecked} ${escapeHtml(I18n.t('stats.open_ungraded_badge', null, 'to review'))}</span>`;
        } else {
          openStatusBadge = `<span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #86efac;font-size:0.7rem;font-weight:700;padding:1px 5px;border-radius:0 !important;margin-right:4px" title="${escapeHtml(I18n.t('stats.open_graded_title', null, 'All open questions in this attempt are graded'))}">✓ ${escapeHtml(I18n.t('stats.open_graded_badge', null, 'Graded'))}</span>`;
        }
      }

      return `
        <tr class="${isSelected ? 'selected-row' : ''}${isFocused ? ' focused-row' : ''}" data-row-key="${escapeHtml(rowKey)}">
          <td class="col-chk no-print" style="text-align:center">
            <input type="checkbox" class="chk-record-select" data-id="${r.id}" ${isSelected ? 'checked' : ''} title="${escapeHtml(I18n.t('stats.select_attempt_title', {id: r.id}, `Select attempt #${r.id}`))}">
          </td>
          <td class="col-id" style="color:var(--muted);font-weight:700">${i + 1}</td>
          <td class="col-finishedAt" style="white-space:nowrap;font-size:0.8rem">${escapeHtml(formatDateTime(r.finishedAt || r.receivedAt))}</td>
          <td class="col-quiz" style="white-space:nowrap;font-weight:600" title="${escapeHtml(qLabel)}">${escapeHtml(shortQuiz)}</td>
          <td class="col-student"><strong>${escapeHtml(r.student)}</strong></td>
          <td class="col-studentId" style="font-family:var(--mono)">${escapeHtml(r.studentId)}</td>
          <td class="col-group"><span class="badge" style="background:#f1f5f9;border:1px solid var(--line);padding:1px 5px">${escapeHtml(r.group)}</span></td>
          <td class="col-points" style="font-family:var(--mono)">${ptsText}</td>
          <td class="col-percentage">${pctText}</td>
          <td class="col-grade">${gradeCellHtml}</td>
          <td class="col-durationSeconds" style="font-family:var(--mono)">${durText}</td>
          <td class="col-correct">${corText}</td>
          <td class="col-ip" style="font-family:var(--mono);font-size:0.8rem">${escapeHtml(r.ip)}</td>
          <td class="col-repeatAttempt">${repeatTag}</td>
          <td class="col-actions" style="text-align:center;white-space:nowrap">
            ${openStatusBadge}
            ${rOpen > 0 ? `
              <button type="button" class="btn btn-sm ${rUnchecked > 0 ? 'btn-danger' : 'btn-outline-primary'} btn-grade-open" data-id="${r.id}" style="padding:2px 8px;font-size:0.75rem;background:${rUnchecked > 0 ? '#dc2626' : '#eff6ff'};color:${rUnchecked > 0 ? '#ffffff' : '#1d4ed8'};border:1px solid ${rUnchecked > 0 ? '#b91c1c' : '#93c5fd'};border-radius:0 !important;margin-right:4px;cursor:pointer;font-weight:${rUnchecked > 0 ? '700' : '600'}" title="${escapeHtml(rUnchecked > 0 ? I18n.t('stats.grade_open_waiting_title', {count: rUnchecked}, `This attempt has open questions awaiting grading (${rUnchecked})`) : I18n.t('stats.grade_open_edit_title', null, 'Review or edit open question grades'))}">${rUnchecked > 0 ? `⚠️ ${escapeHtml(I18n.t('stats.btn_view_grade', null, 'Grade'))} (${rUnchecked})` : `📝 ${escapeHtml(I18n.t('stats.btn_view_grade', null, 'Grade'))}`}</button>
            ` : ''}
            <button type="button" class="btn btn-sm btn-primary btn-view-attempt" data-id="${r.id}" style="padding:2px 8px;font-size:0.75rem;background:#2563eb;color:#ffffff;border:1px solid #1d4ed8;border-radius:0 !important;margin-right:4px;cursor:pointer" title="${escapeHtml(I18n.t('stats.btn_view_paper_title', null, 'View answer sheet and print to PDF'))}">📄 ${escapeHtml(I18n.t('stats.btn_view_paper', null, 'Paper / PDF'))}</button>
            <button type="button" class="btn btn-sm btn-success btn-export-student-csv" data-id="${r.id}" style="padding:2px 8px;font-size:0.75rem;background:#15803d;color:#ffffff;border:1px solid #166534;border-radius:0 !important;cursor:pointer" title="${escapeHtml(I18n.t('stats.btn_export_single_csv_title', null, "Export this student's questions and answers to CSV"))}">📊 ${escapeHtml(I18n.t('stats.btn_export_single_csv', null, 'CSV'))}</button>
          </td>
        </tr>
      `;
    }).join('');

    $$('tr[data-row-key]', tbody).forEach(tr => {
      tr.addEventListener('click', (e) => {
        if (e.target.closest('button, a, input, label, select')) return;
        const rk = tr.dataset.rowKey || null;
        state.focusedRecordKey = (state.focusedRecordKey === rk) ? null : rk;
        $$('tr[data-row-key]', tbody).forEach(rowEl => {
          rowEl.classList.toggle('focused-row', rowEl.dataset.rowKey === state.focusedRecordKey);
        });
        updateAdditionalQuestionsButtonState();
      });
    });

    $$('.chk-record-select', tbody).forEach(chk => {
      chk.addEventListener('change', (e) => {
        const id = parseInt(e.target.dataset.id, 10);
        const tr = e.target.closest('tr');
        const rk = tr?.dataset?.rowKey || null;
        if (e.target.checked) {
          state.selectedRecordIds.add(id);
          tr?.classList.add('selected-row');
          state.focusedRecordKey = (state.selectedRecordIds.size === 1) ? rk : null;
        } else {
          state.selectedRecordIds.delete(id);
          tr?.classList.remove('selected-row');
          if (state.focusedRecordKey === rk) {
            state.focusedRecordKey = null;
          }
          if (state.selectedRecordIds.size === 1) {
            const onlyId = Array.from(state.selectedRecordIds)[0];
            const remRow = Array.from($$('tr[data-row-key]', tbody)).find(rowEl => {
              const rowChk = rowEl.querySelector('.chk-record-select');
              return rowChk && parseInt(rowChk.dataset.id, 10) === onlyId;
            });
            state.focusedRecordKey = remRow?.dataset?.rowKey || null;
          }
        }
        $$('tr[data-row-key]', tbody).forEach(rowEl => {
          rowEl.classList.toggle('focused-row', rowEl.dataset.rowKey === state.focusedRecordKey);
        });
        updateSelectionUi();
      });
    });

    const findRecordForBtn = (btn) => {
      const rk = btn.closest('tr')?.dataset?.rowKey;
      if (rk) {
        const byKey = state.rawRecords.find(x => getRecordUniqueKey(x) === rk);
        if (byKey) return byKey;
      }
      const id = parseInt(btn.dataset.id, 10);
      return state.rawRecords.find(x => x.id === id);
    };

    $$('.btn-grade-open', tbody).forEach(btn => {
      btn.addEventListener('click', () => {
        const item = findRecordForBtn(btn);
        if (item) openStudentGrading(item);
      });
    });

    $$('.btn-view-attempt', tbody).forEach(btn => {
      btn.addEventListener('click', () => {
        const item = findRecordForBtn(btn);
        if (item) openStudentAttempt(item);
      });
    });

    $$('.btn-export-student-csv', tbody).forEach(btn => {
      btn.addEventListener('click', () => {
        const item = findRecordForBtn(btn);
        if (item) exportStudentAttemptCsv(item);
      });
    });

    updateSelectionUi();
  }

  // ==============================================================================
  // ADDITIONAL QUESTIONS SESSION (GRADE 2.0 RECOVERY IN STATISTICS)
  // ==============================================================================
  function getRecordUniqueKey(r) {
    if (!r) return '';
    return `${r.quiz || state.selectedQuiz || ''}::${r.id || ''}::${r.attemptFile || ''}`;
  }

  function getRecordOpenQuestionsStatus(r) {
    if (!r) return { totalOpen: 0, ungradedOpen: 0 };
    const rQuestions = Array.isArray(r.questions) ? r.questions : [];
    if (rQuestions.length > 0) {
      let totalOpen = 0;
      let ungradedOpen = 0;
      for (const q of rQuestions) {
        if (!q || typeof q !== 'object') continue;
        const opts = q.options || q.answers || q.odpowiedzi;
        const hasOpts = Array.isArray(opts) && opts.length > 0;
        const isOpen = (q.type === 'open' || q.typ === 'open' || Boolean(q.modelAnswer && !hasOpts));
        if (!isOpen) continue;
        totalOpen++;
        const st = String(q.status || '').toLowerCase();
        const isGraded = Boolean(
          q.checked ||
          q.isGraded ||
          ['graded', 'checked', 'correct', 'partial', 'wrong'].includes(st) ||
          (q.points !== undefined && q.points !== null && Number(q.points) > 0)
        );
        if (!isGraded) ungradedOpen++;
      }
      return { totalOpen, ungradedOpen };
    }
    if (r.hasUncheckedOpen) {
      return { totalOpen: 1, ungradedOpen: 1 };
    }
    let modOpen = 0;
    if (r.modules && typeof r.modules === 'object') {
      for (const [mName, mInfo] of Object.entries(r.modules)) {
        if (mName.toLowerCase().includes('open') || mName.toLowerCase().includes('otwart')) {
          modOpen += (mInfo && typeof mInfo === 'object' && mInfo.total) ? Number(mInfo.total) : 1;
        }
      }
    }
    return { totalOpen: modOpen, ungradedOpen: 0 };
  }

  function getAdditionalConfigForRecord(r) {
    if (!r) return { enabled: false, multi: 0, single: 0, open: 0 };
    const qSlug = String(r.quiz || state.selectedQuiz || '').trim();
    const map = state.additionalQuestionsConfigsByQuiz || {};
    if (qSlug) {
      if (map[qSlug]) return map[qSlug];
      const lowerSlug = qSlug.toLowerCase();
      const matchedKey = Object.keys(map).find(k => k.toLowerCase() === lowerSlug);
      if (matchedKey) return map[matchedKey];
    }
    return state.additionalQuestionsConfig || { enabled: false, multi: 0, single: 0, open: 0 };
  }

  function getAdditionalQuestionsCandidate() {
    const visible = getVisibleResultsRecords();
    if (state.focusedRecordKey) {
      const focused = visible.find(r => getRecordUniqueKey(r) === state.focusedRecordKey);
      if (focused) return focused;
    }
    if (state.selectedRecordIds.size === 1) {
      const onlyId = Array.from(state.selectedRecordIds)[0];
      const matches = visible.filter(r => r.id === onlyId);
      if (matches.length === 1) return matches[0];
    }
    return null;
  }

  function updateAdditionalQuestionsButtonState() {
    const btn = $('#btnAdditionalQuestions');
    const wrap = $('#btnAdditionalQuestionsWrap');
    const hint = $('#additionalQuestionsHint');
    if (!btn) return;

    const setDisabledReason = (msg, showInline) => {
      btn.disabled = true;
      btn.title = msg;
      if (wrap) wrap.title = msg;
      if (hint) {
        if (showInline) {
          hint.textContent = msg;
          hint.hidden = false;
        } else {
          hint.textContent = '';
          hint.hidden = true;
        }
      }
    };

    const candidate = getAdditionalQuestionsCandidate();
    if (!candidate) {
      setDisabledReason(
        I18n.t('stats.btn_additional_questions_disabled_select', null, 'Select one student with grade 2.0 in the results list to enable additional questions'),
        false
      );
      return;
    }
    if (normalizeGradeKey(candidate.grade) !== '2.0') {
      setDisabledReason(
        I18n.t('stats.btn_additional_questions_disabled_grade', null, 'Additional questions are available only for students with grade 2.0'),
        true
      );
      return;
    }
    const openStatus = getRecordOpenQuestionsStatus(candidate);
    if (openStatus.ungradedOpen > 0) {
      setDisabledReason(
        I18n.t('stats.btn_additional_questions_disabled_ungraded', null, 'Grade all open questions for this student first to enable additional questions'),
        true
      );
      return;
    }
    const cfg = getAdditionalConfigForRecord(candidate);
    const totalReq = (Number(cfg.multi) || 0) + (Number(cfg.single) || 0) + (Number(cfg.open) || 0);
    if (!cfg.enabled || totalReq <= 0) {
      setDisabledReason(
        I18n.t('stats.btn_additional_questions_disabled_cfg', null, 'Additional questions are disabled in this quiz configuration (Configurator)'),
        true
      );
      return;
    }
    const enabledMsg = I18n.t('stats.btn_additional_questions_title', null, 'Draw and grade additional questions for the selected student with grade 2.0');
    btn.disabled = false;
    btn.title = enabledMsg;
    if (wrap) wrap.title = enabledMsg;
    if (hint) {
      hint.textContent = '';
      hint.hidden = true;
    }
  }

  function determineGradeClient(points, maxPoints, gradesMap) {
    const list = Object.entries(gradesMap || {}).map(([g, raw]) => {
      const s = String(raw || '').trim();
      let thresh = 0;
      if (s.endsWith('%')) {
        thresh = (maxPoints * (parseFloat(s.slice(0, -1)) || 0)) / 100;
      } else {
        thresh = parseFloat(s) || 0;
      }
      return { grade: g, gradeVal: parseFloat(g) || 0, threshold: thresh };
    }).sort((a, b) => {
      if (Math.abs(b.threshold - a.threshold) > 0.0001) return b.threshold - a.threshold;
      return b.gradeVal - a.gradeVal;
    });

    for (const item of list) {
      if (points >= item.threshold - 0.001) {
        return { grade: item.grade, passed: item.gradeVal >= 3.0 };
      }
    }
    return { grade: '2.0', passed: false };
  }

  function closeAdditionalQuestionsModal() {
    const modal = $('#additionalQuestionsModal');
    if (modal) {
      modal.hidden = true;
      modal.style.display = 'none';
    }
    document.body.classList.remove('modal-open');
    state.activeAdditionalSession = null;
  }

  async function openAdditionalQuestionsModal() {
    const candidate = getAdditionalQuestionsCandidate();
    if (!candidate || normalizeGradeKey(candidate.grade) !== '2.0') return;
    if (getRecordOpenQuestionsStatus(candidate).ungradedOpen > 0) return;

    const modal = $('#additionalQuestionsModal');
    if (!modal) return;
    modal.hidden = false;
    modal.style.display = 'grid';
    document.body.classList.add('modal-open');

    await loadAdditionalQuestionsForRecord(candidate);
  }

  async function loadAdditionalQuestionsForRecord(record) {
    const body = $('#additionalQuestionsBody');
    const stuBar = $('#additionalQuestionsStudentBar');
    const previewEl = $('#additionalQuestionsPreviewSummary');
    const btnSave = $('#btnSaveAdditionalQuestions');

    if (stuBar) {
      const initPts = record.points !== null && record.points !== undefined ? Number(record.points).toFixed(1) : '0.0';
      const initMax = record.maxPoints !== null && record.maxPoints !== undefined ? Number(record.maxPoints).toFixed(1) : '0.0';
      const initPct = record.percentage !== null && record.percentage !== undefined ? Number(record.percentage).toFixed(1) : '0.0';
      stuBar.innerHTML = `
        <strong>${escapeHtml(I18n.t('stats.add_q_student_info', null, 'Student:'))}</strong>
        <span>${escapeHtml(record.student || 'Student')}</span>
        <span style="font-family:var(--mono);color:var(--muted)">(${escapeHtml(record.studentId || '-')}, ${escapeHtml(record.group || '-')})</span>
        &nbsp;|&nbsp;
        <strong>${escapeHtml(I18n.t('stats.add_q_initial_result', null, 'Initial result:'))}</strong>
        <span>${initPts} / ${initMax} (${initPct}%)</span>
        <span class="badge badge-grade badge-grade-20">${escapeHtml(record.grade || '2.0')}</span>
      `;
    }
    if (body) {
      body.innerHTML = `<div style="text-align:center;padding:30px;color:var(--muted)">${escapeHtml(I18n.t('stats.add_q_loading', null, 'Drawing non-repeating additional questions...'))}</div>`;
    }
    if (previewEl) previewEl.innerHTML = '';
    if (btnSave) btnSave.disabled = true;

    const params = new URLSearchParams();
    params.set('action', 'draw_additional_questions');
    if (record.quiz || state.selectedQuiz) params.set('quiz', record.quiz || state.selectedQuiz);
    if (record.id) params.set('recordId', String(record.id));
    if (record.attemptFile) params.set('file', record.attemptFile);

    const endpoints = [
      `save_config.php?${params.toString()}`,
      `../save_summary.php?${params.toString()}`
    ];

    let data = null;
    for (const ep of endpoints) {
      try {
        const res = await fetch(`${ep}&t=${Date.now()}`);
        if (res.ok) {
          const json = await res.json();
          if (json && json.ok) {
            data = json;
            break;
          } else if (json && json.error) {
            data = json;
          }
        }
      } catch (_) {}
    }

    if (!data || !data.ok) {
      if (body) {
        body.innerHTML = `<div style="padding:16px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-weight:600">${escapeHtml((data && data.error) || I18n.t('common.error', null, 'Error'))}</div>`;
      }
      return;
    }

    const questions = Array.isArray(data.questions) ? data.questions : [];
    state.activeAdditionalSession = {
      record,
      drawData: data,
      questions,
      answers: questions.map(q => ({
        selectedIndex: -1,
        selectedIndices: [],
        studentAnswerText: '',
        openPoints: 0
      }))
    };

    renderAdditionalQuestionsModalContent();
  }

  function renderAdditionalQuestionsModalContent() {
    const sess = state.activeAdditionalSession;
    const body = $('#additionalQuestionsBody');
    const stuBar = $('#additionalQuestionsStudentBar');
    const btnSave = $('#btnSaveAdditionalQuestions');
    if (!sess || !body) return;

    const { record, drawData, questions } = sess;
    const ptsPerQ = Number(drawData.pointsPerQuestion || 1);
    const aqCfg = drawData.additionalConfig || {};
    const testObj = drawData.test || record;
    const initPts = Number(testObj.points ?? record.points ?? 0);
    const initMax = Number(testObj.maxPoints ?? record.maxPoints ?? 0);
    const initPct = Number(testObj.percentage ?? record.percentage ?? 0);

    if (stuBar) {
      stuBar.innerHTML = `
        <div>
          <strong>${escapeHtml(I18n.t('stats.add_q_student_info', null, 'Student:'))}</strong>
          <span>${escapeHtml(record.student || 'Student')}</span>
          <span style="font-family:var(--mono);color:var(--muted)">(${escapeHtml(record.studentId || '-')}, ${escapeHtml(record.group || '-')})</span>
          &nbsp;|&nbsp;
          <strong>${escapeHtml(I18n.t('stats.add_q_initial_result', null, 'Initial result:'))}</strong>
          <span style="font-family:var(--mono)">${initPts.toFixed(1)} / ${initMax.toFixed(1)} (${initPct.toFixed(1)}%)</span>
          <span class="badge badge-grade badge-grade-20">${escapeHtml(testObj.grade || record.grade || '2.0')}</span>
        </div>
        <div style="font-size:0.78rem;color:var(--muted);margin-top:3px">
          <strong>${escapeHtml(I18n.t('stats.add_q_config_summary', null, 'Configured draw:'))}</strong>
          Multi: ${Number(aqCfg.multi || 0)} | Single: ${Number(aqCfg.single || 0)} | Open: ${Number(aqCfg.open || 0)}
          &nbsp;|&nbsp;
          <strong>${escapeHtml(I18n.t('stats.add_q_pts_per_q', null, 'Points / question:'))}</strong>
          <span style="font-family:var(--mono)">${ptsPerQ.toFixed(1)}</span>
        </div>
      `;
    }

    if (!questions.length) {
      body.innerHTML = `<div style="padding:18px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-weight:600">${escapeHtml(I18n.t('stats.add_q_empty_pool', null, 'No available non-repeating questions match the configured additional question counts for this quiz.'))}</div>`;
      if (btnSave) btnSave.disabled = true;
      updateAdditionalQuestionsPreview();
      return;
    }

    let noticeHtml = '';
    const reqTotal = Number(drawData.requested?.total || 0);
    const drawnTotal = questions.length;
    if (reqTotal > drawnTotal) {
      const noticeMsg = I18n.t('stats.add_q_partial_pool_notice', { requested: reqTotal, drawn: drawnTotal }, `Notice: Requested ${reqTotal} questions, drawn ${drawnTotal} unique questions not seen by this student.`);
      noticeHtml = `<div style="padding:10px 14px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:0.84rem;font-weight:600;margin-bottom:12px">${escapeHtml(noticeMsg)}</div>`;
    }

    const cardsHtml = questions.map((q, qIdx) => {
      const qType = (q.type || 'single').toLowerCase();
      const ansState = sess.answers[qIdx];
      let typeBadge = `<span class="q-badge q-badge-single">${escapeHtml(I18n.t('stats.badge_type_single', null, 'Single'))}</span>`;
      if (qType === 'multi') {
        typeBadge = `<span class="q-badge q-badge-multi">${escapeHtml(I18n.t('stats.badge_type_multi', null, 'Multi'))}</span>`;
      } else if (qType === 'open') {
        typeBadge = `<span class="q-badge q-badge-open">${escapeHtml(I18n.t('stats.badge_type_open', null, 'Open'))}</span>`;
      }

      let contentHtml = '';
      if (qType === 'open') {
        const modelAns = q.modelAnswer || '';
        contentHtml = `
          <div style="margin-bottom:10px;padding:10px 12px;background:#f0fdf4;border:1px solid #bbf7d0">
            <div style="font-size:0.74rem;font-weight:800;color:#15803d;text-transform:uppercase;margin-bottom:4px">
              ${escapeHtml(I18n.t('stats.model_answer_header', null, "Teacher's Model Answer (grading criteria):"))}
            </div>
            <div style="white-space:pre-wrap;font-size:0.88rem;line-height:1.45;color:#14532d">${escapeHtml(modelAns || I18n.t('stats.open_answer_unspecified', null, 'No model answer specified in question database.'))}</div>
          </div>
          <div style="margin-bottom:10px">
            <label for="addOpenAns_${qIdx}" style="display:block;font-size:0.8rem;font-weight:700;color:var(--brand);margin-bottom:4px">
              ${escapeHtml(I18n.t('stats.add_q_open_answer_label', null, 'Student answer (entered by instructor):'))}
            </label>
            <textarea id="addOpenAns_${qIdx}" class="form-input add-q-open-textarea" data-q-idx="${qIdx}" rows="3" style="width:100%;font-size:0.88rem;line-height:1.45;resize:vertical" placeholder="${escapeHtml(I18n.t('stats.add_q_open_answer_placeholder', null, "Enter the student's answer to this open question..."))}">${escapeHtml(ansState.studentAnswerText || '')}</textarea>
          </div>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:#f8fafc;border:1px solid #cbd5e1;padding:8px 12px">
            <label style="font-size:0.82rem;font-weight:700">${escapeHtml(I18n.t('stats.points_label', null, 'Points:'))}</label>
            <input type="number" class="form-input add-q-open-pts" data-q-idx="${qIdx}" min="0" max="${ptsPerQ}" step="0.5" value="${ansState.openPoints ?? 0}" style="width:76px;text-align:center;font-family:var(--mono);font-weight:700">
            <span style="font-size:0.82rem;color:var(--muted)">/ ${ptsPerQ.toFixed(1)}</span>
            <div style="display:inline-flex;gap:4px">
              <button type="button" class="btn btn-sm btn-ghost add-q-open-preset" data-q-idx="${qIdx}" data-pts="0" style="background:#ffffff;border:1px solid #cbd5e1;font-size:0.75rem;padding:3px 8px">0</button>
              <button type="button" class="btn btn-sm btn-ghost add-q-open-preset" data-q-idx="${qIdx}" data-pts="${(ptsPerQ / 2).toFixed(2)}" style="background:#ffffff;border:1px solid #cbd5e1;font-size:0.75rem;padding:3px 8px">50%</button>
              <button type="button" class="btn btn-sm btn-ghost add-q-open-preset" data-q-idx="${qIdx}" data-pts="${ptsPerQ}" style="background:#ffffff;border:1px solid #cbd5e1;font-size:0.75rem;padding:3px 8px">100%</button>
            </div>
          </div>
        `;
      } else {
        const opts = Array.isArray(q.options) ? q.options : [];
        const corrSet = new Set(Array.isArray(q.correctIndices) ? q.correctIndices.map(Number) : [Number(q.correctIndex ?? 0)]);
        const hintKey = qType === 'multi' ? 'stats.add_q_student_choices_hint' : 'stats.add_q_student_choice_hint';
        const hintDefault = qType === 'multi' ? 'Select the options chosen by the student:' : 'Select the option chosen by the student:';

        const optsHtml = opts.map((optText, oIdx) => {
          const isCorr = corrSet.has(oIdx);
          const isChosen = qType === 'multi'
            ? (ansState.selectedIndices || []).includes(oIdx)
            : Number(ansState.selectedIndex) === oIdx;
          const letter = String.fromCharCode(65 + oIdx);
          const inputHtml = qType === 'multi'
            ? `<input type="checkbox" class="add-q-opt-input" data-q-idx="${qIdx}" data-o-idx="${oIdx}" ${isChosen ? 'checked' : ''} style="margin-top:3px;cursor:pointer">`
            : `<input type="radio" name="add_q_radio_${qIdx}" class="add-q-opt-input" data-q-idx="${qIdx}" data-o-idx="${oIdx}" ${isChosen ? 'checked' : ''} style="margin-top:3px;cursor:pointer">`;

          return `
            <label class="add-q-opt-row${isCorr ? ' is-correct' : ''}${isChosen ? ' is-selected' : ''}" data-q-idx="${qIdx}" data-o-idx="${oIdx}">
              <span class="add-q-opt-left">
                ${inputHtml}
                <span><strong>${letter}.</strong> ${escapeHtml(optText)}</span>
              </span>
              ${isCorr ? `<span class="add-q-correct-pill">✓ ${escapeHtml(I18n.t('stats.add_q_correct_marker', null, 'Correct'))}</span>` : ''}
            </label>
          `;
        }).join('');

        contentHtml = `
          <div style="font-size:0.78rem;font-weight:700;color:var(--muted);margin-bottom:6px">${escapeHtml(I18n.t(hintKey, null, hintDefault))}</div>
          <div class="add-q-options-list">${optsHtml}</div>
        `;
      }

      return `
        <div class="add-q-card" data-q-idx="${qIdx}">
          <div class="add-q-card-header">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <span style="font-weight:800;color:var(--brand)">${escapeHtml(I18n.t('stats.question_label', null, 'Question'))} #${qIdx + 1}</span>
              ${typeBadge}
              ${q.module ? `<span class="badge" style="background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe">${escapeHtml(q.module)}</span>` : ''}
              ${q.level ? `<span class="badge" style="background:#f1f5f9;color:var(--muted);border:1px solid #e2e8f0">${escapeHtml(q.level)}</span>` : ''}
            </div>
            <div class="add-q-score-badge" id="addQScoreBadge_${qIdx}" style="font-family:var(--mono);font-size:0.8rem;font-weight:700;color:var(--muted)">
              0.0 / ${ptsPerQ.toFixed(1)}
            </div>
          </div>
          <div class="add-q-text">${escapeHtml(q.question || '')}</div>
          ${contentHtml}
        </div>
      `;
    }).join('');

    body.innerHTML = noticeHtml + cardsHtml;
    if (btnSave) btnSave.disabled = false;

    // Bind option selection handlers
    $$('.add-q-opt-input', body).forEach(inp => {
      inp.addEventListener('change', () => {
        const qIdx = parseInt(inp.dataset.qIdx, 10);
        const oIdx = parseInt(inp.dataset.oIdx, 10);
        const q = sess.questions[qIdx];
        if (!q) return;
        if ((q.type || 'single') === 'multi') {
          const cur = new Set(sess.answers[qIdx].selectedIndices || []);
          if (inp.checked) cur.add(oIdx);
          else cur.delete(oIdx);
          sess.answers[qIdx].selectedIndices = Array.from(cur).sort((a, b) => a - b);
        } else {
          sess.answers[qIdx].selectedIndex = inp.checked ? oIdx : -1;
        }
        const card = body.querySelector(`.add-q-card[data-q-idx="${qIdx}"]`);
        if (card) {
          $$('.add-q-opt-row', card).forEach(row => {
            const rIdx = parseInt(row.dataset.oIdx, 10);
            const active = (q.type === 'multi')
              ? sess.answers[qIdx].selectedIndices.includes(rIdx)
              : sess.answers[qIdx].selectedIndex === rIdx;
            row.classList.toggle('is-selected', active);
          });
        }
        updateAdditionalQuestionsPreview();
      });
    });

    // Bind open question text and points handlers
    $$('.add-q-open-textarea', body).forEach(ta => {
      ta.addEventListener('input', () => {
        const qIdx = parseInt(ta.dataset.qIdx, 10);
        if (sess.answers[qIdx]) sess.answers[qIdx].studentAnswerText = ta.value;
      });
    });

    $$('.add-q-open-pts', body).forEach(inp => {
      inp.addEventListener('input', () => {
        const qIdx = parseInt(inp.dataset.qIdx, 10);
        let val = parseFloat(inp.value);
        if (isNaN(val) || val < 0) val = 0;
        if (val > ptsPerQ) val = ptsPerQ;
        if (sess.answers[qIdx]) sess.answers[qIdx].openPoints = val;
        updateAdditionalQuestionsPreview();
      });
    });

    $$('.add-q-open-preset', body).forEach(btn => {
      btn.addEventListener('click', () => {
        const qIdx = parseInt(btn.dataset.qIdx, 10);
        const val = Math.min(ptsPerQ, Math.max(0, parseFloat(btn.dataset.pts) || 0));
        if (sess.answers[qIdx]) sess.answers[qIdx].openPoints = val;
        const inp = body.querySelector(`.add-q-open-pts[data-q-idx="${qIdx}"]`);
        if (inp) inp.value = String(val);
        updateAdditionalQuestionsPreview();
      });
    });

    updateAdditionalQuestionsPreview();
  }

  function computeSingleAdditionalQuestionPreviewPoints(q, ansState, ptsPerQ) {
    const qType = (q.type || 'single').toLowerCase();
    if (qType === 'open') {
      const val = Math.min(ptsPerQ, Math.max(0, Number(ansState.openPoints || 0)));
      return Math.round(val * 100) / 100;
    }
    if (qType === 'multi') {
      const selArr = Array.isArray(ansState.selectedIndices) ? ansState.selectedIndices : [];
      if (!selArr.length) return 0;
      const corrArr = Array.isArray(q.correctIndices) ? q.correctIndices.map(Number) : [Number(q.correctIndex ?? 0)];
      const optsLen = Array.isArray(q.options) ? q.options.length : 0;
      const rawPtsArr = Array.isArray(q.points) && q.points.length === optsLen ? q.points.map(Number) : [];
      let positiveTotal = 0;
      let sumAll = 0;
      let validWeights = rawPtsArr.length === optsLen && optsLen > 0;
      if (validWeights) {
        rawPtsArr.forEach((w, idx) => {
          if (!isFinite(w)) { validWeights = false; return; }
          sumAll += w;
          if (w > 0) positiveTotal += w;
          const isCorr = corrArr.includes(idx);
          if (isCorr ? (w <= 0) : (w > 0)) validWeights = false;
        });
        if (positiveTotal <= 0 || Math.abs(sumAll) > 0.001) validWeights = false;
      }
      let qPts = 0;
      if (validWeights) {
        let sumSel = 0;
        selArr.forEach(si => {
          const idx = Number(si);
          if (idx >= 0 && idx < rawPtsArr.length) sumSel += rawPtsArr[idx];
        });
        qPts = Math.max(0, Math.round((ptsPerQ * (sumSel / positiveTotal)) * 100) / 100);
      } else {
        const cCount = Math.max(1, corrArr.length);
        const wCount = Math.max(1, optsLen - cCount);
        let pts = 0;
        selArr.forEach(si => {
          if (corrArr.includes(Number(si))) pts += (ptsPerQ / cCount);
          else pts -= (ptsPerQ / wCount);
        });
        qPts = Math.max(0, Math.round(pts * 100) / 100);
      }
      if (qPts > ptsPerQ) qPts = ptsPerQ;
      if (Math.abs(qPts - ptsPerQ) < 0.01) qPts = ptsPerQ;
      return qPts;
    }
    const corrIdx = Array.isArray(q.correctIndex) ? Number(q.correctIndex[0] ?? 0) : Number(q.correctIndex ?? 0);
    return Number(ansState.selectedIndex) === corrIdx ? ptsPerQ : 0;
  }

  function updateAdditionalQuestionsPreview() {
    const sess = state.activeAdditionalSession;
    const previewEl = $('#additionalQuestionsPreviewSummary');
    if (!sess || !previewEl) return;

    const { record, drawData, questions, answers } = sess;
    const ptsPerQ = Number(drawData.pointsPerQuestion || 1);
    const testObj = drawData.test || record;
    const initPts = Number(testObj.points ?? record.points ?? 0);
    const initMax = Number(testObj.maxPoints ?? record.maxPoints ?? 0);

    let addPts = 0;
    questions.forEach((q, idx) => {
      const qp = computeSingleAdditionalQuestionPreviewPoints(q, answers[idx] || {}, ptsPerQ);
      addPts += qp;
      const badge = $(`#addQScoreBadge_${idx}`);
      if (badge) {
        badge.textContent = `${qp.toFixed(1)} / ${ptsPerQ.toFixed(1)}`;
        badge.style.color = qp >= ptsPerQ - 0.001 ? 'var(--success)' : (qp > 0 ? 'var(--warning)' : 'var(--muted)');
      }
    });

    const addMax = Math.round(questions.length * ptsPerQ * 100) / 100;
    const totalPts = Math.round((initPts + addPts) * 100) / 100;
    const totalMax = Math.round((initMax + addMax) * 100) / 100;
    const pct = totalMax > 0 ? Math.round((totalPts / totalMax) * 1000) / 10 : 0;
    const gradesMap = drawData.grades || state.quizGrades || {};
    const gradeRes = determineGradeClient(totalPts, totalMax, gradesMap);
    const passBadge = gradeRes.passed
      ? `<span class="badge badge-pass">${escapeHtml(I18n.t('stats.badge_pass', null, 'PASS'))}</span>`
      : `<span class="badge badge-fail">${escapeHtml(I18n.t('stats.badge_fail', null, 'FAIL'))}</span>`;

    previewEl.innerHTML = `
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span><strong>${escapeHtml(I18n.t('stats.add_q_initial_pts_label', null, 'Initial:'))}</strong> <span style="font-family:var(--mono)">${initPts.toFixed(1)}/${initMax.toFixed(1)}</span></span>
        <span>+</span>
        <span><strong>${escapeHtml(I18n.t('stats.add_q_additional_pts_label', null, 'Additional:'))}</strong> <span style="font-family:var(--mono)">${addPts.toFixed(1)}/${addMax.toFixed(1)}</span></span>
        <span>=</span>
        <span><strong>${escapeHtml(I18n.t('stats.add_q_combined_pts_label', null, 'Total combined:'))}</strong> <span style="font-family:var(--mono);font-weight:800">${totalPts.toFixed(1)}/${totalMax.toFixed(1)} (${pct.toFixed(1)}%)</span></span>
        <span>|</span>
        <span><strong>${escapeHtml(I18n.t('stats.add_q_new_grade_label', null, 'Recalculated grade:'))}</strong>
          <span class="badge badge-grade badge-grade-${String(gradeRes.grade).replace('.', '')}">${escapeHtml(gradeRes.grade)}</span>
          ${passBadge}
        </span>
      </div>
    `;
  }

  async function saveAdditionalQuestionsSession() {
    const sess = state.activeAdditionalSession;
    const btnSave = $('#btnSaveAdditionalQuestions');
    if (!sess || !sess.questions.length) return;

    const oldHtml = btnSave ? btnSave.innerHTML : '';
    if (btnSave) {
      btnSave.disabled = true;
      btnSave.innerHTML = '⏳ ' + escapeHtml(I18n.t('stats.add_q_saving', null, 'Saving...'));
    }

    const payloadQuestions = sess.questions.map((q, idx) => {
      const a = sess.answers[idx] || {};
      return {
        id: q.id,
        type: q.type,
        question: q.question,
        module: q.module,
        level: q.level,
        options: q.options || [],
        points: Array.isArray(q.points) ? q.points : [],
        correctIndex: q.correctIndex,
        correctIndices: q.correctIndices || [],
        selectedIndex: a.selectedIndex,
        selectedIndices: a.selectedIndices || [],
        studentAnswerText: a.studentAnswerText || '',
        modelAnswer: q.modelAnswer || '',
        openPoints: Number(a.openPoints || 0)
      };
    });

    const bodyPayload = {
      action: 'save_additional_questions',
      quiz: sess.drawData.quiz || sess.record.quiz || state.selectedQuiz,
      recordId: sess.drawData.recordId || sess.record.id,
      file: sess.drawData.attemptFile || sess.record.attemptFile || '',
      questions: payloadQuestions
    };

    const endpoints = [
      'save_config.php?action=save_additional_questions',
      '../save_summary.php?action=save_additional_questions'
    ];

    let resp = null;
    for (const ep of endpoints) {
      try {
        const res = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(bodyPayload)
        });
        if (res.ok) {
          const json = await res.json();
          if (json && json.ok) {
            resp = json;
            break;
          } else if (json && json.error) {
            resp = json;
          }
        }
      } catch (_) {}
    }

    if (btnSave) {
      btnSave.disabled = false;
      btnSave.innerHTML = oldHtml;
    }

    if (!resp || !resp.ok) {
      alert(I18n.t('stats.add_q_save_error', null, 'Error saving additional questions session:') + ' ' + ((resp && resp.error) || I18n.t('common.error', null, 'Error')));
      return;
    }

    closeAdditionalQuestionsModal();
    await loadStatsData(state.selectedQuiz);
    alert(I18n.t('stats.add_q_save_success', null, 'Additional questions session saved. Student grade has been recalculated.'));
  }

  function updateTableSortHeaders() {
    $$('#resultsTable th[data-col]').forEach(th => {
      th.classList.remove('sort-asc', 'sort-desc');
      if (th.dataset.col === state.sortCol) {
        th.classList.add(state.sortAsc ? 'sort-asc' : 'sort-desc');
      }
    });
  }

  function formatDuration(sec) {
    return formatSeconds(sec);
  }

  // TABELA REJESTRU IP
  function renderIpsTable() {
    const list = state.filteredRecords;
    const ipMap = {};

    // Najpierw integrujemy z bazy serwera quizz_registry.json
    if (state.ipRegistry && typeof state.ipRegistry === 'object') {
      Object.entries(state.ipRegistry).forEach(([ip, info]) => {
        if (!info || typeof info !== 'object') return;
        const attemptsCount = info.attempts || (Array.isArray(info.tests) ? info.tests.length : 0);
        let sSet = new Set();
        if (Array.isArray(info.students)) {
          info.students.forEach(s => sSet.add(s));
        } else if (info.student) {
          sSet.add(info.student);
        }

        const durSec = info.durationSeconds ?? null;
        let formattedDur = info.duration || (durSec != null ? formatDuration(durSec) : '-');

        ipMap[ip] = {
          ip,
          attempts: attemptsCount,
          students: sSet,
          firstCompletedAt: info.firstCompletedAt || info.startedAt || '-',
          lastCompletedAt: info.lastCompletedAt || info.finishedAt || '-',
          points: info.points ?? null,
          maxPoints: info.maxPoints ?? null,
          score: info.score || (info.points != null && info.maxPoints != null ? `${info.points} / ${info.maxPoints}` : (info.points != null ? String(info.points) : '-')),
          durationSeconds: durSec,
          duration: formattedDur,
          tests: Array.isArray(info.tests) ? info.tests : []
        };
      });
    }

    // Uzupełniamy z wczytanych rekordów
    list.forEach(r => {
      if (!r.ip) return;
      if (!ipMap[r.ip]) {
        ipMap[r.ip] = {
          ip: r.ip,
          attempts: 0,
          students: new Set(),
          firstCompletedAt: r.finishedAt || r.receivedAt || '-',
          lastCompletedAt: r.finishedAt || r.receivedAt || '-',
          points: null,
          maxPoints: null,
          score: '-',
          durationSeconds: null,
          duration: '-',
          tests: []
        };
      }
      ipMap[r.ip].attempts = Math.max(ipMap[r.ip].attempts, 1);
      if (r.student) ipMap[r.ip].students.add(r.student);
      if (r.points != null && ipMap[r.ip].points == null) {
        ipMap[r.ip].points = r.points;
        ipMap[r.ip].maxPoints = r.maxPoints;
        ipMap[r.ip].score = (r.points != null && r.maxPoints != null) ? `${r.points} / ${r.maxPoints}` : `${r.points}`;
      }
      if (r.durationSeconds != null && ipMap[r.ip].durationSeconds == null) {
        ipMap[r.ip].durationSeconds = r.durationSeconds;
        ipMap[r.ip].duration = formatDuration(r.durationSeconds);
      }
    });

    let ipList = Object.values(ipMap);
    $('#ipCountSub').textContent = I18n.t('stats.ip_count_sub', {count: ipList.length}, `(${ipList.length} IP addresses)`);

    // Sortowanie IP
    const col = state.ipSortCol;
    const asc = state.ipSortAsc ? 1 : -1;
    ipList.sort((a, b) => {
      if (col === 'attempts') return (a.attempts - b.attempts) * asc;
      if (col === 'studentCount') return (a.students.size - b.students.size) * asc;
      if (col === 'points') return ((a.points ?? -1) - (b.points ?? -1)) * asc;
      if (col === 'durationSeconds') return ((a.durationSeconds ?? -1) - (b.durationSeconds ?? -1)) * asc;
      return String(a[col] || '').localeCompare(String(b[col] || ''), undefined, { numeric: true }) * asc;
    });

    const tbody = $('#ipsTableBody');
    if (!ipList.length) {
      tbody.innerHTML = `<tr><td colspan="9" style="text-align:center;padding:24px;color:var(--muted)">${escapeHtml(I18n.t('stats.no_ip_records', null, 'No IP address records found.'))}</td></tr>`;
      return;
    }

    tbody.innerHTML = ipList.map(item => {
      const sCount = item.students.size;
      const sList = Array.from(item.students).slice(0, 5).map(name => `<span class="badge" style="background:#f1f5f9;border:1px solid var(--line);margin:1px">${escapeHtml(name)}</span>`).join(' ');
      const sMore = sCount > 5 ? `<small style="color:var(--muted)">+${sCount - 5} ${escapeHtml(I18n.t('common.more', null, 'more'))}</small>` : '';

      let statusBadge = `<span class="badge badge-pass">${escapeHtml(I18n.t('stats.ip_status_ok', null, 'Normal (1 student)'))}</span>`;
      if (sCount > 1) {
        statusBadge = `<span class="badge badge-repeat" title="${escapeHtml(I18n.t('stats.ip_multi_students_title', null, 'Multiple different students took the test from the same IP address'))}">${escapeHtml(I18n.t('stats.ip_multi_students', {count: sCount}, `Multiple students (${sCount})`))}</span>`;
      } else if (item.attempts > 1) {
        statusBadge = `<span class="badge badge-repeat" title="${escapeHtml(I18n.t('stats.ip_repeat_person_title', null, 'One person took the test more than once'))}">${escapeHtml(I18n.t('stats.ip_repeat_person', {count: item.attempts}, `Repeat (${item.attempts} attempts)`))}</span>`;
      }

      let scoreHtml = '-';
      if (item.score && item.score !== '-') {
        scoreHtml = `<strong style="font-family:var(--mono);color:var(--brand)">${escapeHtml(item.score)}</strong>`;
      } else if (item.points != null) {
        scoreHtml = `<strong style="font-family:var(--mono)">${item.points}</strong>`;
      }
      if (item.tests && item.tests.length > 1) {
        const testsSummary = item.tests.map(t => `${t.score || '-'} (${t.duration || '-'})`).join(', ');
        scoreHtml += `<br><small style="color:var(--muted);font-size:0.75rem" title="${escapeHtml(I18n.t('stats.ip_history_title', null, 'Attempt history'))}">${escapeHtml(testsSummary)}</small>`;
      }

      let durHtml = '-';
      if (item.duration && item.duration !== '-') {
        durHtml = `<span class="badge" style="background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd">${escapeHtml(item.duration)}</span>`;
      } else if (item.durationSeconds != null) {
        durHtml = `<span class="badge" style="background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd">${formatDuration(item.durationSeconds)}</span>`;
      }

      return `
        <tr>
          <td style="font-family:var(--mono);font-weight:700">${escapeHtml(item.ip)}</td>
          <td style="font-family:var(--mono);font-weight:800;color:var(--brand)">${item.attempts}</td>
          <td><strong>${sCount}</strong></td>
          <td>${sList} ${sMore}</td>
          <td>${scoreHtml}</td>
          <td>${durHtml}</td>
          <td style="font-size:0.8rem;white-space:nowrap">${escapeHtml(item.firstCompletedAt)}</td>
          <td style="font-size:0.8rem;white-space:nowrap">${escapeHtml(item.lastCompletedAt)}</td>
          <td>${statusBadge}</td>
        </tr>
      `;
    }).join('');
  }

  function startLiveAutoRefresh() {
    if (state.liveTimerId) clearInterval(state.liveTimerId);
    state.liveTimerId = setInterval(() => {
      if (state.liveAutoRefresh) {
        loadActiveSessions();
      }
    }, 10000);
  }

  async function loadActiveSessions() {
    const slug = state.selectedQuiz || '';
    const param = (slug && slug !== 'all') ? `&quiz=${encodeURIComponent(slug)}` : '';
    const endpoints = [
      `../save_summary.php?action=get_active_sessions${param}`,
      `save_summary.php?action=get_active_sessions${param}`
    ];
    for (const ep of endpoints) {
      try {
        const res = await fetch(`${ep}&t=${Date.now()}`);
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok && Array.isArray(data.sessions)) {
          state.activeSessions = data.sessions;
          state.serverTime = data.serverTime || Math.floor(Date.now() / 1000);
          renderActiveSessionsTable();
          break;
        }
      } catch (e) {
        // silent
      }
    }
  }

  function renderActiveSessionsTable() {
    const sessions = state.activeSessions || [];
    const count = sessions.length;
    const badgeAspect = $('#liveBadgeAspectCount');
    if (badgeAspect) badgeAspect.textContent = count;
    const badgeActive = $('#liveActiveCountBadge');
    if (badgeActive) badgeActive.textContent = count;

    const tbody = $('#liveSessionsTableBody');
    if (!tbody) return;

    if (count === 0) {
      tbody.innerHTML = `<tr><td colspan="10" style="text-align:center;padding:24px;color:var(--muted)">${I18n.t('stats.no_active_sessions')}</td></tr>`;
      return;
    }

    const nowSec = Math.floor(Date.now() / 1000);

    const rows = sessions.map((sess, idx) => {
      const stu = sess.student || {};
      const fullName = escapeHtml(stu.fullName || 'Student');
      const studentId = escapeHtml(stu.studentId || '-');
      const group = escapeHtml(stu.group || '-');
      const quizName = escapeHtml(sess.quizName || sess.quiz || 'Quiz');
      const ip = escapeHtml(sess.ip || '-');

      const startedAtDate = sess.startedAt ? new Date(sess.startedAt * 1000) : new Date();
      const startedAtStr = startedAtDate.toLocaleTimeString();

      const elapsedSec = Math.max(0, nowSec - (sess.startedAt || nowSec));
      const elapsedStr = formatSeconds(elapsedSec);
      const limitStr = sess.timeLimitSeconds > 0 ? formatSeconds(sess.timeLimitSeconds) : I18n.t('quizz.time_unlimited', null, 'Unlimited');

      const totalQ = sess.totalQuestions || 0;
      const currQ = sess.currentQuestion || 1;
      const ansCnt = sess.answeredCount || 0;
      const progressPercent = totalQ > 0 ? Math.min(100, Math.round((ansCnt / totalQ) * 100)) : 0;

      const pingDiff = Math.max(0, nowSec - (sess.lastPingAt || sess.startedAt || nowSec));
      let pingDotColor = '#15803d'; // green
      let pingLabel = I18n.t('stats.active_now');
      if (pingDiff > 35) {
        pingDotColor = '#d97706'; // yellow/amber
      }
      if (pingDiff > 60) {
        pingDotColor = '#b91c1c'; // red
      }

      return `
        <tr>
          <td style="text-align:center;font-weight:700;color:var(--muted)">${idx + 1}</td>
          <td><strong style="color:var(--brand)">${fullName}</strong></td>
          <td><span style="font-family:var(--mono);font-size:0.85rem">${studentId}</span></td>
          <td><span class="badge" style="background:#e0f2fe;color:#0369a1;padding:2px 8px;font-weight:700;border-radius:4px">${group}</span></td>
          <td><span style="font-size:0.85rem;font-weight:600">${quizName}</span></td>
          <td><span style="font-family:var(--mono);font-size:0.82rem;color:var(--muted)">${ip}</span></td>
          <td><span style="font-size:0.85rem">${startedAtStr}</span></td>
          <td><strong style="color:var(--text)">${elapsedStr}</strong> <span style="font-size:0.75rem;color:var(--muted)">/ ${limitStr}</span></td>
          <td>
            <div style="font-size:0.8rem;display:flex;justify-content:space-between;align-items:center">
              <span><strong>${escapeHtml(I18n.t('stats.live_q_short', null, 'Q.'))} ${currQ}</strong> / ${totalQ}</span>
              <span style="font-size:0.75rem;color:var(--muted)">${escapeHtml(I18n.t('stats.live_ans_short', null, 'ans:'))} ${ansCnt}/${totalQ}</span>
            </div>
            <div class="progress-live" title="${escapeHtml(I18n.t('stats.live_answered_title', {answered: ansCnt, total: totalQ, pct: progressPercent}, `Answered ${ansCnt} of ${totalQ} questions (${progressPercent}%)`))}">
              <div class="progress-live-bar" style="width:${progressPercent}%"></div>
            </div>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:6px;font-size:0.8rem">
              <span style="display:inline-block;width:7px;height:7px;border-radius:50%!important;background:${pingDotColor}"></span>
              <span style="font-weight:600;color:${pingDotColor}">${pingLabel}</span>
              <span style="color:var(--muted);font-size:0.75rem">(${escapeHtml(I18n.t('stats.sec_ago', {sec: pingDiff}, `${pingDiff}s ago`))})</span>
            </div>
          </td>
        </tr>
      `;
    }).join('');

    tbody.innerHTML = rows;
  }

  function openModal() {
    const modal = $('#summaryModal');
    if (modal) {
      modal.hidden = false;
      modal.style.display = 'grid';
    }
    document.body.classList.add('modal-open');
  }

  function closeModal() {
    const modal = $('#summaryModal');
    if (modal) {
      modal.hidden = true;
      modal.style.display = 'none';
    }
    if ($('#modalSeparateBar')) {
      $('#modalSeparateBar').style.display = 'none';
    }
    if ($('#btnModalSwitchToGrading')) {
      $('#btnModalSwitchToGrading').style.display = 'none';
    }
    document.body.classList.remove('modal-open');
  }

  function openGradingModal() {
    const modal = $('#gradingModal');
    if (modal) {
      modal.hidden = false;
      modal.style.display = 'grid';
    }
    document.body.classList.add('modal-open');
  }

  function closeGradingModal() {
    const modal = $('#gradingModal');
    if (modal) {
      modal.hidden = true;
      modal.style.display = 'none';
    }
    document.body.classList.remove('modal-open');
  }

  // POBIERANIE SZCZEGÓŁÓW PRACY STUDENTA
  async function fetchAttemptData(item) {
    if (!item) return null;
    if (Array.isArray(item.questions) && item.questions.length > 0) {
      return {
        quiz: item.quiz || state.selectedQuiz,
        quizName: item.quizName || item.quiz || state.selectedQuiz,
        student: item.student,
        studentId: item.studentId,
        group: item.group,
        finishedAt: item.finishedAt,
        durationSeconds: item.durationSeconds,
        points: item.points,
        maxPoints: item.maxPoints,
        percentage: item.percentage,
        grade: item.grade,
        passed: item.passed,
        ip: item.ip,
        modules: item.modules || {},
        questions: item.questions
      };
    }

    if (item.attemptFile || item.id) {
      const qParams = new URLSearchParams();
      if (item.attemptFile) qParams.set('file', item.attemptFile);
      if (item.id) qParams.set('id', item.id);
      if (item.quiz || state.selectedQuiz) qParams.set('quiz', item.quiz || state.selectedQuiz);

      const endpoints = [
        `save_config.php?action=get_attempt&${qParams.toString()}`,
        `../save_summary.php?action=get_attempt&${qParams.toString()}`,
        `save_summary.php?action=get_attempt&${qParams.toString()}`
      ];

      for (const ep of endpoints) {
        try {
          const res = await fetch(ep);
          if (res.ok) {
            const json = await res.json();
            if (json && json.ok && json.data) {
              return json.data;
            }
          }
        } catch (_) {}
      }
    }
    return null;
  }

  // Resolve per-question maximum points, inferring from total attempt maxPoints
  // when legacy records omitted per-question maxPoints.
  function resolveAttemptDefaultQuestionMax(attemptData, item) {
    const questions = (attemptData && Array.isArray(attemptData.questions))
      ? attemptData.questions
      : (item && Array.isArray(item.questions) ? item.questions : []);
    const testObj = (attemptData && typeof attemptData.test === 'object' && attemptData.test !== null) ? attemptData.test : {};
    const rawTotalMax = (testObj.maxPoints !== undefined && testObj.maxPoints !== null)
      ? testObj.maxPoints
      : ((attemptData && attemptData.maxPoints !== undefined && attemptData.maxPoints !== null)
        ? attemptData.maxPoints
        : item?.maxPoints);
    const attemptMaxPoints = parseFloat(rawTotalMax ?? 0);
    if (!Array.isArray(questions) || questions.length === 0 || !isFinite(attemptMaxPoints) || attemptMaxPoints <= 0) {
      return 1;
    }
    let knownSum = 0;
    let missingCount = 0;
    questions.forEach(qq => {
      const m = qq ? parseFloat(qq.maxPoints) : NaN;
      if (isFinite(m) && m > 0) knownSum += m;
      else missingCount++;
    });
    if (missingCount > 0 && attemptMaxPoints > knownSum) {
      const inferred = Math.round(((attemptMaxPoints - knownSum) / missingCount) * 100) / 100;
      if (isFinite(inferred) && inferred > 0) return inferred;
    }
    const avg = Math.round((attemptMaxPoints / questions.length) * 100) / 100;
    return (isFinite(avg) && avg > 0) ? avg : 1;
  }

  function resolveQuestionMaxPoints(q, attemptData, item, defaultMaxOverride = null) {
    const explicit = q ? parseFloat(q.maxPoints) : NaN;
    if (isFinite(explicit) && explicit > 0) return explicit;
    if (defaultMaxOverride !== null && isFinite(defaultMaxOverride) && defaultMaxOverride > 0) {
      return defaultMaxOverride;
    }
    return resolveAttemptDefaultQuestionMax(attemptData, item);
  }

  // GENEROWANIE CZYSTEGO KODU HTML POJEDYNCZEGO ARKUSZA EGZAMINACYJNEGO
  // Build per-module statistics from the attempt questions. This keeps the
  // "Test module results" section correct even for attempts whose stored
  // module totals were saved before the open question was manually graded.
  function buildModuleStatsFromAttempt(attemptData, item) {
    const questions = (attemptData && Array.isArray(attemptData.questions))
      ? attemptData.questions
      : (item && Array.isArray(item.questions) ? item.questions : []);
    const stored = (attemptData && attemptData.modules) || (item && item.modules) || {};

    if (!Array.isArray(questions) || questions.length === 0) return stored;
    const hasModuleInfo = questions.some(q => q && typeof q.module === 'string' && q.module.trim() !== '');
    if (!hasModuleInfo) return stored;

    const defaultMax = resolveAttemptDefaultQuestionMax(attemptData, item);

    const stats = {};
    questions.forEach(q => {
      if (!q || typeof q !== 'object') return;
      const moduleName = String(q.module || '').trim() || 'LAB';
      const maxPts = resolveQuestionMaxPoints(q, attemptData, item, defaultMax);
      const pts = parseFloat(q.points);
      const points = isFinite(pts) ? pts : 0;
      const status = String(q.status || '').toLowerCase();

      if (!stats[moduleName]) {
        stats[moduleName] = { total: 0, correct: 0, wrong: 0, unanswered: 0, points: 0, maxPoints: 0 };
      }
      stats[moduleName].total++;
      stats[moduleName].points += points;
      stats[moduleName].maxPoints += maxPts;

      if (status === 'correct') stats[moduleName].correct++;
      else if (status === 'unanswered') stats[moduleName].unanswered++;
      else if (status === 'open') { /* awaiting manual review */ }
      else stats[moduleName].wrong++;
    });

    Object.values(stats).forEach(s => {
      s.points = Math.round(s.points * 100) / 100;
      s.maxPoints = Math.round(s.maxPoints * 100) / 100;
    });

    return stats;
  }

  function generateExamPaperHtml(attemptData, item, isMulti = false, pageIndex = 1, totalPages = 1) {
    const stObj = (attemptData && typeof attemptData.student === 'object' && attemptData.student !== null) ? attemptData.student : {};
    const testObj = (attemptData && typeof attemptData.test === 'object' && attemptData.test !== null) ? attemptData.test : {};
    const student = escapeHtml(stObj.fullName || (typeof attemptData?.student === 'string' ? attemptData.student : '') || item.student || 'Student');
    const album = escapeHtml(stObj.studentId || stObj.album || attemptData?.studentId || item.studentId || '-');
    const group = escapeHtml(stObj.group || attemptData?.group || item.group || '-');
    const dateStr = escapeHtml(formatDateTime(testObj.finishedAt || attemptData?.finishedAt || attemptData?.savedAt || item.finishedAt || item.receivedAt));
    const duration = formatSeconds(testObj.durationSeconds ?? attemptData?.durationSeconds ?? item.durationSeconds);
    const ip = escapeHtml(stObj.ip || attemptData?.ip || item.ip || '-');
    const points = (testObj.points !== undefined) ? testObj.points : ((attemptData && attemptData.points !== undefined) ? attemptData.points : item.points);
    const maxPoints = (testObj.maxPoints !== undefined) ? testObj.maxPoints : ((attemptData && attemptData.maxPoints !== undefined) ? attemptData.maxPoints : item.maxPoints);
    const pct = (testObj.percentage !== undefined) ? testObj.percentage : ((attemptData && attemptData.percentage !== undefined) ? attemptData.percentage : item.percentage);
    const grade = testObj.grade || attemptData?.grade || item.grade || '-';
    const passed = (testObj.passed !== undefined) ? testObj.passed : ((attemptData && attemptData.passed !== undefined) ? attemptData.passed : item.passed);
    const quizName = escapeHtml((attemptData && attemptData.quizName) || item.quizName || item.quiz || state.selectedQuiz || 'Kryptologia');

    const passBadge = passed
      ? `<span class="badge badge-pass" style="font-size:0.85rem;padding:3px 8px;border-radius:0 !important">${escapeHtml(I18n.t('stats.passed_badge', null, 'PASSED'))}</span>`
      : `<span class="badge badge-fail" style="font-size:0.85rem;padding:3px 8px;border-radius:0 !important">${escapeHtml(I18n.t('stats.failed_badge', null, 'FAILED'))}</span>`;

    const gradeBadge = `<span class="badge badge-grade badge-grade-${String(grade).replace('.', '')}" style="font-size:1rem;padding:3px 10px;border-radius:0 !important">${grade}</span>`;

    const multiBadge = isMulti
      ? `<span class="badge" style="background:#1e3a8a;color:#ffffff;font-size:0.75rem;padding:2px 6px;margin-right:8px;display:inline-block;border-radius:0 !important">Arkusz ${pageIndex} z ${totalPages}</span>`
      : '';

    // Obliczenia statystyk do sekcji 1
    const questions = (attemptData && Array.isArray(attemptData.questions)) ? attemptData.questions : (Array.isArray(item.questions) ? item.questions : []);
    const totalQuestions = testObj.totalQuestions || questions.length || item.totalQuestions || 0;
    const openCount = questions.filter(q => q.type === 'open' || q.typ === 'open').length;
    const multiCount = questions.filter(q => (q.type === 'multi' || q.typ === 'multi') || (Array.isArray(q.correctIndex) && q.correctIndex.length > 1) || (Array.isArray(q.correctIndexes) && q.correctIndexes.length > 1) || (Array.isArray(q.selectedIndex) && q.selectedIndex.length > 1)).length;
    const singleCount = Math.max(0, questions.length - openCount - multiCount);
    const uncheckedOpenCount = questions.filter(q => (q.type === 'open' || q.typ === 'open') && !q.checked && !q.isGraded && q.status !== 'graded' && q.status !== 'checked' && (!q.points || Number(q.points) <= 0)).length;

    // Additional questions added during a supplementary session (if any).
    // Prefer the session counter, but fall back to the per-question flag so
    // older attempts are still marked correctly. Use the larger of the two so
    // repeated supplementary sessions are counted in full.
    const additionalSessionInfo = (attemptData && attemptData.additionalSession) || (testObj && testObj.additionalSession) || (item && item.additionalSession) || {};
    const flaggedAdditionalCount = questions.filter(q => q && (q.isAdditional === true || q.isAdditional === 'true' || q.isAdditional === 1)).length;
    let sessionAdditionalCount = parseInt(additionalSessionInfo.additionalQuestionsCount, 10);
    if (!isFinite(sessionAdditionalCount) || sessionAdditionalCount < 0) sessionAdditionalCount = 0;
    let additionalCount = Math.max(sessionAdditionalCount, flaggedAdditionalCount);
    if (additionalCount > questions.length) additionalCount = questions.length;
    const additionalStartIndex = additionalCount > 0 ? questions.length - additionalCount : questions.length;
    const isAdditionalQuestion = (q, qIdx) => {
      if (q && (q.isAdditional === true || q.isAdditional === 'true' || q.isAdditional === 1)) return true;
      return additionalCount > 0 && qIdx >= additionalStartIndex;
    };
    const defaultQuestionMax = resolveAttemptDefaultQuestionMax(attemptData, item);
    const closedCount = questions.length - openCount;
    const correctCount = testObj.correct ?? item.correct ?? questions.filter(q => {
      const qMaxNum = resolveQuestionMaxPoints(q, attemptData, item, defaultQuestionMax);
      return q.status === 'correct' || q.isCorrect === true || (q.points > 0 && q.points >= qMaxNum - 0.001);
    }).length;
    const wrongCount = testObj.wrong ?? item.wrong ?? questions.filter(q => (q.type !== 'open' && q.typ !== 'open') && q.status !== 'correct' && !q.isCorrect && (q.points === undefined || q.points <= 0)).length;

    const durSec = Number(testObj.durationSeconds ?? attemptData?.durationSeconds ?? item.durationSeconds ?? 0);
    const avgTimeStr = testObj.avgTimePerQuestion || (totalQuestions > 0 ? (Math.round((durSec / totalQuestions) * 10) / 10) + ' ' + I18n.t('stats.sec_per_question', null, 's / question') : '-');
    const startedAtStr = escapeHtml(formatDateTime(testObj.startedAt || attemptData?.startedAt || item.startedAt) || '-');

    const grades = (attemptData && attemptData.grades) || (testObj && testObj.grades) || (item && item.grades) || state.quizGrades || {
      '2.0': '0',
      '3.0': '50%',
      '3.5': '60%',
      '4.0': '70%',
      '4.5': '80%',
      '5.0': '90%'
    };

    const gradeLabels = {
      '2.0': I18n.t('stats.grade_name_20', null, 'fail'),
      '3.0': I18n.t('stats.grade_name_30', null, 'satisfactory'),
      '3.5': I18n.t('stats.grade_name_35', null, 'satisfactory plus'),
      '4.0': I18n.t('stats.grade_name_40', null, 'good'),
      '4.5': I18n.t('stats.grade_name_45', null, 'good plus'),
      '5.0': I18n.t('stats.grade_name_50', null, 'very good')
    };

    const sortedGradeKeys = Object.keys(grades).sort((a, b) => parseFloat(a) - parseFloat(b));
    let gradingScaleHtml = '';
    sortedGradeKeys.forEach((gKey, idx) => {
      const rawThresh = String(grades[gKey] || '').trim();
      const isAwarded = (String(grade) === String(gKey));
      const lbl = gradeLabels[gKey] || '';

      let threshText = '';
      if (gKey === '2.0') {
        const nextKey = sortedGradeKeys[idx + 1];
        const nextThresh = nextKey ? (grades[nextKey] || '50%') : '50%';
        threshText = `${I18n.t('stats.grade_below', null, 'below')} ${nextThresh.includes('%') ? nextThresh : nextThresh + '%'}`;
      } else {
        threshText = `${I18n.t('stats.grade_from', null, 'from')} ${rawThresh.includes('%') ? rawThresh : rawThresh + '%'}`;
      }

      const cardStyle = isAwarded
        ? 'border:2px solid #2563eb;background:#eff6ff;padding:6px 10px;border-radius:0 !important;flex:1;min-width:110px;'
        : 'border:1px solid #cbd5e1;background:#ffffff;padding:6px 10px;border-radius:0 !important;flex:1;min-width:110px;';

      const badgeHeader = isAwarded
        ? `<div style="font-size:0.68rem;font-weight:800;color:#1d4ed8;text-transform:uppercase;letter-spacing:0.5px">★ ${escapeHtml(I18n.t('stats.student_result_badge', null, 'Student result'))}</div>`
        : `<div style="font-size:0.68rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px">${lbl}</div>`;

      gradingScaleHtml += `
        <div style="${cardStyle}">
          ${badgeHeader}
          <div style="font-size:1.05rem;font-weight:800;font-family:var(--mono);color:${isAwarded ? '#1d4ed8' : 'var(--text)'};margin:2px 0">
            ${gKey} ${isAwarded ? '✓' : ''}
          </div>
          <div style="font-size:0.75rem;color:${isAwarded ? '#1e40af;font-weight:700' : 'var(--muted)'}">
            ${threshText}
          </div>
        </div>
      `;
    });

    let modulesHtml = '';
    const modules = buildModuleStatsFromAttempt(attemptData, item);
    if (modules && Object.keys(modules).length > 0) {
      modulesHtml += `
        <div style="margin-top:10px;padding:8px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:0 !important">
          <div style="font-size:0.75rem;font-weight:700;color:var(--brand);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px">
            ${escapeHtml(I18n.t('stats.module_results_heading', null, 'Test module results:'))}
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:8px">
      `;
      Object.entries(modules).forEach(([mName, mInfo]) => {
        const mPts = typeof mInfo === 'object' ? `${mInfo.points}/${mInfo.maxPoints} ${PTS_UNIT}` : `${mInfo} ${PTS_UNIT}`;
        modulesHtml += `<span style="background:#ffffff;border:1px solid #cbd5e1;padding:3px 8px;font-size:0.78rem;border-radius:0 !important"><strong>${escapeHtml(mName)}:</strong> ${escapeHtml(mPts)}</span>`;
      });
      modulesHtml += `</div></div>`;
    }

    let html = `
      <div class="exam-paper" data-student-id="${album}" data-attempt-id="${item.id}">
        <!-- Górna belka identyfikacyjna arkusza -->
        <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #0f172a;padding-bottom:6px;margin-bottom:12px">
          <div>
            ${multiBadge}
            <span style="font-size:0.95rem;font-weight:800;color:var(--brand);text-transform:uppercase;letter-spacing:0.5px">${escapeHtml(I18n.t('stats.student_exam_sheet', null, 'Student Exam Sheet'))}</span>
            <span style="font-size:0.85rem;color:var(--muted);margin-left:8px">&bull; ${escapeHtml(I18n.t('stats.th_quiz', null, 'Quiz'))}: <strong>${quizName}</strong></span>
          </div>
          <div style="font-size:0.78rem;color:var(--muted)">
            ${escapeHtml(I18n.t('stats.generated_date', null, 'Generated:'))} ${new Date().toLocaleString()} &bull; ${I18n.t('common.version', {version: window.__APP_VERSION__}, 'Version: ' + window.__APP_VERSION__)}
          </div>
        </div>

        <!-- 1. DANE STUDENTA I STATYSTYKI -->
        <div class="exam-section-block" style="border:1px solid #cbd5e1;background:#f8fafc;padding:12px 14px;margin-bottom:14px;border-radius:0 !important">
          <div style="font-size:0.82rem;font-weight:800;text-transform:uppercase;letter-spacing:0.5px;color:var(--brand);margin-bottom:10px;border-bottom:1px solid #e2e8f0;padding-bottom:4px">
            ${I18n.t('stats.student_data_title')}
          </div>
          <div style="display:grid;grid-template-columns:repeat(4, 1fr);gap:10px;font-size:0.85rem">
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.th_student', null, 'Student'))}</span>
              <strong style="font-size:0.95rem;color:var(--text)">${student}</strong>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.th_album', null, 'Student ID'))}</span>
              <span style="font-family:var(--mono);font-weight:700;font-size:0.95rem">${album}</span>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.th_group', null, 'Group'))}</span>
              <span style="font-weight:700">${group}</span>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.th_ip', null, 'IP Address'))}</span>
              <span style="font-family:var(--mono)">${ip}</span>
            </div>

            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.questions_count_label', null, 'Number of questions in test'))}</span>
              <div style="display:flex;align-items:center;gap:4px;flex-wrap:wrap;margin-top:2px">
                <strong style="margin-right:2px">${totalQuestions}</strong>
                ${singleCount > 0 ? `<span class="q-badge q-badge-single" title="${escapeHtml(I18n.t('stats.badge_single_title', null, 'Single choice question'))}">${escapeHtml(I18n.t('stats.badge_type_single', null, 'Single'))}: ${singleCount}</span>` : ''}
                ${multiCount > 0 ? `<span class="q-badge q-badge-multi" title="${escapeHtml(I18n.t('stats.badge_multi_title', null, 'Multiple choice question'))}">${escapeHtml(I18n.t('stats.badge_type_multi', null, 'Multi'))}: ${multiCount}</span>` : ''}
                ${openCount > 0 ? `<span class="q-badge q-badge-open" title="${escapeHtml(I18n.t('stats.badge_open_title', null, 'Open question'))}">${escapeHtml(I18n.t('stats.badge_type_open', null, 'Open'))}: ${openCount}</span>` : ''}
                ${uncheckedOpenCount > 0 ? `<span class="q-badge q-badge-unchecked" title="${escapeHtml(I18n.t('stats.open_ungraded_tooltip', {count: uncheckedOpenCount}, `${uncheckedOpenCount} open questions awaiting manual review`))}">⚠️ ${uncheckedOpenCount} ${escapeHtml(I18n.t('stats.to_review', null, 'to review'))}</span>` : ''}
                ${additionalCount > 0 ? `<span class="q-badge" style="background:#ede9fe !important;color:#5b21b6 !important;border:1px solid #c4b5fd !important" title="${escapeHtml(I18n.t('stats.badge_additional_title', null, 'Additional question from a supplementary session'))}">${escapeHtml(I18n.t('stats.add_q_additional_tag', null, 'Additional'))}: ${additionalCount}</span>` : ''}
              </div>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.answers_given_label', null, 'Submitted answers'))}</span>
              <span><strong style="color:#15803d">${correctCount}</strong> ${escapeHtml(I18n.t('stats.answers_corr_short', null, 'corr.'))} / <strong style="color:#b91c1c">${wrongCount}</strong> ${escapeHtml(I18n.t('stats.answers_incorr_short', null, 'incorr.'))} ${openCount > 0 ? `/ <strong style="color:#6d28d9">${openCount}</strong> ${escapeHtml(I18n.t('stats.answers_open_short', null, 'open'))}` : ''}</span>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.solving_time_label', null, 'Solving duration'))}</span>
              <strong>${duration}</strong>
            </div>
            <div>
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.avg_per_q_label', null, 'Avg per question'))}</span>
              <strong style="color:#2563eb">${avgTimeStr}</strong>
            </div>

            <div style="grid-column: span 2">
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.test_started_label', null, 'Started at'))}</span>
              <span>${startedAtStr}</span>
            </div>
            <div style="grid-column: span 2">
              <span style="display:block;font-size:0.72rem;color:var(--muted);text-transform:uppercase;font-weight:700">${escapeHtml(I18n.t('stats.test_completed_label', null, 'Completed at'))}</span>
              <span>${dateStr}</span>
            </div>
          </div>
        </div>

        <!-- 2. PROTOKÓŁ ZALICZENIA ZE SKALĄ OCEN -->
        <div class="exam-section-block" style="border:2px solid #0f172a;background:#ffffff;padding:12px 14px;margin-bottom:16px;border-radius:0 !important">
          <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #cbd5e1;padding-bottom:8px;margin-bottom:10px">
            <div>
              <span style="font-size:0.95rem;font-weight:800;text-transform:uppercase;letter-spacing:0.5px;color:#0f172a">${escapeHtml(I18n.t('stats.protocol_heading', null, 'Evaluation & Grade Protocol'))}</span>
            </div>
            <div style="display:flex;align-items:center;gap:12px">
              <span style="font-size:0.92rem">${escapeHtml(I18n.t('stats.earned_points_label', null, 'Earned points:'))} <strong>${points !== null ? Number(points).toFixed(1) : '-'}${maxPoints ? ' / ' + Number(maxPoints).toFixed(1) : ''}</strong> (${pct !== null ? Number(pct).toFixed(1) + '%' : '-'})</span>
              ${gradeBadge}
              ${passBadge}
            </div>
          </div>

          <!-- Skala ocen używana w teście -->
          <div style="margin-bottom:10px">
            <div style="font-size:0.75rem;font-weight:700;text-transform:uppercase;color:var(--muted);margin-bottom:6px">
              ${I18n.t('stats.grading_scale_used')}
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
              ${gradingScaleHtml}
            </div>
          </div>

          <!-- Moduły testu jeśli zdefiniowane -->
          ${modulesHtml}

          <!-- Podpis sprawdzającego / egzaminatora -->
          <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-top:12px;padding-top:8px;border-top:1px dashed #cbd5e1;font-size:0.78rem;color:var(--muted)">
            <div>${escapeHtml(I18n.t('stats.electronic_verification', null, 'Electronic system verification NETStudio Sp. z o.o.'))}</div>
            <div>${I18n.t('stats.verifier_signature')}</div>
          </div>
        </div>
    `;

    html += `<div class="exam-questions-title" style="font-size:0.95rem;font-weight:800;color:#0f172a;margin:16px 0 10px 0;border-bottom:2px solid #e2e8f0;padding-bottom:6px">${escapeHtml(I18n.t('stats.questions_breakdown_heading', {count: questions.length}, `Detailed breakdown of questions and answers (${questions.length} questions)`))}</div>`;

    if (questions.length === 0) {
      html += `
        <div style="padding:20px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:6px;text-align:center;color:var(--muted);font-size:0.9rem">
          ${escapeHtml(I18n.t('stats.archive_no_breakdown_notice', null, 'Detailed question breakdown was not stored for this archived attempt. New attempts store complete question contents, student answers and answer keys.'))}
        </div>
      `;
    } else {
      questions.forEach((q, qIdx) => {
        const qNum = q.number || q.id || (qIdx + 1);
        const qText = escapeHtml(q.question || q.text || `${I18n.t('stats.question_label', null, 'Question')} #${qNum}`);
        const qPtsNum = (q.points !== undefined && q.points !== null) ? Number(q.points) : 0;
        const qMaxNum = resolveQuestionMaxPoints(q, attemptData, item, defaultQuestionMax);
        const qPts = (q.points !== undefined && q.points !== null) ? qPtsNum.toFixed(1) : '-';
        const qMax = (q.points !== undefined || qMaxNum > 0) ? qMaxNum.toFixed(1) : '-';
        const isOk = q.status === 'correct' || q.isCorrect === true || (q.points !== undefined && q.points !== null && qMaxNum > 0 && qPtsNum >= qMaxNum - 0.001);
        const isPartial = !isOk && qPtsNum > 0;
        const isOpen = q.type === 'open' || q.typ === 'open' || Boolean(q.modelAnswer && (!q.options || q.options.length === 0));
        const isMultiChoice = !isOpen && (q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correctIndex) && q.correctIndex.length > 1) || (Array.isArray(q.correctIndexes) && q.correctIndexes.length > 1));
        const isSingleChoice = !isOpen && !isMultiChoice;

        const isGraded = Boolean(q.checked || q.isGraded || q.status === 'graded' || q.status === 'checked');

        let boxClass = '';
        if (isOpen) {
          boxClass = isGraded ? 'exam-q-open exam-q-checked' : 'exam-q-open exam-q-unchecked';
        } else {
          boxClass = isOk ? 'exam-q-correct' : (isPartial ? 'exam-q-partial' : 'exam-q-wrong');
        }

        let typeBadgeHtml = '';
        if (isSingleChoice) {
          typeBadgeHtml = `<span class="q-badge q-badge-single" title="${escapeHtml(I18n.t('stats.badge_single_title', null, 'Single choice question'))}">${escapeHtml(I18n.t('stats.badge_type_single', null, 'Single'))}</span>`;
        } else if (isMultiChoice) {
          typeBadgeHtml = `<span class="q-badge q-badge-multi" title="${escapeHtml(I18n.t('stats.badge_multi_title', null, 'Multiple choice question'))}">${escapeHtml(I18n.t('stats.badge_type_multi', null, 'Multi'))}</span>`;
        } else if (isOpen) {
          typeBadgeHtml = `<span class="q-badge q-badge-open" title="${escapeHtml(I18n.t('stats.badge_open_title', null, 'Open question'))}">${escapeHtml(I18n.t('stats.badge_type_open', null, 'Open'))}</span>`;
        }

        let ptsHtml = '';
        if (isOpen) {
          if (isGraded) {
            ptsHtml = `<span class="q-badge q-badge-checked" style="margin-right:6px">✓ ${escapeHtml(I18n.t('stats.open_checked_badge', null, 'MANUALLY CHECKED'))}</span> <span class="exam-q-pts">${qPts} / ${qMax} ${PTS_UNIT}</span>`;
          } else {
            ptsHtml = `<span class="q-badge q-badge-unchecked" style="margin-right:6px">⚠️ ${escapeHtml(I18n.t('stats.open_unchecked_badge', null, 'NOT CHECKED (requires manual review)'))}</span> <span class="exam-q-pts" style="color:#b91c1c;font-weight:700">0.0 / ${qMax} ${PTS_UNIT}</span>`;
          }
        } else {
          const resLabel = isOk
            ? `<span style="color:#15803d;font-weight:700">✓ ${escapeHtml(I18n.t('stats.ans_correct', null, 'Correct answer'))}</span>`
            : (isPartial
                ? `<span style="color:#b45309;font-weight:700">~ ${escapeHtml(I18n.t('stats.ans_partial', null, 'Partially correct'))}</span>`
                : `<span style="color:#b91c1c;font-weight:700">✗ ${escapeHtml(I18n.t('stats.ans_wrong', null, 'Incorrect answer'))}</span>`);
          ptsHtml = `<span class="exam-q-pts">${qPts} / ${qMax} ${PTS_UNIT} &bull; ${resLabel}</span>`;
        }

        const addBadgeHtml = isAdditionalQuestion(q, qIdx)
          ? `<span class="badge" style="background:#ede9fe;color:#5b21b6;border:1px solid #c4b5fd;font-size:0.7rem;padding:1px 5px" title="${escapeHtml(I18n.t('stats.badge_additional_title', null, 'Additional question from a supplementary session'))}">${escapeHtml(I18n.t('stats.add_q_additional_tag', null, 'Additional'))}</span>`
          : '';

        html += `
          <div class="exam-q-box ${boxClass}">
            <div class="exam-q-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px">
              <div style="display:flex;align-items:center;gap:6px">
                <span class="exam-q-num" style="font-weight:800">${escapeHtml(I18n.t('stats.question_label', null, 'Question'))} ${qNum}</span>
                ${typeBadgeHtml}
                ${addBadgeHtml}
              </div>
              <div>${ptsHtml}</div>
            </div>
            <div class="exam-q-text">${qText}</div>
        `;

        if (isOpen) {
          const studentAns = q.studentAnswerText || (Array.isArray(q.studentAnswersText) ? q.studentAnswersText.join('\n') : (q.selectedAnswer || ''));
          const modelAns = q.modelAnswer || (Array.isArray(q.correctAnswersText) ? q.correctAnswersText.join('\n') : (q.correctAnswer || ''));

          html += `
            <div class="exam-q-open-box" style="margin-top:10px;padding:12px;background:#f8fafc;border:1px solid var(--line);">
              <div style="font-weight:700;font-size:0.88rem;color:var(--text);margin-bottom:6px">
                ${escapeHtml(I18n.t('stats.student_answer_header', null, 'Student answer (open question):'))}
              </div>
              <div style="white-space:pre-wrap;font-size:0.92rem;line-height:1.5;padding:10px 12px;background:#ffffff;border:1px solid var(--line);margin-bottom:12px;color:${studentAns ? 'var(--text)' : 'var(--muted)'}">
                ${escapeHtml(studentAns || I18n.t('stats.no_student_answer', null, 'No student answer.'))}
              </div>
              <div style="font-weight:700;font-size:0.88rem;color:var(--success);margin-bottom:6px">
                ${escapeHtml(I18n.t('stats.model_answer_header', null, 'Model answer / evaluation criteria:'))}
              </div>
              <div style="white-space:pre-wrap;font-size:0.92rem;line-height:1.5;padding:10px 12px;background:#f0fdf4;border:1px solid #bbf7d0;color:var(--text)">
                ${escapeHtml(modelAns || I18n.t('stats.no_model_answer', null, 'No model answer defined.'))}
              </div>
            </div>
          `;

          if (!isMulti) {
            html += `
              <div class="open-grading-panel no-print" style="margin-top:10px;padding:10px 12px;background:${isGraded ? '#f0fdf4' : '#fff1f2'};border:1px solid ${isGraded ? '#86efac' : '#fca5a5'};border-radius:0 !important;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                  <strong style="font-size:0.85rem;color:${isGraded ? '#15803d' : '#b91c1c'}">
                    ${isGraded ? '✓ ' + escapeHtml(I18n.t('stats.open_checked_short', null, 'Manual evaluation:')) : '⚠️ ' + escapeHtml(I18n.t('stats.manual_grading_title', null, 'Manual question grading:'))}
                  </strong>
                  <input type="number" class="input-open-points" data-q-idx="${qIdx}" min="0" max="${qMax}" step="0.5" value="${q.points !== undefined && q.points !== null ? q.points : 0}" style="width:70px;padding:3px 6px;text-align:center;font-weight:700;border:1px solid #cbd5e1;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.input_pts_title', null, 'Enter points value'))}">
                  <span style="font-size:0.82rem;color:var(--muted)">/ ${qMax} ${PTS_UNIT}</span>
                  <div style="display:inline-flex;gap:4px">
                    <button type="button" class="btn btn-sm btn-ghost btn-set-open-pts" data-q-idx="${qIdx}" data-pts="0" style="padding:2px 6px;font-size:0.75rem;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important">0 ${PTS_UNIT}</button>
                    <button type="button" class="btn btn-sm btn-ghost btn-set-open-pts" data-q-idx="${qIdx}" data-pts="${(parseFloat(qMax) / 2).toFixed(1)}" style="padding:2px 6px;font-size:0.75rem;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important">50%</button>
                    <button type="button" class="btn btn-sm btn-ghost btn-set-open-pts" data-q-idx="${qIdx}" data-pts="${qMax}" style="padding:2px 6px;font-size:0.75rem;border:1px solid #cbd5e1;background:#ffffff;border-radius:0 !important">100%</button>
                  </div>
                </div>
                <button type="button" class="btn btn-sm btn-primary btn-save-open-grade" data-q-idx="${qIdx}" data-max-pts="${qMax}" style="padding:4px 12px;font-size:0.8rem;font-weight:700;border-radius:0 !important;background:#2563eb;color:#ffffff;cursor:pointer">💾 ${escapeHtml(I18n.t('stats.save_grade_btn', null, 'Submit grade'))}</button>
              </div>
            `;
          }
        } else if (Array.isArray(q.options) && q.options.length > 0) {
          html += `<div class="exam-q-options">`;
          const letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
          q.options.forEach((opt, oIdx) => {
            const letter = letters[oIdx] || String(oIdx + 1);
            const optText = typeof opt === 'object' ? (opt.text || opt.label || JSON.stringify(opt)) : String(opt);

            let wasSelected = false;
            if (Array.isArray(q.selectedIndex)) {
              wasSelected = q.selectedIndex.includes(oIdx);
            } else if (Array.isArray(q.selectedIndexes)) {
              wasSelected = q.selectedIndexes.includes(oIdx);
            } else if (q.selectedIndex !== undefined && q.selectedIndex !== null && q.selectedIndex !== -1) {
              wasSelected = (q.selectedIndex === oIdx);
            } else if (Array.isArray(q.studentAnswersText) && q.studentAnswersText.length > 0) {
              wasSelected = q.studentAnswersText.some(t => t.includes(optText));
            } else if (Array.isArray(q.userAnswers)) {
              wasSelected = q.userAnswers.includes(oIdx) || q.userAnswers.includes(optText);
            } else if (q.userAnswer !== undefined) {
              wasSelected = (q.userAnswer === oIdx || q.userAnswer === optText);
            }

            let isCorrectOpt = false;
            if (Array.isArray(q.correctIndex)) {
              isCorrectOpt = q.correctIndex.includes(oIdx);
            } else if (Array.isArray(q.correctIndexes)) {
              isCorrectOpt = q.correctIndexes.includes(oIdx);
            } else if (q.correctIndex !== undefined && q.correctIndex !== null && q.correctIndex !== -1) {
              isCorrectOpt = (q.correctIndex === oIdx);
            } else if (Array.isArray(q.correctAnswersText) && q.correctAnswersText.length > 0) {
              isCorrectOpt = q.correctAnswersText.some(t => t.includes(optText));
            } else if (Array.isArray(q.correctAnswers)) {
              isCorrectOpt = q.correctAnswers.includes(oIdx) || q.correctAnswers.includes(optText);
            } else if (q.correctAnswer !== undefined) {
              isCorrectOpt = (q.correctAnswer === oIdx || q.correctAnswer === optText);
            } else if (typeof opt === 'object' && opt.isCorrect) {
              isCorrectOpt = true;
            }

            let optClass = 'exam-q-opt';
            let badgeHtml = '';
            if (wasSelected && isCorrectOpt) {
              optClass += ' opt-selected opt-correct';
              badgeHtml = `<span class="badge badge-pass" style="margin-left:auto;font-size:0.75rem">✓ ${escapeHtml(I18n.t('stats.paper_student_choice_ok', null, 'Student selection (correct)'))}</span>`;
            } else if (wasSelected && !isCorrectOpt) {
              optClass += ' opt-selected opt-wrong';
              badgeHtml = `<span class="badge badge-fail" style="margin-left:auto;font-size:0.75rem">✗ ${escapeHtml(I18n.t('stats.paper_student_choice_wrong', null, 'Student selection (incorrect)'))}</span>`;
            } else if (!wasSelected && isCorrectOpt) {
              optClass += ' opt-correct';
              badgeHtml = `<span class="badge badge-pass" style="margin-left:auto;font-size:0.75rem;background:#dcfce7;color:#15803d">${escapeHtml(I18n.t('stats.correct_answer', null, 'Correct answer'))}</span>`;
            }

            html += `
              <div class="${optClass}">
                <strong style="min-width:24px;font-family:var(--mono)">${letter}.</strong>
                <span style="flex:1">${escapeHtml(optText)}</span>
                ${badgeHtml}
              </div>
            `;
          });
          html += `</div>`;
        }

        html += `</div>`;
      });
    }

    html += `
        <div class="exam-signature-box" style="margin-top:30px;padding-top:16px;border-top:1px dashed #cbd5e1;display:flex;justify-content:space-between;font-size:0.8rem;color:var(--muted)">
          <div>${escapeHtml(I18n.t('common.quizz_brand', null, 'NETStudio Sp. z o.o.'))}</div>
          <div>${escapeHtml(I18n.t('stats.paper_examiner_sig', null, 'Examiner / Evaluator signature: .......................................................'))}</div>
        </div>
      </div>
    `;

    return html;
  }

  function renderExamPaper(attemptData, item) {
    $('#modalPaperContainer').innerHTML = generateExamPaperHtml(attemptData, item, false, 1, 1);
    attachOpenGradingHandlers(attemptData, item);
  }

  async function executeSaveOpenGrade(attemptData, item, qIdx, points, maxPts, feedback = '') {
    const attemptFile = item?.attemptFile || attemptData?.attemptFile || '';
    const recId = item?.id || attemptData?.recordId || 0;
    const quizSlug = item?.quiz || attemptData?.quiz || state.selectedQuiz || '';

    const endpoints = [
      'save_config.php',
      '../save_summary.php',
      'save_summary.php'
    ];

    const payload = {
      action: 'grade_open_question',
      file: attemptFile,
      recordId: recId,
      quiz: quizSlug,
      questionIndex: qIdx,
      points: points,
      maxPoints: maxPts,
      feedback: feedback
    };

    let lastError = I18n.t('common.server_error', null, 'Unknown server error.');
    for (const ep of endpoints) {
      try {
        const resp = await fetch(ep, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        if (!resp.ok) continue;
        const res = await resp.json();
        if (res && res.ok) {
          if (attemptData && Array.isArray(attemptData.questions) && attemptData.questions[qIdx]) {
            attemptData.questions[qIdx].points = points;
            attemptData.questions[qIdx].checked = true;
            attemptData.questions[qIdx].isGraded = true;
            attemptData.questions[qIdx].status = (points >= maxPts ? 'correct' : (points > 0 ? 'partial' : 'wrong'));
            if (feedback) attemptData.questions[qIdx].feedback = feedback;
            if (res.attempt && res.attempt.test) {
              attemptData.test = res.attempt.test;
            }
            if (res.attempt && res.attempt.modules && typeof res.attempt.modules === 'object') {
              attemptData.modules = res.attempt.modules;
              if (item) item.modules = res.attempt.modules;
            }
          }

          if (item) {
            item.points = res.totalPoints;
            item.maxPoints = res.maxTotalPoints;
            item.percentage = res.percentage;
            item.grade = res.grade;
            item.passed = res.passed;
            if ((!Array.isArray(item.questions) || !item.questions.length) && attemptData && Array.isArray(attemptData.questions)) {
              item.questions = attemptData.questions;
            }
            if (Array.isArray(item.questions) && item.questions[qIdx]) {
              item.questions[qIdx].points = points;
              item.questions[qIdx].checked = true;
              item.questions[qIdx].isGraded = true;
              item.questions[qIdx].status = (points >= maxPts ? 'correct' : (points > 0 ? 'partial' : 'wrong'));
            }
            item.hasUncheckedOpen = getRecordOpenQuestionsStatus(item).ungradedOpen > 0;
          }
          return res;
        } else if (res && res.error) {
          lastError = res.error;
        }
      } catch (err) {
        lastError = err.message || String(err);
      }
    }
    return { ok: false, error: lastError };
  }

  function attachOpenGradingHandlers(attemptData, item) {
    const container = $('#modalPaperContainer');
    if (!container) return;

    $$('.btn-set-open-pts', container).forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const qIdx = btn.dataset.qIdx;
        const pts = btn.dataset.pts;
        const input = container.querySelector(`.input-open-points[data-q-idx="${qIdx}"]`);
        if (input) input.value = pts;
      });
    });

    $$('.btn-save-open-grade', container).forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        const qIdx = parseInt(btn.dataset.qIdx, 10);
        const maxPts = parseFloat(btn.dataset.maxPts || 1);
        const input = container.querySelector(`.input-open-points[data-q-idx="${qIdx}"]`);
        if (!input) return;

        const points = parseFloat(input.value);
        if (isNaN(points) || points < 0 || points > maxPts) {
          alert(I18n.t('stats.prompt_valid_pts', {max: maxPts}, `Enter a valid points value between 0 and ${maxPts}.`));
          return;
        }

        const oldBtnText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '⏳ ' + escapeHtml(I18n.t('common.saving', null, 'Saving...'));

        const res = await executeSaveOpenGrade(attemptData, item, qIdx, points, maxPts);
        if (res && res.ok) {
          renderExamPaper(attemptData, item);
          applyFiltersAndRender();
        } else {
          alert(I18n.t('stats.grade_save_error', null, 'Error saving grade:') + ' ' + (res?.error || I18n.t('common.error', null, 'Error')));
          btn.disabled = false;
          btn.innerHTML = oldBtnText;
        }
      });
    });
  }

  // POKAZYWANIE PRACY STUDENTA W MODALU
  async function openStudentAttempt(item) {
    state.activeAttemptRecord = item;
    state.activeAttemptData = null;
    state.separatePrintQueue = [];
    state.separatePrintIndex = 0;

    if ($('#modalSeparateBar')) $('#modalSeparateBar').style.display = 'none';

    $('#modalTitle').textContent = I18n.t('stats.exam_sheet_header', {student: item.student, id: item.studentId || '-'}, `Exam sheet: ${item.student} (ID: ${item.studentId || '-'})`);
    $('#modalPaperContainer').innerHTML = `<div style="text-align:center;padding:32px;color:var(--muted)">${escapeHtml(I18n.t('stats.loading_student_papers_wait', {count: 1}, 'Loading detailed student attempt data...'))}</div>`;
    $('#modalPaperContainer').style.display = 'block';
    $('#modalRawContent').style.display = 'none';
    if ($('#btnToggleModalView')) $('#btnToggleModalView').textContent = I18n.t('stats.show_raw_json', null, 'Show raw text / JSON');

    openModal();

    const attemptData = await fetchAttemptData(item);
    state.activeAttemptData = attemptData;
    renderExamPaper(attemptData, item);

    // Sprawdź czy są pytania otwarte i przełącz widoczność przycisku przejścia do dedykowanego okna oceny
    const questions = (attemptData && Array.isArray(attemptData.questions)) ? attemptData.questions : (Array.isArray(item.questions) ? item.questions : []);
    const hasOpen = questions.some(q => q.type === 'open' || q.typ === 'open' || Boolean(q.modelAnswer && (!q.options || q.options.length === 0)));
    const btnSwitch = $('#btnModalSwitchToGrading');
    if (btnSwitch) {
      btnSwitch.style.display = hasOpen ? 'inline-block' : 'none';
      btnSwitch.onclick = () => {
        closeModal();
        openStudentGrading(item);
      };
    }

    // Wypełnij widok surowy
    const rawText = item.rawText || (attemptData ? JSON.stringify(attemptData, null, 2) : JSON.stringify(item, null, 2));
    state.activeModalText = rawText;
    $('#modalRawContent').textContent = rawText;
    $('#modalFooterMeta').textContent = `${escapeHtml(I18n.t('stats.attempt_id_label', null, 'Attempt ID:'))} #${item.id} | IP: ${item.ip} | Data: ${item.finishedAt || item.receivedAt || '-'}`;
  }

  // ============================================================================
  // DEDYKOWANE OKNO OCENY PYTAŃ OTWARTYCH
  // ============================================================================
  async function openStudentGrading(item) {
    if (!item) return;
    state.activeGradingItem = item;
    state.activeGradingAttemptData = null;

    const modalTitle = $('#gradingModalTitle');
    const modalMeta = $('#gradingModalStudentMeta');
    const modalBody = $('#gradingModalBody');
    const modalFooter = $('#gradingModalFooterSummary');

    if (modalTitle) {
      modalTitle.textContent = `${I18n.t('stats.grading_modal_title', null, 'Open Questions Grading')}: ${item.student} ${I18n.t('stats.album_short', {id: item.studentId || '-'}, `(album: ${item.studentId || '-'})`)}`;
    }

    if (modalMeta) {
      modalMeta.innerHTML = `
        <span style="display:inline-block;margin-right:12px">${escapeHtml(I18n.t('stats.col_student', null, 'Student'))}: <strong>${escapeHtml(item.student)}</strong></span>
        <span style="display:inline-block;margin-right:12px">${escapeHtml(I18n.t('stats.col_student_id', null, 'Student ID'))}: <strong style="font-family:var(--mono)">${escapeHtml(item.studentId || '-')}</strong></span>
        <span style="display:inline-block;margin-right:12px">${escapeHtml(I18n.t('stats.th_group', null, 'Group'))}: <strong>${escapeHtml(item.group || '-')}</strong></span>
        <span style="display:inline-block">${escapeHtml(I18n.t('stats.th_quiz', null, 'Quiz'))}: <strong>${escapeHtml(item.quizName || item.quiz || state.selectedQuiz || '-')}</strong></span>
      `;
    }

    if (modalBody) {
      modalBody.innerHTML = `<div style="text-align:center;padding:40px;color:var(--muted)">${escapeHtml(I18n.t('stats.loading_results', null, 'Loading open questions for evaluation...'))}</div>`;
    }

    if (modalFooter) {
      modalFooter.innerHTML = '';
    }

    openGradingModal();

    const attemptData = await fetchAttemptData(item);
    state.activeGradingAttemptData = attemptData;
    renderGradingModalContent(attemptData, item);
  }

  function renderGradingModalContent(attemptData, item) {
    const container = $('#gradingModalBody');
    if (!container) return;

    const questions = (attemptData && Array.isArray(attemptData.questions)) ? attemptData.questions : (Array.isArray(item.questions) ? item.questions : []);

    // Filtrowanie wyłącznie pytań otwartych
    const openQuestions = [];
    questions.forEach((q, idx) => {
      const isOpen = (q.type === 'open' || q.typ === 'open' || Boolean(q.modelAnswer && (!q.options || q.options.length === 0)));
      if (isOpen) {
        openQuestions.push({
          ...q,
          originalIndex: idx
        });
      }
    });

    if (openQuestions.length === 0) {
      container.innerHTML = `
        <div style="text-align:center;padding:48px 24px;color:var(--muted)">
          <div style="font-size:2.5rem;margin-bottom:12px">ℹ️</div>
          <div style="font-size:1.05rem;font-weight:700;color:var(--text)">${escapeHtml(I18n.t('stats.no_open_questions_in_attempt', null, 'There are no open questions to grade in this attempt.'))}</div>
          <div style="font-size:0.85rem;margin-top:6px;color:var(--muted)">${escapeHtml(I18n.t('stats.only_closed_notice', null, 'This test contains only closed-ended questions graded automatically by the system.'))}</div>
        </div>
      `;
      updateGradingFooter(attemptData, item, 0, 0);
      return;
    }

    const defaultQuestionMax = resolveAttemptDefaultQuestionMax(attemptData, item);
    let gradedCount = 0;
    let html = '';
    openQuestions.forEach((q) => {
      const qIdx = q.originalIndex;
      const qNum = q.number || (qIdx + 1);
      const qMax = resolveQuestionMaxPoints(q, attemptData, item, defaultQuestionMax).toFixed(1);
      const qPts = (q.points !== undefined && q.points !== null) ? Number(q.points).toFixed(1) : '0.0';
      const isGraded = Boolean(q.checked || q.isGraded || q.status === 'graded' || q.status === 'checked');
      if (isGraded) gradedCount++;

      const studentAns = q.studentAnswerText || (Array.isArray(q.studentAnswersText) ? q.studentAnswersText.join('\n') : (q.selectedAnswer || ''));
      const modelAns = q.modelAnswer || (Array.isArray(q.correctAnswersText) ? q.correctAnswersText.join('\n') : (q.correctAnswer || ''));

      const statusBadge = isGraded
        ? `<span class="badge" style="background:#dcfce7;color:#15803d;border:1px solid #86efac;font-size:0.8rem;padding:3px 10px;font-weight:700;border-radius:0 !important">✓ ${escapeHtml(I18n.t('stats.open_checked_badge', null, 'GRADED'))} (${qPts} / ${qMax} ${PTS_UNIT})</span>`
        : `<span class="badge" style="background:#fee2e2;color:#991b1b;border:1px solid #ef4444;font-size:0.8rem;padding:3px 10px;font-weight:700;border-radius:0 !important">⚠️ ${escapeHtml(I18n.t('stats.open_unchecked_badge', null, 'Awaiting review'))}</span>`;

      html += `
        <div class="open-q-card" data-q-idx="${qIdx}" style="background:#ffffff;border:1px solid ${isGraded ? '#86efac' : '#cbd5e1'};border-left:5px solid ${isGraded ? '#15803d' : '#ef4444'};margin-bottom:20px;padding:16px 18px;border-radius:0 !important;box-shadow:0 1px 3px rgba(0,0,0,0.05)">
          <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;border-bottom:1px solid #f1f5f9;padding-bottom:8px">
            <div style="display:flex;align-items:center;gap:8px">
              <span style="font-weight:800;font-size:1.05rem;color:var(--brand)">${escapeHtml(I18n.t('stats.question_label', null, 'Question'))} #${qNum}</span>
              ${q.module ? `<span class="badge" style="background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;font-size:0.75rem;padding:2px 8px;border-radius:0 !important">${escapeHtml(q.module)}</span>` : ''}
              ${q.level ? `<span class="badge" style="background:#f1f5f9;color:var(--muted);border:1px solid #e2e8f0;font-size:0.75rem;padding:2px 6px;border-radius:0 !important">${escapeHtml(I18n.t('stats.level_short', null, 'Lvl'))}: ${escapeHtml(q.level)}</span>` : ''}
            </div>
            <div>${statusBadge}</div>
          </div>

          <!-- Treść pytania -->
          <div style="font-size:0.98rem;font-weight:600;color:var(--text);margin-bottom:14px;line-height:1.45">
            ${escapeHtml(q.question || q.text || '')}
          </div>

          <!-- Odpowiedź studenta -->
          <div style="margin-bottom:14px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:0 !important">
            <div style="font-size:0.75rem;font-weight:800;color:var(--brand);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px">
              ${escapeHtml(I18n.t('stats.student_answer_header', null, 'Student answer (open question):'))}
            </div>
            <div style="white-space:pre-wrap;font-size:0.95rem;line-height:1.55;color:${studentAns ? 'var(--text)' : 'var(--muted)'};background:#ffffff;border:1px solid #cbd5e1;padding:12px 14px;min-height:55px;user-select:text">
              ${escapeHtml(studentAns || I18n.t('stats.no_student_answer', null, 'No student answer.'))}
            </div>
          </div>

          <!-- Wzorcowa odpowiedź prowadzącego -->
          <div style="margin-bottom:16px;padding:12px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:0 !important">
            <div style="font-size:0.75rem;font-weight:800;color:#15803d;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px">
              ${escapeHtml(I18n.t('stats.model_answer_header', null, 'Model answer / evaluation criteria:'))}
            </div>
            <div style="white-space:pre-wrap;font-size:0.92rem;line-height:1.55;color:#14532d;background:#ffffff;border:1px solid #bbf7d0;padding:12px 14px;user-select:text">
              ${escapeHtml(modelAns || I18n.t('stats.open_answer_unspecified', null, 'No model answer specified in question database.'))}
            </div>
          </div>

          <!-- Panel oceny i punktacji -->
          <div style="background:#f8fafc;border:1px solid #cbd5e1;padding:12px 14px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;border-radius:0 !important">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
              <label style="font-size:0.85rem;font-weight:800;color:var(--text);text-transform:uppercase">${escapeHtml(I18n.t('stats.points_label', null, 'Points:'))}</label>
              <input type="number" class="grading-modal-input-pts" data-q-idx="${qIdx}" min="0" max="${qMax}" step="0.5" value="${q.points !== undefined && q.points !== null ? q.points : 0}" style="width:75px;padding:5px 8px;font-size:1.05rem;font-weight:800;font-family:var(--mono);text-align:center;border:1px solid #94a3b8;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.enter_pts_title', {max: qMax}, `Enter points from 0 to ${qMax}`))}">
              <span style="font-size:0.85rem;font-weight:700;color:var(--muted)">/ ${qMax} ${PTS_UNIT}</span>

              <div style="display:inline-flex;gap:4px">
                <button type="button" class="btn btn-sm btn-ghost btn-modal-preset-pts" data-q-idx="${qIdx}" data-pts="0" style="padding:4px 8px;font-size:0.75rem;background:#ffffff;border:1px solid #cbd5e1;border-radius:0 !important">0 ${PTS_UNIT}</button>
                <button type="button" class="btn btn-sm btn-ghost btn-modal-preset-pts" data-q-idx="${qIdx}" data-pts="${(parseFloat(qMax)/2).toFixed(1)}" style="padding:4px 8px;font-size:0.75rem;background:#ffffff;border:1px solid #cbd5e1;border-radius:0 !important">50%</button>
                <button type="button" class="btn btn-sm btn-ghost btn-modal-preset-pts" data-q-idx="${qIdx}" data-pts="${qMax}" style="padding:4px 8px;font-size:0.75rem;background:#ffffff;border:1px solid #cbd5e1;border-radius:0 !important">100%</button>
              </div>
            </div>

            <div style="display:flex;align-items:center;gap:8px">
              <button type="button" class="btn btn-sm btn-primary btn-save-modal-open-grade" data-q-idx="${qIdx}" data-max-pts="${qMax}" style="padding:6px 18px;font-size:0.85rem;font-weight:700;background:#2563eb;color:#ffffff;border:1px solid #1d4ed8;border-radius:0 !important;cursor:pointer">💾 ${escapeHtml(I18n.t('stats.save_grade_btn', null, 'Submit grade'))}</button>
            </div>
          </div>
        </div>
      `;
    });

    container.innerHTML = html;
    updateGradingFooter(attemptData, item, openQuestions.length, gradedCount);
    attachGradingModalHandlers(attemptData, item);
  }

  function updateGradingFooter(attemptData, item, totalOpen, gradedOpen) {
    const footer = $('#gradingModalFooterSummary');
    if (!footer) return;

    const testObj = attemptData?.test || item;
    const pts = testObj.points !== undefined ? Number(testObj.points).toFixed(1) : '-';
    const maxPts = testObj.maxPoints !== undefined ? Number(testObj.maxPoints).toFixed(1) : '-';
    const pct = testObj.percentage !== undefined ? Number(testObj.percentage).toFixed(1) + '%' : '-';
    const grade = testObj.grade || '-';
    const passed = testObj.passed;

    const passBadge = passed
      ? `<span class="badge badge-pass" style="font-size:0.8rem;padding:2px 7px;border-radius:0 !important">${escapeHtml(I18n.t('stats.passed_badge', null, 'PASSED'))}</span>`
      : `<span class="badge badge-fail" style="font-size:0.8rem;padding:2px 7px;border-radius:0 !important">${escapeHtml(I18n.t('stats.failed_badge', null, 'FAILED'))}</span>`;

    const gradeBadge = `<span class="badge badge-grade badge-grade-${String(grade).replace('.', '')}" style="font-size:0.95rem;padding:2px 8px;border-radius:0 !important">${grade}</span>`;

    footer.innerHTML = `
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <span>${I18n.t('stats.open_questions_graded_summary', {graded: `<strong>${gradedOpen}`, total: `${totalOpen}</strong>`}, `Open questions: <strong>${gradedOpen} of ${totalOpen}</strong> graded`)}</span>
        <span style="color:#94a3b8">|</span>
        <span>${escapeHtml(I18n.t('stats.total_test_result', null, 'Total test result:'))} <strong>${pts} / ${maxPts} ${PTS_UNIT}</strong> (${pct})</span>
        ${gradeBadge}
        ${passBadge}
      </div>
    `;
  }

  function attachGradingModalHandlers(attemptData, item) {
    const container = $('#gradingModalBody');
    if (!container) return;

    // Szybkie ustawianie punktów
    $$('.btn-modal-preset-pts', container).forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const qIdx = btn.dataset.qIdx;
        const pts = btn.dataset.pts;
        const input = container.querySelector(`.grading-modal-input-pts[data-q-idx="${qIdx}"]`);
        if (input) input.value = pts;
      });
    });

    // Zapisywanie pojedynczej oceny pytania
    $$('.btn-save-modal-open-grade', container).forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.preventDefault();
        const qIdx = parseInt(btn.dataset.qIdx, 10);
        const maxPts = parseFloat(btn.dataset.maxPts || 1);
        const input = container.querySelector(`.grading-modal-input-pts[data-q-idx="${qIdx}"]`);
        if (!input) return;

        const points = parseFloat(input.value);
        if (isNaN(points) || points < 0 || points > maxPts) {
          alert(I18n.t('stats.prompt_valid_pts', {max: maxPts}, `Enter a valid points value between 0 and ${maxPts}.`));
          return;
        }

        const oldBtnText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '⏳ ' + escapeHtml(I18n.t('common.saving', null, 'Saving...'));

        const res = await executeSaveOpenGrade(attemptData, item, qIdx, points, maxPts);
        if (res && res.ok) {
          btn.innerHTML = '✓ ' + escapeHtml(I18n.t('common.saved', null, 'Saved'));
          btn.style.background = '#15803d';
          btn.style.borderColor = '#166534';
          setTimeout(() => {
            btn.disabled = false;
            btn.innerHTML = oldBtnText;
            btn.style.background = '#2563eb';
            btn.style.borderColor = '#1d4ed8';
          }, 1500);

          renderGradingModalContent(attemptData, item);
          applyFiltersAndRender();
        } else {
          alert(I18n.t('stats.grade_save_error', null, 'Error saving grade:') + ' ' + (res?.error || I18n.t('common.error', null, 'Error')));
          btn.disabled = false;
          btn.innerHTML = oldBtnText;
        }
      });
    });
  }

  async function saveAllGradingModalAnswers() {
    const btnSaveAll = $('#btnGradingSaveAll');
    const container = $('#gradingModalBody');
    if (!container) return;
    const inputs = container.querySelectorAll('.grading-modal-input-pts');
    if (inputs.length === 0) return;

    const oldText = btnSaveAll ? btnSaveAll.innerHTML : '';
    if (btnSaveAll) {
      btnSaveAll.disabled = true;
      btnSaveAll.innerHTML = '⏳ ' + escapeHtml(I18n.t('common.saving', null, 'Saving...'));
    }

    let successCount = 0;
    for (const input of inputs) {
      const qIdx = parseInt(input.dataset.qIdx, 10);
      const saveBtn = container.querySelector(`.btn-save-modal-open-grade[data-q-idx="${qIdx}"]`);
      const maxPts = parseFloat(saveBtn?.dataset.maxPts || 1);
      const points = parseFloat(input.value) || 0;

      const res = await executeSaveOpenGrade(state.activeGradingAttemptData, state.activeGradingItem, qIdx, points, maxPts);
      if (res && res.ok) successCount++;
    }

    if (btnSaveAll) {
      btnSaveAll.disabled = false;
      btnSaveAll.innerHTML = oldText;
    }

    renderGradingModalContent(state.activeGradingAttemptData, state.activeGradingItem);
    applyFiltersAndRender();

    alert(I18n.t('stats.all_grades_saved_success', null, 'All open question grades have been saved successfully.'));
  }

  // ZAPIS OCEN PYTAŃ OTWARTYCH I ZAMKNIĘCIE OKNA
  async function submitGradingAndClose() {
    const btn = $('#btnGradingSubmitClose');
    const container = $('#gradingModalBody');
    const oldText = btn ? btn.innerHTML : '';

    if (container && btn) {
      const inputs = container.querySelectorAll('.grading-modal-input-pts');
      if (inputs.length > 0) {
        btn.disabled = true;
        btn.innerHTML = '⏳ ' + escapeHtml(I18n.t('common.saving', null, 'Saving...'));
        for (const input of inputs) {
          const qIdx = parseInt(input.dataset.qIdx, 10);
          const saveBtn = container.querySelector(`.btn-save-modal-open-grade[data-q-idx="${qIdx}"]`);
          const maxPts = parseFloat(saveBtn?.dataset.maxPts || 1);
          const points = parseFloat(input.value) || 0;
          await executeSaveOpenGrade(state.activeGradingAttemptData, state.activeGradingItem, qIdx, points, maxPts);
        }
        btn.disabled = false;
        btn.innerHTML = oldText;
        applyFiltersAndRender();
      }
    }

    closeGradingModal();
  }

  // AKTUALIZACJA ETYKIETY PRZYCISKU DRUKOWANIA W ZALEŻNOŚCI OD WYBRANEGO TRYBU PDF
  function updatePrintButtonTooltip() {
    const sel = $('#printPdfModeSelect');
    const mode = sel ? sel.value : 'combined';
    const btn = $('#btnPrintSelected');
    if (btn) {
      if (mode === 'combined') {
        btn.innerHTML = escapeHtml(I18n.t('stats.btn_print_combined', null, '🖨️ Print selected (1 PDF file)'));
        btn.title = I18n.t('stats.print_mode_combined_title', null, 'Print all selected papers in one multipage PDF document (continuous with page breaks)');
      } else {
        btn.innerHTML = escapeHtml(I18n.t('stats.btn_print_separate', null, '⚡ Generate separate PDFs (tests/ dir)'));
        btn.title = I18n.t('stats.print_mode_separate_title', null, 'Generate separate PDF files for each student and save on server in tests/ directory');
      }
    }
  }

  // MASOWY WYDRUK ZAZNACZONYCH PRAC: W JEDNYM WSPÓLNYM PDF LUB AUTOMATYCZNE OSOBNE PDF
  async function printSelectedAttempts() {
    const selected = state.rawRecords.filter(r => state.selectedRecordIds.has(r.id));
    if (selected.length === 0) {
      alert(I18n.t('stats.select_at_least_one_attempt', null, 'Please select at least one student attempt (checkbox in the first column).'));
      return;
    }

    const mode = $('#printPdfModeSelect') ? $('#printPdfModeSelect').value : 'combined';

    if (mode === 'separate') {
      // TRYB 2: Automatyczne generowanie osobnych plików PDF na serwerze w katalogu tests/ (jeden za drugim bez potwierdzania)
      await generateAllSeparatePdfsServer(selected);
      return;
    }

    // TRYB 1: Razem w jednym pliku PDF (ciągły z podziałem stron na A4)
    state.activeAttemptRecord = null;
    state.activeAttemptData = null;

    $('#modalTitle').textContent = I18n.t('stats.loading_student_papers', {count: selected.length}, `Loading student papers (${selected.length})...`);
    $('#modalPaperContainer').innerHTML = `<div style="text-align:center;padding:32px;color:var(--muted)">${escapeHtml(I18n.t('stats.loading_student_papers_wait', {count: selected.length}, `Loading detailed paper data (${selected.length})... Please wait.`))}</div>`;
    $('#modalPaperContainer').style.display = 'block';
    $('#modalRawContent').style.display = 'none';
    if ($('#btnToggleModalView')) $('#btnToggleModalView').textContent = I18n.t('stats.show_raw_json', null, 'Show raw text / JSON');

    openModal();

    const attempts = await Promise.all(selected.map(r => fetchAttemptData(r)));
    state.separatePrintQueue = selected.map((item, idx) => ({
      item,
      attemptData: attempts[idx]
    }));

    if ($('#modalSeparateBar')) $('#modalSeparateBar').style.display = 'none';

    $('#modalTitle').textContent = I18n.t('stats.combined_print_title', {count: selected.length}, `Combined printout: ${selected.length} student papers (single PDF)`);
    const htmlParts = [];
    for (let i = 0; i < selected.length; i++) {
      const item = selected[i];
      const attemptData = attempts[i];
      if (i > 0) {
        htmlParts.push('<div class="exam-paper-page-break"></div>');
      }
      htmlParts.push(generateExamPaperHtml(attemptData, item, true, i + 1, selected.length));
    }

    const combinedHtml = htmlParts.join('\n');
    $('#modalPaperContainer').innerHTML = combinedHtml;
    state.activeModalText = JSON.stringify(attempts.filter(Boolean), null, 2);
    $('#modalRawContent').textContent = state.activeModalText;
    $('#modalFooterMeta').textContent = I18n.t('stats.combined_print_footer', {count: selected.length, date: new Date().toLocaleString()}, `Combined printout: ${selected.length} student papers in one PDF document | Generated: ${new Date().toLocaleString()}`);

    // Jeśli włączono opcję zapisu w tests/, zapisz również zbiorczy PDF na serwerze
    const chkTests = $('#chkSaveToTests');
    if (chkTests && chkTests.checked) {
      saveCombinedPdfServer(combinedHtml, selected.length);
    }

    // Podmień tytuł dokumentu pod domyślną nazwę pliku przy zapisie PDF w przeglądarce
    const oldTitle = document.title;
    const cleanQuiz = (state.selectedQuiz || 'quiz').replace(/[^a-zA-Z0-9_-]/g, '_');
    document.title = `Prace_zbiorcze_${cleanQuiz}_${selected.length}_studentow`;

    setTimeout(() => {
      window.print();
      setTimeout(() => { document.title = oldTitle; }, 1200);
    }, 450);
  }

  // AUTOMATYCZNE GENEROWANIE OSOBNYCH PLIKÓW PDF DLA KAŻDEGO STUDENTA BEZ POTWIERDZANIA
  async function generateAllSeparatePdfsServer(selected) {
    if (!selected || selected.length === 0) return;
    const total = selected.length;

    // Otwórz modal postępu
    const progModal = $('#batchPdfProgressModal');
    if (progModal) {
      progModal.hidden = false;
      progModal.style.display = 'flex';
      document.body.classList.add('modal-open');
    }

    $('#batchPdfTitle').textContent = I18n.t('stats.batch_pdf_auto_title', {total: total}, `Automated generation of separate PDF files (${total} papers)`);
    $('#batchPdfStatusText').textContent = I18n.t('stats.batch_modal_progress', {total: total}, `Preparing ${total} student papers...`);
    $('#batchPdfProgressBar').style.width = '0%';
    $('#batchPdfCounterText').textContent = `0 / ${total}`;
    $('#batchPdfPercentText').textContent = '0%';
    $('#batchPdfResultsArea').style.display = 'none';
    $('#batchPdfCombinedBox').style.display = 'none';
    $('#batchPdfCombinedLinkArea').innerHTML = '';
    $('#batchPdfFilesList').innerHTML = '';
    $('#btnDownloadCombinedPdf').style.display = 'none';
    $('#btnDownloadAllPdfZip').style.display = 'none';
    state.lastCombinedPdf = null;
    state.lastBatchGeneratedFiles = [];

    const generatedFiles = [];
    const combinedHtmlParts = [];

    for (let i = 0; i < total; i++) {
      const item = selected[i];
      const studentName = item.student || 'Student';
      const album = item.studentId || '-';
      $('#batchPdfStatusText').textContent = I18n.t('stats.batch_pdf_gen_student', {current: i + 1, total: total, student: studentName, album: album}, `Generating PDF file (${i + 1} of ${total}): ${studentName} (${album})...`);
      $('#batchPdfCounterText').textContent = `${i + 1} / ${total}`;
      const pct = Math.round(((i + 1) / total) * 90);
      $('#batchPdfPercentText').textContent = `${pct}%`;
      $('#batchPdfProgressBar').style.width = `${pct}%`;

      try {
        const attemptData = await fetchAttemptData(item);
        const html = generateExamPaperHtml(attemptData, item, false, i + 1, total);
        combinedHtmlParts.push(html);

        const formData = new FormData();
        formData.append('action', 'generate_pdf');
        formData.append('html', html);
        formData.append('student', studentName);
        formData.append('studentId', album);
        formData.append('quiz', item.quiz || state.selectedQuiz || 'quiz');

        const resp = await fetch('save_config.php', {
          method: 'POST',
          body: formData
        });

        let res = null;
        if (resp.ok) {
          res = await resp.json().catch(() => null);
        }

        if (res && res.ok) {
          generatedFiles.push(res);
          const row = document.createElement('div');
          row.style.padding = '6px 0';
          row.style.borderBottom = '1px dashed #cbd5e1';
          row.style.display = 'flex';
          row.style.justifyContent = 'space-between';
          row.style.alignItems = 'center';
          row.style.gap = '8px';
          row.innerHTML = `
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><strong>${i + 1}.</strong> ${escapeHtml(studentName)} <span style="color:var(--muted);font-family:var(--mono)">(${escapeHtml(album)})</span></span>
            <div style="display:flex;gap:6px;flex-shrink:0">
              <button type="button" class="btn btn-sm btn-ghost btn-view-pdf" data-file="${escapeHtml(res.filename)}" style="padding:2px 8px;font-size:0.75rem;color:#2563eb;font-weight:700;border:1px solid #93c5fd;background:#eff6ff;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.btn_view_pdf_title', null, 'Open preview in a new tab'))}">👁️ ${escapeHtml(I18n.t('stats.preview_btn', null, 'Preview'))}</button>
              <button type="button" class="btn btn-sm btn-ghost btn-dl-pdf" data-file="${escapeHtml(res.filename)}" style="padding:2px 8px;font-size:0.75rem;color:#15803d;font-weight:700;border:1px solid #86efac;background:#f0fdf4;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.btn_download_pdf_title', null, 'Download this PDF file'))}">⬇️ ${escapeHtml(I18n.t('stats.btn_download_short', null, 'Download'))} (${Math.round((res.size || 0) / 1024)} KB)</button>
            </div>
          `;
          $('#batchPdfFilesList').appendChild(row);
        } else {
          const errText = (res && res.error) ? res.error : I18n.t('common.server_error', null, 'Unknown server error.');
          const row = document.createElement('div');
          row.style.padding = '6px 0';
          row.style.borderBottom = '1px dashed #cbd5e1';
          row.style.color = '#b91c1c';
          row.style.fontWeight = '600';
          row.innerHTML = `<strong>${i + 1}.</strong> ${escapeHtml(studentName)} <span style="font-family:var(--mono)">(${escapeHtml(album)})</span> — ${escapeHtml(errText)}`;
          $('#batchPdfFilesList').appendChild(row);
        }
      } catch (err) {
        const errText = err.message || String(err);
        console.error('PDF generation error for student:', item, err);
        const row = document.createElement('div');
        row.style.padding = '6px 0';
        row.style.borderBottom = '1px dashed #cbd5e1';
        row.style.color = '#b91c1c';
        row.style.fontWeight = '600';
        row.innerHTML = `<strong>${i + 1}.</strong> ${escapeHtml(studentName)} <span style="font-family:var(--mono)">(${escapeHtml(album)})</span> — ${escapeHtml(errText)}`;
        $('#batchPdfFilesList').appendChild(row);
      }

      await new Promise(r => setTimeout(r, 60));
    }

    // Tworzenie zbiorczego pliku PDF na serwerze
    $('#batchPdfStatusText').textContent = I18n.t('stats.batch_pdf_creating_combined', {total: total}, `Creating combined PDF file (${total} papers together)...`);
    $('#batchPdfProgressBar').style.width = '95%';
    $('#batchPdfPercentText').textContent = '95%';

    if (combinedHtmlParts.length > 0) {
      try {
        const cleanQuiz = (state.selectedQuiz || 'quiz').replace(/[^a-zA-Z0-9_-]/g, '_');
        const combinedFilename = `prace_zbiorcze_${cleanQuiz}_${total}_studentow.pdf`;
        const combinedHtml = combinedHtmlParts.join('\n<div class="exam-paper-page-break"></div>\n');

        const combFormData = new FormData();
        combFormData.append('action', 'generate_pdf');
        combFormData.append('html', combinedHtml);
        combFormData.append('filename', combinedFilename);
        combFormData.append('quiz', cleanQuiz);
        combFormData.append('student', I18n.t('stats.batch_pdf_combined_student', {total: total}, `Combined (${total} students)`));

        const combResp = await fetch('save_config.php', {
          method: 'POST',
          body: combFormData
        });

        if (combResp.ok) {
          const combRes = await combResp.json().catch(() => null);
          if (combRes && combRes.ok) {
            state.lastCombinedPdf = combRes;
            const sizeKb = Math.round((combRes.size || 0) / 1024);
            $('#batchPdfCombinedLinkArea').innerHTML = `
              <div style="font-size:0.85rem;color:#1e3a8a;font-weight:600">
                📄 <strong>${escapeHtml(combRes.filename)}</strong> <span style="color:var(--muted);font-family:var(--mono)">(${sizeKb} KB)</span>
              </div>
              <div style="display:flex;gap:6px">
                <button type="button" class="btn btn-sm btn-ghost btn-view-pdf" data-file="${escapeHtml(combRes.filename)}" style="padding:4px 10px;font-size:0.78rem;color:#2563eb;font-weight:700;border:1px solid #93c5fd;background:#ffffff;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.open_preview_combined_title', null, 'Open preview of combined PDF'))}">👁️ ${escapeHtml(I18n.t('stats.preview_btn', null, 'Preview'))}</button>
                <button type="button" class="btn btn-sm btn-primary btn-dl-pdf" data-file="${escapeHtml(combRes.filename)}" style="padding:4px 12px;font-size:0.78rem;background:#2563eb;color:#ffffff;font-weight:700;border-radius:0 !important" title="${escapeHtml(I18n.t('stats.download_combined_pdf_title', null, 'Download combined PDF file'))}">⬇️ ${escapeHtml(I18n.t('stats.btn_download_combined_pdf', null, 'Download combined PDF'))}</button>
              </div>
            `;
            $('#batchPdfCombinedBox').style.display = 'block';
            $('#btnDownloadCombinedPdf').style.display = 'inline-block';
          } else {
            const errText = (combRes && combRes.error) ? combRes.error : I18n.t('common.server_error', null, 'Unknown server error.');
            $('#batchPdfCombinedLinkArea').innerHTML = `<div style="color:#b91c1c;font-weight:600">${escapeHtml(errText)}</div>`;
            $('#batchPdfCombinedBox').style.display = 'block';
          }
        } else {
          const errText = I18n.t('common.server_error', null, 'Unknown server error.');
          $('#batchPdfCombinedLinkArea').innerHTML = `<div style="color:#b91c1c;font-weight:600">${escapeHtml(errText)}</div>`;
          $('#batchPdfCombinedBox').style.display = 'block';
        }
      } catch (cErr) {
        console.warn('Combined PDF generation error:', cErr);
      }
    }

    $('#batchPdfStatusText').textContent = I18n.t('stats.batch_modal_completed', {count: generatedFiles.length, total: total}, `Completed! Generated ${generatedFiles.length} of ${total} PDF files.`);
    $('#batchPdfProgressBar').style.width = '100%';
    $('#batchPdfPercentText').textContent = '100%';
    $('#batchPdfResultsArea').style.display = 'block';
    $('#batchPdfSuccessMsg').textContent = I18n.t('stats.batch_modal_success_desc', {count: generatedFiles.length}, `Successfully generated and saved ${generatedFiles.length} PDF files on server in tests/ directory. Files are ready for review or ZIP download.`);
    state.lastBatchGeneratedFiles = generatedFiles;
    if (generatedFiles.length > 0) {
      $('#btnDownloadAllPdfZip').style.display = 'inline-block';
    }
  }

  // ZAPIS POJEDYNCZEGO LUB ZBIORCZEGO PDF PRACY STUDENTA BEZPOŚREDNIO NA SERWERZE W TESTS/
  async function saveActiveAttemptPdfServer() {
    const item = state.activeAttemptRecord;
    const attemptData = state.activeAttemptData;
    const queue = state.separatePrintQueue;
    const isBatch = (!item && !attemptData && Array.isArray(queue) && queue.length > 0);

    if (!item && !attemptData && !isBatch) {
      alert(I18n.t('stats.no_attempt_data_pdf', null, 'No attempt data to generate PDF file.'));
      return;
    }

    const btnModal = $('#btnModalSaveTestsPdf');
    const btnSep = $('#btnSepSaveServer');
    const oldModalHtml = btnModal ? btnModal.innerHTML : '';
    const oldSepHtml = btnSep ? btnSep.innerHTML : '';
    [btnModal, btnSep].forEach(b => { if (b) { b.disabled = true; b.textContent = '⏳ ' + I18n.t('stats.saving_pdf', null, 'Saving PDF...'); } });

    try {
      const formData = new FormData();
      formData.append('action', 'generate_pdf');

      if (isBatch) {
        const total = queue.length;
        const cleanQuiz = (state.selectedQuiz || 'quiz').replace(/[^a-zA-Z0-9_-]/g, '_');
        const filename = `prace_zbiorcze_${cleanQuiz}_${total}_studentow.pdf`;

        const paperEl = $('#modalPaperContainer');
        const html = (paperEl && paperEl.innerHTML.trim().length > 100)
          ? paperEl.innerHTML
          : queue.map((q, idx) => (idx > 0 ? '<div class="exam-paper-page-break"></div>' : '') + generateExamPaperHtml(q.attemptData, q.item, true, idx + 1, total)).join('\n');

        formData.append('html', html);
        formData.append('filename', filename);
        formData.append('quiz', cleanQuiz);
        formData.append('student', I18n.t('stats.batch_pdf_combined_student', {total: total}, `Combined (${total} students)`));
      } else {
        const studentName = item?.student || (typeof attemptData?.student === 'object' ? attemptData.student.fullName : attemptData?.student) || 'Student';
        const album = item?.studentId || (typeof attemptData?.student === 'object' ? attemptData.student.studentId : attemptData?.studentId) || '';
        const quizName = item?.quiz || (typeof attemptData?.quizName === 'string' ? attemptData.quizName : state.selectedQuiz) || 'quiz';

        const html = generateExamPaperHtml(attemptData, item || {}, false, 1, 1);
        formData.append('html', html);
        formData.append('student', studentName);
        formData.append('studentId', album);
        formData.append('quiz', quizName);
      }

      const resp = await fetch('save_config.php', {
        method: 'POST',
        body: formData
      });

      const res = await resp.json();
      if (res && res.ok) {
        alert(I18n.t('stats.alert_pdf_saved_server', {file: res.filename, size: Math.round((res.size || 0) / 1024)}, `PDF file was successfully saved on server in tests/ directory:\n\nFilename: ${res.filename}\nSize: ${Math.round((res.size || 0) / 1024)} KB\nPath: tests/${res.filename}`));
      } else {
        alert(I18n.t('stats.alert_pdf_save_error', {error: res.error || 'Unknown error'}, `Error saving PDF on server: ${res.error || 'Unknown error'}`));
      }
    } catch (err) {
      alert(I18n.t('stats.alert_pdf_comm_error', {error: err.message || err}, `Server communication error during PDF save: ${err.message || err}`));
    } finally {
      if (btnModal) { btnModal.disabled = false; btnModal.innerHTML = oldModalHtml || ('💾 ' + escapeHtml(I18n.t('stats.save_tests_pdf_btn', null, 'Save PDF on server (tests/)'))); }
      if (btnSep) { btnSep.disabled = false; btnSep.innerHTML = oldSepHtml || ('💾 ' + escapeHtml(I18n.t('stats.save_tests_pdf_btn_short', null, 'Save in tests/'))); }
    }
  }

  // ZAPIS ZBIORCZEGO PDF NA SERWERZE
  async function saveCombinedPdfServer(htmlCombined, totalStudents) {
    try {
      const cleanQuiz = (state.selectedQuiz || 'quiz').replace(/[^a-zA-Z0-9_-]/g, '_');
      const filename = `prace_zbiorcze_${cleanQuiz}_${totalStudents}_studentow.pdf`;
      const formData = new FormData();
      formData.append('action', 'generate_pdf');
      formData.append('html', htmlCombined);
      formData.append('filename', filename);
      formData.append('quiz', cleanQuiz);
      const resp = await fetch('save_config.php', { method: 'POST', body: formData });
      const res = await resp.json().catch(() => null);
      if (!res || !res.ok) {
        const errText = (res && res.error) ? res.error : I18n.t('common.server_error', null, 'Unknown server error.');
        alert(I18n.t('stats.alert_pdf_save_error', {error: errText}, `Error saving PDF on server: ${errText}`));
      }
    } catch (e) {
      console.warn('Failed to save combined PDF on server:', e);
      alert(I18n.t('stats.alert_pdf_comm_error', {error: e.message || e}, `Server communication error during PDF save: ${e.message || e}`));
    }
  }

  // POBRANIE PLIKU Z TESTS/ POPRZEZ BEZPIECZNY ENDPOINT POBIERANIA
  function downloadTestFile(filename, isInline = false) {
    if (!filename) return;
    const cleanFilename = String(filename).replace(/[^a-zA-Z0-9_.-]/g, '');
    const url = `save_config.php?action=download_test_file&file=${encodeURIComponent(cleanFilename)}${isInline ? '&inline=1' : ''}`;
    if (isInline) {
      window.open(url, '_blank');
    } else {
      const a = document.createElement('a');
      a.href = url;
      a.download = cleanFilename;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    }
  }

  // POBRANIE PLIKÓW PDF JAKO ARCHIWUM ZIP
  async function downloadTestsZip() {
    const btn = $('#btnDownloadAllPdfZip');
    if (btn) { btn.disabled = true; btn.textContent = '⏳ ' + I18n.t('stats.creating_zip', null, 'Creating ZIP...'); }
    try {
      const filesToPack = (Array.isArray(state.lastBatchGeneratedFiles) && state.lastBatchGeneratedFiles.length > 0)
        ? state.lastBatchGeneratedFiles.map(f => f.filename).filter(Boolean)
        : [];

      const formData = new FormData();
      formData.append('action', 'create_tests_zip');
      if (filesToPack.length > 0) {
        formData.append('files', JSON.stringify(filesToPack));
      }

      const resp = await fetch('save_config.php', {
        method: 'POST',
        body: formData
      });
      const res = await resp.json();
      if (res && res.ok && res.filename) {
        downloadTestFile(res.filename, false);
      } else {
        alert(I18n.t('stats.zip_create_error', null, 'Error creating ZIP archive:') + ' ' + (res.error || 'No files to pack.'));
      }
    } catch (e) {
      alert(I18n.t('stats.zip_download_error', null, 'Error downloading ZIP archive:') + ' ' + (e.message || e));
    } finally {
      if (btn) { btn.disabled = false; btn.innerHTML = '📦 ' + I18n.t('stats.download_all_zip_btn', null, 'Download all as ZIP'); }
    }
  }

  // ASYSTENT DRUKU DO OSOBNYCH PLIKÓW PDF (PODGLĄD POJEDYNCZY)
  function renderCurrentSeparateStudent(autoPrint = false) {
    if (!state.separatePrintQueue || state.separatePrintQueue.length === 0) return;
    const idx = state.separatePrintIndex;
    const total = state.separatePrintQueue.length;
    const current = state.separatePrintQueue[idx];
    const item = current.item;
    const attemptData = current.attemptData;

    state.activeAttemptRecord = item;
    state.activeAttemptData = attemptData;

    if ($('#sepCurrentIndex')) $('#sepCurrentIndex').textContent = String(idx + 1);
    if ($('#sepTotalCount')) $('#sepTotalCount').textContent = String(total);
    if ($('#sepStudentName')) $('#sepStudentName').textContent = item.student || I18n.t('stats.col_student', null, 'Student');
    if ($('#sepStudentAlbum')) $('#sepStudentAlbum').textContent = I18n.t('stats.album_group_short', {id: item.studentId || '-', group: item.group || '-'}, `(album: ${item.studentId || '-'}, group: ${item.group || '-'})`);

    if ($('#btnSepPrev')) $('#btnSepPrev').disabled = (idx === 0);
    if ($('#btnSepNext')) $('#btnSepNext').disabled = (idx === total - 1);

    $('#modalTitle').textContent = I18n.t('stats.separate_pdf_title', {current: idx + 1, total: total, student: item.student, album: item.studentId || '-'}, `Separate PDF (${idx + 1} of ${total}): ${item.student} (ID: ${item.studentId || '-'})`);
    $('#modalPaperContainer').innerHTML = generateExamPaperHtml(attemptData, item, false, idx + 1, total);

    const rawText = item.rawText || (attemptData ? JSON.stringify(attemptData, null, 2) : JSON.stringify(item, null, 2));
    state.activeModalText = rawText;
    $('#modalRawContent').textContent = rawText;
    $('#modalFooterMeta').textContent = I18n.t('stats.separate_pdf_meta', {current: idx + 1, total: total, student: item.student, album: item.studentId || '-', ip: item.ip}, `Student paper ${idx + 1} of ${total} (separate PDF) | Student: ${item.student} | ID: ${item.studentId || '-'} | IP: ${item.ip}`);

    if (autoPrint) {
      printCurrentSeparateStudent();
    }
  }

  function printCurrentSeparateStudent(afterCallback = null) {
    if (!state.separatePrintQueue || state.separatePrintQueue.length === 0) return;
    const idx = state.separatePrintIndex;
    const current = state.separatePrintQueue[idx];
    const item = current.item;

    const oldTitle = document.title;
    const cleanStudent = (item.student || 'student').replace(/[^a-zA-Z0-9_-]/g, '_');
    const cleanAlbum = (item.studentId || 'brak').replace(/[^a-zA-Z0-9_-]/g, '_');
    const cleanQuiz = (item.quiz || state.selectedQuiz || 'quiz').replace(/[^a-zA-Z0-9_-]/g, '_');
    document.title = `Praca_${cleanAlbum}_${cleanStudent}_${cleanQuiz}`;

    setTimeout(() => {
      window.print();
      setTimeout(() => {
        document.title = oldTitle;
        if (typeof afterCallback === 'function') {
          afterCallback();
        }
      }, 500);
    }, 350);
  }

  async function runSequentialPrintAll() {
    if (!state.separatePrintQueue || state.separatePrintQueue.length === 0) return;
    await generateAllSeparatePdfsServer(state.separatePrintQueue.map(q => q.item));
  }

  // MASOWY EKSPORT PYTAŃ I ODPOWIEDZI ZAZNACZONYCH STUDENTÓW DO CSV
  async function exportSelectedAttemptsCsv(customList = null) {
    let selected = customList;
    if (!selected || selected.length === 0) {
      if (state.separatePrintQueue && state.separatePrintQueue.length > 0 && !state.activeAttemptRecord) {
        selected = state.separatePrintQueue.map(q => q.item);
      } else {
        selected = state.rawRecords.filter(r => state.selectedRecordIds.has(r.id));
      }
    }
    if (!selected || selected.length === 0) {
      alert(I18n.t('stats.select_at_least_one_attempt', null, 'Please select at least one student attempt (checkbox in the first column).'));
      return;
    }

    const escapeCsv = (val) => {
      let s = String(val == null ? '' : val);
      if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
      return `"${s.replace(/"/g, '""')}"`;
    };

    const headers = [
      'Lp', 'Id_podejscia', 'Data', 'Quiz', 'Student', 'Nr_albumu', 'Grupa', 'IP',
      'Wynik_ogolny', 'Ocena', 'Zaliczony', 'Czas_rozwiazywania',
      'Nr_pytania', 'Tresc_pytania', 'Opcje_odpowiedzi',
      'Odpowiedz_studenta', 'Prawidlowa_odpowiedz',
      'Punkty_za_pytanie', 'Max_punktow_pytania', 'Status_odpowiedzi'
    ];

    const attempts = await Promise.all(selected.map((r, idx) => {
      if (state.separatePrintQueue) {
        const found = state.separatePrintQueue.find(q => q.item?.id === r.id);
        if (found && found.attemptData) return Promise.resolve(found.attemptData);
      }
      return fetchAttemptData(r);
    }));
    const rows = [];
    let globalLp = 1;

    for (let i = 0; i < selected.length; i++) {
      const item = selected[i];
      const attempt = attempts[i];
      const questions = (attempt && Array.isArray(attempt.questions)) ? attempt.questions : (Array.isArray(item.questions) ? item.questions : []);

      const stObj = (attempt && typeof attempt.student === 'object' && attempt.student !== null) ? attempt.student : {};
      const stName = escapeCsv(item.student || stObj.fullName || (typeof attempt?.student === 'string' ? attempt.student : '') || '');
      const stAlbum = escapeCsv(item.studentId || stObj.studentId || stObj.album || attempt?.studentId || '');
      const stGroup = escapeCsv(item.group || stObj.group || attempt?.group || '');
      const stDate = escapeCsv(formatDateTime(item.finishedAt || item.receivedAt || (attempt && attempt.finishedAt) || ''));
      const stIp = escapeCsv(item.ip || stObj.ip || (attempt && attempt.ip) || '');
      const stScore = (item.points != null && item.maxPoints != null) ? `${item.points}/${item.maxPoints}` : (item.points != null ? String(item.points) : '');
      const stGrade = escapeCsv(item.grade || (attempt && attempt.grade) || '');
      const stPassed = (item.passed !== undefined ? item.passed : (attempt && attempt.passed)) ? 'TAK' : 'NIE';
      const stDuration = item.durationSeconds != null ? formatSeconds(item.durationSeconds) : '';
      const quizName = escapeCsv(item.quizName || item.quiz || state.selectedQuiz || '');

      if (questions.length === 0) {
        rows.push([
          globalLp++,
          item.id || '',
          stDate,
          quizName,
          stName,
          stAlbum,
          stGroup,
          stIp,
          stScore,
          stGrade,
          stPassed,
          escapeCsv(stDuration),
          '-',
          escapeCsv(I18n.t('stats.csv_no_breakdown', null, 'No detailed question breakdown for this entry')),
          '',
          '',
          '',
          item.points !== null ? item.points : '',
          item.maxPoints !== null ? item.maxPoints : '',
          item.passed ? 'ZALICZONY' : 'NIEZALICZONY'
        ]);
      } else {
        const letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        questions.forEach((q, qIdx) => {
          const qNum = q.number || q.id || (qIdx + 1);
          const qText = q.question || q.text || '';
          let optsStr = '';
          if (Array.isArray(q.options)) {
            optsStr = q.options.map((o, oi) => `[${letters[oi] || oi}] ${typeof o === 'object' ? (o.text || '') : o}`).join(' | ');
          }

          const isOpen = q.type === 'open' || Boolean(q.modelAnswer && (!q.options || q.options.length === 0));
          const isGraded = Boolean(q.checked || q.isGraded || q.status === 'graded' || q.status === 'checked');

          let userAnsStr = '';
          if (isOpen) {
            userAnsStr = q.studentAnswerText || (Array.isArray(q.studentAnswersText) ? q.studentAnswersText.join(' | ') : (q.selectedAnswer || ''));
          } else if (Array.isArray(q.selectedIndex)) {
            userAnsStr = q.selectedIndex.map(idx => letters[idx] || idx).join(', ');
          } else if (Array.isArray(q.selectedIndexes)) {
            userAnsStr = q.selectedIndexes.map(idx => letters[idx] || idx).join(', ');
          } else if (q.selectedIndex !== undefined && q.selectedIndex !== null && q.selectedIndex !== -1) {
            userAnsStr = letters[q.selectedIndex] || String(q.selectedIndex);
          } else if (Array.isArray(q.studentAnswersText) && q.studentAnswersText.length > 0) {
            userAnsStr = q.studentAnswersText.join(', ');
          } else if (q.selectedAnswer) {
            userAnsStr = String(q.selectedAnswer);
          } else if (q.userAnswer !== undefined) {
            userAnsStr = String(q.userAnswer);
          }

          let corAnsStr = '';
          if (isOpen) {
            corAnsStr = q.modelAnswer || (Array.isArray(q.correctAnswersText) ? q.correctAnswersText.join(' | ') : (q.correctAnswer || ''));
          } else if (Array.isArray(q.correctIndex)) {
            corAnsStr = q.correctIndex.map(idx => letters[idx] || idx).join(', ');
          } else if (Array.isArray(q.correctIndexes)) {
            corAnsStr = q.correctIndexes.map(idx => letters[idx] || idx).join(', ');
          } else if (q.correctIndex !== undefined && q.correctIndex !== null) {
            corAnsStr = letters[q.correctIndex] || String(q.correctIndex);
          } else if (Array.isArray(q.correctAnswersText) && q.correctAnswersText.length > 0) {
            corAnsStr = q.correctAnswersText.join(', ');
          } else if (q.correctAnswer !== undefined) {
            corAnsStr = String(q.correctAnswer);
          }

          const pts = (q.points !== undefined && q.points !== null) ? q.points : '';
          const resolvedMax = resolveQuestionMaxPoints(q, attempt, item);
          const maxPts = (q.maxPoints !== undefined && q.maxPoints !== null) ? q.maxPoints : (pts !== '' ? resolvedMax : '');
          const isOk = q.status === 'correct' || q.isCorrect === true || (pts !== '' && Number(maxPts) > 0 && Number(pts) >= Number(maxPts) - 0.001);
          let resLabel = '';
          if (isOpen) {
            resLabel = !isGraded ? I18n.t('stats.res_to_review', null, 'MANUAL_REVIEW') : (isOk ? I18n.t('stats.res_correct', null, 'CORRECT') : (pts > 0 ? I18n.t('stats.res_partial', null, 'PARTIAL') : I18n.t('stats.res_wrong', null, 'INCORRECT')));
          } else {
            resLabel = isOk ? I18n.t('stats.res_correct', null, 'CORRECT') : (pts > 0 ? I18n.t('stats.res_partial', null, 'PARTIAL') : I18n.t('stats.res_wrong', null, 'INCORRECT'));
          }

          rows.push([
            globalLp++,
            item.id || '',
            stDate,
            quizName,
            stName,
            stAlbum,
            stGroup,
            stIp,
            stScore,
            stGrade,
            stPassed,
            escapeCsv(stDuration),
            qNum,
            escapeCsv(qText),
            escapeCsv(optsStr),
            escapeCsv(userAnsStr),
            escapeCsv(corAnsStr),
            pts,
            maxPts,
            resLabel
          ]);
        });
      }
    }

    const csvContent = '\uFEFF' + [headers.join(';'), ...rows.map(e => e.join(';'))].join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `quiz_prace_zaznaczonych_${selected.length}_studentow_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  // EKSPORT PRACY POJEDYNCZEGO STUDENTA DO CSV
  async function exportStudentAttemptCsv(item, preloadedData = null) {
    let attempt = preloadedData;
    if (!attempt && Array.isArray(item.questions) && item.questions.length > 0) {
      attempt = {
        student: item.student,
        studentId: item.studentId,
        group: item.group,
        finishedAt: item.finishedAt,
        questions: item.questions
      };
    }

    if (!attempt && (item.attemptFile || item.id)) {
      const qParams = new URLSearchParams();
      if (item.attemptFile) qParams.set('file', item.attemptFile);
      if (item.id) qParams.set('id', item.id);
      if (item.quiz || state.selectedQuiz) qParams.set('quiz', item.quiz || state.selectedQuiz);

      // Próba bezpośredniego pobrania gotowego pliku CSV z serwera
      const directCsvUrl = `save_config.php?action=export_attempt_csv&${qParams.toString()}`;
      try {
        const testRes = await fetch(directCsvUrl);
        if (testRes.ok) {
          const blob = await testRes.blob();
          const dlUrl = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = dlUrl;
          const cleanName = (item.student || 'student').replace(/[^a-zA-Z0-9_-]/g, '_');
          a.download = `praca_${item.studentId || 'brak'}_${cleanName}.csv`;
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          URL.revokeObjectURL(dlUrl);
          return;
        }
      } catch (_) {}

      attempt = await fetchAttemptData(item);
    }

    const escapeCsv = (val) => {
      let s = String(val == null ? '' : val);
      if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
      return `"${s.replace(/"/g, '""')}"`;
    };

    const headers = ['Lp', 'Student', 'Nr_albumu', 'Grupa', 'Data', 'Nr_pytania', 'Tresc_pytania', 'Opcje_odpowiedzi', 'Odpowiedz_studenta', 'Prawidlowa_odpowiedz', 'Punkty_uzyskane', 'Max_punktow', 'Wynik'];
    const rows = [];

    const questions = (attempt && Array.isArray(attempt.questions)) ? attempt.questions : (Array.isArray(item.questions) ? item.questions : []);

    if (questions.length === 0) {
      rows.push([
        1,
        escapeCsv(item.student || ''),
        escapeCsv(item.studentId || ''),
        escapeCsv(item.group || ''),
        escapeCsv(item.finishedAt || item.receivedAt || ''),
        '-',
        escapeCsv(I18n.t('stats.csv_no_breakdown', null, 'No detailed question breakdown for this entry')),
        '',
        '',
        '',
        item.points !== null ? item.points : '',
        item.maxPoints !== null ? item.maxPoints : '',
        item.passed ? 'ZALICZONY' : 'NIEZALICZONY'
      ]);
    } else {
      const letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
      questions.forEach((q, idx) => {
        const qNum = q.number || q.id || (idx + 1);
        const qText = q.question || q.text || '';
        let optsStr = '';
        if (Array.isArray(q.options)) {
          optsStr = q.options.map((o, oi) => `[${letters[oi] || oi}] ${typeof o === 'object' ? (o.text || '') : o}`).join(' | ');
        }

        const isOpen = q.type === 'open' || Boolean(q.modelAnswer && (!q.options || q.options.length === 0));
        const isGraded = Boolean(q.checked || q.isGraded || q.status === 'graded' || q.status === 'checked');

        let userAnsStr = '';
        if (isOpen) {
          userAnsStr = q.studentAnswerText || (Array.isArray(q.studentAnswersText) ? q.studentAnswersText.join(' | ') : (q.selectedAnswer || ''));
        } else if (Array.isArray(q.selectedIndex)) {
          userAnsStr = q.selectedIndex.map(i => letters[i] || i).join(', ');
        } else if (Array.isArray(q.selectedIndexes)) {
          userAnsStr = q.selectedIndexes.map(i => letters[i] || i).join(', ');
        } else if (q.selectedIndex !== undefined && q.selectedIndex !== null && q.selectedIndex !== -1) {
          userAnsStr = letters[q.selectedIndex] || String(q.selectedIndex);
        } else if (Array.isArray(q.studentAnswersText) && q.studentAnswersText.length > 0) {
          userAnsStr = q.studentAnswersText.join(', ');
        } else if (q.selectedAnswer) {
          userAnsStr = String(q.selectedAnswer);
        } else if (q.userAnswer !== undefined) {
          userAnsStr = String(q.userAnswer);
        }

        let corAnsStr = '';
        if (isOpen) {
          corAnsStr = q.modelAnswer || (Array.isArray(q.correctAnswersText) ? q.correctAnswersText.join(' | ') : (q.correctAnswer || ''));
        } else if (Array.isArray(q.correctIndex)) {
          corAnsStr = q.correctIndex.map(i => letters[i] || i).join(', ');
        } else if (Array.isArray(q.correctIndexes)) {
          corAnsStr = q.correctIndexes.map(i => letters[i] || i).join(', ');
        } else if (q.correctIndex !== undefined && q.correctIndex !== null) {
          corAnsStr = letters[q.correctIndex] || String(q.correctIndex);
        } else if (Array.isArray(q.correctAnswersText) && q.correctAnswersText.length > 0) {
          corAnsStr = q.correctAnswersText.join(', ');
        } else if (q.correctAnswer !== undefined) {
          corAnsStr = String(q.correctAnswer);
        }

        const pts = (q.points !== undefined && q.points !== null) ? q.points : '';
        const resolvedMax = resolveQuestionMaxPoints(q, attempt, item);
        const maxPts = (q.maxPoints !== undefined && q.maxPoints !== null) ? q.maxPoints : (pts !== '' ? resolvedMax : '');
        const isOk = q.status === 'correct' || q.isCorrect === true || (pts !== '' && Number(maxPts) > 0 && Number(pts) >= Number(maxPts) - 0.001);
        let resLabel = '';
        if (isOpen) {
          resLabel = !isGraded ? I18n.t('stats.res_to_review', null, 'MANUAL_REVIEW') : (isOk ? I18n.t('stats.res_correct', null, 'CORRECT') : (pts > 0 ? I18n.t('stats.res_partial', null, 'PARTIAL') : I18n.t('stats.res_wrong', null, 'INCORRECT')));
        } else {
          resLabel = isOk ? I18n.t('stats.res_correct', null, 'CORRECT') : (pts > 0 ? I18n.t('stats.res_partial', null, 'PARTIAL') : I18n.t('stats.res_wrong', null, 'INCORRECT'));
        }

        const stObj = (attempt && typeof attempt.student === 'object' && attempt.student !== null) ? attempt.student : {};
        const stName = item.student || stObj.fullName || (typeof attempt?.student === 'string' ? attempt.student : '') || '';
        const stAlbum = item.studentId || stObj.studentId || stObj.album || attempt?.studentId || '';
        const stGroup = item.group || stObj.group || attempt?.group || '';

        rows.push([
          idx + 1,
          escapeCsv(stName),
          escapeCsv(stAlbum),
          escapeCsv(stGroup),
          escapeCsv(item.finishedAt || item.receivedAt || (attempt && attempt.finishedAt) || ''),
          qNum,
          escapeCsv(qText),
          escapeCsv(optsStr),
          escapeCsv(userAnsStr),
          escapeCsv(corAnsStr),
          pts,
          maxPts,
          resLabel
        ]);
      });
    }

    const csvContent = '\uFEFF' + [headers.join(';'), ...rows.map(e => e.join(';'))].join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    const cleanStudent = (item.student || 'student').replace(/[^a-zA-Z0-9_-]/g, '_');
    a.download = `praca_${item.studentId || 'brak'}_${cleanStudent}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  // EKSPORT DO CSV (CAŁOŚĆ WYNIKÓW)
  function exportToCsv() {
    const list = state.filteredRecords;
    if (!list.length) {
      alert(I18n.t('stats.no_records_to_export', null, 'No records to export.'));
      return;
    }

    const escapeCsvValue = (val) => {
      let s = String(val == null ? '' : val);
      if (/^[=+\-@\t\r]/.test(s)) {
        s = "'" + s;
      }
      return `"${s.replace(/"/g, '""')}"`;
    };

    const headers = ['Lp', 'Data', 'Quiz', 'Student', 'Nr_albumu', 'Grupa', 'Punkty', 'Max_punktow', 'Procent', 'Ocena', 'Zaliczony', 'Czas_sekundy', 'Poprawne', 'Bledne', 'IP', 'Powtorka_IP', 'Plik_pracy'];
    const rows = list.map((r, i) => [
      i + 1,
      escapeCsvValue(formatDateTime(r.finishedAt || r.receivedAt || '')),
      escapeCsvValue(r.quizName || r.quiz || ''),
      escapeCsvValue(r.student || ''),
      escapeCsvValue(r.studentId || ''),
      escapeCsvValue(r.group || ''),
      r.points !== null ? r.points : '',
      r.maxPoints !== null ? r.maxPoints : '',
      r.percentage !== null ? r.percentage : '',
      escapeCsvValue(r.grade || ''),
      r.passed ? 'TAK' : 'NIE',
      r.durationSeconds !== null ? r.durationSeconds : '',
      r.correct !== null ? r.correct : '',
      r.wrong !== null ? r.wrong : '',
      escapeCsvValue(r.ip || ''),
      r.repeatAttempt ? 'TAK' : 'NIE',
      escapeCsvValue(r.attemptFile || '')
    ]);

    const csvContent = '\uFEFF' + [headers.join(';'), ...rows.map(e => e.join(';'))].join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `quiz_statystyki_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  function formatSeconds(sec) {
    if (sec === null || isNaN(sec) || sec < 0) return '-';
    const m = Math.floor(sec / 60);
    const s = Math.floor(sec % 60);
    return `${m}m ${s}s`;
  }

  function formatDateTime(val) {
    if (!val || val === '-') return '-';
    if (/^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2}$/.test(val)) return val;
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function renderEmptyState() {
    $('#kpiTotalTests').textContent = '0';
    $('#kpiPassRate').textContent = '0%';
    $('#kpiMean').textContent = '-';
    $('#kpiMedian').textContent = '-';
    $('#kpiMax').textContent = '-';
    $('#kpiMin').textContent = '-';
    const serverUrl = 'http://localhost:8080/panel/stats.php';
    const helpMsg = `
      <div style="padding:14px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:6px;font-size:0.85rem;line-height:1.5">
        ${I18n.t('stats.no_server_connection_help', {url: serverUrl}, `<strong>No connection to server API.</strong><br>If opening directly from disk (<code>file://</code>), the browser blocks reading.<br>• Open via active server: <a href="${serverUrl}" target="_blank" style="font-weight:700;color:#1d4ed8;text-decoration:underline">${serverUrl}</a><br>• OR click <strong>"Load file from disk"</strong> button above and select a statistics file (<code>*.stat</code>).`)}
      </div>
    `;
    $('#donutContainer').innerHTML = helpMsg;
    $('#barContainer').innerHTML = '<div style="color:var(--muted);padding:14px">' + escapeHtml(I18n.t('stats.select_file_for_chart', null, 'Select a statistics file to draw a bar chart.')) + '</div>';
    renderGradeFilterButtons();
    $('#resultsTableBody').innerHTML = '<tr><td colspan="15" style="text-align:center;padding:24px;color:var(--muted)">' + escapeHtml(I18n.t('stats.no_loaded_results', null, 'No results loaded. Click "Load file from disk" to select a *.stat file.')) + '</td></tr>';
    $('#ipsTableBody').innerHTML = '<tr><td colspan="9" style="text-align:center;padding:24px;color:var(--muted)">' + escapeHtml(I18n.t('stats.no_ip_records', null, 'No IP address records found.')) + '</td></tr>';
  }

})();
</script>
</body>
</html>