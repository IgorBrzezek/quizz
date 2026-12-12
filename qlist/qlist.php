<?php
declare(strict_types=1);

require_once __DIR__ . '/../version.php';
require_once __DIR__ . '/../i18n.php';
I18nManager::init('EN');

// ==============================================================================
// qlist.php - Moduł Question List (Przeglądarka pytań i arkusz odpytywania)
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

require_once __DIR__ . '/../panel/auth.php';
quiz_admin_require();

$baseDir = dirname(__DIR__);
$questionsDir = $baseDir . '/questions';
$confDir = $baseDir . '/config_files';

// 1. Ustalenie aktywnej konfiguracji quizu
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

// 2. Parsowanie sekcji [files] w aktywnej konfiguracji
$activeConfPath = $confDir . '/' . $activeConfigName;
if (!file_exists($activeConfPath) && file_exists($baseDir . '/' . $activeConfigName)) {
    $activeConfPath = $baseDir . '/' . $activeConfigName;
}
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

// 3. Funkcja pomocnicza: odczyt i parsowanie pojedynczego pliku pytań
function parse_question_file_content(string $filePath): ?array
{
    if (!file_exists($filePath) || !is_readable($filePath)) {
        return null;
    }
    $fileName = basename($filePath);
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $fileSize = filesize($filePath) ?: 0;
    $raw = @file_get_contents($filePath);
    if ($raw === false) {
        return null;
    }

    $meta = [
        'file_name' => $fileName,
        'short_name' => '',
        'full_name' => '',
        'version' => '1.0.0',
        'date' => date('Y-m-d', filemtime($filePath) ?: time()),
        'level' => '3.0',
        'source' => 'exercises',
        'format' => $ext,
        'category' => 'single',
        'type' => 'single',
        'file_size' => $fileSize,
        'nazwa_skrocona' => '',
        'nazwa_pelna' => '',
        'wersja' => '1.0.0',
        'data' => date('Y-m-d', filemtime($filePath) ?: time()),
        'rodzaj' => 'single'
    ];

    $questions = [];

    if ($ext === 'json') {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }

        $rawList = [];
        if (isset($data['questions']) && is_array($data['questions'])) {
            $rawList = $data['questions'];
            $short = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
            $full = (string)($data['full_name'] ?? $data['fullName'] ?? $data['nazwa_pelna'] ?? '');
            $ver = (string)($data['version'] ?? $data['wersja'] ?? '1.0.0');
            $dt = (string)($data['date'] ?? $data['data'] ?? $meta['date']);
            $cat = (string)($data['category'] ?? $data['kind'] ?? $data['rodzaj'] ?? $data['type'] ?? $data['typ'] ?? 'single');
            $meta['short_name'] = $meta['nazwa_skrocona'] = $short;
            $meta['full_name'] = $meta['nazwa_pelna'] = $full;
            $meta['version'] = $meta['wersja'] = $ver;
            $meta['date'] = $meta['data'] = $dt;
            $meta['category'] = $meta['rodzaj'] = $meta['type'] = $cat;
            $rawLvl = $data['level'] ?? $data['poziom'] ?? null;
            if ($rawLvl !== null && $rawLvl !== '') {
                $lvlNorm = trim(str_replace(',', '.', (string)$rawLvl));
                if (is_numeric($lvlNorm) && (float)$lvlNorm >= 0) {
                    $meta['level'] = sprintf('%.1f', (float)$lvlNorm);
                }
            }
            $rawSrc = strtolower(trim((string)($data['source'] ?? $data['zrodlo'] ?? '')));
            if (in_array($rawSrc, ['lectures', 'lecture', 'wyklady', 'wyklad', 'w', 'l'], true)) {
                $meta['source'] = 'lectures';
            } elseif (in_array($rawSrc, ['exercises', 'exercise', 'zadania', 'zadanie', 'cwiczenia', 'z', 'e'], true)) {
                $meta['source'] = 'exercises';
            }
        } elseif (isset($data['pytania']) && is_array($data['pytania'])) {
            $rawList = $data['pytania'];
            $short = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
            $full = (string)($data['full_name'] ?? $data['fullName'] ?? $data['nazwa_pelna'] ?? '');
            $ver = (string)($data['version'] ?? $data['wersja'] ?? '1.0.0');
            $dt = (string)($data['date'] ?? $data['data'] ?? $meta['date']);
            $cat = (string)($data['category'] ?? $data['kind'] ?? $data['rodzaj'] ?? $data['type'] ?? $data['typ'] ?? 'single');
            $meta['short_name'] = $meta['nazwa_skrocona'] = $short;
            $meta['full_name'] = $meta['nazwa_pelna'] = $full;
            $meta['version'] = $meta['wersja'] = $ver;
            $meta['date'] = $meta['data'] = $dt;
            $meta['category'] = $meta['rodzaj'] = $meta['type'] = $cat;
            $rawLvl = $data['level'] ?? $data['poziom'] ?? null;
            if ($rawLvl !== null && $rawLvl !== '') {
                $lvlNorm = trim(str_replace(',', '.', (string)$rawLvl));
                if (is_numeric($lvlNorm) && (float)$lvlNorm >= 0) {
                    $meta['level'] = sprintf('%.1f', (float)$lvlNorm);
                }
            }
            $rawSrc = strtolower(trim((string)($data['source'] ?? $data['zrodlo'] ?? '')));
            if (in_array($rawSrc, ['lectures', 'lecture', 'wyklady', 'wyklad', 'w', 'l'], true)) {
                $meta['source'] = 'lectures';
            } elseif (in_array($rawSrc, ['exercises', 'exercise', 'zadania', 'zadanie', 'cwiczenia', 'z', 'e'], true)) {
                $meta['source'] = 'exercises';
            }
        } else {
            $rawList = $data;
        }

        $globalHasOpen = false;
        $globalHasMulti = false;

        foreach ($rawList as $idx => $item) {
            if (!is_array($item)) continue;
            $taskNum = (int)($item['task_number'] ?? $item['taskNumber'] ?? $item['numer_zadania'] ?? 1);
            $qNum = (int)($item['question_number'] ?? $item['questionNumber'] ?? $item['numer_pytania'] ?? ($idx + 1));
            $qText = trim((string)($item['question'] ?? $item['pytanie'] ?? ''));

            $isOpen = (($item['type'] ?? $item['typ'] ?? '') === 'open' || (isset($item['answer']) && !isset($item['answers']) && !isset($item['options'])) || (isset($item['odpowiedz']) && !isset($item['odpowiedzi']) && !isset($item['options'])));
            $isMulti = false;
            $options = [];
            $correctIndices = [];
            $modelAnswer = '';

            if ($isOpen) {
                $globalHasOpen = true;
                $modelAnswer = trim((string)($item['answer'] ?? $item['odpowiedz'] ?? $item['modelAnswer'] ?? ''));
                $qType = 'open';
            } else {
                $rawOptions = $item['answers'] ?? $item['odpowiedzi'] ?? $item['options'] ?? [];
                if (is_array($rawOptions)) {
                    foreach ($rawOptions as $opt) {
                        $options[] = trim((string)$opt);
                    }
                }

                $corrMulti = $item['correct_answers'] ?? $item['correctAnswers'] ?? $item['poprawne_odpowiedzi'] ?? null;
                $corrSingle = $item['correct_answer'] ?? $item['correctAnswer'] ?? $item['poprawna_odpowiedz'] ?? null;

                if (isset($corrMulti) && is_array($corrMulti)) {
                    $correctIndices = array_map('intval', $corrMulti);
                    if (count($correctIndices) > 1) {
                        $isMulti = true;
                        $globalHasMulti = true;
                    }
                } elseif (isset($corrSingle)) {
                    if (is_array($corrSingle)) {
                        $correctIndices = array_map('intval', $corrSingle);
                        if (count($correctIndices) > 1) {
                            $isMulti = true;
                            $globalHasMulti = true;
                        }
                    } else {
                        $correctIndices = [(int)$corrSingle];
                    }
                } else {
                    $correctIndices = [0];
                }

                $qType = $isMulti ? 'multi' : 'single';
            }

            $explanation = trim((string)($item['wyjasnienie'] ?? $item['explanation'] ?? ''));

            $questions[] = [
                'index' => $idx + 1,
                'task_num' => $taskNum,
                'task_number' => $taskNum,
                'numer_zadania' => $taskNum,
                'question_num' => $qNum,
                'question_number' => $qNum,
                'numer_pytania' => $qNum,
                'type' => $qType,
                'typ' => $qType,
                'question' => $qText,
                'pytanie' => $qText,
                'options' => $options,
                'answers' => $options,
                'odpowiedzi' => $options,
                'correct_indices' => $correctIndices,
                'correct_answer' => $isMulti ? $correctIndices : ($correctIndices[0] ?? 0),
                'poprawna_odpowiedz' => $isMulti ? $correctIndices : ($correctIndices[0] ?? 0),
                'correct_answers' => $correctIndices,
                'poprawne_odpowiedzi' => $correctIndices,
                'model_answer' => $modelAnswer,
                'answer' => $modelAnswer,
                'odpowiedz' => $modelAnswer,
                'explanation' => $explanation,
                'wyjasnienie' => $explanation
            ];
        }

        if ($globalHasOpen) {
            $meta['rodzaj'] = 'open';
        } elseif ($globalHasMulti) {
            $meta['rodzaj'] = 'multi';
        }

    } elseif ($ext === 'txt') {
        $lines = preg_split('/\r?\n/', $raw) ?: [];

        // Odczyt metadanych z komentarzy # na początku
        foreach ($lines as $l) {
            $tr = trim($l);
            if (!$tr) continue;
            if (!str_starts_with($tr, '#')) break;
            $b = ltrim($tr, "# \t");
            if (preg_match('/^(?:short[\s_]*name|nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $meta['short_name'] = $meta['nazwa_skrocona'] = trim($m[1]);
            } elseif (preg_match('/^(?:full[\s_]*name|nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $meta['full_name'] = $meta['nazwa_pelna'] = trim($m[1]);
            } elseif (preg_match('/^(?:version|wersja)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $meta['version'] = $meta['wersja'] = trim($m[1]);
            } elseif (preg_match('/^(?:date|data)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $meta['date'] = $meta['data'] = trim($m[1]);
            }
        }

        // Podział na bloki pytań
        $rawBlocks = preg_split('/\n\s*\n/', trim($raw)) ?: [];
        $qIdx = 0;
        $currentTaskNum = 1;

        foreach ($rawBlocks as $block) {
            $bLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $block) ?: []), function($ln) {
                return $ln !== '' && !str_starts_with($ln, '#');
            }));
            if (empty($bLines)) continue;

            $lIdx = 0;
            // Sprawdzenie oznaczenia zadania [1] lub [zadanie 1]
            if (preg_match('/^\[(?:zadanie\s*)?(\d+)\]$/i', $bLines[$lIdx], $mTask)) {
                $currentTaskNum = (int)$mTask[1];
                $lIdx++;
            }

            if ($lIdx >= count($bLines)) continue;

            $qNum = $qIdx + 1;
            $qText = '';
            // Sprawdzenie numeru pytania (1) lub 1.
            if (preg_match('/^\((\d+)\)\s*(.*)$/', $bLines[$lIdx], $mQ)) {
                $qNum = (int)$mQ[1];
                $qText = trim($mQ[2]);
            } elseif (preg_match('/^(\d+)[\.\)]\s*(.*)$/', $bLines[$lIdx], $mQ)) {
                $qNum = (int)$mQ[1];
                $qText = trim($mQ[2]);
            } else {
                $qText = $bLines[$lIdx];
            }
            $lIdx++;

            $rawAnswers = array_slice($bLines, $lIdx);
            $options = [];
            $correctIndices = [];

            foreach ($rawAnswers as $aIdx => $ans) {
                $isCorrect = false;
                $cleanAns = $ans;
                if (str_starts_with($cleanAns, '*')) {
                    $isCorrect = true;
                    $cleanAns = trim(substr($cleanAns, 1));
                } elseif (preg_match('/^\(\*\)\s*/', $cleanAns)) {
                    $isCorrect = true;
                    $cleanAns = preg_replace('/^\(\*\)\s*/', '', $cleanAns);
                } elseif (preg_match('/^\[x\]\s*/i', $cleanAns)) {
                    $isCorrect = true;
                    $cleanAns = preg_replace('/^\[x\]\s*/i', '', $cleanAns);
                }

                $cleanAns = preg_replace('/^[A-Ha-h][\.\)]\s+/', '', $cleanAns);
                $options[] = trim($cleanAns);
                if ($isCorrect) {
                    $correctIndices[] = $aIdx;
                }
            }

            if (empty($correctIndices)) {
                // Standard dla pytań TXT bez gwiazdki: pierwsza odpowiedź jest poprawna
                $correctIndices = [0];
            }

            $isMulti = count($correctIndices) > 1;

            $qIdx++;
            $qType = $isMulti ? 'multi' : 'single';
            $questions[] = [
                'index' => $qIdx,
                'task_num' => $currentTaskNum,
                'numer_zadania' => $currentTaskNum,
                'task_number' => $currentTaskNum,
                'question_num' => $qNum,
                'numer_pytania' => $qNum,
                'question_number' => $qNum,
                'type' => $qType,
                'typ' => $qType,
                'question' => $qText,
                'pytanie' => $qText,
                'options' => $options,
                'answers' => $options,
                'odpowiedzi' => $options,
                'correct_indices' => $correctIndices,
                'correct_answer' => count($correctIndices) === 1 ? ($options[$correctIndices[0]] ?? '') : '',
                'poprawna_odpowiedz' => count($correctIndices) === 1 ? ($options[$correctIndices[0]] ?? '') : '',
                'correct_answers' => array_map(function($ci) use ($options) { return $options[$ci] ?? ''; }, $correctIndices),
                'poprawne_odpowiedzi' => array_map(function($ci) use ($options) { return $options[$ci] ?? ''; }, $correctIndices),
                'model_answer' => '',
                'answer' => '',
                'odpowiedz' => '',
                'explanation' => '',
                'wyjasnienie' => ''
            ];
        }
    }

    if (($meta['short_name'] ?? '') === '' && ($meta['nazwa_skrocona'] ?? '') === '') {
        if (preg_match('/^([A-Za-z0-9]+)_/i', $fileName, $m)) {
            $meta['short_name'] = $meta['nazwa_skrocona'] = strtoupper($m[1]);
        } else {
            $meta['short_name'] = $meta['nazwa_skrocona'] = pathinfo($fileName, PATHINFO_FILENAME);
        }
    } elseif (($meta['short_name'] ?? '') === '') {
        $meta['short_name'] = $meta['nazwa_skrocona'];
    } elseif (($meta['nazwa_skrocona'] ?? '') === '') {
        $meta['nazwa_skrocona'] = $meta['short_name'];
    }

    if (($meta['full_name'] ?? '') === '' && ($meta['nazwa_pelna'] ?? '') === '') {
        $meta['full_name'] = $meta['nazwa_pelna'] = $fileName;
    } elseif (($meta['full_name'] ?? '') === '') {
        $meta['full_name'] = $meta['nazwa_pelna'];
    } elseif (($meta['nazwa_pelna'] ?? '') === '') {
        $meta['nazwa_pelna'] = $meta['full_name'];
    }

    // Podział na zadania
    $tasks = [];
    $taskNumbers = [];
    foreach ($questions as $q) {
        $tNum = $q['task_num'];
        $taskNumbers[$tNum] = true;
        if (!isset($tasks[$tNum])) {
            $tasks[$tNum] = [
                'task_num' => $tNum,
                'questions' => []
            ];
        }
        $tasks[$tNum]['questions'][] = $q;
    }
    ksort($tasks, SORT_NUMERIC);

    $hasTasks = count($tasks) > 1;

    return [
        'meta' => $meta,
        'has_tasks' => $hasTasks,
        'tasks' => $tasks,
        'questions' => $questions,
        'pytania' => $questions,
        'total_questions' => count($questions)
    ];
}

// 4. AJAX API Endpoint: pobieranie danych pliku
if (isset($_GET['action']) && $_GET['action'] === 'get_file_data') {
    $reqFile = basename((string)($_GET['file'] ?? ''));
    if ($reqFile === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $reqFile)) {
        echo json_encode(['ok' => false, 'error' => 'Niepoprawna nazwa pliku.']);
        exit;
    }
    $targetPath = $questionsDir . '/' . $reqFile;
    $parsed = parse_question_file_content($targetPath);
    if ($parsed === null) {
        echo json_encode(['ok' => false, 'error' => __t('qlist.err_file_load', [], 'Failed to load or parse file.')]);
        exit;
    }
    echo json_encode(['ok' => true, 'data' => $parsed], JSON_UNESCAPED_UNICODE);
    exit;
}

// 5. Skanowanie katalogu questions/ pod kątem listy dostępnych plików
$allFiles = [];
$activeQuizFiles = [];
$jsonCount = 0;
$txtCount = 0;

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
        $category = 'single';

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
                    if (!empty($data['category'])) $category = (string)$data['category'];
                    elseif (!empty($data['kind'])) $category = (string)$data['kind'];
                    elseif (!empty($data['rodzaj'])) $category = (string)$data['rodzaj'];
                    elseif (!empty($data['type'])) $category = (string)$data['type'];
                    elseif (!empty($data['typ'])) $category = (string)$data['typ'];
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
            'category' => $category,
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'rodzaj' => $category,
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

    // TXT files
    $txtGlobs = glob($questionsDir . '/*.txt') ?: [];
    natcasesort($txtGlobs);
    foreach ($txtGlobs as $fp) {
        $b = basename($fp);
        $raw = @file_get_contents($fp);
        $cnt = 0;
        $shortName = '';
        $fullName = '';
        $version = '1.0.0';
        $fileDate = date('Y-m-d', @filemtime($fp) ?: time());

        if ($raw !== false) {
            $lines = preg_split('/\r?\n/', $raw) ?: [];
            foreach ($lines as $l) {
                $tr = trim($l);
                if (!$tr) continue;
                if (!str_starts_with($tr, '#')) break;
                $c = ltrim($tr, "# \t");
                if (preg_match('/^(?:short[\s_]*name|nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i', $c, $m)) $shortName = trim($m[1]);
                elseif (preg_match('/^(?:full[\s_]*name|nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i', $c, $m)) $fullName = trim($m[1]);
                elseif (preg_match('/^(?:wersja|version)\s*[:=]\s*(.+)$/i', $c, $m)) $version = trim($m[1]);
                elseif (preg_match('/^(?:data|date)\s*[:=]\s*(.+)$/i', $c, $m)) $fileDate = trim($m[1]);
            }
            $cnt = count(array_filter(preg_split('/\n\s*\n/', trim($raw))));
        }

        if ($shortName === '') {
            $shortName = pathinfo($b, PATHINFO_FILENAME);
        }
        if ($fullName === '') {
            $fullName = $b;
        }

        $item = [
            'name' => $b,
            'format' => 'txt',
            'count' => $cnt,
            'size' => @filesize($fp) ?: 0,
            'short_name' => $shortName,
            'full_name' => $fullName,
            'version' => $version,
            'date' => $fileDate,
            'category' => 'single',
            'nazwa_skrocona' => $shortName,
            'nazwa_pelna' => $fullName,
            'wersja' => $version,
            'data' => $fileDate,
            'rodzaj' => 'single',
            'in_active_quiz' => isset($activeConfFilesMap[$b]),
            'draw_count' => $activeConfFilesMap[$b] ?? null,
            'label' => "TXT: {$b} [" . __t('quizz.questions_unit', ['count' => $cnt], "{$cnt} questions") . " | v{$version}]"
        ];
        $allFiles[] = $item;
        $txtCount++;
        if (isset($activeConfFilesMap[$b])) {
            $activeQuizFiles[] = $item;
        }
    }
}

$allCount = count($allFiles);

// 6. Ustalenie wybranego pliku
$selectedFileName = '';
if (!empty($_GET['file'])) {
    $cand = basename((string)$_GET['file']);
    foreach ($allFiles as $f) {
        if ($f['name'] === $cand) {
            $selectedFileName = $cand;
            break;
        }
    }
}
if ($selectedFileName === '') {
    if (!empty($activeQuizFiles)) {
        $selectedFileName = $activeQuizFiles[0]['name'];
    } elseif (!empty($allFiles)) {
        $selectedFileName = $allFiles[0]['name'];
    }
}

// 7. Wstępne sparsowanie wybranego pliku na serwerze
$initialParsedData = null;
if ($selectedFileName !== '') {
    $initialParsedData = parse_question_file_content($questionsDir . '/' . $selectedFileName);
}

$initialDataPayload = [
    'files' => $allFiles,
    'selectedFile' => $selectedFileName,
    'parsedData' => $initialParsedData,
    'activeConfig' => $activeConfigName,
    'appVersion' => QUIZZ_APP_VERSION
];
?>
<!DOCTYPE html>
<html lang="<?= strtolower(htmlspecialchars(I18nManager::getLanguage())) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(__t('qlist.page_title', [], 'Question List - Question Browser')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="../images/favicon-32x32.png">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="../images/apple-touch-icon.png">
<link rel="stylesheet" href="../panel/css/common.css?v=<?= QUIZZ_APP_VERSION ?>">
<style>
* {
  box-sizing: border-box;
  border-radius: 0 !important;
}

[hidden] {
  display: none !important;
}

body {
  background: #f1f5f9;
  color: #0f172a;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
  line-height: 1.5;
  margin: 0;
  padding: 0;
}

/* TOPBAR */
header.topbar {
  background: #1e3a8a;
  color: #ffffff;
  padding: 12px 0;
  border-bottom: 3px solid #2563eb;
}

.topbar-inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}

.brand-badge {
  background: #2563eb;
  color: #ffffff;
  font-weight: 800;
  font-size: 1.1rem;
  padding: 6px 12px;
  letter-spacing: 0.5px;
}

.brand-title {
  font-size: 1.25rem;
  margin: 0;
  font-weight: 700;
  line-height: 1.2;
}

.brand-version {
  font-size: 0.78rem;
  color: #bfdbfe;
}

.topbar-actions .btn {
  font-size: 0.8rem;
  font-weight: 700;
  padding: 6px 12px;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

/* GŁÓWNY UKŁAD */
.main-layout {
  padding: 20px 0 40px;
}

/* PASEK WYBORU PLIKU */
.filter-toolbar {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  padding: 14px 18px;
  margin-bottom: 18px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.filter-row-top {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
}

.format-tabs {
  display: inline-flex;
  border: 1px solid #cbd5e1;
  background: #f8fafc;
}

.format-tab-btn {
  background: transparent;
  border: none;
  border-right: 1px solid #cbd5e1;
  padding: 7px 14px;
  font-size: 0.82rem;
  font-weight: 700;
  color: #475569;
  cursor: pointer;
  transition: all 0.15s ease-in-out;
}

.format-tab-btn:last-child {
  border-right: none;
}

.format-tab-btn.active {
  background: #1e3a8a;
  color: #ffffff;
}

.search-box-wrap {
  position: relative;
  flex: 1;
  min-width: 240px;
  max-width: 480px;
  display: flex;
  align-items: center;
}

.search-input {
  width: 100%;
  padding: 7px 32px 7px 10px;
  font-size: 0.85rem;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
}

.search-input:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 1px #2563eb;
}

.search-clear-btn {
  position: absolute;
  right: 8px;
  background: none;
  border: none;
  color: #64748b;
  font-weight: 700;
  font-size: 14px;
  cursor: pointer;
  padding: 0;
  line-height: 1;
}

.search-wildcard-hint {
  font-size: 0.76rem;
  color: #64748b;
}

.file-select-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.file-select-label {
  font-size: 0.82rem;
  font-weight: 700;
  color: #334155;
  white-space: nowrap;
}

.file-select-input {
  flex: 1;
  min-width: 280px;
  padding: 8px 12px;
  font-size: 0.86rem;
  font-weight: 600;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #0f172a;
}

.file-select-input:focus {
  outline: none;
  border-color: #2563eb;
}

.match-count-badge {
  font-size: 0.78rem;
  color: #475569;
  font-weight: 600;
  white-space: nowrap;
}

/* KARTA INFORMACJI O PLIKU */
.meta-card {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-left: 5px solid #2563eb;
  padding: 16px 20px;
  margin-bottom: 20px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.meta-header-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}

.meta-title {
  font-size: 1.25rem;
  font-weight: 800;
  color: #1e3a8a;
  margin: 0 0 4px 0;
  line-height: 1.3;
}

.meta-subtitle {
  font-size: 0.86rem;
  color: #475569;
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.badge-tag {
  display: inline-block;
  padding: 2px 8px;
  font-size: 0.74rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.badge-single {
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}

.badge-multi {
  background: #f5f3ff;
  color: #6d28d9;
  border: 1px solid #ddd6fe;
}

.badge-open {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fde68a;
}

.badge-active-conf {
  background: #f0fdf4;
  color: #15803d;
  border: 1px solid #bbf7d0;
}

.meta-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px;
  background: #f8fafc;
  padding: 12px 16px;
  border: 1px solid #e2e8f0;
}

.meta-item-label {
  font-size: 0.72rem;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  color: #64748b;
  font-weight: 700;
}

.meta-item-val {
  font-size: 0.9rem;
  font-weight: 700;
  color: #0f172a;
}

/* PASEK NARZĘDZI ODPYTYWANIA WYKŁADOWCY */
.examiner-toolbar {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  padding: 12px 18px;
  margin-bottom: 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.examiner-left {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.examiner-right {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.btn-examiner {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  color: #0f172a;
  padding: 7px 14px;
  font-size: 0.82rem;
  font-weight: 700;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  transition: all 0.15s ease-in-out;
}

.btn-examiner:hover {
  background: #f1f5f9;
  border-color: #94a3b8;
}

.btn-examiner.active {
  background: #1e3a8a;
  border-color: #1e3a8a;
  color: #ffffff;
}

.btn-random-q {
  background: #2563eb;
  border: 1px solid #2563eb;
  color: #ffffff;
}

.btn-random-q:hover {
  background: #1d4ed8;
  border-color: #1d4ed8;
}

.q-search-box {
  padding: 7px 10px;
  font-size: 0.82rem;
  border: 1px solid #cbd5e1;
  min-width: 220px;
}

.q-search-box:focus {
  outline: none;
  border-color: #2563eb;
}

/* SPIS TREŚCI ZADAŃ (TOC) */
.toc-card {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  padding: 16px 20px;
  margin-bottom: 20px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.toc-header-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 12px;
  border-bottom: 1px solid #e2e8f0;
  padding-bottom: 8px;
}

.toc-heading {
  font-size: 1rem;
  font-weight: 800;
  color: #1e3a8a;
  margin: 0;
  display: flex;
  align-items: center;
  gap: 8px;
}

.toc-actions {
  display: flex;
  gap: 8px;
}

.toc-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
  gap: 8px;
}

.toc-chip {
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  padding: 8px 10px;
  cursor: pointer;
  text-decoration: none;
  color: #0f172a;
  display: flex;
  flex-direction: column;
  transition: all 0.15s ease-in-out;
  text-align: center;
}

.toc-chip:hover {
  background: #eff6ff;
  border-color: #3b82f6;
  color: #1d4ed8;
}

.toc-chip-num {
  font-size: 0.82rem;
  font-weight: 800;
}

.toc-chip-count {
  font-size: 0.72rem;
  color: #64748b;
  margin-top: 2px;
}

/* SEKCJE ZADAŃ */
.task-section {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  margin-bottom: 18px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.task-section-header {
  background: #f8fafc;
  border-bottom: 1px solid #cbd5e1;
  padding: 12px 18px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  cursor: pointer;
  user-select: none;
  transition: background 0.15s ease;
}

.task-section-header:hover {
  background: #f1f5f9;
}

.task-section-title-wrap {
  display: flex;
  align-items: center;
  gap: 10px;
}

.task-section-title {
  font-size: 1.05rem;
  font-weight: 800;
  color: #1e3a8a;
  margin: 0;
}

.task-badge-count {
  background: #e2e8f0;
  color: #334155;
  font-size: 0.75rem;
  font-weight: 700;
  padding: 2px 8px;
}

.task-fold-btn {
  background: none;
  border: none;
  font-size: 0.82rem;
  font-weight: 700;
  color: #2563eb;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 6px;
}

.task-section-body {
  padding: 16px 18px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.task-section.is-folded .task-section-body {
  display: none !important;
}

/* KARTA PYTANIA */
.question-card {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  padding: 16px 18px;
  transition: box-shadow 0.2s ease, border-color 0.2s ease;
  position: relative;
}

.question-card:hover {
  border-color: #94a3b8;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
}

.question-card.highlighted {
  border-color: #2563eb !important;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.35) !important;
  background: #f8fafc;
}

.question-meta-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 10px;
  border-bottom: 1px solid #f1f5f9;
  padding-bottom: 6px;
}

.question-number-badge {
  font-size: 0.84rem;
  font-weight: 800;
  color: #1e3a8a;
}

.question-type-indicator {
  font-size: 0.72rem;
  font-weight: 700;
  padding: 2px 7px;
  letter-spacing: 0.4px;
}

.question-text {
  font-size: 1.02rem;
  font-weight: 600;
  color: #0f172a;
  line-height: 1.5;
  margin: 0 0 14px 0;
}

/* LISTA ODPOWIEDZI */
.options-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.option-item {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 14px;
  border: 1px solid #e2e8f0;
  background: #ffffff;
  color: #334155;
  font-size: 0.92rem;
  line-height: 1.45;
  transition: all 0.15s ease;
}

.option-letter {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  background: #f1f5f9;
  border: 1px solid #cbd5e1;
  color: #475569;
  font-weight: 800;
  font-size: 0.78rem;
  flex-shrink: 0;
  margin-top: 1px;
}

.option-text {
  flex: 1;
}

.option-item.is-correct {
  background: #f0fdf4;
  border-color: #16a34a;
  color: #14532d;
  font-weight: 600;
}

.option-item.is-correct .option-letter {
  background: #16a34a;
  border-color: #15803d;
  color: #ffffff;
}

.correct-badge {
  margin-left: auto;
  font-size: 0.75rem;
  font-weight: 800;
  color: #15803d;
  background: #dcfce7;
  border: 1px solid #86efac;
  padding: 2px 8px;
  white-space: nowrap;
  flex-shrink: 0;
}

/* TRYB ODPYTYWANIA - ODPOWIEDZI ZAMASKOWANE */
body.mode-examination .option-item.is-correct {
  background: #ffffff;
  border-color: #e2e8f0;
  color: #334155;
  font-weight: normal;
}

body.mode-examination .option-item.is-correct .option-letter {
  background: #f1f5f9;
  border-color: #cbd5e1;
  color: #475569;
}

body.mode-examination .option-item.is-correct .correct-badge {
  display: none !important;
}

body.mode-examination .question-card.show-key .option-item.is-correct {
  background: #f0fdf4 !important;
  border-color: #16a34a !important;
  color: #14532d !important;
  font-weight: 600 !important;
}

body.mode-examination .question-card.show-key .option-item.is-correct .option-letter {
  background: #16a34a !important;
  border-color: #15803d !important;
  color: #ffffff !important;
}

body.mode-examination .question-card.show-key .option-item.is-correct .correct-badge {
  display: inline-block !important;
}

/* PRZYCISK POKAŻ KLUCZ W TRYBIE ODPYTYWANIA */
.btn-reveal-key {
  display: none;
  margin-top: 10px;
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  color: #2563eb;
  padding: 5px 10px;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
}

.btn-reveal-key:hover {
  background: #eff6ff;
  border-color: #3b82f6;
}

body.mode-examination .btn-reveal-key {
  display: inline-block;
}

/* WZORCOWA ODPOWIEDŹ DLA PYTAŃ OTWARTYCH */
.model-answer-block {
  background: #f8fafc;
  border: 1px solid #93c5fd;
  border-left: 4px solid #2563eb;
  padding: 12px 16px;
  margin-top: 10px;
}

.model-answer-header {
  font-size: 0.75rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  color: #1d4ed8;
  margin-bottom: 6px;
  display: flex;
  align-items: center;
  gap: 6px;
}

.model-answer-text {
  font-size: 0.94rem;
  color: #0f172a;
  line-height: 1.5;
  margin: 0;
}

body.mode-examination .model-answer-block {
  display: none;
}

body.mode-examination .question-card.show-key .model-answer-block {
  display: block !important;
}

/* WYJAŚNIENIE */
.explanation-block {
  background: #f0fdf4;
  border: 1px solid #86efac;
  border-left: 4px solid #16a34a;
  padding: 10px 14px;
  margin-top: 10px;
  font-size: 0.88rem;
  color: #14532d;
}

/* STOPKA */
footer.footer {
  border-top: 1px solid #cbd5e1;
  padding: 16px 0;
  color: #64748b;
  font-size: 0.82rem;
  text-align: center;
  background: #ffffff;
  margin-top: 30px;
}
footer.footer a,
footer.footer a:hover {
  color: inherit;
  text-decoration: none;
}

/* STYL DO DRUKU */
@media print {
  header.topbar,
  .filter-toolbar,
  .examiner-toolbar,
  .toc-card,
  .task-fold-btn,
  .btn-reveal-key,
  footer.footer {
    display: none !important;
  }

  body {
    background: #ffffff !important;
    color: #000000 !important;
    font-size: 12pt;
  }

  .wrap {
    max-width: 100% !important;
    padding: 0 !important;
  }

  .main-layout {
    padding: 0 !important;
  }

  .meta-card {
    border: 1px solid #000000 !important;
    box-shadow: none !important;
    margin-bottom: 20px !important;
    page-break-after: avoid;
  }

  .task-section {
    border: 1px solid #000000 !important;
    box-shadow: none !important;
    margin-bottom: 20px !important;
    page-break-inside: auto;
  }

  .task-section.is-folded .task-section-body {
    display: flex !important;
  }

  .task-section-header {
    background: #f1f5f9 !important;
    border-bottom: 1px solid #000000 !important;
  }

  .question-card {
    border: 1px solid #cccccc !important;
    box-shadow: none !important;
    page-break-inside: avoid;
    margin-bottom: 14px !important;
  }

  .option-item {
    border: 1px solid #dddddd !important;
  }

  .option-item.is-correct {
    background: #f0fdf4 !important;
    border-color: #16a34a !important;
  }
}
</style>
<?= I18nManager::renderClientScript() ?>
</head>
<body>

<header class="topbar">
  <div class="wrap topbar-inner">
    <div class="brand">
      <span class="brand-badge" aria-hidden="true"><?= htmlspecialchars(__t('common.quizz_brand')) ?></span>
      <div class="brand-info">
        <div class="brand-type"><?= htmlspecialchars(__t('common.control_test')) ?></div>
        <h1 class="brand-title"><?= htmlspecialchars(__t('nav.question_list', [], 'Question List')) ?></h1>
        <small class="brand-version" id="topVersion"><?= htmlspecialchars(__t('common.admin_panel')) ?> | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?></small>
      </div>
    </div>
    <div class="topbar-actions">
      <?= I18nManager::renderLanguageSelector('langSelect', 'topbar-lang-select') ?>
      <a href="../panel/configurator.php" class="btn btn-nav btn-nav-configurator"><?= htmlspecialchars(__t('nav.configurator')) ?></a>
      <a href="../panel/edit.php" class="btn btn-nav btn-nav-editor"><?= htmlspecialchars(__t('nav.editor')) ?></a>
      <a href="../panel/stats.php" class="btn btn-nav btn-nav-stats"><?= htmlspecialchars(__t('nav.stats')) ?></a>
      <a href="../panel/convert.php" class="btn btn-nav btn-nav-converter"><?= htmlspecialchars(__t('nav.converter')) ?></a>
      <a href="qlist.php" class="btn btn-nav btn-nav-qlist"><?= htmlspecialchars(__t('nav.question_list')) ?></a>
      <a href="../quizz.php" target="_blank" class="btn btn-nav btn-nav-quiz"><?= htmlspecialchars(__t('nav.run_quiz')) ?> ↗</a>
      <a href="../panel/logout.php" class="btn btn-logout" title="<?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?>"><?= htmlspecialchars(__t('nav.logout', [], 'Log out')) ?></a>
    </div>
  </div>
</header>

<main class="wrap main-layout">
  <!-- Pasek wyboru pliku i filtrów -->
  <section class="filter-toolbar" aria-label="<?= htmlspecialchars(__t('qlist.filter_toolbar_aria', [], 'Question file selection and filtering')) ?>">
    <div class="filter-row-top">
      <!-- Przyciski formatu: Wszystkie, JSON, TXT -->
      <div class="format-tabs" role="group" aria-label="<?= htmlspecialchars(__t('common.format', [], 'Format')) ?>">
        <button type="button" class="format-tab-btn active" data-format="all" id="btnTabAll">
          <?= htmlspecialchars(__t('common.all', [], 'All')) ?> (<span id="cntTabAll"><?= $allCount ?></span>)
        </button>
        <button type="button" class="format-tab-btn" data-format="json" id="btnTabJson">
          JSON (<span id="cntTabJson"><?= $jsonCount ?></span>)
        </button>
        <button type="button" class="format-tab-btn" data-format="txt" id="btnTabTxt">
          TXT (<span id="cntTabTxt"><?= $txtCount ?></span>)
        </button>
      </div>

      <!-- Wyszukiwarka z obsługą wildcards * oraz ? -->
      <div class="search-box-wrap">
        <input type="text" class="search-input" id="fileFilterSearch" placeholder="<?= htmlspecialchars(__t('qlist.search_placeholder', [], 'Filter files (e.g. LAB2*, *multi*, ?_90*)...')) ?>" autocomplete="off">
        <button type="button" class="search-clear-btn" id="btnClearFileSearch" title="<?= htmlspecialchars(__t('qlist.search_clear_title', [], 'Clear filter')) ?>" hidden>×</button>
      </div>
      <div class="search-wildcard-hint">
        <?= __t('qlist.wildcards_help', [], 'Supported wildcards: <code>*</code> (character sequence), <code>?</code> (single character)') ?>
      </div>
    </div>

    <!-- Lista rozwijana plików -->
    <div class="file-select-row">
      <label for="fileSelector" class="file-select-label"><?= htmlspecialchars(__t('qlist.select_file_label', [], 'Select question file:')) ?></label>
      <select id="fileSelector" class="file-select-input">
        <?php if (empty($allFiles)): ?>
          <option value=""><?= htmlspecialchars(__t('qlist.no_files_available', [], 'No question files available in questions/ directory')) ?></option>
        <?php else: ?>
          <?php if (!empty($activeQuizFiles)): ?>
            <optgroup label="⭐ <?= htmlspecialchars(__t('configurator.active_config_label', [], 'Active configuration')) ?> (<?= htmlspecialchars($activeConfigName) ?>)" id="optGroupActive">
              <?php foreach ($activeQuizFiles as $f): ?>
                <option value="<?= htmlspecialchars($f['name']) ?>" data-format="<?= htmlspecialchars($f['format']) ?>" <?= ($f['name'] === $selectedFileName ? 'selected="selected"' : '') ?>>
                  <?= htmlspecialchars($f['label']) ?><?= ($f['draw_count'] ? (" — " . htmlspecialchars(__t('qlist.draw_label', ['count' => $f['draw_count']], "drawn: {$f['draw_count']}"))) : '') ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
          <optgroup label="<?= htmlspecialchars(__t('qlist.optgroup_all', ['count' => count($allFiles)], '📁 All question files (' . count($allFiles) . ')')) ?>" id="optGroupAll">
            <?php foreach ($allFiles as $f): ?>
              <option value="<?= htmlspecialchars($f['name']) ?>" data-format="<?= htmlspecialchars($f['format']) ?>" <?= ($f['name'] === $selectedFileName && empty($activeQuizFiles) ? 'selected="selected"' : '') ?>>
                <?= htmlspecialchars($f['label']) ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
      </select>
      <span class="match-count-badge" id="matchCountBadge"><?= htmlspecialchars(__t('qlist.showing_files', ['matched' => $allCount, 'total' => $allCount], "Showing: {$allCount} of {$allCount} files")) ?></span>
    </div>
  </section>

  <!-- Kontener dynamiczny: metadane, pasek odpytywania, spis zadań i pytania -->
  <div id="contentContainer">
    <!-- Wstępny rendering wybranego pliku z PHP -->
    <?php if ($initialParsedData !== null): ?>
      <?php
        $meta = $initialParsedData['meta'];
        $tasks = $initialParsedData['tasks'];
        $hasTasks = $initialParsedData['has_tasks'];
        $totalQ = $initialParsedData['total_questions'];
        $typeBadgeClass = 'badge-single';
        $typeLabel = __t('qlist.type_single', [], 'Single choice');
        if ($meta['rodzaj'] === 'multi') {
            $typeBadgeClass = 'badge-multi';
            $typeLabel = __t('qlist.type_multi', [], 'Multiple choice');
        } elseif ($meta['rodzaj'] === 'open') {
            $typeBadgeClass = 'badge-open';
            $typeLabel = __t('qlist.type_open', [], 'Open question');
        }
      ?>

      <!-- Karta metadanych pliku -->
      <section class="meta-card" id="fileMetaCard">
        <div class="meta-header-row">
          <div>
            <h2 class="meta-title" id="metaTitle"><?= htmlspecialchars($meta['nazwa_pelna']) ?></h2>
            <div class="meta-subtitle">
              <span><?= htmlspecialchars(__t('common.file', [], 'File')) ?>: <strong id="metaFileName"><?= htmlspecialchars($meta['file_name']) ?></strong></span>
              <span class="badge-tag <?= $typeBadgeClass ?>" id="metaTypeBadge"><?= htmlspecialchars($typeLabel) ?></span>
              <span class="badge-tag" style="background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;" id="metaFormatBadge"><?= htmlspecialchars(__t('common.format', [], 'Format')) ?>: <?= strtoupper(htmlspecialchars($meta['format'])) ?></span>
            </div>
          </div>
        </div>
        <div class="meta-grid">
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.short_name', [], 'Short name')) ?></div>
            <div class="meta-item-val" id="metaShortName"><?= htmlspecialchars($meta['nazwa_skrocona'] ?: '—') ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.db_version', [], 'Question database version')) ?></div>
            <div class="meta-item-val" id="metaVersion">v<?= htmlspecialchars($meta['wersja']) ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('common.date_label', [], 'Date')) ?></div>
            <div class="meta-item-val" id="metaDate"><?= htmlspecialchars($meta['data']) ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?></div>
            <div class="meta-item-val" id="metaLevel"><?= htmlspecialchars($meta['level'] ?? '3.0') ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?></div>
            <div class="meta-item-val" id="metaSource"><?= htmlspecialchars(($meta['source'] ?? 'exercises') === 'lectures' ? __t('configurator.source_lectures', [], 'L - LECTURES') : __t('configurator.source_exercises', [], 'E - EXERCISES')) ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.questions_count', [], 'Question count')) ?></div>
            <div class="meta-item-val" id="metaQuestionCount"><?= $totalQ ?></div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.tasks_split', [], 'Division into tasks')) ?></div>
            <div class="meta-item-val" id="metaTasksCount"><?= $hasTasks ? htmlspecialchars(__t('qlist.tasks_unit', ['count' => count($tasks)], count($tasks) . ' tasks')) : htmlspecialchars(__t('qlist.no_tasks_unified', [], 'None (unified pool)')) ?></div>
          </div>
        </div>
      </section>

      <!-- Pasek narzędzi odpytywania ręcznego studentów -->
      <section class="examiner-toolbar" aria-label="<?= htmlspecialchars(__t('qlist.examiner_toolbar_aria', [], 'Manual examination tools')) ?>">
        <div class="examiner-left">
          <button type="button" class="btn-examiner" id="btnToggleExamMode" title="<?= htmlspecialchars(__t('qlist.btn_exam_mode_title', [], 'Toggle hiding correct answers for student (examiner mode)')) ?>">
            <span id="examModeIcon">👁️</span> <span id="examModeText"><?= htmlspecialchars(__t('qlist.btn_exam_mode', [], 'Examiner mode')) ?></span>
          </button>
          <button type="button" class="btn-examiner btn-random-q" id="btnRandomQuestion" title="<?= htmlspecialchars(__t('qlist.btn_random_q_title', [], 'Draw one random question from current file')) ?>">
            <?= htmlspecialchars(__t('qlist.btn_random_q', [], '🎲 Random question')) ?>
          </button>
          <button type="button" class="btn-examiner" id="btnPrintSheet" title="<?= htmlspecialchars(__t('qlist.btn_print_title', [], 'Print question set or save to PDF')) ?>">
            <?= htmlspecialchars(__t('qlist.btn_print', [], '🖨️ Print / PDF')) ?>
          </button>
        </div>
        <div class="examiner-right">
          <input type="text" class="q-search-box" id="questionContentSearch" placeholder="<?= htmlspecialchars(__t('qlist.search_placeholder', [], 'Filter question content in this file...')) ?>" autocomplete="off">
        </div>
      </section>

      <!-- Spis treści zadań (gdy występuje podział na zadania) -->
      <?php if ($hasTasks): ?>
        <section class="toc-card" id="taskTocCard">
          <div class="toc-header-row">
            <h3 class="toc-heading"><?= htmlspecialchars(__t('qlist.toc_title', ['count' => count($tasks)], '📑 Tasks in set (' . count($tasks) . ')')) ?></h3>
            <div class="toc-actions">
              <button type="button" class="btn-examiner" id="btnExpandAllTasks"><?= htmlspecialchars(__t('qlist.expand_all', [], 'Expand all')) ?></button>
              <button type="button" class="btn-examiner" id="btnFoldAllTasks"><?= htmlspecialchars(__t('qlist.fold_all', [], 'Fold all')) ?></button>
            </div>
          </div>
          <div class="toc-grid" id="tocGrid">
            <?php foreach ($tasks as $tNum => $tData): ?>
              <?php $qCount = count($tData['questions']); ?>
              <a href="#task-sec-<?= $tNum ?>" class="toc-chip" data-task="<?= $tNum ?>" id="tocChip-<?= $tNum ?>">
                <span class="toc-chip-num"><?= htmlspecialchars(__t('qlist.task_prefix', ['num' => $tNum], "Task {$tNum}")) ?></span>
                <span class="toc-chip-count"><?= htmlspecialchars(__t('quizz.questions_unit', ['count' => $qCount], $qCount . ' questions')) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <!-- Lista sekcji pytań -->
      <div id="questionsContainer">
        <?php foreach ($tasks as $tNum => $tData): ?>
          <section class="task-section" id="task-sec-<?= $tNum ?>" data-task="<?= $tNum ?>">
            <div class="task-section-header" onclick="toggleTaskSection(<?= $tNum ?>)">
              <div class="task-section-title-wrap">
                <h3 class="task-section-title"><?= htmlspecialchars(__t('qlist.task_prefix', ['num' => $tNum], "Task {$tNum}")) ?></h3>
                <span class="task-badge-count"><?= htmlspecialchars(__t('quizz.questions_unit', ['count' => count($tData['questions'])], count($tData['questions']) . ' questions')) ?></span>
              </div>
              <button type="button" class="task-fold-btn" id="taskFoldBtn-<?= $tNum ?>">
                <span class="fold-icon">▼</span> <span class="fold-text"><?= htmlspecialchars(__t('qlist.fold', [], 'Fold')) ?></span>
              </button>
            </div>
            <div class="task-section-body" id="taskBody-<?= $tNum ?>">
              <?php foreach ($tData['questions'] as $q): ?>
                <article class="question-card" id="q-card-<?= $q['index'] ?>" data-q-index="<?= $q['index'] ?>" data-type="<?= htmlspecialchars($q['type']) ?>" data-task="<?= $tNum ?>">
                  <div class="question-meta-bar">
                    <span class="question-number-badge"><?= htmlspecialchars(__t('qlist.task_prefix', ['num' => $tNum], "Task {$tNum}")) ?> - <?= htmlspecialchars(__t('editor.question_num', ['num' => $q['question_num']], "Question {$q['question_num']}")) ?> (#<?= $q['index'] ?>)</span>
                    <?php if ($q['type'] === 'open'): ?>
                      <span class="badge-tag badge-open question-type-indicator"><?= htmlspecialchars(__t('qlist.type_open', [], 'Open question')) ?></span>
                    <?php elseif ($q['type'] === 'multi'): ?>
                      <span class="badge-tag badge-multi question-type-indicator"><?= htmlspecialchars(__t('qlist.type_multi', [], 'Multiple choice')) ?></span>
                    <?php else: ?>
                      <span class="badge-tag badge-single question-type-indicator"><?= htmlspecialchars(__t('qlist.type_single', [], 'Single choice')) ?></span>
                    <?php endif; ?>
                  </div>

                  <p class="question-text"><?= htmlspecialchars($q['question']) ?></p>

                  <?php if ($q['type'] === 'open'): ?>
                    <div class="model-answer-block">
                      <div class="model-answer-header">
                        <span>💡</span> <?= htmlspecialchars(__t('qlist.model_answer_title', [], 'Model answer (evaluation criteria)')) ?>
                      </div>
                      <p class="model-answer-text"><?= htmlspecialchars($q['model_answer'] ?: __t('qlist.no_model_answer', [], 'No model answer defined in question database.')) ?></p>
                    </div>
                  <?php else: ?>
                    <ul class="options-list">
                      <?php
                        $letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
                        foreach ($q['options'] as $oIdx => $optText):
                          $isCorrect = in_array($oIdx, $q['correct_indices'], true);
                          $let = $letters[$oIdx] ?? (string)($oIdx + 1);
                      ?>
                        <li class="option-item <?= $isCorrect ? 'is-correct' : '' ?>">
                          <span class="option-letter"><?= $let ?></span>
                          <span class="option-text"><?= htmlspecialchars($optText) ?></span>
                          <?php if ($isCorrect): ?>
                            <span class="correct-badge"><?= htmlspecialchars(__t('qlist.correct_answer', [], '✓ Correct answer')) ?></span>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>

                  <?php if (!empty($q['explanation'])): ?>
                    <div class="explanation-block">
                      <strong><?= htmlspecialchars(__t('qlist.explanation', [], 'Explanation:')) ?></strong> <?= htmlspecialchars($q['explanation']) ?>
                    </div>
                  <?php endif; ?>

                  <button type="button" class="btn-reveal-key" onclick="toggleQuestionKey(<?= $q['index'] ?>)">
                    <?= htmlspecialchars(__t('qlist.show_answer_key', [], '🔑 Show answer key')) ?>
                  </button>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
      </div>

    <?php else: ?>
      <div style="background:#ffffff;border:1px solid #cbd5e1;padding:30px;text-align:center;">
        <h2 style="color:#1e3a8a;margin-top:0;"><?= htmlspecialchars(__t('qlist.no_questions_title', [], 'No questions to display')) ?></h2>
        <p style="color:#64748b;"><?= htmlspecialchars(__t('qlist.no_questions_desc', [], 'No question file selected or the questions/ folder is empty.')) ?></p>
      </div>
    <?php endif; ?>
  </div>
</main>

<footer class="footer">
  <div class="wrap">
    (c) <a href="https://github.com/IgorBrzezek" target="_blank" rel="noopener noreferrer">Igor Brzeżek</a> - <a href="https://netstudio.net.pl/" target="_blank" rel="noopener noreferrer">NETStudio Sp. z o.o.</a> | Question List | <?= htmlspecialchars(__t('common.version', ['version' => QUIZZ_APP_VERSION])) ?>
  </div>
</footer>

<script>
window.__INITIAL_QLIST__ = <?= json_encode($initialDataPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

(() => {
  'use strict';

  const state = {
    allFiles: window.__INITIAL_QLIST__.files || [],
    selectedFileName: window.__INITIAL_QLIST__.selectedFile || '',
    parsedData: window.__INITIAL_QLIST__.parsedData || null,
    formatFilter: 'all',
    searchQuery: '',
    isExamMode: false
  };

  const $ = (sel) => document.querySelector(sel);
  const $$ = (sel) => document.querySelectorAll(sel);

  // Kompilacja wzorca wildcard z * oraz ? do RegExp
  function compileWildcardRegExp(pattern) {
    const escaped = pattern.replace(/[.+^${}()|[\]\\]/g, '\\$&');
    const regexStr = '^' + escaped.replace(/\*/g, '.*').replace(/\?/g, '.') + '$';
    return new RegExp(regexStr, 'i');
  }

  // Weryfikacja dopasowania nazwy pliku
  function fileMatchesQuery(fileName, query) {
    if (!query) return true;
    const q = query.trim().toLowerCase();
    if (!q) return true;
    const name = fileName.toLowerCase();

    if (q.includes('*') || q.includes('?')) {
      try {
        const rx = compileWildcardRegExp(q);
        return rx.test(name);
      } catch (e) {
        return name.includes(q);
      }
    }
    return name.includes(q);
  }

  // Aktualizacja listy rozwijanej plików w oparciu o filtry formatu i wyszukiwarkę
  function updateFilesDropdown() {
    const selector = $('#fileSelector');
    if (!selector) return;

    const query = state.searchQuery;
    const format = state.formatFilter;

    let matchedCount = 0;
    const totalCount = state.allFiles.length;

    // Przeszukiwanie opcji w <select>
    const options = selector.querySelectorAll('option');
    options.forEach(opt => {
      const fileName = opt.value;
      if (!fileName) return;

      const optFormat = (opt.dataset.format || '').toLowerCase();
      const formatMatch = (format === 'all' || optFormat === format);
      const queryMatch = fileMatchesQuery(fileName, query);

      if (formatMatch && queryMatch) {
        opt.hidden = false;
        opt.disabled = false;
        matchedCount++;
      } else {
        opt.hidden = true;
        opt.disabled = true;
      }
    });

    // Ukrywanie pustych optgroup
    selector.querySelectorAll('optgroup').forEach(grp => {
      const visibleOpts = Array.from(grp.querySelectorAll('option')).filter(o => !o.hidden);
      grp.hidden = (visibleOpts.length === 0);
    });

    const badge = $('#matchCountBadge');
    if (badge) {
      badge.textContent = I18n.t('qlist.showing_files', {matched: matchedCount, total: totalCount}, `Showing: ${matchedCount} of ${totalCount} files`);
    }

    // Jeśli aktualnie wybrany plik został ukryty, wybierz pierwszy pasujący
    const currentOpt = selector.querySelector(`option[value="${state.selectedFileName}"]`);
    if (currentOpt && (currentOpt.hidden || currentOpt.disabled)) {
      const firstVisible = selector.querySelector('option:not([hidden]):not([disabled])');
      if (firstVisible && firstVisible.value) {
        selector.value = firstVisible.value;
        loadSelectedFile(firstVisible.value);
      }
    }
  }

  // Wczytywanie pliku (AJAX lub bezpośredni render)
  async function loadSelectedFile(fileName) {
    if (!fileName) return;
    state.selectedFileName = fileName;

    // Zaktualizuj parametr URL bez przeładowania strony
    const url = new URL(window.location.href);
    url.searchParams.set('file', fileName);
    window.history.replaceState({}, '', url.toString());

    // Pobierz dane pliku przez API
    try {
      const res = await fetch(`qlist.php?action=get_file_data&file=${encodeURIComponent(fileName)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const json = await res.json();
      if (json.ok && json.data) {
        state.parsedData = json.data;
        renderQuestionsView(json.data);
      } else {
        alert(json.error || I18n.t('qlist.err_file_load', null, 'An error occurred while loading question file.'));
      }
    } catch (e) {
      console.error('File fetch error:', e);
      // Fallback: tradycyjne przeładowanie strony z parametrem
      window.location.search = `?file=${encodeURIComponent(fileName)}`;
    }
  }

  // Generowanie widoku pytań na podstawie sparsowanych danych
  function renderQuestionsView(data) {
    const container = $('#contentContainer');
    if (!container || !data) return;

    const meta = data.meta || {};
    const tasks = data.tasks || {};
    const hasTasks = Boolean(data.has_tasks);
    const totalQ = data.total_questions || 0;

    let typeBadgeClass = 'badge-single';
    let typeLabel = I18n.t('qlist.type_single', null, 'Single choice');
    const fileCategory = meta.category || meta.rodzaj || meta.type || '';
    if (fileCategory === 'multi') {
      typeBadgeClass = 'badge-multi';
      typeLabel = I18n.t('qlist.type_multi', null, 'Multiple choice');
    } else if (fileCategory === 'open') {
      typeBadgeClass = 'badge-open';
      typeLabel = I18n.t('qlist.type_open', null, 'Open question');
    }

    const taskEntries = Object.entries(tasks).sort((a, b) => Number(a[0]) - Number(b[0]));
    const taskCount = taskEntries.length;

    let html = `
      <!-- Karta metadanych pliku -->
      <section class="meta-card" id="fileMetaCard">
        <div class="meta-header-row">
          <div>
            <h2 class="meta-title" id="metaTitle">${escapeHtml(meta.full_name || meta.nazwa_pelna || meta.file_name)}</h2>
            <div class="meta-subtitle">
              <span><?= htmlspecialchars(__t('common.file', [], 'File')) ?>: <strong id="metaFileName">${escapeHtml(meta.file_name)}</strong></span>
              <span class="badge-tag ${typeBadgeClass}" id="metaTypeBadge">${escapeHtml(typeLabel)}</span>
              <span class="badge-tag" style="background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;" id="metaFormatBadge">${escapeHtml(I18n.t('qlist.format_label', null, 'Format:'))} ${(meta.format || '').toUpperCase()}</span>
            </div>
          </div>
        </div>
        <div class="meta-grid">
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.short_name', [], 'Short name')) ?></div>
            <div class="meta-item-val" id="metaShortName">${escapeHtml(meta.short_name || meta.nazwa_skrocona || '—')}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.db_version', [], 'Question database version')) ?></div>
            <div class="meta-item-val" id="metaVersion">v${escapeHtml(meta.version || meta.wersja || '1.0.0')}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('common.date_label', [], 'Date')) ?></div>
            <div class="meta-item-val" id="metaDate">${escapeHtml(meta.date || meta.data || '')}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?></div>
            <div class="meta-item-val" id="metaLevel">${escapeHtml(meta.level || '3.0')}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?></div>
            <div class="meta-item-val" id="metaSource">${escapeHtml(String(meta.source || '').toLowerCase() === 'lectures' ? I18n.t('configurator.source_lectures', null, 'L - LECTURES') : I18n.t('configurator.source_exercises', null, 'E - EXERCISES'))}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.questions_count', [], 'Question count')) ?></div>
            <div class="meta-item-val" id="metaQuestionCount">${totalQ}</div>
          </div>
          <div>
            <div class="meta-item-label"><?= htmlspecialchars(__t('qlist.tasks_split', [], 'Division into tasks')) ?></div>
            <div class="meta-item-val" id="metaTasksCount">${hasTasks ? escapeHtml(I18n.t('qlist.tasks_unit', {count: taskCount}, `${taskCount} tasks`)) : escapeHtml(I18n.t('qlist.no_tasks_unified', null, 'None (unified pool)'))}</div>
          </div>
        </div>
      </section>

      <!-- Pasek narzędzi odpytywania ręcznego studentów -->
      <section class="examiner-toolbar" aria-label="<?= htmlspecialchars(__t('qlist.examiner_toolbar_aria', [], 'Manual examination tools')) ?>">
        <div class="examiner-left">
          <button type="button" class="btn-examiner ${state.isExamMode ? 'active' : ''}" id="btnToggleExamMode" title="<?= htmlspecialchars(__t('qlist.btn_exam_mode_title', [], 'Toggle hiding correct answers for student (examiner mode)')) ?>">
            <span id="examModeIcon">${state.isExamMode ? '🔒' : '👁️'}</span>
            <span id="examModeText">${escapeHtml(state.isExamMode ? I18n.t('qlist.exam_mode_student', null, 'Student mode (answers hidden)') : I18n.t('qlist.exam_mode_examiner', null, 'Examiner mode (hide answers)'))}</span>
          </button>
          <button type="button" class="btn-examiner btn-random-q" id="btnRandomQuestion" title="<?= htmlspecialchars(__t('qlist.btn_random_q_title', [], 'Draw one random question from current file')) ?>">
            <?= htmlspecialchars(__t('qlist.btn_random_q', [], '🎲 Random question')) ?>
          </button>
          <button type="button" class="btn-examiner" id="btnPrintSheet" title="<?= htmlspecialchars(__t('qlist.btn_print_title', [], 'Print question set or save to PDF')) ?>">
            <?= htmlspecialchars(__t('qlist.btn_print', [], '🖨️ Print / PDF')) ?>
          </button>
        </div>
        <div class="examiner-right">
          <input type="text" class="q-search-box" id="questionContentSearch" placeholder="<?= htmlspecialchars(__t('qlist.search_placeholder', [], 'Filter question content in this file...')) ?>" autocomplete="off">
        </div>
      </section>
    `;

    // Spis treści zadań
    if (hasTasks) {
      html += `
        <section class="toc-card" id="taskTocCard">
          <div class="toc-header-row">
            <h3 class="toc-heading">${escapeHtml(I18n.t('qlist.toc_title', {count: taskCount}, `📑 Tasks in set (${taskCount})`))}</h3>
            <div class="toc-actions">
              <button type="button" class="btn-examiner" id="btnExpandAllTasks"><?= htmlspecialchars(__t('qlist.expand_all', [], 'Expand all')) ?></button>
              <button type="button" class="btn-examiner" id="btnFoldAllTasks"><?= htmlspecialchars(__t('qlist.fold_all', [], 'Fold all')) ?></button>
            </div>
          </div>
          <div class="toc-grid" id="tocGrid">
      `;

      taskEntries.forEach(([tNum, tData]) => {
        const qCount = (tData.questions || []).length;
        html += `
          <a href="#task-sec-${tNum}" class="toc-chip" data-task="${tNum}" id="tocChip-${tNum}">
            <span class="toc-chip-num">${escapeHtml(I18n.t('qlist.task_prefix', {num: tNum}, `Task ${tNum}`))}</span>
            <span class="toc-chip-count">${escapeHtml(I18n.t('quizz.questions_unit', {count: qCount}, `${qCount} questions`))}</span>
          </a>
        `;
      });

      html += `
          </div>
        </section>
      `;
    }

    // Sekcje zadań i pytań
    html += `<div id="questionsContainer">`;

    const letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    taskEntries.forEach(([tNum, tData]) => {
      const qList = tData.questions || [];
      html += `
        <section class="task-section" id="task-sec-${tNum}" data-task="${tNum}">
          <div class="task-section-header" onclick="toggleTaskSection(${tNum})">
            <div class="task-section-title-wrap">
              <h3 class="task-section-title">${escapeHtml(I18n.t('qlist.task_prefix', {num: tNum}, `Task ${tNum}`))}</h3>
              <span class="task-badge-count">${escapeHtml(I18n.t('quizz.questions_unit', {count: qList.length}, `${qList.length} questions`))}</span>
            </div>
            <button type="button" class="task-fold-btn" id="taskFoldBtn-${tNum}">
              <span class="fold-icon">▼</span> <span class="fold-text"><?= htmlspecialchars(__t('qlist.fold', [], 'Fold')) ?></span>
            </button>
          </div>
          <div class="task-section-body" id="taskBody-${tNum}">
      `;

      qList.forEach(q => {
        let typeBadge = '<span class="badge-tag badge-single question-type-indicator"><?= htmlspecialchars(__t('qlist.type_single', [], 'Single choice')) ?></span>';
        if (q.type === 'open') {
          typeBadge = '<span class="badge-tag badge-open question-type-indicator"><?= htmlspecialchars(__t('qlist.type_open', [], 'Open question')) ?></span>';
        } else if (q.type === 'multi') {
          typeBadge = '<span class="badge-tag badge-multi question-type-indicator"><?= htmlspecialchars(__t('qlist.type_multi', [], 'Multiple choice')) ?></span>';
        }

        html += `
          <article class="question-card" id="q-card-${q.index}" data-q-index="${q.index}" data-type="${q.type}" data-task="${tNum}">
            <div class="question-meta-bar">
              <span class="question-number-badge">${escapeHtml(I18n.t('qlist.task_prefix', {num: tNum}, `Task ${tNum}`))} - ${escapeHtml(I18n.t('editor.question_num', {num: q.question_num}, `Question ${q.question_num}`))} (#${q.index})</span>
              ${typeBadge}
            </div>

            <p class="question-text">${escapeHtml(q.question)}</p>
        `;

        if (q.type === 'open') {
          html += `
            <div class="model-answer-block">
              <div class="model-answer-header">
                <span>💡</span> <?= htmlspecialchars(__t('qlist.model_answer_title', [], 'Model answer (evaluation criteria)')) ?>
              </div>
              <p class="model-answer-text">${escapeHtml(q.model_answer || I18n.t('qlist.no_model_answer', null, 'No model answer defined in question database.'))}</p>
            </div>
          `;
        } else {
          html += `<ul class="options-list">`;
          const options = q.options || [];
          const correctIndices = q.correct_indices || [];

          options.forEach((optText, oIdx) => {
            const isCorrect = correctIndices.includes(oIdx);
            const letChar = letters[oIdx] || String(oIdx + 1);
            html += `
              <li class="option-item ${isCorrect ? 'is-correct' : ''}">
                <span class="option-letter">${letChar}</span>
                <span class="option-text">${escapeHtml(optText)}</span>
                ${isCorrect ? '<span class="correct-badge"><?= htmlspecialchars(__t('qlist.correct_answer', [], '✓ Correct answer')) ?></span>' : ''}
              </li>
            `;
          });
          html += `</ul>`;
        }

        if (q.explanation) {
          html += `
            <div class="explanation-block">
              <strong><?= htmlspecialchars(__t('qlist.explanation', [], 'Explanation:')) ?></strong> ${escapeHtml(q.explanation)}
            </div>
          `;
        }

        html += `
            <button type="button" class="btn-reveal-key" onclick="toggleQuestionKey(${q.index})">
              ${escapeHtml(I18n.t('qlist.show_answer_key', null, '🔑 Show answer key'))}
            </button>
          </article>
        `;
      });

      html += `
          </div>
        </section>
      `;
    });

    html += `</div>`;

    container.innerHTML = html;
    bindExaminerEvents();
  }

  // Bezpieczne kodowanie HTML
  function escapeHtml(str) {
    if (str == null) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  // Zwijanie/rozwijanie pojedynczej sekcji zadania
  window.toggleTaskSection = function(taskNum) {
    const sec = $(`#task-sec-${taskNum}`);
    if (!sec) return;
    const isFolded = sec.classList.toggle('is-folded');
    const btn = $(`#taskFoldBtn-${taskNum}`);
    if (btn) {
      btn.querySelector('.fold-icon').textContent = isFolded ? '▲' : '▼';
      btn.querySelector('.fold-text').textContent = isFolded ? I18n.t('qlist.expand', null, 'Expand') : I18n.t('qlist.fold', null, 'Fold');
    }
  };

  // Odsłanianie odpowiedzi w trybie odpytywania
  window.toggleQuestionKey = function(qIndex) {
    const card = $(`#q-card-${qIndex}`);
    if (!card) return;
    const isShowing = card.classList.toggle('show-key');
    const btn = card.querySelector('.btn-reveal-key');
    if (btn) {
      btn.textContent = isShowing ? I18n.t('qlist.hide_answer_key', null, '🔒 Hide answer key') : I18n.t('qlist.show_answer_key', null, '🔑 Show answer key');
    }
  };

  // Obsługa zdarzeń paska odpytywania
  function bindExaminerEvents() {
    // 1. Tryb odpytywania
    const btnExam = $('#btnToggleExamMode');
    if (btnExam) {
      btnExam.onclick = () => {
        state.isExamMode = !state.isExamMode;
        document.body.classList.toggle('mode-examination', state.isExamMode);
        btnExam.classList.toggle('active', state.isExamMode);
        const icon = $('#examModeIcon');
        const text = $('#examModeText');
        if (icon) icon.textContent = state.isExamMode ? '🔒' : '👁️';
        if (text) text.textContent = state.isExamMode
          ? I18n.t('qlist.exam_mode_student', null, 'Student mode (answers hidden)')
          : I18n.t('qlist.exam_mode_examiner', null, 'Examiner mode (hide answers)');
      };
    }

    // 2. Losowanie pytania do odpytania
    const btnRandom = $('#btnRandomQuestion');
    if (btnRandom) {
      btnRandom.onclick = () => {
        const cards = Array.from($$('#questionsContainer .question-card')).filter(c => !c.hidden);
        if (!cards.length) {
          alert(I18n.t('qlist.no_questions_to_draw', null, 'No questions available to draw.'));
          return;
        }

        // Usuń poprzednie wyróżnienia
        $$('.question-card.highlighted').forEach(c => c.classList.remove('highlighted'));

        const randomCard = cards[Math.floor(Math.random() * cards.length)];
        const taskNum = randomCard.dataset.task;

        // Upewnij się, że sekcja zadania jest rozwinięta
        const taskSec = $(`#task-sec-${taskNum}`);
        if (taskSec && taskSec.classList.contains('is-folded')) {
          toggleTaskSection(taskNum);
        }

        randomCard.classList.add('highlighted');
        randomCard.scrollIntoView({ behavior: 'smooth', block: 'center' });

        const qIdx = randomCard.dataset.qIndex;
        console.log(`Wylosowano pytanie #${qIdx}`);
      };
    }

    // 3. Drukowanie
    const btnPrint = $('#btnPrintSheet');
    if (btnPrint) {
      btnPrint.onclick = () => window.print();
    }

    // 4. Rozwiń / zwiń wszystkie zadania
    const btnExp = $('#btnExpandAllTasks');
    if (btnExp) {
      btnExp.onclick = () => {
        $$('.task-section').forEach(sec => {
          sec.classList.remove('is-folded');
          const tNum = sec.dataset.task;
          const btn = $(`#taskFoldBtn-${tNum}`);
          if (btn) {
            btn.querySelector('.fold-icon').textContent = '▼';
            btn.querySelector('.fold-text').textContent = I18n.t('qlist.fold', null, 'Fold');
          }
        });
      };
    }

    const btnFold = $('#btnFoldAllTasks');
    if (btnFold) {
      btnFold.onclick = () => {
        $$('.task-section').forEach(sec => {
          sec.classList.add('is-folded');
          const tNum = sec.dataset.task;
          const btn = $(`#taskFoldBtn-${tNum}`);
          if (btn) {
            btn.querySelector('.fold-icon').textContent = '▲';
            btn.querySelector('.fold-text').textContent = I18n.t('qlist.expand', null, 'Expand');
          }
        });
      };
    }

    // 5. Wyszukiwarka w treści pytań bieżącego pliku
    const qSearch = $('#questionContentSearch');
    if (qSearch) {
      qSearch.oninput = (e) => {
        const term = e.target.value.trim().toLowerCase();
        $$('.question-card').forEach(card => {
          if (!term) {
            card.hidden = false;
            return;
          }
          const text = card.textContent.toLowerCase();
          card.hidden = !text.includes(term);
        });

        // Ukryj sekcje zadań, jeśli wszystkie ich pytania są ukryte
        $$('.task-section').forEach(sec => {
          const visibleCards = sec.querySelectorAll('.question-card:not([hidden])');
          sec.hidden = (visibleCards.length === 0);
        });
      };
    }

    // 6. Kliknięcie kafelków spisu treści (TOC)
    $$('.toc-chip').forEach(chip => {
      chip.onclick = (e) => {
        e.preventDefault();
        const tNum = chip.dataset.task;
        const targetSec = $(`#task-sec-${tNum}`);
        if (targetSec) {
          if (targetSec.classList.contains('is-folded')) {
            toggleTaskSection(tNum);
          }
          targetSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      };
    });
  }

  // Inicjalizacja głównych nasłuchów paska narzędziowego
  function initMainControls() {
    // Zakładki formatu (Wszystkie, JSON, TXT)
    $$('.format-tab-btn').forEach(btn => {
      btn.onclick = () => {
        $$('.format-tab-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        state.formatFilter = btn.dataset.format || 'all';
        updateFilesDropdown();
      };
    });

    // Pole wyszukiwania z obsługą wildcards * oraz ?
    const searchInput = $('#fileFilterSearch');
    const clearBtn = $('#btnClearFileSearch');

    if (searchInput) {
      searchInput.oninput = (e) => {
        state.searchQuery = e.target.value;
        if (clearBtn) clearBtn.hidden = !state.searchQuery;
        updateFilesDropdown();
      };
    }

    if (clearBtn) {
      clearBtn.onclick = () => {
        if (searchInput) {
          searchInput.value = '';
          state.searchQuery = '';
          clearBtn.hidden = true;
          updateFilesDropdown();
          searchInput.focus();
        }
      };
    }

    // Zmiana pliku z listy rozwijanej
    const fileSelector = $('#fileSelector');
    if (fileSelector) {
      fileSelector.onchange = (e) => {
        const val = e.target.value;
        if (val) loadSelectedFile(val);
      };
    }

    bindExaminerEvents();
  }

  document.addEventListener('DOMContentLoaded', initMainControls);
})();
</script>
</body>
</html>
