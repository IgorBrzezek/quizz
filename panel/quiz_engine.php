<?php
declare(strict_types=1);

/**
 * panel/quiz_engine.php - server-side question drawing and grading engine.
 *
 * This file is included only by save_summary.php. As a result the browser
 * receives the question text and the answer choices, but NEVER the correct-answer
 * key. Grading happens on the server, based on the stored attempt file.
 */

if (!function_exists('qe_starts')) {
    function qe_starts(string $h, string $n): bool
    {
        return $n === '' || strncmp($h, $n, strlen($n)) === 0;
    }
}
if (!function_exists('qe_ends')) {
    function qe_ends(string $h, string $n): bool
    {
        return $n === '' || (strlen($h) >= strlen($n) && substr_compare($h, $n, -strlen($n)) === 0);
    }
}
if (!function_exists('qe_contains')) {
    function qe_contains(string $h, string $n): bool
    {
        return $n === '' || strpos($h, $n) !== false;
    }
}
if (!function_exists('qe_bool')) {
    function qe_bool($v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        return in_array(strtolower(trim((string)$v)), ['1', 'true', 'yes', 'tak', 'on', 'y'], true);
    }
}
if (!function_exists('qe_shuffle')) {
    function qe_shuffle(array $items): array
    {
        if (count($items) < 2) {
            return array_values($items);
        }
        $items = array_values($items);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }
        return $items;
    }
}
if (!function_exists('qe_parse_availability_datetime')) {
    /**
     * Parses a quiz availability boundary (primarily DD-MM-YYYY HH:MM) in server local time.
     *
     * Returns ['empty' => bool, 'valid' => bool, 'ts' => ?int, 'formatted' => string, 'raw' => string].
     */
    function qe_parse_availability_datetime(string $raw): array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return [
                'empty' => true,
                'valid' => true,
                'ts' => null,
                'formatted' => '',
                'raw' => '',
            ];
        }

        $day = 0;
        $month = 0;
        $year = 0;
        $hour = 0;
        $minute = 0;
        $second = 0;
        $matched = false;

        if (preg_match('/^(\d{2})[-.](\d{2})[-.](\d{4})\s+(\d{2}):(\d{2})(?::(\d{2}))?$/', $clean, $m)) {
            $day = (int)$m[1];
            $month = (int)$m[2];
            $year = (int)$m[3];
            $hour = (int)$m[4];
            $minute = (int)$m[5];
            $second = isset($m[6]) ? (int)$m[6] : 0;
            $matched = true;
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})(?::(\d{2}))?$/', $clean, $m)) {
            $year = (int)$m[1];
            $month = (int)$m[2];
            $day = (int)$m[3];
            $hour = (int)$m[4];
            $minute = (int)$m[5];
            $second = isset($m[6]) ? (int)$m[6] : 0;
            $matched = true;
        }

        if (
            !$matched
            || $year < 1970 || $year > 2100
            || !checkdate($month, $day, $year)
            || $hour < 0 || $hour > 23
            || $minute < 0 || $minute > 59
            || $second < 0 || $second > 59
        ) {
            return [
                'empty' => false,
                'valid' => false,
                'ts' => null,
                'formatted' => '',
                'raw' => $clean,
            ];
        }

        $dtStr = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dtStr);
        if (!$dt) {
            return [
                'empty' => false,
                'valid' => false,
                'ts' => null,
                'formatted' => '',
                'raw' => $clean,
            ];
        }

        return [
            'empty' => false,
            'valid' => true,
            'ts' => $dt->getTimestamp(),
            'formatted' => $dt->format('d-m-Y H:i'),
            'raw' => $clean,
        ];
    }
}
if (!function_exists('qe_validate_availability_strings')) {
    /**
     * Validates a pair of availability date/time strings for saving a quiz config.
     *
     * Returns list of localized error messages (empty when valid).
     */
    function qe_validate_availability_strings(string $fromRaw, string $toRaw): array
    {
        $errors = [];
        $fromParsed = qe_parse_availability_datetime($fromRaw);
        $toParsed = qe_parse_availability_datetime($toRaw);
        $tr = static function (string $key, string $fallback): string {
            return function_exists('__t') ? __t($key, [], $fallback) : $fallback;
        };

        if (!$fromParsed['valid']) {
            $errors[] = $tr('api.conf_val_invalid_available_from', "Invalid 'available_from' value (expected DD-MM-YYYY HH:MM).");
        }
        if (!$toParsed['valid']) {
            $errors[] = $tr('api.conf_val_invalid_available_to', "Invalid 'available_to' value (expected DD-MM-YYYY HH:MM).");
        }
        if ($fromParsed['valid'] && $toParsed['valid'] && $fromParsed['ts'] !== null && $toParsed['ts'] !== null) {
            if ($fromParsed['ts'] >= $toParsed['ts']) {
                $errors[] = $tr('api.conf_val_available_range', "'available_from' must be earlier than 'available_to'.");
            }
        }
        return $errors;
    }
}
if (!function_exists('qe_check_availability')) {
    /**
     * Evaluates whether a quiz can currently be started according to available_from / available_to.
     */
    function qe_check_availability(array $cfg, ?int $now = null): array
    {
        $nowTs = $now ?? time();
        $fromRaw = (string)($cfg['availableFromRaw'] ?? $cfg['availableFrom'] ?? $cfg['available_from'] ?? '');
        $toRaw = (string)($cfg['availableToRaw'] ?? $cfg['availableTo'] ?? $cfg['available_to'] ?? '');
        $fromParsed = qe_parse_availability_datetime($fromRaw);
        $toParsed = qe_parse_availability_datetime($toRaw);

        $fromFormatted = $fromParsed['valid'] ? $fromParsed['formatted'] : '';
        $toFormatted = $toParsed['valid'] ? $toParsed['formatted'] : '';
        $fromTs = $fromParsed['valid'] ? $fromParsed['ts'] : null;
        $toTs = $toParsed['valid'] ? $toParsed['ts'] : null;

        $allowed = true;
        $status = 'open';
        $secondsUntilOpen = 0;
        $secondsUntilClose = 0;

        if (!$fromParsed['valid'] || !$toParsed['valid']) {
            $allowed = false;
            $status = 'invalid_format';
        } elseif ($fromTs !== null && $toTs !== null && $fromTs >= $toTs) {
            $allowed = false;
            $status = 'invalid_range';
        } elseif ($fromTs !== null && $nowTs < $fromTs) {
            $allowed = false;
            $status = 'not_started';
            $secondsUntilOpen = $fromTs - $nowTs;
        } elseif ($toTs !== null && $nowTs >= $toTs) {
            $allowed = false;
            $status = 'expired';
        } elseif ($toTs !== null) {
            $secondsUntilClose = max(0, $toTs - $nowTs);
        }

        return [
            'allowed' => $allowed,
            'status' => $status,
            'availableFrom' => $fromFormatted,
            'availableTo' => $toFormatted,
            'fromTs' => $fromTs,
            'toTs' => $toTs,
            'secondsUntilOpen' => $secondsUntilOpen,
            'secondsUntilClose' => $secondsUntilClose,
            'serverTimeTs' => $nowTs,
            'serverTimeFormatted' => date('d-m-Y H:i', $nowTs),
        ];
    }
}
if (!function_exists('qe_availability_error_message')) {
    function qe_availability_error_message(array $avail): string
    {
        if (!empty($avail['allowed'])) {
            return '';
        }
        $tr = static function (string $key, array $params, string $fallback): string {
            if (function_exists('__t')) {
                return __t($key, $params, $fallback);
            }
            foreach ($params as $k => $v) {
                $fallback = str_replace('{' . $k . '}', (string)$v, $fallback);
            }
            return $fallback;
        };
        $status = (string)($avail['status'] ?? '');
        $from = (string)($avail['availableFrom'] ?? '');
        $to = (string)($avail['availableTo'] ?? '');
        if ($status === 'not_started') {
            return $tr('api.quiz_not_available_yet', ['from' => $from, 'to' => $to], "This quiz is not available yet. Available from {$from}.");
        }
        if ($status === 'expired') {
            return $tr('api.quiz_availability_ended', ['from' => $from, 'to' => $to], "The availability window for this quiz has ended (available until {$to}).");
        }
        return $tr('api.quiz_availability_invalid', [], 'The quiz availability schedule is configured incorrectly. Contact the instructor.');
    }
}
if (!function_exists('qe_parse_config_text')) {
    function qe_parse_config_text(string $text): array
    {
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
            'maintenanceImage' => 'UnderConstruction.png',
            'quizLocked' => false,
            'availableFrom' => '',
            'availableTo' => '',
            'availableFromRaw' => '',
            'availableToRaw' => '',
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
                '5.0' => '90%',
            ],
        ];

        $section = 'main';
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $raw) {
            $line = trim($raw);
            if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                continue;
            }
            if ($line[0] === '[' && substr($line, -1) === ']') {
                $section = strtolower(trim(substr($line, 1, -1)));
                continue;
            }
            if (strpos($line, '=') === false) {
                continue;
            }
            $parts = explode('=', $line, 2);
            $k = trim($parts[0]);
            $v = trim($parts[1]);
            $v = trim((string)preg_replace('/\s+[#;].*$/', '', $v));
            if ((substr($v, 0, 1) === '"' && substr($v, -1) === '"') || (substr($v, 0, 1) === "'" && substr($v, -1) === "'")) {
                $v = substr($v, 1, -1);
            }
            $lk = strtolower($k);
            $vl = strtolower($v);

            if ($section === 'test' || $section === 'main') {
                if ($lk === 'title') {
                    $cfg['title'] = $v;
                } elseif ($lk === 'subject') {
                    $cfg['subject'] = $v;
                } elseif ($lk === 'version') {
                    // The service version is defined only in version.php.
                    $cfg['version'] = QUIZZ_APP_VERSION;
                } elseif ($lk === 'time_minutes' || $lk === 'time') {
                    $cfg['timeMinutes'] = max(0, (int)$v);
                } elseif ($lk === 'points_per_question' || $lk === 'points') {
                    $cfg['pointsPerQuestion'] = max(0.1, (float)$v);
                } elseif ($lk === 'shuffle_questions') {
                    $cfg['shuffleQuestions'] = qe_bool($v);
                } elseif ($lk === 'shuffle_answers') {
                    $cfg['shuffleAnswers'] = qe_bool($v);
                } elseif ($lk === 'show_answers_in_summary') {
                    $cfg['showAnswersInSummary'] = qe_bool($v);
                } elseif ($lk === 'question_version') {
                    $cfg['questionVersion'] = $vl;
                } elseif ($lk === 'block_repeat_ip') {
                    $cfg['blockRepeatIp'] = qe_bool($v);
                } elseif (in_array($lk, ['block_repeat_student_id', 'block_student_id', 'block_repeat_album'], true)) {
                    $cfg['blockRepeatStudentId'] = qe_bool($v);
                } elseif (in_array($lk, ['max_attempts_per_ip', 'attempts_per_ip', 'max_attempts', 'allowed_attempts_per_ip'], true)) {
                    $cfg['maxAttemptsPerIp'] = max(1, (int)$v);
                } elseif ($lk === 'show_rule_test_dataset') {
                    $cfg['showRuleTestDataset'] = qe_bool($v);
                } elseif ($lk === 'show_rule_question_randomization') {
                    $cfg['showRuleQuestionRandomization'] = qe_bool($v);
                } elseif ($lk === 'show_rule_shuffle_answers') {
                    $cfg['showRuleShuffleAnswers'] = qe_bool($v);
                } elseif ($lk === 'show_rule_ip_limit') {
                    $cfg['showRuleIpLimit'] = qe_bool($v);
                } elseif ($lk === 'show_rule_index_limit') {
                    $cfg['showRuleIndexLimit'] = qe_bool($v);
                } elseif ($lk === 'show_rule_grade_scale') {
                    $cfg['showRuleGradeScale'] = qe_bool($v);
                } elseif ($lk === 'show_rule_availability') {
                    $cfg['showRuleAvailability'] = qe_bool($v);
                } elseif (in_array($lk, ['maintenance_mode', 'maintenance', 'maintance_mode'], true)) {
                    $cfg['maintenanceMode'] = qe_bool($v);
                } elseif (in_array($lk, ['quiz_locked', 'test_locked', 'locked'], true)) {
                    $cfg['quizLocked'] = qe_bool($v);
                } elseif (in_array($lk, ['available_from', 'availability_from', 'date_from', 'start_date', 'valid_from'], true)) {
                    $cfg['availableFromRaw'] = $v;
                    $parsedDt = qe_parse_availability_datetime($v);
                    $cfg['availableFrom'] = ($parsedDt['valid'] && !$parsedDt['empty']) ? $parsedDt['formatted'] : '';
                } elseif (in_array($lk, ['available_to', 'available_until', 'availability_to', 'date_to', 'end_date', 'valid_to', 'valid_until'], true)) {
                    $cfg['availableToRaw'] = $v;
                    $parsedDt = qe_parse_availability_datetime($v);
                    $cfg['availableTo'] = ($parsedDt['valid'] && !$parsedDt['empty']) ? $parsedDt['formatted'] : '';
                } elseif (in_array($lk, ['maintenance_image', 'maintenance_img', 'maintance_image'], true)) {
                    $cfg['maintenanceImage'] = $v !== '' ? $v : 'UnderConstruction.png';
                } elseif ($lk === 'allow_student_select_config') {
                    $cfg['allowStudentSelectConfig'] = qe_bool($v);
                } elseif ($lk === 'show_description' || $lk === 'show_quiz_info') {
                    $cfg['showDescription'] = qe_bool($v);
                } elseif (in_array($lk, ['allow_change_language', 'allow_language_change', 'enable_language_change'], true)) {
                    $cfg['allowChangeLanguage'] = qe_bool($v);
                } elseif ($lk === 'password') {
                    $cfg['password'] = $v;
                } elseif ($lk === 'password_required') {
                    // Helper flag for the client; it is not the password.
                    $cfg['passwordRequired'] = qe_bool($v);
                } elseif ($lk === 'student_group' || $lk === 'group') {
                    $cfg['studentGroup'] = $v;
                } elseif ($lk === 'lock_student_group' || $lk === 'lock_group') {
                    $cfg['lockStudentGroup'] = qe_bool($v);
                } elseif (in_array($lk, ['uppercase_student_name', 'uppercase_name', 'student_name_uppercase'], true)) {
                    $cfg['uppercaseStudentName'] = qe_bool($v);
                } elseif ($lk === 'description') {
                    $cfg['description'] = str_replace('\n', "\n", $v);
                }
            } elseif ($section === 'files') {
                $c = (int)$v;
                if ($c > 0) {
                    $cfg['files'][$k] = $c;
                }
            } elseif ($section === 'open_files' || $section === 'files_open') {
                $c = (int)$v;
                if ($c > 0) {
                    $cfg['open_files'][$k] = $c;
                }
            } elseif ($section === 'modules') {
                $c = (int)$v;
                if ($c > 0) {
                    $cfg['modules'][$k] = $c;
                }
            } elseif ($section === 'grades') {
                if (preg_match('/^[0-9]+(\.[0-9]+)?$/', $k)) {
                    $cfg['grades'][$k] = $v;
                }
            }
        }

        if ($cfg['subject'] === '' && $cfg['title'] !== '') {
            $cfg['subject'] = $cfg['title'];
        }
        return $cfg;
    }
}
if (!function_exists('qe_parse_config_file')) {
    function qe_parse_config_file(string $path): array
    {
        $text = is_file($path) ? (string)@file_get_contents($path) : '';
        return qe_parse_config_text($text);
    }
}
if (!function_exists('qe_public_config')) {
    function qe_public_config(array $cfg): array
    {
        $out = $cfg;
        $out['passwordRequired'] = !empty($cfg['password']);
        unset($out['password']);
        return $out;
    }
}
if (!function_exists('qe_resolve_index')) {
    function qe_resolve_index($raw, array $options)
    {
        if (is_int($raw)) {
            return ($raw >= 0 && $raw < count($options)) ? $raw : null;
        }
        if (is_float($raw) && floor($raw) == $raw) {
            $i = (int)$raw;
            return ($i >= 0 && $i < count($options)) ? $i : null;
        }
        if (is_string($raw)) {
            $t = trim($raw);
            if ($t !== '' && preg_match('/^-?\d+$/', $t)) {
                $i = (int)$t;
                return ($i >= 0 && $i < count($options)) ? $i : null;
            }
            if (strlen($t) === 1 && preg_match('/^[A-Ha-h]$/', $t)) {
                $i = ord(strtoupper($t)) - 65;
                return ($i >= 0 && $i < count($options)) ? $i : null;
            }
            foreach ($options as $i => $opt) {
                if (strcasecmp(trim((string)$opt), $t) === 0) {
                    return (int)$i;
                }
            }
        }
        return null;
    }
}
if (!function_exists('qe_normalize_correct')) {
    function qe_normalize_correct($raw, array $options, bool $isMulti): array
    {
        if ($isMulti) {
            $list = is_array($raw) ? $raw : [$raw];
            $out = [];
            foreach ($list as $item) {
                $idx = qe_resolve_index($item, $options);
                if ($idx !== null) {
                    $out[] = $idx;
                }
            }
            if (empty($out)) {
                $out = [0];
            }
            sort($out);
            return array_values(array_unique($out));
        }
        $idx = qe_resolve_index($raw, $options);
        return [$idx === null ? 0 : $idx];
    }
}
if (!function_exists('qe_normalize_points')) {
    /**
     * Validates an optional per-answer points array (one numeric value per option).
     * Returns [] when the array is missing or malformed so the engine can fall
     * back to its built-in positive/negative weighting.
     */
    function qe_normalize_points($raw, array $options): array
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
if (!function_exists('qe_from_filename')) {
    function qe_from_filename(string $fileName): array
    {
        $module = 'LAB';
        $level = '3.0';
        if (preg_match('/^([A-Za-z0-9]+)_(\d+)_(\d{2})_pytania(?:_(.+))?\.(json|txt)$/i', $fileName, $m)) {
            $module = $m[1];
            $level = number_format(((int)$m[3]) / 10, 1, '.', '');
        }
        return [$module, $level];
    }
}
if (!function_exists('qe_parse_json_file')) {
    function qe_parse_json_file(string $fileName, $data): array
    {
        list($fallbackModule, $fallbackLevel) = qe_from_filename($fileName);

        $short = '';
        $full = '';
        $ver = '';
        $level = $fallbackLevel;
        $rawQuestions = [];

        if (is_array($data) && isset($data[0])) {
            $rawQuestions = $data;
        } elseif (is_array($data)) {
            $short = (string)($data['short_name'] ?? $data['shortName'] ?? $data['nazwa_skrocona'] ?? '');
            $full = (string)($data['full_name'] ?? $data['fullName'] ?? $data['nazwa_pelna'] ?? '');
            $ver = (string)($data['version'] ?? $data['wersja'] ?? '');
            $rawLevel = $data['level'] ?? $data['poziom'] ?? null;
            if ($rawLevel !== null && trim((string)$rawLevel) !== '' && is_numeric(str_replace(',', '.', (string)$rawLevel))) {
                $level = number_format((float)str_replace(',', '.', (string)$rawLevel), 1, '.', '');
            }
            if (isset($data['questions']) && is_array($data['questions'])) {
                $rawQuestions = $data['questions'];
            } elseif (isset($data['pytania']) && is_array($data['pytania'])) {
                $rawQuestions = $data['pytania'];
            }
        }

        if (empty($rawQuestions)) {
            return [];
        }

        $module = $short !== '' ? $short : $fallbackModule;
        $out = [];
        $counter = 0;
        foreach ($rawQuestions as $item) {
            if (!is_array($item)) {
                continue;
            }
            $counter++;
            $qText = (string)($item['question'] ?? $item['pytanie'] ?? '');
            $typeRaw = strtolower((string)($item['type'] ?? $item['typ'] ?? ''));
            $hasOptions = (isset($item['answers']) && is_array($item['answers']))
                || (isset($item['odpowiedzi']) && is_array($item['odpowiedzi']))
                || (isset($item['options']) && is_array($item['options']));
            $isOpen = ($typeRaw === 'open')
                || ((isset($item['answer']) || isset($item['odpowiedz']))
                    && !$hasOptions
                    && !isset($item['correct_answer']) && !isset($item['correct_answers']));

            $taskNum = (int)($item['task_number'] ?? $item['taskNumber'] ?? $item['numer_zadania'] ?? $counter);

            if ($isOpen) {
                $model = (string)($item['answer'] ?? $item['odpowiedz'] ?? $item['modelAnswer'] ?? '');
                $out[] = [
                    'file' => $fileName,
                    'id' => $module . '-' . $level . '-' . $counter,
                    'module' => $module,
                    'level' => $level,
                    'taskNum' => $taskNum,
                    'type' => 'open',
                    'question' => $qText,
                    'options' => [],
                    'correctIndices' => [],
                    'points' => [],
                    'modelAnswer' => $model,
                ];
                continue;
            }

            $options = [];
            if (isset($item['answers']) && is_array($item['answers'])) {
                $options = array_values($item['answers']);
            } elseif (isset($item['odpowiedzi']) && is_array($item['odpowiedzi'])) {
                $options = array_values($item['odpowiedzi']);
            } elseif (isset($item['options']) && is_array($item['options'])) {
                $options = array_values($item['options']);
            }

            $isMulti = ($typeRaw === 'multi')
                || (isset($item['correct_answers']) && is_array($item['correct_answers']))
                || (isset($item['correctAnswers']) && is_array($item['correctAnswers']))
                || (isset($item['poprawne_odpowiedzi']) && is_array($item['poprawne_odpowiedzi']))
                || (isset($item['correct_answer']) && is_array($item['correct_answer']) && count($item['correct_answer']) > 1)
                || (isset($item['poprawna_odpowiedz']) && is_array($item['poprawna_odpowiedz']) && count($item['poprawna_odpowiedz']) > 1);

            if ($isMulti) {
                if (isset($item['correct_answers']) && is_array($item['correct_answers'])) {
                    $rawCorrect = $item['correct_answers'];
                } elseif (isset($item['correctAnswers']) && is_array($item['correctAnswers'])) {
                    $rawCorrect = $item['correctAnswers'];
                } elseif (isset($item['poprawne_odpowiedzi']) && is_array($item['poprawne_odpowiedzi'])) {
                    $rawCorrect = $item['poprawne_odpowiedzi'];
                } elseif (isset($item['correct_answer']) && is_array($item['correct_answer'])) {
                    $rawCorrect = $item['correct_answer'];
                } elseif (isset($item['poprawna_odpowiedz']) && is_array($item['poprawna_odpowiedz'])) {
                    $rawCorrect = $item['poprawna_odpowiedz'];
                } else {
                    $rawCorrect = [0];
                }
            } else {
                if (array_key_exists('correct_answer', $item)) {
                    $rawCorrect = $item['correct_answer'];
                } elseif (array_key_exists('correctAnswer', $item)) {
                    $rawCorrect = $item['correctAnswer'];
                } elseif (array_key_exists('poprawna_odpowiedz', $item)) {
                    $rawCorrect = $item['poprawna_odpowiedz'];
                } else {
                    $rawCorrect = 0;
                }
            }

            $correctIndices = qe_normalize_correct($rawCorrect, $options, $isMulti);
            $points = qe_normalize_points($item['points'] ?? null, $options);

            $out[] = [
                'file' => $fileName,
                'id' => $module . '-' . $level . '-' . $counter,
                'module' => $module,
                'level' => $level,
                'taskNum' => $taskNum,
                'type' => $isMulti ? 'multi' : 'single',
                'question' => $qText,
                'options' => $options,
                'correctIndices' => $correctIndices,
                'points' => $points,
                'modelAnswer' => '',
            ];
        }
        return $out;
    }
}
if (!function_exists('qe_parse_txt_file')) {
    function qe_parse_txt_file(string $fileName, string $data): array
    {
        list($moduleName, $level) = qe_from_filename($fileName);

        $short = '';
        $full = '';
        $ver = '';
        foreach ((preg_split('/\r?\n/', $data) ?: []) as $line) {
            $tr = trim($line);
            if ($tr === '') {
                continue;
            }
            if (!qe_starts($tr, '#')) {
                break;
            }
            $b = trim((string)preg_replace('/^#+\s*/', '', $tr));
            if (preg_match('/^(?:nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $short = trim($m[1]);
            } elseif (preg_match('/^(?:nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $full = trim($m[1]);
            } elseif (preg_match('/^(?:wersja|version)\s*[:=]\s*(.+)$/i', $b, $m)) {
                $ver = trim($m[1]);
            }
        }

        $module = $short !== '' ? $short : $moduleName;
        $rawBlocks = preg_split('/\n\s*\n/', trim($data)) ?: [];
        $out = [];
        $blockNum = 0;
        foreach ($rawBlocks as $block) {
            $lines = [];
            foreach (preg_split('/\r?\n/', $block) ?: [] as $line) {
                $t = trim($line);
                if ($t === '' || qe_starts($t, '#')) {
                    continue;
                }
                $lines[] = $t;
            }
            if (count($lines) < 2) {
                continue;
            }
            $blockNum++;
            $taskNum = $blockNum;
            $qNum = $blockNum;
            $qText = '';
            $lineIdx = 0;

            if (qe_starts($lines[$lineIdx], '[')) {
                if (preg_match('/^\[(?:zadanie\s*)?(\d+)\]$/i', $lines[$lineIdx], $m)) {
                    $taskNum = (int)$m[1];
                }
                $lineIdx++;
            }

            if ($lineIdx < count($lines)) {
                $line = $lines[$lineIdx];
                if (preg_match('/^\((\d+)\)\s*(.*)$/', $line, $m) || preg_match('/^(\d+)[\.\)]\s*(.*)$/', $line, $m)) {
                    $qNum = (int)$m[1];
                    $qText = trim($m[2]);
                    if ($qText === '') {
                        $qText = 'Pytanie ' . $qNum;
                    }
                } else {
                    $qText = $line;
                }
                $lineIdx++;
            }

            $options = [];
            $correctIndices = [];
            for (; $lineIdx < count($lines); $lineIdx++) {
                $ans = $lines[$lineIdx];
                $isCorrect = false;
                if (preg_match('/^[\*\+]\s*/', $ans) || preg_match('/^\[(?:x|\+)\]\s*/i', $ans) || preg_match('/^\(\*\)\s*/', $ans)) {
                    $isCorrect = true;
                    $ans = (string)preg_replace('/^[\*\+]\s*/', '', $ans);
                    $ans = (string)preg_replace('/^\[(?:x|\+)\]\s*/i', '', $ans);
                    $ans = (string)preg_replace('/^\(\*\)\s*/', '', $ans);
                }
                $ans = trim((string)preg_replace('/^[A-Ha-h][\.\)]\s*/', '', $ans));
                if ($ans !== '') {
                    $options[] = $ans;
                    if ($isCorrect) {
                        $correctIndices[] = count($options) - 1;
                    }
                }
            }

            if (empty($options)) {
                continue;
            }

            $isMulti = count($correctIndices) > 1;
            if (empty($correctIndices)) {
                $correctIndices = [0];
            }

            $out[] = [
                'file' => $fileName,
                'id' => $module . '-' . $level . '-' . $taskNum . '-' . $qNum,
                'module' => $module,
                'level' => $level,
                'taskNum' => $taskNum,
                'type' => $isMulti ? 'multi' : 'single',
                'question' => $qText,
                'options' => $options,
                'correctIndices' => array_values(array_unique($correctIndices)),
                'points' => [],
                'modelAnswer' => '',
            ];
        }
        return $out;
    }
}
if (!function_exists('qe_load_question_file')) {
    function qe_load_question_file(string $baseDir, string $fileName): array
    {
        $fileName = basename($fileName);
        if ($fileName === '' || !preg_match('/^[A-Za-z0-9_.-]+\.(json|txt)$/i', $fileName)) {
            return [];
        }
        $path = $baseDir . '/questions/' . $fileName;
        if (!is_file($path)) {
            // Backward compatibility: the file may live in the root directory.
            $path = $baseDir . '/' . $fileName;
        }
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return [];
        }
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($ext === 'json') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return [];
            }
            return qe_parse_json_file($fileName, $decoded);
        }
        return qe_parse_txt_file($fileName, $raw);
    }
}
if (!function_exists('qe_prepare_attempt')) {
    /**
     * Builds the attempt question list (with correct answers) and the public
     * list (without the answer key) that is sent to the browser.
     */
    function qe_prepare_attempt(array $cfg, string $baseDir): array
    {
        $targets = [];
        if (!empty($cfg['files'])) {
            $targets = $cfg['files'];
        } elseif (empty($cfg['open_files'])) {
            foreach ($cfg['modules'] as $mod => $count) {
                $perLevel = max(1, intdiv((int)$count, 3));
                $num = (strtoupper((string)$mod) === 'POLITYKA') ? '120' : '90';
                $targets[$mod . '_' . $num . '_30_pytania_proste.json'] = $perLevel;
                $targets[$mod . '_' . $num . '_40_pytania_proste.json'] = $perLevel;
                $targets[$mod . '_' . $num . '_50_pytania_proste.json'] = (int)$count - 2 * $perLevel;
            }
        }

        $picked = [];
        foreach ($targets as $fileName => $needed) {
            $needed = (int)$needed;
            if ($needed <= 0) {
                continue;
            }
            $questions = qe_load_question_file($baseDir, (string)$fileName);
            if (empty($questions)) {
                continue;
            }
            $shuffled = qe_shuffle($questions);
            $picked = array_merge($picked, array_slice($shuffled, 0, $needed));
        }

        if (!empty($cfg['open_files'])) {
            foreach ($cfg['open_files'] as $fileName => $needed) {
                $needed = (int)$needed;
                if ($needed <= 0) {
                    continue;
                }
                $questions = qe_load_question_file($baseDir, (string)$fileName);
                if (empty($questions)) {
                    continue;
                }
                $shuffled = qe_shuffle($questions);
                $picked = array_merge($picked, array_slice($shuffled, 0, $needed));
            }
        }

        if (empty($picked)) {
            throw new RuntimeException('No questions are available for the selected configuration.');
        }

        if (!empty($cfg['shuffleQuestions'])) {
            $picked = qe_shuffle($picked);
        }

        $full = [];
        $public = [];
        foreach ($picked as $index => $q) {
            $isOpen = (($q['type'] ?? '') === 'open');
            $options = $isOpen ? [] : array_values(array_map('strval', $q['options'] ?? []));
            $correctOriginal = $isOpen ? [] : array_values(array_map('intval', $q['correctIndices'] ?? []));
            $pointsOriginal = $isOpen ? [] : (is_array($q['points'] ?? null) ? array_values(array_map('floatval', $q['points'])) : []);

            $displayOptions = $options;
            $correctDisplay = $correctOriginal;
            $displayPoints = $pointsOriginal;

            if (!$isOpen && !empty($cfg['shuffleAnswers']) && count($options) > 1) {
                $order = range(0, count($options) - 1);
                $order = qe_shuffle($order);
                $displayOptions = [];
                $correctDisplay = [];
                $displayPoints = [];
                foreach ($order as $dispIdx => $origIdx) {
                    $displayOptions[] = $options[$origIdx];
                    if (in_array($origIdx, $correctOriginal, true)) {
                        $correctDisplay[] = $dispIdx;
                    }
                    if (!empty($pointsOriginal)) {
                        $displayPoints[] = $pointsOriginal[$origIdx] ?? 0.0;
                    }
                }
                sort($correctDisplay);
            }

            $correctDisplayIndex = $isOpen ? -1 : ($correctDisplay[0] ?? 0);

            $full[] = [
                'id' => (string)($q['id'] ?? ('Q' . ($index + 1))),
                'file' => (string)($q['file'] ?? ''),
                'module' => (string)($q['module'] ?? 'LAB'),
                'level' => (string)($q['level'] ?? '3.0'),
                'taskNum' => (int)($q['taskNum'] ?? ($index + 1)),
                'type' => $isOpen ? 'open' : ((($q['type'] ?? '') === 'multi') ? 'multi' : 'single'),
                'question' => (string)($q['question'] ?? ''),
                'options' => $displayOptions,
                'correctIndices' => $correctDisplay,
                'correctDisplayIndex' => $correctDisplayIndex,
                'points' => $displayPoints,
                'modelAnswer' => (string)($q['modelAnswer'] ?? ''),
            ];

            $public[] = [
                'index' => $index,
                'id' => $full[count($full) - 1]['id'],
                'module' => $full[count($full) - 1]['module'],
                'level' => $full[count($full) - 1]['level'],
                'taskNum' => $full[count($full) - 1]['taskNum'],
                'type' => $full[count($full) - 1]['type'],
                'question' => $full[count($full) - 1]['question'],
                'options' => $displayOptions,
                'displayOptions' => $displayOptions,
            ];
        }

        return [
            'questions' => $full,
            'publicQuestions' => $public,
            'settings' => [
                'title' => (string)$cfg['title'],
                'subject' => (string)$cfg['subject'],
                'version' => (string)$cfg['version'],
                'pointsPerQuestion' => (float)$cfg['pointsPerQuestion'],
                'timeMinutes' => (int)$cfg['timeMinutes'],
                'showAnswersInSummary' => (bool)$cfg['showAnswersInSummary'],
                'questionVersion' => (string)$cfg['questionVersion'],
                'grades' => $cfg['grades'],
            ],
        ];
    }
}
if (!function_exists('qe_determine_grade')) {
    function qe_determine_grade(float $points, float $maxPoints, array $grades): array
    {
        $list = [];
        foreach ($grades as $grade => $raw) {
            $raw = trim((string)$raw);
            if ($raw !== '' && qe_ends($raw, '%')) {
                $threshold = ($maxPoints * (float)substr($raw, 0, -1)) / 100;
            } else {
                $threshold = (float)$raw;
            }
            $list[] = ['grade' => (string)$grade, 'threshold' => $threshold];
        }
        usort($list, function (array $a, array $b): int {
            if ($a['threshold'] == $b['threshold']) {
                return 0;
            }
            return ($a['threshold'] < $b['threshold']) ? 1 : -1;
        });
        foreach ($list as $item) {
            if ($points >= $item['threshold'] - 0.001) {
                $g = (float)$item['grade'];
                return ['grade' => $item['grade'], 'passed' => $g >= 3.0];
            }
        }
        return ['grade' => '2.0', 'passed' => false];
    }
}
if (!function_exists('qe_score_multi_selection')) {
    /**
     * Scores a multi-choice selection.
     *
     * When the question carries an explicit per-answer points array (each option
     * has a numeric weight that sums to zero across all options - positive for
     * correct answers, negative for wrong ones), that array drives the score,
     * normalised so that selecting every correct answer yields one full question
     * point and selecting every option yields exactly zero.
     *
     * Otherwise the built-in weighting is used: +pointsPerQuestion/correct for
     * each correct pick and -pointsPerQuestion/wrong for each wrong pick, so the
     * total over all options is also exactly zero.
     */
    function qe_score_multi_selection(array $selected, array $correct, array $points, float $pointsPerQuestion, int $optionCount = 0): float
    {
        $positiveTotal = 0.0;
        foreach ($points as $value) {
            if ($value > 0) {
                $positiveTotal += (float)$value;
            }
        }

        // Trust an explicit points array only when it is fully self-consistent:
        //  - its length matches the number of options,
        //  - positive weights are exactly the correct options and negative
        //    weights are exactly the wrong options (signs match correctness),
        //  - every correct option has a positive weight,
        //  - all weights sum to zero (so selecting every option scores 0).
        // Otherwise fall back to the balanced +/- weighting below. This keeps a
        // malformed or tampered points array from skewing the awarded score.
        $validPoints = false;
        if (!empty($points) && $positiveTotal > 0.0) {
            $expectedCount = $optionCount > 0 ? $optionCount : count($points);
            if (count($points) === $expectedCount) {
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
        $wCount = max(1, $optionCount - count($correct));
        $pts = 0.0;
        foreach ($selected as $idx) {
            if (in_array($idx, $correct, true)) {
                $pts += ($pointsPerQuestion / $cCount);
            } else {
                $pts -= ($pointsPerQuestion / $wCount);
            }
        }
        return max(0.0, round($pts, 2));
    }
}
if (!function_exists('qe_grade_attempt')) {
    /**
     * Grades the student's answers based on the stored attempt.
     * Returns both the data to persist and the data to present (without the
     * answer key when it is hidden).
     */
    function qe_grade_attempt(array $attempt, array $payload): array
    {
        $settings = is_array($attempt['settings'] ?? null) ? $attempt['settings'] : [];
        $questions = is_array($attempt['questions'] ?? null) ? $attempt['questions'] : [];
        $answers = is_array($payload['answers'] ?? null) ? $payload['answers'] : [];

        $pointsPerQuestion = (float)($settings['pointsPerQuestion'] ?? 1.0);
        $showAnswers = !empty($settings['showAnswersInSummary']);
        $grades = is_array($settings['grades'] ?? null) ? $settings['grades'] : [];

        $totalQ = count($questions);
        $correctCount = 0;
        $wrongCount = 0;
        $unansweredCount = 0;
        $totalPoints = 0.0;

        $moduleStats = [];
        $details = [];

        foreach ($questions as $idx => $q) {
            $type = (string)($q['type'] ?? 'single');
            $options = is_array($q['options'] ?? null) ? array_values(array_map('strval', $q['options'])) : [];
            $module = (string)($q['module'] ?? 'LAB');

            $ans = null;
            if (array_key_exists($idx, $answers)) {
                $ans = $answers[$idx];
            } elseif (array_key_exists((string)$idx, $answers)) {
                $ans = $answers[(string)$idx];
            }

            $hasAnswer = false;
            $qPoints = 0.0;
            $status = 'unanswered';
            $selectedText = null;
            $correctText = '';
            $selectedIndex = -1;
            $correctIndex = null;
            $studentAnswerText = '';
            $modelAnswer = '';

            if ($type === 'open') {
                $modelAnswer = (string)($q['modelAnswer'] ?? '');
                $text = is_string($ans) ? trim($ans) : '';
                $hasAnswer = ($text !== '');
                $studentAnswerText = $hasAnswer ? $text : '';
                $status = $hasAnswer ? 'open' : 'unanswered';
                $qPoints = 0.0;
                if (!$hasAnswer) {
                    $unansweredCount++;
                }
                $correctText = '';
                $selectedText = $hasAnswer ? $text : null;
            } elseif ($type === 'multi') {
                $selectedArr = [];
                if (is_array($ans)) {
                    foreach ($ans as $a) {
                        if (is_numeric($a)) {
                            $ai = (int)$a;
                            if ($ai >= 0 && $ai < count($options)) {
                                $selectedArr[] = $ai;
                            }
                        }
                    }
                }
                $selectedArr = array_values(array_unique($selectedArr));
                sort($selectedArr);
                $hasAnswer = !empty($selectedArr);

                $correctArr = array_values(array_map('intval', $q['correctIndices'] ?? []));
                $pointsArr = is_array($q['points'] ?? null) ? array_values(array_map('floatval', $q['points'])) : [];

                $correctText = implode('; ', array_map(function ($i) use ($options) {
                    return chr(65 + (int)$i) . ') ' . ($options[$i] ?? '');
                }, $correctArr));
                $selectedText = $hasAnswer ? implode('; ', array_map(function ($i) use ($options) {
                    return chr(65 + (int)$i) . ') ' . ($options[$i] ?? '');
                }, $selectedArr)) : null;

                $selectedIndex = $hasAnswer ? $selectedArr : -1;
                $correctIndex = $correctArr;

                if (!$hasAnswer) {
                    $unansweredCount++;
                    $status = 'unanswered';
                    $qPoints = 0.0;
                } else {
                    $qPoints = qe_score_multi_selection($selectedArr, $correctArr, $pointsArr, $pointsPerQuestion, count($options));
                    if ($qPoints > $pointsPerQuestion) {
                        $qPoints = $pointsPerQuestion;
                    }
                    if (abs($qPoints - $pointsPerQuestion) < 0.01) {
                        $qPoints = $pointsPerQuestion;
                        $correctCount++;
                        $status = 'correct';
                    } elseif ($qPoints > 0) {
                        $status = 'partial';
                    } else {
                        $wrongCount++;
                        $status = 'wrong';
                    }
                }
            } else {
                $sel = null;
                if (is_int($ans) || is_float($ans)) {
                    $sel = (int)$ans;
                } elseif (is_string($ans) && preg_match('/^-?\d+$/', trim($ans))) {
                    $sel = (int)trim($ans);
                }
                if ($sel !== null && ($sel < 0 || $sel >= count($options))) {
                    $sel = null;
                }
                $hasAnswer = ($sel !== null);
                $correctIdx = (int)($q['correctDisplayIndex'] ?? ($q['correctIndices'][0] ?? 0));
                $correctIndex = $correctIdx;

                $correctText = ($correctIdx >= 0 && isset($options[$correctIdx])) ? $options[$correctIdx] : '';
                $selectedText = $hasAnswer ? ($options[$sel] ?? null) : null;
                $selectedIndex = $hasAnswer ? $sel : -1;

                if (!$hasAnswer) {
                    $unansweredCount++;
                    $status = 'unanswered';
                    $qPoints = 0.0;
                } elseif ($sel === $correctIdx) {
                    $correctCount++;
                    $status = 'correct';
                    $qPoints = $pointsPerQuestion;
                } else {
                    $wrongCount++;
                    $status = 'wrong';
                    $qPoints = 0.0;
                }
            }

            $totalPoints += $qPoints;

            if (!isset($moduleStats[$module])) {
                $moduleStats[$module] = [
                    'total' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                    'unanswered' => 0,
                    'points' => 0.0,
                    'maxPoints' => 0.0,
                ];
            }
            $moduleStats[$module]['total']++;
            $moduleStats[$module]['maxPoints'] += $pointsPerQuestion;
            $moduleStats[$module]['points'] += $qPoints;
            if ($status === 'correct') {
                $moduleStats[$module]['correct']++;
            } elseif ($status === 'unanswered') {
                $moduleStats[$module]['unanswered']++;
            } elseif ($status === 'open') {
                // open question is awaiting manual review
            } else {
                $moduleStats[$module]['wrong']++;
            }

            $details[] = [
                'number' => $idx + 1,
                'id' => (string)($q['id'] ?? ($idx + 1)),
                'module' => $module,
                'level' => (string)($q['level'] ?? ''),
                'type' => $type,
                'question' => (string)($q['question'] ?? ''),
                'options' => $options,
                'selectedIndex' => $selectedIndex,
                'selectedAnswer' => $selectedText,
                'studentAnswerText' => $studentAnswerText,
                'correctIndex' => $correctIndex,
                'correctAnswer' => $correctText,
                'modelAnswer' => $modelAnswer,
                'status' => $status,
                'points' => round($qPoints, 2),
                'maxPoints' => round($pointsPerQuestion, 2),
            ];
        }

        $maxPoints = $totalQ * $pointsPerQuestion;
        $percentage = $maxPoints > 0 ? ($totalPoints / $maxPoints) * 100 : 0.0;
        $gradeInfo = qe_determine_grade($totalPoints, $maxPoints, $grades);

        $startedAtTs = (int)($attempt['createdAt'] ?? time());
        $finishedAtTs = time();
        $durationSeconds = max(0, $finishedAtTs - $startedAtTs);
        if (!empty($settings['timeMinutes']) && (int)$settings['timeMinutes'] > 0) {
            $limit = (int)$settings['timeMinutes'] * 60;
            if ($durationSeconds > $limit + 300) {
                $durationSeconds = $limit + 300;
            }
        }

        $data = [
            'student' => is_array($attempt['student'] ?? null) ? $attempt['student'] : [],
            'test' => [
                'startedAt' => date('Y-m-d H:i:s', $startedAtTs),
                'finishedAt' => date('Y-m-d H:i:s', $finishedAtTs),
                'durationSeconds' => $durationSeconds,
                'autoSubmitted' => !empty($payload['autoSubmitted']),
                'totalQuestions' => $totalQ,
                'correct' => $correctCount,
                'wrong' => $wrongCount,
                'unanswered' => $unansweredCount,
                'points' => round($totalPoints, 1),
                'maxPoints' => round($maxPoints, 1),
                'percentage' => round($percentage, 1),
                'grade' => $gradeInfo['grade'],
                'passed' => $gradeInfo['passed'],
                'questionVersion' => (string)($settings['questionVersion'] ?? 'json'),
            ],
            'modules' => $moduleStats,
            'questions' => $details,
            'sessionId' => (string)($payload['sessionId'] ?? ''),
        ];

        $gradingQuestions = [];
        foreach ($details as $d) {
            if (!$showAnswers) {
                $d['correctIndex'] = null;
                $d['correctAnswer'] = '';
                $d['modelAnswer'] = '';
            }
            $gradingQuestions[] = $d;
        }

        $grading = [
            'totalQuestions' => $totalQ,
            'correct' => $correctCount,
            'wrong' => $wrongCount,
            'unanswered' => $unansweredCount,
            'points' => round($totalPoints, 1),
            'maxPoints' => round($maxPoints, 1),
            'percentage' => round($percentage, 1),
            'grade' => $gradeInfo['grade'],
            'passed' => $gradeInfo['passed'],
            'durationSeconds' => $durationSeconds,
            'showAnswersInSummary' => $showAnswers,
            'modules' => $moduleStats,
            'questions' => $gradingQuestions,
        ];

        return [
            'data' => $data,
            'grading' => $grading,
        ];
    }
}
if (!function_exists('qe_text_summary')) {
    function qe_text_summary(array $data, array $settings): string
    {
        $sep = str_repeat('=', 78);
        $sub = $data['student'] ?? [];
        $test = $data['test'] ?? [];
        $subject = (string)($settings['subject'] ?? ($settings['title'] ?? 'Kryptologia'));
        $lines = [];
        $lines[] = $sep;
        $lines[] = 'QUIZ ' . mb_strtoupper($subject, 'UTF-8') . ' - PODSUMOWANIE TESTU';
        $lines[] = 'Przedmiot        : ' . $subject;
        $lines[] = $sep;
        $lines[] = 'Data rozpoczęcia : ' . (string)($test['startedAt'] ?? '-');
        $lines[] = 'Data zakończenia : ' . (string)($test['finishedAt'] ?? '-');
        $lines[] = 'Student          : ' . (string)($sub['fullName'] ?? '-');
        $lines[] = 'Numer albumu     : ' . (string)($sub['studentId'] ?? '-');
        $lines[] = 'Grupa            : ' . (string)($sub['group'] ?? '-');
        $lines[] = 'Czas trwania     : ' . (int)($test['durationSeconds'] ?? 0) . ' sekund';
        $lines[] = 'Liczba pytań     : ' . (int)($test['totalQuestions'] ?? 0);
        $lines[] = 'Poprawne         : ' . (int)($test['correct'] ?? 0);
        $lines[] = 'Błędne           : ' . (int)($test['wrong'] ?? 0);
        $lines[] = 'Brak odpowiedzi  : ' . (int)($test['unanswered'] ?? 0);
        $lines[] = 'Punkty           : ' . (float)($test['points'] ?? 0) . ' / ' . (float)($test['maxPoints'] ?? 0);
        $lines[] = 'Wynik procentowy : ' . (float)($test['percentage'] ?? 0) . ' %';
        $lines[] = 'Ocena            : ' . (string)($test['grade'] ?? '2.0');
        $lines[] = $sep;
        return implode("\n", $lines) . "\n";
    }
}
if (!function_exists('qe_cleanup_attempts')) {
    function qe_cleanup_attempts(string $dir, int $maxAgeSeconds = 172800, int $maxFiles = 2000): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $now = time();
        $keep = [];
        foreach (glob($dir . '/attempt_*.json') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && ($now - $mtime) > $maxAgeSeconds) {
                @unlink($file);
                continue;
            }
            $keep[$file] = $mtime ?: 0;
        }
        if (count($keep) > $maxFiles) {
            asort($keep); // najstarsze pierwsze
            $toRemove = count($keep) - $maxFiles;
            $i = 0;
            foreach ($keep as $file => $mtime) {
                if ($i++ >= $toRemove) {
                    break;
                }
                @unlink($file);
            }
        }
    }
}
