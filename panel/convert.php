<?php
declare(strict_types=1);

require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');

// ==============================================================================
// convert.php - Konwerter pytań XML Moodle / JSON / TXT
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

// Skanowanie katalogu questions/ (JSON, XML, TXT)
$allFiles = [];
$activeQuizFiles = [];
$jsonCount = 0;
$xmlCount = 0;
$txtCount = 0;

if (is_dir($questionsDir)) {
    // 1. Pliki JSON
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
                    $rawLvl = $data['level'] ?? $data['poziom'] ?? null;
                    if ($rawLvl !== null && $rawLvl !== '') {
                        $lvlNorm = trim(str_replace(',', '.', (string)$rawLvl));
                        if (is_numeric($lvlNorm) && (float)$lvlNorm >= 0) {
                            $level = sprintf('%.1f', (float)$lvlNorm);
                        }
                    }
                    $rawSrc = strtolower(trim((string)($data['source'] ?? $data['zrodlo'] ?? '')));
                    if (in_array($rawSrc, ['lectures', 'lecture', 'wyklady', 'wyklad', 'w', 'l'], true)) {
                        $source = 'lectures';
                    } elseif (in_array($rawSrc, ['exercises', 'exercise', 'zadania', 'zadanie', 'cwiczenia', 'z', 'e'], true)) {
                        $source = 'exercises';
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

        $item = [
            'name' => $b,
            'format' => 'json',
            'count' => $cnt,
            'size' => @filesize($fp) ?: 0,
            'short_name' => $shortName,
            'full_name' => $fullName,
            'version' => $version,
            'date' => $fileDate,
            'level' => $level,
            'source' => $source,
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => ($fullName !== $b ? "{$fullName} ({$b})" : $b) . " [" . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . " | v{$version}]"
        ];
        $allFiles[] = $item;
        $jsonCount++;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }

    // 2. Pliki XML
    $xmlGlobs = glob($questionsDir . '/*.xml') ?: [];
    natcasesort($xmlGlobs);
    foreach ($xmlGlobs as $fp) {
        $b = basename($fp);
        $cnt = 0;
        $raw = @file_get_contents($fp);
        if ($raw !== false) {
            $cnt = substr_count($raw, '<question type="multichoice"') + substr_count($raw, '<question type=\'multichoice\'');
            if ($cnt === 0) {
                $cnt = substr_count($raw, '<question');
            }
        }

        $item = [
            'name' => $b,
            'format' => 'xml',
            'count' => $cnt,
            'size' => @filesize($fp) ?: 0,
            'short_name' => pathinfo($b, PATHINFO_FILENAME),
            'full_name' => $b,
            'version' => '1.0.0',
            'date' => date('Y-m-d', @filemtime($fp) ?: time()),
            'nazwa_skrocona' => pathinfo($b, PATHINFO_FILENAME),
            'nazwa_pelna' => $b,
            'wersja' => '1.0.0',
            'data' => date('Y-m-d', @filemtime($fp) ?: time()),
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => "XML: {$b} [" . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . "]"
        ];
        $allFiles[] = $item;
        $xmlCount++;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }

    // 3. Pliki TXT
    $txtGlobs = glob($questionsDir . '/*.txt') ?: [];
    natcasesort($txtGlobs);
    foreach ($txtGlobs as $fp) {
        $b = basename($fp);
        $raw = @file_get_contents($fp);
        $cnt = 0;
        $txtShort = pathinfo($b, PATHINFO_FILENAME);
        $txtFull = $b;
        $txtVer = '1.0.0';
        $txtDate = date('Y-m-d', @filemtime($fp) ?: time());
        if ($raw !== false) {
            $cnt = count(array_filter(preg_split('/\n\s*\n/', trim($raw))));
            if (preg_match_all('/^#\s*([^:]+):\s*(.*)$/m', $raw, $mHdrs, PREG_SET_ORDER)) {
                foreach ($mHdrs as $h) {
                    $k = function_exists('mb_strtolower') ? mb_strtolower(trim($h[1])) : strtolower(trim($h[1]));
                    $v = trim($h[2]);
                    if (str_contains($k, 'skrócona') || str_contains($k, 'skrocona') || str_contains($k, 'short') || $k === 'kod') $txtShort = $v;
                    elseif (str_contains($k, 'pełna') || str_contains($k, 'pelna') || str_contains($k, 'full') || $k === 'nazwa' || $k === 'title') $txtFull = $v;
                    elseif (str_contains($k, 'wersja') || $k === 'version') $txtVer = $v;
                    elseif (str_contains($k, 'data') || $k === 'date') $txtDate = $v;
                }
            }
        }

        $item = [
            'name' => $b,
            'format' => 'txt',
            'count' => $cnt,
            'size' => @filesize($fp) ?: 0,
            'short_name' => $txtShort,
            'full_name' => $txtFull,
            'version' => $txtVer,
            'date' => $txtDate,
            'nazwa_skrocona' => $txtShort,
            'nazwa_pelna' => $txtFull,
            'wersja' => $txtVer,
            'data' => $txtDate,
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => "TXT: {$b} [" . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . "]"
        ];
        $allFiles[] = $item;
        $txtCount++;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(__t('converter.page_title', [], 'Question Format Converter XML Moodle / JSON / TXT - Admin Panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="../images/favicon-32x32.png">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
<!-- Wspólne style panelu administracyjnego -->
<link rel="stylesheet" href="css/common.css?v=<?= QUIZZ_APP_VERSION ?>">
<!-- Style modułu konwertera -->
<link rel="stylesheet" href="css/convert.css?v=<?= QUIZZ_APP_VERSION ?>">
<?= I18nManager::renderClientScript() ?>
</head>
<body>

<header class="topbar">
  <div class="wrap topbar-inner">
    <div class="brand">
      <span class="brand-badge" aria-hidden="true"><?= htmlspecialchars(__t('common.quizz_brand')) ?></span>
      <div class="brand-info">
        <div class="brand-type"><?= htmlspecialchars(__t('common.control_test')) ?></div>
        <h1 class="brand-title"><?= htmlspecialchars(__t('converter.brand_title')) ?></h1>
        <small class="brand-version" id="topVersion"><?= htmlspecialchars(__t('common.admin_panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></small>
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

<main class="main-container wrap">
  <!-- Pasek wyboru i ładowania plików z questions/ -->
  <?php require __DIR__ . '/modules/convert_file_bar.php'; ?>

  <!-- Główne panele robocze konwertera (Tryby, Wejście, Wyjście, Podgląd) -->
  <?php require __DIR__ . '/modules/convert_panels.php'; ?>
</main>

<!-- Okna modalne (Zapisz jako, Walidacja struktury, Ostrzeżenie o obrazach) -->
<?php require __DIR__ . '/modules/convert_modals.php'; ?>

<!-- Moduły JavaScript: silnik konwersji, walidator struktury i kontroler interfejsu -->
<script src="js/convert_engine.js?v=<?= QUIZZ_APP_VERSION ?>"></script>
<script src="js/convert_validator.js?v=<?= QUIZZ_APP_VERSION ?>"></script>
<script src="js/convert_ui.js?v=<?= QUIZZ_APP_VERSION ?>"></script>

</body>
</html>
