<?php
declare(strict_types=1);

namespace dev\winterframework\dtce\error;

use dev\winterframework\exception\code\ErrorCode;
use dev\winterframework\exception\code\ErrorCodeDefaults;

/**
 * Error codes of winter-dtce, area DTCE (winter-boot 2.4+ error codes).
 * Numbers are never reused or renumbered. Templates never carry request
 * data: the throw-site messages keep the details for the log.
 */
enum DtceError: string implements ErrorCode {
    use ErrorCodeDefaults;

    case UNCLASSIFIED                 = 'WINTER-DTCE-0000';
    case EXTENSION_MISSING            = 'WINTER-DTCE-0001';
    case TASK_NAME_TOO_LONG           = 'WINTER-DTCE-0002';
    case STORE_OR_QUEUE_CREATE_FAILED = 'WINTER-DTCE-0003';
    case WORKER_CREATE_FAILED         = 'WINTER-DTCE-0004';
    case TASK_NOT_FOUND               = 'WINTER-DTCE-0005';
    case TASK_CREATE_FAILED           = 'WINTER-DTCE-0006';
    case TASK_STATUS_FAILED           = 'WINTER-DTCE-0007';
    case STORAGE_WRITE_FAILED         = 'WINTER-DTCE-0008';
    case KV_STORE_NOT_CONFIGURED      = 'WINTER-DTCE-0009';
    case TASK_DATA_NOT_FOUND          = 'WINTER-DTCE-0010';
    case ENTITY_TABLE_MISSING         = 'WINTER-DTCE-0011';
    case ENTITY_TABLE_INVALID         = 'WINTER-DTCE-0012';
    case REDIS_MODULE_MISSING         = 'WINTER-DTCE-0013';
    case QUEUE_CAPACITY_EXCEEDED      = 'WINTER-DTCE-0014';
    case QUEUE_CONFIG_MISSING         = 'WINTER-DTCE-0015';
    case SHARED_QUEUE_NOT_CONFIGURED  = 'WINTER-DTCE-0016';

    public function template(): string {
        return match ($this) {
            self::UNCLASSIFIED => 'Unclassified winter-dtce error',
            self::EXTENSION_MISSING => 'The {extension} extension is required',
            self::TASK_NAME_TOO_LONG => 'The task name must not exceed 128 characters',
            self::STORE_OR_QUEUE_CREATE_FAILED => 'Could not create the task store or queue',
            self::WORKER_CREATE_FAILED => 'Could not create the task worker',
            self::TASK_NOT_FOUND => 'No task is configured with that name',
            self::TASK_CREATE_FAILED => 'Could not create the task on the server',
            self::TASK_STATUS_FAILED => 'Could not get the task status from the server',
            self::STORAGE_WRITE_FAILED => 'Could not write the task data to disk',
            self::KV_STORE_NOT_CONFIGURED => 'The shared KV server is not set up',
            self::TASK_DATA_NOT_FOUND => 'The task data was not found in the task store',
            self::ENTITY_TABLE_MISSING => 'The task entity is not annotated with #[Table]',
            self::ENTITY_TABLE_INVALID => 'The task entity has invalid #[Table] parameters',
            self::REDIS_MODULE_MISSING => 'The Redis module is required',
            self::QUEUE_CAPACITY_EXCEEDED => 'The task queue capacity is exceeded',
            self::QUEUE_CONFIG_MISSING => 'The task must have {key} configured',
            self::SHARED_QUEUE_NOT_CONFIGURED => 'The shared queue server is not set up',
        };
    }
}
