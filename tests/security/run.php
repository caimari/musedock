<?php
/** Run isolated security regressions; never boot the production CMS. */
$root = dirname(__DIR__, 2);
$suites = [
    [PHP_BINARY, 'tests/core/auth_security_test.php'],
    [PHP_BINARY, 'tests/core/rate_limit_failure_test.php'],
    [PHP_BINARY, 'tests/core/api_security_regression_test.php'],
    [PHP_BINARY, 'tests/security/media_input_test.php'],
    [PHP_BINARY, 'tests/security/wp_importer_ssrf_test.php'],
    [PHP_BINARY, 'tests/security/cache_ssrf_test.php'],
    ['node', 'tests/security/csrf_cache_test.cjs'],
    ['python3', 'tests/security/release_workflow_test.py'],
    [PHP_BINARY, 'tests/mcp/run.php'],
    [PHP_BINARY, 'tests/editorial/api_test.php'],
    [PHP_BINARY, 'tests/editorial/panel_permissions_test.php'],
];
$failed = 0;
foreach ($suites as $command) {
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($process)) {
        fwrite(STDERR, 'FAIL start: ' . $command[1] . "\n");
        $failed++;
        continue;
    }
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    echo ($status === 0 ? 'PASS ' : 'FAIL ') . $command[1] . "\n";
    if ($status !== 0) {
        $failed++;
        fwrite(STDERR, $output . $errors);
    }
}
echo count($suites) . ' suites; ' . $failed . " failed.\n";
exit($failed ? 1 : 0);
