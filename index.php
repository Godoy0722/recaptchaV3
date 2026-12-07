<?php

/**
 * @defgroup plugins_generic_recaptchaV3 reCAPTCHA v3 Plugin
 */

/**
 * @file plugins/generic/recaptchaV3/index.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Wrapper for the reCAPTCHA v3 plugin.
 */

require_once('RecaptchaV3Plugin.inc.php');

return new RecaptchaV3Plugin();
