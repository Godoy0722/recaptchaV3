<?php

/**
 * @file plugins/generic/recaptchaV3/tests/RecaptchaV3VerifierTest.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3VerifierTest
 *
 * @brief Tests for the siteverify client and the result object.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Result;
use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Verifier;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\tests\PKPTestCase;

/**
 * @covers \APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Verifier
 * @covers \APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Result
 */
#[CoversClass(RecaptchaV3Verifier::class)]
#[CoversClass(RecaptchaV3Result::class)]
class RecaptchaV3VerifierTest extends PKPTestCase
{
    use ConfigFixture;
    use GoogleResponseFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->history = [];
    }

    public function testPassesWithHighScoreAndMatchingAction(): void
    {
        $verifier = $this->makeVerifier([self::googleResponse(self::goodBody())]);
        $result = $verifier->verify('token-123', 'login', '203.0.113.7', 'site.test');
        $this->assertTrue($result->passed());
        $this->assertSame(RecaptchaV3Result::REASON_OK, $result->getReason());
        $this->assertSame([], $result->getErrorCodes());
        $this->assertFalse($result->isServerSideProblem());
    }

    public function testSendsExpectedRequest(): void
    {
        $verifier = $this->makeVerifier([self::googleResponse(self::goodBody())]);
        $verifier->verify('token-123', 'login', '203.0.113.7', 'site.test');

        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://www.recaptcha.net/recaptcha/api/siteverify', (string) $request->getUri());
        $this->assertSame(['secret' => 'secret-key', 'response' => 'token-123', 'remoteip' => '203.0.113.7'], $this->sentParams());
        $this->assertStringStartsWith('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        $this->assertSame(10, $this->history[0]['options']['timeout']);
        $this->assertSame(10, $this->history[0]['options']['connect_timeout']);
    }

    public static function invalidIpProvider(): array
    {
        return ['null' => [null], 'empty' => [''], 'text' => ['not-an-ip'], 'out of range' => ['999.1.1.1']];
    }

    /**
     * @dataProvider invalidIpProvider
     */
    #[DataProvider('invalidIpProvider')]
    public function testOmitsRemoteIpWhenInvalid(?string $ip): void
    {
        $result = $this->makeVerifier([self::googleResponse(self::goodBody())])->verify('token-123', 'login', $ip, 'site.test');
        $this->assertArrayNotHasKey('remoteip', $this->sentParams());
        $this->assertTrue($result->passed());
    }

    public function testAcceptsIpv6RemoteIp(): void
    {
        $this->makeVerifier([self::googleResponse(self::goodBody())])->verify('token-123', 'login', '2001:db8::1', 'site.test');
        $this->assertSame('2001:db8::1', $this->sentParams()['remoteip']);
    }

    public static function missingTokenProvider(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'whitespace' => ['   '],
            'array' => [['x']],
            'int' => [123],
            'false' => [false],
        ];
    }

    /**
     * @dataProvider missingTokenProvider
     */
    #[DataProvider('missingTokenProvider')]
    public function testMissingTokenMakesNoHttpCall($token): void
    {
        $result = $this->makeVerifier([])->verify($token, 'login', '203.0.113.7', 'site.test');
        $this->assertFalse($result->passed());
        $this->assertSame(RecaptchaV3Result::REASON_MISSING_TOKEN, $result->getReason());
        $this->assertCount(0, $this->history);
    }

    public function testNotConfiguredMakesNoHttpCall(): void
    {
        $verifier = $this->makeVerifier([], self::makeConfig(['secretKey' => '']));
        $result = $verifier->verify('token-123', 'login', null, 'site.test');
        $this->assertSame(RecaptchaV3Result::REASON_NOT_CONFIGURED, $result->getReason());
        $this->assertTrue($result->isServerSideProblem());
        $this->assertCount(0, $this->history);
    }

    public function testScoreEqualToThresholdPasses(): void
    {
        $result = $this->verifyBody(self::goodBody(['score' => 0.5]), ['scoreThreshold' => 0.5]);
        $this->assertTrue($result->passed());
    }

    public function testScoreBelowThresholdFails(): void
    {
        $result = $this->verifyBody(self::goodBody(['score' => 0.3]));
        $this->assertSame(RecaptchaV3Result::REASON_LOW_SCORE, $result->getReason());
        $this->assertFalse($result->isServerSideProblem());
    }

    public function testThresholdZeroAcceptsZeroScore(): void
    {
        $this->assertTrue($this->verifyBody(self::goodBody(['score' => 0.0]), ['scoreThreshold' => 0])->passed());
    }

    public function testThresholdOneRejectsPointNine(): void
    {
        $result = $this->verifyBody(self::goodBody(['score' => 0.9]), ['scoreThreshold' => 1]);
        $this->assertSame(RecaptchaV3Result::REASON_LOW_SCORE, $result->getReason());
    }

    public function testIntegerScoreAccepted(): void
    {
        $result = $this->verifyBody(self::goodBody(['score' => 1]));
        $this->assertTrue($result->passed());
    }

    public static function googleErrorProvider(): array
    {
        return [
            'timeout-or-duplicate' => ['timeout-or-duplicate', false],
            'invalid-input-response' => ['invalid-input-response', false],
            'missing-input-response' => ['missing-input-response', false],
            'invalid-input-secret' => ['invalid-input-secret', true],
            'missing-input-secret' => ['missing-input-secret', true],
            'bad-request' => ['bad-request', true],
        ];
    }

    /**
     * @dataProvider googleErrorProvider
     */
    #[DataProvider('googleErrorProvider')]
    public function testUnsuccessfulResponseKeepsErrorCodes(string $code, bool $serverSide): void
    {
        $result = $this->verifyBody(['success' => false, 'error-codes' => [$code]]);
        $this->assertSame(RecaptchaV3Result::REASON_NOT_SUCCESS, $result->getReason());
        $this->assertSame([$code], $result->getErrorCodes());
        $this->assertSame($serverSide, $result->isServerSideProblem());
    }

    public function testUnsuccessfulWithoutErrorCodes(): void
    {
        $result = $this->verifyBody(['success' => false]);
        $this->assertSame(RecaptchaV3Result::REASON_NOT_SUCCESS, $result->getReason());
        $this->assertSame([], $result->getErrorCodes());
    }

    public function testNonArrayErrorCodesAreIgnored(): void
    {
        $result = $this->verifyBody(['success' => false, 'error-codes' => 'bad-request']);
        $this->assertSame([], $result->getErrorCodes());
    }

    public function testSuccessAsStringIsRejected(): void
    {
        $result = $this->verifyBody(self::goodBody(['success' => 'true']));
        $this->assertSame(RecaptchaV3Result::REASON_NOT_SUCCESS, $result->getReason());
    }

    public function testActionMismatch(): void
    {
        $result = $this->verifyBody(self::goodBody(['action' => 'register']));
        $this->assertSame(RecaptchaV3Result::REASON_ACTION_MISMATCH, $result->getReason());
    }

    public function testMissingActionIsMismatch(): void
    {
        $body = self::goodBody();
        unset($body['action']);
        $this->assertSame(RecaptchaV3Result::REASON_ACTION_MISMATCH, $this->verifyBody($body)->getReason());
    }

    public function testActionCaseMatters(): void
    {
        $this->assertSame(RecaptchaV3Result::REASON_ACTION_MISMATCH, $this->verifyBody(self::goodBody(['action' => 'Login']))->getReason());
    }

    public function testHostnameMismatchWhenEnforced(): void
    {
        $result = $this->verifyBody(self::goodBody(['hostname' => 'evil.test']), ['enforceHostname' => true]);
        $this->assertSame(RecaptchaV3Result::REASON_HOSTNAME_MISMATCH, $result->getReason());
    }

    public function testHostnameIgnoredWhenNotEnforced(): void
    {
        $this->assertTrue($this->verifyBody(self::goodBody(['hostname' => 'evil.test']))->passed());
    }

    public function testHostnameComparisonIsCaseInsensitive(): void
    {
        $this->assertTrue($this->verifyBody(self::goodBody(['hostname' => 'Site.TEST']), ['enforceHostname' => true])->passed());
    }

    public function testMissingHostnameWhenEnforced(): void
    {
        $body = self::goodBody();
        unset($body['hostname']);
        $result = $this->verifyBody($body, ['enforceHostname' => true]);
        $this->assertSame(RecaptchaV3Result::REASON_HOSTNAME_MISMATCH, $result->getReason());
    }

    public function testEmptyExpectedHostnameFailsWhenEnforced(): void
    {
        $body = self::goodBody();
        unset($body['hostname']);
        $verifier = $this->makeVerifier([self::googleResponse($body)], self::makeConfig(['enforceHostname' => true]));
        $result = $verifier->verify('token-123', 'login', null, null);
        $this->assertSame(RecaptchaV3Result::REASON_HOSTNAME_MISMATCH, $result->getReason());
    }

    public function testMissingScoreLooksLikeV2Key(): void
    {
        $body = self::goodBody();
        unset($body['score']);
        $this->assertSame(RecaptchaV3Result::REASON_MISSING_SCORE, $this->verifyBody($body)->getReason());
    }

    public static function badScoreProvider(): array
    {
        return ['string' => ['0.9'], 'null' => [null], 'array' => [[]], 'above one' => [1.5], 'negative' => [-0.1]];
    }

    /**
     * @dataProvider badScoreProvider
     */
    #[DataProvider('badScoreProvider')]
    public function testNonNumericScore($score): void
    {
        $this->assertSame(RecaptchaV3Result::REASON_MISSING_SCORE, $this->verifyBody(self::goodBody(['score' => $score]))->getReason());
    }

    public function testOverQuotaFailOpenPassesAndKeepsCodes(): void
    {
        $result = $this->verifyBody(self::goodBody(['score' => 0.9, 'error-codes' => ['Over free quota.']]));
        $this->assertTrue($result->passed());
        $this->assertSame(['Over free quota.'], $result->getErrorCodes());
    }

    public function testHttp500IsHttpError(): void
    {
        $result = $this->makeVerifier([new Response(500)])->verify('token-123', 'login', null, 'site.test');
        $this->assertSame(RecaptchaV3Result::REASON_HTTP_ERROR, $result->getReason());
        $this->assertTrue($result->isServerSideProblem());
    }

    public function testConnectExceptionIsHttpError(): void
    {
        $result = $this->makeVerifier([new ConnectException('down', new Request('POST', 'x'))])->verify('token-123', 'login', null, 'site.test');
        $this->assertSame(RecaptchaV3Result::REASON_HTTP_ERROR, $result->getReason());
    }

    public function testNonJsonBodyIsMalformed(): void
    {
        $result = $this->makeVerifier([new Response(200, [], '<html>oops')])->verify('token-123', 'login', null, 'site.test');
        $this->assertSame(RecaptchaV3Result::REASON_MALFORMED_RESPONSE, $result->getReason());
        $this->assertTrue($result->isServerSideProblem());
    }

    public static function scalarJsonProvider(): array
    {
        return ['true' => ['true'], 'string' => ['"ok"'], 'empty list' => ['[]'], 'list' => ['[1,2]'], 'empty body' => ['']];
    }

    /**
     * @dataProvider scalarJsonProvider
     */
    #[DataProvider('scalarJsonProvider')]
    public function testJsonScalarOrListIsMalformed(string $body): void
    {
        $result = $this->makeVerifier([new Response(200, [], $body)])->verify('token-123', 'login', null, 'site.test');
        $this->assertSame(RecaptchaV3Result::REASON_MALFORMED_RESPONSE, $result->getReason());
    }

    public function testEachVerifyCallMakesOneRequest(): void
    {
        $verifier = $this->makeVerifier([self::googleResponse(self::goodBody()), self::googleResponse(self::goodBody())]);
        $verifier->verify('token-1', 'login', null, 'site.test');
        $verifier->verify('token-2', 'login', null, 'site.test');
        $this->assertCount(2, $this->history);
    }

    public function testFailResultCarriesErrorCodes(): void
    {
        $result = RecaptchaV3Result::fail(RecaptchaV3Result::REASON_LOW_SCORE, ['x']);
        $this->assertFalse($result->passed());
        $this->assertSame(['x'], $result->getErrorCodes());
    }

    private function verifyBody(array $body, array $settings = []): RecaptchaV3Result
    {
        $verifier = $this->makeVerifier([self::googleResponse($body)], self::makeConfig($settings));
        return $verifier->verify('token-123', 'login', '203.0.113.7', 'site.test');
    }
}
