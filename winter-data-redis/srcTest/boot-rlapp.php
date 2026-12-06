<?php
declare(strict_types=1);

// Boots the rlapp fixture: php boot-rlapp.php -c <configDir> <count>
// Prints one line "RESULT <json>" or "BOOTFAIL <json>". Started by RedisRateLimitBootTest; not a test itself.

require dirname(__DIR__, 2) . '/srcTestBootstrap.php';

use test\winterframework\data\redis\fixtures\rlapp\RlApp;
use test\winterframework\data\redis\fixtures\rlapp\RlRunner;

RlRunner::$count = (int)array_pop($argv);
$_SERVER['argv'] = $argv;
try {
    (new RlRunner())->run(RlApp::class);
    echo 'RESULT ' . json_encode(RlRunner::$results) . "\n";
} catch (Throwable $e) {
    $code = method_exists($e, 'getWinterErrorCode') ? $e->getWinterErrorCode()->value : '';
    echo 'BOOTFAIL ' . json_encode(['class' => $e::class, 'message' => $e->getMessage(), 'code' => $code]) . "\n";
}
// A CLI boot leaves an event-loop resource open: end here.
if (function_exists('posix_kill')) {
    posix_kill(getmypid(), SIGKILL);
}
exit(0);
