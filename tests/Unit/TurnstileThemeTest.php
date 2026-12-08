<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle\Tests\Unit;

use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileSpamCheck;
use Eekes\Sulu\FormBuilderTurnstileBundle\TurnstileType;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The token field as a page renders it: the widget container with its settings, the hidden field,
 * and the script that loads Turnstile once and renders every widget explicitly.
 */
#[CoversNothing]
final class TurnstileThemeTest extends TestCase
{
    public function testTheWidgetCarriesItsSettingsNextToTheHiddenField(): void
    {
        $html = $this->render();

        self::assertStringContainsString('data-sitekey="site-key"', $html);
        self::assertStringContainsString('data-action="submit"', $html);
        self::assertStringContainsString('data-language="fr"', $html);
        self::assertStringContainsString('data-appearance="interaction-only"', $html);
        self::assertMatchesRegularExpression('/<input type="hidden" id="step__turnstile" name="step\[_turnstile\]" data-eekes-turnstile-field=""/', $html);
        self::assertStringNotContainsString('<label', $html);
    }

    public function testTheScriptLoadsOnceRendersExplicitlyAndNeverLeavesTheFormUnsent(): void
    {
        $html = $this->render();

        self::assertStringContainsString('api.js?render=explicit&onload=eekesTurnstileLoaded', $html);
        self::assertStringContainsString('if (window.eekesTurnstile)', $html, 'Loaded once, however many forms a page has.');
        self::assertStringContainsString("'response-field': false", $html, 'The token goes into the form field, not a field of its own.');
        self::assertStringContainsString('new MutationObserver', $html, 'Forms in a Turbo frame get a widget too.');
        self::assertStringContainsString('/\[previous\]$/', $html, '"Previous" never waits for a token.');
        self::assertStringContainsString('setTimeout', $html, 'A blocked script does not keep the form waiting forever.');
    }

    public function testASiteKeyCannotBreakOutOfItsAttribute(): void
    {
        self::assertStringNotContainsString('"><script>alert(1)', $this->render('"><script>alert(1)//'));
    }

    private function render(string $siteKey = 'site-key'): string
    {
        $loader = new FilesystemLoader([\dirname(__DIR__, 2).'/vendor/symfony/twig-bridge/Resources/views/Form']);
        $loader->addPath(\dirname(__DIR__, 2).'/templates', 'EekesSuluFormBuilderTurnstile');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new FormExtension());
        $twig->addExtension(new TranslationExtension());

        $engine = new TwigRendererEngine(['form_div_layout.html.twig', '@EekesSuluFormBuilderTurnstile/form/turnstile.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));

        $form = Forms::createFormFactoryBuilder()->addType(new TurnstileType())->getFormFactory()
            ->createNamedBuilder('step', FormType::class)
            ->add(TurnstileSpamCheck::FIELD, TurnstileType::class, ['site_key' => $siteKey, 'language' => 'fr'])
            ->getForm();

        return $twig->createTemplate('{{ form_row(form._turnstile) }}')->render(['form' => $form->createView()]);
    }
}
