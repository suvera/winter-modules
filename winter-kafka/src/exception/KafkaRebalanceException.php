<?php
declare(strict_types=1);

namespace dev\winterframework\kafka\exception;

use dev\winterframework\kafka\error\KafkaError;

class KafkaRebalanceException extends KafkaException {
    protected const DEFAULT_ERROR_CODE = KafkaError::REBALANCE_FAILED;
}
