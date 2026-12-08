<?php

/**
 * @file plugins/generic/recaptchaV3/pages/RecaptchaV3RegistrationHandler.inc.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3RegistrationHandler
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Registration handler that checks the reCAPTCHA v3 token before the
 *  form's own checks, so a request without a token cannot find out which
 *  email addresses or usernames are registered.
 */

import('lib.pkp.pages.user.RegistrationHandler');
import('lib.pkp.classes.user.form.RegistrationForm');
import('plugins.generic.recaptchaV3.classes.RecaptchaV3Config');
import('plugins.generic.recaptchaV3.pages.RecaptchaV3LoginHandler');

class RecaptchaV3RegistrationHandler extends RegistrationHandler {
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
	 * @copydoc RegistrationHandler::register()
	 *
	 * @param PKPRequest $request
	 */
	public function register($args, $request) {
		if (!$this->isSubmittedWithoutValidToken($request)) {
			return parent::register($args, $request);
		}

		$this->validate(null, $request);
		$this->setupTemplate($request);

		$registrationForm = new RegistrationForm($request->getSite());
		// Keep what the visitor typed, without running the form's own checks.
		$registrationForm->readInputData();
		$registrationForm->addError(RecaptchaV3Plugin::TOKEN_FIELD, __(RecaptchaV3LoginHandler::ERROR_KEY));

		return $registrationForm->display($request);
	}

	/**
	 * Requests core answers before the form (not a POST, already logged in,
	 * the redirect to HTTPS) are left to core.
	 */
	private function isSubmittedWithoutValidToken(PKPRequest $request): bool {
		if (!$request->isPost() || Validation::isLoggedIn()) {
			return false;
		}

		if (Config::getVar('security', 'force_login_ssl') && $request->getProtocol() != 'https') {
			return false;
		}

		return !$this->plugin->verifyRequest($request, RecaptchaV3Config::ACTION_REGISTER)->passed();
	}
}
