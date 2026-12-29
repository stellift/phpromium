<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class RelativeTimeFormat
{
    private readonly string $language;
    private readonly string $style;
    private readonly string $numeric;
    private readonly NumberFormat $numbers;

    public function __construct(public readonly string $locale, private readonly Options $options)
    {
        $this->language = Locales::language($locale);
        $this->style = $options->choice('style', ['long', 'short', 'narrow'], 'long');
        $this->numeric = $options->choice('numeric', ['always', 'auto'], 'always');
        $this->numbers = new NumberFormat($locale, $options->none());
    }

    public function format(int|float $value, string $unit): string
    {
        return implode('', array_column($this->formatToParts($value, $unit), 1));
    }

    /** @return list<array{string,string}> */
    public function formatToParts(int|float $value, string $unit): array
    {
        $unit = preg_replace('/s$/D', '', $unit);
        $words = LocaleData::RELATIVE[$this->language][$unit] ?? $this->options->fail('RangeError', "Invalid unit argument for format() '$unit'");
        if (!is_finite($value)) {
            $this->options->fail('RangeError', 'Invalid value for format()');
        }
        if ($this->numeric === 'auto' && floor($value) == $value && isset($words[(int) $value])) {
            return [['literal', $words[(int) $value]]];
        }
        $isPast = $value < 0 || (is_float($value) && $value === 0.0 && fdiv(1, $value) < 0);
        $amount = abs($value);
        $names = ($this->style === 'long' ? LocaleData::UNIT_NAMES : LocaleData::SHORT_UNIT_NAMES)[$this->language][$unit];
        $isSingular = PluralRules::cardinal($this->language, (int) $amount, floor($amount) == $amount) === 'one';
        [$before, $after] = explode('%s', LocaleData::RELATIVE[$this->language][$isPast ? 'past' : 'future']);

        return array_values(array_filter(
            [['literal', $before], ...$this->numbers->formatToParts($amount), ['literal', ' ' . $names[$isSingular ? 0 : 1] . $after]],
            static fn(array $part) => $part[1] !== '',
        ));
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        return ['locale' => $this->locale, 'style' => $this->style, 'numeric' => $this->numeric, 'numberingSystem' => 'latn'];
    }
}
