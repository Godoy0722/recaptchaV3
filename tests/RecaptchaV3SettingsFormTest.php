<?php

/**
 * @file plugins/generic/recaptchaV3/tests/RecaptchaV3SettingsFormTest.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3SettingsFormTest
 *
 * @brief Tests for the site admin settings form.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3KeyCheck;
use APP\plugins\generic\recaptchaV3\RecaptchaV3Plugin;
use APP\plugins\generic\recaptchaV3\RecaptchaV3SettingsForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PKP\facades\Locale;
use PKP\tests\PKPTestCase;

/**
 * @covers \APP\plugins\generic\recaptchaV3\RecaptchaV3SettingsForm
 */
#[CoversClass(RecaptchaV3SettingsForm::class)]
class RecaptchaV3SettingsFormTest extends PKPTestCase
{
    use ConfigFixture;

    /** @var array setting name => stored value */
    private array $stored = [];

    /** @var array[] recorded updateSetting calls: [name, value, type] */
    private array $updates = [];

    /** @var RecaptchaV3Plugin&MockObject */
    private $plugin;

    private $request;

    /** @var RecaptchaV3KeyCheck&MockObject */
    private $keyCheck;

    /** @var array[] recorded key checks: [siteKey, secretKey, token, clientError] */
    private array $keyChecks = [];

    /** Locale key the key check returns, or null when the keys work. */
    private ?string $keyCheckProblem = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stored = [];
        $this->updates = [];
        $this->request = $this->mockRequest();
        $this->plugin = $this->createMock(RecaptchaV3Plugin::class);
        $this->plugin->method('getSettingsContextId')->willReturn(0);
        $this->plugin->method('getName')->willReturn('recaptchav3plugin');
        $this->plugin->method('getSetting')->willReturnCallback(fn ($contextId, $name) => $this->stored[$name] ?? null);
        $this->plugin->method('updateSetting')->willReturnCallback(function ($contextId, $name, $value, $type = null) {
            $this->assertSame(0, $contextId);
            $this->stored[$name] = $value;
            $this->updates[] = [$name, $value, $type];
        });
        // The plugin's own messages, as when the plugin is registered.
        Locale::registerPath(dirname(__DIR__) . '/locale');
        $this->keyChecks = [];
        $this->keyCheckProblem = null;
        $this->keyCheck = $this->createMock(RecaptchaV3KeyCheck::class);
        $this->keyCheck->method('check')->willReturnCallback(function ($siteKey, $secretKey, $token, $clientError) {
            $this->keyChecks[] = [$siteKey, $secretKey, $token, $clientError];
            return $this->keyCheckProblem;
        });
        $this->plugin->method('getKeyCheck')->willReturn($this->keyCheck);
        // The real template file, so fetch() renders what admins see.
        $this->plugin->method('getTemplateResource')->willReturn('file:' . dirname(__DIR__) . '/templates/settingsForm.tpl');
    }

    protected function tearDown(): void
    {
        unset($_POST['csrfToken']);
        $_POST = [];
        parent::tearDown();
    }

    public function testInitDataDefaultsOnFirstOpen(): void
    {
        $form = $this->makeForm();
        $form->initData();
        $this->assertSame('', $form->getData('siteKey'));
        $this->assertSame('', $form->getData('secretKey'));
        $this->assertSame(0.5, $form->getData('scoreThreshold'));
        $this->assertTrue($form->getData('captchaOnLogin'));
        $this->assertTrue($form->getData('captchaOnRegister'));
        $this->assertTrue($form->getData('captchaOnLostPassword'));
        $this->assertFalse($form->getData('enforceHostname'));
    }

    public function testInitDataLoadsStoredValues(): void
    {
        $this->stored = ['siteKey' => 'k', 'scoreThreshold' => 0.7, 'captchaOnLogin' => false, 'enforceHostname' => true];
        $form = $this->makeForm();
        $form->initData();
        $this->assertSame('k', $form->getData('siteKey'));
        $this->assertSame(0.7, $form->getData('scoreThreshold'));
        $this->assertFalse($form->getData('captchaOnLogin'));
        $this->assertTrue($form->getData('captchaOnRegister'));
        $this->assertTrue($form->getData('enforceHostname'));
    }

    public function testInitDataNeverExposesSecret(): void
    {
        $this->stored = ['secretKey' => 's3cret'];
        $form = $this->makeForm();
        $form->initData();
        $this->assertSame('', $form->getData('secretKey'));
    }

    public function testValidWithAllFields(): void
    {
        $form = $this->postedForm($this->validPostData());
        $this->assertTrue($form->validate(false), print_r($form->getErrorsArray(), true));
    }

    public static function blankProvider(): array
    {
        return ['empty' => [''], 'whitespace' => ['   ']];
    }

    /**
     * @dataProvider blankProvider
     */
    #[DataProvider('blankProvider')]
    public function testSiteKeyRequired(string $siteKey): void
    {
        $form = $this->postedForm($this->validPostData(['siteKey' => $siteKey]));
        $this->assertFalse($form->validate(false));
        $this->assertSame(['siteKey'], array_keys($form->getErrorsArray()));
    }

    public function testSecretRequiredWhenNoneStored(): void
    {
        $form = $this->postedForm($this->validPostData(['secretKey' => '']));
        $this->assertFalse($form->validate(false));
        $this->assertSame(['secretKey'], array_keys($form->getErrorsArray()));
    }

    public function testSecretOptionalWhenAlreadyStored(): void
    {
        $this->stored = ['secretKey' => 's3cret'];
        $form = $this->postedForm($this->validPostData(['secretKey' => '']));
        $this->assertTrue($form->validate(false), print_r($form->getErrorsArray(), true));
    }

    public static function thresholdProvider(): array
    {
        return [
            'zero' => ['0', true],
            'half' => ['0.5', true],
            'one' => ['1', true],
            'padded' => [' 0.3 ', true],
            'empty' => ['', false],
            'text' => ['abc', false],
            'negative' => ['-0.1', false],
            'above one' => ['1.5', false],
            'numeric prefix' => ['0.5abc', false],
            'NaN' => ['NaN', false],
            'exponent' => ['1e3', false],
        ];
    }

    /**
     * @dataProvider thresholdProvider
     */
    #[DataProvider('thresholdProvider')]
    public function testThresholdValidation(string $threshold, bool $valid): void
    {
        $form = $this->postedForm($this->validPostData(['scoreThreshold' => $threshold]));
        $this->assertSame($valid, $form->validate(false));
        if (!$valid) {
            $this->assertSame(['scoreThreshold'], array_keys($form->getErrorsArray()));
        }
    }

    public function testValidateChecksTheTypedKeys(): void
    {
        $form = $this->postedForm($this->validPostData(['siteKey' => ' k ', 'secretKey' => ' s ', 'keyCheckToken' => 'tok', 'keyCheckError' => '']));
        $this->assertTrue($form->validate(false));
        $this->assertSame([['k', 's', 'tok', '']], $this->keyChecks);
    }

    public function testValidateChecksWithTheSavedSecretWhenFieldEmpty(): void
    {
        $this->stored = ['secretKey' => 'saved'];
        $form = $this->postedForm($this->validPostData(['secretKey' => '', 'keyCheckError' => 'invalid-site-key']));
        $form->validate(false);
        $this->assertSame([['site-key', 'saved', null, 'invalid-site-key']], $this->keyChecks);
    }

    public function testKeyCheckSkippedWhenOtherChecksFail(): void
    {
        $form = $this->postedForm($this->validPostData(['scoreThreshold' => 'abc']));
        $this->assertFalse($form->validate(false));
        $this->assertSame([], $this->keyChecks);
    }

    public static function keyCheckProblemProvider(): array
    {
        return [
            'site key refused' => ['siteKeyRefused', 'siteKey'],
            'v2 keys' => ['v2Keys', 'siteKey'],
            'domain missing' => ['domain', 'siteKey'],
            'secret rejected' => ['secretRejected', 'secretKey'],
            'browser could not reach Google' => ['browserUnreachable', 'keyCheck'],
            'server could not reach Google' => ['serverUnreachable', 'keyCheck'],
            'expired' => ['expired', 'keyCheck'],
        ];
    }

    /**
     * @dataProvider keyCheckProblemProvider
     */
    #[DataProvider('keyCheckProblemProvider')]
    public function testKeyCheckProblemRefusesTheSave(string $problem, string $field): void
    {
        $this->keyCheckProblem = $problem;
        $form = $this->postedForm($this->validPostData());
        $this->assertFalse($form->validate(false));
        $errors = $form->getErrorsArray();
        $this->assertSame([$field], array_keys($errors));
        $this->assertStringNotContainsString('##', $errors[$field], 'message is translated');
    }

    public function testDomainProblemNamesTheHostname(): void
    {
        $this->keyCheckProblem = 'domain';
        $form = $this->postedForm($this->validPostData());
        $form->validate(false);
        $host = $this->request->getServerHost(null, false);
        $this->assertStringContainsString($host, $form->getErrorsArray()['siteKey']);
    }

    public function testFetchAddsTheKeyCheckFieldsScriptAndFrame(): void
    {
        $html = $this->withCoreRecaptcha(false, fn () => $this->fetchForm());
        $this->assertMatchesRegularExpression('/<input[^>]*type="hidden"[^>]*name="keyCheckToken"|<input[^>]*name="keyCheckToken"[^>]*type="hidden"/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*type="hidden"[^>]*name="keyCheckError"|<input[^>]*name="keyCheckError"[^>]*type="hidden"/', $html);
        $this->assertStringContainsString('js/recaptchaV3KeyCheck.js', $html);
        $this->assertStringContainsString('js/keyCheckFrame.html', $html);
        $this->assertStringContainsString('"action":"admin_settings"', $html);
    }

    public function testRejectsGetRequest(): void
    {
        $form = $this->postedForm($this->validPostData());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assertFalse($form->validate(false));
    }

    public function testRejectsMissingCsrf(): void
    {
        $form = $this->postedForm($this->validPostData(), false);
        $this->assertFalse($form->validate(false));
    }

    public function testExecuteSavesAllSettingsWithTypes(): void
    {
        $data = $this->validPostData(['siteKey' => 'k', 'secretKey' => 's', 'scoreThreshold' => '0.7', 'enforceHostname' => null]);
        unset($data['captchaOnRegister'], $data['enforceHostname']);
        $form = $this->postedForm($data);
        $this->assertTrue($form->validate(false));
        $form->execute();
        $this->assertSame([
            ['siteKey', 'k', 'string'],
            ['secretKey', 's', 'string'],
            ['scoreThreshold', 0.7, 'float'],
            ['captchaOnLogin', true, 'bool'],
            ['captchaOnRegister', false, 'bool'],
            ['captchaOnLostPassword', true, 'bool'],
            ['enforceHostname', false, 'bool'],
        ], $this->updates);
    }

    public function testExecuteTrimsKeys(): void
    {
        $form = $this->makeForm();
        $form->setData('siteKey', '  k  ');
        $form->setData('secretKey', '  s  ');
        $form->setData('scoreThreshold', '0.5');
        $form->execute();
        $this->assertSame('k', $this->stored['siteKey']);
        $this->assertSame('s', $this->stored['secretKey']);
    }

    public function testExecuteKeepsSecretWhenFieldEmpty(): void
    {
        $this->stored = ['secretKey' => 'old'];
        $form = $this->postedForm($this->validPostData(['secretKey' => '']));
        $this->assertTrue($form->validate(false));
        $form->execute();
        $this->assertNotContains('secretKey', array_column($this->updates, 0));
        $this->assertSame('old', $this->stored['secretKey']);
    }

    public function testExecuteReplacesSecretWhenProvided(): void
    {
        $this->stored = ['secretKey' => 'old'];
        $form = $this->postedForm($this->validPostData(['secretKey' => 'new']));
        $this->assertTrue($form->validate(false));
        $form->execute();
        $this->assertSame('new', $this->stored['secretKey']);
    }

    public function testExecuteResetsPluginConfigCache(): void
    {
        $this->plugin->expects($this->once())->method('resetConfig');
        $form = $this->postedForm($this->validPostData());
        $form->execute();
    }

    public function testFetchShowsCoreV2Warning(): void
    {
        $html = $this->withCoreRecaptcha(true, fn () => $this->fetchForm());
        $this->assertStringContainsString(
            htmlspecialchars(__('plugins.generic.recaptchaV3.settings.coreRecaptchaEnabled'), ENT_QUOTES),
            $html
        );
    }

    public function testFetchHidesCoreV2WarningWhenOff(): void
    {
        $html = $this->withCoreRecaptcha(false, fn () => $this->fetchForm());
        $this->assertStringNotContainsString(
            htmlspecialchars(__('plugins.generic.recaptchaV3.settings.coreRecaptchaEnabled'), ENT_QUOTES),
            $html
        );
    }

    public function testFetchAlwaysExplainsTheConfigRequirement(): void
    {
        $requirement = htmlspecialchars(__('plugins.generic.recaptchaV3.settings.coreRecaptchaRequirement'), ENT_QUOTES);
        $this->assertStringNotContainsString('##', $requirement);
        foreach ([false, true] as $coreV2) {
            $html = $this->withCoreRecaptcha($coreV2, fn () => $this->fetchForm());
            $this->assertStringContainsString($requirement, $html);
            // At the top, before the fields.
            $this->assertLessThan(strpos($html, 'name="siteKey"'), strpos($html, $requirement));
        }
    }

    public function testFetchDisablesSaveWhileCoreV2On(): void
    {
        $html = $this->withCoreRecaptcha(true, fn () => $this->fetchForm());
        $this->assertMatchesRegularExpression('/<button[^>]*type="submit"[^>]*disabled="disabled"/', $html);
    }

    public function testFetchEnablesSaveWhileCoreV2Off(): void
    {
        $html = $this->withCoreRecaptcha(false, fn () => $this->fetchForm());
        $this->assertMatchesRegularExpression('/<button[^>]*type="submit"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*type="submit"[^>]*disabled/', $html);
    }

    public function testSaveRefusedWhileCoreV2On(): void
    {
        $form = $this->postedForm($this->validPostData());
        $valid = $this->withCoreRecaptcha(true, fn () => $form->validate(false));
        $this->assertFalse($valid);
        $this->assertSame(['coreRecaptcha'], array_keys($form->getErrorsArray()));
        $this->assertSame(__('plugins.generic.recaptchaV3.settings.coreRecaptchaSaveBlocked'), $form->getErrorsArray()['coreRecaptcha']);
        $this->assertSame([], $this->keyChecks, 'keys are not checked');
    }

    public function testFetchSecretFieldIsPasswordAndEmpty(): void
    {
        $this->stored = ['siteKey' => 'k', 'secretKey' => 's3cret-value'];
        $html = $this->withCoreRecaptcha(false, fn () => $this->fetchForm());
        $this->assertMatchesRegularExpression('/<input[^>]*type="password"[^>]*name="secretKey"|<input[^>]*name="secretKey"[^>]*type="password"/', $html);
        $this->assertStringNotContainsString('s3cret-value', $html);
        $this->assertStringContainsString(__('plugins.generic.recaptchaV3.settings.secretKey.saved'), $html);
    }

    public function testFetchAfterFailedSaveShowsErrors(): void
    {
        $form = $this->postedForm($this->validPostData(['siteKey' => '', 'scoreThreshold' => '0,5']));
        $this->assertFalse($form->validate(false));
        $html = $this->withCoreRecaptcha(false, fn () => $form->fetch($this->request));
        $this->assertStringContainsString(__('plugins.generic.recaptchaV3.settings.siteKeyRequired'), $html);
        $this->assertStringContainsString(__('plugins.generic.recaptchaV3.settings.scoreThresholdInvalid'), $html);
    }

    private function makeForm(): RecaptchaV3SettingsForm
    {
        return new RecaptchaV3SettingsForm($this->plugin);
    }

    private function validPostData(array $overrides = []): array
    {
        return array_merge([
            'siteKey' => 'site-key',
            'secretKey' => 'secret-key',
            'scoreThreshold' => '0.5',
            'captchaOnLogin' => '1',
            'captchaOnRegister' => '1',
            'captchaOnLostPassword' => '1',
            'enforceHostname' => '',
        ], $overrides);
    }

    /**
     * Simulate a POST of $data (with a valid CSRF token) and read it into a new form.
     */
    private function postedForm(array $data, bool $withCsrf = true): RecaptchaV3SettingsForm
    {
        $this->request = $this->mockRequest();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $data;
        if ($withCsrf) {
            $_POST['csrfToken'] = $this->request->getSession()->getCSRFToken();
        }
        $form = $this->makeForm();
        $form->readInputData();
        return $form;
    }

    private function fetchForm(): string
    {
        $form = $this->makeForm();
        $form->initData();
        return $form->fetch($this->request);
    }
}
