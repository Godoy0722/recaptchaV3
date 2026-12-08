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

import('plugins.generic.recaptchaV3.classes.RecaptchaV3Config');

trait ConfigFixture {
	/**
	 * Valid plugin settings. A null override removes the key.
	 */
	protected static function validSettings(array $overrides = []): array {
		$settings = array_merge([
			RecaptchaV3Config::SETTING_SITE_KEY => 'site-key',
			RecaptchaV3Config::SETTING_SECRET_KEY => 'secret-key',
			RecaptchaV3Config::SETTING_SCORE_THRESHOLD => 0.5,
			RecaptchaV3Config::SETTING_CAPTCHA_ON_LOGIN => true,
			RecaptchaV3Config::SETTING_CAPTCHA_ON_REGISTER => true,
			RecaptchaV3Config::SETTING_CAPTCHA_ON_LOST_PASSWORD => true,
			RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME => false,
		], $overrides);
		return array_filter($settings, function ($value) {
			return $value !== null;
		});
	}

	protected static function makeConfig(array $overrides = [], bool $coreV2Enabled = false): RecaptchaV3Config {
		return RecaptchaV3Config::fromArray(static::validSettings($overrides), $coreV2Enabled);
	}

	/**
	 * Give the test locale (PKP's mock AppLocale, which ignores registered
	 * locale files) the plugin's English messages. The mock does not fill in
	 * {$params}, so messages with parameters keep their placeholders.
	 */
	protected static function loadPluginTranslations(): void {
		$po = file_get_contents(dirname(__DIR__) . '/locale/en_US/locale.po');
		preg_match_all('/^msgid "(.+)"\nmsgstr ((?:".*"\n?)+)/m', $po, $matches, PREG_SET_ORDER);
		$translations = [];
		foreach ($matches as $match) {
			preg_match_all('/"(.*)"/', $match[2], $parts);
			$translations[$match[1]] = stripcslashes(implode('', $parts[1]));
		}
		AppLocale::setTranslations($translations);
	}

	/**
	 * Run $callback with [captcha] recaptcha set in memory only, then restore it.
	 * Nothing is written to config.inc.php.
	 */
	protected function withCoreRecaptcha(bool $enabled, callable $callback) {
		$data = &Config::getData();
		$hadSection = isset($data['captcha']);
		$hadKey = $hadSection && array_key_exists('recaptcha', $data['captcha']);
		$old = $hadKey ? $data['captcha']['recaptcha'] : null;
		$data['captcha']['recaptcha'] = $enabled;
		try {
			return $callback();
		} finally {
			if ($hadKey) {
				$data['captcha']['recaptcha'] = $old;
			} elseif ($hadSection) {
				unset($data['captcha']['recaptcha']);
			} else {
				unset($data['captcha']);
			}
		}
	}
}
