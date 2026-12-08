<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks Cloudflare's siteverify endpoint about a token.
 *
 * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
final readonly class TurnstileVerifier
{
    public const string ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $secretKey,
        private float $timeout = 5.0,
    ) {
    }

    /**
     * @throws TurnstileUnavailableException when Cloudflare could not be asked
     */
    public function verify(string $token, ?string $ip = null): TurnstileVerification
    {
        try {
            $response = $this->httpClient->request('POST', self::ENDPOINT, [
                'body' => array_filter(['secret' => $this->secretKey, 'response' => $token, 'remoteip' => $ip]),
                'timeout' => $this->timeout,
            ]);

            return TurnstileVerification::fromArray($response->toArray(false));
        } catch (ExceptionInterface $exception) {
            throw new TurnstileUnavailableException('Turnstile could not be verified: '.$exception->getMessage(), previous: $exception);
        }
    }
}
