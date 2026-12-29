<?php

declare(strict_types=1);

namespace Phpromium\Web\Forms;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Strings;
use WeakMap;

final class FormValidity
{
    private const EMAIL = '/^[\w.!#$%&\'*+\/=?^`{|}~-]+@[a-z\d-]+(?:\.[a-z\d-]+)*$/i';

    /** @var ?WeakMap<Node,string> */
    private static ?WeakMap $messages = null;

    public static function setCustomMessage(Node $control, string $message): void
    {
        self::$messages ??= new WeakMap();
        self::$messages[$control] = $message;
    }

    /** @return array<string,bool> */
    public static function of(Node $control): array
    {
        $value = $control->tag === 'button' ? '' : FormControl::value($control);
        $isEmpty = FormControl::isTickable($control) ? $control->attribute('checked') === null : $value === '';
        $isNumeric = in_array(FormControl::type($control), ['number', 'range'], true);
        $limit = static fn(string $name) => is_numeric($control->attribute($name)) ? (float) $control->attribute($name) : null;
        $flags = [
            'valueMissing' => $isEmpty && $control->attribute('required') !== null,
            'typeMismatch' => !$isEmpty && ((FormControl::type($control) === 'email' && !preg_match(self::EMAIL, $value)) || (FormControl::type($control) === 'url' && !preg_match('/^[a-z][a-z\d+.-]*:/i', $value))),
            'patternMismatch' => !$isEmpty && $control->attribute('pattern') !== null && @preg_match('~^(?:' . str_replace('~', '\~', $control->attribute('pattern')) . ')$~u', $value) === 0,
            'tooLong' => $limit('maxlength') !== null && Strings::length($value) > $limit('maxlength'),
            'tooShort' => !$isEmpty && $limit('minlength') !== null && Strings::length($value) < $limit('minlength'),
            'rangeUnderflow' => !$isEmpty && $isNumeric && $limit('min') !== null && (float) $value < $limit('min'),
            'rangeOverflow' => !$isEmpty && $isNumeric && $limit('max') !== null && (float) $value > $limit('max'),
            'stepMismatch' => false,
            'badInput' => !$isEmpty && $isNumeric && !is_numeric($value),
            'customError' => (self::$messages[$control] ?? '') !== '',
        ];

        return $flags + ['valid' => $control->attribute('disabled') !== null || !in_array(true, $flags, true)];
    }

    public static function message(Node $control): string
    {
        $custom = self::$messages[$control] ?? '';

        return $custom !== '' || self::of($control)['valid'] ? $custom : 'Please fill in this field correctly.';
    }
}
