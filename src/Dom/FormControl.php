<?php

declare(strict_types=1);

namespace Phpromium\Dom;

use Phpromium\Net\Request;
use Phpromium\Net\Url;

final class FormControl
{
    private const BUTTON_TYPES = ['submit', 'image', 'button', 'reset', 'file'];
    private const TICKABLE_TYPES = ['checkbox', 'radio'];

    public static function type(Node $control): string
    {
        return strtolower($control->attribute('type') ?? '');
    }

    public static function owner(Node $control): ?Node
    {
        $id = $control->attribute('form');
        if ($id === null) {
            return $control->closest('form');
        }

        return $control->root()->findDescendant(static fn(Node $node) => $node->tag === 'form' && $node->attribute('id') === $id);
    }

    public static function labelled(Node $label): ?Node
    {
        $id = $label->attribute('for');
        $isLabelable = static fn(Node $node) => in_array($node->tag, ['button', 'input', 'meter', 'output', 'progress', 'select', 'textarea'], true);

        return $id === null ? $label->findDescendant($isLabelable) : $label->root()->findDescendant(static fn(Node $node) => $node->attribute('id') === $id && $isLabelable($node));
    }

    /** @return list<Node> */
    public static function labels(Node $control): array
    {
        return array_values(array_filter($control->root()->descendants(), static fn(Node $node) => $node->tag === 'label' && self::labelled($node) === $control));
    }

    public static function isTickable(Node $control): bool
    {
        return $control->tag === 'input' && in_array(self::type($control), self::TICKABLE_TYPES, true);
    }

    public static function isSubmitter(Node $control): bool
    {
        return match ($control->tag) {
            'button' => in_array(self::type($control), ['', 'submit'], true),
            'input' => in_array(self::type($control), ['submit', 'image'], true),
            default => false,
        };
    }

    public static function isEditable(Node $control): bool
    {
        return $control->tag === 'textarea'
            || ($control->tag === 'input' && !self::isTickable($control) && !in_array(self::type($control), self::BUTTON_TYPES, true));
    }

    public static function value(Node $control): string
    {
        return match ($control->tag) {
            'textarea' => $control->attributes['value'] ?? $control->textContent(),
            'select' => self::optionValue(self::selectedOption($control)),
            default => $control->attribute('value') ?? (self::isTickable($control) ? 'on' : ''),
        };
    }

    public static function optionValue(?Node $option): string
    {
        return $option === null ? '' : $option->attribute('value') ?? trim($option->textContent());
    }

    /** @return list<Node> */
    public static function options(Node $select): array
    {
        return array_values(array_filter($select->descendants(), static fn(Node $node) => $node->tag === 'option'));
    }

    public static function selectedOption(Node $select): ?Node
    {
        $options = self::options($select);
        foreach ($options as $option) {
            if ($option->attribute('selected') !== null) {
                return $option;
            }
        }

        return $options[0] ?? null;
    }

    public static function select(Node $select, ?Node $chosen): void
    {
        foreach (self::options($select) as $option) {
            $option->removeAttribute('selected');
        }
        $chosen?->setAttribute('selected', '');
    }

    public static function tick(Node $control, Node $root): void
    {
        if (self::type($control) === 'checkbox') {
            $control->attribute('checked') === null ? $control->setAttribute('checked', '') : $control->removeAttribute('checked');
            return;
        }
        foreach ($root->descendants() as $other) {
            if (self::type($other) === 'radio' && $other->tag === 'input' && ($other === $control || ($control->attribute('name') !== null && $other->attribute('name') === $control->attribute('name') && self::owner($other) === self::owner($control)))) {
                $other->removeAttribute('checked');
            }
        }
        $control->setAttribute('checked', '');
    }

    /** @return list<array{string,string}> */
    public static function entries(Node $form, ?Node $submitter): array
    {
        $entries = [];
        foreach ($form->root()->descendants() as $control) {
            if (self::isSuccessful($control, $submitter) && self::owner($control) === $form) {
                $entries[] = [$control->attribute('name'), self::value($control)];
            }
        }

        return $entries;
    }

    public static function encodeForm(Node $form, ?Node $submitter): string
    {
        return implode('&', array_map(static fn(array $entry) => urlencode($entry[0]) . '=' . urlencode($entry[1]), self::entries($form, $submitter)));
    }

    public static function submission(Node $form, ?Node $submitter, string $baseUrl): ?Request
    {
        $url = Url::resolve($baseUrl, $submitter?->attribute('formaction') ?? $form->attribute('action') ?? '');
        $method = strtolower($submitter?->attribute('formmethod') ?? $form->attribute('method') ?? '');
        if (!Url::isHttp($url) || $method === 'dialog') {
            return null;
        }
        $encoding = strtolower($submitter?->attribute('formenctype') ?? $form->attribute('enctype') ?? '');

        return match (true) {
            $method !== 'post' => new Request(preg_replace('/[?#].*/s', '', $url) . '?' . self::encodeForm($form, $submitter)),
            $encoding === 'multipart/form-data' => Request::multipart($url, self::entries($form, $submitter)),
            default => Request::form($url, self::encodeForm($form, $submitter)),
        };
    }

    private static function isSuccessful(Node $control, ?Node $submitter): bool
    {
        if (($control->attribute('name') ?? '') === '' || $control->attribute('disabled') !== null) {
            return false;
        }

        return match ($control->tag) {
            'button' => $control === $submitter,
            'input' => match (true) {
                in_array(self::type($control), self::BUTTON_TYPES, true) => $control === $submitter,
                self::isTickable($control) => $control->attribute('checked') !== null,
                default => true,
            },
            'textarea' => true,
            'select' => self::selectedOption($control) !== null,
            default => false,
        };
    }
}
