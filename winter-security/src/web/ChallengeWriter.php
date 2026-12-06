<?php
declare(strict_types=1);

namespace dev\winterframework\security\web;

use dev\winterframework\security\authz\Decision;
use dev\winterframework\security\core\exception\SecurityUnavailableException;
use dev\winterframework\web\http\HttpStatus;
use dev\winterframework\web\http\ResponseEntity;
use dev\winterframework\web\MediaType;
use dev\winterframework\web\problem\ProblemDetail;

/**
 * Pure rendering of a security veto (section 6.8): status, the RFC 6750
 * WWW-Authenticate header and a generic body in the app's error format
 * (DefaultErrorController's JSON, or problem+json when problem details are
 * on). Never carries the token, the rule or the claim that failed.
 */
final class ChallengeWriter {
    public const REASON_MISSING = 'missing';
    public const REASON_INVALID_TOKEN = 'invalid_token';
    public const REASON_INVALID_REQUEST = 'invalid_request';

    public static function unauthenticated(ResponseEntity $r, string $realm, string $reason, bool $problem, bool $apiKey = false): void {
        $header = 'Bearer realm="' . $realm . '"';
        if ($reason === self::REASON_INVALID_TOKEN || $reason === self::REASON_INVALID_REQUEST) {
            $header .= ', error="' . $reason . '"';
            if ($reason === self::REASON_INVALID_TOKEN) {
                $header .= ', error_description="The access token is invalid"';
            }
        }
        if ($apiKey) {
            $header .= ', ApiKey realm="' . $realm . '"';
        }
        $r->withHeader('WWW-Authenticate', $header);
        self::body($r, 401, $reason === self::REASON_MISSING ? 'Authentication required' : 'The access token is invalid', $problem);
    }

    public static function denied(ResponseEntity $r, Decision $d, string $realm, bool $problem): void {
        if ($d->outcome === Decision::INSUFFICIENT_SCOPE) {
            $scope = implode(' ', array_filter($d->requiredScopes, fn($s) => !preg_match('/["\\\\\s]/', $s)));
            $r->withHeader('WWW-Authenticate', 'Bearer realm="' . $realm . '", error="insufficient_scope", scope="'
                . $scope . '"');
        }
        self::body($r, 403, 'Access denied', $problem);
    }

    public static function unavailable(ResponseEntity $r, bool $problem): void {
        $r->withHeader('Retry-After', (string)SecurityUnavailableException::RETRY_AFTER_SECONDS);
        self::body($r, 503, 'Authentication temporarily unavailable', $problem);
    }

    /** Interceptor not configured (begin() never ran): generic 503, details only in the log. */
    public static function notInitialised(ResponseEntity $r, bool $problem): void {
        self::body($r, 503, null, $problem);
    }

    private static function body(ResponseEntity $r, int $code, ?string $error, bool $problem): void {
        if (!isset(HttpStatus::$OK)) {
            HttpStatus::init();
        }
        $status = HttpStatus::getStatus($code);
        $r->withStatus($status);
        if ($problem) {
            $p = $error === null ? ProblemDetail::forStatus($code) : ProblemDetail::forStatusAndDetail($code, $error);
            $r->withContentType(MediaType::APPLICATION_PROBLEM_JSON);
            $r->setBody($p);
            return;
        }
        $r->withContentType(MediaType::APPLICATION_JSON);
        $r->setBody([
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'status' => $code,
            'message' => $status->getReasonPhrase(),
            'error' => $error,
        ]);
    }
}
