<?php

/**
 * @file plugins/generic/recaptchaV3/classes/RecaptchaV3Verifier.php
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3Verifier
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Verifies a reCAPTCHA v3 token with Google's siteverify endpoint.
 */

namespace APP\plugins\generic\recaptchaV3\classes;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

final class RecaptchaV3Verifier
{
    public const VERIFY_URL = 'https://www.recaptcha.net/recaptcha/api/siteverify';
    public const TIMEOUT_SECONDS = 10;

    private ClientInterface $httpClient;
    private RecaptchaV3Config $config;

    public function __construct(ClientInterface $httpClient, RecaptchaV3Config $config)
    {
        $this->httpClient = $httpClient;
        $this->config = $config;
    }

    /**
     * Verify a token. With several problems, the first check that fails is reported.
     *
     * @param mixed $token posted token; not typed because request vars may be arrays
     * @param string $expectedAction action the token must have been created for
     * @param ?string $remoteIp visitor IP, sent only when valid
     * @param ?string $expectedHostname this site's host without port
     */
    public function verify($token, string $expectedAction, ?string $remoteIp, ?string $expectedHostname): RecaptchaV3Result
    {
        if (!is_string($token) || trim($token) === '') {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_MISSING_TOKEN);
        }
        if ($this->config->getSecretKey() === '') {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_NOT_CONFIGURED);
        }

        $params = ['secret' => $this->config->getSecretKey(), 'response' => trim($token)];
        if ($remoteIp !== null && filter_var($remoteIp, FILTER_VALIDATE_IP) !== false) {
            $params['remoteip'] = $remoteIp;
        }

        try {
            $response = $this->httpClient->request('POST', self::VERIFY_URL, [
                'form_params' => $params,
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => self::TIMEOUT_SECONDS,
                'http_errors' => true,
            ]);
        } catch (GuzzleException $e) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_HTTP_ERROR);
        }

        $body = json_decode((string) $response->getBody(), true);
        // Google always answers with a JSON object; anything else is unusable.
        if (!is_array($body) || !array_filter(array_keys($body), 'is_string')) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_MALFORMED_RESPONSE);
        }

        $errorCodes = is_array($body['error-codes'] ?? null) ? array_values(array_filter($body['error-codes'], 'is_string')) : [];

        if (($body['success'] ?? null) !== true) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_NOT_SUCCESS, $errorCodes);
        }
        if (($body['action'] ?? null) !== $expectedAction) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_ACTION_MISMATCH, $errorCodes);
        }
        if ($this->config->enforcesHostname()) {
            $hostname = is_string($body['hostname'] ?? null) ? $body['hostname'] : '';
            if ($hostname === '' || strcasecmp($hostname, (string) $expectedHostname) !== 0) {
                return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_HOSTNAME_MISMATCH, $errorCodes);
            }
        }

        $score = $body['score'] ?? null;
        // A missing score is what v2 keys return.
        if ((!is_int($score) && !is_float($score)) || $score < 0 || $score > 1) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_MISSING_SCORE, $errorCodes);
        }
        if ($score < $this->config->getThreshold()) {
            return RecaptchaV3Result::fail(RecaptchaV3Result::REASON_LOW_SCORE, $errorCodes);
        }
        return RecaptchaV3Result::pass($errorCodes);
    }
}
