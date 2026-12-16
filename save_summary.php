<?php
declare(strict_types=1);

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/i18n.php';
I18nManager::init('EN');

/*
 * save_summary.php - endpoint zapisu wyników i konfiguracji quizu z kryptologii.
 * Wersja 0.0.9 | (c) Igor Brzeżek - NETStudio Sp. z o.o.
 *
 * GET  ?action=check_ip     -> zwraca IP klienta i informację o ewentualnej blokadzie
 * GET  ?action=list_files   -> zwraca listę dostępnych plików pytań (*.json, *.txt)
 * GET  ?action=get_config   -> zwraca treść pliku quizz.conf
 * POST ?action=save_config  -> zapisuje nową konfigurację do quizz.conf
 * POST                      -> dopisuje podsumowanie testu do quizz_summary.txt
 */

// ==============================================================================
// Kompatybilność wsteczna z PHP (brak natywnych funkcji string / mbstring)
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

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = 'UTF-8'): string
    {
        $lower = [
            'a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','w','x','y','z',
            'ą','ć','ę','ł','ń','ó','ś','ź','ż',
            'ä','ö','ü','ß','à','á','â','ã','ä','å','æ','ç','è','é','ê','ë','ì','í','î','ï','ð','ñ','ò','ó','ô','õ','ö','ø','ù','ú','û','ü','ý','þ','ÿ',
            'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
            'є','і','ї','ґ'
        ];
        $upper = [
            'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z',
            'Ą','Ć','Ę','Ł','Ń','Ó','Ś','Ź','Ż',
            'Ä','Ö','Ü','SS','À','Á','Â','Ã','Ä','Å','Æ','Ç','È','É','Ê','Ë','Ì','Í','Î','Ï','Ð','Ñ','Ò','Ó','Ô','Õ','Ö','Ø','Ù','Ú','Û','Ü','Ý','Þ','Ÿ',
            'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
            'Є','І','Ї','Ґ'
        ];
        return str_replace($lower, $upper, $string);
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = 'UTF-8'): string
    {
        $upper = [
            'A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z',
            'Ą','Ć','Ę','Ł','Ń','Ó','Ś','Ź','Ż',
            'Ä','Ö','Ü','À','Á','Â','Ã','Ä','Å','Æ','Ç','È','É','Ê','Ë','Ì','Í','Î','Ï','Ð','Ñ','Ò','Ó','Ô','Õ','Ö','Ø','Ù','Ú','Û','Ü','Ý','Þ','Ÿ',
            'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
            'Є','І','Ї','Ґ'
        ];
        $lower = [
            'a','b','c','d','e','f','g','h','i','j','k','l','m','n','o','p','q','r','s','t','u','v','w','x','y','z',
            'ą','ć','ę','ł','ń','ó','ś','ź','ż',
            'ä','ö','ü','à','á','â','ã','ä','å','æ','ç','è','é','ê','ë','ì','í','î','ï','ð','ñ','ò','ó','ô','õ','ö','ø','ù','ú','û','ü','ý','þ','ÿ',
            'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
            'є','і','ї','ґ'
        ];
        return str_replace($upper, $lower, $string);
    }
}

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = 'UTF-8'): int
    {
        if (function_exists('iconv_strlen')) {
            $len = @iconv_strlen($string, $encoding ?? 'UTF-8');
            if ($len !== false) return $len;
        }
        return strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = 'UTF-8'): string
    {
        if (function_exists('iconv_substr')) {
            $sub = @iconv_substr($string, $start, $length ?? 2147483647, $encoding ?? 'UTF-8');
            if ($sub !== false) return $sub;
        }
        return substr($string, $start, $length ?? 2147483647);
    }
}

if (!function_exists('mb_check_encoding')) {
    function mb_check_encoding(?string $value = null, ?string $encoding = 'UTF-8'): bool
    {
        if ($value === null) return true;
        return (bool)preg_match('//u', $value);
    }
}

const MAX_BODY_BYTES = 10 * 1024 * 1024;

function summary_file_path(): string
{
    if (is_dir(__DIR__ . '/stat')) {
        return __DIR__ . '/stat/quizz_summary.txt';
    }
    if (is_dir(__DIR__ . '/questions')) {
        return __DIR__ . '/questions/quizz_summary.txt';
    }
    return __DIR__ . '/quizz_summary.txt';
}

function registry_file_path(): string
{
    $candidates = [
        __DIR__ . '/stat/quizz_registry.json',
        __DIR__ . '/stat/quizz_ip_registry.json',
        __DIR__ . '/questions/quizz_registry.json',
        __DIR__ . '/quizz_registry.json',
        __DIR__ . '/questions/quizz_ip_registry.json',
        __DIR__ . '/quizz_ip_registry.json'
    ];
    foreach ($candidates as $p) {
        if (file_exists($p)) return $p;
    }
    if (is_dir(__DIR__ . '/stat')) {
        return __DIR__ . '/stat/quizz_registry.json';
    }
    if (is_dir(__DIR__ . '/questions')) {
        return __DIR__ . '/questions/quizz_registry.json';
    }
    return __DIR__ . '/quizz_registry.json';
}

function get_active_config_name(): string
{
    $activeJsonCandidates = [
        __DIR__ . '/config_files/active_config.json',
        __DIR__ . '/active_config.json',
    ];
    foreach ($activeJsonCandidates as $activeJson) {
        if (file_exists($activeJson)) {
            $raw = @file_get_contents($activeJson);
            if ($raw) {
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data['active_config'])) {
                    $c = basename((string)$data['active_config']);
                    if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $c) && (
                        file_exists(__DIR__ . '/config_files/' . $c) || file_exists(__DIR__ . '/' . $c)
                    )) {
                        return $c;
                    }
                }
            }
        }
    }
    return 'quizz.conf';
}

function get_global_maintenance_status_summary(): array
{
    $candidates = [
        __DIR__ . '/config_files/maintenance.json',
        __DIR__ . '/maintenance.json'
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

function set_global_maintenance_status_summary(bool $enabled, string $image = 'UnderConstruction.png'): bool
{
    $confDir = __DIR__ . '/config_files';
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
    $baseDir = __DIR__;
    $statDir = $baseDir . '/stat';
    if (!is_dir($statDir)) {
        @mkdir($statDir, 0775, true);
    }
    $targetDir = $statDir;
    $confDir = $baseDir . '/config_files';

    $raw = trim($identifier);
    if ($raw === '') {
        $raw = get_active_config_name();
    }
    $clean = basename($raw);

    $confFile = $clean;
    if (!str_ends_with(strtolower($confFile), '.conf') && !str_ends_with(strtolower($confFile), '.ini')) {
        $confFile .= '.conf';
    }

    $pConf = $confDir . '/' . $confFile;
    $pRoot = $baseDir . '/' . $confFile;
    if (file_exists($pConf) && file_exists($pRoot)) {
        $confPath = (@filemtime($pRoot) > @filemtime($pConf)) ? $pRoot : $pConf;
    } elseif (file_exists($pConf)) {
        $confPath = $pConf;
    } elseif (file_exists($pRoot)) {
        $confPath = $pRoot;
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

function config_file_path(string $filename = ''): string
{
    $confDir = __DIR__ . '/config_files';
    if ($filename !== '') {
        $clean = basename($filename);
        if (!str_ends_with(strtolower($clean), '.conf') && !str_ends_with(strtolower($clean), '.ini')) {
            $clean .= '.conf';
        }
        if (preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/i', $clean)) {
            $pConfig = $confDir . '/' . $clean;
            $pRoot = __DIR__ . '/' . $clean;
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
            foreach (glob(__DIR__ . '/*.conf') ?: [] as $cand) {
                if (strtolower(basename($cand)) === strtolower($clean)) {
                    return $cand;
                }
            }
        }
        return '';
    }
    $active = get_active_config_name();
    $pConfig = $confDir . '/' . $active;
    $pRoot = __DIR__ . '/' . $active;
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
    $pRootDef = __DIR__ . '/quizz.conf';
    if (file_exists($pConfDef) && file_exists($pRootDef)) {
        return (@filemtime($pRootDef) > @filemtime($pConfDef)) ? $pRootDef : $pConfDef;
    }
    if (file_exists($pConfDef)) return $pConfDef;
    if (file_exists($pRootDef)) return $pRootDef;
    if (file_exists(__DIR__ . '/questions/quizz.conf')) {
        return __DIR__ . '/questions/quizz.conf';
    }
    return $confDir . '/quizz.conf';
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'nieznany';
}

function sanitize_student_input(string $val, int $maxLen = 60): string
{
    // 1. Zamiana znaków nowej linii, tabulacji i znaków kontrolnych na spację (ochrona przed CRLF/Log Injection)
    $clean = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', $val) ?? $val;
    // 2. Usunięcie niebezpiecznych znaków HTML, skryptowych i specjalnych (< > " ' ` ; \ { })
    $clean = preg_replace('/[<>"\'`;\\\\{}]/u', '', $clean) ?? $clean;
    // 3. Normalizacja wielokrotnych spacji do pojedynczej i trim
    $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);
    // 4. Neutralizacja CSV Formula Injection na początku tekstu (=, +, -, @)
    $clean = ltrim($clean, "=+-@ \t\r\n");
    if (function_exists('mb_substr')) {
        return mb_substr($clean, 0, $maxLen);
    }
    return substr($clean, 0, $maxLen);
}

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

function read_config($confIdentifier = ''): array
{
    $blockIp = false;
    $blockStudentId = false;
    $uppercaseStudentName = false;
    $maxAttempts = 1;
    $maint = false;
    $quizLocked = false;
    $availableFrom = '';
    $availableTo = '';
    $availableFromRaw = '';
    $availableToRaw = '';
    $maintImg = 'UnderConstruction.png';
    $statsLogging = [
        'save_student_name' => true,
        'save_student_id' => true,
        'save_student_group' => true,
        'save_ip' => true,
        'save_timestamps' => true,
        'save_duration' => true,
        'save_points' => true,
        'save_grade' => true,
        'save_answers_breakdown' => true,
        'save_modules_stats' => true,
        'save_detailed_questions' => true,
        'save_student_answers' => true,
        'save_correct_answers_key' => true,
        'generate_attempt_json' => true,
    ];

    $path = '';
    if (is_string($confIdentifier) && $confIdentifier !== '') {
        if (file_exists($confIdentifier)) {
            $path = $confIdentifier;
        } else {
            $paths = get_quiz_paths($confIdentifier);
            $path = $paths['confPath'];
        }
    }
    if ($path === '' || !file_exists($path)) {
        $path = config_file_path();
    }

    $text = @file_get_contents($path);
    if ($text === false) {
        return [
            'block_repeat_ip' => false,
            'block_repeat_student_id' => false,
            'max_attempts_per_ip' => 1,
            'maintenance_mode' => false,
            'quiz_locked' => false,
            'available_from' => '',
            'available_to' => '',
            'availableFromRaw' => '',
            'availableToRaw' => '',
            'maintenance_image' => 'UnderConstruction.png',
            'stats_logging' => $statsLogging
        ];
    }

    $currentSection = 'main';
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || $line[0] === ';') {
            continue;
        }
        if ($line[0] === '[' && str_ends_with($line, ']')) {
            $currentSection = strtolower(trim(substr($line, 1, -1)));
            continue;
        }
        if (strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $k = strtolower(trim($key));
        $valClean = trim(preg_replace('/\s+[#;].*$/', '', $value) ?? $value);
        $value = strtolower($valClean);
        $valBool = in_array($value, ['1', 'true', 'yes', 'tak', 'on', 'y'], true);

        if ($currentSection === 'stats_logging') {
            $statsLogging[$k] = $valBool;
        } elseif ($currentSection === 'test' || $currentSection === 'main') {
            if ($k === 'block_repeat_ip') {
                $blockIp = $valBool;
            } elseif ($k === 'block_repeat_student_id' || $k === 'block_student_id' || $k === 'block_repeat_album') {
                $blockStudentId = $valBool;
            } elseif (in_array($k, ['max_attempts_per_ip', 'attempts_per_ip', 'max_attempts', 'allowed_attempts_per_ip'], true)) {
                $maxAttempts = max(1, (int) $valClean);
            } elseif ($k === 'maintenance_mode' || $k === 'maintenance' || $k === 'maintance_mode') {
                $maint = $valBool;
            } elseif (in_array($k, ['quiz_locked', 'test_locked', 'locked'], true)) {
                $quizLocked = $valBool;
            } elseif (in_array($k, ['available_from', 'availability_from', 'date_from', 'start_date', 'valid_from'], true)) {
                $availableFromRaw = $valClean;
                $availableFrom = $valClean;
            } elseif (in_array($k, ['available_to', 'available_until', 'availability_to', 'date_to', 'end_date', 'valid_to', 'valid_until'], true)) {
                $availableToRaw = $valClean;
                $availableTo = $valClean;
            } elseif ($k === 'uppercase_student_name' || $k === 'uppercase_name' || $k === 'student_name_uppercase') {
                $uppercaseStudentName = $valBool;
            } elseif (in_array($k, ['maintenance_image', 'maintenance_img', 'maintance_image'], true)) {
                $maintImg = $valClean;
            }
        }
    }

    return [
        'block_repeat_ip' => $blockIp,
        'block_repeat_student_id' => $blockStudentId,
        'uppercase_student_name' => $uppercaseStudentName,
        'max_attempts_per_ip' => $maxAttempts,
        'maintenance_mode' => $maint,
        'quiz_locked' => $quizLocked,
        'available_from' => $availableFrom,
        'available_to' => $availableTo,
        'availableFromRaw' => $availableFromRaw,
        'availableToRaw' => $availableToRaw,
        'maintenance_image' => $maintImg,
        'stats_logging' => $statsLogging
    ];
}

function read_registry($regFile = ''): array
{
    if (is_array($regFile)) {
        $regFile = $regFile['registryPath'] ?? ($regFile['statsPath'] ?? '');
    }
    if ($regFile === '') {
        $regFile = registry_file_path();
    }
    if (str_ends_with(strtolower((string)$regFile), '.stat')) {
        if (file_exists($regFile)) {
            $data = json_decode((string)@file_get_contents($regFile), true);
            if (is_array($data) && isset($data['ipRegistry']) && is_array($data['ipRegistry'])) {
                return $data['ipRegistry'];
            }
        }
        return [];
    }
    $handle = @fopen($regFile, 'c+');
    if ($handle === false) {
        return [];
    }

    if (!flock($handle, LOCK_SH)) {
        fclose($handle);
        return [];
    }

    $raw = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function update_registry(callable $mutator, $regFile = '')
{
    if (is_array($regFile)) {
        $regFile = $regFile['registryPath'] ?? '';
    }
    if ($regFile === '') {
        $regFile = registry_file_path();
    }
    $handle = @fopen($regFile, 'c+');
    if ($handle === false) {
        return null;
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return null;
    }

    $raw = stream_get_contents($handle);
    $data = json_decode($raw !== false ? $raw : '', true);
    if (!is_array($data)) {
        $data = [];
    }

    $result = $mutator($data);

    ftruncate($handle, 0);
    rewind($handle);
    fwrite(
        $handle,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
    );
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    @chmod($regFile, 0664);

    return $result;
}

function active_sessions_file_path(): string
{
    if (is_dir(__DIR__ . '/stat')) {
        return __DIR__ . '/stat/active_sessions.json';
    }
    if (is_dir(__DIR__ . '/questions')) {
        return __DIR__ . '/questions/active_sessions.json';
    }
    return __DIR__ . '/active_sessions.json';
}

function read_active_sessions(int $timeoutSeconds = 90, string $quizFilter = ''): array
{
    $filePath = active_sessions_file_path();
    if (!file_exists($filePath)) {
        return [];
    }

    $handle = @fopen($filePath, 'c+');
    if ($handle === false) {
        return [];
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return [];
    }

    $raw = stream_get_contents($handle);
    $data = json_decode($raw !== false ? $raw : '', true);
    if (!is_array($data)) {
        $data = ['sessions' => []];
    }
    if (!isset($data['sessions']) || !is_array($data['sessions'])) {
        $data['sessions'] = [];
    }

    $now = time();
    $pruned = false;
    $active = [];

    foreach ($data['sessions'] as $sId => $sess) {
        if (!is_array($sess)) {
            unset($data['sessions'][$sId]);
            $pruned = true;
            continue;
        }
        $lastPing = (int)($sess['lastPingAt'] ?? $sess['startedAt'] ?? 0);
        if ($now - $lastPing > $timeoutSeconds) {
            unset($data['sessions'][$sId]);
            $pruned = true;
            continue;
        }
        $active[] = $sess;
    }

    if ($pruned) {
        ftruncate($handle, 0);
        rewind($handle);
        fwrite(
            $handle,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    usort($active, function ($a, $b) {
        return ((int)($b['startedAt'] ?? 0)) <=> ((int)($a['startedAt'] ?? 0));
    });

    if ($quizFilter !== '' && strtolower($quizFilter) !== 'all') {
        $filtered = [];
        $cleanFilter = extract_quiz_slug($quizFilter);
        foreach ($active as $s) {
            $sSlug = extract_quiz_slug((string)($s['quiz'] ?? ''));
            if ($sSlug === $cleanFilter) {
                $filtered[] = $s;
            }
        }
        return $filtered;
    }

    return $active;
}

function update_active_sessions(callable $mutator): array
{
    $filePath = active_sessions_file_path();
    $handle = @fopen($filePath, 'c+');
    if ($handle === false) {
        return [];
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return [];
    }

    $raw = stream_get_contents($handle);
    $data = json_decode($raw !== false ? $raw : '', true);
    if (!is_array($data)) {
        $data = ['sessions' => []];
    }
    if (!isset($data['sessions']) || !is_array($data['sessions'])) {
        $data['sessions'] = [];
    }

    $result = $mutator($data['sessions']);

    $now = time();
    foreach ($data['sessions'] as $sId => $sess) {
        if (!is_array($sess)) {
            unset($data['sessions'][$sId]);
            continue;
        }
        $lastPing = (int)($sess['lastPingAt'] ?? $sess['startedAt'] ?? 0);
        if ($now - $lastPing > 90) {
            unset($data['sessions'][$sId]);
        }
    }

    // Hard limit on the number of "live" sessions (prevents the file from growing without bound).
    $maxSessions = 500;
    if (count($data['sessions']) > $maxSessions) {
        uasort($data['sessions'], function ($a, $b): int {
            return ((int)($b['lastPingAt'] ?? 0)) <=> ((int)($a['lastPingAt'] ?? 0));
        });
        $data['sessions'] = array_slice($data['sessions'], 0, $maxSessions, true);
    }

    $data['updatedAt'] = date('Y-m-d H:i:s');

    ftruncate($handle, 0);
    rewind($handle);
    fwrite(
        $handle,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
    );
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    @chmod($filePath, 0664);

    return is_array($result) ? $result : array_values($data['sessions']);
}

function register_active_session(array $payload): array
{
    $sessionId = sanitize_student_input((string)($payload['sessionId'] ?? ''));
    if ($sessionId === '') {
        $sessionId = 'sess_' . time() . '_' . bin2hex(random_bytes(4));
    }
    $ip = client_ip();
    $quiz = extract_quiz_slug((string)($payload['quiz'] ?? ''));
    $quizName = sanitize_student_input((string)($payload['quizName'] ?? $quiz), 80);
    $studentData = is_array($payload['student'] ?? null) ? $payload['student'] : [];
    $studentName = sanitize_student_input((string)($studentData['fullName'] ?? 'Student'), 80);
    $paths = get_quiz_paths($quiz);
    $cfgObj = read_config($paths['confPath']);
    if (!empty($cfgObj['uppercase_student_name']) && $studentName !== '') {
        $studentName = mb_strtoupper($studentName, 'UTF-8');
    }
    $studentId = sanitize_student_input((string)($studentData['studentId'] ?? '-'), 40);
    $group = sanitize_student_input((string)($studentData['group'] ?? '-'), 40);
    $startedAt = (int)($payload['startedAt'] ?? time());
    if ($startedAt <= 0 || $startedAt > time() + 3600) {
        $startedAt = time();
    }
    $totalQuestions = max(0, (int)($payload['totalQuestions'] ?? 0));
    $timeLimitSeconds = max(0, (int)($payload['timeLimitSeconds'] ?? 0));
    $currentQuestion = max(1, (int)($payload['currentQuestion'] ?? 1));
    $answeredCount = max(0, (int)($payload['answeredCount'] ?? 0));

    $sessionEntry = [
        'sessionId' => $sessionId,
        'quiz' => $quiz,
        'quizName' => $quizName,
        'student' => [
            'fullName' => $studentName,
            'studentId' => $studentId,
            'group' => $group
        ],
        'ip' => $ip,
        'startedAt' => $startedAt,
        'lastPingAt' => time(),
        'totalQuestions' => $totalQuestions,
        'timeLimitSeconds' => $timeLimitSeconds,
        'currentQuestion' => $currentQuestion,
        'answeredCount' => $answeredCount
    ];

    update_active_sessions(function (array &$sessions) use ($sessionId, $sessionEntry) {
        $sessions[$sessionId] = $sessionEntry;
    });

    return $sessionEntry;
}

function ping_active_session(string $sessionId, int $currentQuestion, int $answeredCount): bool
{
    if ($sessionId === '') return false;
    $updated = false;
    update_active_sessions(function (array &$sessions) use ($sessionId, $currentQuestion, $answeredCount, &$updated) {
        if (isset($sessions[$sessionId])) {
            $sessions[$sessionId]['lastPingAt'] = time();
            if ($currentQuestion > 0) {
                $sessions[$sessionId]['currentQuestion'] = $currentQuestion;
            }
            if ($answeredCount >= 0) {
                $sessions[$sessionId]['answeredCount'] = $answeredCount;
            }
            $updated = true;
        }
    });
    return $updated;
}

function remove_active_session(string $sessionId, string $studentId = '', string $ip = ''): bool
{
    $removed = false;
    update_active_sessions(function (array &$sessions) use ($sessionId, $studentId, $ip, &$removed) {
        if ($sessionId !== '' && isset($sessions[$sessionId])) {
            // Verify the caller before removing a specific session, so that a
            // public request cannot end another student's session by guessing
            // the session id.
            $sess = is_array($sessions[$sessionId]) ? $sessions[$sessionId] : [];
            $sIp = (string)($sess['ip'] ?? '');
            $sSid = (string)($sess['student']['studentId'] ?? '');
            $ipOk = ($ip === '' || $sIp === '' || $sIp === $ip);
            $sidOk = ($studentId === '' || $studentId === '-' || $sSid === $studentId);
            if ($ipOk && $sidOk) {
                unset($sessions[$sessionId]);
                $removed = true;
            }
            return;
        }
        if ($studentId !== '' && $studentId !== '-') {
            foreach ($sessions as $sId => $sess) {
                $sStudentId = (string)($sess['student']['studentId'] ?? '');
                $sIp = (string)($sess['ip'] ?? '');
                if ($sStudentId === $studentId && ($ip === '' || $sIp === $ip)) {
                    unset($sessions[$sId]);
                    $removed = true;
                }
            }
        }
    });
    return $removed;
}

function access_payload(string $ip, array $config, array $registry, string $studentId = '', array $paths = []): array
{
    $entry = isset($registry[$ip]) && is_array($registry[$ip]) ? $registry[$ip] : null;
    $blockEnabled = (bool) ($config['block_repeat_ip'] ?? false);
    $blockStudentEnabled = (bool) ($config['block_repeat_student_id'] ?? false);
    $maxAttempts = max(1, (int) ($config['max_attempts_per_ip'] ?? 1));
    $globalMaint = get_global_maintenance_status_summary();
    $maintenance = (bool) $globalMaint['maintenance'];
    $quizLocked = (bool) ($config['quiz_locked'] ?? false);
    $quizLockedMsg = $quizLocked ? __t('api.quiz_locked', [], 'This quiz is currently locked by the instructor and cannot be started.') : null;
    $avail = qe_check_availability($config);
    $availMsg = !$avail['allowed'] ? qe_availability_error_message($avail) : null;
    $maintImage = $globalMaint['image'] ?: 'UnderConstruction.png';
    $attempts = $entry ? (int) ($entry['attempts'] ?? 0) : 0;
    $blocked = $blockEnabled && $attempts >= $maxAttempts;

    $studentBlocked = false;
    $studentMsg = null;
    if ($blockStudentEnabled && $studentId !== '' && $studentId !== '-') {
        // Sprawdź w pliku statystyk dedykowanym dla quizu
        $statsPath = $paths['statsPath'] ?? '';
        if ($statsPath && file_exists($statsPath)) {
            $rawSt = @file_get_contents($statsPath);
            $stJson = json_decode((string)$rawSt, true);
            if (is_array($stJson) && isset($stJson['records']) && is_array($stJson['records'])) {
                foreach ($stJson['records'] as $r) {
                    $rAlbum = (string)($r['studentId'] ?? $r['album'] ?? '');
                    if (strcasecmp($rAlbum, $studentId) === 0) {
                        $studentBlocked = true;
                        break;
                    }
                }
            }
        }
        if (!$studentBlocked && is_array($registry)) {
            foreach ($registry as $regEntry) {
                if (isset($regEntry['album']) && strcasecmp((string)$regEntry['album'], $studentId) === 0) {
                    $studentBlocked = true;
                    break;
                }
                if (isset($regEntry['tests']) && is_array($regEntry['tests'])) {
                    foreach ($regEntry['tests'] as $t) {
                        if (isset($t['album']) && strcasecmp((string)$t['album'], $studentId) === 0) {
                            $studentBlocked = true;
                            break 2;
                        }
                    }
                }
            }
        }
        if ($studentBlocked) {
            $studentMsg = __t('api.student_id_blocked', ['id' => $studentId]);
        }
    }

    $result = [
        'ok' => true,
        'ip' => $ip,
        'studentId' => $studentId,
        'blockRepeatIp' => $blockEnabled,
        'blockRepeatStudentId' => $blockStudentEnabled,
        'maxAttemptsPerIp' => $maxAttempts,
        'blocked' => $blocked || $studentBlocked,
        'ipBlocked' => $blocked,
        'studentBlocked' => $studentBlocked,
        'blockedMessage' => $studentMsg,
        'maintenance' => $maintenance,
        'maintenanceMode' => $maintenance,
        'maintenanceImage' => $maintImage,
        'quizLocked' => $quizLocked,
        'quizLockedMessage' => $quizLockedMsg,
        'availabilityAllowed' => $avail['allowed'],
        'availabilityStatus' => $avail['status'],
        'availableFrom' => $avail['availableFrom'],
        'availableTo' => $avail['availableTo'],
        'availabilityMessage' => $availMsg,
        'allowed' => !$blocked && !$studentBlocked && !$maintenance && !$quizLocked && $avail['allowed'],
        'serverTime' => date('Y-m-d H:i:s'),
        'serverTimeTs' => $avail['serverTimeTs'],
        'attempts' => $attempts,
    ];

    // The last recorded student name and completion time are only relevant to
    // the administration panel. Public callers (e.g. ?action=check_ip) only need
    // the block/maintenance flags, so avoid leaking other students' data.
    if ($entry !== null && is_admin_request()) {
        $result['completedAt'] = $entry['firstCompletedAt'] ?? null;
        $students = $entry['students'] ?? [];
        if (is_array($students) && $students !== []) {
            $result['student'] = (string) end($students);
        }
    }

    return $result;
}

function wildcard_to_regex(string $pattern): string
{
    $special = ['.', '+', '^', '$', '(', ')', '{', '}', '|', '[', ']', '\\'];
    $escaped = '';
    $len = strlen($pattern);
    for ($i = 0; $i < $len; $i++) {
        $ch = $pattern[$i];
        if (in_array($ch, $special, true)) {
            $escaped .= '\\' . $ch;
        } elseif ($ch === '*') {
            $escaped .= '.*';
        } elseif ($ch === '?') {
            $escaped .= '.';
        } elseif ($ch === '-' || $ch === '_') {
            $escaped .= '[-_]';
        } else {
            $escaped .= $ch;
        }
    }
    return '/^' . $escaped . '$/i';
}

function scan_question_files(string $pattern = ''): array
{
    $jsonFiles = [];
    $txtFiles = [];

    $cleanPattern = basename(trim($pattern));
    $candidates = [];
    $searchDirs = [__DIR__ . '/questions', __DIR__];

    if ($cleanPattern !== '') {
        $regex = wildcard_to_regex($cleanPattern);
        $seen = [];
        foreach ($searchDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $entries = scandir($dir) ?: [];
            foreach ($entries as $e) {
                if ($e === '.' || $e === '..' || is_dir($dir . '/' . $e)) {
                    continue;
                }
                if (preg_match($regex, $e) && !isset($seen[$e])) {
                    $seen[$e] = true;
                    $candidates[] = $dir . '/' . $e;
                }
            }
        }
    } else {
        $seen = [];
        $pats = ['*.json', '*.txt'];
        foreach ($searchDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach ($pats as $p) {
                foreach (glob($dir . '/' . $p) ?: [] as $fp) {
                    $base = basename($fp);
                    if (!isset($seen[$base]) && !str_starts_with($base, 'quizz_') && $base !== 'questions_manifest.json' && $base !== 'package.json') {
                        $seen[$base] = true;
                        $candidates[] = $fp;
                    }
                }
            }
        }
    }

    natcasesort($candidates);
    foreach ($candidates as $filePath) {
        $name = basename($filePath);
        if ($name === 'quizz_summary.txt' || $name === 'quizz_ip_registry.json' || str_starts_with($name, 'quizz_')) {
            continue;
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($ext === 'json') {
            $content = @file_get_contents($filePath);
            $cnt = 0;
            $shortName = '';
            $fullName = '';
            $version = '1.0.0';
            $fileDate = date('Y-m-d');
            $language = '';
            $isOpen = false;
            if ($content !== false) {
                $parsed = json_decode($content, true);
                if (is_array($parsed)) {
                    $language = (string)($parsed['language'] ?? $parsed['lang'] ?? '');
                    $cat = strtolower((string)($parsed['category'] ?? $parsed['kind'] ?? $parsed['rodzaj'] ?? $parsed['type'] ?? $parsed['typ'] ?? ''));
                    if (in_array($cat, ['open', 'otwarte', 'otwarty'], true)) {
                        $isOpen = true;
                    }

                    $qList = $parsed['questions'] ?? $parsed['pytania'] ?? null;
                    if (is_array($qList)) {
                        $cnt = count($qList);
                        $shortName = (string)($parsed['short_name'] ?? $parsed['shortName'] ?? $parsed['nazwa_skrocona'] ?? '');
                        $fullName = (string)($parsed['full_name'] ?? $parsed['fullName'] ?? $parsed['nazwa_pelna'] ?? '');
                        $version = (string)($parsed['version'] ?? $parsed['wersja'] ?? '1.0.0');
                        $fileDate = (string)($parsed['date'] ?? $parsed['data'] ?? date('Y-m-d'));
                        if (!$isOpen) {
                            foreach ($qList as $pq) {
                                if (is_array($pq) && ((isset($pq['type']) && $pq['type'] === 'open') || (isset($pq['typ']) && $pq['typ'] === 'open') || (isset($pq['answer']) && !isset($pq['answers'])) || (isset($pq['odpowiedz']) && !isset($pq['odpowiedzi'])))) {
                                    $isOpen = true;
                                    break;
                                }
                            }
                        }
                    } else {
                        $cnt = count($parsed);
                    }
                }
            }
            $language = strtoupper(trim($language));
            $module = $shortName !== '' ? $shortName : $name;
            if ($shortName === '' && preg_match('/^([A-Za-z0-9]+)_/i', $name, $matches)) {
                $module = strtoupper($matches[1]);
            }
            $rawLevel = is_array($parsed ?? null) ? ($parsed['level'] ?? $parsed['poziom'] ?? null) : null;
            $levelStr = ($rawLevel !== null && $rawLevel !== '') ? trim(str_replace(',', '.', (string)$rawLevel)) : '';
            $level = (is_numeric($levelStr) && (float)$levelStr >= 0) ? sprintf('%.1f', (float)$levelStr) : '3.0';
            $rawSource = is_array($parsed ?? null) ? strtolower(trim((string)($parsed['source'] ?? $parsed['zrodlo'] ?? ''))) : '';
            $source = in_array($rawSource, ['l', 'lecture', 'lectures', 'wyklad', 'wyklady', 'wykłady'], true) ? 'lectures' : 'exercises';

            $qTypes = aq_detect_file_question_types($filePath);
            $isOpen = $qTypes['is_open'];

            $jsonFiles[] = [
                'name' => $name,
                'format' => 'json',
                'module' => $module,
                'level' => $level,
                'source' => $source,
                'language' => $language,
                'count' => $cnt,
                'size' => @filesize($filePath) ?: 0,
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
            $content = @file_get_contents($filePath);
            $cnt = 0;
            $shortName = '';
            $fullName = $name;
            $version = '1.0.0';
            $fileDate = date('Y-m-d', filemtime($filePath));
            $language = '';
            if ($content !== false) {
                if (preg_match_all('/^#\s*([^:]+):\s*(.*)$/m', $content, $mHdrs, PREG_SET_ORDER)) {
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
                $noComments = preg_replace('/^#.*$/m', '', $content);
                $blocks = preg_split('/\n\s*\n/', trim($noComments));
                $cnt = $blocks ? count(array_filter($blocks, 'strlen')) : 0;
            }
            $module = $shortName !== '' ? $shortName : $name;
            $level = '3.0';
            $subtype = 'full';
            if (preg_match('/^([A-Za-z0-9]+)_(\d+)_(\d{2})_pytania(?:_(.+))?\.txt$/i', $name, $matches)) {
                if ($shortName === '') $module = strtoupper($matches[1]);
                $level = sprintf('%.1f', (int) $matches[3] / 10);
                $subtype = $matches[4] ?? 'full';
            }

            $language = strtoupper(trim($language));
            $txtTypes = aq_detect_file_question_types($filePath);
            $txtFiles[] = [
                'name' => $name,
                'format' => 'txt',
                'subtype' => $subtype,
                'module' => $module,
                'level' => $level,
                'language' => $language,
                'count' => $cnt,
                'size' => @filesize($filePath) ?: 0,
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
        }
    }

    return [
        'ok' => true,
        'version' => QUIZZ_APP_VERSION,
        'copyright' => '(c) Igor Brzeżek - NETStudio Sp. z o.o.',
        'serverTime' => date('Y-m-d H:i:s'),
        'pattern' => $cleanPattern !== '' ? $cleanPattern : '*pytania*.*',
        'jsonFiles' => $jsonFiles,
        'json_files' => $jsonFiles,
        'txtFiles' => $txtFiles,
        'txt_files' => $txtFiles,
        'totalJsonFiles' => count($jsonFiles),
        'totalTxtFiles' => count($txtFiles),
    ];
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

        $rPoints = (isset($r['points']) && is_numeric($r['points'])) ? (float)$r['points'] : null;
        $rMaxPoints = (isset($r['maxPoints']) && is_numeric($r['maxPoints'])) ? (float)$r['maxPoints'] : null;
        $rPerc = (isset($r['percentage']) && is_numeric($r['percentage'])) ? (float)$r['percentage'] : null;

        // Automatyczny fallback, jeśli punkty lub procenty były null, a są dostępne pytania
        if (($rPoints === null || $rPerc === null) && !empty($r['questions']) && is_array($r['questions'])) {
            $sumPts = 0.0;
            $sumMax = 0.0;
            foreach ($r['questions'] as $qItem) {
                $sumMax += 1.0;
                if (($qItem['status'] ?? '') === 'correct') {
                    $sumPts += (float)($qItem['points'] ?? 1.0);
                }
            }
            if ($sumMax > 0) {
                if ($rPoints === null) $rPoints = $sumPts;
                if ($rMaxPoints === null) $rMaxPoints = $sumMax;
                if ($rPerc === null) $rPerc = round(($rPoints / $rMaxPoints) * 100, 1);
            }
        }

        if ($rPoints !== null) {
            $pointsArr[] = $rPoints;
        }
        if ($rMaxPoints !== null) {
            $maxPointsArr[] = $rMaxPoints;
        }
        if ($rPerc !== null) {
            $percArr[] = $rPerc;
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
        if ($rPerc !== null) {
            $groupData[$grp]['percentages'][] = $rPerc;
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
    $baseDir = __DIR__;
    $statDir = $baseDir . '/stat';
    $targetDir = is_dir($statDir) ? $statDir : (is_dir($baseDir . '/questions') ? ($baseDir . '/questions') : $baseDir);
    $activeConf = get_active_config_name();
    $activeSlug = extract_quiz_slug($activeConf);

    $quizzes = [];

    // 1. Pliki konfiguracyjne *.conf (przeszukiwanie katalogu config_files)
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

    // 2. Dedykowane pliki *.stat w katalogu stat/ oraz questions/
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

    // 3. Domyślny quiz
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

    // 4. Istniejące pliki quizz_stats*.json / stats_*.json w stat/, questions/ i baseDir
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

    // 5. Istniejące pliki quizz_summary*.txt
    foreach ($searchDirs as $sDir) {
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

        // Priorytet: dedykowany plik statystyk JSON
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

        $hasStudent = (bool)preg_match('/^Student\s*:\s*[^\r\n]+/mi', $block);
        $hasMeta = (strpos($block, 'META_SERVER:') !== false);
        if (!$hasStudent && !$hasMeta) {
            continue;
        }

        $student = 'Student #' . (count($records) + 1);
        if (preg_match('/^Student\s*:\s*([^\r\n]+)/mi', $block, $m)) {
            $student = trim($m[1]);
        }

        $album = '-';
        if (preg_match('/^(?:Numer\s+albumu|Album|Nr\s+albumu)\s*:\s*([^\r\n]+)/mi', $block, $m)) {
            $album = trim($m[1]);
        }

        $group = '-';
        if (preg_match('/^Grupa\s*:\s*([^\r\n]+)/mi', $block, $m)) {
            $group = trim($m[1]);
        }

        $durationSec = null;
        if (preg_match('/^Czas\s+trwania\s*:\s*(\d+)/mi', $block, $m)) {
            $durationSec = (int)$m[1];
        }

        $finishedAt = '';
        if (preg_match('/^Data\s+zakończenia\s*:\s*([^\r\n]+)/mi', $block, $m)) {
            $finishedAt = trim($m[1]);
        }

        $points = null;
        $maxPoints = null;
        if (preg_match('/^Punkty\s*:\s*([\d.,]+)\s*\/\s*([\d.,]+)/mi', $block, $m)) {
            $points = (float)str_replace(',', '.', $m[1]);
            $maxPoints = (float)str_replace(',', '.', $m[2]);
        } elseif (preg_match('/^Punkty\s*:\s*([\d.,]+)/mi', $block, $m)) {
            $points = (float)str_replace(',', '.', $m[1]);
            $maxPoints = $points;
        }

        $percentage = null;
        if (preg_match('/^Procent\s*:\s*([\d.,]+)/mi', $block, $m)) {
            $percentage = (float)str_replace(',', '.', $m[1]);
        } elseif ($points !== null && $maxPoints && $maxPoints > 0) {
            $percentage = round(($points / $maxPoints) * 100, 1);
        }

        $grade = '-';
        if (preg_match('/^Ocena\s*:\s*([\d.,]+)/mi', $block, $m)) {
            $grade = str_replace(',', '.', $m[1]);
        } else {
            if ($percentage !== null) {
                if ($percentage >= 90) $grade = '5.0';
                elseif ($percentage >= 80) $grade = '4.5';
                elseif ($percentage >= 70) $grade = '4.0';
                elseif ($percentage >= 60) $grade = '3.5';
                elseif ($percentage >= 50) $grade = '3.0';
                else $grade = '2.0';
            }
        }

        $passed = ($grade !== '2.0');
        if (stripos($block, '(zaliczony)') !== false) {
            $passed = true;
        } elseif (stripos($block, '(niezaliczony)') !== false) {
            $passed = false;
        }

        $correct = null;
        if (preg_match('/^Poprawne\s*:\s*(\d+)/mi', $block, $m)) {
            $correct = (int)$m[1];
        }

        $wrong = null;
        if (preg_match('/^Błędne\s*:\s*(\d+)/mi', $block, $m)) {
            $wrong = (int)$m[1];
        }

        $unanswered = null;
        if (preg_match('/^Brak\s+odpowiedzi\s*:\s*(\d+)/mi', $block, $m)) {
            $unanswered = (int)$m[1];
        }

        $meta = [];
        if (preg_match('/META_SERVER:\s*(\{.*?\})/s', $block, $m)) {
            $meta = json_decode($m[1], true) ?: [];
        }

        $ip = $meta['ip'] ?? '127.0.0.1';
        if (preg_match('/^IP(?:\s+studenta)?\s*:\s*([^\r\n]+)/mi', $block, $m)) {
            $ip = trim($m[1]);
        }
        $receivedAt = $meta['receivedAt'] ?? $finishedAt;
        $repeatAttempt = (bool)($meta['repeatAttempt'] ?? false);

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
            'rawText' => $block
        ];
    }
    return $records;
}

require_once __DIR__ . '/panel/additional_questions_lib.php';
require_once __DIR__ . '/panel/auth.php';
require_once __DIR__ . '/panel/quiz_engine.php';

/**
 * Strips the quiz password from the configuration text before it is sent to the
 * browser. Adds the password_required = yes flag so the interface still shows
 * the password field.
 */
function sanitize_config_for_public(string $text): string
{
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

/**
 * Checks whether the request comes from a signed-in administrator session.
 */
function is_admin_request(): bool
{
    return quiz_admin_is_logged_in();
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$actionRaw = $_GET['action'] ?? '';
$action = is_string($actionRaw) ? $actionRaw : '';
$decoded = null;

// ------------------------------------------------------------- GET ENDPOINTY
if ($method === 'GET') {
    if ($action === 'get_maintenance') {
        $st = get_global_maintenance_status_summary();
        respond([
            'ok' => true,
            'maintenance' => $st['maintenance'],
            'image' => $st['image'],
            'updatedAt' => $st['updatedAt']
        ]);
    }

    if ($action === 'get_active_sessions') {
        quiz_admin_require_api();
        $quiz = trim((string)($_GET['quiz'] ?? ''));
        $sessions = read_active_sessions(90, $quiz);
        respond([
            'ok' => true,
            'count' => count($sessions),
            'sessions' => $sessions,
            'serverTime' => time()
        ]);
    }

    if ($action === 'check_ip' || $action === 'check_student' || $action === 'check_student_id') {
        // check_ip is public (returns the status for the calling IP).
        // check_student/check_student_id reveal whether a given student ID has
        // already submitted the test - restricted to administrators to prevent enumeration.
        if ($action === 'check_student' || $action === 'check_student_id') {
            quiz_admin_require_api();
        }
        $ip = client_ip();
        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        if ($targetQuiz !== '' && !preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $targetQuiz)) {
            $targetQuiz = '';
        }
        $paths = get_quiz_paths($targetQuiz);
        $studentId = sanitize_student_input((string)($_GET['student_id'] ?? $_GET['album'] ?? ''), 30);
        respond(access_payload($ip, read_config($paths['confPath']), read_registry($paths['registryPath']), $studentId, $paths));
    }

    if ($action === 'list_files') {
        quiz_admin_require_api();
        $pattern = trim($_GET['pattern'] ?? '');
        respond(scan_question_files($pattern));
    }

    if ($action === 'get_question_file') {
        quiz_admin_require_api();
        $globalMaint = get_global_maintenance_status_summary();
        if (!empty($globalMaint['maintenance'])) {
            respond(['ok' => false, 'error' => __t('api.server_maintenance')], 503);
        }

        $file = basename((string)($_GET['file'] ?? ''));
        if ($file === '' || !preg_match('/^[A-Za-z0-9_.-]+\.(json|txt)$/i', $file)) {
            respond(['ok' => false, 'error' => __t('api.invalid_filename')], 400);
        }
        $target = __DIR__ . '/questions/' . $file;
        if (!is_file($target)) {
            respond(['ok' => false, 'error' => __t('api.file_not_found')], 404);
        }
        if (str_ends_with(strtolower($file), '.json')) {
            header('Content-Type: application/json; charset=utf-8');
        } else {
            header('Content-Type: text/plain; charset=utf-8');
        }
        header('X-Content-Type-Options: nosniff');
        readfile($target);
        exit;
    }

    if ($action === 'download_test_file' || (is_array($decoded) && (($decoded['action'] ?? '') === 'download_test_file'))) {
        quiz_admin_require_api();
        $file = (string)($_GET['file'] ?? $_POST['file'] ?? ($decoded['file'] ?? ''));
        $file = trim(basename($file));
        if ($file === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.(pdf|zip)$/i', $file)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo __t('api.invalid_filename');
            exit;
        }

        $baseDir = __DIR__;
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

    if ($action === 'create_tests_zip' || (is_array($decoded) && (($decoded['action'] ?? '') === 'create_tests_zip'))) {
        quiz_admin_require_api();
        $baseDir = __DIR__;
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

    if ($action === 'get_stats') {
        quiz_admin_require_api();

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

            respond([
                'ok' => true,
                'selectedQuiz' => 'all',
                'activeConfig' => $activeConf,
                'availableQuizzes' => $availableQuizzes,
                'records' => $allRecords,
                'summary' => $summary,
                'additionalQuestionsConfig' => ['enabled' => false, 'multi' => 0, 'single' => 0, 'open' => 0],
                'additionalQuestionsConfigsByQuiz' => $aqConfigsByQuiz,
                'ipRegistry' => $combinedRegistry,
                'summaryFile' => 'Wszystkie quizy (zbiorczo)',
                'summaryPath' => '',
                'statsFile' => 'Wszystkie pliki statystyk (zbiorczo)',
                'totalRecords' => count($allRecords),
                'updatedAt' => date('Y-m-d H:i:s'),
                'rawSummary' => ''
            ]);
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

        respond([
            'ok' => true,
            'selectedQuiz' => $paths['slug'],
            'activeConfig' => $activeConf,
            'availableQuizzes' => $availableQuizzes,
            'records' => $records,
            'summary' => $summary,
            'additionalQuestionsConfig' => $selectedAqConf,
            'additionalQuestionsConfigsByQuiz' => $aqConfigsByQuiz,
            'ipRegistry' => $registry,
            'totalRecords' => count($records),
            'statsFile' => $paths['statsFile'],
            'summaryFile' => $paths['summaryFile'],
            'summaryPath' => $paths['summaryPath'],
            'updatedAt' => file_exists($paths['statsPath']) ? date('Y-m-d H:i:s', filemtime($paths['statsPath'])) : date('Y-m-d H:i:s'),
            'rawSummary' => $rawSummary
        ]);
    }

    if ($action === 'get_attempt') {
        quiz_admin_require_api();

        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        $recordId = (int)($_GET['id'] ?? 0);
        $fileParam = basename(trim((string)($_GET['file'] ?? '')));
        $baseDir = __DIR__;
        $statDir = $baseDir . '/stat';

        // 1. Jeśli podano nazwę pliku attempt
        if ($fileParam !== '' && preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            $p = $statDir . '/' . $fileParam;
            if (file_exists($p)) {
                $raw = @file_get_contents($p);
                $dec = json_decode((string)$raw, true);
                if (is_array($dec)) {
                    respond(['ok' => true, 'attempt' => $dec, 'data' => $dec]);
                }
            }
        }

        // 2. Szukanie w pliku .stat dla danego quizu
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
                                respond(['ok' => true, 'attempt' => $dec, 'data' => $dec]);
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
                            'questions' => $r['questions'] ?? []
                        ];
                        respond([
                            'ok' => true,
                            'attempt' => $attPayload,
                            'data' => $attPayload
                        ]);
                    }
                }
            }
        }

        respond(['ok' => false, 'error' => __t('api.attempt_not_found')], 404);
    }

    if ($action === 'export_attempt_csv') {
        quiz_admin_require_api();

        $targetQuiz = trim((string)($_GET['quiz'] ?? ''));
        $recordId = (int)($_GET['id'] ?? 0);
        $fileParam = basename(trim((string)($_GET['file'] ?? '')));
        $statDir = __DIR__ . '/stat';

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
            respond(['ok' => false, 'error' => __t('api.no_questions_for_attempt')], 404);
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
            $studentAns = !empty($q['studentAnswersText']) ? (is_array($q['studentAnswersText']) ? implode(' | ', $q['studentAnswersText']) : (string)$q['studentAnswersText']) : 'Brak odpowiedzi';
            $correctAns = !empty($q['correctAnswersText']) ? (is_array($q['correctAnswersText']) ? implode(' | ', $q['correctAnswersText']) : (string)$q['correctAnswersText']) : '';
            fputcsv($out, [
                $q['number'] ?? '',
                $q['module'] ?? '',
                $q['level'] ?? '',
                $q['type'] ?? '',
                $q['question'] ?? '',
                $studentAns,
                $correctAns,
                $q['status'] ?? '',
                isset($q['points']) ? str_replace('.', ',', (string)$q['points']) : '0'
            ], ';');
        }
        fclose($out);
        exit;
    }

    if ($action === 'export_quiz_csv') {
        quiz_admin_require_api();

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

    if ($action === 'reset_stats') {
        quiz_admin_require_api();

        $targetQuiz = trim((string)($_GET['quiz'] ?? $_POST['quiz'] ?? ''));
        if ($targetQuiz === '') {
            $decodedInput = json_decode(file_get_contents('php://input'), true);
            if (is_array($decodedInput)) {
                $targetQuiz = trim((string)($decodedInput['quiz'] ?? $decodedInput['target'] ?? ''));
            }
        }

        $baseDir = __DIR__;
        $statDir = $baseDir . '/stat';
        $targetDir = is_dir($statDir) ? $statDir : $baseDir;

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

            @file_put_contents(active_sessions_file_path(), "{\"sessions\":[],\"updatedAt\":\"" . date('Y-m-d H:i:s') . "\"}\n", LOCK_EX);

            respond([
                'ok' => true,
                'message' => __t('api.reset_all_done'),
                'target' => 'all',
                'resetAt' => date('Y-m-d H:i:s')
            ]);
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

        // Usuń pliki attempt dla tego quizu
        foreach (glob($paths['statDir'] . "/attempt_{$paths['slug']}_*.json") ?: [] as $af) {
            @unlink($af);
        }

        update_active_sessions(function (array &$sessions) use ($paths) {
            $cleanSlug = $paths['slug'];
            foreach ($sessions as $sId => $sess) {
                if (extract_quiz_slug((string)($sess['quiz'] ?? '')) === $cleanSlug) {
                    unset($sessions[$sId]);
                }
            }
        });

        respond([
            'ok' => true,
            'message' => __t('api.reset_quiz_done', ['slug' => $paths['slug']]),
            'quiz' => $paths['slug'],
            'statsFile' => $paths['statsFile'],
            'resetAt' => date('Y-m-d H:i:s')
        ]);
    }

    if ($action === 'list_configs') {
        $activeName = get_active_config_name();

        // The full list of configurations is exposed publicly only when the
        // active configuration explicitly allows the student to pick a set.
        // Otherwise this endpoint requires an administrator session.
        if (!is_admin_request()) {
            $activeText = (string)@file_get_contents(config_file_path($activeName));
            $allowStudentSelect = (bool)preg_match('/^\s*allow_student_select_config\s*=\s*(?:1|true|yes|tak|on|y)\s*$/mi', $activeText);
            if (!$allowStudentSelect) {
                quiz_admin_require_api();
            }
        }

        $configs = [];
        $filesMap = [];
        if (is_dir(__DIR__ . '/config_files')) {
            foreach (glob(__DIR__ . '/config_files/*.conf') ?: [] as $fp) {
                $filesMap[basename($fp)] = $fp;
            }
        }
        foreach (glob(__DIR__ . '/*.conf') ?: [] as $fp) {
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
                foreach ([__DIR__ . '/questions/' . $rfBase, __DIR__ . '/' . $rfBase] as $targetFile) {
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

        respond([
            'ok' => true,
            'configs' => $configs,
            'activeConfig' => $activeName
        ]);
    }

    if ($action === 'get_config') {
        $requestedRaw = $_GET['file'] ?? '';
        $requested = is_string($requestedRaw) ? $requestedRaw : '';
        $activeName = get_active_config_name();

        if (!is_admin_request()) {
            // A student may fetch only the active configuration, unless the
            // active configuration explicitly allows selecting a set.
            $activePath = config_file_path($activeName);
            $activeText = is_file($activePath) ? (string)@file_get_contents($activePath) : '';
            $allowStudentSelect = (bool)preg_match('/^\s*allow_student_select_config\s*=\s*(?:1|true|yes|tak|on|y)\s*$/mi', $activeText);
            if ($requested !== '' && !$allowStudentSelect && basename($requested) !== $activeName) {
                $requested = '';
            }
        }

        $path = config_file_path($requested);
        $content = @file_get_contents($path);
        if ($content === false) {
            respond(['ok' => false, 'error' => __t('api.config_read_error', ['file' => basename($path)])], 500);
        }
        $base = basename($path);
        if (!is_admin_request()) {
            $content = sanitize_config_for_public($content);
        }
        respond([
            'ok' => true,
            'filename' => $base,
            'activeConfig' => $activeName,
            'config' => $content,
            'passwordRequired' => (bool)preg_match('/^[ \t]*password[ \t]*=[ \t]*\S/mi', (string)@file_get_contents($path)),
        ]);
    }

    if ($action === 'list_images' || $action === 'images') {
        quiz_admin_require_api();
        $imgPats = ['*.png', '*.jpg', '*.jpeg', '*.webp', '*.svg', '*.gif'];
        $imgs = [];
        foreach ($imgPats as $p) {
            foreach (glob(__DIR__ . '/' . $p) ?: [] as $fp) {
                $b = basename($fp);
                if (!in_array($b, $imgs, true)) $imgs[] = $b;
            }
        }
        sort($imgs);
        respond(['ok' => true, 'images' => $imgs]);
    }

    if ($action === 'draw_additional_questions') {
        quiz_admin_require_api();
        respond(aq_handle_draw_request($_GET, __DIR__, 'get_quiz_paths'));
    }

    respond(['ok' => true, 'message' => __t('api.ready', null, 'Endpoint save_summary.php is active.'), 'version' => QUIZZ_APP_VERSION]);
}

// ------------------------------------------------------------ POST ENDPOINTY
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > MAX_BODY_BYTES) {
        respond(['ok' => false, 'error' => __t('api.read_error')], 400);
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded) && !empty($decoded['lang']) && is_string($decoded['lang'])) {
        I18nManager::setLanguage($decoded['lang']);
    }

    // ---------------------------------------------------------------- QUIZ START
    if ($action === 'quiz_start' || (is_array($decoded) && (($decoded['action'] ?? '') === 'quiz_start'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;

        $studentIn = is_array($payload['student'] ?? null) ? $payload['student'] : [];
        $hasSplitName = array_key_exists('firstName', $studentIn) || array_key_exists('lastName', $studentIn);
        $firstName = sanitize_student_input((string)($studentIn['firstName'] ?? ''), 50);
        $lastName = sanitize_student_input((string)($studentIn['lastName'] ?? ''), 60);
        $fullName = sanitize_student_input((string)($studentIn['fullName'] ?? trim($firstName . ' ' . $lastName)), 120);
        $studentId = sanitize_student_input((string)($studentIn['studentId'] ?? ''), 30);
        $group = sanitize_student_input((string)($studentIn['group'] ?? ''), 30);

        if ($hasSplitName && (mb_strlen($firstName, 'UTF-8') < 3 || mb_strlen($lastName, 'UTF-8') < 3)) {
            respond([
                'ok' => false,
                'error' => __t(
                    'quizz.enter_valid_name',
                    [],
                    'Please enter a valid student name and surname (min. 3 characters, no special characters).'
                ),
            ], 400);
        }
        if (!$hasSplitName && mb_strlen($fullName, 'UTF-8') < 3) {
            respond([
                'ok' => false,
                'error' => __t(
                    'quizz.enter_valid_name',
                    [],
                    'Please enter a valid student name and surname (min. 3 characters, no special characters).'
                ),
            ], 400);
        }
        if ($studentId === '' || $studentId === '-') {
            respond([
                'ok' => false,
                'error' => __t(
                    'quizz.enter_valid_student_id',
                    [],
                    'Please enter your Student ID / Index Number.'
                ),
            ], 400);
        }

        $requestedConfRaw = $payload['config'] ?? $payload['configSource'] ?? '';
        $requestedConf = is_string($requestedConfRaw) ? basename(trim($requestedConfRaw)) : '';
        if ($requestedConf !== '' && !preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $requestedConf)) {
            $requestedConf = '';
        }

        $activeConf = get_active_config_name();
        $activeCfg = qe_parse_config_file(config_file_path($activeConf));
        $activeAllowsSelect = !empty($activeCfg['allowStudentSelectConfig']);

        $paths = get_quiz_paths($requestedConf !== '' ? $requestedConf : $activeConf);
        $cfg = qe_parse_config_file($paths['confPath']);

        // Selecting a different configuration is allowed only when the ACTIVE
        // configuration explicitly enables it. Gating on the requested config
        // instead would let a student bypass the restriction by naming any
        // config that has allow_student_select_config enabled.
        if (basename($paths['confFile']) !== $activeConf && !$activeAllowsSelect) {
            $paths = get_quiz_paths($activeConf);
            $cfg = qe_parse_config_file($paths['confPath']);
        }

        $access = access_payload(
            client_ip(),
            read_config($paths['confPath']),
            read_registry($paths['registryPath']),
            $studentId,
            $paths
        );

        if (!empty($access['maintenance'])) {
            respond([
                'ok' => false,
                'error' => __t('api.server_maintenance'),
                'maintenance' => true,
                'maintenanceImage' => $access['maintenanceImage'],
            ], 503);
        }
        if (!empty($access['blocked'])) {
            respond([
                'ok' => false,
                'error' => $access['blockedMessage'] ?: __t('api.forbidden'),
                'ipBlocked' => !empty($access['ipBlocked']),
                'studentBlocked' => !empty($access['studentBlocked']),
            ], 403);
        }
        if (!empty($cfg['maintenanceMode'])) {
            respond([
                'ok' => false,
                'error' => __t('api.server_maintenance'),
                'maintenance' => true,
                'maintenanceImage' => $cfg['maintenanceImage'],
            ], 503);
        }
        if (!empty($cfg['quizLocked']) || !empty($access['quizLocked'])) {
            respond([
                'ok' => false,
                'error' => __t('api.quiz_locked', [], 'This quiz is currently locked by the instructor and cannot be started.'),
                'quizLocked' => true,
            ], 403);
        }
        $availCheck = qe_check_availability($cfg);
        if (!$availCheck['allowed']) {
            respond([
                'ok' => false,
                'error' => qe_availability_error_message($availCheck),
                'availabilityBlocked' => true,
                'availabilityStatus' => $availCheck['status'],
                'availableFrom' => $availCheck['availableFrom'],
                'availableTo' => $availCheck['availableTo'],
                'serverTimeTs' => $availCheck['serverTimeTs'],
            ], 403);
        }

        $requiredPassword = (string)($cfg['password'] ?? '');
        if ($requiredPassword !== '') {
            $suppliedRaw = $payload['password'] ?? '';
            $supplied = is_string($suppliedRaw) ? $suppliedRaw : '';
            if (!hash_equals($requiredPassword, $supplied)) {
                respond(['ok' => false, 'error' => __t('quizz.quiz_password_error', null, 'Invalid quiz access password.')], 403);
            }
        }

        if (!empty($cfg['uppercaseStudentName']) && $fullName !== '') {
            $fullName = mb_strtoupper($fullName, 'UTF-8');
        }
        if ($group === '' && !empty($cfg['studentGroup'])) {
            $group = sanitize_student_input((string)$cfg['studentGroup'], 30);
        }

        $student = [
            'fullName' => $fullName !== '' ? $fullName : 'Student',
            'studentId' => $studentId !== '' ? $studentId : '-',
            'group' => $group !== '' ? $group : '-',
        ];

        try {
            $prepared = qe_prepare_attempt($cfg, __DIR__);
        } catch (Throwable $e) {
            respond(['ok' => false, 'error' => __t('api.quiz_no_questions', [], 'No questions are available for the selected configuration.')], 500);
        }

        $attemptDir = __DIR__ . '/stat/quiz_attempts';
        if (!is_dir($attemptDir)) {
            @mkdir($attemptDir, 0775, true);
        }
        @chmod($attemptDir, 0775);
        $token = bin2hex(random_bytes(24));
        $now = time();
        $timeLimit = max(0, (int)$cfg['timeMinutes']) * 60;
        $attempt = [
            'token' => $token,
            'createdAt' => $now,
            'expiresAt' => $now + ($timeLimit > 0 ? $timeLimit + 300 : 86400),
            'ip' => client_ip(),
            'student' => $student,
            'config' => basename($paths['confFile']),
            'quiz' => preg_replace('/\.(conf|ini)$/i', '', basename($paths['confFile'])),
            'questions' => $prepared['questions'],
            'settings' => $prepared['settings'],
        ];
        $attemptPath = $attemptDir . '/attempt_' . $token . '.json';
        $written = @file_put_contents($attemptPath, json_encode($attempt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if ($written === false) {
            respond(['ok' => false, 'error' => __t('api.quiz_session_create_failed', [], 'Could not create the quiz session.')], 500);
        }
        @chmod($attemptPath, 0664);
        qe_cleanup_attempts($attemptDir, 172800);

        respond([
            'ok' => true,
            'token' => $token,
            'config' => qe_public_config($cfg),
            'questions' => $prepared['publicQuestions'],
            'student' => $student,
            'serverTime' => $now,
            'timeLimitSeconds' => $timeLimit,
        ]);
    }

    // --------------------------------------------------------------- QUIZ SUBMIT
    if ($action === 'quiz_submit' || (is_array($decoded) && (($decoded['action'] ?? '') === 'quiz_submit'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;
        $tokenRaw = $payload['token'] ?? '';
        $token = is_string($tokenRaw) ? $tokenRaw : '';
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            respond(['ok' => false, 'error' => __t('api.quiz_invalid_token', [], 'Invalid quiz session token.')], 400);
        }

        $attemptDir = __DIR__ . '/stat/quiz_attempts';
        $attemptPath = $attemptDir . '/attempt_' . $token . '.json';
        if (!is_file($attemptPath)) {
            respond(['ok' => false, 'error' => __t('api.quiz_session_expired', [], 'The quiz session has expired or was already finished.')], 410);
        }
        $attempt = json_decode((string)@file_get_contents($attemptPath), true);
        if (!is_array($attempt)) {
            respond(['ok' => false, 'error' => __t('api.quiz_session_invalid_data', [], 'Invalid quiz session data.')], 500);
        }
        if (!empty($attempt['expiresAt']) && time() > (int)$attempt['expiresAt']) {
            @unlink($attemptPath);
            respond(['ok' => false, 'error' => __t('api.quiz_session_expired', [], 'The quiz session has expired or was already finished.')], 410);
        }
        $ipNow = client_ip();
        if (!empty($attempt['ip']) && (string)$attempt['ip'] !== '' && (string)$attempt['ip'] !== $ipNow) {
            respond(['ok' => false, 'error' => __t('api.quiz_ip_mismatch', [], 'The quiz session was started from a different IP address.')], 403);
        }

        $studentIn = is_array($payload['student'] ?? null) ? $payload['student'] : [];
        $sidNow = sanitize_student_input((string)($studentIn['studentId'] ?? ''), 30);
        $sidSaved = (string)($attempt['student']['studentId'] ?? '');
        if ($sidSaved !== '' && $sidSaved !== '-' && $sidNow !== '' && strcasecmp($sidSaved, $sidNow) !== 0) {
            respond(['ok' => false, 'error' => __t('api.quiz_student_mismatch', [], 'The student data does not match the started session.')], 403);
        }

        $result = qe_grade_attempt($attempt, $payload);
        $settings = is_array($attempt['settings'] ?? null) ? $attempt['settings'] : [];
        $text = qe_text_summary($result['data'], $settings);

        $payloadOut = [
            'text' => $text,
            'data' => $result['data'],
            'configSource' => (string)($attempt['config'] ?? get_active_config_name()),
            'quiz' => (string)($attempt['quiz'] ?? 'quizz'),
            'sessionId' => is_string($payload['sessionId'] ?? null) ? (string)$payload['sessionId'] : '',
        ];

        @unlink($attemptPath);
        $GLOBALS['QUIZ_SUBMIT_GRADING'] = $result['grading'];
        $raw = json_encode($payloadOut, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $decoded = $payloadOut;
        // Intentionally fall through to the default result-saving section below.
    }

    if ($action === 'draw_additional_questions' || (is_array($decoded) && (($decoded['action'] ?? '') === 'draw_additional_questions'))) {
        quiz_admin_require_api();
        $payload = is_array($decoded) ? $decoded : $_POST;
        respond(aq_handle_draw_request($payload, __DIR__, 'get_quiz_paths'));
    }

    if ($action === 'save_additional_questions' || (is_array($decoded) && (($decoded['action'] ?? '') === 'save_additional_questions'))) {
        quiz_admin_require_api();
        $payload = is_array($decoded) ? $decoded : $_POST;
        respond(aq_handle_save_request($payload, __DIR__, 'get_quiz_paths', 'compute_quiz_summary'));
    }

    if ($action === 'session_start' || (is_array($decoded) && (($decoded['action'] ?? '') === 'session_start'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;
        $session = register_active_session($payload);
        respond(['ok' => true, 'sessionId' => $session['sessionId'], 'session' => $session]);
    }

    if ($action === 'session_ping' || (is_array($decoded) && (($decoded['action'] ?? '') === 'session_ping'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;
        $sIdRaw = $payload['sessionId'] ?? '';
        $sId = is_string($sIdRaw) ? $sIdRaw : '';
        $currQ = (int)($payload['currentQuestion'] ?? 0);
        $ansCnt = (int)($payload['answeredCount'] ?? 0);
        $ok = ping_active_session($sId, $currQ, $ansCnt);
        respond(['ok' => $ok]);
    }

    if ($action === 'session_end' || (is_array($decoded) && (($decoded['action'] ?? '') === 'session_end'))) {
        $payload = is_array($decoded) ? $decoded : $_POST;
        $sIdRaw = $payload['sessionId'] ?? '';
        $sId = is_string($sIdRaw) ? $sIdRaw : '';
        $stuIdRaw = $payload['studentId'] ?? '';
        $stuId = is_string($stuIdRaw) ? $stuIdRaw : '';
        $ok = remove_active_session($sId, $stuId, client_ip());
        respond(['ok' => true]);
    }

    if ($action === 'reset_stats') {
        quiz_admin_require_api();

        $targetQuiz = trim((string)($_GET['quiz'] ?? $_POST['quiz'] ?? ''));
        if ($targetQuiz === '') {
            if (is_array($decoded)) {
                $targetQuiz = trim((string)($decoded['quiz'] ?? $decoded['target'] ?? ''));
            }
        }

        $baseDir = __DIR__;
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

            @file_put_contents(active_sessions_file_path(), "{\"sessions\":[],\"updatedAt\":\"" . date('Y-m-d H:i:s') . "\"}\n", LOCK_EX);

            respond([
                'ok' => true,
                'message' => __t('api.reset_all_done'),
                'target' => 'all',
                'resetAt' => date('Y-m-d H:i:s')
            ]);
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

        update_active_sessions(function (array &$sessions) use ($paths) {
            $cleanSlug = $paths['slug'];
            foreach ($sessions as $sId => $sess) {
                if (extract_quiz_slug((string)($sess['quiz'] ?? '')) === $cleanSlug) {
                    unset($sessions[$sId]);
                }
            }
        });

        respond([
            'ok' => true,
            'message' => __t('api.reset_quiz_done', ['slug' => $paths['confFile'] . ' (' . $paths['statsFile'] . ')']),
            'quiz' => $paths['slug'],
            'configFile' => $paths['confFile'],
            'statsFile' => $paths['statsFile'],
            'resetAt' => date('Y-m-d H:i:s')
        ]);
    }

    if ($action === 'upload_image') {
        quiz_admin_require_api();
        $filename = '';
        $rawBytes = null;

        if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
            $filename = basename((string)$_FILES['image']['name']);
            $rawBytes = @file_get_contents($_FILES['image']['tmp_name']);
        } else {
            $input = json_decode($raw, true);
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
            respond(['ok' => false, 'error' => __t('api.no_file_or_invalid')], 400);
        }

        $clean = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'], true)) {
            respond(['ok' => false, 'error' => __t('api.allowed_image_formats')], 400);
        }

        $target = __DIR__ . '/' . $clean;
        $saved = @file_put_contents($target, $rawBytes, LOCK_EX);
        if ($saved === false) {
            respond(['ok' => false, 'error' => __t('api.image_save_error')], 500);
        }
        @chmod($target, 0664);

        respond([
            'ok' => true,
            'filename' => $clean,
            'url' => $clean,
            'message' => __t('api.image_saved', ['file' => $clean]),
            'time' => date('Y-m-d H:i:s')
        ]);
    }

    if ($action === 'save_question_file') {
        quiz_admin_require_api();
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            respond(['ok' => false, 'error' => __t('api.invalid_json')], 400);
        }
        $filename = basename((string)($decoded['file'] ?? ''));
        if (!$filename || !preg_match('/^[A-Za-z0-9_.-]+$/', $filename) || (!str_ends_with($filename, '.json') && !str_ends_with($filename, '.txt'))) {
            respond(['ok' => false, 'error' => __t('api.invalid_q_filename')], 400);
        }

        $qDir = __DIR__ . '/questions';
        if (!is_dir($qDir)) {
            @mkdir($qDir, 0775, true);
        }
        $target = $qDir . '/' . $filename;
        $count = 0;
        $shortName = '';
        $fullName = '';
        $newVer = '1.0.0';
        $dateVal = date('Y-m-d');
        $languageInput = trim((string)($decoded['language'] ?? $decoded['lang'] ?? ''));

        if (str_ends_with($filename, '.json')) {
            $existingData = null;
            if (file_exists($target)) {
                $rawEx = @file_get_contents($target);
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

            $reqVer = trim((string)($decoded['wersja'] ?? $decoded['version'] ?? ''));
            $forceExact = !empty($decoded['force_exact_version']);
            if ($forceExact && $reqVer !== '') {
                $newVer = $reqVer;
            } else {
                $baseVer = $reqVer !== '' ? $reqVer : $oldVer;
                $newVer = bump_version($baseVer);
            }

            $dateInput = trim((string)($decoded['data'] ?? $decoded['date'] ?? ''));
            $dateVal = $dateInput !== '' ? $dateInput : date('Y-m-d');

            $shortName = trim((string)($decoded['nazwa_skrocona'] ?? $decoded['short_name'] ?? $oldShort));
            $fullName = trim((string)($decoded['nazwa_pelna'] ?? $decoded['full_name'] ?? $oldFull));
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
            $allowedLanguages = array_merge(array_keys(I18nManager::$supportedLanguages), ['MULTI']);
            $languageVal = $languageInput !== '' ? strtoupper($languageInput) : '';
            if (!in_array($languageVal, $allowedLanguages, true)) {
                $languageVal = '';
            }
            if ($languageVal === '') {
                $langPat = '/_(' . implode('|', array_map(static fn(string $c): string => preg_quote($c, '/'), $allowedLanguages)) . ')(?:[._-]|$)/i';
                $languageVal = preg_match($langPat, $filename, $lm) ? strtoupper($lm[1]) : 'PL';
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

        $written = @file_put_contents($target, $text, LOCK_EX);
        if ($written === false) {
            respond(['ok' => false, 'error' => __t('api.q_file_save_error')], 500);
        }
        @chmod($target, 0664);

        $root = __DIR__ . '/' . $filename;
        if (file_exists($root)) {
            @file_put_contents($root, $text, LOCK_EX);
            @chmod($root, 0664);
        }

        respond([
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
    }

    // Pobranie stanu globalnego trybu serwisowego (Maintenance Mode dla calego serwisu)
    if ($action === 'get_maintenance' || (is_array($decoded) && (($decoded['action'] ?? '') === 'get_maintenance'))) {
        $st = get_global_maintenance_status_summary();
        respond([
            'ok' => true,
            'maintenance' => $st['maintenance'],
            'image' => $st['image'],
            'updatedAt' => $st['updatedAt']
        ]);
    }

    // Przelaczenie / zmiana globalnego trybu serwisowego (natychmiastowe, bez zapisu do pliku quizu)
    if ($action === 'toggle_maintenance' || $action === 'set_maintenance' || (is_array($decoded) && in_array($decoded['action'] ?? '', ['toggle_maintenance', 'set_maintenance'], true))) {
        quiz_admin_require_api();
        $curr = get_global_maintenance_status_summary();
        if (isset($decoded['maintenance'])) {
            $next = (bool)$decoded['maintenance'];
        } elseif (isset($_POST['maintenance'])) {
            $next = in_array(strtolower((string)$_POST['maintenance']), ['1', 'true', 'yes', 'on'], true);
        } else {
            $next = !$curr['maintenance'];
        }
        $img = (string)($decoded['image'] ?? $_POST['image'] ?? $curr['image'] ?? 'UnderConstruction.png');
        $success = set_global_maintenance_status_summary($next, $img);
        respond([
            'ok' => $success,
            'maintenance' => $next,
            'image' => $img,
            'message' => $next ? __t('api.maint_enabled') : __t('api.maint_disabled'),
            'updatedAt' => date('Y-m-d H:i:s')
        ]);
    }

    if ($action === 'set_active_config' || (is_array($decoded) && (($decoded['action'] ?? '') === 'set_active_config'))) {
        quiz_admin_require_api();
        $rawFile = (string)($decoded['filename'] ?? $decoded['file'] ?? $_POST['filename'] ?? '');
        $fname = basename($rawFile);
        if (!str_ends_with($fname, '.conf') && !str_ends_with($fname, '.ini')) {
            $fname .= '.conf';
        }
        if (!preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $fname)) {
            respond(['ok' => false, 'error' => __t('api.invalid_conf_name')], 400);
        }
        $confDir = __DIR__ . '/config_files';
        $target = file_exists($confDir . '/' . $fname) ? ($confDir . '/' . $fname) : (__DIR__ . '/' . $fname);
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
                $baseFiles = glob(__DIR__ . '/*.conf') ?: [];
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
            respond(['ok' => false, 'error' => __t('api.config_not_found', ['file' => $fname])], 404);
        }
        @mkdir($confDir, 0775, true);
        $activeJson = $confDir . '/active_config.json';
        @file_put_contents($activeJson, json_encode(['active_config' => $fname, 'updatedAt' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod($activeJson, 0664);

        respond([
            'ok' => true,
            'activeConfig' => $fname,
            'message' => __t('api.conf_activated', ['file' => $fname]),
            'updatedAt' => date('Y-m-d H:i:s')
        ]);
    }

    if ($action === 'grade_open_question' || (is_array($decoded) && (($decoded['action'] ?? '') === 'grade_open_question'))) {
        quiz_admin_require_api();
        $baseDir = __DIR__;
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
            respond(['ok' => false, 'error' => __t('api.invalid_attempt_file')], 400);
        }

        $filePath = $statDir . '/' . $fileParam;
        if (!file_exists($filePath)) {
            respond(['ok' => false, 'error' => __t('api.attempt_not_found')], 404);
        }

        $rawAttempt = @file_get_contents($filePath);
        $attempt = json_decode((string)$rawAttempt, true);
        if (!is_array($attempt) || !isset($attempt['questions']) || !is_array($attempt['questions'])) {
            respond(['ok' => false, 'error' => __t('api.invalid_attempt_format')], 400);
        }

        if ($qIdx < 0 || $qIdx >= count($attempt['questions'])) {
            respond(['ok' => false, 'error' => __t('api.invalid_question_index')], 400);
        }

        // Resolve quiz configuration first so per-question maxPoints fallback is accurate
        $qIdent = $attempt['configFile'] ?? ($attempt['quiz'] ?? 'quizz');
        $qPaths = get_quiz_paths($qIdent);
        $qConfDetails = aq_parse_quiz_conf($qPaths['confPath']);
        $defaultQMax = (float)($qConfDetails['pointsPerQuestion'] ?? 1.0);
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

        $totalPts = round($totalPts, 2);
        $maxTotalPts = round($maxTotalPts, 2);
        $pct = ($maxTotalPts > 0) ? round(($totalPts / $maxTotalPts) * 100, 1) : 0.0;

        // Determine grade using the configured thresholds
        $gradesScale = $qConfDetails['grades'];
        if (file_exists($qPaths['confPath'])) {
            $confIni = @parse_ini_file($qPaths['confPath'], true);
            if (is_array($confIni) && isset($confIni['grades']) && is_array($confIni['grades'])) {
                $gradesScale = array_merge($gradesScale, $confIni['grades']);
            }
        }
        $gradeRes = aq_determine_grade($totalPts, $maxTotalPts, $gradesScale);
        $newGrade = $gradeRes['grade'];
        $passed = $gradeRes['passed'];

        // Rebuild module statistics from the (re)graded questions.
        $attempt['modules'] = aq_build_module_stats($attempt['questions'], $defaultQMax);

        if (!isset($attempt['test']) || !is_array($attempt['test'])) {
            $attempt['test'] = [];
        }
        $attempt['test']['points'] = $totalPts;
        $attempt['test']['maxPoints'] = $maxTotalPts;
        $attempt['test']['percentage'] = $pct;
        $attempt['test']['grade'] = $newGrade;
        $attempt['test']['passed'] = $passed;
        $attempt['test']['correct'] = $correctCnt;
        $attempt['test']['wrong'] = $wrongCnt;
        if (!empty($attempt['hasAdditionalSession']) && isset($attempt['additionalSession']) && is_array($attempt['additionalSession'])) {
            $attempt['additionalSession']['finalPoints'] = $totalPts;
            $attempt['additionalSession']['finalMaxPoints'] = $maxTotalPts;
            $attempt['additionalSession']['finalPercentage'] = $pct;
            $attempt['additionalSession']['finalGrade'] = $newGrade;
            $attempt['additionalSession']['passed'] = $passed;
        }

        // Save attempt JSON
        @file_put_contents($filePath, json_encode($attempt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($filePath, 0664);

        // Also update the stats record if present
        $recordId = (int)($attempt['recordId'] ?? 0);
        if ($recordId > 0 && file_exists($qPaths['statsPath'])) {
            $stRaw = @file_get_contents($qPaths['statsPath']);
            $stDec = json_decode((string)$stRaw, true);
            if (is_array($stDec) && isset($stDec['records']) && is_array($stDec['records'])) {
                foreach ($stDec['records'] as &$rec) {
                    if (($rec['id'] ?? 0) === $recordId || ($rec['attemptFile'] ?? '') === $fileParam) {
                        $rec['points'] = $totalPts;
                        $rec['maxPoints'] = $maxTotalPts;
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

        respond([
            'ok' => true,
            'message' => __t('api.open_grade_saved'),
            'questionIndex' => $qIdx,
            'points' => $points,
            'maxPoints' => $maxPoints,
            'totalPoints' => $totalPts,
            'maxTotalPoints' => $maxTotalPts,
            'percentage' => $pct,
            'grade' => $newGrade,
            'passed' => $passed,
            'attempt' => $attempt
        ]);
    }

    if ($action === 'save_config') {
        quiz_admin_require_api();
        $configText = '';
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['config'])) {
            $configText = (string) $decoded['config'];
        } else {
            $configText = $raw;
        }

        if (trim($configText) === '') {
            respond(['ok' => false, 'error' => __t('api.conf_empty')], 400);
        }

        $rawFilename = (string)($decoded['filename'] ?? $decoded['file'] ?? $_POST['filename'] ?? 'quizz.conf');
        $fname = basename($rawFilename);
        if (!str_ends_with($fname, '.conf') && !str_ends_with($fname, '.ini')) {
            $fname .= '.conf';
        }
        if (!preg_match('/^[A-Za-z0-9_-]+\.(conf|ini)$/', $fname)) {
            respond(['ok' => false, 'error' => __t('api.conf_invalid_chars')], 400);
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
            respond(['ok' => false, 'error' => __t('api.conf_val_failed', ['errors' => implode(' ', $valErrors)])], 400);
        }

        if (isset($decoded['setActive'])) {
            $setActive = (bool)$decoded['setActive'];
        } elseif (isset($decoded['is_active'])) {
            $setActive = (bool)$decoded['is_active'];
        } else {
            $setActive = in_array($fname, ['quizz.conf', 'questions.conf'], true);
        }
        $confDir = __DIR__ . '/config_files';
        @mkdir($confDir, 0775, true);
        $target = $confDir . '/' . $fname;
        $written = @file_put_contents($target, $configText, LOCK_EX);
        if ($written === false) {
            $lastErr = error_get_last();
            $errMsg = $lastErr['message'] ?? 'Permission denied.';
            respond(['ok' => false, 'error' => __t('api.conf_write_error', ['file' => $fname, 'err' => $errMsg])], 500);
        }
        @chmod($target, 0664);

        if ($setActive) {
            $activeJson = $confDir . '/active_config.json';
            @file_put_contents($activeJson, json_encode(['active_config' => $fname, 'updatedAt' => date('Y-m-d H:i:s')], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            @chmod($activeJson, 0664);
        }

        respond([
            'ok' => true,
            'filename' => $fname,
            'activeConfig' => get_active_config_name(),
            'isActive' => ($fname === get_active_config_name()),
            'message' => $setActive ? __t('api.conf_saved_active', ['file' => $fname]) : __t('api.conf_saved', ['file' => $fname]),
            'updatedAt' => date('Y-m-d H:i:s'),
        ]);
    }

    // Default POST: save quiz result
    // Only an administrator, or the server-side quiz_submit flow (which graded
    // the answers itself and set $GLOBALS['QUIZ_SUBMIT_GRADING']), may save a result.
    if (empty($GLOBALS['QUIZ_SUBMIT_GRADING'])) {
        quiz_admin_require_api();
    }

    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        respond(['ok' => false, 'error' => __t('api.invalid_json')], 400);
    }

    $text = $payload['text'] ?? null;
    $data = $payload['data'] ?? null;
    if (!is_string($text) || trim($text) === '') {
        respond(['ok' => false, 'error' => __t('api.empty_summary')], 400);
    }
    if (!is_array($data)) {
        $data = [];
    }

    $configSource = trim((string)($payload['configSource'] ?? $payload['config'] ?? $_GET['config'] ?? ''));
    $quizParam = trim((string)($payload['quiz'] ?? $_GET['quiz'] ?? ''));
    $targetIdentifier = $quizParam !== '' ? $quizParam : ($configSource !== '' ? $configSource : get_active_config_name());
    $paths = get_quiz_paths($targetIdentifier);
    $summaryPath = $paths['summaryPath'];
    $registryPath = $paths['registryPath'];

    $ip = client_ip();
    $config = read_config($paths['confFile']);
    $registry = read_registry($registryPath);
    $entry = isset($registry[$ip]) && is_array($registry[$ip]) ? $registry[$ip] : null;
    $repeatAttempt = $entry !== null && (int) ($entry['attempts'] ?? 0) > 0;

    $student = is_array($data['student'] ?? null) ? $data['student'] : [];
    $studentName = sanitize_student_input((string) ($student['fullName'] ?? ''), 120);
    $album = sanitize_student_input((string) ($student['studentId'] ?? $student['album'] ?? ''), 30);
    $group = sanitize_student_input((string) ($student['group'] ?? ''), 30);

    if ($studentName === '' && preg_match('/^(?:Student|Imię i nazwisko)\s*:\s*(.+)$/mi', $text, $sm)) {
        $studentName = sanitize_student_input($sm[1], 120);
    }
    if (!empty($config['uppercase_student_name']) && $studentName !== '') {
        $studentName = mb_strtoupper($studentName, 'UTF-8');
    }
    if ($album === '' && preg_match('/^Numer albumu\s*:\s*(.+)$/mi', $text, $am)) {
        $album = sanitize_student_input($am[1], 30);
    }
    if ($group === '' && preg_match('/^Grupa\s*:\s*(.+)$/mi', $text, $gm)) {
        $group = sanitize_student_input($gm[1], 30);
    }

    // Weryfikacja powtórnego podejścia ze względu na numer albumu
    $blockRepeatStudent = (bool)($config['block_repeat_student_id'] ?? false);
    $albumRepeatDetected = false;
    if ($album !== '' && $album !== '-') {
        if (file_exists($paths['statsPath'])) {
            $rawStCheck = @file_get_contents($paths['statsPath']);
            if ($rawStCheck) {
                $jsCheck = json_decode($rawStCheck, true);
                if (is_array($jsCheck) && isset($jsCheck['records']) && is_array($jsCheck['records'])) {
                    foreach ($jsCheck['records'] as $rc) {
                        $rcAlbum = (string)($rc['studentId'] ?? $rc['album'] ?? '');
                        if (strcasecmp($rcAlbum, $album) === 0) {
                            $albumRepeatDetected = true;
                            $repeatAttempt = true;
                            break;
                        }
                    }
                }
            }
        }
    }

    $text = preg_replace(
        '/^IP studenta\s*:.*$/m',
        'IP studenta      : ' . $ip,
        $text,
        1
    ) ?? $text;

    $text = preg_replace(
        '/^Student\s*:.*$/m',
        'Student          : ' . ($studentName !== '' ? $studentName : 'Nieznany'),
        $text,
        1
    ) ?? $text;

    $text = preg_replace(
        '/^Numer albumu\s*:.*$/m',
        'Numer albumu     : ' . ($album !== '' ? $album : '-'),
        $text,
        1
    ) ?? $text;

    $text = preg_replace(
        '/^Grupa\s*:.*$/m',
        'Grupa            : ' . ($group !== '' ? $group : '-'),
        $text,
        1
    ) ?? $text;

    $maxAttempts = max(1, (int) ($config['max_attempts_per_ip'] ?? 1));
    $currentAttempts = $entry ? (int) ($entry['attempts'] ?? 0) : 0;
    if ($repeatAttempt && ($config['block_repeat_ip'] ?? false) && $currentAttempts >= $maxAttempts) {
        $first = $entry['firstCompletedAt'] ?? 'brak danych';
        $text = rtrim($text)
            . "\nUWAGA: Kolejna próba z tego adresu IP (" . ($currentAttempts + 1) . "/{$maxAttempts}). Pierwsze zakończenie: {$first}.\n";
    }

    $serverMeta = [
        'ip' => $ip,
        'receivedAt' => date('Y-m-d H:i:s'),
        'peer' => $_SERVER['REMOTE_ADDR'] ?? null,
        'repeatAttempt' => $repeatAttempt,
        'blockRepeatIp' => (bool) ($config['block_repeat_ip'] ?? false),
        'maxAttemptsPerIp' => $maxAttempts,
        'quiz' => $paths['slug'],
        'configSource' => $paths['confFile'],
    ];

    $testInfo = is_array($data['test'] ?? null) ? $data['test'] : [];
    $points = isset($testInfo['points']) ? (float)$testInfo['points'] : null;
    $maxPoints = isset($testInfo['maxPoints']) ? (float)$testInfo['maxPoints'] : null;
    $durationSeconds = isset($testInfo['durationSeconds']) ? (int)$testInfo['durationSeconds'] : null;
    $grade = isset($testInfo['grade']) ? (string)$testInfo['grade'] : null;
    $startedAt = isset($testInfo['startedAt']) ? (string)$testInfo['startedAt'] : null;
    $finishedAt = (string)($testInfo['finishedAt'] ?? date('Y-m-d H:i:s'));
    $totalQuestions = isset($testInfo['totalQuestions']) ? (int)$testInfo['totalQuestions'] : null;
    $correct = isset($testInfo['correct']) ? (int)$testInfo['correct'] : null;
    $wrong = isset($testInfo['wrong']) ? (int)$testInfo['wrong'] : null;
    $unanswered = isset($testInfo['unanswered']) ? (int)$testInfo['unanswered'] : null;
    $percentage = isset($testInfo['percentage']) ? (float)$testInfo['percentage'] : null;
    $passed = isset($testInfo['passed']) ? (bool)$testInfo['passed'] : null;

    $album = sanitize_student_input($album, 30);
    $group = sanitize_student_input($group, 30);

    if ($startedAt === null && preg_match('/^Data rozpoczęcia\s*:\s*(.+)$/mi', $text, $stm)) {
        $startedAt = trim($stm[1]);
    }
    if ($totalQuestions === null && preg_match('/^Liczba pytań\s*:\s*(\d+)/mi', $text, $tqm)) {
        $totalQuestions = (int)$tqm[1];
    }
    if ($correct === null && preg_match('/^Poprawne odpowiedzi\s*:\s*(\d+)/mi', $text, $cm)) {
        $correct = (int)$cm[1];
    }
    if ($wrong === null && preg_match('/^Błędne odpowiedzi\s*:\s*(\d+)/mi', $text, $wm)) {
        $wrong = (int)$wm[1];
    }
    if ($unanswered === null && preg_match('/^Brak odpowiedzi\s*:\s*(\d+)/mi', $text, $um)) {
        $unanswered = (int)$um[1];
    }
    if ($percentage === null && preg_match('/^Wynik procentowy\s*:\s*([\d.,]+)\s*%/mi', $text, $pcm)) {
        $percentage = (float)str_replace(',', '.', $pcm[1]);
    }
    if ($points === null && preg_match('/^Punkty\s*:\s*([\d.,]+)\s*\/\s*([\d.,]+)/mi', $text, $pm)) {
        $points = (float)str_replace(',', '.', $pm[1]);
        $maxPoints = (float)str_replace(',', '.', $pm[2]);
    } elseif ($points === null && preg_match('/^Punkty\s*:\s*([\d.,]+)/mi', $text, $pm)) {
        $points = (float)str_replace(',', '.', $pm[1]);
    }
    if ($durationSeconds === null && preg_match('/^Czas\s+trwania\s*:\s*(\d+)/mi', $text, $dm)) {
        $durationSeconds = (int)$dm[1];
    }
    if ($grade === null && preg_match('/^Ocena\s*:\s*([\d.,]+)/mi', $text, $gm)) {
        $grade = str_replace(',', '.', $gm[1]);
    }

    $avgTimePerQuestionSeconds = null;
    $avgTimePerQuestion = null;
    if ($durationSeconds !== null && $totalQuestions !== null && $totalQuestions > 0) {
        $avgTimePerQuestionSeconds = round($durationSeconds / $totalQuestions, 1);
        $avgTimePerQuestion = "{$avgTimePerQuestionSeconds} s";
    }

    $durStr = '-';
    if ($durationSeconds !== null) {
        $m = intdiv($durationSeconds, 60);
        $s = $durationSeconds % 60;
        $durStr = $m === 0 ? "{$s} s" : "{$m} min {$s} s";
    }

    if ($startedAt !== null && $startedAt !== '' && $startedAt !== '-') {
        $ts = strtotime($startedAt);
        if ($ts !== false && $ts > 0) {
            $startedAt = date('Y-m-d H:i:s', $ts);
        }
    }
    if ($finishedAt !== null && $finishedAt !== '' && $finishedAt !== '-') {
        $ts = strtotime($finishedAt);
        if ($ts !== false && $ts > 0) {
            $finishedAt = date('Y-m-d H:i:s', $ts);
        }
    } else {
        $finishedAt = date('Y-m-d H:i:s');
    }

    $attempt = update_registry(function (array &$registry) use (
        $ip, $studentName, $album, $group, $startedAt, $finishedAt,
        $durationSeconds, $durStr, $totalQuestions, $correct, $wrong, $unanswered,
        $avgTimePerQuestionSeconds, $avgTimePerQuestion,
        $points, $maxPoints, $percentage, $grade, $passed
    ): int {
        if (!isset($registry[$ip]) || !is_array($registry[$ip])) {
            $registry[$ip] = [
                'ip' => $ip,
                'firstCompletedAt' => $finishedAt,
                'attempts' => 0,
                'students' => [],
                'tests' => [],
            ];
        }

        $registry[$ip]['ip'] = $ip;
        $registry[$ip]['lastCompletedAt'] = $finishedAt;
        $registry[$ip]['startedAt'] = $startedAt ?: ($registry[$ip]['startedAt'] ?? $finishedAt);
        $registry[$ip]['finishedAt'] = $finishedAt;
        $registry[$ip]['attempts'] = (int) ($registry[$ip]['attempts'] ?? 0) + 1;

        $students = $registry[$ip]['students'] ?? [];
        if (!is_array($students)) {
            $students = [];
        }
        if ($studentName !== '' && !in_array($studentName, $students, true)) {
            $students[] = $studentName;
        }
        $registry[$ip]['students'] = array_slice($students, -20);
        $registry[$ip]['student'] = $studentName !== '' ? $studentName : ($registry[$ip]['student'] ?? 'Nieznany');
        $registry[$ip]['album'] = $album !== '' ? $album : ($registry[$ip]['album'] ?? '-');
        $registry[$ip]['group'] = $group !== '' ? $group : ($registry[$ip]['group'] ?? '-');

        $durStr = '-';
        if ($durationSeconds !== null) {
            $m = intdiv($durationSeconds, 60);
            $s = $durationSeconds % 60;
            $durStr = $m === 0 ? "{$s} s" : "{$m} min {$s} s";
        }

        $scoreStr = '-';
        if ($points !== null && $maxPoints !== null) {
            $scoreStr = round($points, 1) . ' / ' . round($maxPoints, 1);
        } elseif ($points !== null) {
            $scoreStr = (string)round($points, 1);
        }

        if ($points !== null) {
            $registry[$ip]['points'] = round($points, 1);
        }
        if ($maxPoints !== null) {
            $registry[$ip]['maxPoints'] = round($maxPoints, 1);
        }
        if ($scoreStr !== '-') {
            $registry[$ip]['score'] = $scoreStr;
        }
        if ($durationSeconds !== null) {
            $registry[$ip]['durationSeconds'] = $durationSeconds;
            $registry[$ip]['duration'] = $durStr;
        }
        if ($totalQuestions !== null) {
            $registry[$ip]['totalQuestions'] = $totalQuestions;
        }
        if ($correct !== null) {
            $registry[$ip]['correct'] = $correct;
        }
        if ($wrong !== null) {
            $registry[$ip]['wrong'] = $wrong;
        }
        if ($unanswered !== null) {
            $registry[$ip]['unanswered'] = $unanswered;
        }
        if ($avgTimePerQuestionSeconds !== null) {
            $registry[$ip]['avgTimePerQuestionSeconds'] = $avgTimePerQuestionSeconds;
            $registry[$ip]['avgTimePerQuestion'] = $avgTimePerQuestion;
        }
        if ($percentage !== null) {
            $registry[$ip]['percentage'] = $percentage;
        }
        if ($grade !== null) {
            $registry[$ip]['grade'] = $grade;
        }
        if ($passed !== null) {
            $registry[$ip]['passed'] = $passed;
        }

        $tests = $registry[$ip]['tests'] ?? [];
        if (!is_array($tests)) {
            $tests = [];
        }
        $tests[] = [
            'ip' => $ip,
            'startedAt' => $startedAt,
            'finishedAt' => $finishedAt,
            'durationSeconds' => $durationSeconds,
            'duration' => $durStr,
            'attemptNumber' => $registry[$ip]['attempts'],
            'student' => $studentName !== '' ? $studentName : 'Nieznany',
            'album' => $album !== '' ? $album : '-',
            'group' => $group !== '' ? $group : '-',
            'totalQuestions' => $totalQuestions,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'avgTimePerQuestionSeconds' => $avgTimePerQuestionSeconds,
            'avgTimePerQuestion' => $avgTimePerQuestion,
            'points' => $points !== null ? round($points, 1) : null,
            'maxPoints' => $maxPoints !== null ? round($maxPoints, 1) : null,
            'score' => $scoreStr,
            'percentage' => $percentage,
            'grade' => $grade,
            'passed' => $passed,
        ];
        $registry[$ip]['tests'] = array_slice($tests, -50);

        return $registry[$ip]['attempts'];
    }, $paths['registryPath']);

    // Zapis / aktualizacja dedykowanego pliku statystyk .stat dla tego quizu
    $statsPath = $paths['statsPath'];
    $statsData = null;
    if (file_exists($statsPath)) {
        $rawStats = @file_get_contents($statsPath);
        if ($rawStats) {
            $statsData = json_decode($rawStats, true);
        }
    }
    if (!is_array($statsData)) {
        $statsData = [
            'version' => QUIZZ_APP_VERSION,
            'quiz' => $paths['slug'],
            'quizName' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
            'configFile' => $paths['confFile'],
            'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
            'createdAt' => date('Y-m-d H:i:s'),
            'updatedAt' => date('Y-m-d H:i:s'),
            'summary' => [],
            'records' => [],
            'ipRegistry' => []
        ];
    }

    $newRecordId = count($statsData['records'] ?? []) + 1;

    // Pobranie reguł rejestracji ze sekcji [stats_logging]
    $logRules = $config['stats_logging'] ?? [];
    $saveName = $logRules['save_student_name'] ?? true;
    $saveId = $logRules['save_student_id'] ?? true;
    $saveGroup = $logRules['save_student_group'] ?? true;
    $saveIp = $logRules['save_ip'] ?? ($logRules['save_ip_address'] ?? true);
    $saveTimes = $logRules['save_timestamps'] ?? true;

    // Preserve per-question points and maxPoints for detailed sheet and open grading
    $studentQuestions = [];
    if (is_array($data['questions'] ?? null)) {
        $qCountForMax = count($data['questions']);
        $defaultQuestionMaxPts = ($maxPoints !== null && $maxPoints > 0 && $qCountForMax > 0)
            ? round($maxPoints / $qCountForMax, 2)
            : (float)(aq_parse_quiz_conf($paths['confPath'])['pointsPerQuestion'] ?? 1.0);
        if ($defaultQuestionMaxPts <= 0) {
            $defaultQuestionMaxPts = 1.0;
        }
        foreach ($data['questions'] as $q) {
            $qNum = (int)($q['number'] ?? 0);
            $qText = (string)($q['question'] ?? '');
            $qType = (string)($q['type'] ?? 'single');
            $options = is_array($q['options'] ?? null) ? $q['options'] : [];
            $corrIdx = $q['correctIndex'] ?? null;
            $selIdx = $q['selectedIndex'] ?? null;
            $status = (string)($q['status'] ?? 'unanswered');
            $qPts = isset($q['points']) ? (float)$q['points'] : 0.0;
            $qMaxPts = (isset($q['maxPoints']) && is_numeric($q['maxPoints']) && (float)$q['maxPoints'] > 0)
                ? round((float)$q['maxPoints'], 2)
                : $defaultQuestionMaxPts;
            $qMod = (string)($q['module'] ?? '');
            $qLev = (string)($q['level'] ?? '');

            $studentAnswersText = [];
            $correctAnswersText = [];
            $studentAnswerText = (string)($q['studentAnswerText'] ?? $q['selectedAnswer'] ?? '');
            $modelAnswer = (string)($q['modelAnswer'] ?? $q['correctAnswer'] ?? '');

            if ($qType === 'open') {
                if ($studentAnswerText !== '') {
                    $studentAnswersText = [$studentAnswerText];
                }
                if ($modelAnswer !== '') {
                    $correctAnswersText = [$modelAnswer];
                }
            } else {
                if (is_array($selIdx)) {
                    foreach ($selIdx as $si) {
                        if (isset($options[$si])) {
                            $studentAnswersText[] = chr(65 + (int)$si) . '. ' . $options[$si];
                        }
                    }
                } elseif ($selIdx !== null && $selIdx !== '' && isset($options[$selIdx])) {
                    $studentAnswersText[] = chr(65 + (int)$selIdx) . '. ' . $options[$selIdx];
                }

                if (is_array($corrIdx)) {
                    foreach ($corrIdx as $ci) {
                        if (isset($options[$ci])) {
                            $correctAnswersText[] = chr(65 + (int)$ci) . '. ' . $options[$ci];
                        }
                    }
                } elseif ($corrIdx !== null && $corrIdx !== '' && isset($options[$corrIdx])) {
                    $correctAnswersText[] = chr(65 + (int)$corrIdx) . '. ' . $options[$corrIdx];
                }
            }

            $studentQuestions[] = [
                'number' => $qNum,
                'id' => $q['id'] ?? $qNum,
                'module' => $qMod,
                'level' => $qLev,
                'type' => $qType,
                'question' => $qText,
                'options' => $options,
                'correctIndex' => $corrIdx,
                'selectedIndex' => $selIdx,
                'studentAnswerText' => $studentAnswerText,
                'modelAnswer' => $modelAnswer,
                'studentAnswersText' => $studentAnswersText,
                'correctAnswersText' => $correctAnswersText,
                'status' => $status,
                'points' => $qPts,
                'maxPoints' => $qMaxPts
            ];
        }
    }

    $cleanAlbum = preg_replace('/[^A-Za-z0-9_-]/', '', $album ?: 'student');
    $timeSlug = date('Ymd_His');
    $attemptFileName = "attempt_{$paths['slug']}_{$newRecordId}_{$cleanAlbum}_{$timeSlug}.json";
    $attemptPath = $paths['statDir'] . '/' . $attemptFileName;

    // Plik próby studenta zapisujemy zawsze, aby nauczyciel mógł zweryfikować arkusz pracy i odpowiedzi
    $attemptData = [
        'version' => QUIZZ_APP_VERSION,
        'attemptFile' => $attemptFileName,
        'recordId' => $newRecordId,
        'quiz' => $paths['slug'],
        'quizName' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
        'configFile' => $paths['confFile'],
        'subject' => ucwords(str_replace(['.conf', '_'], ['', ' '], $paths['confFile'])),
        'student' => [
            'fullName' => $saveName ? ($studentName !== '' ? $studentName : 'Student') : 'Anonim',
            'studentId' => $saveId ? ($album !== '' ? $album : '-') : '-',
            'group' => $saveGroup ? ($group !== '' ? $group : '-') : '-',
            'ip' => $saveIp ? $ip : '-'
        ],
        'test' => [
            'startedAt' => $saveTimes ? ($startedAt ?: $finishedAt) : '-',
            'finishedAt' => $saveTimes ? $finishedAt : '-',
            'durationSeconds' => $durationSeconds !== null ? (int)$durationSeconds : 0,
            'duration' => $durStr,
            'points' => $points !== null ? round((float)$points, 1) : 0.0,
            'maxPoints' => $maxPoints !== null ? round((float)$maxPoints, 1) : (float)$totalQuestions,
            'percentage' => $percentage !== null ? round((float)$percentage, 1) : 0.0,
            'grade' => $grade !== null ? (string)$grade : '2.0',
            'passed' => $passed !== null ? (bool)$passed : ($grade !== '2.0'),
            'totalQuestions' => $totalQuestions,
            'correct' => $correct !== null ? (int)$correct : 0,
            'wrong' => $wrong !== null ? (int)$wrong : 0,
            'unanswered' => $unanswered !== null ? (int)$unanswered : 0,
            'avgTimePerQuestionSeconds' => $avgTimePerQuestionSeconds,
            'avgTimePerQuestion' => $avgTimePerQuestion,
            'repeatAttempt' => $repeatAttempt
        ],
        'modules' => is_array($data['modules'] ?? null) ? $data['modules'] : [],
        'questions' => $studentQuestions,
        'createdAt' => date('Y-m-d H:i:s')
    ];

    @file_put_contents($attemptPath, json_encode($attemptData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
    @chmod($attemptPath, 0664);

    $newRecord = [
        'id' => $newRecordId,
        'quiz' => $paths['slug'],
        'student' => $saveName ? ($studentName !== '' ? $studentName : 'Student') : 'Anonim',
        'studentId' => $saveId ? ($album !== '' ? $album : '-') : '-',
        'group' => $saveGroup ? ($group !== '' ? $group : '-') : '-',
        'startedAt' => $saveTimes ? ($startedAt ?: $finishedAt) : '-',
        'finishedAt' => $saveTimes ? $finishedAt : '-',
        'durationSeconds' => $durationSeconds !== null ? (int)$durationSeconds : 0,
        'duration' => $durStr,
        'points' => $points !== null ? round((float)$points, 1) : 0.0,
        'maxPoints' => $maxPoints !== null ? round((float)$maxPoints, 1) : (float)$totalQuestions,
        'percentage' => $percentage !== null ? round((float)$percentage, 1) : 0.0,
        'grade' => $grade !== null ? (string)$grade : '2.0',
        'passed' => $passed !== null ? (bool)$passed : ($grade !== '2.0'),
        'totalQuestions' => $totalQuestions,
        'correct' => $correct !== null ? (int)$correct : 0,
        'wrong' => $wrong !== null ? (int)$wrong : 0,
        'unanswered' => $unanswered !== null ? (int)$unanswered : 0,
        'avgTimePerQuestionSeconds' => $avgTimePerQuestionSeconds,
        'avgTimePerQuestion' => $avgTimePerQuestion,
        'ip' => $saveIp ? $ip : '-',
        'repeatAttempt' => $repeatAttempt,
        'modules' => is_array($data['modules'] ?? null) ? $data['modules'] : [],
        'attemptFile' => $attemptFileName,
        'hasAnswers' => !empty($studentQuestions),
        'questions' => $studentQuestions
    ];

    if (!isset($statsData['records']) || !is_array($statsData['records'])) {
        $statsData['records'] = [];
    }
    $statsData['records'][] = $newRecord;
    $statsData['updatedAt'] = date('Y-m-d H:i:s');
    $statsData['summary'] = compute_quiz_summary($statsData['records']);
    $statsData['ipRegistry'] = read_registry($paths['registryPath']);

    // Statystyki zapisujemy wyłącznie do dedykowanego pliku *.stat w formacie JSON
    @file_put_contents($paths['statsPath'], json_encode($statsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
    @chmod($paths['statsPath'], 0664);

    // Usuwamy ewentualną aktywną sesję studenta z rejestru bieżących sesji na żywo
    $submittedSessId = (string)($data['sessionId'] ?? $decoded['sessionId'] ?? '');
    remove_active_session($submittedSessId, $album, $ip);

    $finalResponse = [
        'ok' => true,
        'ip' => $ip,
        'attempt' => $attempt,
        'repeatAttempt' => $repeatAttempt,
        'maxAttemptsPerIp' => $maxAttempts,
        'statsFile' => $paths['statsFile'],
        'attemptFile' => $attemptFileName,
        'blockRepeatIp' => (bool) ($config['block_repeat_ip'] ?? false),
    ];
    if (!empty($GLOBALS['QUIZ_SUBMIT_GRADING'])) {
        $finalResponse['grading'] = $GLOBALS['QUIZ_SUBMIT_GRADING'];
    }
    respond($finalResponse);
}

respond(['ok' => false, 'error' => __t('api.invalid_request_method')], 405);
