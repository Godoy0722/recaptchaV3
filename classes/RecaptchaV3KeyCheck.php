<?php

/**
 * @file plugins/generic/recaptchaV3/classes/RecaptchaV3KeyCheck.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3KeyCheck
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Checks the keys typed in the settings form before they are saved,
 *  so a mistake cannot block every login. The admin's browser gets a token
 *  with the typed site key, and this class verifies it with the typed secret.
 */

namespace APP\plugins\generic\recaptchaV3\classes;

use GuzzleHttp\ClientInterface;

class RecaptchaV3KeyCheck
{
    public const ACTION = 'admin_settings';

    /** Fields the settings form posts with the token, or with what went wrong in the browser. */
    public const TOKEN_FIELD = 'keyCheckToken';
    public const ERROR_FIELD = 'keyCheckError';

    public const BROWSER_INVALID_SITE_KEY = 'invalid-site-key';
    public const BROWSER_UNREACHABLE = 'unreachable';

    /** Problems; each has a message plugins.generic.recaptchaV3.settings.keyCheck.<problem>. */
    public const PROBLEM_SITE_KEY_REFUSED = 'siteKeyRefused';
    public const PROBLEM_SECRET_REJECTED = 'secretRejected';
    public const PROBLEM_V2_KEYS = 'v2Keys';
    public const PROBLEM_DOMAIN = 'domain';
    public const PROBLEM_EXPIRED = 'expired';
    public const PROBLEM_BROWSER_UNREACHABLE = 'browserUnreachable';
    public const PROBLEM_SERVER_UNREACHABLE = 'serverUnreachable';

    private ClientInterface $httpClient;

    public function __construct(ClientInterface $httpClient)
    {
        $this->httpClient = $httpClient;
    }

    /**
     * @param string $siteKey the typed site key
     * @param string $secretKey the typed secret key, or the saved one when the field was left empty
     * @param mixed $token the token the browser got for the site key
     * @param mixed $browserError what went wrong in the browser, when there is no token
     *
     * @return string|null one of the PROBLEM_* constants, or null when the keys work
     */
    public function check(string $siteKey, string $secretKey, $token, $browserError, ?string $remoteIp): ?string
    {
        if (is_string($browserError) && $browserError !== '') {
            return $browserError === self::BROWSER_INVALID_SITE_KEY ? self::PROBLEM_SITE_KEY_REFUSED : self::PROBLEM_BROWSER_UNREACHABLE;
        }
        if (!is_string($token) || trim($token) === '') {
            return self::PROBLEM_BROWSER_UNREACHABLE;
        }
        if (trim($secretKey) === '') {
            return self::PROBLEM_SECRET_REJECTED;
        }

        // Only the keys are checked, so any score passes and the hostname is not compared.
        $config = RecaptchaV3Config::fromArray([
            RecaptchaV3Config::SETTING_SITE_KEY => $siteKey,
            RecaptchaV3Config::SETTING_SECRET_KEY => $secretKey,
            RecaptchaV3Config::SETTING_SCORE_THRESHOLD => 0,
            RecaptchaV3Config::SETTING_ENFORCE_HOSTNAME => false,
        ], false);
        $result = (new RecaptchaV3Verifier($this->httpClient, $config))->verify($token, self::ACTION, $remoteIp, null);

        switch ($result->getReason()) {
            case RecaptchaV3Result::REASON_OK:
                return null;
            case RecaptchaV3Result::REASON_HTTP_ERROR:
            case RecaptchaV3Result::REASON_MALFORMED_RESPONSE:
                return self::PROBLEM_SERVER_UNREACHABLE;
            case RecaptchaV3Result::REASON_ACTION_MISMATCH:
            case RecaptchaV3Result::REASON_MISSING_SCORE:
                // v2 tokens have neither an action nor a score.
                return self::PROBLEM_V2_KEYS;
        }
        $errorCodes = $result->getErrorCodes();
        if (in_array('browser-error', $errorCodes, true)) {
            return self::PROBLEM_DOMAIN;
        }
        if (in_array('timeout-or-duplicate', $errorCodes, true)) {
            return self::PROBLEM_EXPIRED;
        }
        return self::PROBLEM_SECRET_REJECTED;
    }
}
