<?php
declare(strict_types=1);

/**
 * Error codes of every module (winter-boot 2.4+): each module enum passes
 * ErrorCodeAssert::assertCatalog() in its reserved area, and the uncoded
 * throw sites of each module's src/ match srcTest/uncoded-baseline.txt,
 * which may only shrink (empty before the modules' 2.4 tags).
 *
 *   WINTER_BOOT_SRC=../winter-boot/src php srcTestErrorCodes.php
 *   WB_UPDATE_ERROR_BASELINE=1 ... regenerates the baselines.
 */

require __DIR__ . '/srcTestBootstrap.php';

use dev\winterframework\exception\code\CodedException;
use dev\winterframework\exception\code\ErrorCodes;
use dev\winterframework\test\error\ErrorCodeAssert;

const MODULE_CODES = [
    'winter-data-redis' => [dev\winterframework\data\redis\error\RedisError::class, 'REDIS'],
    'winter-data-memcache' => [dev\winterframework\data\memcache\error\MemcacheError::class, 'MEMC'],
    'winter-kafka' => [dev\winterframework\kafka\error\KafkaError::class, 'KAFKA'],
    'winter-s3' => [dev\winterframework\s3\error\S3Error::class, 'S3'],
    'winter-sqs' => [dev\winterframework\sqs\error\SqsError::class, 'SQS'],
    'winter-opensearch' => [dev\winterframework\opensearch\error\OpenSearchError::class, 'OSRCH'],
    'winter-dtce' => [dev\winterframework\dtce\error\DtceError::class, 'DTCE'],
    'winter-saml' => [dev\winterframework\saml\error\SamlError::class, 'SAML'],
    'winter-scim' => [dev\winterframework\scim\error\ScimError::class, 'SCIM'],
    'winter-security' => [dev\winterframework\security\core\exception\SecError::class, 'SEC'],
];

if (getenv('WB_UPDATE_ERROR_BASELINE') === '1') {
    foreach (array_keys(MODULE_CODES) as $dir) {
        file_put_contents(__DIR__ . "/$dir/srcTest/uncoded-baseline.txt",
            "# Error-code ratchet: may only shrink; empty before the module's 2.4 tag.\n"
            . ErrorCodeAssert::generateBaseline(__DIR__ . "/$dir/src"));
    }
}

T::test('every module enum is a valid catalog in its area', function (): void {
    foreach (MODULE_CODES as [$enum, $area]) {
        ErrorCodeAssert::assertCatalog([$enum], [$area]);
    }
    ErrorCodeAssert::assertCatalog(array_column(MODULE_CODES, 0), array_column(MODULE_CODES, 1));
});

T::test('module roots are coded exceptions in their own area', function (): void {
    $roots = [
        dev\winterframework\data\redis\exception\RedisQueueException::class => 'REDIS',
        dev\winterframework\data\memcache\exception\MemcacheException::class => 'MEMC',
        dev\winterframework\kafka\exception\KafkaException::class => 'KAFKA',
        dev\winterframework\kafka\exception\KafkaRebalanceException::class => 'KAFKA',
        dev\winterframework\sqs\exception\SqsException::class => 'SQS',
        dev\winterframework\dtce\exception\DtceException::class => 'DTCE',
        dev\winterframework\saml\SamlException::class => 'SAML',
        dev\winterframework\scim\protocol\ScimException::class => 'SCIM',
    ];
    foreach ($roots as $class => $area) {
        T::true(is_a($class, CodedException::class, true), $class);
        T::eq($area, ErrorCodes::areaOf(ErrorCodes::defaultOf($class)->value), $class);
    }
});

T::test('sites the token scan cannot see carry their codes at runtime', function (): void {
    $e = dev\winterframework\scim\protocol\ScimException::notFound('User', '42');
    T::eq(dev\winterframework\scim\error\ScimError::RESOURCE_NOT_FOUND, $e->getWinterErrorCode());
    T::eq("User '42' not found", $e->getMessage());

    $c = new dev\winterframework\opensearch\exception\OpenSearchConnectException('down');
    T::true($c instanceof GuzzleHttp\Ring\Exception\ConnectException, 'still a Ring ConnectException');
    T::eq(dev\winterframework\opensearch\error\OpenSearchError::CONNECT_FAILED, ErrorCodes::of($c));
    $r = new dev\winterframework\opensearch\exception\OpenSearchTransportException('failed');
    T::true($r instanceof GuzzleHttp\Ring\Exception\RingException, 'still a RingException');
    T::eq(dev\winterframework\opensearch\error\OpenSearchError::TRANSPORT_FAILED, ErrorCodes::of($r));

    T::eq(dev\winterframework\kafka\error\KafkaError::REBALANCE_FAILED,
        ErrorCodes::of(new dev\winterframework\kafka\exception\KafkaRebalanceException('x')));

    $e = T::throws(dev\winterframework\scim\protocol\ScimException::class,
        fn() => dev\winterframework\scim\filter\FilterParser::parse('userName eq'));
    T::true($e->hasExplicitWinterErrorCode(), 'filter error has an explicit code');
    T::eq('SCIM', ErrorCodes::areaOf($e->getWinterErrorCode()->value));
    T::true(!ErrorCodes::isUnspecific($e->getWinterErrorCode()), 'filter error code is specific');
});

T::test('uncoded throw sites only shrink', function (): void {
    $problems = [];
    foreach (array_keys(MODULE_CODES) as $dir) {
        foreach (ErrorCodeAssert::scanThrowSites(__DIR__ . "/$dir/src", [], __DIR__ . "/$dir/srcTest/uncoded-baseline.txt") as $p) {
            $problems[] = "$dir/src/$p";
        }
    }
    T::eq([], $problems);
});

T::done();
