<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderTurnstileBundle;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The hidden field the token is posted in. Its row (block "eekes_form_builder_turnstile_row")
 * renders the Turnstile widget next to it and copies every new token into it.
 */
final class TurnstileType extends AbstractType
{
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['site_key'] = $options['site_key'];
        $view->vars['turnstile_action'] = $options['turnstile_action'];
        $view->vars['turnstile_theme'] = $options['theme'];
        $view->vars['turnstile_size'] = $options['size'];
        $view->vars['turnstile_appearance'] = $options['appearance'];
        $view->vars['turnstile_language'] = $options['language'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->define('site_key')->required()->allowedTypes('string');
        $resolver->define('turnstile_action')->default(TurnstileSpamCheck::DEFAULT_ACTION)->allowedTypes('string');
        $resolver->define('theme')->default('auto')->allowedValues('auto', 'light', 'dark');
        $resolver->define('size')->default('flexible')->allowedValues('normal', 'flexible', 'compact');
        $resolver->define('appearance')->default('interaction-only')->allowedValues('always', 'execute', 'interaction-only');
        $resolver->define('language')->default('auto')->allowedTypes('string');
        $resolver->setDefaults([
            'mapped' => false,
            'required' => false,
            'label' => false,
        ]);
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'eekes_form_builder_turnstile';
    }
}
