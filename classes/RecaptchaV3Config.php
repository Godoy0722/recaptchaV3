<?php

/**
 * @file plugins/generic/recaptchaV3/classes/RecaptchaV3Config.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3Config
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Read-only, validated plugin settings.
 */

namespace APP\plugins\generic\recaptchaV3\classes;

use APP\plugins\generic\recaptchaV3\RecaptchaV3Plugin;
use PKP\config\Config;

final class RecaptchaV3Config
{
    public const ACTION_LOGIN = 'login';
    public const ACTION_REGISTER = 'register';
    public const ACTION_LOST_PASSWORD = 'lost_password';

    public const DEFAULT_THRESHOLD = 0.5;

    /**
     * Core captchas that cannot run together with this plugin: the switches
     * of the [captcha] section of config.inc.php (reCAPTCHA v2 and ALTCHA).
     */
    public const CORE_CAPTCHAS = ['recaptcha', 'altcha'];

    public const SETTING_SITE_KEY = 'siteKey';
    public const SETTING_SECRET_KEY = 'secretKey';
    public const SETTING_SCORE_THRESHOLD = 'scoreThreshold';
    public const SETTING_CAPTCHA_ON_LOGIN = 'captchaOnLogin';
    public const SETTING_CAPTCHA_ON_REGISTER = 'captchaOnRegister';
    public const SETTING_CAPTCHA_ON_LOST_PASSWORD = 'captchaOnLostPassword';
    public const SETTING_ENFORCE_HOSTNAME = 'enforceHostname';

    public const SETTING_NAMES = [
        self::SETTING_SITE_KEY,
        self::SETTING_SECRET_KEY,
        self::SETTING_SCORE_THRESHOLD,
        self::SETTING_CAPTCHA_ON_LOGIN,
        self::SETTING_CAPTCHA_ON_REGISTER,
        self::SETTING_CAPTCHA_ON_LOST_PASSWORD,
        self::SETTING_ENFORCE_HOSTNAME,
    ];

    /** The setting that turns on the protection of each action. */
    private const ACTION_SETTINGS = [
        self::ACTION_LOGIN => self::SETTING_CAPTCHA_ON_LOGIN,
        self::ACTION_REGISTER => self::SETTING_CAPTCHA_ON_REGISTER,
        self::ACTION_LOST_PASSWORD => self::SETTING_CAPTCHA_ON_LOST_PASSWORD,
    ];

    private string $siteKey;
    private string $secretKey;
    private float $threshold;
    private bool $enforceHostname;
    /** @var string[] the CORE_CAPTCHAS that are on */
    private array $enabledCoreCaptchas;
    /** @var array<string,bool> keyed by action */
    private array $protectionByAction = [];

    private function __construct(array $settings, array $enabledCoreCaptchas)
    {
        $this->siteKey = self::parseString($settings[self::SETTING_SITE_KEY] ?? null);
        $this->secretKey = self::parseString($settings[self::SETTING_SECRET_KEY] ?? null);
        $this->threshold = self::parseThreshold($settings[self::SETTING_SCORE_THRESHOLD] ?? null);
        $this->enforceHostname = self::parseBool($settings[self::SETTING_ENFORCE_HOSTNAME] ?? null);
        $this->enabledCoreCaptchas = array_values($enabledCoreCaptchas);
        foreach (self::ACTION_SETTINGS as $action => $setting) {
            $this->protectionByAction[$action] = self::parseBool($settings[$setting] ?? null);
        }
    }

    /**
     * @param array $settings setting name => stored value
     * @param string[] $enabledCoreCaptchas the CORE_CAPTCHAS that are on
     */
    public static function fromArray(array $settings, array $enabledCoreCaptchas = []): self
    {
        return new self($settings, $enabledCoreCaptchas);
    }

    /**
     * The core captchas turned on in config.inc.php. Read-only, and the only
     * config.inc.php values the plugin reads.
     *
     * @return string[] a subset of CORE_CAPTCHAS
     */
    public static function readEnabledCoreCaptchas(): array
    {
        return array_values(array_filter(self::CORE_CAPTCHAS, fn ($name) => (bool) Config::getVar('captcha', $name)));
    }

    /**
     * Read the plugin's stored settings and the core captchas that are on.
     */
    public static function fromPlugin(RecaptchaV3Plugin $plugin): self
    {
        $contextId = $plugin->getSettingsContextId();
        $settings = [];
        foreach (self::SETTING_NAMES as $name) {
            $settings[$name] = $plugin->getSetting($contextId, $name);
        }
        return new self($settings, self::readEnabledCoreCaptchas());
    }

    public function isActive(): bool
    {
        return !$this->enabledCoreCaptchas && $this->siteKey !== '' && $this->secretKey !== '';
    }

    /**
     * @return string[] the CORE_CAPTCHAS that are on; the plugin is inactive while any is
     */
    public function getEnabledCoreCaptchas(): array
    {
        return $this->enabledCoreCaptchas;
    }

    public function isProtected(string $action): bool
    {
        return $this->isActive() && ($this->protectionByAction[$action] ?? false);
    }

    public function getSiteKey(): string
    {
        return $this->siteKey;
    }

    public function getSecretKey(): string
    {
        return $this->secretKey;
    }

    public function getThreshold(): float
    {
        return $this->threshold;
    }

    public function enforcesHostname(): bool
    {
        return $this->enforceHostname;
    }

    private static function parseString($value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * Only the values the settings DAO returns for a true bool setting count as on.
     */
    private static function parseBool($value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private static function parseThreshold($value): float
    {
        if (!is_numeric($value)) {
            return self::DEFAULT_THRESHOLD;
        }
        $threshold = (float) $value;
        if (!is_finite($threshold) || $threshold < 0 || $threshold > 1) {
            return self::DEFAULT_THRESHOLD;
        }
        return $threshold;
    }
}
