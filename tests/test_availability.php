<?php
declare(strict_types=1);

/**
 * CLI unit & integration test suite verifying quiz availability window
 * (available_from / available_to in DD-MM-YYYY HH:MM format), configurator save
 * validation, check_ip / list_configs responses, quiz_start gating, and the
 * guarantee that attempts started before available_to continue for their full
 * time_minutes duration and submit cleanly even after available_to passes.
 *
 * Usage: php tests/test_availability.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CLI access only.\n";
    exit(1);
}

$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/version.php';
require_once $repoRoot . '/panel/quiz_engine.php';

$assertions = 0;
$failures = 0;

function assertTrue(bool $cond, string $message): void
{
    global $assertions, $failures;
    $assertions++;
    if (!$cond) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    } else {
        echo "[PASS] {$message}\n";
    }
}

function assertEquals($expected, $actual, string $message): void
{
    global $assertions, $failures;
    $assertions++;
    if ($expected !== $actual) {
        $failures++;
        fwrite(
            STDERR,
            "[FAIL] {$message} (expected " . var_export($expected, true)
            . ", got " . var_export($actual, true) . ")\n"
        );
    } else {
        echo "[PASS] {$message}\n";
    }
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            @chmod($path, 0755);
            removeDirRecursive($path);
        } else {
            @chmod($path, 0644);
            @unlink($path);
        }
    }
    @chmod($dir, 0755);
    @rmdir($dir);
}

function invokeEndpoint(
    string $tmpRoot,
    string $sessDir,
    string $sessionId,
    string $relativeScript,
    string $method,
    array $query,
    ?array $payload = null,
    bool $withAdminCookie = true
): array {
    $bodyFile = $tmpRoot . '/_req_body.json';
    if ($payload !== null) {
        file_put_contents($bodyFile, json_encode($payload, JSON_UNESCAPED_UNICODE));
    } else {
        @unlink($bodyFile);
    }

    $runnerCode = <<<'PHP'
<?php
$sessDir = getenv('QUIZZ_TEST_SESS_DIR');
$sid = getenv('QUIZZ_TEST_SID');
$withCookie = getenv('QUIZZ_TEST_WITH_COOKIE') === '1';
$scriptPath = getenv('QUIZZ_TEST_SCRIPT');
$scriptName = getenv('QUIZZ_TEST_SCRIPT_NAME');
$method = getenv('QUIZZ_TEST_METHOD');
$queryJson = getenv('QUIZZ_TEST_QUERY');

ini_set('session.save_path', $sessDir);
$_GET = json_decode($queryJson, true) ?: [];
$_POST = [];
if ($withCookie && $sid !== '') {
    $_COOKIE['QUIZZADMSESS'] = $sid;
}
$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['HTTP_ORIGIN'] = 'http://127.0.0.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SCRIPT_NAME'] = $scriptName;
$_SERVER['CONTENT_TYPE'] = 'application/json';

register_shutdown_function(static function (): void {
    $code = http_response_code();
    if (!is_int($code) || $code === 0) {
        $code = 200;
    }
    echo "\n__HTTP_STATUS__:" . $code;
});

require $scriptPath;
PHP;

    $runnerFile = $tmpRoot . '/_runner.php';
    file_put_contents($runnerFile, $runnerCode);

    $env = [
        'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
        'QUIZZ_TEST_SESS_DIR' => $sessDir,
        'QUIZZ_TEST_SID' => $sessionId,
        'QUIZZ_TEST_WITH_COOKIE' => $withAdminCookie ? '1' : '0',
        'QUIZZ_TEST_SCRIPT' => $tmpRoot . '/' . $relativeScript,
        'QUIZZ_TEST_SCRIPT_NAME' => '/' . ltrim($relativeScript, '/'),
        'QUIZZ_TEST_METHOD' => $method,
        'QUIZZ_TEST_QUERY' => json_encode($query, JSON_UNESCAPED_UNICODE),
        'QUIZZ_TEST_INPUT_FILE' => $bodyFile,
    ];

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open('php ' . escapeshellarg($runnerFile), $descriptors, $pipes, $tmpRoot, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException("Failed to execute PHP subprocess for {$relativeScript}");
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);

    $status = 0;
    if (preg_match('/\n__HTTP_STATUS__:(\d+)\s*$/', (string)$stdout, $m)) {
        $status = (int)$m[1];
        $stdout = substr((string)$stdout, 0, -strlen($m[0]));
    }

    $json = json_decode(trim((string)$stdout), true);
    return [
        'status' => $status,
        'body' => (string)$stdout,
        'stderr' => (string)$stderr,
        'json' => is_array($json) ? $json : null,
    ];
}

// =============================================================================
// Part 1: Unit tests for date/time parsing & availability window evaluation
// =============================================================================
$empty = qe_parse_availability_datetime('');
assertTrue($empty['empty'] && $empty['valid'] && $empty['ts'] === null, 'Empty availability string is valid and unbounded');

$validDt = qe_parse_availability_datetime('16-12-2026 19:58');
assertTrue($validDt['valid'] && !$validDt['empty'], 'Valid DD-MM-YYYY HH:MM parses cleanly');
assertEquals('16-12-2026 19:58', $validDt['formatted'], 'Canonical formatted output is DD-MM-YYYY HH:MM');

$invalidFeb = qe_parse_availability_datetime('31-02-2026 20:00');
assertTrue(!$invalidFeb['valid'], 'Invalid calendar date 31-02-2026 is rejected');

$invalidHour = qe_parse_availability_datetime('16-12-2026 25:00');
assertTrue(!$invalidHour['valid'], 'Invalid hour 25:00 is rejected');

$invalidText = qe_parse_availability_datetime('next-tuesday');
assertTrue(!$invalidText['valid'], 'Non-date string is rejected');

assertEquals(0, count(qe_validate_availability_strings('16-12-2026 19:00', '16-12-2026 20:00')), 'Valid range passes validation');
assertTrue(count(qe_validate_availability_strings('16-12-2026 20:00', '16-12-2026 20:00')) > 0, 'Equal from/to rejected');
assertTrue(count(qe_validate_availability_strings('16-12-2026 21:00', '16-12-2026 20:00')) > 0, 'Reversed from > to rejected');
assertTrue(count(qe_validate_availability_strings('31-02-2026 19:00', '')) > 0, 'Invalid available_from rejected');

$cfgRange = qe_parse_config_text("[test]\ntitle = Window Test\navailable_from = 16-12-2026 19:00\navailable_to = 16-12-2026 20:00\ntime_minutes = 30\n");
assertEquals('16-12-2026 19:00', $cfgRange['availableFrom'], 'qe_parse_config_text extracts availableFrom');
assertEquals('16-12-2026 20:00', $cfgRange['availableTo'], 'qe_parse_config_text extracts availableTo');

$ts1859 = DateTimeImmutable::createFromFormat('!d-m-Y H:i:s', '16-12-2026 18:59:59')->getTimestamp();
$ts1900 = DateTimeImmutable::createFromFormat('!d-m-Y H:i:s', '16-12-2026 19:00:00')->getTimestamp();
$ts1958 = DateTimeImmutable::createFromFormat('!d-m-Y H:i:s', '16-12-2026 19:58:00')->getTimestamp();
$ts2000 = DateTimeImmutable::createFromFormat('!d-m-Y H:i:s', '16-12-2026 20:00:00')->getTimestamp();

$avBefore = qe_check_availability($cfgRange, $ts1859);
assertTrue(!$avBefore['allowed'] && $avBefore['status'] === 'not_started', '18:59:59 is before 19:00 (not_started)');

$avExactOpen = qe_check_availability($cfgRange, $ts1900);
assertTrue($avExactOpen['allowed'] && $avExactOpen['status'] === 'open', '19:00:00 is allowed (open)');

$av1958 = qe_check_availability($cfgRange, $ts1958);
assertTrue($av1958['allowed'] && $av1958['status'] === 'open', '19:58:00 is allowed before 20:00 deadline (open)');

$avExactClose = qe_check_availability($cfgRange, $ts2000);
assertTrue(!$avExactClose['allowed'] && $avExactClose['status'] === 'expired', '20:00:00 is closed (expired)');

// =============================================================================
// Part 2: Sandbox HTTP/API integration tests (config save, start gating, submit after deadline)
// =============================================================================
$tmpRoot = sys_get_temp_dir() . '/quizz_avail_test_' . bin2hex(random_bytes(6));

try {
    $sessDir = $tmpRoot . '/_sessions';
    if (
        !@mkdir($tmpRoot . '/panel', 0755, true)
        || !@mkdir($tmpRoot . '/config_files', 0755, true)
        || !@mkdir($tmpRoot . '/questions', 0755, true)
        || !@mkdir($tmpRoot . '/stat', 0755, true)
        || !@mkdir($sessDir, 0700, true)
    ) {
        throw new RuntimeException("Failed to create temporary workspace at {$tmpRoot}");
    }

    $filesToCopy = [
        'version.php',
        'i18n.php',
        'quizz_EN.lang',
        'quizz_PL.lang',
        'save_summary.php',
        'panel/auth.php',
        'panel/additional_questions_lib.php',
        'panel/quiz_engine.php',
        'panel/pdf_fallback.php',
        'panel/save_config.php',
        'questions/q_example_single_EN.json',
    ];
    foreach ($filesToCopy as $rel) {
        $src = $repoRoot . '/' . $rel;
        $dst = $tmpRoot . '/' . $rel;
        $content = file_get_contents($src);
        if ($content === false) {
            throw new RuntimeException("Failed to read {$rel}");
        }
        if ($rel === 'save_summary.php' || $rel === 'panel/save_config.php') {
            $content = str_replace(
                "file_get_contents('php://input')",
                "file_get_contents(getenv('QUIZZ_TEST_INPUT_FILE'))",
                $content
            );
        }
        if (file_put_contents($dst, $content) === false) {
            throw new RuntimeException("Failed to write {$rel}");
        }
    }

    $testUser = 'testadmin';
    $testPass = 'TestAdminPassword_2026!';
    $credVersion = bin2hex(random_bytes(8));
    file_put_contents(
        $tmpRoot . '/config_files/admin_credentials.json',
        json_encode([
            'username' => $testUser,
            'password_hash' => password_hash($testPass, PASSWORD_DEFAULT),
            'version' => $credVersion,
            'updatedAt' => date('c'),
        ], JSON_PRETTY_PRINT)
    );

    $sid = bin2hex(random_bytes(24));
    $seedFile = $tmpRoot . '/_seed_session.php';
    file_put_contents($seedFile, <<<'PHP'
<?php
ini_set('session.save_path', $argv[1]);
ini_set('session.use_strict_mode', '0');
ini_set('session.sid_length', '48');
session_name('QUIZZADMSESS');
session_id($argv[2]);
session_start();
$_SESSION['quiz_admin'] = [
    'user' => $argv[3],
    'credVersion' => $argv[4],
    'loggedInAt' => time(),
    'lastSeen' => time(),
    'ip' => '127.0.0.1',
];
session_write_close();
PHP);
    exec(sprintf(
        'php %s %s %s %s %s',
        escapeshellarg($seedFile),
        escapeshellarg($sessDir),
        escapeshellarg($sid),
        escapeshellarg($testUser),
        escapeshellarg($credVersion)
    ));

    $makeConf = static function (string $from, string $to, int $timeMinutes = 30, string $password = ''): string {
        return "[test]\n"
            . "title = Availability Test\n"
            . "subject = Availability Test\n"
            . "time_minutes = {$timeMinutes}\n"
            . "points_per_question = 2\n"
            . "password = {$password}\n"
            . "available_from = {$from}\n"
            . "available_to = {$to}\n\n"
            . "[files]\n"
            . "q_example_single_EN.json = 3\n\n"
            . "[grades]\n"
            . "2.0 = 0\n"
            . "3.0 = 50%\n"
            . "5.0 = 90%\n";
    };

    // 2a. Saving invalid dates/range via panel/save_config.php & save_summary.php fails with HTTP 400
    $badDateRes = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        'POST',
        [],
        ['filename' => 'bad.conf', 'config' => $makeConf('31-02-2026 10:00', '16-12-2026 20:00'), 'setActive' => false],
        true
    );
    assertEquals(400, $badDateRes['status'], 'panel/save_config.php rejects invalid date 31-02-2026');

    $badRangeRes = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'save_config'],
        ['filename' => 'bad_range.conf', 'config' => $makeConf('20-12-2026 20:00', '20-12-2026 19:00'), 'setActive' => false],
        true
    );
    assertEquals(400, $badRangeRes['status'], 'save_summary.php rejects available_from > available_to');

    // 2b. Future window -> blocked before start (even with valid password)
    $futureFrom = date('d-m-Y H:i', time() + 3600);
    $futureTo = date('d-m-Y H:i', time() + 7200);
    $saveFuture = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        'POST',
        [],
        ['filename' => 'quizz.conf', 'config' => $makeConf($futureFrom, $futureTo, 30, 'secret123'), 'setActive' => true],
        true
    );
    assertEquals(200, $saveFuture['status'], 'Saved future-scheduled quizz.conf');

    $listRes = invokeEndpoint($tmpRoot, $sessDir, $sid, 'panel/save_config.php', 'GET', ['action' => 'list_configs'], null, true);
    assertEquals(200, $listRes['status'], 'list_configs returns HTTP 200');
    $listed = $listRes['json']['configs'][0] ?? [];
    assertEquals($futureFrom, $listed['availableFrom'] ?? '', 'list_configs exposes availableFrom');
    assertEquals($futureTo, $listed['availableTo'] ?? '', 'list_configs exposes availableTo');
    assertEquals('not_started', $listed['availabilityStatus'] ?? '', 'list_configs marks future quiz as not_started');

    $checkBefore = invokeEndpoint($tmpRoot, $sessDir, $sid, 'save_summary.php', 'GET', ['action' => 'check_ip'], null, false);
    assertEquals(false, $checkBefore['json']['availabilityAllowed'] ?? null, 'check_ip reports availabilityAllowed=false before available_from');
    assertEquals('not_started', $checkBefore['json']['availabilityStatus'] ?? null, 'check_ip reports status=not_started');
    assertEquals(false, $checkBefore['json']['allowed'] ?? null, 'check_ip reports allowed=false');

    $startBefore = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'quiz_start'],
        [
            'action' => 'quiz_start',
            'student' => ['firstName' => 'Jan', 'lastName' => 'Kowalski', 'studentId' => '12345', 'group' => 'G1'],
            'config' => 'quizz.conf',
            'password' => 'secret123',
        ],
        false
    );
    assertEquals(403, $startBefore['status'], 'quiz_start returns HTTP 403 before available_from even with valid password');
    assertTrue(!empty($startBefore['json']['availabilityBlocked']), 'quiz_start sets availabilityBlocked=true before available_from');
    assertEquals('not_started', $startBefore['json']['availabilityStatus'] ?? null, 'quiz_start sets availabilityStatus=not_started');

    // 2c. Expired window -> blocked after available_to
    $pastFrom = date('d-m-Y H:i', time() - 7200);
    $pastTo = date('d-m-Y H:i', time() - 3600);
    invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        'POST',
        [],
        ['filename' => 'quizz.conf', 'config' => $makeConf($pastFrom, $pastTo, 30, 'secret123'), 'setActive' => true],
        true
    );

    $checkAfter = invokeEndpoint($tmpRoot, $sessDir, $sid, 'save_summary.php', 'GET', ['action' => 'check_ip'], null, false);
    assertEquals(false, $checkAfter['json']['availabilityAllowed'] ?? null, 'check_ip reports availabilityAllowed=false after available_to');
    assertEquals('expired', $checkAfter['json']['availabilityStatus'] ?? null, 'check_ip reports status=expired');

    $startAfter = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'quiz_start'],
        [
            'action' => 'quiz_start',
            'student' => ['firstName' => 'Jan', 'lastName' => 'Kowalski', 'studentId' => '12345', 'group' => 'G1'],
            'config' => 'quizz.conf',
            'password' => 'secret123',
        ],
        false
    );
    assertEquals(403, $startAfter['status'], 'quiz_start returns HTTP 403 after available_to');
    assertTrue(!empty($startAfter['json']['availabilityBlocked']), 'quiz_start sets availabilityBlocked=true after available_to');
    assertEquals('expired', $startAfter['json']['availabilityStatus'] ?? null, 'quiz_start sets availabilityStatus=expired');

    // 2d. Critical scenario: quiz ends at "20:00" (now + 2 min), student starts at "19:58" (now)
    //     with time_minutes = 30 -> allowed to start, gets full 1800s, and CAN submit after available_to passes!
    $openFrom = date('d-m-Y H:i', time() - 3600);
    $openTo = date('d-m-Y H:i', time() + 120);
    invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        'POST',
        [],
        ['filename' => 'quizz.conf', 'config' => $makeConf($openFrom, $openTo, 30, 'secret123'), 'setActive' => true],
        true
    );

    $startInWindow = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'quiz_start'],
        [
            'action' => 'quiz_start',
            'student' => ['firstName' => 'Anna', 'lastName' => 'Nowak', 'studentId' => '54321', 'group' => 'G1'],
            'config' => 'quizz.conf',
            'password' => 'secret123',
        ],
        false
    );
    assertEquals(200, $startInWindow['status'], 'quiz_start succeeds inside availability window (e.g. 19:58 before 20:00)');
    assertTrue(!empty($startInWindow['json']['ok']), 'quiz_start returns ok=true');
    assertEquals(1800, $startInWindow['json']['timeLimitSeconds'] ?? 0, 'Started attempt receives full 30 minutes (1800s), not truncated to available_to');
    $token = (string)($startInWindow['json']['token'] ?? '');
    assertTrue(strlen($token) === 48, 'Issued valid 48-char attempt token');

    $attemptFile = $tmpRoot . '/stat/quiz_attempts/attempt_' . $token . '.json';
    assertTrue(is_file($attemptFile), 'Attempt JSON persisted on server');
    $attemptData = json_decode((string)file_get_contents($attemptFile), true);
    assertTrue(($attemptData['expiresAt'] ?? 0) >= ($attemptData['createdAt'] ?? 0) + 1800 + 300, 'Server attempt expiresAt covers full 30 min duration + grace period');

    // Simulate time passing beyond available_to (e.g. 20:28, after 20:00 window ended)
    $expiredTo = date('d-m-Y H:i', time() - 1800);
    invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        'POST',
        [],
        ['filename' => 'quizz.conf', 'config' => $makeConf($openFrom, $expiredTo, 30, 'secret123'), 'setActive' => true],
        true
    );

    // New student cannot start anymore...
    $lateNewStart = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'quiz_start'],
        [
            'action' => 'quiz_start',
            'student' => ['firstName' => 'Piotr', 'lastName' => 'Zielinski', 'studentId' => '99999', 'group' => 'G1'],
            'config' => 'quizz.conf',
            'password' => 'secret123',
        ],
        false
    );
    assertEquals(403, $lateNewStart['status'], 'New student cannot start after available_to has passed');

    // ...but the student who started at 19:58 submits cleanly at 20:28!
    $submitAfterDeadline = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        'POST',
        ['action' => 'quiz_submit'],
        [
            'action' => 'quiz_submit',
            'token' => $token,
            'student' => ['firstName' => 'Anna', 'lastName' => 'Nowak', 'studentId' => '54321', 'group' => 'G1'],
            'answers' => ['0' => 0, '1' => 0, '2' => 0],
        ],
        false
    );
    assertEquals(200, $submitAfterDeadline['status'], 'quiz_submit succeeds after available_to for an attempt started within the window');
    assertTrue(!empty($submitAfterDeadline['json']['ok']), 'quiz_submit returns ok=true after available_to');
    assertTrue(is_array($submitAfterDeadline['json']['grading'] ?? null), 'quiz_submit returns graded results after available_to');
} finally {
    removeDirRecursive($tmpRoot);
}

echo "\nSummary: {$assertions} assertions run, {$failures} failed.\n";
exit($failures === 0 ? 0 : 1);
