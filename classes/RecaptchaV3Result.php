<?php

/**
 * @file plugins/generic/recaptchaV3/classes/RecaptchaV3Result.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RecaptchaV3Result
 *
 * @ingroup plugins_generic_recaptchaV3
 *
 * @brief Outcome of one reCAPTCHA v3 token verification.
 */

namespace APP\plugins\generic\recaptchaV3\classes;

final class RecaptchaV3Result
{
    public const REASON_OK = 'ok';
    public const REASON_MISSING_TOKEN = 'missing-token';
    public const REASON_NOT_CONFIGURED = 'not-configured';
    public const REASON_HTTP_ERROR = 'http-error';
    public const REASON_MALFORMED_RESPONSE = 'malformed-response';
    public const REASON_NOT_SUCCESS = 'not-success';
    public const REASON_ACTION_MISMATCH = 'action-mismatch';
    public const REASON_HOSTNAME_MISMATCH = 'hostname-mismatch';
    public const REASON_MISSING_SCORE = 'missing-score';
    public const REASON_LOW_SCORE = 'low-score';

    /** Google error codes caused by the site's configuration, not by the visitor. */
    private const SERVER_SIDE_ERROR_CODES = ['missing-input-secret', 'invalid-input-secret', 'bad-request'];

    private string $reason;
    /** @var string[] */
    private array $errorCodes;

    private function __construct(string $reason, array $errorCodes)
    {
        $this->reason = $reason;
        $this->errorCodes = array_values($errorCodes);
    }

    public static function pass(array $errorCodes = []): self
    {
        return new self(self::REASON_OK, $errorCodes);
    }

    public static function fail(string $reason, array $errorCodes = []): self
    {
        return new self($reason, $errorCodes);
    }

    public function passed(): bool
    {
        return $this->reason === self::REASON_OK;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @return string[] error codes returned by Google
     */
    public function getErrorCodes(): array
    {
        return $this->errorCodes;
    }

    /**
     * Whether the failure comes from the site or the network, not from the visitor.
     */
    public function isServerSideProblem(): bool
    {
        switch ($this->reason) {
            case self::REASON_NOT_CONFIGURED:
            case self::REASON_HTTP_ERROR:
            case self::REASON_MALFORMED_RESPONSE:
                return true;
            case self::REASON_NOT_SUCCESS:
                return (bool) array_intersect($this->errorCodes, self::SERVER_SIDE_ERROR_CODES);
            default:
                return false;
        }
    }
}
