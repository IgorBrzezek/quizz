<?php
declare(strict_types=1);

/**
 * Shared backend library for Additional Questions (Grade 2.0 recovery session).
 * Used by panel/save_config.php and save_summary.php.
 */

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

if (!function_exists('aq_normalize_text')) {
    function aq_normalize_text(string $text): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($text));
        $norm = (string)($collapsed ?? trim($text));
        return function_exists('mb_strtolower') ? mb_strtolower($norm, 'UTF-8') : strtolower($norm);
    }
}

if (!function_exists('aq_parse_bool')) {
    function aq_parse_bool(string $val): bool
    {
        return (bool)preg_match('/^(1|true|yes|tak|y|on)$/i', trim($val));
    }
}

if (!function_exists('aq_parse_quiz_conf')) {
    function aq_parse_quiz_conf(string $confPath, array $fallbackGrades = []): array
    {
        $defaultGrades = !empty($fallbackGrades) ? $fallbackGrades : [
            '2.0' => '0',
            '3.0' => '50%',
            '3.5' => '60%',
            '4.0' => '70%',
            '4.5' => '80%',
            '5.0' => '90%',
        ];

        $result = [
            'pointsPerQuestion' => 1.0,
            'shuffleAnswers' => true,
            'additionalQuestions' => [
                'enabled' => false,
                'multi' => 0,
                'single' => 0,
                'open' => 0,
            ],
            'files' => [],
            'openFiles' => [],
            'modules' => [],
            'grades' => $defaultGrades,
        ];

        if ($confPath === '' || !file_exists($confPath)) {
            return $result;
        }

        $raw = (string)@file_get_contents($confPath);
        $sec = '';
        $parsedGrades = [];

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                continue;
            }
            if ($line[0] === '[' && str_ends_with($line, ']')) {
                $sec = strtolower(trim(substr($line, 1, -1)));
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $key = trim($k);
            $val = trim((string)preg_replace('/\s+[#;].*$/', '', $v));
            $lk = strtolower($key);

            if ($sec === 'test' || $sec === 'main') {
                if ($lk === 'points_per_question' || $lk === 'points') {
                    $pts = (float)$val;
                    if ($pts > 0) {
                        $result['pointsPerQuestion'] = $pts;
                    }
                } elseif ($lk === 'shuffle_answers') {
                    $result['shuffleAnswers'] = aq_parse_bool($val);
                } elseif ($lk === 'additional_questions_enabled') {
                    $result['additionalQuestions']['enabled'] = aq_parse_bool($val);
                } elseif ($lk === 'additional_questions_multi') {
                    $result['additionalQuestions']['multi'] = max(0, (int)$val);
                } elseif ($lk === 'additional_questions_single') {
                    $result['additionalQuestions']['single'] = max(0, (int)$val);
                } elseif ($lk === 'additional_questions_open') {
                    $result['additionalQuestions']['open'] = max(0, (int)$val);
                }
            } elseif ($sec === 'files') {
                $cnt = (int)$val;
                if ($cnt > 0 && $key !== '') {
                    $result['files'][$key] = $cnt;
                }
            } elseif ($sec === 'open_files') {
                $cnt = (int)$val;
                if ($cnt > 0 && $key !== '') {
                    $result['openFiles'][$key] = $cnt;
                }
            } elseif ($sec === 'modules') {
                $cnt = (int)$val;
                if ($cnt > 0 && $key !== '') {
                    $result['modules'][strtoupper($key)] = $cnt;
                }
            } elseif ($sec === 'grades') {
                if ($key !== '' && $val !== '') {
                    $parsedGrades[$key] = $val;
                }
            }
        }

        if (!empty($parsedGrades)) {
            $result['grades'] = $parsedGrades;
        }

        return $result;
    }
}

if (!function_exists('aq_determine_grade')) {
    function aq_determine_grade(float $points, float $maxPoints, array $gradesScale): array
    {
        $items = [];
        foreach ($gradesScale as $g => $raw) {
            $rawStr = trim((string)$raw);
            if ($rawStr === '') {
                continue;
            }
            if (str_ends_with($rawStr, '%')) {
                $pct = (float)substr($rawStr, 0, -1);
                $thresh = ($maxPoints * $pct) / 100.0;
            } else {
                $thresh = (float)$rawStr;
            }
            $items[] = [
                'grade' => (string)$g,
                'gradeVal' => (float)$g,
                'threshold' => $thresh,
            ];
        }

        usort($items, function (array $a, array $b): int {
            if (abs($b['threshold'] - $a['threshold']) > 0.0001) {
                return $b['threshold'] <=> $a['threshold'];
            }
            return $b['gradeVal'] <=> $a['gradeVal'];
        });

        foreach ($items as $item) {
            if ($points >= ($item['threshold'] - 0.001)) {
                return [
                    'grade' => $item['grade'],
                    'passed' => ((float)$item['grade'] >= 3.0),
                ];
            }
        }

        return ['grade' => '2.0', 'passed' => false];
    }
}

if (!function_exists('aq_detect_file_question_types')) {
    function aq_detect_file_question_types(string $filePath): array
    {
        $hasSingle = false;
        $hasMulti = false;
        $hasOpen = false;

        if ($filePath !== '' && is_file($filePath)) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $rawContent = (string)@file_get_contents($filePath);
            if ($rawContent !== '') {
                if ($ext === 'json') {
                    $data = json_decode($rawContent, true);
                    if (is_array($data)) {
                        $hdrCat = strtolower(trim((string)($data['category'] ?? $data['kind'] ?? $data['rodzaj'] ?? $data['type'] ?? $data['typ'] ?? '')));
                        $qList = [];
                        if (isset($data['questions']) && is_array($data['questions'])) {
                            $qList = $data['questions'];
                        } elseif (isset($data['pytania']) && is_array($data['pytania'])) {
                            $qList = $data['pytania'];
                        } elseif (isset($data[0])) {
                            $qList = $data;
                        }

                        if (!empty($qList)) {
                            foreach ($qList as $pq) {
                                if (!is_array($pq)) {
                                    continue;
                                }
                                $pqType = strtolower(trim((string)($pq['type'] ?? $pq['typ'] ?? '')));
                                $hasOptions = isset($pq['answers']) || isset($pq['odpowiedzi']) || isset($pq['options']);
                                if ($pqType === 'open' || (!$hasOptions && (isset($pq['answer']) || isset($pq['odpowiedz']) || isset($pq['modelAnswer'])))) {
                                    $hasOpen = true;
                                } elseif (
                                    $pqType === 'multi'
                                    || is_array($pq['correct_answers'] ?? null)
                                    || is_array($pq['correctAnswers'] ?? null)
                                    || is_array($pq['poprawne_odpowiedzi'] ?? null)
                                    || (is_array($pq['correct_answer'] ?? null) && count($pq['correct_answer']) > 1)
                                    || (is_array($pq['poprawna_odpowiedz'] ?? null) && count($pq['poprawna_odpowiedz']) > 1)
                                    || ($pqType === '' && $hdrCat === 'multi' && !is_int($pq['correct_answer'] ?? null) && !is_int($pq['poprawna_odpowiedz'] ?? null))
                                ) {
                                    $hasMulti = true;
                                } else {
                                    $hasSingle = true;
                                }
                            }
                        } else {
                            if (in_array($hdrCat, ['open', 'otwarte', 'otwarty'], true)) {
                                $hasOpen = true;
                            } elseif ($hdrCat === 'multi') {
                                $hasMulti = true;
                            } elseif ($hdrCat === 'single') {
                                $hasSingle = true;
                            }
                        }
                    }
                } elseif ($ext === 'txt') {
                    $rawBlocks = preg_split('/\r?\n\s*\r?\n/', trim($rawContent)) ?: [];
                    foreach ($rawBlocks as $block) {
                        $lines = [];
                        foreach (preg_split('/\r\n|\r|\n/', $block) ?: [] as $bl) {
                            $tbl = trim($bl);
                            if ($tbl !== '' && !str_starts_with($tbl, '#')) {
                                $lines[] = $tbl;
                            }
                        }
                        if (count($lines) < 2) {
                            continue;
                        }
                        $idx = 0;
                        if (isset($lines[$idx]) && str_starts_with($lines[$idx], '[')) {
                            $idx++;
                        }
                        $idx++; // question line
                        $optCount = 0;
                        $corrCount = 0;
                        for ($j = $idx; $j < count($lines); $j++) {
                            $ans = $lines[$j];
                            if ($ans === '') {
                                continue;
                            }
                            $optCount++;
                            if (preg_match('/^[\*\+]\s*/', $ans) || preg_match('/^\[(?:x|\+)\]\s*/i', $ans) || preg_match('/^\(\*\)\s*/', $ans)) {
                                $corrCount++;
                            }
                        }
                        if ($optCount > 0) {
                            if ($corrCount > 1) {
                                $hasMulti = true;
                            } else {
                                $hasSingle = true;
                            }
                        }
                    }
                }
            }
        }

        $isOpenOnly = $hasOpen && !$hasSingle && !$hasMulti;
        $category = 'single';
        if ($isOpenOnly) {
            $category = 'open';
        } elseif ($hasMulti && !$hasSingle && !$hasOpen) {
            $category = 'multi';
        } elseif (($hasSingle ? 1 : 0) + ($hasMulti ? 1 : 0) + ($hasOpen ? 1 : 0) > 1) {
            $category = 'mixed';
        }

        return [
            'has_single' => $hasSingle,
            'has_multi' => $hasMulti,
            'has_open' => $hasOpen,
            'is_open' => $isOpenOnly,
            'category' => $category,
        ];
    }
}

if (!function_exists('aq_normalize_points')) {
    /**
     * Validates an optional per-answer points array (one numeric weight per option).
     */
    function aq_normalize_points($raw, array $options): array
    {
        if (!is_array($raw) || count($raw) !== count($options)) {
            return [];
        }
        $out = [];
        foreach ($raw as $value) {
            if (!is_numeric($value)) {
                return [];
            }
            $out[] = (float)$value;
        }
        return $out;
    }
}

if (!function_exists('aq_score_multi_selection')) {
    /**
     * Scores a multi-choice answer using validated JSON per-option weights scaled
     * by pointsPerQuestion, falling back to balanced +/- weighting when absent.
     */
    function aq_score_multi_selection(array $selected, array $correct, array $points, float $pointsPerQuestion, int $optionCount): float
    {
        $positiveTotal = 0.0;
        foreach ($points as $value) {
            if ($value > 0) {
                $positiveTotal += (float)$value;
            }
        }

        $validPoints = false;
        if (!empty($points) && $positiveTotal > 0.0 && count($points) === $optionCount) {
            $signsOk = true;
            foreach ($correct as $ci) {
                if (!array_key_exists((int)$ci, $points)) {
                    $signsOk = false;
                    break;
                }
            }
            $sum = 0.0;
            if ($signsOk) {
                foreach ($points as $idx => $value) {
                    $w = (float)$value;
                    $sum += $w;
                    $isCorrect = in_array((int)$idx, $correct, true);
                    if ($isCorrect ? ($w <= 0.0) : ($w > 0.0)) {
                        $signsOk = false;
                        break;
                    }
                }
            }
            $validPoints = $signsOk && abs($sum) <= 0.001;
        }

        if ($validPoints) {
            $sumSelected = 0.0;
            foreach ($selected as $idx) {
                if (isset($points[$idx])) {
                    $sumSelected += (float)$points[$idx];
                }
            }
            return max(0.0, round($pointsPerQuestion * ($sumSelected / $positiveTotal), 2));
        }

        $cCount = max(1, count($correct));
        $wCount = max(1, $optionCount - $cCount);
        $corrLookup = array_flip($correct);
        $pts = 0.0;
        foreach ($selected as $si) {
            if (isset($corrLookup[$si])) {
                $pts += ($pointsPerQuestion / $cCount);
            } else {
                $pts -= ($pointsPerQuestion / $wCount);
            }
        }
        return max(0.0, round($pts, 2));
    }
}

if (!function_exists('aq_resolve_question_file_path')) {
    function aq_resolve_question_file_path(string $fileName, string $questionsDir): string
    {
        $clean = basename(str_replace('\\', '/', trim($fileName)));
        if ($clean === '' || !preg_match('/^[A-Za-z0-9_.-]+\.(json|txt)$/i', $clean)) {
            return '';
        }
        $direct = $questionsDir . '/' . $clean;
        if (is_file($direct)) {
            return $direct;
        }
        foreach (glob($questionsDir . '/*.{json,txt}', GLOB_BRACE) ?: [] as $cand) {
            if (strtolower(basename($cand)) === strtolower($clean)) {
                return $cand;
            }
        }
        return '';
    }
}

if (!function_exists('aq_load_questions_from_file')) {
    function aq_load_questions_from_file(string $fileName, string $questionsDir): array
    {
        $path = aq_resolve_question_file_path($fileName, $questionsDir);
        if ($path === '') {
            return [];
        }

        $actualName = basename($path);
        $moduleName = 'LAB';
        $levelName = '3.0';
        if (preg_match('/^([A-Za-z0-9]+)_(\d+)_(\d{2})_pytania(?:_(.+))?\.(json|txt)$/i', $actualName, $m)) {
            $moduleName = $m[1];
            $levelName = number_format(((int)$m[3]) / 10, 1, '.', '');
        } elseif (preg_match('/^([A-Za-z0-9]+)[_-]/', $actualName, $m)) {
            $moduleName = strtoupper($m[1]);
        }

        $rawContent = (string)@file_get_contents($path);
        if ($rawContent === '') {
            return [];
        }

        $ext = strtolower(pathinfo($actualName, PATHINFO_EXTENSION));
        if ($ext === 'json') {
            $data = json_decode($rawContent, true);
            if (!is_array($data)) {
                return [];
            }

            $fileShortName = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
            $effModule = $fileShortName !== '' ? $fileShortName : $moduleName;
            $rawLevel = $data['level'] ?? $data['poziom'] ?? null;
            if ($rawLevel !== null && $rawLevel !== '') {
                $levelNorm = trim(str_replace(',', '.', (string)$rawLevel));
                if (is_numeric($levelNorm) && (float)$levelNorm >= 0) {
                    $levelName = number_format((float)$levelNorm, 1, '.', '');
                } else {
                    $levelName = '3.0';
                }
            } else {
                $levelName = '3.0';
            }

            $rawQuestions = [];
            if (isset($data['questions']) && is_array($data['questions'])) {
                $rawQuestions = $data['questions'];
            } elseif (isset($data['pytania']) && is_array($data['pytania'])) {
                $rawQuestions = $data['pytania'];
            } elseif (isset($data[0])) {
                $rawQuestions = $data;
            }

            $out = [];
            foreach ($rawQuestions as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $qText = trim((string)($item['question'] ?? $item['pytanie'] ?? ''));
                if ($qText === '') {
                    continue;
                }

                $typeRaw = strtolower((string)($item['type'] ?? $item['typ'] ?? ''));
                $hasOptions = isset($item['answers']) || isset($item['odpowiedzi']) || isset($item['options']);
                $isOpen = ($typeRaw === 'open')
                    || (!$hasOptions && (isset($item['answer']) || isset($item['odpowiedz']) || isset($item['modelAnswer'])));

                if ($isOpen) {
                    $modelAns = (string)($item['answer'] ?? $item['odpowiedz'] ?? $item['modelAnswer'] ?? '');
                    $out[] = [
                        'id' => "{$effModule}-{$levelName}-" . ($idx + 1),
                        'file' => $actualName,
                        'module' => $effModule,
                        'level' => $levelName,
                        'type' => 'open',
                        'question' => $qText,
                        'options' => [],
                        'correctIndices' => [],
                        'correctIndex' => -1,
                        'modelAnswer' => $modelAns,
                    ];
                    continue;
                }

                $options = $item['answers'] ?? $item['odpowiedzi'] ?? $item['options'] ?? [];
                if (!is_array($options) || count($options) === 0) {
                    continue;
                }
                $options = array_values(array_map(static fn($o) => (string)$o, $options));

                $isMulti = ($typeRaw === 'multi')
                    || is_array($item['correct_answers'] ?? null)
                    || is_array($item['correctAnswers'] ?? null)
                    || is_array($item['poprawne_odpowiedzi'] ?? null)
                    || (is_array($item['correct_answer'] ?? null) && count($item['correct_answer']) > 1)
                    || (is_array($item['poprawna_odpowiedz'] ?? null) && count($item['poprawna_odpowiedz']) > 1);

                if ($isMulti) {
                    $rawCorr = $item['correct_answers']
                        ?? $item['correctAnswers']
                        ?? $item['poprawne_odpowiedzi']
                        ?? $item['correct_answer']
                        ?? $item['poprawna_odpowiedz']
                        ?? [0];
                    if (!is_array($rawCorr)) {
                        $rawCorr = [(int)$rawCorr];
                    }
                    $corrIndices = array_values(array_unique(array_filter(
                        array_map('intval', $rawCorr),
                        static fn(int $ci) => $ci >= 0 && $ci < count($options)
                    )));
                    if (empty($corrIndices)) {
                        $corrIndices = [0];
                    }
                    $out[] = [
                        'id' => "{$effModule}-{$levelName}-" . ($idx + 1),
                        'file' => $actualName,
                        'module' => $effModule,
                        'level' => $levelName,
                        'type' => 'multi',
                        'question' => $qText,
                        'options' => $options,
                        'correctIndices' => $corrIndices,
                        'correctIndex' => $corrIndices[0],
                        'points' => aq_normalize_points($item['points'] ?? null, $options),
                        'modelAnswer' => '',
                    ];
                } else {
                    $rawVal = $item['correct_answer']
                        ?? $item['correctAnswer']
                        ?? $item['poprawna_odpowiedz']
                        ?? 0;
                    $corrIdx = is_array($rawVal) ? (int)($rawVal[0] ?? 0) : (int)$rawVal;
                    if ($corrIdx < 0 || $corrIdx >= count($options)) {
                        $corrIdx = 0;
                    }
                    $out[] = [
                        'id' => "{$effModule}-{$levelName}-" . ($idx + 1),
                        'file' => $actualName,
                        'module' => $effModule,
                        'level' => $levelName,
                        'type' => 'single',
                        'question' => $qText,
                        'options' => $options,
                        'correctIndices' => [$corrIdx],
                        'correctIndex' => $corrIdx,
                        'modelAnswer' => '',
                    ];
                }
            }
            return $out;
        }

        // TXT format parser matching quizz.php
        $fileShortName = '';
        $allLines = preg_split('/\r\n|\r|\n/', $rawContent) ?: [];
        foreach ($allLines as $l) {
            $tr = trim($l);
            if ($tr === '') {
                continue;
            }
            if (!str_starts_with($tr, '#')) {
                break;
            }
            $b = ltrim(substr($tr, 1));
            if (preg_match('/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/iu', $b, $hm)) {
                $fileShortName = trim($hm[1]);
            }
        }
        $effModule = $fileShortName !== '' ? $fileShortName : $moduleName;

        $rawBlocks = preg_split('/\r?\n\s*\r?\n/', trim($rawContent)) ?: [];
        $out = [];
        foreach ($rawBlocks as $i => $block) {
            $lines = [];
            foreach (preg_split('/\r\n|\r|\n/', $block) ?: [] as $bl) {
                $tbl = trim($bl);
                if ($tbl !== '' && !str_starts_with($tbl, '#')) {
                    $lines[] = $tbl;
                }
            }
            if (count($lines) < 2) {
                continue;
            }

            $taskNum = $i + 1;
            $qNum = $i + 1;
            $qText = '';
            $lineIdx = 0;

            if (isset($lines[$lineIdx]) && str_starts_with($lines[$lineIdx], '[')) {
                if (preg_match('/^\[(?:zadanie\s*)?(\d+)\]$/i', $lines[$lineIdx], $tm)) {
                    $taskNum = (int)$tm[1];
                }
                $lineIdx++;
            }

            if ($lineIdx < count($lines)) {
                $qLine = $lines[$lineIdx];
                if (preg_match('/^\((\d+)\)\s*(.*)$/', $qLine, $qm) || preg_match('/^(\d+)[\.\)]\s*(.*)$/', $qLine, $qm)) {
                    $qNum = (int)$qm[1];
                    $qText = trim($qm[2]) !== '' ? trim($qm[2]) : "Question {$qNum}";
                } else {
                    $qText = $qLine;
                }
                $lineIdx++;
            }

            if ($qText === '') {
                continue;
            }

            $options = [];
            $corrIndices = [];
            for ($j = $lineIdx; $j < count($lines); $j++) {
                $ans = $lines[$j];
                $isCorrect = false;
                if (preg_match('/^[\*\+]\s*/', $ans) || preg_match('/^\[(?:x|\+)\]\s*/i', $ans) || preg_match('/^\(\*\)\s*/', $ans)) {
                    $isCorrect = true;
                    $ans = preg_replace('/^[\*\+]\s*/', '', $ans);
                    $ans = preg_replace('/^\[(?:x|\+)\]\s*/i', '', (string)$ans);
                    $ans = preg_replace('/^\(\*\)\s*/', '', (string)$ans);
                }
                $ans = trim((string)preg_replace('/^[A-Ha-h][\.\)]\s*/', '', (string)$ans));
                if ($ans !== '') {
                    $options[] = $ans;
                    if ($isCorrect) {
                        $corrIndices[] = count($options) - 1;
                    }
                }
            }

            if (empty($options)) {
                continue;
            }
            if (empty($corrIndices)) {
                $corrIndices = [0];
            }
            $isMulti = count($corrIndices) > 1;
            $out[] = [
                'id' => "{$effModule}-{$levelName}-{$taskNum}-{$qNum}",
                'file' => $actualName,
                'module' => $effModule,
                'level' => $levelName,
                'type' => $isMulti ? 'multi' : 'single',
                'question' => $qText,
                'options' => $options,
                'correctIndices' => $corrIndices,
                'correctIndex' => $corrIndices[0],
                'modelAnswer' => '',
            ];
        }

        return $out;
    }
}

if (!function_exists('aq_shuffle_list')) {
    function aq_shuffle_list(array $items): array
    {
        $list = array_values($items);
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }
        return $list;
    }
}

if (!function_exists('aq_prepare_question_options')) {
    function aq_prepare_question_options(array $q, bool $shuffleAnswers): array
    {
        if (($q['type'] ?? 'single') === 'open') {
            return $q;
        }
        $options = $q['options'] ?? [];
        if (!$shuffleAnswers || count($options) <= 1) {
            return $q;
        }
        $corrSet = array_flip($q['correctIndices'] ?? [$q['correctIndex'] ?? 0]);
        $origPoints = is_array($q['points'] ?? null) ? array_values(array_map('floatval', $q['points'])) : [];
        $hasPoints = count($origPoints) === count($options);
        $paired = [];
        foreach ($options as $idx => $optText) {
            $paired[] = [
                'text' => $optText,
                'isCorrect' => isset($corrSet[$idx]),
                'point' => $hasPoints ? ($origPoints[$idx] ?? 0.0) : null,
            ];
        }
        $shuffled = aq_shuffle_list($paired);
        $newOptions = [];
        $newCorr = [];
        $newPoints = [];
        foreach ($shuffled as $newIdx => $entry) {
            $newOptions[] = $entry['text'];
            if ($entry['isCorrect']) {
                $newCorr[] = $newIdx;
            }
            if ($hasPoints) {
                $newPoints[] = (float)$entry['point'];
            }
        }
        if (empty($newCorr)) {
            $newCorr = [0];
        }
        $q['options'] = $newOptions;
        $q['correctIndices'] = $newCorr;
        $q['correctIndex'] = ($q['type'] === 'multi') ? $newCorr : $newCorr[0];
        if ($hasPoints) {
            $q['points'] = $newPoints;
        }
        return $q;
    }
}

if (!function_exists('aq_draw_additional_questions')) {
    function aq_draw_additional_questions(array $attempt, array $confDetails, string $questionsDir): array
    {
        $aqCfg = $confDetails['additionalQuestions'];
        $reqMulti = (int)($aqCfg['multi'] ?? 0);
        $reqSingle = (int)($aqCfg['single'] ?? 0);
        $reqOpen = (int)($aqCfg['open'] ?? 0);

        // Collect seen normalized texts (and IDs as fallback for empty text) from the student's existing attempt
        $seenIds = [];
        $seenTexts = [];
        foreach (($attempt['questions'] ?? []) as $sq) {
            if (!is_array($sq)) {
                continue;
            }
            $sid = trim((string)($sq['id'] ?? ''));
            if ($sid !== '') {
                $seenIds[$sid] = true;
            }
            $stext = aq_normalize_text((string)($sq['question'] ?? $sq['text'] ?? ''));
            if ($stext !== '') {
                $seenTexts[$stext] = true;
            }
        }

        // Strict pool: use ONLY files configured originally in this quiz ([files] and [open_files]).
        $explicitFiles = array_values(array_unique(array_merge(
            array_keys($confDetails['files'] ?? []),
            array_keys($confDetails['openFiles'] ?? [])
        )));

        $primaryFiles = $explicitFiles;
        // Fallback to module-matched files ONLY when neither [files] nor [open_files] was configured in .conf
        if (empty($primaryFiles) && !empty($confDetails['modules'])) {
            foreach (array_keys($confDetails['modules']) as $mod) {
                $num = (strtoupper((string)$mod) === 'POLITYKA') ? '120' : '90';
                foreach (['30', '40', '50'] as $lvl) {
                    $primaryFiles[] = "{$mod}_{$num}_{$lvl}_pytania_proste.json";
                    $primaryFiles[] = "{$mod}_{$num}_{$lvl}_pytania_multi_lab.json";
                    $primaryFiles[] = "{$mod}_{$num}_{$lvl}_pytania_open.json";
                }
            }
            $primaryFiles = array_values(array_unique($primaryFiles));
        }

        $pools = ['multi' => [], 'single' => [], 'open' => []];
        $quizPresentTypes = ['multi' => false, 'single' => false, 'open' => false];
        $poolSeenTexts = [];
        $loadedFilesLower = [];

        $addFileToPools = static function (string $filePathOrName) use (
            $questionsDir,
            &$seenIds,
            &$seenTexts,
            &$poolSeenTexts,
            &$pools,
            &$quizPresentTypes,
            &$loadedFilesLower
        ): void {
            $resolved = aq_resolve_question_file_path($filePathOrName, $questionsDir);
            if ($resolved === '') {
                return;
            }
            $lowerName = strtolower(basename($resolved));
            if (isset($loadedFilesLower[$lowerName])) {
                return;
            }
            $loadedFilesLower[$lowerName] = true;

            $loaded = aq_load_questions_from_file($resolved, $questionsDir);
            foreach ($loaded as $q) {
                $qType = $q['type'] ?? 'single';
                if (isset($quizPresentTypes[$qType])) {
                    $quizPresentTypes[$qType] = true;
                }
                $qid = trim((string)($q['id'] ?? ''));
                $qNorm = aq_normalize_text((string)($q['question'] ?? ''));
                if ($qNorm === '') {
                    continue;
                }
                if (isset($seenTexts[$qNorm]) || isset($poolSeenTexts[$qNorm])) {
                    continue;
                }
                // Check ID only when question text wasn't matched (already guaranteed by above check if text differs)
                if ($qid !== '' && isset($seenIds[$qid]) && empty($q['question'])) {
                    continue;
                }
                $poolSeenTexts[$qNorm] = true;
                if (isset($pools[$qType])) {
                    $pools[$qType][] = $q;
                }
            }
        };

        // Load exclusively the original files of this quiz (never pull unrelated files from questions/)
        foreach ($primaryFiles as $pf) {
            $addFileToPools($pf);
        }

        // Enforce strict category matching: never draw categories not present in this quiz
        $effMulti = !empty($quizPresentTypes['multi']) ? $reqMulti : 0;
        $effSingle = !empty($quizPresentTypes['single']) ? $reqSingle : 0;
        $effOpen = !empty($quizPresentTypes['open']) ? $reqOpen : 0;

        $drawnMulti = array_slice(aq_shuffle_list($pools['multi']), 0, $effMulti);
        $drawnSingle = array_slice(aq_shuffle_list($pools['single']), 0, $effSingle);
        $drawnOpen = array_slice(aq_shuffle_list($pools['open']), 0, $effOpen);

        $shuffleAns = (bool)($confDetails['shuffleAnswers'] ?? true);
        $drawnAll = [];
        foreach (array_merge($drawnMulti, $drawnSingle, $drawnOpen) as $q) {
            $drawnAll[] = aq_prepare_question_options($q, $shuffleAns);
        }

        $testInfo = is_array($attempt['test'] ?? null) ? $attempt['test'] : [];
        $pointsPerQuestion = (float)($confDetails['pointsPerQuestion'] ?? 1.0);
        if ($pointsPerQuestion <= 0) {
            $tMax = (float)($testInfo['maxPoints'] ?? 0);
            $tCnt = (int)($testInfo['totalQuestions'] ?? count($attempt['questions'] ?? []));
            $pointsPerQuestion = ($tMax > 0 && $tCnt > 0) ? round($tMax / $tCnt, 2) : 1.0;
        }

        return [
            'questions' => $drawnAll,
            'pointsPerQuestion' => $pointsPerQuestion,
            'quizPresentTypes' => $quizPresentTypes,
            'requested' => [
                'multi' => $effMulti,
                'single' => $effSingle,
                'open' => $effOpen,
                'total' => $effMulti + $effSingle + $effOpen,
            ],
            'drawn' => [
                'multi' => count($drawnMulti),
                'single' => count($drawnSingle),
                'open' => count($drawnOpen),
                'total' => count($drawnAll),
            ],
            'poolAvailable' => [
                'multi' => $effMulti > 0 || $quizPresentTypes['multi'] ? count($pools['multi']) : 0,
                'single' => $effSingle > 0 || $quizPresentTypes['single'] ? count($pools['single']) : 0,
                'open' => $effOpen > 0 || $quizPresentTypes['open'] ? count($pools['open']) : 0,
            ],
        ];
    }
}

if (!function_exists('aq_score_single_additional_question')) {
    function aq_score_single_additional_question(array $submitted, float $pointsPerQuestion, int $number): array
    {
        $type = strtolower((string)($submitted['type'] ?? 'single'));
        $options = is_array($submitted['options'] ?? null) ? array_values(array_map('strval', $submitted['options'])) : [];
        $qText = trim((string)($submitted['question'] ?? ''));
        $qId = (string)($submitted['id'] ?? $number);
        $module = (string)($submitted['module'] ?? 'ADDITIONAL');
        $level = (string)($submitted['level'] ?? '3.0');
        $modelAnswer = (string)($submitted['modelAnswer'] ?? '');

        if ($type === 'open') {
            $studentAnswerText = trim((string)($submitted['studentAnswerText'] ?? ''));
            $rawPts = isset($submitted['openPoints']) ? (float)$submitted['openPoints'] : 0.0;
            $qPts = min($pointsPerQuestion, max(0.0, round($rawPts, 2)));
            $status = ($qPts >= ($pointsPerQuestion - 0.001)) ? 'correct' : ($qPts > 0.0 ? 'partial' : 'wrong');

            return [
                'number' => $number,
                'id' => $qId,
                'module' => $module,
                'level' => $level,
                'type' => 'open',
                'question' => $qText,
                'options' => [],
                'correctIndex' => -1,
                'selectedIndex' => -1,
                'studentAnswerText' => $studentAnswerText,
                'modelAnswer' => $modelAnswer,
                'studentAnswersText' => $studentAnswerText !== '' ? [$studentAnswerText] : [],
                'correctAnswersText' => $modelAnswer !== '' ? [$modelAnswer] : [],
                'status' => $status,
                'points' => $qPts,
                'maxPoints' => $pointsPerQuestion,
                'checked' => true,
                'isGraded' => true,
                'gradedAt' => date('Y-m-d H:i:s'),
                'isAdditional' => true,
            ];
        }

        if ($type === 'multi') {
            $rawCorr = $submitted['correctIndices'] ?? ($submitted['correctIndex'] ?? [0]);
            if (!is_array($rawCorr)) {
                $rawCorr = [(int)$rawCorr];
            }
            $corrIndices = array_values(array_unique(array_filter(
                array_map('intval', $rawCorr),
                static fn(int $ci) => $ci >= 0 && $ci < count($options)
            )));
            if (empty($corrIndices) && !empty($options)) {
                $corrIndices = [0];
            }

            $rawSel = $submitted['selectedIndices'] ?? ($submitted['selectedIndex'] ?? []);
            if (!is_array($rawSel)) {
                $rawSel = ($rawSel === '' || $rawSel === null || (int)$rawSel < 0) ? [] : [(int)$rawSel];
            }
            $selIndices = array_values(array_unique(array_filter(
                array_map('intval', $rawSel),
                static fn(int $si) => $si >= 0 && $si < count($options)
            )));

            $pointsArr = aq_normalize_points($submitted['points'] ?? null, $options);

            if (empty($selIndices)) {
                $qPts = 0.0;
                $status = 'unanswered';
            } else {
                $qPts = aq_score_multi_selection($selIndices, $corrIndices, $pointsArr, $pointsPerQuestion, count($options));
                if ($qPts > $pointsPerQuestion) {
                    $qPts = $pointsPerQuestion;
                }
                if (abs($qPts - $pointsPerQuestion) < 0.01) {
                    $qPts = $pointsPerQuestion;
                    $status = 'correct';
                } elseif ($qPts > 0.0) {
                    $status = 'partial';
                } else {
                    $status = 'wrong';
                }
            }

            $studentAnswersText = [];
            foreach ($selIndices as $si) {
                $studentAnswersText[] = chr(65 + $si) . '. ' . $options[$si];
            }
            $correctAnswersText = [];
            foreach ($corrIndices as $ci) {
                $correctAnswersText[] = chr(65 + $ci) . '. ' . $options[$ci];
            }

            return [
                'number' => $number,
                'id' => $qId,
                'module' => $module,
                'level' => $level,
                'type' => 'multi',
                'question' => $qText,
                'options' => $options,
                'correctIndex' => $corrIndices,
                'selectedIndex' => $selIndices,
                'studentAnswerText' => implode('; ', $studentAnswersText),
                'modelAnswer' => '',
                'studentAnswersText' => $studentAnswersText,
                'correctAnswersText' => $correctAnswersText,
                'status' => $status,
                'points' => $qPts,
                'maxPoints' => $pointsPerQuestion,
                'isAdditional' => true,
            ];
        }

        // Single choice
        $corrIdx = is_array($submitted['correctIndex'] ?? null)
            ? (int)($submitted['correctIndex'][0] ?? 0)
            : (int)($submitted['correctIndex'] ?? 0);
        if ($corrIdx < 0 || $corrIdx >= count($options)) {
            $corrIdx = 0;
        }
        $selRaw = $submitted['selectedIndex'] ?? -1;
        $selIdx = ($selRaw === null || $selRaw === '' || is_array($selRaw)) ? -1 : (int)$selRaw;
        if ($selIdx < 0 || $selIdx >= count($options)) {
            $selIdx = -1;
        }

        if ($selIdx < 0) {
            $qPts = 0.0;
            $status = 'unanswered';
        } elseif ($selIdx === $corrIdx) {
            $qPts = $pointsPerQuestion;
            $status = 'correct';
        } else {
            $qPts = 0.0;
            $status = 'wrong';
        }

        $studentAnswersText = ($selIdx >= 0 && isset($options[$selIdx])) ? [chr(65 + $selIdx) . '. ' . $options[$selIdx]] : [];
        $correctAnswersText = isset($options[$corrIdx]) ? [chr(65 + $corrIdx) . '. ' . $options[$corrIdx]] : [];

        return [
            'number' => $number,
            'id' => $qId,
            'module' => $module,
            'level' => $level,
            'type' => 'single',
            'question' => $qText,
            'options' => $options,
            'correctIndex' => $corrIdx,
            'selectedIndex' => $selIdx,
            'studentAnswerText' => $studentAnswersText[0] ?? '',
            'modelAnswer' => '',
            'studentAnswersText' => $studentAnswersText,
            'correctAnswersText' => $correctAnswersText,
            'status' => $status,
            'points' => $qPts,
            'maxPoints' => $pointsPerQuestion,
            'isAdditional' => true,
        ];
    }
}

if (!function_exists('aq_find_attempt_and_paths')) {
    function aq_find_attempt_and_paths(array $payload, string $baseDir, callable $pathsResolver): array
    {
        $statDir = $baseDir . '/stat';
        $targetQuiz = trim((string)($payload['quiz'] ?? $_GET['quiz'] ?? ''));
        $recordId = (int)($payload['recordId'] ?? $payload['id'] ?? $_GET['id'] ?? 0);
        $fileParam = basename(trim((string)($payload['file'] ?? $_GET['file'] ?? '')));

        $paths = $pathsResolver($targetQuiz);
        $attemptPath = '';
        $attempt = null;

        if ($fileParam !== '' && preg_match('/^[A-Za-z0-9_.-]+\.json$/i', $fileParam)) {
            $cand = $statDir . '/' . $fileParam;
            if (is_file($cand)) {
                $dec = json_decode((string)@file_get_contents($cand), true);
                if (is_array($dec)) {
                    $attemptPath = $cand;
                    $attempt = $dec;
                    $qIdent = (string)($dec['configFile'] ?? $dec['quiz'] ?? $targetQuiz);
                    if ($qIdent !== '') {
                        $paths = $pathsResolver($qIdent);
                    }
                }
            }
        }

        if ($attempt === null && $recordId > 0 && is_file($paths['statsPath'])) {
            $stDec = json_decode((string)@file_get_contents($paths['statsPath']), true);
            if (is_array($stDec) && !empty($stDec['records'])) {
                foreach ($stDec['records'] as $r) {
                    if ((int)($r['id'] ?? 0) === $recordId) {
                        $af = basename((string)($r['attemptFile'] ?? ''));
                        if ($af !== '' && is_file($statDir . '/' . $af)) {
                            $dec = json_decode((string)@file_get_contents($statDir . '/' . $af), true);
                            if (is_array($dec)) {
                                $attemptPath = $statDir . '/' . $af;
                                $attempt = $dec;
                                break;
                            }
                        }
                        // Construct attempt structure from stats record if attemptFile does not exist yet
                        $cleanAlbum = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($r['studentId'] ?? 'student')) ?: 'student';
                        $af = $af !== '' ? $af : ("attempt_{$paths['slug']}_{$recordId}_{$cleanAlbum}_" . date('Ymd_His') . '.json');
                        $attemptPath = $statDir . '/' . $af;
                        $attempt = [
                            'version' => defined('QUIZZ_APP_VERSION') ? QUIZZ_APP_VERSION : '0.0.9',
                            'attemptFile' => $af,
                            'recordId' => $recordId,
                            'quiz' => $paths['slug'],
                            'quizName' => $stDec['quizName'] ?? $paths['slug'],
                            'configFile' => $stDec['configFile'] ?? $paths['confFile'],
                            'subject' => $stDec['subject'] ?? $paths['slug'],
                            'student' => [
                                'fullName' => $r['student'] ?? 'Student',
                                'studentId' => $r['studentId'] ?? '-',
                                'group' => $r['group'] ?? '-',
                                'ip' => $r['ip'] ?? '-',
                            ],
                            'test' => [
                                'startedAt' => $r['startedAt'] ?? '',
                                'finishedAt' => $r['finishedAt'] ?? '',
                                'durationSeconds' => (int)($r['durationSeconds'] ?? 0),
                                'duration' => $r['duration'] ?? '-',
                                'points' => (float)($r['points'] ?? 0.0),
                                'maxPoints' => (float)($r['maxPoints'] ?? 0.0),
                                'percentage' => (float)($r['percentage'] ?? 0.0),
                                'grade' => (string)($r['grade'] ?? '2.0'),
                                'passed' => (bool)($r['passed'] ?? false),
                                'totalQuestions' => (int)($r['totalQuestions'] ?? count($r['questions'] ?? [])),
                                'correct' => (int)($r['correct'] ?? 0),
                                'wrong' => (int)($r['wrong'] ?? 0),
                                'unanswered' => (int)($r['unanswered'] ?? 0),
                                'repeatAttempt' => (bool)($r['repeatAttempt'] ?? false),
                            ],
                            'modules' => is_array($r['modules'] ?? null) ? $r['modules'] : [],
                            'questions' => is_array($r['questions'] ?? null) ? $r['questions'] : [],
                        ];
                        break;
                    }
                }
            }
        }

        return [
            'attempt' => $attempt,
            'attemptPath' => $attemptPath,
            'fileName' => $attemptPath !== '' ? basename($attemptPath) : $fileParam,
            'paths' => $paths,
            'recordId' => $attempt !== null ? (int)($attempt['recordId'] ?? $recordId) : $recordId,
        ];
    }
}

if (!function_exists('aq_build_module_stats')) {
    /**
     * Rebuild per-module statistics from the question list.
     * Used after manual grading of open questions so the module results
     * shown in the exam sheet stay in sync with the awarded points.
     *
     * @param array $questions            Question entries stored in the attempt JSON.
     * @param float $defaultMaxPoints     Maximum points per question when not stored.
     * @return array<string, array{total:int,correct:int,wrong:int,unanswered:int,points:float,maxPoints:float}>
     */
    function aq_build_module_stats(array $questions, float $defaultMaxPoints = 1.0): array
    {
        $stats = [];
        $defaultMaxPoints = $defaultMaxPoints > 0 ? $defaultMaxPoints : 1.0;

        foreach ($questions as $q) {
            if (!is_array($q)) {
                continue;
            }

            $module = trim((string)($q['module'] ?? ''));
            if ($module === '') {
                $module = 'LAB';
            }

            $maxPts = isset($q['maxPoints']) ? (float)$q['maxPoints'] : $defaultMaxPoints;
            if ($maxPts <= 0) {
                $maxPts = $defaultMaxPoints;
            }

            $points = isset($q['points']) ? (float)$q['points'] : 0.0;
            $status = strtolower(trim((string)($q['status'] ?? '')));

            if (!isset($stats[$module])) {
                $stats[$module] = [
                    'total' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                    'unanswered' => 0,
                    'points' => 0.0,
                    'maxPoints' => 0.0,
                ];
            }

            $stats[$module]['total']++;
            $stats[$module]['maxPoints'] += $maxPts;
            $stats[$module]['points'] += $points;

            if ($status === 'correct') {
                $stats[$module]['correct']++;
            } elseif ($status === 'unanswered') {
                $stats[$module]['unanswered']++;
            } elseif ($status === 'open') {
                // Open question is still awaiting manual review.
            } else {
                $stats[$module]['wrong']++;
            }
        }

        foreach ($stats as &$moduleStats) {
            $moduleStats['points'] = round($moduleStats['points'], 2);
            $moduleStats['maxPoints'] = round($moduleStats['maxPoints'], 2);
        }
        unset($moduleStats);

        return $stats;
    }
}

if (!function_exists('aq_has_ungraded_open_questions')) {
    function aq_has_ungraded_open_questions(array $attempt): bool
    {
        $questions = $attempt['questions'] ?? null;
        if (is_array($questions) && count($questions) > 0) {
            foreach ($questions as $q) {
                if (!is_array($q)) {
                    continue;
                }
                $qType = strtolower((string)($q['type'] ?? $q['typ'] ?? ''));
                $opts = $q['options'] ?? $q['answers'] ?? $q['odpowiedzi'] ?? null;
                $hasOpts = is_array($opts) && count($opts) > 0;
                $isOpen = ($qType === 'open') || (!$hasOpts && !empty($q['modelAnswer']));
                if (!$isOpen) {
                    continue;
                }
                $status = strtolower(trim((string)($q['status'] ?? '')));
                $pts = (float)($q['points'] ?? 0.0);
                $isGraded = !empty($q['checked'])
                    || !empty($q['isGraded'])
                    || in_array($status, ['graded', 'checked', 'correct', 'partial', 'wrong'], true)
                    || $pts > 0.0;
                if (!$isGraded) {
                    return true;
                }
            }
            return false;
        }
        return !empty($attempt['hasUncheckedOpen']);
    }
}

if (!function_exists('aq_handle_draw_request')) {
    function aq_handle_draw_request(array $payload, string $baseDir, callable $pathsResolver): array
    {
        $found = aq_find_attempt_and_paths($payload, $baseDir, $pathsResolver);
        $attempt = $found['attempt'];
        $paths = $found['paths'];

        if (!is_array($attempt)) {
            return ['ok' => false, 'error' => 'Student attempt record not found.'];
        }

        $currentGrade = trim((string)($attempt['test']['grade'] ?? ''));
        if ($currentGrade !== '2.0') {
            return ['ok' => false, 'error' => 'Additional questions are only available for students with grade 2.0.'];
        }

        if (aq_has_ungraded_open_questions($attempt)) {
            return ['ok' => false, 'error' => 'All open questions in this attempt must be graded before starting additional questions.'];
        }

        $confDetails = aq_parse_quiz_conf($paths['confPath']);
        if (empty($confDetails['additionalQuestions']['enabled'])) {
            return ['ok' => false, 'error' => 'Additional questions option is disabled in this quiz configuration.'];
        }

        $drawRes = aq_draw_additional_questions($attempt, $confDetails, $baseDir . '/questions');

        return [
            'ok' => true,
            'quiz' => $paths['slug'],
            'configFile' => $paths['confFile'],
            'recordId' => $found['recordId'],
            'attemptFile' => $found['fileName'],
            'student' => $attempt['student'] ?? [],
            'test' => $attempt['test'] ?? [],
            'additionalConfig' => [
                'enabled' => (bool)($confDetails['additionalQuestions']['enabled'] ?? false),
                'multi' => (int)($drawRes['requested']['multi'] ?? 0),
                'single' => (int)($drawRes['requested']['single'] ?? 0),
                'open' => (int)($drawRes['requested']['open'] ?? 0),
            ],
            'quizPresentTypes' => $drawRes['quizPresentTypes'],
            'grades' => $confDetails['grades'],
            'pointsPerQuestion' => $drawRes['pointsPerQuestion'],
            'questions' => $drawRes['questions'],
            'requested' => $drawRes['requested'],
            'drawn' => $drawRes['drawn'],
            'poolAvailable' => $drawRes['poolAvailable'],
        ];
    }
}

if (!function_exists('aq_handle_save_request')) {
    function aq_handle_save_request(array $payload, string $baseDir, callable $pathsResolver, callable $summaryComputer): array
    {
        $found = aq_find_attempt_and_paths($payload, $baseDir, $pathsResolver);
        $attempt = $found['attempt'];
        $attemptPath = $found['attemptPath'];
        $fileName = $found['fileName'];
        $paths = $found['paths'];
        $recordId = $found['recordId'];

        if (!is_array($attempt) || $attemptPath === '') {
            return ['ok' => false, 'error' => 'Student attempt record not found.'];
        }

        $currentGrade = trim((string)($attempt['test']['grade'] ?? ''));
        if ($currentGrade !== '2.0') {
            return ['ok' => false, 'error' => 'Additional questions can only be saved for students with grade 2.0.'];
        }

        if (aq_has_ungraded_open_questions($attempt)) {
            return ['ok' => false, 'error' => 'All open questions in this attempt must be graded before saving additional questions.'];
        }

        $submittedQuestions = $payload['questions'] ?? null;
        if (!is_array($submittedQuestions) || count($submittedQuestions) === 0) {
            return ['ok' => false, 'error' => 'No additional questions provided to save.'];
        }

        $confDetails = aq_parse_quiz_conf($paths['confPath']);
        $testInfo = is_array($attempt['test'] ?? null) ? $attempt['test'] : [];

        $initialPoints = (float)($testInfo['points'] ?? 0.0);
        $initialMaxPoints = (float)($testInfo['maxPoints'] ?? 0.0);
        $initialTotalQ = (int)($testInfo['totalQuestions'] ?? count($attempt['questions'] ?? []));
        $initialPct = isset($testInfo['percentage'])
            ? (float)$testInfo['percentage']
            : ($initialMaxPoints > 0 ? round(($initialPoints / $initialMaxPoints) * 100, 1) : 0.0);
        $initialCorrect = (int)($testInfo['correct'] ?? 0);
        $initialWrong = (int)($testInfo['wrong'] ?? 0);
        $initialUnanswered = (int)($testInfo['unanswered'] ?? 0);

        $pointsPerQuestion = (float)($confDetails['pointsPerQuestion'] ?? 1.0);
        if ($pointsPerQuestion <= 0) {
            $pointsPerQuestion = ($initialMaxPoints > 0 && $initialTotalQ > 0)
                ? round($initialMaxPoints / $initialTotalQ, 2)
                : 1.0;
        }

        // Preserve original per-question maxPoints on existing questions for consistent future open re-grading
        if (!isset($attempt['questions']) || !is_array($attempt['questions'])) {
            $attempt['questions'] = [];
        }
        $origPerQ = ($initialMaxPoints > 0 && $initialTotalQ > 0 && count($attempt['questions']) === $initialTotalQ)
            ? round($initialMaxPoints / $initialTotalQ, 2)
            : $pointsPerQuestion;
        foreach ($attempt['questions'] as &$origQ) {
            if (is_array($origQ) && !isset($origQ['maxPoints'])) {
                $origQ['maxPoints'] = $origPerQ;
            }
        }
        unset($origQ);

        if (!isset($attempt['modules']) || !is_array($attempt['modules'])) {
            $attempt['modules'] = [];
        }

        $startNum = max($initialTotalQ, count($attempt['questions']));
        $scoredQuestions = [];
        $addPoints = 0.0;
        $addCorrect = 0;
        $addWrong = 0;
        $addUnanswered = 0;
        $addMultiCount = 0;
        $addSingleCount = 0;
        $addOpenCount = 0;

        foreach (array_values($submittedQuestions) as $idx => $subQ) {
            if (!is_array($subQ)) {
                continue;
            }
            $scored = aq_score_single_additional_question($subQ, $pointsPerQuestion, $startNum + $idx + 1);
            $scoredQuestions[] = $scored;
            $attempt['questions'][] = $scored;

            $qPts = (float)$scored['points'];
            $addPoints += $qPts;

            if ($scored['type'] === 'multi') {
                $addMultiCount++;
            } elseif ($scored['type'] === 'open') {
                $addOpenCount++;
            } else {
                $addSingleCount++;
            }

            if ($scored['status'] === 'correct') {
                $addCorrect++;
            } elseif ($scored['status'] === 'unanswered') {
                $addUnanswered++;
            } elseif ($scored['status'] === 'wrong') {
                $addWrong++;
            }

            $mod = (string)($scored['module'] ?? 'ADDITIONAL');
            if ($mod === '') {
                $mod = 'ADDITIONAL';
            }
            if (!isset($attempt['modules'][$mod]) || !is_array($attempt['modules'][$mod])) {
                $attempt['modules'][$mod] = [
                    'total' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                    'unanswered' => 0,
                    'points' => 0.0,
                    'maxPoints' => 0.0,
                ];
            }
            $attempt['modules'][$mod]['total'] = (int)($attempt['modules'][$mod]['total'] ?? 0) + 1;
            $attempt['modules'][$mod]['points'] = round((float)($attempt['modules'][$mod]['points'] ?? 0.0) + $qPts, 2);
            $attempt['modules'][$mod]['maxPoints'] = round((float)($attempt['modules'][$mod]['maxPoints'] ?? 0.0) + $pointsPerQuestion, 2);
            if ($scored['status'] === 'correct') {
                $attempt['modules'][$mod]['correct'] = (int)($attempt['modules'][$mod]['correct'] ?? 0) + 1;
            } elseif ($scored['status'] === 'unanswered') {
                $attempt['modules'][$mod]['unanswered'] = (int)($attempt['modules'][$mod]['unanswered'] ?? 0) + 1;
            } elseif ($scored['status'] === 'wrong') {
                $attempt['modules'][$mod]['wrong'] = (int)($attempt['modules'][$mod]['wrong'] ?? 0) + 1;
            }
        }

        $addCount = count($scoredQuestions);
        $addMaxPoints = round($addCount * $pointsPerQuestion, 2);
        $newTotalPoints = round($initialPoints + $addPoints, 2);
        $newMaxPoints = round($initialMaxPoints + $addMaxPoints, 2);
        $newTotalQ = $initialTotalQ + $addCount;
        $newPct = ($newMaxPoints > 0) ? round(($newTotalPoints / $newMaxPoints) * 100, 1) : 0.0;

        $gradeRes = aq_determine_grade($newTotalPoints, $newMaxPoints, $confDetails['grades']);
        $newGrade = $gradeRes['grade'];
        $newPassed = $gradeRes['passed'];

        $newCorrect = $initialCorrect + $addCorrect;
        $newWrong = $initialWrong + $addWrong;
        $newUnanswered = $initialUnanswered + $addUnanswered;

        $firstSessionGrade = (string)($attempt['initialGrade'] ?? ($testInfo['initialGrade'] ?? $currentGrade));
        $firstSessionPoints = isset($attempt['initialPoints']) ? (float)$attempt['initialPoints'] : $initialPoints;
        $firstSessionMaxPoints = isset($attempt['initialMaxPoints']) ? (float)$attempt['initialMaxPoints'] : $initialMaxPoints;
        $firstSessionPct = isset($attempt['initialPercentage']) ? (float)$attempt['initialPercentage'] : $initialPct;

        $sessionInfo = [
            'completedAt' => date('Y-m-d H:i:s'),
            'initialGrade' => $firstSessionGrade,
            'initialPoints' => round($firstSessionPoints, 2),
            'initialMaxPoints' => round($firstSessionMaxPoints, 2),
            'initialPercentage' => round($firstSessionPct, 1),
            'additionalQuestionsCount' => $addCount,
            'additionalMultiCount' => $addMultiCount,
            'additionalSingleCount' => $addSingleCount,
            'additionalOpenCount' => $addOpenCount,
            'additionalPoints' => round($addPoints, 2),
            'additionalMaxPoints' => $addMaxPoints,
            'pointsPerQuestion' => $pointsPerQuestion,
            'finalGrade' => $newGrade,
            'finalPoints' => $newTotalPoints,
            'finalMaxPoints' => $newMaxPoints,
            'finalPercentage' => $newPct,
            'passed' => $newPassed,
        ];

        $attempt['attemptFile'] = $fileName;
        $attempt['hasAdditionalSession'] = true;
        $attempt['initialGrade'] = $firstSessionGrade;
        $attempt['initialPoints'] = round($firstSessionPoints, 2);
        $attempt['initialMaxPoints'] = round($firstSessionMaxPoints, 2);
        $attempt['initialPercentage'] = round($firstSessionPct, 1);
        $attempt['additionalSession'] = $sessionInfo;

        $attempt['test']['points'] = $newTotalPoints;
        $attempt['test']['maxPoints'] = $newMaxPoints;
        $attempt['test']['percentage'] = $newPct;
        $attempt['test']['grade'] = $newGrade;
        $attempt['test']['passed'] = $newPassed;
        $attempt['test']['totalQuestions'] = $newTotalQ;
        $attempt['test']['correct'] = $newCorrect;
        $attempt['test']['wrong'] = $newWrong;
        $attempt['test']['unanswered'] = $newUnanswered;
        $attempt['test']['hasAdditionalSession'] = true;
        $attempt['test']['initialGrade'] = $firstSessionGrade;
        $attempt['test']['additionalSession'] = $sessionInfo;

        @file_put_contents($attemptPath, json_encode($attempt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        @chmod($attemptPath, 0664);

        // Determine if any open questions remain unchecked
        $hasUncheckedOpen = false;
        foreach ($attempt['questions'] as $chkQ) {
            if (($chkQ['type'] ?? '') === 'open' && empty($chkQ['checked']) && empty($chkQ['isGraded'])) {
                $hasUncheckedOpen = true;
                break;
            }
        }

        // Update *.stat records and summary
        if (is_file($paths['statsPath'])) {
            $stDec = json_decode((string)@file_get_contents($paths['statsPath']), true);
            if (is_array($stDec) && isset($stDec['records']) && is_array($stDec['records'])) {
                $updatedRec = false;
                foreach ($stDec['records'] as &$rec) {
                    if (($recordId > 0 && (int)($rec['id'] ?? 0) === $recordId) || ($fileName !== '' && ($rec['attemptFile'] ?? '') === $fileName)) {
                        $rec['points'] = $newTotalPoints;
                        $rec['maxPoints'] = $newMaxPoints;
                        $rec['percentage'] = $newPct;
                        $rec['grade'] = $newGrade;
                        $rec['passed'] = $newPassed;
                        $rec['totalQuestions'] = $newTotalQ;
                        $rec['correct'] = $newCorrect;
                        $rec['wrong'] = $newWrong;
                        $rec['unanswered'] = $newUnanswered;
                        $rec['modules'] = $attempt['modules'];
                        $rec['questions'] = $attempt['questions'];
                        $rec['attemptFile'] = $fileName;
                        $rec['hasAnswers'] = !empty($attempt['questions']);
                        $rec['hasUncheckedOpen'] = $hasUncheckedOpen;
                        $rec['hasAdditionalSession'] = true;
                        $rec['initialGrade'] = $firstSessionGrade;
                        $rec['initialPoints'] = round($firstSessionPoints, 2);
                        $rec['initialMaxPoints'] = round($firstSessionMaxPoints, 2);
                        $rec['initialPercentage'] = round($firstSessionPct, 1);
                        $rec['additionalSession'] = $sessionInfo;
                        $updatedRec = true;
                        break;
                    }
                }
                unset($rec);
                if ($updatedRec) {
                    $stDec['updatedAt'] = date('Y-m-d H:i:s');
                    $stDec['summary'] = $summaryComputer($stDec['records']);
                    @file_put_contents($paths['statsPath'], json_encode($stDec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
                    @chmod($paths['statsPath'], 0664);
                }
            }
        }

        // Update matching entry in IP registry if present
        if (is_file($paths['registryPath'])) {
            $regDec = json_decode((string)@file_get_contents($paths['registryPath']), true);
            if (is_array($regDec)) {
                $stName = (string)($attempt['student']['fullName'] ?? '');
                $stId = (string)($attempt['student']['studentId'] ?? '');
                $stFin = (string)($attempt['test']['finishedAt'] ?? '');
                $regChanged = false;
                foreach ($regDec as &$ipEntry) {
                    if (!is_array($ipEntry) || !isset($ipEntry['tests']) || !is_array($ipEntry['tests'])) {
                        continue;
                    }
                    foreach ($ipEntry['tests'] as &$tItem) {
                        $matchesFin = ($stFin !== '' && ($tItem['finishedAt'] ?? '') === $stFin);
                        $matchesId = ($stId !== '' && $stId !== '-' && ($tItem['album'] ?? '') === $stId);
                        $matchesName = ($stName !== '' && ($tItem['student'] ?? '') === $stName);
                        if ($matchesFin || ($matchesId && $matchesName)) {
                            $tItem['points'] = $newTotalPoints;
                            $tItem['maxPoints'] = $newMaxPoints;
                            $tItem['score'] = $newTotalPoints . ' / ' . $newMaxPoints;
                            $tItem['percentage'] = $newPct;
                            $tItem['grade'] = $newGrade;
                            $tItem['passed'] = $newPassed;
                            $tItem['totalQuestions'] = $newTotalQ;
                            $tItem['correct'] = $newCorrect;
                            $tItem['wrong'] = $newWrong;
                            $tItem['unanswered'] = $newUnanswered;
                            $tItem['hasAdditionalSession'] = true;
                            $tItem['initialGrade'] = $firstSessionGrade;
                            $regChanged = true;
                        }
                    }
                    unset($tItem);
                }
                unset($ipEntry);
                if ($regChanged) {
                    @file_put_contents($paths['registryPath'], json_encode($regDec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
                    @chmod($paths['registryPath'], 0664);
                }
            }
        }

        return [
            'ok' => true,
            'message' => 'Additional questions session saved successfully.',
            'recordId' => $recordId,
            'attemptFile' => $fileName,
            'initialGrade' => $firstSessionGrade,
            'grade' => $newGrade,
            'passed' => $newPassed,
            'points' => $newTotalPoints,
            'maxPoints' => $newMaxPoints,
            'percentage' => $newPct,
            'additionalSession' => $sessionInfo,
            'attempt' => $attempt,
        ];
    }
}
