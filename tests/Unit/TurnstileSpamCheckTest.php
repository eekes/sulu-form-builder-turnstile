<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle\Tests\Unit;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckRequest;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StepDefinition;
use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileSpamCheck;
use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileType;
use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileVerification;
use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

#[CoversClass(TurnstileSpamCheck::class)]
#[CoversClass(TurnstileVerifier::class)]
#[CoversClass(TurnstileVerification::class)]
#[CoversClass(TurnstileType::class)]
final class TurnstileSpamCheckTest extends TestCase
{
    /**
     * @var list<array{url: string, body: string}>
     */
    private array $calls = [];

    public function testAValidTokenPasses(): void
    {
        $result = $this->check(['success' => true, 'action' => 'submit', 'hostname' => 'example.com'])->check($this->request('token-1'));

        self::assertTrue($result->isPassed());
        self::assertSame('Turnstile accepted the token (example.com).', $result->message, 'Kept with the submission for editors.');
        self::assertSame(TurnstileVerifier::ENDPOINT, $this->calls[0]['url']);
        parse_str($this->calls[0]['body'], $body);
        self::assertSame(['secret' => 's3cret', 'response' => 'token-1', 'remoteip' => '203.0.113.7'], $body);
    }

    public function testAnExpiredOrUsedTokenGivesTheVisitorTheStepBack(): void
    {
        $result = $this->check(['success' => false, 'error-codes' => ['timeout-or-duplicate']])->check($this->request('token'));

        self::assertTrue($result->isRetry());
        self::assertSame('eekes_form_builder_turnstile.expired@nl', $result->message, 'In the language of the form.');
    }

    public function testARefusedTokenIsSpam(): void
    {
        $result = $this->check(['success' => false, 'error-codes' => ['invalid-input-response']])->check($this->request('token'));

        self::assertTrue($result->isSpam());
        self::assertSame('Turnstile refused the token (invalid-input-response).', $result->message);
        self::assertStringNotContainsString('s3cret', $result->message, 'Reasons are shown in the admin.');
    }

    public function testATokenForAnotherActionIsSpam(): void
    {
        $result = $this->check(['success' => true, 'action' => 'login'])->check($this->request('token'));

        self::assertTrue($result->isSpam());
        self::assertSame('The token was made for the action "login" instead of "submit".', $result->message);
    }

    public function testATokenWithoutAnActionPasses(): void
    {
        self::assertTrue($this->check(['success' => true, 'action' => ''])->check($this->request('token'))->isPassed(), 'The test keys return no action.');
    }

    public function testWithoutATokenTheChallengeWasNotSolved(): void
    {
        $result = $this->check([])->check($this->request(''));

        self::assertTrue($result->isSpam());
        self::assertSame([], $this->calls, 'Cloudflare is not asked about nothing.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedTokens(): iterable
    {
        yield 'longer than Cloudflare ever makes one' => [str_repeat('a', TurnstileSpamCheck::MAX_TOKEN_LENGTH + 1)];
        yield 'with a space' => ['token token'];
        yield 'with a control character' => ["tok\x00en"];
        yield 'not ASCII' => ['tökén'];
    }

    #[DataProvider('malformedTokens')]
    public function testAMalformedTokenIsSpamWithoutAskingCloudflare(string $token): void
    {
        // Sent on, such a token can make Cloudflare time out or answer with an error, and that
        // would let the submission through as "Cloudflare unavailable".
        $result = $this->check(new TransportException('timeout'))->check($this->request($token));

        self::assertTrue($result->isSpam());
        self::assertSame('The Turnstile token is malformed.', $result->message);
        self::assertSame([], $this->calls);
    }

    public function testATokenOfTheLongestLengthIsSentOn(): void
    {
        $token = str_repeat('a', TurnstileSpamCheck::MAX_TOKEN_LENGTH);

        self::assertTrue($this->check(['success' => true, 'action' => 'submit'])->check($this->request($token))->isPassed());
        self::assertCount(1, $this->calls);
    }

    public function testTheDummyTokenOfTheTestKeysIsSentOn(): void
    {
        self::assertTrue($this->check(['success' => true])->check($this->request('XXXX.DUMMY.TOKEN.XXXX'))->isPassed());
    }

    public function testABadRequestIsSpamBecauseTheVisitorSentTheToken(): void
    {
        $result = $this->check(['success' => false, 'error-codes' => ['bad-request']])->check($this->request('token'));

        self::assertTrue($result->isSpam(), 'The token is the only part of the request the visitor controls.');
        self::assertSame('Turnstile refused the token (bad-request).', $result->message);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function notTheVisitorsFault(): iterable
    {
        yield 'wrong secret' => [['invalid-input-secret']];
        yield 'no secret' => [['missing-input-secret']];
        yield 'Cloudflare error' => [['internal-error']];
    }

    /**
     * @param list<string> $codes
     */
    #[DataProvider('notTheVisitorsFault')]
    public function testAnErrorOfTheSiteOrOfCloudflareNeverBlocksTheVisitor(array $codes): void
    {
        $open = $this->check(['success' => false, 'error-codes' => $codes])->check($this->request('token'));
        self::assertTrue($open->isPassed());
        self::assertSame('Turnstile could not verify the token, so the submission was let through: '.implode(', ', $codes).'.', $open->message);

        $strict = $this->check(['success' => false, 'error-codes' => $codes], failOpen: false)->check($this->request('token'));
        self::assertTrue($strict->isRetry());
        self::assertSame('eekes_form_builder_turnstile.unavailable@nl', $strict->message);
    }

    public function testWhenCloudflareCannotBeReachedTheSubmissionGoesThroughOrIsSentAgain(): void
    {
        $open = $this->check(new TransportException('timeout'))->check($this->request('token'));
        self::assertTrue($open->isPassed(), 'By default a submission is not lost because Cloudflare is down.');
        self::assertStringStartsWith('Turnstile could not be reached, so the submission was let through: ', $open->message, 'The editor sees it was not checked.');
        self::assertTrue($this->check(new TransportException('timeout'), failOpen: false)->check($this->request('token'))->isRetry());
    }

    public function testAnErrorAnswerWithA4xxStatusIsStillRead(): void
    {
        $result = $this->check(new MockResponse('{"success":false,"error-codes":["invalid-input-response"]}', ['http_code' => 400]))->check($this->request('token'));

        self::assertTrue($result->isSpam());
    }

    public function testSwitchedOffItAddsNothingAndLetsEverythingThrough(): void
    {
        $check = $this->check([], enabled: false);
        $builder = $this->factory()->createNamedBuilder('step', FormType::class);
        $check->buildStep($builder, $this->definition(), $this->definition()->steps[0]);

        self::assertFalse($builder->has(TurnstileSpamCheck::FIELD));
        $result = $check->check($this->request(''));
        self::assertTrue($result->isPassed());
        self::assertSame('Turnstile is switched off or has no site key, so the submission was not checked.', $result->message);
    }

    public function testWithoutASiteKeyItIsOff(): void
    {
        $check = $this->check([], siteKey: '');
        $builder = $this->factory()->createNamedBuilder('step', FormType::class);
        $check->buildStep($builder, $this->definition(), $this->definition()->steps[0]);

        self::assertFalse($builder->has(TurnstileSpamCheck::FIELD), 'An environment without keys does not block every visitor.');
        self::assertTrue($check->check($this->request(''))->isPassed());
    }

    public function testEveryStepGetsATokenFieldInTheLanguageOfTheFormThatIsNeverAnAnswer(): void
    {
        $builder = $this->factory()->createNamedBuilder('step', FormType::class);
        $this->check([], widget: ['theme' => 'dark', 'size' => 'compact', 'appearance' => 'always'])->buildStep($builder, $this->definition(), $this->definition()->steps[0]);

        $form = $builder->getForm();
        $form->submit([TurnstileSpamCheck::FIELD => 'token']);
        $view = $form->createView()[TurnstileSpamCheck::FIELD];

        self::assertSame([], $form->getData() ?? [], 'Unmapped: the token never reaches the answers.');
        self::assertSame('site-key', $view->vars['site_key']);
        self::assertSame('submit', $view->vars['turnstile_action']);
        self::assertSame('nl', $view->vars['turnstile_language']);
        self::assertSame(['dark', 'compact', 'always'], [$view->vars['turnstile_theme'], $view->vars['turnstile_size'], $view->vars['turnstile_appearance']]);
        self::assertIsArray($view->vars['block_prefixes']);
        self::assertContains('eekes_form_builder_turnstile', $view->vars['block_prefixes']);
    }

    /**
     * @param array<string, mixed>|MockResponse|\Throwable $answer what Cloudflare answers
     * @param array{theme?: string, size?: string, appearance?: string} $widget
     */
    private function check(array|\Throwable|MockResponse $answer, bool $enabled = true, bool $failOpen = true, string $siteKey = 'site-key', array $widget = []): TurnstileSpamCheck
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $body = $options['body'] ?? '';
            $this->calls[] = ['url' => $url, 'body' => \is_string($body) ? $body : ''];

            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer instanceof MockResponse ? $answer : new MockResponse(json_encode($answer, \JSON_THROW_ON_ERROR));
        });

        $translator = new class implements TranslatorInterface {
            use TranslatorTrait;

            /**
             * @param array<string, mixed> $parameters
             */
            public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id.'@'.$locale;
            }
        };

        return new TurnstileSpamCheck(new TurnstileVerifier($client, 's3cret'), $translator, $siteKey, enabled: $enabled, failOpen: $failOpen, widget: $widget);
    }

    private function request(string $token): SpamCheckRequest
    {
        $step = $this->factory()->createNamedBuilder('step', FormType::class)
            ->add(TurnstileSpamCheck::FIELD, TurnstileType::class, ['site_key' => 'site-key'])
            ->getForm();
        $step->submit([TurnstileSpamCheck::FIELD => $token]);

        return new SpamCheckRequest($this->definition(), $step, Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition(1, 'contact', 'Contact', 'nl', [new StepDefinition('step1', 'Contact')]);
    }

    private function factory(): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()->addType(new TurnstileType())->getFormFactory();
    }
}
