<?php

/**
 * @file plugins/generic/recaptchaV3/classes/RecaptchaV3Config.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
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
    private bool $coreV2Enabled;
    /** @var array<string,bool> keyed by action */
    private array $protectionByAction = [];

    private function __construct(array $settings, bool $coreV2Enabled)
    {
        $this->siteKey = self::parseString($settings[self::SETTING_SITE_KEY] ?? null);
        $this->secretKey = self::parseString($settings[self::SETTING_SECRET_KEY] ?? null);
        $this->threshold = self::parseThreshold($settings[self::SETTING_SCORE_THRESHOLD] ?? null);
        $this->enforceHostname = self::parseBool($settings[self::SETTING_ENFORCE_HOSTNAME] ?? null);
        $this->coreV2Enabled = $coreV2Enabled;
        foreach (self::ACTION_SETTINGS as $action => $setting) {
            $this->protectionByAction[$action] = self::parseBool($settings[$setting] ?? null);
        }
    }

    /**
     * @param array $settings setting name => stored value
     * @param bool $coreV2Enabled whether [captcha] recaptcha is on in config.inc.php
     */
    public static function fromArray(array $settings, bool $coreV2Enabled): self
    {
        return new self($settings, $coreV2Enabled);
    }

    /**
     * Read the plugin's stored settings and whether the built-in v2 is on.
     */
    public static function fromPlugin(RecaptchaV3Plugin $plugin): self
    {
        $contextId = $plugin->getSettingsContextId();
        $settings = [];
        foreach (self::SETTING_NAMES as $name) {
            $settings[$name] = $plugin->getSetting($contextId, $name);
        }
        return new self($settings, (bool) Config::getVar('captcha', 'recaptcha'));
    }

    public function isActive(): bool
    {
        return !$this->coreV2Enabled && $this->siteKey !== '' && $this->secretKey !== '';
    }

    public function isCoreV2Enabled(): bool
    {
        return $this->coreV2Enabled;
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
