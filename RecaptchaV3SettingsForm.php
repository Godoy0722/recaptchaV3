<?php

/**
 * @file plugins/generic/recaptchaV3/RecaptchaV3SettingsForm.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3SettingsForm
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Site administrator form for the reCAPTCHA v3 plugin settings.
 */

namespace APP\plugins\generic\recaptchaV3;

use APP\core\Application;
use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config;
use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3KeyCheck;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidator;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorCustom;
use PKP\form\validation\FormValidatorPost;

class RecaptchaV3SettingsForm extends Form
{
    private const TOGGLES = [
        RecaptchaV3Config::SETTING_CAPTCHA_ON_LOGIN,
        RecaptchaV3Config::SETTING_CAPTCHA_ON_REGISTER,
        RecaptchaV3Config::SETTING_CAPTCHA_ON_LOST_PASSWORD,
    ];

    /** The field each key check problem is shown on; the others are shown on the whole form. */
    private const KEY_CHECK_PROBLEM_FIELDS = [
        RecaptchaV3KeyCheck::PROBLEM_SITE_KEY_REFUSED => RecaptchaV3Config::SETTING_SITE_KEY,
        RecaptchaV3KeyCheck::PROBLEM_V2_KEYS => RecaptchaV3Config::SETTING_SITE_KEY,
        RecaptchaV3KeyCheck::PROBLEM_DOMAIN => RecaptchaV3Config::SETTING_SITE_KEY,
        RecaptchaV3KeyCheck::PROBLEM_SECRET_REJECTED => RecaptchaV3Config::SETTING_SECRET_KEY,
    ];

    private RecaptchaV3Plugin $plugin;

    public function __construct(RecaptchaV3Plugin $plugin)
    {
        $this->plugin = $plugin;
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $this->addCheck(new FormValidator($this, RecaptchaV3Config::SETTING_SITE_KEY, FormValidator::FORM_VALIDATOR_REQUIRED_VALUE, 'plugins.generic.recaptchaV3.settings.siteKeyRequired'));
        // Once a secret is saved, an empty field means "keep the saved secret".
        if (!$this->hasStoredSecret()) {
            $this->addCheck(new FormValidator($this, RecaptchaV3Config::SETTING_SECRET_KEY, FormValidator::FORM_VALIDATOR_REQUIRED_VALUE, 'plugins.generic.recaptchaV3.settings.secretKeyRequired'));
        }
        $this->addCheck(new FormValidatorCustom(
            $this,
            RecaptchaV3Config::SETTING_SCORE_THRESHOLD,
            FormValidator::FORM_VALIDATOR_REQUIRED_VALUE,
            'plugins.generic.recaptchaV3.settings.scoreThresholdInvalid',
            fn ($value) => self::isValidThreshold($value)
        ));
        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    /**
     * @copydoc Form::initData()
     */
    public function initData()
    {
        $this->_data = [
            RecaptchaV3Config::SETTING_SITE_KEY => (string) $this->getStored(RecaptchaV3Config::SETTING_SITE_KEY),
            // The secret is never sent back to the browser.
            RecaptchaV3Config::SETTING_SECRET_KEY => '',
            RecaptchaV3Config::SETTING_SCORE_THRESHOLD => $this->getStored(RecaptchaV3Config::SETTING_SCORE_THRESHOLD) ?? RecaptchaV3Config::DEFAULT_THRESHOLD,
            RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME => (bool) $this->getStored(RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME),
        ];
        foreach (self::TOGGLES as $toggle) {
            // Every form is protected until the settings are first saved.
            $this->_data[$toggle] = (bool) ($this->getStored($toggle) ?? true);
        }
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData()
    {
        $this->readUserVars([...RecaptchaV3Config::SETTING_NAMES, RecaptchaV3KeyCheck::TOKEN_FIELD, RecaptchaV3KeyCheck::ERROR_FIELD]);
    }

    /**
     * @copydoc Form::validate()
     *
     * Nothing is saved while a core captcha (reCAPTCHA v2 or ALTCHA) is on,
     * or when Google does not accept the typed keys.
     */
    public function validate($callHooks = true)
    {
        if (!parent::validate($callHooks)) {
            return false;
        }
        $coreCaptchas = RecaptchaV3Config::readEnabledCoreCaptchas();
        if ($coreCaptchas) {
            $this->addError('coreCaptcha', __('plugins.generic.recaptchaV3.settings.coreCaptchaSaveBlocked', ['settings' => implode(', ', $coreCaptchas)]));
            return false;
        }

        $secret = trim((string) $this->getData(RecaptchaV3Config::SETTING_SECRET_KEY));
        if ($secret === '') {
            $secret = trim((string) $this->getStored(RecaptchaV3Config::SETTING_SECRET_KEY));
        }
        $request = Application::get()->getRequest();
        $problem = $this->plugin->getKeyCheck()->check(
            trim((string) $this->getData(RecaptchaV3Config::SETTING_SITE_KEY)),
            $secret,
            $this->getData(RecaptchaV3KeyCheck::TOKEN_FIELD),
            $this->getData(RecaptchaV3KeyCheck::ERROR_FIELD),
            $request->getRemoteAddr()
        );
        if ($problem === null) {
            return true;
        }

        $this->addError(
            self::KEY_CHECK_PROBLEM_FIELDS[$problem] ?? 'keyCheck',
            __('plugins.generic.recaptchaV3.settings.keyCheck.' . $problem, ['hostname' => $request->getServerHost(null, false)])
        );
        return false;
    }

    /**
     * @copydoc Form::fetch()
     *
     * @param null|mixed $template
     */
    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);

        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'secretKeySaved' => $this->hasStoredSecret(),
            'coreCaptchaWarnings' => array_map(
                fn ($name) => __('plugins.generic.recaptchaV3.settings.coreCaptchaEnabled.' . $name),
                RecaptchaV3Config::readEnabledCoreCaptchas()
            ),
            'keyCheckScriptUrl' => $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/js/recaptchaV3KeyCheck.js',
            'keyCheckConfig' => json_encode([
                // A path, not a full URL: the frame must have the same origin as the admin page.
                'frameUrl' => $request->getBasePath() . '/' . $this->plugin->getPluginPath() . '/js/keyCheckFrame.html',
                'apiUrl' => RecaptchaV3Plugin::API_URL,
                'action' => RecaptchaV3KeyCheck::ACTION,
                'tokenField' => RecaptchaV3KeyCheck::TOKEN_FIELD,
                'errorField' => RecaptchaV3KeyCheck::ERROR_FIELD,
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES),
        ]);

        return parent::fetch($request, $template, $display);
    }

    /**
     * @copydoc Form::execute()
     */
    public function execute(...$functionArgs)
    {
        $this->save(RecaptchaV3Config::SETTING_SITE_KEY, trim((string) $this->getData(RecaptchaV3Config::SETTING_SITE_KEY)), 'string');

        $secret = trim((string) $this->getData(RecaptchaV3Config::SETTING_SECRET_KEY));
        if ($secret !== '') {
            $this->save(RecaptchaV3Config::SETTING_SECRET_KEY, $secret, 'string');
        }

        $this->save(RecaptchaV3Config::SETTING_SCORE_THRESHOLD, (float) trim((string) $this->getData(RecaptchaV3Config::SETTING_SCORE_THRESHOLD)), 'float');

        foreach ([...self::TOGGLES, RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME] as $toggle) {
            // An unchecked checkbox is not posted, so it reads as false.
            $this->save($toggle, (bool) $this->getData($toggle), 'bool');
        }

        $this->plugin->resetConfig();
        parent::execute(...$functionArgs);
    }

    /**
     * A threshold must be a plain number from 0 to 1.
     */
    public static function isValidThreshold($value): bool
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return false;
        }

        $value = trim((string) $value);
        if (!is_numeric($value)) {
            return false;
        }

        $threshold = (float) $value;
        return is_finite($threshold) && $threshold >= 0 && $threshold <= 1;
    }

    private function hasStoredSecret(): bool
    {
        return trim((string) $this->getStored(RecaptchaV3Config::SETTING_SECRET_KEY)) !== '';
    }

    private function getStored(string $name)
    {
        return $this->plugin->getSetting($this->plugin->getSettingsContextId(), $name);
    }

    private function save(string $name, $value, string $type): void
    {
        $this->plugin->updateSetting($this->plugin->getSettingsContextId(), $name, $value, $type);
    }
}
