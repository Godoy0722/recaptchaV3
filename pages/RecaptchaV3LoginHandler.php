<?php

/**
 * @file plugins/generic/recaptchaV3/pages/RecaptchaV3LoginHandler.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3LoginHandler
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Core login handler that checks the reCAPTCHA v3 token before any
 *  password check (sign in) or account lookup (lost password).
 */

namespace APP\plugins\generic\recaptchaV3\pages;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config;
use APP\plugins\generic\recaptchaV3\RecaptchaV3Plugin;
use APP\template\TemplateManager;
use PKP\config\Config;
use PKP\pages\login\LoginHandler;

class RecaptchaV3LoginHandler extends LoginHandler
{
    /** Core error key; every language core ships already translates it. */
    public const ERROR_KEY = 'common.captcha.error.missing-input-response';

    private RecaptchaV3Plugin $plugin;

    public function __construct(RecaptchaV3Plugin $plugin)
    {
        $this->plugin = $plugin;
        parent::__construct();
    }

    /**
     * @copydoc LoginHandler::signIn()
     */
    public function signIn($args, $request)
    {
        if ($this->plugin->verifyRequest($request, RecaptchaV3Config::ACTION_LOGIN)->passed()) {
            return parent::signIn($args, $request);
        }

        // Same page and variables core shows after a failed login.
        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);

        $templateMgr->assign([
            'username' => $request->getUserVar('username'),
            'remember' => $request->getUserVar('remember'),
            'source' => $request->getUserVar('source'),
            'showRemember' => Config::getVar('general', 'session_lifetime') > 0,
            'error' => self::ERROR_KEY,
            'reason' => null,
        ]);

        $templateMgr->display('frontend/pages/userLogin.tpl');
    }

    /**
     * @copydoc LoginHandler::requestResetPassword()
     */
    public function requestResetPassword($args, $request)
    {
        if ($this->plugin->verifyRequest($request, RecaptchaV3Config::ACTION_LOST_PASSWORD)->passed()) {
            return parent::requestResetPassword($args, $request);
        }

        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);

        $templateMgr->assign([
            'error' => self::ERROR_KEY,
            'reason' => null,
        ]);

        $templateMgr->display('frontend/pages/userLostPassword.tpl');
    }
}
