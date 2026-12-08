<?php

/**
 * @file plugins/generic/recaptchaV3/tests/ConfigFixture.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @trait ConfigFixture
 *
 * @brief Shared plugin settings fixture for the reCAPTCHA v3 tests.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config;
use PKP\config\Config;

trait ConfigFixture
{
    /**
     * Valid plugin settings. A null override removes the key.
     */
    protected static function validSettings(array $overrides = []): array
    {
        $settings = array_merge([
            RecaptchaV3Config::SETTING_SITE_KEY => 'site-key',
            RecaptchaV3Config::SETTING_SECRET_KEY => 'secret-key',
            RecaptchaV3Config::SETTING_SCORE_THRESHOLD => 0.5,
            RecaptchaV3Config::SETTING_CAPTCHA_ON_LOGIN => true,
            RecaptchaV3Config::SETTING_CAPTCHA_ON_REGISTER => true,
            RecaptchaV3Config::SETTING_CAPTCHA_ON_LOST_PASSWORD => true,
            RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME => false,
        ], $overrides);
        return array_filter($settings, fn ($value) => $value !== null);
    }

    /**
     * @param string[] $enabledCoreCaptchas core [captcha] switches that are on
     */
    protected static function makeConfig(array $overrides = [], array $enabledCoreCaptchas = []): RecaptchaV3Config
    {
        return RecaptchaV3Config::fromArray(static::validSettings($overrides), $enabledCoreCaptchas);
    }

    /**
     * Run $callback with the core captchas in $enabled on and the others off,
     * in memory only, then restore the [captcha] section. Nothing is written
     * to config.inc.php.
     *
     * @param string[] $enabled e.g. ['recaptcha'], ['altcha'] or []
     */
    protected function withCoreCaptchas(array $enabled, callable $callback)
    {
        $data = &Config::getData();
        $hadSection = array_key_exists('captcha', $data);
        $old = $hadSection ? $data['captcha'] : null;
        foreach (RecaptchaV3Config::CORE_CAPTCHAS as $name) {
            $data['captcha'][$name] = in_array($name, $enabled, true);
        }
        try {
            return $callback();
        } finally {
            if ($hadSection) {
                $data['captcha'] = $old;
            } else {
                unset($data['captcha']);
            }
        }
    }

    /** Each core captcha on its own, and both together. */
    public static function coreCaptchaProvider(): array
    {
        return [
            'reCAPTCHA v2' => [['recaptcha']],
            'ALTCHA' => [['altcha']],
            'both' => [['recaptcha', 'altcha']],
        ];
    }
}
