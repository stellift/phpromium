<?php

declare(strict_types=1);

namespace Phpromium\Dom;

final class FormControl
{
    private const BUTTON_TYPES = ['submit', 'image', 'button', 'reset', 'file'];
    private const TICKABLE_TYPES = ['checkbox', 'radio'];

    public static function type(Node $control): string
    {
        return strtolower($control->attribute('type') ?? '');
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
            if ($other->tag === 'input' && $other->attribute('name') === $control->attribute('name')) {
                $other->removeAttribute('checked');
            }
        }
        $control->setAttribute('checked', '');
    }

    public static function encodeForm(Node $form, ?Node $submitter): string
    {
        $pairs = [];
        foreach ($form->descendants() as $control) {
            if (self::isSuccessful($control, $submitter)) {
                $pairs[] = urlencode($control->attribute('name')) . '=' . urlencode(self::value($control));
            }
        }

        return implode('&', $pairs);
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
