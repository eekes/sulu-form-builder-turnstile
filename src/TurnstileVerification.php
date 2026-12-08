<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle;

/**
 * What Cloudflare said about a token.
 *
 * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
final readonly class TurnstileVerification
{
    /**
     * @param list<string> $errorCodes
     */
    public function __construct(
        public bool $success,
        public ?string $action = null,
        public ?string $hostname = null,
        public array $errorCodes = [],
    ) {
    }

    /**
     * @param array<mixed> $data the JSON body of siteverify
     */
    public static function fromArray(array $data): self
    {
        $codes = \is_array($data['error-codes'] ?? null) ? array_values(array_filter($data['error-codes'], 'is_string')) : [];

        return new self(
            success: ($data['success'] ?? false) === true,
            action: \is_string($data['action'] ?? null) && $data['action'] !== '' ? $data['action'] : null,
            hostname: \is_string($data['hostname'] ?? null) ? $data['hostname'] : null,
            errorCodes: $codes,
        );
    }

    /**
     * The token was valid once but has been used or is older than five minutes: the visitor can
     * simply send again.
     */
    public function isExpired(): bool
    {
        return \in_array('timeout-or-duplicate', $this->errorCodes, true);
    }

    /**
     * The secret key is missing or wrong: the site's fault, not the visitor's. A "bad-request" is
     * not in here: the token is the part of the request the visitor controls.
     */
    public function isMisconfigured(): bool
    {
        return array_intersect(['missing-input-secret', 'invalid-input-secret'], $this->errorCodes) !== [];
    }

    public function isInternalError(): bool
    {
        return \in_array('internal-error', $this->errorCodes, true);
    }
}
