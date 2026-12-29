<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class NumberFormat
{
    private const MAX_MAGNITUDE = 4;

    private readonly string $language;
    private readonly string $style;
    private readonly ?string $currency;
    private readonly string $currencyDisplay;
    private readonly ?string $unit;
    private readonly string $unitDisplay;
    private readonly string $notation;
    private readonly string $compactDisplay;
    private readonly string $signDisplay;
    private readonly string|bool $grouping;
    private readonly int $minimumInteger;
    private readonly ?int $minimumFraction;
    private readonly ?int $maximumFraction;
    private readonly ?int $minimumSignificant;
    private readonly ?int $maximumSignificant;

    public function __construct(public readonly string $locale, Options $options)
    {
        $this->language = Locales::language($locale);
        $this->style = $options->choice('style', ['decimal', 'percent', 'currency', 'unit'], 'decimal');
        $currency = $options->text('currency');
        if ($currency !== null && preg_match('/^[a-z]{3}$/iD', $currency) !== 1) {
            $options->fail('RangeError', "Invalid currency code : $currency");
        }
        if ($this->style === 'currency' && $currency === null) {
            $options->fail('TypeError', 'Currency code is required with currency style.');
        }
        $this->currency = $currency === null ? null : strtoupper($currency);
        $this->currencyDisplay = $options->choice('currencyDisplay', ['code', 'symbol', 'narrowSymbol', 'name'], 'symbol');
        $this->unit = $options->text('unit');
        if ($this->style === 'unit' && $this->unit === null) {
            $options->fail('TypeError', 'Unit is required with unit style.');
        }
        $this->unitDisplay = $options->choice('unitDisplay', ['short', 'narrow', 'long'], 'short');
        $this->notation = $options->choice('notation', ['standard', 'scientific', 'engineering', 'compact'], 'standard');
        $this->compactDisplay = $options->choice('compactDisplay', ['short', 'long'], 'short');
        $this->signDisplay = $options->choice('signDisplay', ['auto', 'never', 'always', 'exceptZero', 'negative'], 'auto');
        $grouping = $options->text('useGrouping');
        $this->grouping = match ($grouping) {
            'false' => false,
            'always', 'min2' => $grouping,
            default => $this->notation === 'compact' ? 'min2' : 'auto',
        };
        $this->minimumInteger = $options->integer('minimumIntegerDigits', 1, 21) ?? 1;
        $minimumSignificant = $options->integer('minimumSignificantDigits', 1, 21);
        $maximumSignificant = $options->integer('maximumSignificantDigits', $minimumSignificant ?? 1, 21);
        $hasSignificant = $minimumSignificant !== null || $maximumSignificant !== null;
        $this->minimumSignificant = $hasSignificant ? $minimumSignificant ?? 1 : null;
        $this->maximumSignificant = $hasSignificant ? $maximumSignificant ?? 21 : null;
        [$this->minimumFraction, $this->maximumFraction] = $hasSignificant ? [null, null] : $this->fractionDigits($options);
    }

    /** @return array{?int,?int} */
    private function fractionDigits(Options $options): array
    {
        $minimum = $options->integer('minimumFractionDigits', 0, 100);
        $maximum = $options->integer('maximumFractionDigits', 0, 100);
        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            $options->fail('RangeError', 'maximumFractionDigits value is out of range.');
        }
        if ($this->notation === 'compact' && $minimum === null && $maximum === null) {
            return [null, null];
        }
        $cents = in_array($this->currency, LocaleData::CURRENCIES_WITHOUT_CENTS, true) ? 0 : 2;
        [$defaultMinimum, $defaultMaximum] = match (true) {
            $this->notation === 'compact' => [0, 0],
            $this->style === 'currency' => [$cents, $cents],
            $this->style === 'percent' => [0, 0],
            default => [0, 3],
        };

        return [$minimum ?? min($defaultMinimum, $maximum ?? $defaultMinimum), $maximum ?? max($defaultMaximum, $minimum ?? $defaultMaximum)];
    }

    public function format(int|float|string $number): string
    {
        return implode('', array_column($this->formatToParts($number), 1));
    }

    /** @return list<array{string,string}> */
    public function formatToParts(int|float|string $number): array
    {
        if (is_float($number) && !is_finite($number)) {
            $digits = [is_nan($number) ? ['nan', 'NaN'] : ['infinity', '∞']];
            return $this->decorate($digits, $number < 0, false, false, '');
        }
        $decimal = DecimalText::parse(is_string($number) ? $number : self::shortest($number));
        if ($this->style === 'percent') {
            $decimal = $decimal->shift(2);
        }
        [$rounded, $magnitude] = $this->notation === 'compact' ? $this->compact($decimal) : [$this->round($decimal), 0];
        $isSingular = PluralRules::cardinal($this->language, (int) substr($rounded->whole, 0, 15), $rounded->fraction === '' && ($this->minimumFraction ?? 0) === 0) === 'one';
        $isNegative = $decimal->isNegative || (is_float($number) && $number === 0.0 && fdiv(1, $number) < 0);

        return $this->decorate($this->digits($rounded), $isNegative, $rounded->isZero(), $isSingular, $this->magnitudeName($magnitude, $rounded));
    }

    private static function shortest(int|float $number): string
    {
        return is_int($number) ? (string) $number : str_replace('E', 'e', var_export($number, true));
    }

    private function round(DecimalText $decimal): DecimalText
    {
        return $this->maximumSignificant !== null ? $decimal->roundSignificant($this->maximumSignificant) : $decimal->roundFraction($this->maximumFraction ?? 0);
    }

    /** @return array{DecimalText,int} */
    private function compact(DecimalText $decimal): array
    {
        $magnitude = min(self::MAX_MAGNITUDE, max(0, intdiv(strlen($decimal->whole) - 1, 3)));
        do {
            $scaled = $decimal->shift(-3 * $magnitude);
            $rounded = match (true) {
                $this->maximumSignificant !== null || $this->maximumFraction !== null => $this->round($scaled),
                strlen($scaled->whole) >= 2 => $scaled->roundFraction(0),
                default => $scaled->roundSignificant(2),
            };
        } while (strlen($rounded->whole) > 3 && $magnitude++ < self::MAX_MAGNITUDE);

        return [$rounded, min($magnitude, self::MAX_MAGNITUDE)];
    }

    private function magnitudeName(int $magnitude, DecimalText $rounded): string
    {
        $names = LocaleData::COMPACT[$this->language][$this->compactDisplay][$magnitude];

        return is_string($names) ? $names : $names[(int) $rounded->whole < 2 ? 0 : 1];
    }

    /** @return list<array{string,string}> */
    private function digits(DecimalText $decimal): array
    {
        $symbols = LocaleData::NUMBERS[$this->language];
        $whole = str_pad($decimal->whole, $this->minimumInteger, '0', STR_PAD_LEFT);
        $minimumFraction = $this->minimumFraction ?? max(0, ($this->minimumSignificant ?? 0) - strlen(ltrim($decimal->whole, '0')));
        $fraction = str_pad($decimal->fraction, $minimumFraction, '0');
        $isGrouped = $this->grouping !== false && strlen($whole) > ($this->grouping === 'min2' ? 4 : 3);
        $groups = $isGrouped ? array_reverse(array_map(strrev(...), str_split(strrev($whole), 3))) : [$whole];
        $parts = [];
        foreach ($groups as $index => $group) {
            if ($index > 0) {
                $parts[] = ['group', $symbols['group']];
            }
            $parts[] = ['integer', $group];
        }

        return $fraction === '' ? $parts : [...$parts, ['decimal', $symbols['decimal']], ['fraction', $fraction]];
    }

    /**
     * @param list<array{string,string}> $digits
     * @return list<array{string,string}>
     */
    private function decorate(array $digits, bool $isNegative, bool $isZero, bool $isSingular, string $magnitude): array
    {
        if ($magnitude !== '') {
            $name = ltrim($magnitude, " \u{A0}");
            $digits = [...$digits, ...($name === $magnitude ? [] : [['literal', substr($magnitude, 0, -strlen($name))]]), ['compact', $name]];
        }
        $parts = match ($this->style) {
            'percent' => [...$digits, ['percentSign', '%']],
            'currency' => $this->withCurrency($digits, $isSingular),
            'unit' => $this->withUnit($digits, $isSingular),
            default => $digits,
        };
        $sign = $this->sign($isNegative, $isZero);

        return $sign === null ? $parts : [$sign, ...$parts];
    }

    /** @return ?array{string,string} */
    private function sign(bool $isNegative, bool $isZero): ?array
    {
        $showsMinus = match ($this->signDisplay) {
            'never' => false,
            'exceptZero', 'negative' => $isNegative && !$isZero,
            default => $isNegative,
        };
        if ($showsMinus) {
            return ['minusSign', '-'];
        }
        $showsPlus = $this->signDisplay === 'always' || ($this->signDisplay === 'exceptZero' && !$isZero);

        return $showsPlus ? ['plusSign', '+'] : null;
    }

    /**
     * @param list<array{string,string}> $digits
     * @return list<array{string,string}>
     */
    private function withCurrency(array $digits, bool $isSingular): array
    {
        if ($this->currencyDisplay === 'name') {
            return [...$digits, ['literal', ' '], ['currency', LocaleData::CURRENCY_NAMES[$this->language][$this->currency][$isSingular ? 0 : 1] ?? $this->currency]];
        }
        $symbol = match ($this->currencyDisplay) {
            'code' => $this->currency,
            'narrowSymbol' => ltrim(LocaleData::CURRENCY_SYMBOLS[$this->language][$this->currency] ?? $this->currency, $this->currency === 'BRL' ? '' : 'ACHJKMNPUXTSZ'),
            default => LocaleData::CURRENCY_SYMBOLS[$this->language][$this->currency] ?? $this->currency,
        };
        $gap = preg_match('/[A-Z]$/', $symbol) === 1 ? "\u{A0}" : LocaleData::NUMBERS[$this->language]['currencyGap'];

        return [['currency', $symbol], ...($gap === '' ? [] : [['literal', $gap]]), ...$digits];
    }

    /**
     * @param list<array{string,string}> $digits
     * @return list<array{string,string}>
     */
    private function withUnit(array $digits, bool $isSingular): array
    {
        $names = $this->unitDisplay === 'long' ? LocaleData::UNIT_NAMES[$this->language][$this->unit] ?? null : null;
        $names ??= isset(LocaleData::UNIT_SYMBOLS[$this->unit]) ? null : LocaleData::UNIT_NAMES[$this->language][$this->unit] ?? null;
        $symbol = $names === null ? LocaleData::UNIT_SYMBOLS[$this->unit] ?? $this->unit : $names[$isSingular ? 0 : 1];
        $isJoined = in_array($symbol, ['%', '°C', '°F'], true) || ($this->unitDisplay === 'narrow' && $this->language === 'en');

        return $isJoined ? [...$digits, ['unit', $symbol]] : [...$digits, ['literal', ' '], ['unit', $symbol]];
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        return array_filter([
            'locale' => $this->locale,
            'numberingSystem' => 'latn',
            'style' => $this->style,
            'currency' => $this->style === 'currency' ? $this->currency : null,
            'currencyDisplay' => $this->style === 'currency' ? $this->currencyDisplay : null,
            'currencySign' => $this->style === 'currency' ? 'standard' : null,
            'unit' => $this->style === 'unit' ? $this->unit : null,
            'unitDisplay' => $this->style === 'unit' ? $this->unitDisplay : null,
            'minimumIntegerDigits' => $this->minimumInteger,
            'minimumFractionDigits' => $this->minimumFraction ?? ($this->maximumSignificant === null ? 0 : null),
            'maximumFractionDigits' => $this->maximumFraction ?? ($this->maximumSignificant === null ? 0 : null),
            'minimumSignificantDigits' => $this->minimumSignificant,
            'maximumSignificantDigits' => $this->maximumSignificant,
            'useGrouping' => $this->grouping,
            'notation' => $this->notation,
            'compactDisplay' => $this->notation === 'compact' ? $this->compactDisplay : null,
            'signDisplay' => $this->signDisplay,
            'roundingIncrement' => 1,
            'roundingMode' => 'halfExpand',
            'roundingPriority' => 'auto',
            'trailingZeroDisplay' => 'auto',
        ], static fn(mixed $value) => $value !== null);
    }
}
