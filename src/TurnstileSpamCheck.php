<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\AsSpamCheck;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckInterface;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckRequest;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckResult;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StepDefinition;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cloudflare Turnstile: a privacy-friendly alternative to a CAPTCHA. Most visitors never see a
 * challenge; Cloudflare only asks for a click when it is unsure. A refused token lands in the Spam
 * tab of the form, where a person caught by mistake can be released.
 */
#[AsSpamCheck(
    key: self::KEY,
    title: 'eekes_form_builder_turnstile.title',
    description: 'eekes_form_builder_turnstile.description',
)]
final readonly class TurnstileSpamCheck implements SpamCheckInterface
{
    public const string KEY = 'turnstile';

    /**
     * The name of the field the token is posted in. A field key starts with a letter, so this one
     * never clashes.
     */
    public const string FIELD = '_turnstile';

    public const string DEFAULT_ACTION = 'submit';

    /**
     * The longest token Cloudflare makes.
     *
     * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
     */
    public const int MAX_TOKEN_LENGTH = 2048;

    /**
     * @param array{theme?: string, size?: string, appearance?: string} $widget how the widget looks
     */
    public function __construct(
        private TurnstileVerifier $verifier,
        private TranslatorInterface $translator,
        private string $siteKey,
        private bool $enabled = true,
        private bool $failOpen = true,
        private string $action = self::DEFAULT_ACTION,
        private array $widget = [],
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function buildStep(FormBuilderInterface $builder, FormDefinition $form, StepDefinition $step): void
    {
        if ($this->isActive()) {
            $builder->add(self::FIELD, TurnstileType::class, [
                'site_key' => $this->siteKey,
                'turnstile_action' => $this->action,
                'language' => $form->locale,
            ] + $this->widget);
        }
    }

    public function check(SpamCheckRequest $request): SpamCheckResult
    {
        if (!$this->isActive()) {
            return SpamCheckResult::passed('Turnstile is switched off or has no site key, so the submission was not checked.');
        }

        $token = trim($request->value(self::FIELD));

        if ($token === '') {
            return SpamCheckResult::spam('No Turnstile token was sent: the browser did not run the Turnstile script, or the challenge was not solved.');
        }

        // Checked here, not by Cloudflare: a huge or garbled token can make the request time out or
        // fail, and an unavailable Cloudflare lets the submission through when failing open.
        if (\strlen($token) > self::MAX_TOKEN_LENGTH || preg_match('/^[\x21-\x7E]+$/', $token) !== 1) {
            return SpamCheckResult::spam('The Turnstile token is malformed.');
        }

        try {
            $verification = $this->verifier->verify($token, $request->request?->getClientIp());
        } catch (TurnstileUnavailableException $exception) {
            $this->logger?->warning('Turnstile was unavailable for the form "{form}": {message}', ['form' => $request->form->key, 'message' => $exception->getMessage()]);

            return $this->unavailable($request, 'Turnstile could not be reached, so the submission was let through: '.$exception->getMessage());
        }

        if ($verification->isExpired()) {
            return SpamCheckResult::retry($this->translator->trans('eekes_form_builder_turnstile.expired', [], 'eekes_form_builder_turnstile', $request->form->locale));
        }

        // A wrong secret or Cloudflare's own error says nothing about the visitor: never block them for it.
        if ($verification->isMisconfigured() || $verification->isInternalError()) {
            $this->logger?->error('Turnstile could not verify a token of the form "{form}": {codes}', ['form' => $request->form->key, 'codes' => implode(', ', $verification->errorCodes)]);

            return $this->unavailable($request, \sprintf('Turnstile could not verify the token, so the submission was let through: %s.', implode(', ', $verification->errorCodes)));
        }

        if (!$verification->success) {
            return SpamCheckResult::spam(\sprintf('Turnstile refused the token (%s).', implode(', ', $verification->errorCodes) ?: 'no reason given'));
        }

        if ($verification->action !== null && $verification->action !== $this->action) {
            return SpamCheckResult::spam(\sprintf('The token was made for the action "%s" instead of "%s".', $verification->action, $this->action));
        }

        return SpamCheckResult::passed('Turnstile accepted the token'.($verification->hostname !== null ? ' ('.$verification->hostname.').' : '.'));
    }

    /**
     * @param string $note shown to editors with a submission that was let through unchecked
     */
    private function unavailable(SpamCheckRequest $request, string $note): SpamCheckResult
    {
        return $this->failOpen
            ? SpamCheckResult::passed($note)
            : SpamCheckResult::retry($this->translator->trans('eekes_form_builder_turnstile.unavailable', [], 'eekes_form_builder_turnstile', $request->form->locale));
    }

    /**
     * Switched off, or without a site key (a local machine, an environment without keys): then it
     * adds nothing and lets everything through, instead of blocking every visitor.
     */
    private function isActive(): bool
    {
        return $this->enabled && $this->siteKey !== '';
    }
}
