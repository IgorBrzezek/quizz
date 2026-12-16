<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/version.php';
require_once dirname(__DIR__) . '/i18n.php';
I18nManager::init('EN');

/*
 * save_config.php - bezpieczny backend configuratora w podkatalogu panel/.
 * Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
 *
 * Uruchamiany w strefie autoryzacji 'Dla majstra' (katalog panel/).
 * Działa lokalnie na serwerze i zapisuje konfigurację do pliku quizz.conf.
 */

// ==============================================================================
// Kompatybilność wsteczna z PHP 7.x (brak natywnych str_starts_with, str_ends_with, str_contains)
// ==============================================================================
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        return $needle === '' || (strlen($haystack) >= strlen($needle) && substr_compare($haystack, $needle, -strlen($needle)) === 0);
    }
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/quiz_engine.php';
quiz_admin_require_api();

function bump_version(string $ver): string
{
    $ver = trim($ver);
    if ($ver === '') return '1.0.1';
    $parts = explode('.', $ver);
    if (count($parts) === 3 && is_numeric($parts[0]) && is_numeric($parts[1]) && is_numeric($parts[2])) {
        $p2 = (int)$parts[2] + 1;
        return $parts[0] . '.' . $parts[1] . '.' . $p2;
    }
    if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
        return $parts[0] . '.' . $parts[1] . '.1';
    }
    if (is_numeric($ver)) {
        return $ver . '.0.1';
    }
    return $ver . '.1';
}

/**
 * Check whether a PHP function is both defined and not disabled in php.ini.
 */
function pc_function_available(string $name): bool
{
    if (!function_exists($name)) {
        return false;
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    $disabled = array_map('strtolower', array_filter($disabled, 'strlen'));
    return !in_array(strtolower($name), $disabled, true);
}

/**
 * Run a shell command using the first execution primitive available on the host.
 * Returns false when the server has disabled command execution entirely.
 */
function pc_exec_command(string $command, ?string &$output = null, ?int &$exitCode = null): bool
{
    $output = '';
    $exitCode = -1;

    if (pc_function_available('exec')) {
        $lines = [];
        $ret = 0;
        @exec($command, $lines, $ret);
        $output = implode("\n", $lines);
        $exitCode = (int)$ret;
        return true;
    }

    if (pc_function_available('shell_exec')) {
        $output = (string)@shell_exec($command);
        $exitCode = 0;
        return true;
    }

    if (pc_function_available('proc_open')) {
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return false;
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = (int)proc_close($process);
        $output = trim((string)$stdout . "\n" . (string)$stderr);
        return true;
    }

    return false;
}

/**
 * Locate a usable HTML-to-PDF engine. Supports Chromium/Chrome, wkhtmltopdf
 * and WeasyPrint so shared hosts do not depend on a single binary name.
 *
 * @return array<int, array{type:string,path:string}>
 */
function pc_find_pdf_engines(): array
{
    $engines = [];
    $seen = [];

    $add = static function (string $type, string $path) use (&$engines, &$seen): void {
        $path = trim($path);
        if ($path === '' || strpos($path, "\n") !== false || isset($seen[$path])) {
            return;
        }

        $isExecutable = @is_file($path) && @is_executable($path);
        if (!$isExecutable) {
            // With open_basedir the PHP filesystem check may be blocked even
            // though the shell can still execute the binary. Ask the shell.
            if (pc_function_available('exec') || pc_function_available('shell_exec') || pc_function_available('proc_open')) {
                $out = '';
                $code = 1;
                if (pc_exec_command('test -x ' . escapeshellarg($path), $out, $code) && $code === 0) {
                    $isExecutable = true;
                }
            }
        }
        if (!$isExecutable) {
            return;
        }

        $seen[$path] = true;
        $engines[] = ['type' => $type, 'path' => $path];
    };

    // Explicit environment overrides (useful on managed hosting).
    foreach (['CHROME_BIN', 'CHROME_PATH', 'PUPPETEER_EXECUTABLE_PATH'] as $envName) {
        $envValue = getenv($envName);
        if (is_string($envValue) && $envValue !== '') {
            $add('chrome', $envValue);
        }
    }

    $knownPaths = [
        '/usr/bin/google-chrome' => 'chrome',
        '/usr/bin/google-chrome-stable' => 'chrome',
        '/usr/local/bin/google-chrome' => 'chrome',
        '/opt/google/chrome/chrome' => 'chrome',
        '/usr/bin/chromium' => 'chrome',
        '/usr/bin/chromium-browser' => 'chrome',
        '/usr/local/bin/chromium' => 'chrome',
        '/usr/local/bin/chromium-browser' => 'chrome',
        '/snap/bin/chromium' => 'chrome',
        '/usr/bin/wkhtmltopdf' => 'wkhtml',
        '/usr/local/bin/wkhtmltopdf' => 'wkhtml',
        '/usr/bin/weasyprint' => 'weasy',
        '/usr/local/bin/weasyprint' => 'weasy',
    ];
    foreach ($knownPaths as $path => $type) {
        $add($type, $path);
    }

    // Also search the current PATH - hosts often install binaries elsewhere.
    $pathNames = [
        'google-chrome' => 'chrome',
        'google-chrome-stable' => 'chrome',
        'chromium' => 'chrome',
        'chromium-browser' => 'chrome',
        'chrome' => 'chrome',
        'headless-chrome' => 'chrome',
        'wkhtmltopdf' => 'wkhtml',
        'weasyprint' => 'weasy',
    ];
    if (pc_function_available('exec') || pc_function_available('shell_exec') || pc_function_available('proc_open')) {
        foreach ($pathNames as $name => $type) {
            $out = '';
            $code = 0;
            if (pc_exec_command('command -v ' . escapeshellarg($name) . ' 2>/dev/null', $out, $code)) {
                $path = trim((string)strtok($out, "\n"));
                if ($path !== '') {
                    $add($type, $path);
                }
            }
        }
    }

    return $engines;
}

/**
 * Build the command line for the selected PDF engine.
 */
function pc_build_pdf_command(array $engine, string $htmlPath, string $targetPdf, string $workDir): string
{
    $home = 'HOME=' . escapeshellarg($workDir);
    $binary = escapeshellarg((string)$engine['path']);

    if (($engine['type'] ?? '') === 'wkhtml') {
        return $home . ' ' . $binary
            . ' --quiet --enable-local-file-access --page-size A4'
            . ' --margin-top 12mm --margin-right 15mm --margin-bottom 15mm --margin-left 15mm'
            . ' ' . escapeshellarg($htmlPath) . ' ' . escapeshellarg($targetPdf)
            . ' 2>&1';
    }

    if (($engine['type'] ?? '') === 'weasy') {
        return $home . ' ' . $binary
            . ' ' . escapeshellarg($htmlPath) . ' ' . escapeshellarg($targetPdf)
            . ' 2>&1';
    }

    $args = [
        '--headless',
        '--disable-gpu',
        '--no-sandbox',
        '--disable-setuid-sandbox',
        '--disable-dev-shm-usage',
        '--disable-extensions',
        '--disable-background-networking',
        '--disable-sync',
        '--no-first-run',
        '--no-default-browser-check',
        '--hide-scrollbars',
        '--run-all-compositor-stages-before-draw',
        '--virtual-time-budget=10000',
        '--print-to-pdf-no-header',
        '--no-pdf-header-footer',
        '--user-data-dir=' . escapeshellarg($workDir . '/chrome-profile'),
        '--disk-cache-dir=' . escapeshellarg($workDir . '/chrome-cache'),
        '--crash-dumps-dir=' . escapeshellarg($workDir . '/chrome-crash'),
        '--print-to-pdf=' . escapeshellarg($targetPdf),
        escapeshellarg($htmlPath),
    ];

    return $home . ' ' . $binary . ' ' . implode(' ', $args) . ' 2>&1';
}

/**
 * Create a writable temporary working directory. Falls back to tests/ when
 * the system temp directory is blocked by open_basedir.
 */
function pc_make_temp_dir(string $testsDir): string
{
    $bases = [];
    $systemTemp = sys_get_temp_dir();
    if ($systemTemp !== '' && @is_dir($systemTemp) && @is_writable($systemTemp)) {
        $bases[] = $systemTemp;
    }
    if (@is_dir($testsDir) && @is_writable($testsDir)) {
        $bases[] = $testsDir;
    }

    foreach ($bases as $base) {
        $dir = rtrim($base, '/\\') . '/.quizz_pdf_' . bin2hex(random_bytes(8));
        if (@mkdir($dir, 0700, true)) {
            @chmod($dir, 0700);
            return $dir;
        }
    }

    return '';
}

/**
 * Recursively remove the temporary working directory.
 */
function pc_remove_dir(string $dir): void
{
    if ($dir === '' || !@is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (@is_dir($path) && !@is_link($path)) {
            pc_remove_dir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}


function get_active_config_name(): string
{
    $activeJsonCandidates = [
        __DIR__ . '/../config_files/active_config.json',
        __DIR__ . '/../active_config.json',
    ];
    foreach ($activeJsonCandidates as $activeJson) {
        if (file_exists($activeJson)) {
            $raw = @file_get_contents($activeJson);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data['active_config'])) {
                    $c = basename((string)$data['active_config']);
                    if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $c) && (
                        file_exists(__DIR__ . '/../config_files/' . $c) || file_exists(__DIR__ . '/../' . $c)
                    )) {
                        return $c;
                    }
                }
            }
        }
    }
    return 'quizz.conf';
}

function get_global_maintenance_status_cfg(): array
{
    $candidates = [
        __DIR__ . '/../config_files/maintenance.json',
        __DIR__ . '/../maintenance.json'
    ];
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

function set_global_maintenance_status_cfg(bool $enabled, string $image = 'UnderConstruction.png'): bool
{
    $confDir = __DIR__ . '/../config_files';
    @mkdir($confDir, 0775, true);
    $data = [
        'maintenance' => $enabled,
        'image' => $image ?: 'UnderConstruction.png',
        'updatedAt' => date('Y-m-d H:i:s')
    ];
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $written = @file_put_contents($confDir . '/maintenance.json', $json, LOCK_EX);
    if ($written !== false) {
        @chmod($confDir . '/maintenance.json', 0664);
    }
    return ($written !== false);
}

function conf_path(string $filename = ''): string
{
    $confDir = __DIR__ . '/../config_files';
    if ($filename !== '') {
        $clean = basename($filename);
        if (!str_ends_with(strtolower($clean), '.conf') && !str_ends_with(strtolower($clean), '.ini')) {
            $clean .= '.conf';
        }
        if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/i', $clean)) {
            $pConfig = $confDir . '/' . $clean;
            $pRoot = __DIR__ . '/../' . $clean;
            if (file_exists($pConfig) && file_exists($pRoot)) {
                return (@filemtime($pRoot) > @filemtime($pConfig)) ? $pRoot : $pConfig;
            }
            if (file_exists($pConfig)) {
                return $pConfig;
            }
            if (file_exists($pRoot)) {
                return $pRoot;
            }
            if (is_dir($confDir)) {
                foreach (glob($confDir . '/*.conf') ?: [] as $cand) {
                    if (strtolower(basename($cand)) === strtolower($clean)) {
                        return $cand;
                    }
                }
            }
            foreach (glob(__DIR__ . '/../*.conf') ?: [] as $cand) {
                if (strtolower(basename($cand)) === strtolower($clean)) {
                    return $cand;
                }
            }
        }
        return '';
    }
    $active = get_active_config_name();
    $pConfig = $confDir . '/' . $active;
    $pRoot = __DIR__ . '/../' . $active;
    if (file_exists($pConfig) && file_exists($pRoot)) {
        return (@filemtime($pRoot) > @filemtime($pConfig)) ? $pRoot : $pConfig;
    }
    if (file_exists($pConfig)) {
        return $pConfig;
    }
    if (file_exists($pRoot)) {
        return $pRoot;
    }
    $pConfDef = $confDir . '/quizz.conf';
    $pRootDef = __DIR__ . '/../quizz.conf';
    if (file_exists($pConfDef) && file_exists($pRootDef)) {
        return (@filemtime($pRootDef) > @filemtime($pConfDef)) ? $pRootDef : $pConfDef;
    }
    if (file_exists($pConfDef)) return $pConfDef;
    if (file_exists($pRootDef)) return $pRootDef;
    $candidates = [
        __DIR__ . '/../questions/quizz.conf',
        __DIR__ . '/quizz.conf',
        __DIR__ . '/../questions.conf',
        __DIR__ . '/../questions/questions.conf',
    ];
    foreach ($candidates as $p) {
        if (file_exists($p)) {
            return $p;
        }
    }
    return $confDir . '/quizz.conf';
}

function summary_path(): string
{
    $candidates = [
        __DIR__ . '/../questions/quizz_summary.txt',
        __DIR__ . '/../quizz_summary.txt',
        __DIR__ . '/quizz_summary.txt'
    ];
    foreach ($candidates as $p) {
        if (file_exists($p)) return $p;
    }
    return is_dir(__DIR__ . '/../questions') ? __DIR__ . '/../questions/quizz_summary.txt' : __DIR__ . '/../quizz_summary.txt';
}

function registry_path(): string
{
    $candidates = [
        __DIR__ . '/../questions/quizz_registry.json',
        __DIR__ . '/../quizz_registry.json',
        __DIR__ . '/../questions/quizz_ip_registry.json',
        __DIR__ . '/../quizz_ip_registry.json'
    ];
    foreach ($candidates as $p) {
        if (file_exists($p)) return $p;
    }
    return is_dir(__DIR__ . '/../questions') ? __DIR__ . '/../questions/quizz_registry.json' : __DIR__ . '/../quizz_registry.json';
}

function extract_quiz_slug(string $identifier = ''): string
{
    if ($identifier === '') {
        $identifier = get_active_config_name();
    }
    $clean = basename($identifier);
    $clean = preg_replace('/\.(conf|ini|txt|json)$/i', '', $clean);
    $clean = preg_replace('/^quizz_stats_?/i', '', $clean);
    $clean = preg_replace('/^stats_?/i', '', $clean);
    $clean = preg_replace('/^quizz_summary_?/i', '', $clean);
    $clean = preg_replace('/^quizz_registry_?/i', '', $clean);
    $clean = preg_replace('/^questions_?/i', '', $clean);
    $slug = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $clean));
    return ($slug === '' || $slug === 'quizz') ? 'quizz' : $slug;
}

function get_quiz_paths(string $identifier = ''): array
{
    $baseDir = dirname(__DIR__);
    $statDir = $baseDir . '/stat';
    if (!is_dir($statDir)) {
        @mkdir($statDir, 0775, true);
    }
    $confDir = $baseDir . '/config_files';
    $targetDir = $statDir;

    $raw = trim($identifier);
    if ($raw === '') {
        $raw = get_active_config_name();
    }
    $clean = basename($raw);

    $confFile = $clean;
    if (!str_ends_with(strtolower($confFile), '.conf') && !str_ends_with(strtolower($confFile), '.ini')) {
        $confFile .= '.conf';
    }

    if (file_exists($confDir . '/' . $confFile)) {
        $confPath = $confDir . '/' . $confFile;
    } elseif (file_exists($baseDir . '/' . $confFile)) {
        $confPath = $baseDir . '/' . $confFile;
    } else {
        $found = false;
        if (is_dir($confDir)) {
            foreach (glob($confDir . '/*.conf') ?: [] as $cand) {
                if (strtolower(basename($cand)) === strtolower($confFile)) {
                    $confFile = basename($cand);
                    $confPath = $cand;
                    $found = true;
                    break;
                }
            }
        }
        if (!$found) {
            foreach (glob($baseDir . '/*.conf') ?: [] as $cand) {
                if (strtolower(basename($cand)) === strtolower($confFile)) {
                    $confFile = basename($cand);
                    $confPath = $cand;
                    $found = true;
                    break;
                }
            }
        }
        if (!$found) {
            $confPath = $confDir . '/' . $confFile;
        }
    }

    $confStem = preg_replace('/\.(conf|ini)$/i', '', $confFile);
    $slug = extract_quiz_slug($confStem);

    // Pliki statystyk mają mieć rozszerzenie .stat, być w formacie JSON i znajdować się w katalogu stat/
    $statsFile = "{$confStem}.stat";
    $statsPath = $statDir . '/' . $statsFile;
    if (!file_exists($statsPath)) {
        if (file_exists($baseDir . '/questions/' . $statsFile)) {
            $statsPath = $baseDir . '/questions/' . $statsFile;
        } elseif (file_exists($baseDir . '/' . $statsFile)) {
            $statsPath = $baseDir . '/' . $statsFile;
        }
    }

    $summaryFile = ($slug === 'quizz') ? 'quizz_summary.txt' : "quizz_summary_{$slug}.txt";
    $registryFile = ($slug === 'quizz') ? 'quizz_registry.json' : "quizz_registry_{$slug}.json";
    $summaryPath = $statDir . '/' . $summaryFile;
    $registryPath = $statDir . '/' . $registryFile;
    if (!file_exists($registryPath)) {
        if (file_exists($baseDir . '/questions/' . $registryFile)) {
            $registryPath = $baseDir . '/questions/' . $registryFile;
        } elseif (file_exists($baseDir . '/' . $registryFile)) {
            $registryPath = $baseDir . '/' . $registryFile;
        }
    }

    return [
        'slug' => $slug,
        'confFile' => $confFile,
        'confPath' => $confPath,
        'summaryFile' => $summaryFile,
        'summaryPath' => $summaryPath,
        'registryFile' => $registryFile,
        'registryPath' => $registryPath,
        'statsFile' => $statsFile,
        'statsPath' => $statsPath,
        'statDir' => $statDir,
    ];
}

function get_quiz_grades_from_conf(string $confPath): array
{
    $defaultGrades = [
        '2.0' => '0',
        '3.0' => '50%',
        '3.5' => '60%',
        '4.0' => '70%',
        '4.5' => '80%',
        '5.0' => '90%'
    ];
    if (!file_exists($confPath)) {
        return $defaultGrades;
    }
    $raw = (string)@file_get_contents($confPath);
    $grades = [];
    $sec = '';
    foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
        $line = trim($line);
        if (!$line || $line[0] === '#' || $line[0] === ';') continue;
        if ($line[0] === '[' && str_ends_with($line, ']')) {
            $sec = strtolower(trim(substr($line, 1, -1)));
            continue;
        }
        if ($sec === 'grades' && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim(preg_replace('/\s+[#;].*$/', '', $v));
            if ($k !== '' && $v !== '') {
                $grades[$k] = $v;
            }
        }
    }
    return !empty($grades) ? $grades : $defaultGrades;
}

function compute_quiz_summary(array $records): array
{
    $totalAttempts = count($records);
    if ($totalAttempts === 0) {
        return [
            'totalAttempts' => 0,
            'uniqueStudents' => 0,
            'uniqueIps' => 0,
            'passedCount' => 0,
            'failedCount' => 0,
            'passRate' => 0.0,
            'averagePoints' => 0.0,
            'maxPoints' => 0.0,
            'averagePercentage' => 0.0,
            'medianPercentage' => 0.0,
            'minPercentage' => 0.0,
            'maxPercentage' => 0.0,
            'averageDurationSeconds' => 0,
            'gradeDistribution' => [
                '2.0' => 0, '3.0' => 0, '3.5' => 0, '4.0' => 0, '4.5' => 0, '5.0' => 0
            ],
            'groupStats' => []
        ];
    }

    $students = [];
    $ips = [];
    $passedCount = 0;
    $pointsArr = [];
    $maxPointsArr = [];
    $percArr = [];
    $durArr = [];
    $gradeDist = ['2.0' => 0, '3.0' => 0, '3.5' => 0, '4.0' => 0, '4.5' => 0, '5.0' => 0];
    $groupData = [];

    foreach ($records as $r) {
        $st = trim((string)($r['studentId'] ?? $r['student'] ?? ''));
        if ($st !== '' && $st !== '-') $students[$st] = true;
        $ip = trim((string)($r['ip'] ?? ''));
        if ($ip !== '') $ips[$ip] = true;

        $p = (bool)($r['passed'] ?? false);
        $grade = (string)($r['grade'] ?? '');
        if ($grade !== '' && $grade !== '-') {
            $gradeDist[$grade] = ($gradeDist[$grade] ?? 0) + 1;
        }
        if ($p || ($grade !== '' && $grade !== '2.0')) {
            $passedCount++;
        }

        if (isset($r['points']) && is_numeric($r['points'])) {
            $pointsArr[] = (float)$r['points'];
        }
        if (isset($r['maxPoints']) && is_numeric($r['maxPoints'])) {
            $maxPointsArr[] = (float)$r['maxPoints'];
        }
        if (isset($r['percentage']) && is_numeric($r['percentage'])) {
            $percArr[] = (float)$r['percentage'];
        }
        if (isset($r['durationSeconds']) && is_numeric($r['durationSeconds'])) {
            $durArr[] = (int)$r['durationSeconds'];
        }

        $grp = trim((string)($r['group'] ?? '-'));
        if ($grp === '') $grp = '-';
        if (!isset($groupData[$grp])) {
            $groupData[$grp] = ['attempts' => 0, 'passed' => 0, 'percentages' => []];
        }
        $groupData[$grp]['attempts']++;
        if ($p || ($grade !== '' && $grade !== '2.0')) {
            $groupData[$grp]['passed']++;
        }
        if (isset($r['percentage']) && is_numeric($r['percentage'])) {
            $groupData[$grp]['percentages'][] = (float)$r['percentage'];
        }
    }

    $failedCount = $totalAttempts - $passedCount;
    $passRate = round(($passedCount / $totalAttempts) * 100, 1);
    $avgPoints = count($pointsArr) > 0 ? round(array_sum($pointsArr) / count($pointsArr), 2) : 0.0;
    $maxPts = count($maxPointsArr) > 0 ? max($maxPointsArr) : (count($pointsArr) > 0 ? max($pointsArr) : 0.0);
    $avgPerc = count($percArr) > 0 ? round(array_sum($percArr) / count($percArr), 1) : 0.0;

    $medianPerc = 0.0;
    $minPerc = 0.0;
    $maxPerc = 0.0;
    if (count($percArr) > 0) {
        sort($percArr);
        $minPerc = $percArr[0];
        $maxPerc = end($percArr);
        $mid = intdiv(count($percArr), 2);
        if (count($percArr) % 2 === 0) {
            $medianPerc = round(($percArr[$mid - 1] + $percArr[$mid]) / 2, 1);
        } else {
            $medianPerc = $percArr[$mid];
        }
    }

    $avgDur = count($durArr) > 0 ? (int)round(array_sum($durArr) / count($durArr)) : 0;

    $groupStats = [];
    foreach ($groupData as $gName => $gInfo) {
        $gAvg = count($gInfo['percentages']) > 0 ? round(array_sum($gInfo['percentages']) / count($gInfo['percentages']), 1) : 0.0;
        $groupStats[$gName] = [
            'attempts' => $gInfo['attempts'],
            'passed' => $gInfo['passed'],
            'passRate' => round(($gInfo['passed'] / $gInfo['attempts']) * 100, 1),
            'averagePercentage' => $gAvg
        ];
    }

    return [
        'totalAttempts' => $totalAttempts,
        'uniqueStudents' => count($students) ?: count($ips),
        'uniqueIps' => count($ips),
        'passedCount' => $passedCount,
        'failedCount' => $failedCount,
        'passRate' => $passRate,
        'averagePoints' => $avgPoints,
        'maxPoints' => $maxPts,
        'averagePercentage' => $avgPerc,
        'medianPercentage' => $medianPerc,
        'minPercentage' => $minPerc,
        'maxPercentage' => $maxPerc,
        'averageDurationSeconds' => $avgDur,
        'gradeDistribution' => $gradeDist,
        'groupStats' => $groupStats
    ];
}

function list_available_quiz_stats(): array
{
    $baseDir = dirname(__DIR__);
    $statDir = $baseDir . '/stat';
    $targetDir = is_dir($statDir) ? $statDir : (is_dir($baseDir . '/questions') ? ($baseDir . '/questions') : $baseDir);
    $activeConf = get_active_config_name();
    $activeSlug = extract_quiz_slug($activeConf);

    $quizzes = [];

    $confFiles = [];
    if (is_dir($baseDir . '/config_files')) {
        foreach (glob($baseDir . '/config_files/*.conf') ?: [] as $cp) {
            $confFiles[basename($cp)] = $cp;
        }
    }
    foreach (glob($baseDir . '/*.conf') ?: [] as $cp) {
        $b = basename($cp);
        if (!isset($confFiles[$b])) {
            $confFiles[$b] = $cp;
        }
    }
    foreach ($confFiles as $fname => $cp) {
        if (str_starts_with($fname, '.')) continue;
        $slug = extract_quiz_slug($fname);
        $paths = get_quiz_paths($slug);
        $quizzes[$slug] = [
            'id' => $slug,
            'slug' => $slug,
            'name' => ucwords(str_replace(['.conf', '_'], ['', ' '], $fname)) . " ({$fname})",
            'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $fname)),
            'configFile' => $fname,
            'statsFile' => $paths['statsFile'],
            'summaryFile' => $paths['summaryFile'],
            'registryFile' => $paths['registryFile'],
            'statsPath' => $paths['statsPath'],
            'summaryPath' => $paths['summaryPath'],
            'registryPath' => $paths['registryPath'],
            'isActive' => ($slug === $activeSlug),
        ];
    }

    // Dedykowane pliki *.stat w katalogu stat/ oraz questions/
    $searchDirs = array_unique(array_filter([$statDir, $baseDir . '/questions', $baseDir], 'is_dir'));
    foreach ($searchDirs as $sDir) {
        foreach (glob($sDir . '/*.stat') ?: [] as $stf) {
            $fname = basename($stf);
            $stem = preg_replace('/\.stat$/i', '', $fname);
            $slug = extract_quiz_slug($stem);
            if (!isset($quizzes[$slug])) {
                $paths = get_quiz_paths($slug);
                $quizzes[$slug] = [
                    'id' => $slug,
                    'slug' => $slug,
                    'name' => ucwords(str_replace(['.conf', '_'], ['', ' '], $stem)) . " ({$fname})",
                    'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $stem)),
                    'configFile' => file_exists($paths['confPath']) ? $paths['confFile'] : "{$stem}.conf",
                    'statsFile' => $fname,
                    'summaryFile' => $paths['summaryFile'],
                    'registryFile' => $paths['registryFile'],
                    'statsPath' => $stf,
                    'summaryPath' => $paths['summaryPath'],
                    'registryPath' => $paths['registryPath'],
                    'isActive' => ($slug === $activeSlug),
                ];
            }
        }
    }

    if (!isset($quizzes['quizz'])) {
        $paths = get_quiz_paths('quizz');
        $quizzes['quizz'] = [
            'id' => 'quizz',
            'slug' => 'quizz',
            'name' => 'Kryptologia (quizz.conf)',
            'subject' => 'Kryptologia',
            'configFile' => 'quizz.conf',
            'statsFile' => $paths['statsFile'],
            'summaryFile' => $paths['summaryFile'],
            'registryFile' => $paths['registryFile'],
            'statsPath' => $paths['statsPath'],
            'summaryPath' => $paths['summaryPath'],
            'registryPath' => $paths['registryPath'],
            'isActive' => ($activeSlug === 'quizz'),
        ];
    }

    // Istniejące pliki JSON statystyk
    foreach ($searchDirs as $sDir) {
        foreach (array_merge(glob($sDir . '/quizz_stats*.json') ?: [], glob($sDir . '/stats_*.json') ?: []) as $stf) {
            $fname = basename($stf);
            $slug = extract_quiz_slug($fname);
            if (!isset($quizzes[$slug])) {
                $paths = get_quiz_paths($slug);
                $quizzes[$slug] = [
                    'id' => $slug,
                    'slug' => $slug,
                    'name' => ucwords(str_replace('_', ' ', $slug)) . " ({$fname})",
                    'subject' => ucwords(str_replace('_', ' ', $slug)),
                    'configFile' => file_exists($paths['confPath']) ? $paths['confFile'] : '',
                    'statsFile' => $fname,
                    'summaryFile' => $paths['summaryFile'],
                    'registryFile' => $paths['registryFile'],
                    'statsPath' => $stf,
                    'summaryPath' => $paths['summaryPath'],
                    'registryPath' => $paths['registryPath'],
                    'isActive' => false,
                ];
            }
        }
    }

    // Istniejące pliki tekstowe
    foreach ([$targetDir, $baseDir] as $sDir) {
        foreach (glob($sDir . '/quizz_summary*.txt') ?: [] as $sf) {
            $fname = basename($sf);
            $slug = extract_quiz_slug($fname);
            if (!isset($quizzes[$slug])) {
                $paths = get_quiz_paths($slug);
                $quizzes[$slug] = [
                    'id' => $slug,
                    'slug' => $slug,
                    'name' => ucwords(str_replace('_', ' ', $slug)) . " ({$fname})",
                    'subject' => ucwords(str_replace('_', ' ', $slug)),
                    'configFile' => file_exists($paths['confPath']) ? $paths['confFile'] : '',
                    'statsFile' => $paths['statsFile'],
                    'summaryFile' => $fname,
                    'registryFile' => $paths['registryFile'],
                    'statsPath' => $paths['statsPath'],
                    'summaryPath' => $sf,
                    'registryPath' => $paths['registryPath'],
                    'isActive' => false,
                ];
            }
        }
    }

    $quizList = [];
    foreach ($quizzes as $item) {
        $recCount = 0;
        $updatedAt = '-';

        if (file_exists($item['statsPath'])) {
            $updatedAt = date('Y-m-d H:i:s', filemtime($item['statsPath']));
            $raw = @file_get_contents($item['statsPath']);
            if ($raw) {
                $js = json_decode($raw, true);
                if (is_array($js)) {
                    if (isset($js['summary']['totalAttempts'])) {
                        $recCount = (int)$js['summary']['totalAttempts'];
                    } elseif (isset($js['records']) && is_array($js['records'])) {
                        $recCount = count($js['records']);
                    }
                }
            }
        } elseif (file_exists($item['summaryPath'])) {
            $updatedAt = date('Y-m-d H:i:s', filemtime($item['summaryPath']));
            $content = (string)@file_get_contents($item['summaryPath']);
            $recs = parse_php_summary($content);
            $recCount = count($recs);
        }

        $item['recordCount'] = $recCount;
        $item['updatedAt'] = $updatedAt;
        unset($item['summaryPath'], $item['registryPath'], $item['statsPath']);
        $quizList[] = $item;
    }

    usort($quizList, function ($a, $b) {
        return ($b['isActive'] <=> $a['isActive']) ?: strcasecmp($a['name'], $b['name']);
    });
    return $quizList;
}

function parse_php_summary(string $content): array
{
    if (trim($content) === '') {
        return [];
    }

    $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
    $blocks = [];
    $current = [];
    foreach ($lines as $line) {
        $current[] = $line;
        if (strpos($line, 'META_SERVER:') !== false) {
            $blocks[] = trim(implode("\n", $current));
            $current = [];
        }
    }
    if (!empty($current) && trim(implode("\n", $current)) !== '') {
        $blocks[] = trim(implode("\n", $current));
    }

    $records = [];
    foreach ($blocks as $idx => $block) {
        $block = trim($block);
        if ($block === '') {
            continue;
        }

        // Pomijaj bloki będące wyłącznie komentarzami (np. nagłówek pliku po resecie bazy)
        $lines = array_filter(array_map('trim', explode("\n", $block)), function($l) { return $l !== ''; });
        $commentOnly = true;
        foreach ($lines as $l) {
            if (strpos($l, '#') !== 0) {
                $commentOnly = false;
                break;
            }
        }
        if ($commentOnly) {
            continue;
        }

        $hasStudent = (bool)preg_match('/^Student\s*:\s*[^\r\n]+/im', $block);
        $hasMeta = strpos($block, 'META_SERVER:') !== false;
        if (!$hasStudent && !$hasMeta) {
            continue;
        }

        $student = 'Student #' . (count($records) + 1);
        if (preg_match('/^Student\s*:\s*([^\r\n]+)/im', $block, $m)) {
            $student = trim($m[1]);
        }

        $album = '-';
        if (preg_match('/^(?:Numer\s+albumu|Album|Nr\s+albumu)\s*:\s*([^\r\n]+)/im', $block, $m)) {
            $album = trim($m[1]);
        }

        $group = '-';
        if (preg_match('/^Grupa\s*:\s*([^\r\n]+)/im', $block, $m)) {
            $group = trim($m[1]);
        }

        $durationSec = null;
        if (preg_match('/^Czas\s+trwania\s*:\s*(\d+)/im', $block, $m)) {
            $durationSec = (int)$m[1];
        }

        $finishedAt = '';
        if (preg_match('/^Data\s+zakończenia\s*:\s*([^\r\n]+)/im', $block, $m)) {
            $finishedAt = trim($m[1]);
        }

        $points = null;
        $maxPoints = null;
        if (preg_match('/^Punkty\s*:\s*([\d.,]+)\s*\/\s*([\d.,]+)/im', $block, $m)) {
            $points = (float)str_replace(',', '.', $m[1]);
            $maxPoints = (float)str_replace(',', '.', $m[2]);
        } elseif (preg_match('/^Punkty\s*:\s*([\d.,]+)/im', $block, $m)) {
            $points = (float)str_replace(',', '.', $m[1]);
            $maxPoints = $points;
        }

        $percentage = null;
        if (preg_match('/^Procent\s*:\s*([\d.,]+)/im', $block, $m)) {
            $percentage = (float)str_replace(',', '.', $m[1]);
        } elseif ($points !== null && $maxPoints !== null && $maxPoints > 0) {
            $percentage = round(($points / $maxPoints) * 100, 1);
        }

        $grade = '3.0';
        if (preg_match('/^Ocena\s*:\s*([\d.,]+)/im', $block, $m)) {
            $grade = str_replace(',', '.', $m[1]);
        } elseif ($percentage !== null) {
            if ($percentage >= 90) $grade = '5.0';
            elseif ($percentage >= 80) $grade = '4.5';
            elseif ($percentage >= 70) $grade = '4.0';
            elseif ($percentage >= 60) $grade = '3.5';
            elseif ($percentage >= 50) $grade = '3.0';
            else $grade = '2.0';
        }

        $passed = ($grade !== '2.0');
        if (stripos($block, '(zaliczony)') !== false) {
            $passed = true;
        } elseif (stripos($block, '(niezaliczony)') !== false) {
            $passed = false;
        }

        $correct = null;
        if (preg_match('/^Poprawne\s*:\s*(\d+)/im', $block, $m)) {
            $correct = (int)$m[1];
        }

        $wrong = null;
        if (preg_match('/^Błędne\s*:\s*(\d+)/im', $block, $m)) {
            $wrong = (int)$m[1];
        }

        $unanswered = null;
        if (preg_match('/^Brak\s+odpowiedzi\s*:\s*(\d+)/im', $block, $m)) {
            $unanswered = (int)$m[1];
        }

        $meta = [];
        if (preg_match('/META_SERVER:\s*(\{.*?\})/s', $block, $m)) {
            $meta = json_decode($m[1], true) ?: [];
        }

        $ip = $meta['ip'] ?? '127.0.0.1';
        if (empty($meta['ip']) && preg_match('/^IP(?:\s+studenta)?\s*:\s*([^\r\n]+)/im', $block, $m)) {
            $ip = trim($m[1]);
        }

        $receivedAt = $meta['receivedAt'] ?? $finishedAt;
        $repeatAttempt = !empty($meta['repeatAttempt']);

        $modules = [];
        if (preg_match_all('/^([A-Za-z0-9_]+)\s*:\s*([\d.,]+)\/([\d.,]+)\s*pkt/m', $block, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $modMatch) {
                $modules[$modMatch[1]] = [
                    'points' => (float)str_replace(',', '.', $modMatch[2]),
                    'maxPoints' => (float)str_replace(',', '.', $modMatch[3])
                ];
            }
        }

        $records[] = [
            'id' => $idx + 1,
            'student' => $student,
            'studentId' => $album,
            'group' => $group,
            'finishedAt' => $finishedAt ?: $receivedAt,
            'receivedAt' => $receivedAt,
            'durationSeconds' => $durationSec,
            'points' => $points,
            'maxPoints' => $maxPoints,
            'percentage' => $percentage,
            'grade' => $grade,
            'passed' => $passed,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'ip' => $ip,
            'repeatAttempt' => $repeatAttempt,
            'modules' => $modules,
            'rawText' => $block
        ];
    }

    return $records;
}

require_once __DIR__ . '/additional_questions_lib.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$rawInput = file_get_contents('php://input');
$decoded = json_decode((string)$rawInput, true);
if (is_array($decoded) && !empty($decoded['lang']) && is_string($decoded['lang'])) {
    I18nManager::setLanguage($decoded['lang']);
}
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ($decoded['action'] ?? '')));

// Obsługa akcji API (zarówno GET jak i POST)
if ($action !== '' || $method === 'GET') {
    // Pobranie stanu globalnego trybu serwisowego (Maintenance Mode dla calego serwisu)
    if ($action === 'get_maintenance' || (is_array($decoded) && (($decoded['action'] ?? '') === 'get_maintenance'))) {
        $st = get_global_maintenance_status_cfg();
        echo json_encode([
            'ok' => true,
            'maintenance' => $st['maintenance'],
            'image' => $st['image'],
            'updatedAt' => $st['updatedAt']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Przelaczenie / zmiana globalnego trybu serwisowego (natychmiastowe, bez zapisu do pliku quizu)
    if ($action === 'toggle_maintenance' || $action === 'set_maintenance' || (is_array($decoded) && in_array($decoded['action'] ?? '', ['toggle_maintenance', 'set_maintenance'], true))) {
        $curr = get_global_maintenance_status_cfg();
        if (isset($decoded['maintenance'])) {
            $next = (bool)$decoded['maintenance'];
        } elseif (isset($_POST['maintenance'])) {
            $next = in_array(strtolower((string)$_POST['maintenance']), ['1', 'true', 'yes', 'on'], true);
        } else {
            $next = !$curr['maintenance'];
        }
        $img = (string)($decoded['image'] ?? $_POST['image'] ?? $curr['image'] ?? 'UnderConstruction.png');
        $success = set_global_maintenance_status_cfg($next, $img);
        echo json_encode([
            'ok' => $success,
            'maintenance' => $next,
            'image' => $img,
            'message' => $next ? __t('api.maint_enabled') : __t('api.maint_disabled'),
            'updatedAt' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'get_stats' || $action === 'get_summary') {
        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        $availableQuizzes = list_available_quiz_stats();
        $activeConf = get_active_config_name();
        $activeSlug = extract_quiz_slug($activeConf);

        if ($targetQuiz === '') {
            $targetQuiz = $activeSlug;
        }

        if (strtolower($targetQuiz) === 'all') {
            $allRecords = [];
            $combinedRegistry = [];
            foreach ($availableQuizzes as $q) {
                $paths = get_quiz_paths($q['slug']);
                $qRecs = [];
                if (file_exists($paths['statsPath'])) {
                    $raw = @file_get_contents($paths['statsPath']);
                    if ($raw) {
                        $js = json_decode($raw, true);
                        if (is_array($js) && isset($js['records']) && is_array($js['records'])) {
                            $qRecs = $js['records'];
                        }
                    }
                }
                if (empty($qRecs) && file_exists($paths['summaryPath'])) {
                    $raw = (string)@file_get_contents($paths['summaryPath']);
                    $qRecs = parse_php_summary($raw);
                }
                foreach ($qRecs as &$r) {
                    $r['quiz'] = $q['slug'];
                    $r['quizName'] = $q['name'];
                    $r['configFile'] = $q['configFile'] ?? '';
                }
                unset($r);
                $allRecords = array_merge($allRecords, $qRecs);

                if (file_exists($paths['registryPath'])) {
                    $regData = json_decode((string)@file_get_contents($paths['registryPath']), true);
                    if (is_array($regData)) {
                        foreach ($regData as $k => $v) {
                            if (!isset($combinedRegistry[$k])) {
                                $combinedRegistry[$k] = $v;
                            }
                        }
                    }
                }
            }

            $summary = compute_quiz_summary($allRecords);
            $aqConfigsByQuiz = [];
            foreach ($availableQuizzes as $q) {
                $qPaths = get_quiz_paths($q['slug']);
                $aqConfigsByQuiz[$q['slug']] = aq_parse_quiz_conf($qPaths['confPath'])['additionalQuestions'];
            }

            echo json_encode([
                'ok' => true,
                'selectedQuiz' => 'all',
                'activeConfig' => $activeConf,
                'availableQuizzes' => $availableQuizzes,
                'records' => $allRecords,
                'summary' => $summary,
                'grades' => get_quiz_grades_from_conf(''),
                'additionalQuestionsConfig' => ['enabled' => false, 'multi' => 0, 'single' => 0, 'open' => 0],
                'additionalQuestionsConfigsByQuiz' => $aqConfigsByQuiz,
                'ipRegistry' => $combinedRegistry,
                'summaryFile' => 'Wszystkie quizy (zbiorcze)',
                'summaryPath' => '',
                'statsFile' => 'Wszystkie pliki statystyk (zbiorczo)',
                'totalRecords' => count($allRecords),
                'updatedAt' => date('Y-m-d H:i:s'),
                'rawSummary' => ''
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $paths = get_quiz_paths($targetQuiz);
        $records = [];
        $summary = [];
        $registry = [];
        $rawSummary = '';

        if (file_exists($paths['statsPath'])) {
            $rawJson = (string)@file_get_contents($paths['statsPath']);
            $statsData = json_decode($rawJson, true);
            if (is_array($statsData)) {
                $records = $statsData['records'] ?? [];
                $summary = $statsData['summary'] ?? [];
                $registry = $statsData['ipRegistry'] ?? [];
            }
        }

        if (empty($records) && file_exists($paths['summaryPath'])) {
            $rawSummary = (string)@file_get_contents($paths['summaryPath']);
            $records = parse_php_summary($rawSummary);
            $rawRegistry = file_exists($paths['registryPath']) ? (string)@file_get_contents($paths['registryPath']) : '{}';
            $registry = json_decode($rawRegistry, true) ?: [];
            $summary = compute_quiz_summary($records);

            $qName = ucwords(str_replace('_', ' ', $targetQuiz));
            foreach ($availableQuizzes as $q) {
                if ($q['slug'] === $paths['slug']) {
                    $qName = $q['name'];
                    break;
                }
            }

            $statsData = [
                'version' => QUIZZ_APP_VERSION,
                'quiz' => $paths['slug'],
                'quizName' => $qName,
                'configFile' => $paths['confFile'],
                'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
                'createdAt' => date('Y-m-d H:i:s'),
                'updatedAt' => date('Y-m-d H:i:s'),
                'summary' => $summary,
                'records' => $records,
                'ipRegistry' => $registry
            ];
            @file_put_contents($paths['statsPath'], json_encode($statsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
            @chmod($paths['statsPath'], 0664);
        }

        if (empty($summary) && !empty($records)) {
            $summary = compute_quiz_summary($records);
        }

        $qName = ucwords(str_replace('_', ' ', $targetQuiz));
        $qConf = $paths['confFile'];
        foreach ($availableQuizzes as $q) {
            if ($q['slug'] === $paths['slug']) {
                $qName = $q['name'];
                $qConf = $q['configFile'] ?? $paths['confFile'];
                break;
            }
        }
        foreach ($records as &$r) {
            $r['quiz'] = $paths['slug'];
            $r['quizName'] = $qName;
            $r['configFile'] = $qConf;
        }
        unset($r);

        $aqConfigsByQuiz = [];
        foreach ($availableQuizzes as $q) {
            $qPaths = get_quiz_paths($q['slug']);
            $aqConfigsByQuiz[$q['slug']] = aq_parse_quiz_conf($qPaths['confPath'])['additionalQuestions'];
        }
        $selectedAqConf = aq_parse_quiz_conf($paths['confPath'])['additionalQuestions'];

        echo json_encode([
            'ok' => true,
            'selectedQuiz' => $paths['slug'],
            'activeConfig' => $activeConf,
            'availableQuizzes' => $availableQuizzes,
            'records' => $records,
            'summary' => $summary,
            'grades' => get_quiz_grades_from_conf($paths['confPath']),
            'additionalQuestionsConfig' => $selectedAqConf,
            'additionalQuestionsConfigsByQuiz' => $aqConfigsByQuiz,
            'ipRegistry' => $registry,
            'totalRecords' => count($records),
            'statsFile' => $paths['statsFile'],
            'summaryFile' => $paths['summaryFile'],
            'summaryPath' => $paths['summaryPath'],
            'updatedAt' => file_exists($paths['statsPath']) ? date('Y-m-d H:i:s', filemtime($paths['statsPath'])) : date('Y-m-d H:i:s'),
            'rawSummary' => $rawSummary
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'get_attempt') {
        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        $recordId = (int)($_GET['id'] ?? 0);
        $fileParam = basename(trim((string)($_GET['file'] ?? '')));
        $baseDir = dirname(__DIR__);
        $statDir = $baseDir . '/stat';

        if ($fileParam !== '' && preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            $p = $statDir . '/' . $fileParam;
            if (file_exists($p)) {
                $raw = @file_get_contents($p);
                $dec = json_decode((string)$raw, true);
                if (is_array($dec)) {
                    $qIdent = $dec['configFile'] ?? ($dec['quiz'] ?? $targetQuiz);
                    $qPaths = get_quiz_paths($qIdent);
                    $dec['grades'] = get_quiz_grades_from_conf($qPaths['confPath']);
                    echo json_encode(['ok' => true, 'attempt' => $dec, 'data' => $dec], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
            }
        }

        if ($targetQuiz === '') {
            $targetQuiz = get_active_config_name();
        }
        $paths = get_quiz_paths($targetQuiz);
        if (file_exists($paths['statsPath'])) {
            $st = json_decode((string)@file_get_contents($paths['statsPath']), true);
            if (is_array($st) && isset($st['records']) && is_array($st['records'])) {
                foreach ($st['records'] as $r) {
                    if (($recordId > 0 && ($r['id'] ?? 0) === $recordId) || ($fileParam !== '' && ($r['attemptFile'] ?? '') === $fileParam)) {
                        if (!empty($r['attemptFile']) && file_exists($statDir . '/' . $r['attemptFile'])) {
                            $raw = @file_get_contents($statDir . '/' . $r['attemptFile']);
                            $dec = json_decode((string)$raw, true);
                            if (is_array($dec)) {
                                $dec['grades'] = get_quiz_grades_from_conf($paths['confPath']);
                                echo json_encode(['ok' => true, 'attempt' => $dec, 'data' => $dec], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                exit;
                            }
                        }
                        $attPayload = [
                            'recordId' => $r['id'] ?? $recordId,
                            'quiz' => $r['quiz'] ?? $paths['slug'],
                            'quizName' => $st['quizName'] ?? $paths['slug'],
                            'configFile' => $st['configFile'] ?? $paths['confFile'],
                            'subject' => $st['subject'] ?? 'Quiz',
                            'student' => [
                                'fullName' => $r['student'] ?? '',
                                'studentId' => $r['studentId'] ?? '',
                                'group' => $r['group'] ?? '',
                                'ip' => $r['ip'] ?? ''
                            ],
                            'test' => $r,
                            'modules' => $r['modules'] ?? [],
                            'questions' => $r['questions'] ?? [],
                            'grades' => get_quiz_grades_from_conf($paths['confPath'])
                        ];
                        echo json_encode([
                            'ok' => true,
                            'attempt' => $attPayload,
                            'data' => $attPayload
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        exit;
                    }
                }
            }
        }

        echo json_encode(['ok' => false, 'error' => __t('api.attempt_not_found')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'draw_additional_questions' || (is_array($decoded) && (($decoded['action'] ?? '') === 'draw_additional_questions'))) {
        $payload = is_array($decoded) ? $decoded : $_GET;
        $res = aq_handle_draw_request($payload, dirname(__DIR__), 'get_quiz_paths');
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'save_additional_questions' || (is_array($decoded) && (($decoded['action'] ?? '') === 'save_additional_questions'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;
        $res = aq_handle_save_request($payload, dirname(__DIR__), 'get_quiz_paths', 'compute_quiz_summary');
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'grade_open_question' || (is_array($decoded) && (($decoded['action'] ?? '') === 'grade_open_question'))) {
        $baseDir = dirname(__DIR__);
        $statDir = $baseDir . '/stat';
        $payload = is_array($decoded) ? $decoded : $_POST;

        $fileParam = basename(trim((string)($payload['file'] ?? $_GET['file'] ?? '')));
        $qIdx = isset($payload['questionIndex']) ? (int)$payload['questionIndex'] : -1;
        $points = isset($payload['points']) ? (float)$payload['points'] : 0.0;
        $maxPoints = isset($payload['maxPoints']) ? (float)$payload['maxPoints'] : 1.0;
        $feedback = trim((string)($payload['feedback'] ?? ''));

        if ($fileParam === '' || !preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            $recId = (int)($payload['recordId'] ?? $payload['id'] ?? 0);
            $qSlug = trim((string)($payload['quiz'] ?? ''));
            if ($recId > 0) {
                $qPaths = get_quiz_paths($qSlug);
                if (file_exists($qPaths['statsPath'])) {
                    $stRaw = @file_get_contents($qPaths['statsPath']);
                    $stDec = json_decode((string)$stRaw, true);
                    if (is_array($stDec) && !empty($stDec['records'])) {
                        foreach ($stDec['records'] as $r) {
                            if (($r['id'] ?? 0) === $recId && !empty($r['attemptFile'])) {
                                $fileParam = basename($r['attemptFile']);
                                break;
                            }
                        }
                    }
                }
            }
        }

        if ($fileParam === '' || !preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_attempt_file')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $filePath = $statDir . '/' . $fileParam;
        if (!file_exists($filePath)) {
            echo json_encode(['ok' => false, 'error' => __t('api.attempt_not_found')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $raw = @file_get_contents($filePath);
        $attempt = json_decode((string)$raw, true);
        if (!is_array($attempt) || !isset($attempt['questions']) || !is_array($attempt['questions'])) {
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_attempt_format')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($qIdx < 0 || $qIdx >= count($attempt['questions'])) {
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_question_index')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Resolve quiz configuration first so per-question maxPoints fallback is accurate
        $qIdent = $attempt['configFile'] ?? ($attempt['quiz'] ?? 'quizz');
        $qPaths = get_quiz_paths($qIdent);
        $confDetails = aq_parse_quiz_conf($qPaths['confPath'], get_quiz_grades_from_conf($qPaths['confPath']));
        $defaultQMax = (float)($confDetails['pointsPerQuestion'] ?? 1.0);
        if ($defaultQMax <= 0) {
            $defaultQMax = 1.0;
        }

        // Update question grade
        $targetQ = &$attempt['questions'][$qIdx];
        $targetQMax = (isset($targetQ['maxPoints']) && is_numeric($targetQ['maxPoints']) && (float)$targetQ['maxPoints'] > 0)
            ? (float)$targetQ['maxPoints']
            : ($maxPoints > 0 ? $maxPoints : $defaultQMax);
        $points = min($targetQMax, max(0.0, $points));
        $targetQ['points'] = $points;
        if (!isset($targetQ['maxPoints']) || (float)$targetQ['maxPoints'] <= 0) {
            $targetQ['maxPoints'] = round($targetQMax, 2);
        }
        $targetQ['checked'] = true;
        $targetQ['isGraded'] = true;
        $targetQ['gradedAt'] = date('Y-m-d H:i:s');
        if ($feedback !== '') {
            $targetQ['feedback'] = $feedback;
        }
        $targetQ['status'] = ($points >= ($targetQMax - 0.001) ? 'correct' : ($points > 0 ? 'partial' : 'wrong'));

        // Recompute total attempt score
        $totalPts = 0.0;
        $maxTotalPts = 0.0;
        $correctCnt = 0;
        $wrongCnt = 0;

        foreach ($attempt['questions'] as $q) {
            $qp = isset($q['points']) ? (float)$q['points'] : 0.0;
            $qm = (isset($q['maxPoints']) && is_numeric($q['maxPoints']) && (float)$q['maxPoints'] > 0) ? (float)$q['maxPoints'] : $defaultQMax;
            $totalPts += $qp;
            $maxTotalPts += $qm;

            if (($q['type'] ?? '') === 'open') {
                if (!empty($q['checked']) || !empty($q['isGraded'])) {
                    if ($qp >= ($qm - 0.001)) {
                        $correctCnt++;
                    } elseif ($qp > 0) {
                        // partial
                    } else {
                        $wrongCnt++;
                    }
                }
            } else {
                if (($q['status'] ?? '') === 'correct' || $qp >= ($qm - 0.001)) {
                    $correctCnt++;
                } else {
                    $wrongCnt++;
                }
            }
        }

        $pct = ($maxTotalPts > 0) ? round(($totalPts / $maxTotalPts) * 100, 1) : 0.0;

        // Rebuild module statistics so manual open-question grading is reflected
        // in the "Test module results" section of the exam sheet.
        $attempt['modules'] = aq_build_module_stats($attempt['questions'], $defaultQMax);

        // Ustalenie oceny
        $gradesScale = $confDetails['grades'];
        $gradeRes = aq_determine_grade($totalPts, $maxTotalPts, $gradesScale);
        $newGrade = $gradeRes['grade'];
        $passed = $gradeRes['passed'];

        if (!isset($attempt['test']) || !is_array($attempt['test'])) {
            $attempt['test'] = [];
        }
        $attempt['test']['points'] = round($totalPts, 2);
        $attempt['test']['maxPoints'] = round($maxTotalPts, 2);
        $attempt['test']['percentage'] = $pct;
        $attempt['test']['grade'] = $newGrade;
        $attempt['test']['passed'] = $passed;
        $attempt['test']['correct'] = $correctCnt;
        $attempt['test']['wrong'] = $wrongCnt;
        if (!empty($attempt['hasAdditionalSession']) && isset($attempt['additionalSession']) && is_array($attempt['additionalSession'])) {
            $attempt['additionalSession']['finalPoints'] = round($totalPts, 2);
            $attempt['additionalSession']['finalMaxPoints'] = round($maxTotalPts, 2);
            $attempt['additionalSession']['finalPercentage'] = $pct;
            $attempt['additionalSession']['finalGrade'] = $newGrade;
            $attempt['additionalSession']['passed'] = $passed;
        }

        // Zapisz attempt json
        @file_put_contents($filePath, json_encode($attempt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($filePath, 0664);

        // Zaktualizuj także statystykę w pliku rejestru jeśli istnieje
        $recordId = (int)($attempt['recordId'] ?? 0);
        if ($recordId > 0 && file_exists($qPaths['statsPath'])) {
            $stRaw = @file_get_contents($qPaths['statsPath']);
            $stDec = json_decode((string)$stRaw, true);
            if (is_array($stDec) && isset($stDec['records']) && is_array($stDec['records'])) {
                foreach ($stDec['records'] as &$rec) {
                    if (($rec['id'] ?? 0) === $recordId || ($rec['attemptFile'] ?? '') === $fileParam) {
                        $rec['points'] = round($totalPts, 2);
                        $rec['maxPoints'] = round($maxTotalPts, 2);
                        $rec['percentage'] = $pct;
                        $rec['grade'] = $newGrade;
                        $rec['passed'] = $passed;
                        $rec['correct'] = $correctCnt;
                        $rec['wrong'] = $wrongCnt;
                        $rec['modules'] = $attempt['modules'];
                        if (!empty($attempt['hasAdditionalSession']) && isset($attempt['additionalSession'])) {
                            $rec['additionalSession'] = $attempt['additionalSession'];
                        }
                        if (isset($rec['questions']) && is_array($rec['questions']) && isset($rec['questions'][$qIdx])) {
                            $rec['questions'][$qIdx]['points'] = $points;
                            $rec['questions'][$qIdx]['maxPoints'] = round($targetQMax, 2);
                            $rec['questions'][$qIdx]['checked'] = true;
                            $rec['questions'][$qIdx]['isGraded'] = true;
                            $rec['questions'][$qIdx]['status'] = ($points >= ($targetQMax - 0.001) ? 'correct' : ($points > 0 ? 'partial' : 'wrong'));
                        }
                        $hasUnch = false;
                        foreach ($attempt['questions'] as $chkQ) {
                            if (($chkQ['type'] ?? '') === 'open' && empty($chkQ['checked']) && empty($chkQ['isGraded'])) {
                                $hasUnch = true;
                                break;
                            }
                        }
                        $rec['hasUncheckedOpen'] = $hasUnch;
                        break;
                    }
                }
                @file_put_contents($qPaths['statsPath'], json_encode($stDec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                @chmod($qPaths['statsPath'], 0664);
            }
        }

        echo json_encode([
            'ok' => true,
            'message' => __t('api.open_grade_saved'),
            'questionIndex' => $qIdx,
            'questionPoints' => $points,
            'totalPoints' => $totalPts,
            'maxTotalPoints' => $maxTotalPts,
            'percentage' => $pct,
            'grade' => $newGrade,
            'passed' => $passed,
            'attempt' => $attempt
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'export_attempt_csv') {
        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        $recordId = (int)($_GET['id'] ?? 0);
        $fileParam = basename(trim((string)($_GET['file'] ?? '')));
        $baseDir = dirname(__DIR__);
        $statDir = $baseDir . '/stat';

        $attemptData = null;
        if ($fileParam !== '' && preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            $p = $statDir . '/' . $fileParam;
            if (file_exists($p)) {
                $attemptData = json_decode((string)@file_get_contents($p), true);
            }
        }

        if (!is_array($attemptData)) {
            if ($targetQuiz === '') $targetQuiz = get_active_config_name();
            $paths = get_quiz_paths($targetQuiz);
            if (file_exists($paths['statsPath'])) {
                $st = json_decode((string)@file_get_contents($paths['statsPath']), true);
                if (is_array($st) && isset($st['records']) && is_array($st['records'])) {
                    foreach ($st['records'] as $r) {
                        if (($recordId > 0 && ($r['id'] ?? 0) === $recordId) || ($fileParam !== '' && ($r['attemptFile'] ?? '') === $fileParam)) {
                            if (!empty($r['attemptFile']) && file_exists($statDir . '/' . $r['attemptFile'])) {
                                $attemptData = json_decode((string)@file_get_contents($statDir . '/' . $r['attemptFile']), true);
                            }
                            if (!is_array($attemptData)) {
                                $attemptData = [
                                    'student' => ['fullName' => $r['student'], 'studentId' => $r['studentId'], 'group' => $r['group']],
                                    'test' => $r,
                                    'questions' => $r['questions'] ?? []
                                ];
                            }
                            break;
                        }
                    }
                }
            }
        }

        if (!is_array($attemptData) || empty($attemptData['questions'])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => __t('api.no_questions_for_attempt')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $studentName = $attemptData['student']['fullName'] ?? 'Student';
        $album = $attemptData['student']['studentId'] ?? '-';
        $cleanName = preg_replace('/[^A-Za-z0-9_-]/', '_', $studentName);
        $cleanAlbum = preg_replace('/[^A-Za-z0-9_-]/', '', $album);
        $csvFilename = "praca_{$cleanName}_{$cleanAlbum}_" . date('Ymd_His') . ".csv";

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $csvFilename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['Nr', 'Modul', 'Poziom', 'Typ', 'Pytanie', 'Odpowiedz_studenta', 'Poprawna_odpowiedz', 'Status', 'Punkty'], ';');

        foreach ($attemptData['questions'] as $q) {
            $isOpen = (($q['type'] ?? '') === 'open') || (!empty($q['modelAnswer']) && empty($q['options']));
            $isGraded = !empty($q['checked']) || !empty($q['isGraded']) || in_array(($q['status'] ?? ''), ['graded', 'checked'], true);

            $studentAns = '';
            if ($isOpen) {
                $studentAns = !empty($q['studentAnswerText']) ? (string)$q['studentAnswerText'] : (!empty($q['studentAnswersText']) ? (is_array($q['studentAnswersText']) ? implode(' | ', $q['studentAnswersText']) : (string)$q['studentAnswersText']) : 'Brak odpowiedzi');
            } else {
                $studentAns = !empty($q['studentAnswersText']) ? (is_array($q['studentAnswersText']) ? implode(' | ', $q['studentAnswersText']) : (string)$q['studentAnswersText']) : 'Brak odpowiedzi';
            }

            $correctAns = '';
            if ($isOpen) {
                $correctAns = !empty($q['modelAnswer']) ? (string)$q['modelAnswer'] : (!empty($q['correctAnswersText']) ? (is_array($q['correctAnswersText']) ? implode(' | ', $q['correctAnswersText']) : (string)$q['correctAnswersText']) : '');
            } else {
                $correctAns = !empty($q['correctAnswersText']) ? (is_array($q['correctAnswersText']) ? implode(' | ', $q['correctAnswersText']) : (string)$q['correctAnswersText']) : '';
            }

            $status = $q['status'] ?? '';
            if ($isOpen && !$isGraded) {
                $status = 'DO_OCENY_RECZNEJ';
            }

            fputcsv($out, [
                $q['number'] ?? '',
                $q['module'] ?? '',
                $q['level'] ?? '',
                $q['type'] ?? ($isOpen ? 'open' : 'single'),
                $q['question'] ?? '',
                $studentAns,
                $correctAns,
                $status,
                isset($q['points']) ? str_replace('.', ',', (string)$q['points']) : '0'
            ], ';');
        }
        fclose($out);
        exit;
    }

    if ($action === 'export_quiz_csv') {
        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        if ($targetQuiz === '') $targetQuiz = get_active_config_name();
        $paths = get_quiz_paths($targetQuiz);

        $records = [];
        if (strtolower($targetQuiz) === 'all') {
            $available = list_available_quiz_stats();
            foreach ($available as $q) {
                $qp = get_quiz_paths($q['slug']);
                if (file_exists($qp['statsPath'])) {
                    $js = json_decode((string)@file_get_contents($qp['statsPath']), true);
                    if (is_array($js) && !empty($js['records'])) {
                        foreach ($js['records'] as $r) {
                            $r['quiz'] = $q['slug'];
                            $records[] = $r;
                        }
                    }
                }
            }
        } elseif (file_exists($paths['statsPath'])) {
            $js = json_decode((string)@file_get_contents($paths['statsPath']), true);
            if (is_array($js) && !empty($js['records'])) {
                $records = $js['records'];
            }
        }

        $csvFilename = 'wyniki_' . ($targetQuiz === 'all' ? 'wszystkie_quizy' : $paths['slug']) . '_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $csvFilename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['Lp', 'Data', 'Student', 'Nr_albumu', 'Grupa', 'Quiz', 'Punkty', 'Max_punktow', 'Procent', 'Ocena', 'Zaliczony', 'Czas_sekundy', 'Poprawne', 'Bledne', 'Brak_odpowiedzi', 'IP', 'Powtorka_IP', 'Plik_pracy'], ';');

        $lp = 1;
        foreach ($records as $r) {
            fputcsv($out, [
                $lp++,
                $r['finishedAt'] ?? ($r['startedAt'] ?? ''),
                $r['student'] ?? '',
                $r['studentId'] ?? '',
                $r['group'] ?? '',
                $r['quiz'] ?? $paths['slug'],
                isset($r['points']) ? str_replace('.', ',', (string)$r['points']) : '',
                isset($r['maxPoints']) ? str_replace('.', ',', (string)$r['maxPoints']) : '',
                isset($r['percentage']) ? str_replace('.', ',', (string)$r['percentage']) . '%' : '',
                $r['grade'] ?? '',
                !empty($r['passed']) ? 'TAK' : 'NIE',
                $r['durationSeconds'] ?? '',
                $r['correct'] ?? '',
                $r['wrong'] ?? '',
                $r['unanswered'] ?? '',
                $r['ip'] ?? '',
                !empty($r['repeatAttempt']) ? 'TAK' : 'NIE',
                $r['attemptFile'] ?? ''
            ], ';');
        }
        fclose($out);
        exit;
    }

    if ($action === 'generate_pdf' || (is_array($decoded) && (($decoded['action'] ?? '') === 'generate_pdf'))) {
        $baseDir = dirname(__DIR__);
        $testsDir = $baseDir . '/tests';
        if (!is_dir($testsDir)) {
            @mkdir($testsDir, 0775, true);
            @chmod($testsDir, 0775);
        }
        if (!is_dir($testsDir) || !is_writable($testsDir)) {
            echo json_encode([
                'ok' => false,
                'error' => __t('api.pdf_tests_not_writable'),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $htmlBody = (string)($_POST['html'] ?? ($decoded['html'] ?? ''));
        if (trim($htmlBody) === '') {
            echo json_encode(['ok' => false, 'error' => __t('api.no_html_for_pdf')]);
            exit;
        }

        $studentName = trim((string)($_POST['student'] ?? ($decoded['student'] ?? 'student')));
        $studentId = trim((string)($_POST['studentId'] ?? ($decoded['studentId'] ?? '')));
        $quizName = trim((string)($_POST['quiz'] ?? ($decoded['quiz'] ?? 'quiz')));
        $customFilename = trim((string)($_POST['filename'] ?? ($decoded['filename'] ?? '')));

        if ($customFilename !== '') {
            $fname = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $customFilename);
        } else {
            $cleanAlbum = preg_replace('/[^a-zA-Z0-9_-]/', '', $studentId ?: 'brak');
            $cleanStudent = preg_replace('/[^a-zA-Z0-9_-]/', '_', $studentName ?: 'student');
            $cleanQuiz = preg_replace('/[^a-zA-Z0-9_-]/', '_', $quizName ?: 'quiz');
            $fname = "praca_{$cleanAlbum}_{$cleanStudent}_{$cleanQuiz}.pdf";
        }

        if (!str_ends_with(strtolower($fname), '.pdf')) {
            $fname .= '.pdf';
        }

        $targetPdf = $testsDir . '/' . $fname;
        $title = "Arkusz egzaminacyjny - " . htmlspecialchars($studentName) . " (" . htmlspecialchars($studentId ?: '-') . ")";

        $fullHtml = <<<HTML
<!DOCTYPE html>
<html lang="pl">
<head>
  <meta charset="UTF-8">
  <title>{$title}</title>
  <style>
    @page {
      size: A4;
      margin: 12mm 15mm 15mm 15mm;
    }
    *, *::before, *::after {
      box-sizing: border-box;
      border-radius: 0 !important;
    }
    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      font-size: 13px;
      line-height: 1.45;
      color: #0f172a;
      background: #ffffff;
      margin: 0;
      padding: 0;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .exam-paper {
      background: #ffffff;
      padding: 0;
      margin: 0;
    }
    .exam-header {
      border-bottom: 2px solid #1e3a8a;
      padding-bottom: 12px;
      margin-bottom: 16px;
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 16px;
    }
    .exam-title {
      font-size: 1.4rem;
      font-weight: 700;
      margin: 0 0 4px 0;
      color: #0f172a;
    }
    .exam-sub {
      font-size: 0.85rem;
      color: #64748b;
    }
    .exam-score-box {
      border: 2px solid #0f172a;
      padding: 8px 16px;
      text-align: center;
      min-width: 150px;
    }
    .score-val {
      font-size: 1.6rem;
      font-weight: 800;
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      line-height: 1.1;
    }
    .score-lbl {
      font-size: 0.75rem;
      font-weight: 600;
      color: #64748b;
      margin-top: 2px;
    }
    .badge {
      display: inline-block;
      padding: 3px 8px;
      font-size: 0.78rem;
      font-weight: 700;
      border: 1px solid transparent;
    }
    .badge-pass { background: #dcfce7; color: #15803d; border-color: #86efac; }
    .badge-fail { background: #fee2e2; color: #b91c1c; border-color: #fca5a5; }
    .badge-grade { font-family: monospace; font-weight: 800; border: 1px solid #0f172a; }
    .badge-grade-20 { background: #fee2e2; color: #991b1b; }
    .badge-grade-30 { background: #ffedd5; color: #9a3412; }
    .badge-grade-35 { background: #fef9c3; color: #854d0e; }
    .badge-grade-40 { background: #ecfccb; color: #3f6212; }
    .badge-grade-45 { background: #dcfce7; color: #166534; }
    .badge-grade-50 { background: #dbeafe; color: #1e40af; }
    .exam-meta-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 10px;
      background: #f8fafc;
      border: 1px solid #cbd5e1;
      padding: 10px;
      margin-bottom: 16px;
    }
    .exam-meta-item label {
      display: block;
      font-size: 0.72rem;
      text-transform: uppercase;
      font-weight: 700;
      color: #64748b;
      margin-bottom: 2px;
    }
    .exam-meta-item div {
      font-size: 0.88rem;
    }
    .exam-modules-summary {
      margin-bottom: 16px;
      border: 1px solid #cbd5e1;
      padding: 8px 12px;
      background: #f8fafc;
    }
    .exam-modules-title {
      font-size: 0.78rem;
      font-weight: 700;
      text-transform: uppercase;
      color: #475569;
      margin-bottom: 6px;
    }
    .exam-modules-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .exam-module-chip {
      background: #ffffff;
      border: 1px solid #cbd5e1;
      padding: 4px 10px;
      font-size: 0.82rem;
    }
    .exam-section-title {
      font-size: 0.92rem;
      font-weight: 700;
      margin-bottom: 10px;
      color: #0f172a;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 4px;
    }
    .exam-section-block {
      break-inside: avoid;
      page-break-inside: avoid;
    }
    .exam-q-box {
      border: 1px solid #cbd5e1;
      padding: 12px;
      margin-bottom: 12px;
      page-break-inside: avoid;
      break-inside: avoid;
    }
    .exam-q-correct { border-left: 4px solid #16a34a; background: #ffffff; }
    .exam-q-partial { border-left: 4px solid #f59e0b; background: #ffffff; }
    .exam-q-wrong { border-left: 4px solid #dc2626; background: #ffffff; }
    .exam-q-open { border-left: 4px solid #7c3aed; background: #ffffff; }
    .exam-q-open.exam-q-unchecked { border-left: 4px solid #dc2626 !important; background: #fffafa !important; }
    .exam-q-open.exam-q-checked { border-left: 4px solid #16a34a !important; background: #fbfdfb !important; }
    .q-badge {
      display: inline-block;
      padding: 2px 7px;
      font-size: 11px;
      font-weight: 700;
      border-radius: 0 !important;
      line-height: 1.3;
    }
    .q-badge-single { background: #e0f2fe !important; color: #0369a1 !important; border: 1px solid #bae6fd !important; }
    .q-badge-multi { background: #fef3c7 !important; color: #b45309 !important; border: 1px solid #fde68a !important; }
    .q-badge-open { background: #ede9fe !important; color: #6d28d9 !important; border: 1px solid #c4b5fd !important; }
    .q-badge-unchecked { background: #fee2e2 !important; color: #b91c1c !important; border: 1px solid #f87171 !important; font-weight: 800; }
    .q-badge-checked { background: #dcfce7 !important; color: #15803d !important; border: 1px solid #86efac !important; font-weight: 700; }
    .no-print { display: none !important; }
    .exam-q-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 6px;
      font-size: 0.85rem;
    }
    .exam-q-text {
      font-weight: 600;
      margin-bottom: 8px;
      font-size: 0.95rem;
      color: #0f172a;
    }
    .exam-q-options {
      display: flex;
      flex-direction: column;
      gap: 5px;
      margin-top: 8px;
    }
    .exam-q-opt {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 6px 10px;
      font-size: 0.88rem;
      border: 1px solid #cbd5e1;
      background: #ffffff;
    }
    .exam-q-opt.opt-selected.opt-correct {
      background: #dcfce7;
      border-color: #86efac;
      font-weight: 600;
    }
    .exam-q-opt.opt-selected.opt-wrong {
      background: #fee2e2;
      border-color: #fca5a5;
      font-weight: 600;
    }
    .exam-q-opt.opt-correct {
      background: #f0fdf4;
      border-color: #86efac;
      font-weight: 600;
    }
    .exam-options-list {
      margin: 6px 0 0 0;
      padding-left: 0;
      list-style: none;
    }
    .exam-opt-item {
      padding: 4px 8px;
      margin-bottom: 3px;
      border: 1px solid transparent;
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 0.88rem;
    }
    .exam-opt-correct {
      background: #f0fdf4;
      border-color: #86efac;
      color: #14532d;
      font-weight: 600;
    }
    .exam-opt-wrong-selected {
      background: #fef2f2;
      border-color: #fca5a5;
      color: #7f1d1d;
    }
    .exam-q-open-box {
      margin-top: 8px;
      padding: 10px;
      background: #f8fafc;
      border: 1px solid #cbd5e1;
    }
    .exam-open-title {
      font-size: 0.8rem;
      font-weight: 700;
      margin-bottom: 4px;
      color: #334155;
    }
    .exam-open-text {
      white-space: pre-wrap;
      font-size: 0.92rem;
      color: #0f172a;
    }
    .exam-paper-page-break {
      page-break-before: always;
      break-before: page;
      height: 0;
      margin: 0;
      padding: 0;
      border: none;
    }
  </style>
</head>
<body>
  {$htmlBody}
</body>
</html>
HTML;

        $workDir = pc_make_temp_dir($testsDir);
        if ($workDir === '') {
            echo json_encode([
                'ok' => false,
                'error' => __t('api.pdf_temp_error'),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $tmpHtml = $workDir . '/paper.html';
        if (@file_put_contents($tmpHtml, $fullHtml) === false) {
            pc_remove_dir($workDir);
            echo json_encode([
                'ok' => false,
                'error' => __t('api.pdf_temp_error'),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $engines = pc_find_pdf_engines();
        if (empty($engines)) {
            // No external HTML-to-PDF engine is available: use the bundled
            // pure-PHP renderer so that "Save PDF on server" still works.
            if (!defined('QUIZZ_PDF_FALLBACK')) {
                define('QUIZZ_PDF_FALLBACK', true);
            }
            require_once __DIR__ . '/pdf_fallback.php';
            $fallback = qpdf_render_html_to_pdf($fullHtml, $targetPdf);
            if (!empty($fallback['ok']) && file_exists($targetPdf) && filesize($targetPdf) > 0) {
                pc_remove_dir($workDir);
                @chmod($targetPdf, 0664);
                echo json_encode([
                    'ok' => true,
                    'filename' => $fname,
                    'path' => 'tests/' . $fname,
                    'url' => 'tests/' . $fname,
                    'downloadUrl' => 'save_config.php?action=download_test_file&file=' . urlencode($fname),
                    'size' => filesize($targetPdf)
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            pc_remove_dir($workDir);
            $fallbackError = isset($fallback['error']) ? (string)$fallback['error'] : '';
            echo json_encode([
                'ok' => false,
                'error' => __t('api.pdf_no_engine') . ($fallbackError !== '' ? ' (' . $fallbackError . ')' : ''),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $logLines = [];
        $lastCode = -1;
        $executionAvailable = true;

        foreach ($engines as $engine) {
            @unlink($targetPdf);
            $command = pc_build_pdf_command($engine, $tmpHtml, $targetPdf, $workDir);
            $out = '';
            $ret = -1;

            if (!pc_exec_command($command, $out, $ret)) {
                $executionAvailable = false;
                break;
            }

            $lastCode = (int)$ret;
            $engineName = basename((string)$engine['path']);
            if (file_exists($targetPdf) && filesize($targetPdf) > 0) {
                pc_remove_dir($workDir);
                @chmod($targetPdf, 0664);
                echo json_encode([
                    'ok' => true,
                    'filename' => $fname,
                    'path' => 'tests/' . $fname,
                    'url' => 'tests/' . $fname,
                    'downloadUrl' => 'save_config.php?action=download_test_file&file=' . urlencode($fname),
                    'size' => filesize($targetPdf)
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $logLines[] = $engineName . ' (exit ' . $ret . '): ' . trim((string)$out);
        }

        pc_remove_dir($workDir);

        // External engines are unavailable or failed: try the bundled pure-PHP
        // renderer before reporting an error.
        if (!defined('QUIZZ_PDF_FALLBACK')) {
            define('QUIZZ_PDF_FALLBACK', true);
        }
        require_once __DIR__ . '/pdf_fallback.php';
        $fallback = qpdf_render_html_to_pdf($fullHtml, $targetPdf);
        if (!empty($fallback['ok']) && file_exists($targetPdf) && filesize($targetPdf) > 0) {
            @chmod($targetPdf, 0664);
            echo json_encode([
                'ok' => true,
                'filename' => $fname,
                'path' => 'tests/' . $fname,
                'url' => 'tests/' . $fname,
                'downloadUrl' => 'save_config.php?action=download_test_file&file=' . urlencode($fname),
                'size' => filesize($targetPdf)
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if (!$executionAvailable) {
            echo json_encode([
                'ok' => false,
                'error' => __t('api.pdf_exec_disabled'),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok' => false,
            'error' => __t('api.pdf_chrome_error', [
                'code' => (string)$lastCode,
                'log' => implode("\n", $logLines),
            ])
        ], JSON_UNESCAPED_UNICODE);
        exit;

    }

    if ($action === 'create_tests_zip' || (is_array($decoded) && (($decoded['action'] ?? '') === 'create_tests_zip'))) {
        $baseDir = dirname(__DIR__);
        $testsDir = $baseDir . '/tests';

        $requestedFiles = null;
        if (isset($_POST['files'])) {
            $rawF = $_POST['files'];
            $requestedFiles = is_array($rawF) ? $rawF : json_decode((string)$rawF, true);
        } elseif (isset($_GET['files'])) {
            $requestedFiles = json_decode((string)$_GET['files'], true);
        } elseif (is_array($decoded) && isset($decoded['files'])) {
            $requestedFiles = $decoded['files'];
        }

        $filesToPack = [];
        if (is_array($requestedFiles) && !empty($requestedFiles)) {
            foreach ($requestedFiles as $rf) {
                $clean = basename(trim((string)$rf));
                if ($clean !== '' && preg_match('/^[a-zA-Z0-9_.-]+\.pdf$/i', $clean)) {
                    $targetPath = $testsDir . '/' . $clean;
                    if (file_exists($targetPath) && is_file($targetPath)) {
                        $filesToPack[] = $clean;
                    }
                }
            }
        } else {
            // Domyślnie pakujemy wyłącznie pojedyncze prace studentów (praca_*.pdf), wykluczając pliki zbiorcze
            foreach (glob($testsDir . '/praca_*.pdf') ?: [] as $fp) {
                $filesToPack[] = basename($fp);
            }
        }

        if (empty($filesToPack)) {
            echo json_encode(['ok' => false, 'error' => __t('api.no_pdf_for_zip')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $zipFilename = 'prace_studentow_' . date('Ymd_His') . '.zip';
        $zipPath = $testsDir . '/' . $zipFilename;

        $packed = false;
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                foreach ($filesToPack as $fn) {
                    $zip->addFile($testsDir . '/' . $fn, $fn);
                }
                $zip->close();
                $packed = (file_exists($zipPath) && filesize($zipPath) > 0);
            }
        }

        if (!$packed) {
            $escapedList = implode(' ', array_map('escapeshellarg', $filesToPack));
            $cmd = 'cd ' . escapeshellarg($testsDir) . ' && zip -j ' . escapeshellarg($zipFilename) . ' ' . $escapedList . ' 2>&1';
            exec($cmd, $out, $ret);
        }

        if (file_exists($zipPath) && filesize($zipPath) > 0) {
            @chmod($zipPath, 0664);
            echo json_encode([
                'ok' => true,
                'filename' => $zipFilename,
                'path' => 'tests/' . $zipFilename,
                'url' => 'tests/' . $zipFilename,
                'downloadUrl' => 'save_config.php?action=download_test_file&file=' . urlencode($zipFilename),
                'count' => count($filesToPack),
                'size' => filesize($zipPath)
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        echo json_encode(['ok' => false, 'error' => __t('api.zip_create_error', ['err' => implode("\n", $out ?? [])])], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'download_test_file' || (is_array($decoded) && (($decoded['action'] ?? '') === 'download_test_file'))) {
        $file = (string)($_GET['file'] ?? $_POST['file'] ?? ($decoded['file'] ?? ''));
        $file = trim(basename($file));
        if ($file === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.(pdf|zip)$/i', $file)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo __t('api.invalid_filename');
            exit;
        }

        $baseDir = dirname(__DIR__);
        $target = $baseDir . '/tests/' . $file;
        if (!file_exists($target) || !is_file($target)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo __t('api.file_not_found') . ': ' . htmlspecialchars($file);
            exit;
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $isInline = (isset($_GET['inline']) && $_GET['inline'] === '1' && $ext === 'pdf');
        $disposition = $isInline ? 'inline' : 'attachment';
        $contentType = ($ext === 'pdf') ? 'application/pdf' : 'application/zip';

        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: ' . $disposition . '; filename="' . $file . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($target));
        if (ob_get_level()) {
            ob_end_clean();
        }
        readfile($target);
        exit;
    }

    if ($action === 'list_tests_pdfs') {
        $baseDir = dirname(__DIR__);
        $testsDir = $baseDir . '/tests';
        $files = [];
        foreach (glob($testsDir . '/*.pdf') ?: [] as $fp) {
            $files[] = [
                'filename' => basename($fp),
                'size' => filesize($fp),
                'mtime' => filemtime($fp),
                'url' => 'tests/' . basename($fp)
            ];
        }
        usort($files, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        echo json_encode(['ok' => true, 'files' => $files, 'count' => count($files)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'reset_stats') {
        $targetQuiz = trim((string)($_GET['quiz'] ?? $_POST['quiz'] ?? ''));
        if ($targetQuiz === '') {
            $decodedInput = json_decode(file_get_contents('php://input'), true);
            if (is_array($decodedInput)) {
                $targetQuiz = trim((string)($decodedInput['quiz'] ?? $decodedInput['target'] ?? ''));
            }
        }

        $baseDir = dirname(__DIR__);
        $statDir = $baseDir . '/stat';

        if (strtolower($targetQuiz) === 'all') {
            foreach (array_unique([$statDir, $baseDir . '/questions', $baseDir]) as $d) {
                if (!is_dir($d)) continue;
                foreach (glob($d . '/*.stat') ?: [] as $stf) {
                    $slug = extract_quiz_slug(basename($stf, '.stat'));
                    $emptyStats = [
                        'version' => QUIZZ_APP_VERSION,
                        'quiz' => $slug,
                        'configFile' => "{$slug}.conf",
                        'subject' => ucwords(str_replace('_', ' ', $slug)),
                        'createdAt' => date('Y-m-d H:i:s'),
                        'updatedAt' => date('Y-m-d H:i:s'),
                        'summary' => compute_quiz_summary([]),
                        'records' => [],
                        'ipRegistry' => []
                    ];
                    @file_put_contents($stf, json_encode($emptyStats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
                    @chmod($stf, 0664);
                }
                foreach (glob($d . '/quizz_registry*.json') ?: [] as $rf) {
                    @file_put_contents($rf, "{}\n", LOCK_EX);
                    @chmod($rf, 0664);
                }
                foreach (glob($d . '/attempt_*.json') ?: [] as $af) {
                    @unlink($af);
                }
            }

            echo json_encode([
                'ok' => true,
                'message' => __t('api.reset_all_done'),
                'target' => 'all',
                'resetAt' => date('Y-m-d H:i:s')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($targetQuiz === '') {
            $targetQuiz = get_active_config_name();
        }

        $paths = get_quiz_paths($targetQuiz);
        $emptyStats = [
            'version' => QUIZZ_APP_VERSION,
            'quiz' => $paths['slug'],
            'configFile' => $paths['confFile'],
            'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
            'createdAt' => date('Y-m-d H:i:s'),
            'updatedAt' => date('Y-m-d H:i:s'),
            'summary' => compute_quiz_summary([]),
            'records' => [],
            'ipRegistry' => []
        ];
        @file_put_contents($paths['statsPath'], json_encode($emptyStats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        @chmod($paths['statsPath'], 0664);
        @file_put_contents($paths['registryPath'], "{}\n", LOCK_EX);
        @chmod($paths['registryPath'], 0664);

        foreach (glob($paths['statDir'] . "/attempt_{$paths['slug']}_*.json") ?: [] as $af) {
            @unlink($af);
        }

        echo json_encode([
            'ok' => true,
            'message' => __t('api.reset_quiz_done', ['slug' => $paths['slug']]),
            'quiz' => $paths['slug'],
            'statsFile' => $paths['statsFile'],
            'resetAt' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_configs') {
        $activeName = get_active_config_name();
        $configs = [];
        $filesMap = [];
        $confDir = __DIR__ . '/../config_files';
        if (is_dir($confDir)) {
            foreach (glob($confDir . '/*.conf') ?: [] as $fp) {
                $filesMap[basename($fp)] = $fp;
            }
        }
        foreach (glob(__DIR__ . '/../*.conf') ?: [] as $fp) {
            $b = basename($fp);
            if (!isset($filesMap[$b])) {
                $filesMap[$b] = $fp;
            }
        }
        $files = array_values($filesMap);
        sort($files);
        foreach ($files as $fp) {
            $base = basename($fp);
            if (str_starts_with($base, '.')) continue;
            $subject = ucwords(str_replace(['.conf', '_'], ['', ' '], $base));
            $title = $subject;
            $version = QUIZZ_APP_VERSION;
            $allowStudent = false;
            $maint = false;
            $quizLocked = false;
            $availableFromRaw = '';
            $availableToRaw = '';
            $maintImg = 'UnderConstruction.png';
            $qCount = 0;
            $totalQuestions = 0;
            $refFiles = [];

            $content = @file_get_contents($fp) ?: '';
            $inFiles = false;
            $moduleQCount = 0;
            foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
                $line = trim($line);
                if (!$line || str_starts_with($line, '#') || str_starts_with($line, ';')) continue;
                if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
                    $sec = strtolower(trim(substr($line, 1, -1)));
                    $inFiles = ($sec === 'files' || $sec === 'open_files' || $sec === 'files_open');
                    continue;
                }
                if ($inFiles && str_contains($line, '=')) {
                    [$k, $v] = explode('=', $line, 2);
                    $qCount += (int)trim(preg_replace('/\s+[#;].*$/', '', $v));
                    $refFiles[] = trim($k);
                } elseif (($sec ?? '') === 'modules' && str_contains($line, '=')) {
                    [$k, $v] = explode('=', $line, 2);
                    $moduleQCount += (int)trim(preg_replace('/\s+[#;].*$/', '', $v));
                } elseif (str_contains($line, '=')) {
                    [$k, $v] = explode('=', $line, 2);
                    $kl = strtolower(trim($k));
                    $vl = trim(preg_replace('/\s+[#;].*$/', '', $v));
                    if ($kl === 'subject') $subject = $vl;
                    elseif ($kl === 'title') $title = $vl;
                    elseif ($kl === 'version') $version = QUIZZ_APP_VERSION;
                    elseif (in_array($kl, ['allow_student_select_config', 'allow_student_config'])) {
                        $allowStudent = in_array(strtolower($vl), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
                    } elseif (in_array($kl, ['maintenance_mode', 'maintenance', 'maintance_mode'])) {
                        $maint = in_array(strtolower($vl), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
                    } elseif (in_array($kl, ['quiz_locked', 'test_locked', 'locked'], true)) {
                        $quizLocked = in_array(strtolower($vl), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
                    } elseif (in_array($kl, ['available_from', 'availability_from', 'date_from', 'start_date', 'valid_from'], true)) {
                        $availableFromRaw = $vl;
                    } elseif (in_array($kl, ['available_to', 'available_until', 'availability_to', 'date_to', 'end_date', 'valid_to', 'valid_until'], true)) {
                        $availableToRaw = $vl;
                    } elseif (in_array($kl, ['maintenance_image', 'maintenance_img', 'maintance_image'])) {
                        $maintImg = $vl;
                    }
                }
            }

            foreach ($refFiles as $rf) {
                $rfBase = basename($rf);
                foreach ([__DIR__ . '/../questions/' . $rfBase, __DIR__ . '/../' . $rfBase] as $targetFile) {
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

            $effectiveQCount = $qCount > 0 ? $qCount : $moduleQCount;
            $availInfo = qe_check_availability(['availableFromRaw' => $availableFromRaw, 'availableToRaw' => $availableToRaw]);
            $configs[] = [
                'filename' => $base,
                'subject' => $subject,
                'title' => $title,
                'version' => $version,
                'allowStudentSelectConfig' => $allowStudent,
                'maintenanceMode' => $maint,
                'quizLocked' => $quizLocked,
                'availableFrom' => $availInfo['availableFrom'],
                'availableTo' => $availInfo['availableTo'],
                'availabilityStatus' => $availInfo['status'],
                'availabilityAllowed' => $availInfo['allowed'],
                'maintenanceImage' => $maintImg,
                'questionCount' => $effectiveQCount,
                'totalQuestions' => $totalQuestions > 0 ? $totalQuestions : $effectiveQCount,
                'size' => @filesize($fp) ?: 0,
                'updatedAt' => date('Y-m-d H:i:s', @filemtime($fp) ?: time()),
                'isActive' => ($base === $activeName)
            ];
        }

        echo json_encode([
            'ok' => true,
            'configs' => $configs,
            'activeConfig' => $activeName
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'get_config') {
        $requested = $_GET['file'] ?? '';
        $path = conf_path($requested);
        if ($path === '' || !file_exists($path)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => __t('api.config_not_found', ['file' => $requested])], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $content = @file_get_contents($path);
        if ($content === false) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => __t('api.config_read_error', ['file' => basename($path)])], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $base = basename($path);
        $activeName = get_active_config_name();
        echo json_encode([
            'ok' => true,
            'filename' => $base,
            'activeConfig' => $activeName,
            'config' => $content
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_images' || $action === 'images') {
        $imgPats = ['*.png', '*.jpg', '*.jpeg', '*.webp', '*.svg', '*.gif'];
        $imgs = [];
        foreach ($imgPats as $p) {
            foreach (glob(__DIR__ . '/../' . $p) ?: [] as $fp) {
                $b = basename($fp);
                if (!in_array($b, $imgs, true)) $imgs[] = $b;
            }
        }
        sort($imgs);
        echo json_encode(['ok' => true, 'images' => $imgs], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'upload_image') {
        $filename = '';
        $rawBytes = null;

        if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
            $filename = basename((string)$_FILES['image']['name']);
            $rawBytes = @file_get_contents($_FILES['image']['tmp_name']);
        } else {
            $input = json_decode(@file_get_contents('php://input') ?: '', true);
            if (is_array($input) && !empty($input['filename'])) {
                $filename = basename((string)$input['filename']);
                $b64 = (string)($input['data'] ?? $input['contentBase64'] ?? '');
                if (str_contains($b64, ',')) {
                    $b64 = explode(',', $b64, 2)[1];
                }
                $rawBytes = base64_decode($b64, true);
            }
        }

        if (!$filename || $rawBytes === false || $rawBytes === null) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __t('api.no_file_or_invalid')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $clean = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __t('api.allowed_image_formats')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $target = __DIR__ . '/../' . $clean;
        $saved = @file_put_contents($target, $rawBytes, LOCK_EX);
        if ($saved === false) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => __t('api.image_save_error')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        @chmod($target, 0664);

        echo json_encode([
            'ok' => true,
            'filename' => $clean,
            'url' => $clean,
            'message' => __t('api.image_saved', ['file' => $clean]),
            'time' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_files') {
        $qdir = __DIR__ . '/../questions';
        $pats = ['*.json', '*.txt', '*.xml'];
        $seen = [];
        $candidates = [];

        foreach ($pats as $p) {
            foreach (glob($qdir . '/' . $p) ?: [] as $fp) {
                $base = basename($fp);
                if (!isset($seen[$base]) && !str_starts_with($base, 'quizz_') && $base !== 'questions_manifest.json' && $base !== 'package.json') {
                    $seen[$base] = true;
                    $candidates[] = $fp;
                }
            }
        }
        natcasesort($candidates);

        $jsonFiles = [];
        $txtFiles = [];
        $xmlFiles = [];

        foreach ($candidates as $fp) {
            $name = basename($fp);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if ($ext === 'json') {
                $cnt = 0;
                $shortName = '';
                $fullName = '';
                $version = '1.0.0';
                $fileDate = date('Y-m-d');
                $language = '';
                $raw = @file_get_contents($fp);
                $isOpen = false;
                if ($raw !== false) {
                    $data = json_decode($raw, true);
                    if (is_array($data)) {
                        $language = (string)($data['language'] ?? $data['lang'] ?? '');
                        $cat = strtolower((string)($data['category'] ?? $data['kind'] ?? $data['rodzaj'] ?? $data['type'] ?? $data['typ'] ?? ''));
                        if (in_array($cat, ['open', 'otwarte', 'otwarty'], true)) {
                            $isOpen = true;
                        }

                        $qList = $data['questions'] ?? $data['pytania'] ?? null;
                        if (is_array($qList)) {
                            $cnt = count($qList);
                            $shortName = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
                            $fullName = (string)($data['full_name'] ?? $data['fullName'] ?? $data['nazwa_pelna'] ?? '');
                            $version = (string)($data['version'] ?? $data['wersja'] ?? '1.0.0');
                            $fileDate = (string)($data['date'] ?? $data['data'] ?? date('Y-m-d'));
                            if (!$isOpen) {
                                foreach ($qList as $pq) {
                                    if (is_array($pq) && ((isset($pq['type']) && $pq['type'] === 'open') || (isset($pq['typ']) && $pq['typ'] === 'open') || (isset($pq['answer']) && !isset($pq['answers'])) || (isset($pq['odpowiedz']) && !isset($pq['odpowiedzi'])))) {
                                        $isOpen = true;
                                        break;
                                    }
                                }
                            }
                        } else {
                            $cnt = count($data);
                        }
                    }
                }
                $language = strtoupper(trim($language));
                $module = $shortName !== '' ? $shortName : $name;
                if ($shortName === '' && preg_match('/^([A-Za-z0-9]+)_/i', $name, $m)) {
                    $module = strtoupper($m[1]);
                }
                $rawLevel = is_array($data ?? null) ? ($data['level'] ?? $data['poziom'] ?? null) : null;
                $levelStr = ($rawLevel !== null && $rawLevel !== '') ? trim(str_replace(',', '.', (string)$rawLevel)) : '';
                $level = (is_numeric($levelStr) && (float)$levelStr >= 0) ? sprintf('%.1f', (float)$levelStr) : '3.0';
                $rawSource = is_array($data ?? null) ? strtolower(trim((string)($data['source'] ?? $data['zrodlo'] ?? ''))) : '';
                $source = in_array($rawSource, ['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'], true) ? 'lectures' : 'exercises';

                $qTypes = aq_detect_file_question_types($fp);
                $isOpen = $qTypes['is_open'];

                $jsonFiles[] = [
                    'name' => $name,
                    'format' => 'json',
                    'module' => $module,
                    'level' => $level,
                    'source' => $source,
                    'language' => $language,
                    'count' => $cnt,
                    'size' => @filesize($fp) ?: 0,
                    'short_name' => $shortName,
                    'full_name' => $fullName,
                    'version' => $version,
                    'date' => $fileDate,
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
            } elseif ($ext === 'txt') {
                $rawTxt = @file_get_contents($fp);
                $txtCount = 0;
                $shortName = '';
                $fullName = $name;
                $version = '1.0.0';
                $fileDate = date('Y-m-d', filemtime($fp));
                $language = '';
                if ($rawTxt !== false) {
                    if (preg_match_all('/^#\s*([^:]+):\s*(.*)$/m', $rawTxt, $mHdrs, PREG_SET_ORDER)) {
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
                    if (!$shortName) {
                        if (preg_match('/^([A-Za-z0-9]+)_/i', $name, $m)) {
                            $shortName = strtoupper($m[1]);
                        } else {
                            $shortName = pathinfo($name, PATHINFO_FILENAME);
                        }
                    }
                    $noComments = preg_replace('/^#.*$/m', '', $rawTxt);
                    $txtCount = count(array_filter(preg_split('/\n\s*\n/', trim($noComments))));
                }
                $language = strtoupper(trim($language));
                $txtTypes = aq_detect_file_question_types($fp);
                $txtFiles[] = [
                    'name' => $name,
                    'format' => 'txt',
                    'module' => $shortName ?: (explode('_', $name)[0] ?? 'TXT'),
                    'level' => '3.0',
                    'language' => $language,
                    'count' => $txtCount,
                    'size' => @filesize($fp) ?: 0,
                    'short_name' => $shortName,
                    'full_name' => $fullName,
                    'version' => $version,
                    'date' => $fileDate,
                    'nazwa_skrocona' => $shortName,
                    'nazwa_pelna' => $fullName,
                    'wersja' => $version,
                    'data' => $fileDate,
                    'is_open' => $txtTypes['is_open'],
                    'has_single' => $txtTypes['has_single'],
                    'has_multi' => $txtTypes['has_multi'],
                    'has_open' => $txtTypes['has_open'],
                    'category' => $txtTypes['category'],
                    'type' => $txtTypes['category'],
                    'typ' => $txtTypes['is_open'] ? 'open' : 'closed'
                ];
            } elseif ($ext === 'xml') {
                $rawXml = @file_get_contents($fp);
                $xmlCount = 0;
                if ($rawXml !== false) {
                    $xmlCount = substr_count($rawXml, '<question type="multichoice"') + substr_count($rawXml, '<question type=\'multichoice\'');
                    if ($xmlCount === 0) {
                        $xmlCount = substr_count($rawXml, '<question');
                    }
                }
                $xmlFiles[] = [
                    'name' => $name,
                    'format' => 'xml',
                    'module' => explode('_', $name)[0] ?? 'XML',
                    'level' => '3.0',
                    'count' => $xmlCount,
                    'size' => @filesize($fp) ?: 0
                ];
            }
        }

        echo json_encode([
            'ok' => true,
            'jsonFiles' => $jsonFiles,
            'txtFiles' => $txtFiles,
            'xmlFiles' => $xmlFiles,
            'count' => count($jsonFiles) + count($txtFiles) + count($xmlFiles)
        ]);
        exit;
    }

    if ($action === 'get_question_file') {
        $file = basename($_GET['file'] ?? '');
        if ($file === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $file)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_filename')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $targets = [
            __DIR__ . '/../questions/' . $file,
            __DIR__ . '/../' . $file,
            __DIR__ . '/' . $file
        ];

        $target = null;
        foreach ($targets as $t) {
            if (is_file($t)) {
                $target = $t;
                break;
            }
        }

        if (!$target) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => __t('api.file_not_found')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (str_ends_with($file, '.json')) {
            header('Content-Type: application/json; charset=utf-8');
        } elseif (str_ends_with($file, '.xml')) {
            header('Content-Type: application/xml; charset=utf-8');
        } else {
            header('Content-Type: text/plain; charset=utf-8');
        }
        readfile($target);
        exit;
    }

    if ($method === 'GET') {
        echo json_encode(['ok' => true, 'message' => __t('api.ready'), 'version' => QUIZZ_APP_VERSION], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Handle POST requests
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 10 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => __t('api.read_error')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded) && !empty($decoded['lang']) && is_string($decoded['lang'])) {
        I18nManager::setLanguage($decoded['lang']);
    }

    // Reset statystyk dla wskazanego lub aktywnego quizu
    if ($action === 'reset_stats' || (is_array($decoded) && (($decoded['action'] ?? '') === 'reset_stats'))) {
        $targetQuiz = trim((string)($decoded['quiz'] ?? $decoded['target'] ?? $_GET['quiz'] ?? $_POST['quiz'] ?? ''));
        if ($targetQuiz === '') {
            $targetQuiz = get_active_config_name();
        }
        $paths = get_quiz_paths($targetQuiz);
        $cleanHeader = "# Rejestr podsumowań testów quizu: {$paths['slug']}\n# Wersja " . QUIZZ_APP_VERSION . " | (c) Igor Brzeżek - NETStudio Sp. z o.o.\n# Wyczyszczono: " . date('Y-m-d H:i:s') . "\n";
        @file_put_contents($paths['summaryPath'], $cleanHeader, LOCK_EX);
        @chmod($paths['summaryPath'], 0664);
        @file_put_contents($paths['registryPath'], "{}\n", LOCK_EX);
        @chmod($paths['registryPath'], 0664);

        $emptyStats = [
            'version' => QUIZZ_APP_VERSION,
            'quiz' => $paths['slug'],
            'configFile' => $paths['confFile'],
            'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
            'createdAt' => date('Y-m-d H:i:s'),
            'updatedAt' => date('Y-m-d H:i:s'),
            'summary' => compute_quiz_summary([]),
            'records' => [],
            'ipRegistry' => []
        ];
        @file_put_contents($paths['statsPath'], json_encode($emptyStats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        @chmod($paths['statsPath'], 0664);

        echo json_encode([
            'ok' => true,
            'message' => __t('api.reset_quiz_done', ['slug' => $paths['confFile'] . ' (' . $paths['statsFile'] . ')']),
            'quiz' => $paths['slug'],
            'configFile' => $paths['confFile'],
            'statsFile' => $paths['statsFile'],
            'summaryFile' => $paths['summaryFile'],
            'registryFile' => $paths['registryFile'],
            'resetAt' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Zapis pliku bazy pytań do katalogu questions/
    if ($action === 'save_question_file' || (is_array($decoded) && isset($decoded['action']) && $decoded['action'] === 'save_question_file') || (is_array($decoded) && isset($decoded['file']) && (isset($decoded['content']) || isset($decoded['nazwa_skrocona']) || isset($decoded['wersja'])))) {
        $rawFile = (string)($decoded['file'] ?? '');
        $filename = basename($rawFile);
        if (!$filename || !preg_match('/^[A-Za-z0-9_.-]+$/', $filename) || (!str_ends_with($filename, '.json') && !str_ends_with($filename, '.txt') && !str_ends_with($filename, '.xml'))) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_q_filename')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $questionsDir = __DIR__ . '/../questions';
        if (!is_dir($questionsDir)) {
            @mkdir($questionsDir, 0775, true);
        }
        $targetPath = $questionsDir . '/' . $filename;
        $count = 0;
        $shortName = trim((string)($decoded['nazwa_skrocona'] ?? $decoded['short_name'] ?? ''));
        $fullName = trim((string)($decoded['nazwa_pelna'] ?? $decoded['full_name'] ?? ''));
        $reqVer = trim((string)($decoded['wersja'] ?? $decoded['version'] ?? ''));
        $forceExact = !empty($decoded['force_exact_version']);
        $newVer = '1.0.0';
        $dateInput = trim((string)($decoded['data'] ?? $decoded['date'] ?? ''));
        $dateVal = $dateInput !== '' ? $dateInput : date('Y-m-d');
        $languageInput = trim((string)($decoded['language'] ?? $decoded['lang'] ?? ''));

        if (str_ends_with($filename, '.json')) {
            $existingData = null;
            if (file_exists($targetPath)) {
                $rawEx = @file_get_contents($targetPath);
                if ($rawEx) $existingData = json_decode($rawEx, true);
            }
            $oldVer = is_array($existingData) ? ($existingData['wersja'] ?? $existingData['version'] ?? '1.0.0') : '1.0.0';
            $oldShort = is_array($existingData) ? ($existingData['nazwa_skrocona'] ?? $existingData['short_name'] ?? '') : '';
            $oldFull = is_array($existingData) ? ($existingData['nazwa_pelna'] ?? $existingData['full_name'] ?? '') : '';
            $oldLevel = is_array($existingData) ? ($existingData['level'] ?? $existingData['poziom'] ?? '3.0') : '3.0';
            $oldSource = is_array($existingData) ? ($existingData['source'] ?? $existingData['zrodlo'] ?? 'exercises') : 'exercises';
            $oldCategory = is_array($existingData) ? ($existingData['category'] ?? $existingData['rodzaj'] ?? '') : '';
            $oldType = is_array($existingData) ? ($existingData['type'] ?? $existingData['typ'] ?? '') : '';
            $oldLanguage = is_array($existingData) ? ($existingData['language'] ?? $existingData['lang'] ?? '') : '';
            $oldQuestions = [];
            if (is_array($existingData)) {
                if (isset($existingData['questions']) && is_array($existingData['questions'])) {
                    $oldQuestions = $existingData['questions'];
                } elseif (isset($existingData['pytania']) && is_array($existingData['pytania'])) {
                    $oldQuestions = $existingData['pytania'];
                } elseif (!empty($existingData) && array_keys($existingData) === range(0, count($existingData) - 1)) {
                    // Legacy bare-list file without a header object.
                    $oldQuestions = $existingData;
                }
            }

            if ($forceExact && $reqVer !== '') {
                $newVer = $reqVer;
            } else {
                $baseVer = $reqVer !== '' ? $reqVer : $oldVer;
                $newVer = bump_version($baseVer);
            }

            if (empty($shortName)) $shortName = $oldShort;
            if (empty($fullName)) $fullName = $oldFull;

            $levelInput = trim((string)($decoded['level'] ?? $decoded['poziom'] ?? ''));
            $sourceInput = trim((string)($decoded['source'] ?? $decoded['zrodlo'] ?? ''));
            $categoryInput = trim((string)($decoded['category'] ?? $decoded['rodzaj'] ?? ''));
            $typeInput = trim((string)($decoded['type'] ?? $decoded['typ'] ?? ''));

            $rawContent = $decoded['content'] ?? null;
            $questions = [];
            if ($rawContent === null) {
                $questions = is_array($oldQuestions) ? $oldQuestions : [];
            } elseif (is_array($rawContent)) {
                if ($levelInput === '') $levelInput = trim((string)($rawContent['level'] ?? $rawContent['poziom'] ?? ''));
                if ($sourceInput === '') $sourceInput = trim((string)($rawContent['source'] ?? $rawContent['zrodlo'] ?? ''));
                if ($categoryInput === '') $categoryInput = trim((string)($rawContent['category'] ?? $rawContent['rodzaj'] ?? ''));
                if ($typeInput === '') $typeInput = trim((string)($rawContent['type'] ?? $rawContent['typ'] ?? ''));
                if ($languageInput === '') $languageInput = trim((string)($rawContent['language'] ?? $rawContent['lang'] ?? ''));
                if (isset($rawContent['questions']) && is_array($rawContent['questions'])) {
                    $questions = $rawContent['questions'];
                    if (empty($shortName) && !empty($rawContent['short_name'])) $shortName = $rawContent['short_name'];
                    elseif (empty($shortName) && !empty($rawContent['nazwa_skrocona'])) $shortName = $rawContent['nazwa_skrocona'];
                    if (empty($fullName) && !empty($rawContent['full_name'])) $fullName = $rawContent['full_name'];
                    elseif (empty($fullName) && !empty($rawContent['nazwa_pelna'])) $fullName = $rawContent['nazwa_pelna'];
                } elseif (isset($rawContent['pytania']) && is_array($rawContent['pytania'])) {
                    $questions = $rawContent['pytania'];
                    if (empty($shortName) && !empty($rawContent['short_name'])) $shortName = $rawContent['short_name'];
                    elseif (empty($shortName) && !empty($rawContent['nazwa_skrocona'])) $shortName = $rawContent['nazwa_skrocona'];
                    if (empty($fullName) && !empty($rawContent['full_name'])) $fullName = $rawContent['full_name'];
                    elseif (empty($fullName) && !empty($rawContent['nazwa_pelna'])) $fullName = $rawContent['nazwa_pelna'];
                } else {
                    $questions = $rawContent;
                }
            } elseif (is_string($rawContent)) {
                $parsedContent = json_decode($rawContent, true);
                if (is_array($parsedContent)) {
                    if ($levelInput === '') $levelInput = trim((string)($parsedContent['level'] ?? $parsedContent['poziom'] ?? ''));
                    if ($sourceInput === '') $sourceInput = trim((string)($parsedContent['source'] ?? $parsedContent['zrodlo'] ?? ''));
                    if ($categoryInput === '') $categoryInput = trim((string)($parsedContent['category'] ?? $parsedContent['rodzaj'] ?? ''));
                    if ($typeInput === '') $typeInput = trim((string)($parsedContent['type'] ?? $parsedContent['typ'] ?? ''));
                    if ($languageInput === '') $languageInput = trim((string)($parsedContent['language'] ?? $parsedContent['lang'] ?? ''));
                    if (isset($parsedContent['questions']) && is_array($parsedContent['questions'])) {
                        $questions = $parsedContent['questions'];
                    } elseif (isset($parsedContent['pytania']) && is_array($parsedContent['pytania'])) {
                        $questions = $parsedContent['pytania'];
                    } else {
                        $questions = $parsedContent;
                    }
                }
            }

            $rawLevelVal = $levelInput !== '' ? $levelInput : (string)$oldLevel;
            $rawLevelNorm = trim(str_replace(',', '.', $rawLevelVal));
            $levelVal = (is_numeric($rawLevelNorm) && (float)$rawLevelNorm >= 0) ? sprintf('%.1f', (float)$rawLevelNorm) : '3.0';
            $rawSourceNorm = strtolower($sourceInput !== '' ? $sourceInput : (string)$oldSource);
            $sourceVal = in_array($rawSourceNorm, ['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'], true) ? 'lectures' : 'exercises';
            $categoryVal = $categoryInput !== '' ? $categoryInput : (string)$oldCategory;
            $typeVal = $typeInput !== '' ? $typeInput : (string)$oldType;
            $allowedLanguages = array_merge(array_keys(I18nManager::$supportedLanguages), ['MULTI']);
            $languageVal = $languageInput !== '' ? strtoupper($languageInput) : strtoupper((string)$oldLanguage);
            if (!in_array($languageVal, $allowedLanguages, true)) {
                $languageVal = '';
            }
            if ($languageVal === '') {
                $langPat = '/_(' . implode('|', array_map(static fn(string $c): string => preg_quote($c, '/'), $allowedLanguages)) . ')(?:[._-]|$)/i';
                $languageVal = preg_match($langPat, $filename, $lm) ? strtoupper($lm[1]) : 'PL';
            }

            if (empty($shortName)) {
                $m = explode('_', $filename);
                $shortName = strtoupper($m[0]);
            }
            if (empty($fullName)) {
                $fullName = "Question set {$shortName}";
            }

            $finalJson = [
                'short_name' => $shortName,
                'full_name' => $fullName,
                'version' => $newVer,
                'date' => $dateVal,
                'level' => $levelVal,
                'source' => $sourceVal,
            ];
            if ($categoryVal !== '') $finalJson['category'] = $categoryVal;
            if ($typeVal !== '') $finalJson['type'] = $typeVal;
            $finalJson['language'] = $languageVal;
            $finalJson['questions'] = $questions;
            $text = json_encode($finalJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
            $count = count($questions);
        } else {
            // Obsługa formatu TXT lub XML
            if (str_ends_with($filename, '.txt') && file_exists($targetPath)) {
                $rawEx = @file_get_contents($targetPath);
                if ($rawEx && preg_match_all('/^#\s*([^:]+):\s*(.*)$/m', $rawEx, $mHdrs, PREG_SET_ORDER)) {
                    foreach ($mHdrs as $h) {
                        $k = function_exists('mb_strtolower') ? mb_strtolower(trim($h[1])) : strtolower(trim($h[1]));
                        $v = trim($h[2]);
                        if (empty($shortName) && (str_contains($k, 'skrócona') || str_contains($k, 'skrocona') || str_contains($k, 'short') || $k === 'kod' || $k === 'code')) $shortName = $v;
                        elseif (empty($fullName) && (str_contains($k, 'pełna') || str_contains($k, 'pelna') || str_contains($k, 'full') || $k === 'nazwa' || $k === 'name' || $k === 'title')) $fullName = $v;
                        elseif ($reqVer === '' && (str_contains($k, 'wersja') || $k === 'version')) $newVer = $v;
                        elseif ($dateInput === '' && (str_contains($k, 'data') || $k === 'date')) $dateVal = $v;
                    }
                }
            }
            if ($reqVer !== '') $newVer = $reqVer;
            $allowedLanguages = array_merge(array_keys(I18nManager::$supportedLanguages), ['MULTI']);
            $languageVal = $languageInput !== '' ? strtoupper($languageInput) : '';
            if (!in_array($languageVal, $allowedLanguages, true)) {
                $languageVal = '';
            }
            if ($languageVal === '') {
                $langPat = '/_(' . implode('|', array_map(static fn(string $c): string => preg_quote($c, '/'), $allowedLanguages)) . ')(?:[._-]|$)/i';
                $languageVal = preg_match($langPat, $filename, $lm) ? strtoupper($lm[1]) : 'PL';
            }
            if (empty($shortName)) {
                $m = explode('_', $filename);
                $shortName = strtoupper($m[0]);
            }
            if (empty($fullName)) {
                $fullName = "Question set {$shortName}";
            }

            $content = $decoded['content'] ?? '';
            if (is_array($content)) {
                $qArr = isset($content['pytania']) && is_array($content['pytania']) ? $content['pytania'] : $content;
                if (!empty($qArr) && is_array(reset($qArr)) && (isset(reset($qArr)['pytanie']) || isset(reset($qArr)['question']))) {
                    $headerLines = [
                        "# Short name: {$shortName}",
                        "# Full name: {$fullName}",
                        "# Version: {$newVer}",
                        "# Date: {$dateVal}",
                        "# Language: {$languageVal}",
                        ""
                    ];
                    $blocks = [];
                    foreach ($qArr as $idx => $q) {
                        $task = $q['numer_zadania'] ?? 1;
                        $qNum = $q['numer_pytania'] ?? ($idx + 1);
                        $qText = trim((string)($q['pytanie'] ?? $q['question'] ?? "Question {$qNum}"));
                        $answers = $q['odpowiedzi'] ?? $q['options'] ?? [];
                        if (!is_array($answers)) $answers = [];
                        $isMulti = ($q['typ'] ?? $q['type'] ?? '') === 'multi' || (isset($q['poprawne_odpowiedzi']) && is_array($q['poprawne_odpowiedzi']) && count($q['poprawne_odpowiedzi']) > 1);
                        $correct = $isMulti ?
                            (array)($q['poprawne_odpowiedzi'] ?? $q['poprawna_odpowiedz'] ?? [0]) :
                            [(int)($q['poprawna_odpowiedz'] ?? 0)];
                        $correct = array_map('intval', $correct);

                        $lines = ["[{$task}]", "({$qNum}){$qText}"];
                        if (!$isMulti) {
                            $corrIdx = $correct[0] ?? 0;
                            $corrText = trim((string)($answers[$corrIdx] ?? $answers[0] ?? ''));
                            if ($corrText !== '') $lines[] = "*{$corrText}";
                            foreach ($answers as $optIdx => $ans) {
                                if ($optIdx === $corrIdx) continue;
                                $ans = trim((string)$ans);
                                if ($ans === '') continue;
                                $lines[] = $ans;
                            }
                        } else {
                            foreach ($answers as $optIdx => $ans) {
                                $ans = trim((string)$ans);
                                if ($ans === '') continue;
                                $isCorr = in_array($optIdx, $correct, true);
                                $lines[] = $isCorr ? "*{$ans}" : $ans;
                            }
                        }
                        $blocks[] = implode("\n", $lines);
                    }
                    $text = implode("\n", $headerLines) . "\n" . implode("\n\n", $blocks) . "\n";
                    $count = count($blocks);
                } else {
                    $text = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
                    $noComments = preg_replace('/^#.*$/m', '', $text);
                    $count = count(array_filter(explode("\n\n", trim($noComments))));
                }
            } else {
                $text = (string)$content;
                if (str_ends_with($filename, '.txt') && !preg_match('/^#\s*(?:nazwa|skr[oó]t|wersja|short|full|version)/im', $text)) {
                    $headerLines = [
                        "# Short name: {$shortName}",
                        "# Full name: {$fullName}",
                        "# Version: {$newVer}",
                        "# Date: {$dateVal}",
                        "# Language: {$languageVal}",
                        ""
                    ];
                    $text = implode("\n", $headerLines) . "\n" . ltrim($text);
                }
                $noComments = preg_replace('/^#.*$/m', '', $text);
                $count = count(array_filter(explode("\n\n", trim($noComments))));
            }
        }

        $written = @file_put_contents($targetPath, $text, LOCK_EX);
        if ($written === false) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => __t('api.q_file_save_error')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        @chmod($targetPath, 0664);

        $rootPath = __DIR__ . '/../' . $filename;
        if (file_exists($rootPath)) {
            @file_put_contents($rootPath, $text, LOCK_EX);
            @chmod($rootPath, 0664);
        }

        echo json_encode([
            'ok' => true,
            'message' => __t('api.q_file_saved', ['file' => $filename]),
            'file' => $filename,
            'path' => "questions/{$filename}",
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $newVer,
            'new_version' => $newVer,
            'version' => $newVer,
            'data' => $dateVal,
            'questionCount' => $count,
            'bytes' => $written,
            'updatedAt' => date('Y-m-d H:i:s')
        ]);
        exit;
    }

    // Ustawienie aktywnej konfiguracji quizu
    if ($action === 'set_active_config' || (is_array($decoded) && (($decoded['action'] ?? '') === 'set_active_config'))) {
        $rawFile = (string)($decoded['filename'] ?? $decoded['file'] ?? $_POST['filename'] ?? '');
        $fname = basename($rawFile);
        if (!str_ends_with($fname, '.conf') && !str_ends_with($fname, '.ini')) {
            $fname .= '.conf';
        }
        if (!preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $fname)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => __t('api.invalid_conf_name')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $confDir = __DIR__ . '/../config_files';
        $target = file_exists($confDir . '/' . $fname) ? ($confDir . '/' . $fname) : (__DIR__ . '/../' . $fname);
        if (!file_exists($target)) {
            $confDirFiles = glob($confDir . '/*.conf') ?: [];
            foreach ($confDirFiles as $cand) {
                if (strtolower(basename($cand)) === strtolower($fname)) {
                    $target = $cand;
                    $fname = basename($cand);
                    break;
                }
            }
            if (!file_exists($target)) {
                $baseFiles = glob(__DIR__ . '/../*.conf') ?: [];
                foreach ($baseFiles as $cand) {
                    if (strtolower(basename($cand)) === strtolower($fname)) {
                        $target = $cand;
                        $fname = basename($cand);
                        break;
                    }
                }
            }
        }
        if (!file_exists($target)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => __t('api.config_not_found', ['file' => $fname])], JSON_UNESCAPED_UNICODE);
            exit;
        }
        @mkdir($confDir, 0775, true);
        $activeJson = $confDir . '/active_config.json';
        @file_put_contents($activeJson, json_encode(['active_config' => $fname, 'updatedAt' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod($activeJson, 0664);

        echo json_encode([
            'ok' => true,
            'activeConfig' => $fname,
            'message' => __t('api.conf_activated', ['file' => $fname]),
            'updatedAt' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $configText = (is_array($decoded) && isset($decoded['config'])) ? (string)$decoded['config'] : $raw;

    if (trim($configText) === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => __t('api.conf_empty')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rawFilename = (string)($decoded['filename'] ?? $decoded['file'] ?? $_POST['filename'] ?? 'quizz.conf');
    $fname = basename($rawFilename);
    if (!str_ends_with($fname, '.conf') && !str_ends_with($fname, '.ini')) {
        $fname .= '.conf';
    }
    if (!preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $fname)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => __t('api.conf_invalid_chars')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Walidacja konfiguracji przed zapisem na serwerze
    $valErrors = [];
    $sec = '';
    $hasTest = false;
    $hasGrades = false;
    $titleVal = '';
    $ptsPerQ = null;
    $timeMin = null;
    $availFromVal = '';
    $availToVal = '';
    foreach (preg_split('/\r\n|\r|\n/', $configText) ?: [] as $line) {
        $line = trim($line);
        if (!$line || str_starts_with($line, '#') || str_starts_with($line, ';')) continue;
        if (str_starts_with($line, '[') && str_ends_with($line, ']')) {
            $sec = strtolower(trim(substr($line, 1, -1)));
            if ($sec === 'test') $hasTest = true;
            if ($sec === 'grades') $hasGrades = true;
            continue;
        }
        if ($sec === 'test' && str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $kl = strtolower(trim($k));
            $vl = trim(preg_replace('/\s+[#;].*$/', '', $v));
            if ($kl === 'title' || $kl === 'subject') {
                if ($vl !== '') $titleVal = $vl;
            } elseif ($kl === 'time_minutes') {
                $timeMin = (int)$vl;
            } elseif ($kl === 'points_per_question') {
                $ptsPerQ = (float)$vl;
            } elseif (in_array($kl, ['available_from', 'availability_from', 'date_from', 'start_date', 'valid_from'], true)) {
                $availFromVal = $vl;
            } elseif (in_array($kl, ['available_to', 'available_until', 'availability_to', 'date_to', 'end_date', 'valid_to', 'valid_until'], true)) {
                $availToVal = $vl;
            }
        }
    }
    if (!$hasTest) {
        $valErrors[] = 'Missing [test] section.';
    } else {
        if ($titleVal === '') {
            $valErrors[] = __t('api.conf_val_no_title');
        }
        if ($timeMin !== null && $timeMin < 0) {
            $valErrors[] = __t('api.conf_val_neg_time');
        }
        if ($ptsPerQ !== null && $ptsPerQ <= 0) {
            $valErrors[] = __t('api.conf_val_pts_gt_zero');
        }
        foreach (qe_validate_availability_strings($availFromVal, $availToVal) as $avErr) {
            $valErrors[] = $avErr;
        }
    }
    if (!$hasGrades) {
        $valErrors[] = 'Missing [grades] section.';
    }
    if (!empty($valErrors)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => __t('api.conf_val_failed', ['errors' => implode(' ', $valErrors)])], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (isset($decoded['setActive'])) {
        $setActive = (bool)$decoded['setActive'];
    } elseif (isset($decoded['is_active'])) {
        $setActive = (bool)$decoded['is_active'];
    } else {
        $setActive = in_array($fname, ['quizz.conf', 'questions.conf'], true);
    }
    $confDir = __DIR__ . '/../config_files';
    @mkdir($confDir, 0775, true);
    $targetPath = $confDir . '/' . $fname;
    $written = @file_put_contents($targetPath, $configText, LOCK_EX);

    if ($written === false) {
        $lastErr = error_get_last();
        $errMsg = $lastErr['message'] ?? 'Permission denied.';
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => __t('api.conf_write_error', ['file' => $fname, 'err' => $errMsg])
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    @chmod($targetPath, 0664);

    if ($setActive) {
        $activeJson = $confDir . '/active_config.json';
        @file_put_contents($activeJson, json_encode(['active_config' => $fname, 'updatedAt' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod($activeJson, 0664);
    }

    echo json_encode([
        'ok' => true,
        'filename' => $fname,
        'activeConfig' => get_active_config_name(),
        'isActive' => ($fname === get_active_config_name()),
        'message' => $setActive ? __t('api.conf_saved_active', ['file' => $fname]) : __t('api.conf_saved', ['file' => $fname]),
        'updatedAt' => date('Y-m-d H:i:s'),
        'bytes' => $written
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

