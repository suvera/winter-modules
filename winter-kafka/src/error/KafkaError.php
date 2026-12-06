<?php
declare(strict_types=1);

namespace dev\winterframework\kafka\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-kafka, area KAFKA (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum KafkaError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                 = 'WINTER-KAFKA-0000';
    case EXTENSION_MISSING            = 'WINTER-KAFKA-0001';
    case BROKER_LIST_MISSING          = 'WINTER-KAFKA-0002';
    case PRODUCER_NOT_FOUND           = 'WINTER-KAFKA-0003';
    case PRODUCE_FAILED               = 'WINTER-KAFKA-0004';
    case TRANSACTIONAL_PRODUCE_FAILED = 'WINTER-KAFKA-0005';
    case TOPIC_NOT_FOUND              = 'WINTER-KAFKA-0006';
    case REBALANCE_FAILED             = 'WINTER-KAFKA-0007';
    case PRODUCER_TOPIC_MISSING       = 'WINTER-KAFKA-0008';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-kafka error',
            self::EXTENSION_MISSING => 'The {extension} extension is required',
            self::BROKER_LIST_MISSING => 'Either bootstrap.servers or metadata.broker.list must be set',
            self::PRODUCER_NOT_FOUND => 'No Kafka producer is configured with that name',
            self::PRODUCE_FAILED => 'Could not produce the message',
            self::TRANSACTIONAL_PRODUCE_FAILED => 'Could not produce the message in a transaction',
            self::TOPIC_NOT_FOUND => 'The Kafka topic does not exist',
            self::REBALANCE_FAILED => 'Kafka partition rebalancing failed',
            self::PRODUCER_TOPIC_MISSING => 'The Kafka producer has no topic configured',
        };
    }
}
