<?php
declare(strict_types=1);

// Boots the secapp fixture: php boot-secapp.php -c <configDir> <requests.json>
// Prints one line "RESULT <json>" or "BOOTFAIL <json>". Started by SecurityBootTest; not a test itself.

require dirname(__DIR__, 2) . '/srcTestBootstrap.php';

use test\winterframework\security\fixtures\secapp\SecApp;
use test\winterframework\security\fixtures\secapp\SecRunner;

$spec = array_pop($argv);
$_SERVER['argv'] = $argv;
SecRunner::$requests = json_decode((string)file_get_contents($spec), true);
try {
    (new SecRunner())->run(SecApp::class);
    echo 'RESULT ' . json_encode(SecRunner::$results) . "\n";
    echo 'PROBE ' . json_encode(SecRunner::$probe) . "\n";
} catch (Throwable $e) {
    $code = method_exists($e, 'getWinterErrorCode') ? $e->getWinterErrorCode()->value : '';
    echo 'BOOTFAIL ' . json_encode(['class' => $e::class, 'message' => $e->getMessage(), 'code' => $code, 'trace' => substr($e->getTraceAsString(), 0, 4000)]) . "\n";
}
// A CLI boot leaves an event-loop resource open: end here.
if (function_exists('posix_kill')) {
    posix_kill(getmypid(), SIGKILL);
}
exit(0);
