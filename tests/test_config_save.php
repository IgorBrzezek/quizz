<?php
declare(strict_types=1);

/**
 * CLI integration test suite verifying that quiz configuration files
 * (*.conf / *.ini, active_config.json, maintenance.json) are saved
 * exclusively inside config_files/ and never written to the quiz root directory.
 *
 * Usage: php tests/test_config_save.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "CLI access only.\n";
    exit(1);
}

$repoRoot = dirname(__DIR__);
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

/**
 * Invokes an endpoint script inside the isolated sandbox as a separate PHP CLI
 * process with an authenticated admin session and simulated HTTP POST payload.
 */
function invokeEndpoint(
    string $tmpRoot,
    string $sessDir,
    string $sessionId,
    string $relativeScript,
    array $query,
    array $payload
): array {
    $bodyFile = $tmpRoot . '/_req_body.json';
    file_put_contents($bodyFile, json_encode($payload, JSON_UNESCAPED_UNICODE));

    $runnerCode = <<<'PHP'
<?php
$sessDir = getenv('QUIZZ_TEST_SESS_DIR');
$sid = getenv('QUIZZ_TEST_SID');
$scriptPath = getenv('QUIZZ_TEST_SCRIPT');
$scriptName = getenv('QUIZZ_TEST_SCRIPT_NAME');
$queryJson = getenv('QUIZZ_TEST_QUERY');

ini_set('session.save_path', $sessDir);
$_GET = json_decode($queryJson, true) ?: [];
$_POST = [];
$_COOKIE['QUIZZADMSESS'] = $sid;
$_SERVER['REQUEST_METHOD'] = 'POST';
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
        'QUIZZ_TEST_SCRIPT' => $tmpRoot . '/' . $relativeScript,
        'QUIZZ_TEST_SCRIPT_NAME' => '/' . ltrim($relativeScript, '/'),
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

$tmpRoot = sys_get_temp_dir() . '/quizz_cfg_test_' . bin2hex(random_bytes(6));

try {
    $sessDir = $tmpRoot . '/_sessions';
    if (
        !@mkdir($tmpRoot . '/panel', 0755, true)
        || !@mkdir($tmpRoot . '/config_files', 0755, true)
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
    ];
    foreach ($filesToCopy as $rel) {
        $src = $repoRoot . '/' . $rel;
        $dst = $tmpRoot . '/' . $rel;
        $content = file_get_contents($src);
        if ($content === false) {
            throw new RuntimeException("Failed to read {$rel} for test sandbox.");
        }
        // In CLI mode, map php://input reads to the sandbox request body file.
        if ($rel === 'save_summary.php' || $rel === 'panel/save_config.php') {
            $content = str_replace(
                "file_get_contents('php://input')",
                "file_get_contents(getenv('QUIZZ_TEST_INPUT_FILE'))",
                $content
            );
        }
        if (file_put_contents($dst, $content) === false) {
            throw new RuntimeException("Failed to copy {$rel} into test sandbox.");
        }
    }

    // Seed sandbox admin credentials and create a matching valid session file.
    $testUser = 'testadmin';
    $testPass = 'TestAdminPassword_2026!';
    $credVersion = bin2hex(random_bytes(8));
    $credData = [
        'username' => $testUser,
        'password_hash' => password_hash($testPass, PASSWORD_DEFAULT),
        'version' => $credVersion,
        'updatedAt' => date('c'),
    ];
    file_put_contents(
        $tmpRoot . '/config_files/admin_credentials.json',
        json_encode($credData, JSON_PRETTY_PRINT)
    );

    $sid = bin2hex(random_bytes(24));
    $seedCode = <<<'PHP'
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
PHP;
    $seedFile = $tmpRoot . '/_seed_session.php';
    file_put_contents($seedFile, $seedCode);
    $seedCmd = sprintf(
        'php %s %s %s %s %s',
        escapeshellarg($seedFile),
        escapeshellarg($sessDir),
        escapeshellarg($sid),
        escapeshellarg($testUser),
        escapeshellarg($credVersion)
    );
    exec($seedCmd, $seedOut, $seedExit);
    assertEquals(0, $seedExit, 'Seeded authenticated sandbox admin session');

    $sampleConfA = "[test]\ntitle = Crypto Test A\ntime_minutes = 20\npoints_per_question = 1\n\n[grades]\n2.0 = 0\n5.0 = 90\n";
    $sampleConfB = "[test]\ntitle = Crypto Test B\ntime_minutes = 30\npoints_per_question = 2\n\n[grades]\n2.0 = 0\n5.0 = 90\n";

    // -------------------------------------------------------------------------
    // Test 1: save_summary.php saves quizz.conf + active_config.json only in config_files/
    // -------------------------------------------------------------------------
    $res1 = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        ['action' => 'save_config'],
        ['filename' => 'quizz.conf', 'config' => $sampleConfA, 'setActive' => true]
    );
    assertEquals(200, $res1['status'], 'save_summary.php save_config quizz.conf returns HTTP 200');
    assertTrue(!empty($res1['json']['ok']), 'save_summary.php save_config quizz.conf ok=true' . (empty($res1['json']['ok']) ? ' body=' . trim($res1['body']) . ' err=' . trim($res1['stderr']) : ''));
    assertTrue(file_exists($tmpRoot . '/config_files/quizz.conf'), 'config_files/quizz.conf created by save_summary.php');
    assertEquals(
        $sampleConfA,
        file_get_contents($tmpRoot . '/config_files/quizz.conf'),
        'config_files/quizz.conf content matches saved payload'
    );
    assertTrue(file_exists($tmpRoot . '/config_files/active_config.json'), 'config_files/active_config.json created by save_summary.php');
    assertTrue(!file_exists($tmpRoot . '/quizz.conf'), 'Root quizz.conf NOT created by save_summary.php');
    assertTrue(!file_exists($tmpRoot . '/active_config.json'), 'Root active_config.json NOT created by save_summary.php');

    // -------------------------------------------------------------------------
    // Test 2: panel/save_config.php saves custom config only in config_files/
    // -------------------------------------------------------------------------
    $res2 = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        [],
        ['filename' => 'custom_panel.conf', 'config' => $sampleConfB, 'setActive' => true]
    );
    assertEquals(200, $res2['status'], 'panel/save_config.php save custom_panel.conf returns HTTP 200');
    assertTrue(!empty($res2['json']['ok']), 'panel/save_config.php save custom_panel.conf ok=true');
    assertTrue(file_exists($tmpRoot . '/config_files/custom_panel.conf'), 'config_files/custom_panel.conf created by panel/save_config.php');
    assertEquals(
        $sampleConfB,
        file_get_contents($tmpRoot . '/config_files/custom_panel.conf'),
        'config_files/custom_panel.conf content matches saved payload'
    );
    $activeData = json_decode((string)file_get_contents($tmpRoot . '/config_files/active_config.json'), true);
    assertEquals('custom_panel.conf', $activeData['active_config'] ?? null, 'config_files/active_config.json points to custom_panel.conf');
    assertTrue(!file_exists($tmpRoot . '/custom_panel.conf'), 'Root custom_panel.conf NOT created by panel/save_config.php');
    assertTrue(!file_exists($tmpRoot . '/active_config.json'), 'Root active_config.json NOT created by panel/save_config.php');

    // -------------------------------------------------------------------------
    // Test 3: Pre-existing root files are NEVER overwritten by either endpoint
    // -------------------------------------------------------------------------
    $sentinel = "SENTINEL_ROOT_DO_NOT_TOUCH\n";
    file_put_contents($tmpRoot . '/quizz.conf', $sentinel);
    file_put_contents($tmpRoot . '/custom_panel.conf', $sentinel);
    file_put_contents($tmpRoot . '/active_config.json', $sentinel);
    file_put_contents($tmpRoot . '/maintenance.json', $sentinel);

    $res3a = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        ['action' => 'save_config'],
        ['filename' => 'quizz.conf', 'config' => $sampleConfB, 'setActive' => true]
    );
    assertTrue(!empty($res3a['json']['ok']), 'save_summary.php saves quizz.conf even when root quizz.conf exists');
    assertEquals($sampleConfB, file_get_contents($tmpRoot . '/config_files/quizz.conf'), 'config_files/quizz.conf updated in config_files/');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/quizz.conf'), 'Pre-existing root quizz.conf untouched by save_summary.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/active_config.json'), 'Pre-existing root active_config.json untouched by save_summary.php');

    $res3b = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        [],
        ['filename' => 'quizz.conf', 'config' => $sampleConfA, 'setActive' => true]
    );
    assertTrue(!empty($res3b['json']['ok']), 'panel/save_config.php saves quizz.conf even when root quizz.conf exists');
    assertEquals($sampleConfA, file_get_contents($tmpRoot . '/config_files/quizz.conf'), 'config_files/quizz.conf updated by panel/save_config.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/quizz.conf'), 'Pre-existing root quizz.conf untouched by panel/save_config.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/active_config.json'), 'Pre-existing root active_config.json untouched by panel/save_config.php');

    // set_active_config on both endpoints
    $res4a = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        ['action' => 'set_active_config'],
        ['action' => 'set_active_config', 'filename' => 'custom_panel.conf']
    );
    assertTrue(!empty($res4a['json']['ok']), 'save_summary.php set_active_config succeeds');
    $activeAfter4a = json_decode((string)file_get_contents($tmpRoot . '/config_files/active_config.json'), true);
    assertEquals('custom_panel.conf', $activeAfter4a['active_config'] ?? null, 'config_files/active_config.json updated by save_summary.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/active_config.json'), 'Pre-existing root active_config.json untouched after save_summary.php set_active_config');

    $res4b = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        ['action' => 'set_active_config'],
        ['action' => 'set_active_config', 'filename' => 'quizz.conf']
    );
    assertTrue(!empty($res4b['json']['ok']), 'panel/save_config.php set_active_config succeeds');
    $activeAfter4b = json_decode((string)file_get_contents($tmpRoot . '/config_files/active_config.json'), true);
    assertEquals('quizz.conf', $activeAfter4b['active_config'] ?? null, 'config_files/active_config.json updated by panel/save_config.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/active_config.json'), 'Pre-existing root active_config.json untouched after panel/save_config.php set_active_config');

    // set_maintenance on both endpoints
    $res5a = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'save_summary.php',
        ['action' => 'set_maintenance'],
        ['action' => 'set_maintenance', 'maintenance' => true, 'image' => 'UnderConstruction.png']
    );
    assertTrue(!empty($res5a['json']['ok']), 'save_summary.php set_maintenance succeeds');
    $maintAfter5a = json_decode((string)file_get_contents($tmpRoot . '/config_files/maintenance.json'), true);
    assertEquals(true, $maintAfter5a['maintenance'] ?? null, 'config_files/maintenance.json updated by save_summary.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/maintenance.json'), 'Pre-existing root maintenance.json untouched by save_summary.php');

    $res5b = invokeEndpoint(
        $tmpRoot,
        $sessDir,
        $sid,
        'panel/save_config.php',
        ['action' => 'set_maintenance'],
        ['action' => 'set_maintenance', 'maintenance' => false, 'image' => 'UnderConstruction.png']
    );
    assertTrue(!empty($res5b['json']['ok']), 'panel/save_config.php set_maintenance succeeds');
    $maintAfter5b = json_decode((string)file_get_contents($tmpRoot . '/config_files/maintenance.json'), true);
    assertEquals(false, $maintAfter5b['maintenance'] ?? null, 'config_files/maintenance.json updated by panel/save_config.php');
    assertEquals($sentinel, file_get_contents($tmpRoot . '/maintenance.json'), 'Pre-existing root maintenance.json untouched by panel/save_config.php');

    // -------------------------------------------------------------------------
    // Test 4: When config_files/ is not writable, endpoints fail (HTTP 500)
    // and must NOT fall back to writing inside the quiz root directory.
    // -------------------------------------------------------------------------
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        echo "[SKIP] Read-only directory fallback test skipped because tests are running as root.\n";
    } else {
        chmod($tmpRoot . '/config_files', 0555);
        $res6a = invokeEndpoint(
            $tmpRoot,
            $sessDir,
            $sid,
            'save_summary.php',
            ['action' => 'save_config'],
            ['filename' => 'blocked_summary.conf', 'config' => $sampleConfA, 'setActive' => false]
        );
        assertEquals(500, $res6a['status'], 'save_summary.php returns HTTP 500 when config_files/ is not writable');
        assertTrue(empty($res6a['json']['ok']), 'save_summary.php returns ok=false when config_files/ is not writable');
        assertTrue(!file_exists($tmpRoot . '/blocked_summary.conf'), 'save_summary.php does NOT fall back to root directory');

        $res6b = invokeEndpoint(
            $tmpRoot,
            $sessDir,
            $sid,
            'panel/save_config.php',
            [],
            ['filename' => 'blocked_panel.conf', 'config' => $sampleConfA, 'setActive' => false]
        );
        assertEquals(500, $res6b['status'], 'panel/save_config.php returns HTTP 500 when config_files/ is not writable');
        assertTrue(empty($res6b['json']['ok']), 'panel/save_config.php returns ok=false when config_files/ is not writable');
        assertTrue(!file_exists($tmpRoot . '/blocked_panel.conf'), 'panel/save_config.php does NOT fall back to root directory');

        chmod($tmpRoot . '/config_files', 0755);
    }
} finally {
    removeDirRecursive($tmpRoot);
}

echo "\nSummary: {$assertions} assertions run, {$failures} failed.\n";
exit($failures === 0 ? 0 : 1);
