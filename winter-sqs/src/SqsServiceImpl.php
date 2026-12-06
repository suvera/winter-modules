<?php
/** @noinspection PhpUnused */
declare(strict_types=1);

namespace dev\winterframework\sqs;

use Aws\Sqs\SqsClient;
use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\core\context\WinterServer;
use dev\winterframework\sqs\consumer\ConsumerConfiguration;
use dev\winterframework\sqs\consumer\ConsumerConfigurations;
use dev\winterframework\sqs\exception\SqsException;
use dev\winterframework\stereotype\Autowired;
use dev\winterframework\util\log\Wlf4p;
use dev\winterframework\sqs\error\SqsError;

class SqsServiceImpl implements SqsService {
    use Wlf4p;

    protected SqsConnections $connections;
    protected ConsumerConfigurations $consumers;


    #[Autowired]
    private ApplicationContext $appCtx;

    private bool $consumerStarted = false;

    public function __construct() {
        $this->connections = new SqsConnections();
        $this->consumers = new ConsumerConfigurations();
    }

    // ------------------------------------------------------------------------
    //  SEND
    // ------------------------------------------------------------------------

    public function send(
        string $connectionName,
        string $queueName,
        mixed $message,
        ?array $messageAttributes = null,
        ?array $queueArgs = null
    ): bool {
        $connection = $this->resolveConnection($connectionName);
        SqsUtil::sendMessage($connection, $queueName, $message, $messageAttributes, $queueArgs);

        return true;
    }

    public function sendAsync(
        string $connectionName,
        string $queueName,
        mixed $message,
        ?array $messageAttributes = null,
        ?array $queueArgs = null
    ): bool {
        $connection = $this->resolveConnection($connectionName);
        SqsUtil::sendMessage($connection, $queueName, $message, $messageAttributes, $queueArgs);

        return true;
    }

    // ------------------------------------------------------------------------
    //  QUEUE MANAGEMENT
    // ------------------------------------------------------------------------

    public function createQueue(
        string $connectionName,
        string $queueName,
        array $attributes = []
    ): string {
        $client = $this->resolveClient($connectionName);

        $args = ['QueueName' => $queueName];
        if ($attributes) {
            $args['Attributes'] = $attributes;
        }

        $result = $client->createQueue($args);

        return strval($result['QueueUrl'] ?? '');
    }

    public function deleteQueue(string $connectionName, string $queueName): bool {
        $client = $this->resolveClient($connectionName);
        $queueUrl = $this->resolveQueueUrl($client, $queueName);

        $client->deleteQueue(['QueueUrl' => $queueUrl]);

        return true;
    }

    public function purgeQueue(string $connectionName, string $queueName): bool {
        $client = $this->resolveClient($connectionName);
        $queueUrl = $this->resolveQueueUrl($client, $queueName);

        $client->purgeQueue(['QueueUrl' => $queueUrl]);

        return true;
    }

    public function getQueueUrl(string $connectionName, string $queueName): string {
        $client = $this->resolveClient($connectionName);

        return $this->resolveQueueUrl($client, $queueName);
    }

    public function listQueues(string $connectionName, string $prefix = '', int $maxResults = 1000): array {
        $client = $this->resolveClient($connectionName);

        $args = ['MaxResults' => $maxResults];
        if ($prefix) {
            $args['QueueNamePrefix'] = $prefix;
        }

        $result = $client->listQueues($args);

        $urls = $result['QueueUrls'] ?? [];

        return (array)$urls;
    }

    public function getQueueAttributes(
        string $connectionName,
        string $queueName,
        array $attributeNames = ['All']
    ): array {
        $client = $this->resolveClient($connectionName);
        $queueUrl = $this->resolveQueueUrl($client, $queueName);

        $result = $client->getQueueAttributes([
            'QueueUrl' => $queueUrl,
            'AttributeNames' => $attributeNames,
        ]);

        $attrs = $result['Attributes'] ?? [];

        return (array)$attrs;
    }

    public function setQueueAttributes(
        string $connectionName,
        string $queueName,
        array $attributes = []
    ): bool {
        $client = $this->resolveClient($connectionName);
        $queueUrl = $this->resolveQueueUrl($client, $queueName);

        $client->setQueueAttributes([
            'QueueUrl' => $queueUrl,
            'Attributes' => $attributes,
        ]);

        return true;
    }

    // ------------------------------------------------------------------------
    //  INTERNAL HELPERS
    // ------------------------------------------------------------------------

    protected function resolveConnection(string $name): SqsConnection {
        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }

        throw new SqsException('SQS connection not found: ' . $name)
            ->withWinterErrorCode(SqsError::CONNECTION_NOT_FOUND);
    }

    protected function resolveClient(string $connectionName): SqsClient {
        return $this->resolveConnection($connectionName)->getRawClient();
    }

    protected function resolveQueueUrl(SqsClient $client, string $queueName): string {
        $result = $client->getQueueUrl(['QueueName' => $queueName]);

        return strval($result['QueueUrl'] ?? '');
    }

    // ------------------------------------------------------------------------
    //  CONSUMERS
    // ------------------------------------------------------------------------

    public function getConnections(): SqsConnections {
        return $this->connections;
    }

    public function getConsumers(): ConsumerConfigurations {
        return $this->consumers;
    }

    public function addConnection(SqsConnection $config): void {
        self::logInfo('SQS connection added: ' . $config->getName());
        $this->connections[] = $config;
    }

    public function addConsumer(ConsumerConfiguration $config): void {
        self::logInfo('SQS consumer added: ' . $config->getName()
            . ', workerClass: ' . $config->getWorkerClass()
            . ', workerNum: ' . $config->getWorkerNum()
            . ', connection: ' . $config->getConnectionName()
            . ', queueName: ' . $config->getQueueName());
        $this->consumers[] = $config;
    }

    protected function startConsumer(ConsumerConfiguration $consumer, int $i): void {
        self::logInfo('Starting SQS consumer worker: ' . $consumer->getName()
            . ', workerId: ' . ($i + 1)
            . ', workerClass: ' . $consumer->getWorkerClass());
        // Resolved here, not autowired: producers (send) also run in CLI and
        // batch processes, which have no Swoole server.
        /** @var WinterServer $wServer */
        $wServer = $this->appCtx->beanByClass(WinterServer::class);
        $ps = new SqsWorkerProcess($wServer, $this->appCtx, $consumer, $i + 1);
        $wServer->addProcess($ps);
    }

    public function beginConsume(): void {
        self::logDebug('beginConsume() called, consumerStarted=' . ($this->consumerStarted ? 'true' : 'false')
            . ', consumers count=' . $this->consumers->count());

        if ($this->consumerStarted) {
            self::logDebug('beginConsume() already started, skipping');
            return;
        }

        foreach ($this->consumers as $consumer) {
            /** @var ConsumerConfiguration $consumer */
            $workerNum = $consumer->getWorkerNum();
            self::logDebug('beginConsume() processing consumer: ' . $consumer->getName()
                . ', workerNum=' . $workerNum);
            for ($i = 0; $i < $workerNum; $i++) {
                $this->startConsumer($consumer, $i);
            }
        }

        $this->consumerStarted = true;
        self::logDebug('beginConsume() completed, consumerStarted set to true');
    }

}