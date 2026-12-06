<?php
declare(strict_types=1);

namespace test\winterframework\security;

use dev\winterframework\security\authz\Decision;
use dev\winterframework\security\web\ChallengeWriter;
use dev\winterframework\web\http\ResponseEntity;
use dev\winterframework\web\problem\ProblemDetail;
use PHPUnit\Framework\TestCase;

class ChallengeWriterTest extends TestCase {

    public function testNoTokenNoErrorParam(): void {
        $r = new ResponseEntity();
        ChallengeWriter::unauthenticated($r, 'api', ChallengeWriter::REASON_MISSING, false);
        $this->assertSame(401, $r->getStatus()->getValue());
        $this->assertSame('Bearer realm="api"', $r->getHeaders()->getFirst('WWW-Authenticate'));
        $this->assertSame('Authentication required', $r->getBody()['error']);
    }

    public function testInvalidTokenHeader(): void {
        $r = new ResponseEntity();
        ChallengeWriter::unauthenticated($r, 'api', ChallengeWriter::REASON_INVALID_TOKEN, false);
        $this->assertSame('Bearer realm="api", error="invalid_token", error_description="The access token is invalid"',
            $r->getHeaders()->getFirst('WWW-Authenticate'));
        $r2 = new ResponseEntity();
        ChallengeWriter::unauthenticated($r2, 'api', ChallengeWriter::REASON_INVALID_REQUEST, false);
        $this->assertSame('Bearer realm="api", error="invalid_request"', $r2->getHeaders()->getFirst('WWW-Authenticate'));
    }

    public function testInsufficientScopeHeader(): void {
        $r = new ResponseEntity();
        ChallengeWriter::denied($r, new Decision(Decision::INSUFFICIENT_SCOPE, 'rule#1', ['reports.read', 'bad"x']), 'api', false);
        $this->assertSame(403, $r->getStatus()->getValue());
        $this->assertSame('Bearer realm="api", error="insufficient_scope", scope="reports.read"',
            $r->getHeaders()->getFirst('WWW-Authenticate'));
        $plain = new ResponseEntity();
        ChallengeWriter::denied($plain, new Decision(Decision::FORBIDDEN, 'attribute'), 'api', false);
        $this->assertNull($plain->getHeaders()->getFirst('WWW-Authenticate'));
    }

    public function testNoTokenContentInBody(): void {
        $r = new ResponseEntity();
        ChallengeWriter::denied($r, new Decision(Decision::FORBIDDEN, 'rule#3'), 'api', false);
        $json = json_encode($r->getBody());
        $this->assertStringNotContainsString('rule', $json);
        $this->assertSame(['timestamp', 'status', 'message', 'error'], array_keys($r->getBody()));
    }

    public function testUnavailableHasRetryAfter(): void {
        $r = new ResponseEntity();
        ChallengeWriter::unavailable($r, false);
        $this->assertSame(503, $r->getStatus()->getValue());
        $this->assertSame('5', $r->getHeaders()->getFirst('Retry-After'));
        $this->assertSame('Authentication temporarily unavailable', $r->getBody()['error']);
    }

    public function testProblemModeBody(): void {
        $r = new ResponseEntity();
        ChallengeWriter::unauthenticated($r, 'api', ChallengeWriter::REASON_MISSING, true);
        $this->assertInstanceOf(ProblemDetail::class, $r->getBody());
        $this->assertSame('application/problem+json', $r->getHeaders()->getContentType());
    }
}
