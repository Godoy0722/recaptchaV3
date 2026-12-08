<?php

/**
 * @file plugins/generic/recaptchaV3/tests/GoogleResponseFixture.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @trait GoogleResponseFixture
 *
 * @brief Fake siteverify responses and a Guzzle client that records requests.
 */

namespace APP\plugins\generic\recaptchaV3\tests;

use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Config;
use APP\plugins\generic\recaptchaV3\classes\RecaptchaV3Verifier;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

trait GoogleResponseFixture
{
    /** @var array[] Guzzle history entries: request, response, options */
    protected array $history = [];

    protected static function goodBody(array $overrides = []): array
    {
        return array_merge([
            'success' => true,
            'score' => 0.9,
            'action' => 'login',
            'hostname' => 'site.test',
            'challenge_ts' => '2026-12-04T10:00:00Z',
        ], $overrides);
    }

    protected static function googleResponse(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    /**
     * @param array $queue responses or exceptions for the mock handler
     */
    protected function makeHttpClient(array $queue): Client
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));
        return new Client(['handler' => $stack]);
    }

    protected function makeVerifier(array $queue, ?RecaptchaV3Config $config = null): RecaptchaV3Verifier
    {
        return new RecaptchaV3Verifier($this->makeHttpClient($queue), $config ?? self::makeConfig());
    }

    /**
     * The form fields sent in the n-th recorded request.
     */
    protected function sentParams(int $index = 0): array
    {
        parse_str((string) $this->history[$index]['request']->getBody(), $params);
        return $params;
    }
}
