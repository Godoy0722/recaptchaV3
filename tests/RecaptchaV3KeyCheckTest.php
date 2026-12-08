<?php

/**
 * @file plugins/generic/recaptchaV3/tests/RecaptchaV3KeyCheckTest.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3KeyCheckTest
 *
 * @brief Tests for the check of the keys typed in the settings form.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3KeyCheck;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\tests\PKPTestCase;

/**
 * @covers \APP\plugins\generic\recaptchaV3\classes\RecaptchaV3KeyCheck
 */
#[CoversClass(RecaptchaV3KeyCheck::class)]
class RecaptchaV3KeyCheckTest extends PKPTestCase
{
    use ConfigFixture;
    use GoogleResponseFixture;

    public function testGoodKeysPass(): void
    {
        $this->assertNull($this->check([self::googleResponse(self::goodBody(['action' => RecaptchaV3KeyCheck::ACTION]))]));
    }

    public function testSendsTypedSecretTokenAndIp(): void
    {
        $this->check([self::googleResponse(self::goodBody(['action' => RecaptchaV3KeyCheck::ACTION]))], 'typed-secret', ' tok ');
        $this->assertSame(['secret' => 'typed-secret', 'response' => 'tok', 'remoteip' => '198.51.100.1'], $this->sentParams());
    }

    public function testAnyScorePasses(): void
    {
        $this->assertNull($this->check([self::googleResponse(self::goodBody(['action' => RecaptchaV3KeyCheck::ACTION, 'score' => 0.1]))]));
    }

    public function testHostnameIsNotCompared(): void
    {
        $this->assertNull($this->check([self::googleResponse(self::goodBody(['action' => RecaptchaV3KeyCheck::ACTION, 'hostname' => 'other.test']))]));
    }

    public static function browserErrorProvider(): array
    {
        return [
            'site key refused by Google' => [RecaptchaV3KeyCheck::BROWSER_INVALID_SITE_KEY, 'siteKeyRefused'],
            'Google unreachable from the browser' => [RecaptchaV3KeyCheck::BROWSER_UNREACHABLE, 'browserUnreachable'],
            'unknown browser error' => ['something-else', 'browserUnreachable'],
        ];
    }

    /**
     * @dataProvider browserErrorProvider
     */
    #[DataProvider('browserErrorProvider')]
    public function testBrowserErrorsAreReportedWithoutCallingGoogle(string $browserError, string $expected): void
    {
        $this->assertSame($expected, $this->check([], 'secret', '', $browserError));
        $this->assertSame([], $this->history);
    }

    public function testMissingTokenCannotBeChecked(): void
    {
        $this->assertSame('browserUnreachable', $this->check([], 'secret', ''));
        $this->assertSame([], $this->history);
    }

    public static function googleAnswerProvider(): array
    {
        return [
            'wrong secret or other key pair' => [['success' => false, 'error-codes' => ['invalid-input-response']], 'secretRejected'],
            'invalid secret' => [['success' => false, 'error-codes' => ['invalid-input-secret']], 'secretRejected'],
            'domain not on the key' => [['success' => false, 'error-codes' => ['browser-error']], 'domain'],
            'token expired or reused' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']], 'expired'],
            'v2 keys: no score, no action' => [['success' => true, 'hostname' => 'site.test'], 'v2Keys'],
            'v2 keys: no score' => [['success' => true, 'action' => RecaptchaV3KeyCheck::ACTION], 'v2Keys'],
        ];
    }

    /**
     * @dataProvider googleAnswerProvider
     */
    #[DataProvider('googleAnswerProvider')]
    public function testGoogleAnswers(array $body, string $expected): void
    {
        $this->assertSame($expected, $this->check([self::googleResponse($body)]));
    }

    public function testServerCannotReachGoogle(): void
    {
        $this->assertSame('serverUnreachable', $this->check([new ConnectException('down', new Request('POST', 'x'))]));
    }

    public function testServerGetsUnusableAnswer(): void
    {
        $this->assertSame('serverUnreachable', $this->check([new Response(200, [], 'not json')]));
    }

    public function testEmptySecretIsRejectedWithoutCallingGoogle(): void
    {
        $this->assertSame('secretRejected', $this->check([], '', 'tok'));
        $this->assertSame([], $this->history);
    }

    private function check(array $queue, string $secret = 'secret', string $token = 'tok', string $browserError = ''): ?string
    {
        $keyCheck = new RecaptchaV3KeyCheck($this->makeHttpClient($queue));
        return $keyCheck->check('site-key', $secret, $token, $browserError, '198.51.100.1');
    }
}
