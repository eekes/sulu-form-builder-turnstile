<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Adds "Cloudflare Turnstile" to the spam checks of eekes/sulu-form-builder-bundle. Editors switch
 * it on per form, in the Spam protection section of the form's Settings tab.
 *
 * ```yaml
 * eekes_sulu_form_builder_turnstile:
 *     site_key: '%env(TURNSTILE_SITE_KEY)%'
 *     secret_key: '%env(TURNSTILE_SECRET_KEY)%'
 * ```
 */
final class EekesSuluFormBuilderTurnstileBundle extends AbstractBundle
{
    protected string $extensionAlias = 'eekes_sulu_form_builder_turnstile';

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('site_key')
                    ->defaultValue('')
                    ->info('The site key of a Turnstile widget, e.g. %env(TURNSTILE_SITE_KEY)%. Empty: the check is off.')
                ->end()
                ->scalarNode('secret_key')
                    ->defaultValue('')
                    ->info('The secret key of the same widget, e.g. %env(TURNSTILE_SECRET_KEY)%.')
                ->end()
                ->booleanNode('enabled')
                    ->defaultTrue()
                    ->info('Off: the check lets everything through and loads nothing, e.g. on a local machine.')
                ->end()
                ->booleanNode('fail_open')
                    ->defaultTrue()
                    ->info('When Cloudflare cannot be reached, let the submission through (true) or ask the visitor to send again (false).')
                ->end()
                ->scalarNode('action')
                    ->defaultValue(TurnstileSpamCheck::DEFAULT_ACTION)
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $action): bool => !\is_string($action) || preg_match('/^[a-zA-Z0-9_-]{1,32}$/', $action) !== 1)
                        ->thenInvalid('A Turnstile action is at most 32 letters, digits, "_" or "-", %s given.')
                    ->end()
                    ->info('The action tokens are made for; shown in the Turnstile analytics and checked on the server.')
                ->end()
                ->enumNode('theme')
                    ->values(['auto', 'light', 'dark'])
                    ->defaultValue('auto')
                ->end()
                ->enumNode('size')
                    ->values(['normal', 'flexible', 'compact'])
                    ->defaultValue('flexible')
                    ->info('"flexible" fills the width of the form, like the fields.')
                ->end()
                ->enumNode('appearance')
                    ->values(['always', 'execute', 'interaction-only'])
                    ->defaultValue('interaction-only')
                    ->info('"interaction-only" shows the widget only when Cloudflare needs the visitor to click.')
                ->end()
                ->floatNode('timeout')->defaultValue(5.0)->end()
                ->scalarNode('http_client')->defaultValue('http_client')->cannotBeEmpty()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The widget renders through a form theme of its own, next to whichever theme the forms use.
        $builder->prependExtensionConfig('twig', ['form_themes' => ['@EekesSuluFormBuilderTurnstile/form/turnstile.html.twig']]);
    }

    /**
     * @param array{site_key: string, secret_key: string, enabled: bool, fail_open: bool, action: string, theme: string, size: string, appearance: string, timeout: float, http_client: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        $services->set(TurnstileVerifier::class)
            ->args([service($config['http_client']), $config['secret_key'], $config['timeout']]);

        $services->set(TurnstileType::class)->tag('form.type');

        // Autoconfigured, so the AsSpamCheck attribute registers it with the form builder.
        $services->set(TurnstileSpamCheck::class)
            ->args([
                service(TurnstileVerifier::class),
                service('translator'),
                $config['site_key'],
                $config['enabled'],
                $config['fail_open'],
                $config['action'],
                ['theme' => $config['theme'], 'size' => $config['size'], 'appearance' => $config['appearance']],
                service('logger')->ignoreOnInvalid(),
            ])
            ->tag('monolog.logger', ['channel' => 'form_builder'])
            ->autoconfigure();
    }
}
