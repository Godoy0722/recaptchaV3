<?php

/**
 * @file plugins/generic/recaptchaV3/pages/RecaptchaV3LoginHandler.inc.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3LoginHandler
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Core login handler that checks the reCAPTCHA v3 token before any
 *  password check (sign in) or account lookup (lost password).
 */

import('lib.pkp.pages.login.LoginHandler');
import('plugins.generic.recaptchaV3.classes.RecaptchaV3Config');

class RecaptchaV3LoginHandler extends LoginHandler {
	/** Core error key; every language core ships already translates it. */
	public const ERROR_KEY = 'common.captcha.error.missing-input-response';

	/** @var RecaptchaV3Plugin */
	private $plugin;

	/**
	 * The page router creates the handler from HANDLER_CLASS, so the plugin is
	 * taken from the registry, where it is registered when this handler is used.
	 */
	public function __construct() {
		$this->plugin = PluginRegistry::getPlugin('generic', 'recaptchav3plugin');
		parent::__construct();
	}

	/**
	 * @copydoc LoginHandler::signIn()
	 */
	public function signIn($args, $request) {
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
	public function requestResetPassword($args, $request) {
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
