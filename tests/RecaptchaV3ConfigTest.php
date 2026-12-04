<?php

/**
 * @file plugins/generic/recaptchaV3/tests/RecaptchaV3ConfigTest.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3ConfigTest
 *
 * @brief Tests for the plugin settings value object.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config;
use APP\plugins\generic\recaptchaV3\RecaptchaV3Plugin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\tests\PKPTestCase;

/**
 * @covers \APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config
 */
#[CoversClass(RecaptchaV3Config::class)]
class RecaptchaV3ConfigTest extends PKPTestCase
{
    use ConfigFixture;

    private const ALL_ACTIONS = [
        RecaptchaV3Config::ACTION_LOGIN,
        RecaptchaV3Config::ACTION_REGISTER,
        RecaptchaV3Config::ACTION_LOST_PASSWORD,
    ];

    public function testActiveWithValidSettings(): void
    {
        $config = RecaptchaV3Config::fromArray(self::validSettings());
        $this->assertTrue($config->isActive());
        $this->assertSame('site-key', $config->getSiteKey());
        $this->assertSame('secret-key', $config->getSecretKey());
        $this->assertSame(0.5, $config->getThreshold());
    }

    public static function emptyKeyProvider(): array
    {
        return [
            'empty string' => [''],
            'whitespace' => ['   '],
            'missing' => [null],
        ];
    }

    /**
     * @dataProvider emptyKeyProvider
     */
    #[DataProvider('emptyKeyProvider')]
    public function testInactiveWhenSiteKeyEmpty(?string $siteKey): void
    {
        $config = self::makeConfig([RecaptchaV3Config::SETTING_SITE_KEY => $siteKey]);
        $this->assertFalse($config->isActive());
    }

    /**
     * @dataProvider emptyKeyProvider
     */
    #[DataProvider('emptyKeyProvider')]
    public function testInactiveWhenSecretKeyEmpty(?string $secretKey): void
    {
        $config = self::makeConfig([RecaptchaV3Config::SETTING_SECRET_KEY => $secretKey]);
        $this->assertFalse($config->isActive());
    }

    public function testKeysAreTrimmed(): void
    {
        $config = self::makeConfig([
            RecaptchaV3Config::SETTING_SITE_KEY => '  site-key  ',
            RecaptchaV3Config::SETTING_SECRET_KEY => "\tsecret-key\n",
        ]);
        $this->assertSame('site-key', $config->getSiteKey());
        $this->assertSame('secret-key', $config->getSecretKey());
    }

    /**
     * Neither core captcha can run together with the plugin.
     *
     * @dataProvider coreCaptchaProvider
     */
    #[DataProvider('coreCaptchaProvider')]
    public function testInactiveWhenACoreCaptchaIsAlsoEnabled(array $coreCaptchas): void
    {
        $config = RecaptchaV3Config::fromArray(self::validSettings(), $coreCaptchas);
        $this->assertFalse($config->isActive());
        $this->assertSame($coreCaptchas, $config->getEnabledCoreCaptchas());
        foreach (self::ALL_ACTIONS as $action) {
            $this->assertFalse($config->isProtected($action), $action);
        }
    }

    public function testEmptySettingsAreInactive(): void
    {
        $config = RecaptchaV3Config::fromArray([]);
        $this->assertFalse($config->isActive());
        $this->assertSame(0.5, $config->getThreshold());
        foreach (self::ALL_ACTIONS as $action) {
            $this->assertFalse($config->isProtected($action), $action);
        }
    }

    public static function toggleProvider(): array
    {
        return [
            'bool true' => [true, true],
            'int 1' => [1, true],
            'string 1' => ['1', true],
            'bool false' => [false, false],
            'int 0' => [0, false],
            'string 0' => ['0', false],
            'empty string' => ['', false],
            'null' => [null, false],
            'garbage' => ['banana', false],
            'array' => [[], false],
        ];
    }

    /**
     * @dataProvider toggleProvider
     */
    #[DataProvider('toggleProvider')]
    public function testToggleParsing($value, bool $expected): void
    {
        $settings = self::validSettings();
        $settings[RecaptchaV3Config::SETTING_CAPTCHA_ON_LOGIN] = $value;
        $config = RecaptchaV3Config::fromArray($settings);
        $this->assertSame($expected, $config->isProtected(RecaptchaV3Config::ACTION_LOGIN));
    }

    public static function thresholdProvider(): array
    {
        return [
            'default' => [0.5, 0.5],
            'float' => [0.7, 0.7],
            'numeric string' => ['0.7', 0.7],
            'int zero' => [0, 0.0],
            'int one' => [1, 1.0],
            'small' => [0.15, 0.15],
            'non numeric' => ['abc', 0.5],
            'negative' => [-0.1, 0.5],
            'above one' => [1.01, 0.5],
            'empty string' => ['', 0.5],
            'null' => [null, 0.5],
            'numeric prefix' => ['0.5abc', 0.5],
            'NAN' => [NAN, 0.5],
            'INF' => [INF, 0.5],
        ];
    }

    /**
     * @dataProvider thresholdProvider
     */
    #[DataProvider('thresholdProvider')]
    public function testThresholdParsing($value, float $expected): void
    {
        $settings = self::validSettings();
        $settings[RecaptchaV3Config::SETTING_SCORE_THRESHOLD] = $value;
        $config = RecaptchaV3Config::fromArray($settings);
        $this->assertSame($expected, $config->getThreshold());
    }

    public static function perActionProvider(): array
    {
        return [
            'login off' => [RecaptchaV3Config::SETTING_CAPTCHA_ON_LOGIN, RecaptchaV3Config::ACTION_LOGIN],
            'register off' => [RecaptchaV3Config::SETTING_CAPTCHA_ON_REGISTER, RecaptchaV3Config::ACTION_REGISTER],
            'lost password off' => [RecaptchaV3Config::SETTING_CAPTCHA_ON_LOST_PASSWORD, RecaptchaV3Config::ACTION_LOST_PASSWORD],
        ];
    }

    /**
     * @dataProvider perActionProvider
     */
    #[DataProvider('perActionProvider')]
    public function testIsProtectedPerAction(string $setting, string $disabledAction): void
    {
        $config = self::makeConfig([$setting => false]);
        foreach (self::ALL_ACTIONS as $action) {
            $this->assertSame($action !== $disabledAction, $config->isProtected($action), $action);
        }
    }

    public function testMissingToggleMeansOff(): void
    {
        $config = self::makeConfig([RecaptchaV3Config::SETTING_CAPTCHA_ON_LOST_PASSWORD => null]);
        $this->assertFalse($config->isProtected(RecaptchaV3Config::ACTION_LOST_PASSWORD));
    }

    public function testIsProtectedUnknownAction(): void
    {
        $config = self::makeConfig();
        $this->assertFalse($config->isProtected('submit'));
        $this->assertFalse($config->isProtected(''));
    }

    public function testEnforceHostnameParsing(): void
    {
        $this->assertTrue(self::makeConfig([RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME => true])->enforcesHostname());
        $this->assertFalse(self::makeConfig()->enforcesHostname());
    }

    public function testFromPluginReadsSiteContextSettings(): void
    {
        $plugin = $this->mockPlugin(self::validSettings());
        $plugin->expects($this->exactly(count(RecaptchaV3Config::SETTING_NAMES)))->method('getSetting');
        $config = $this->withCoreCaptchas([], fn () => RecaptchaV3Config::fromPlugin($plugin));
        $this->assertTrue($config->isActive());
    }

    /**
     * @dataProvider coreCaptchaProvider
     */
    #[DataProvider('coreCaptchaProvider')]
    public function testFromPluginReadsCoreCaptchaSwitches(array $coreCaptchas): void
    {
        $plugin = $this->mockPlugin(self::validSettings());
        $config = $this->withCoreCaptchas($coreCaptchas, fn () => RecaptchaV3Config::fromPlugin($plugin));
        $this->assertSame($coreCaptchas, $config->getEnabledCoreCaptchas());
        $this->assertFalse($config->isActive());
    }

    public function testFromPluginActiveWhenNoCoreCaptchaIsOn(): void
    {
        $plugin = $this->mockPlugin(self::validSettings());
        $config = $this->withCoreCaptchas([], fn () => RecaptchaV3Config::fromPlugin($plugin));
        $this->assertSame([], $config->getEnabledCoreCaptchas());
        $this->assertTrue($config->isActive());
    }

    private function mockPlugin(array $settings): RecaptchaV3Plugin
    {
        $plugin = $this->createMock(RecaptchaV3Plugin::class);
        $plugin->method('getSettingsContextId')->willReturn(null);
        $plugin->method('getSetting')->willReturnCallback(function ($contextId, $name) use ($settings) {
            $this->assertNull($contextId);
            return $settings[$name] ?? null;
        });
        return $plugin;
    }
}
