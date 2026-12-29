<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

final class PluralRules
{
    public readonly string $type;
    private readonly string $language;

    public function __construct(public readonly string $locale, Options $options)
    {
        $this->type = $options->choice('type', ['cardinal', 'ordinal'], 'cardinal');
        $this->language = Locales::language($locale);
    }

    public function select(int|float $number): string
    {
        $isInteger = is_int($number) || (is_finite($number) && floor($number) === $number);
        if ($this->type === 'ordinal') {
            return $this->language === 'en' && $isInteger ? self::englishOrdinal((int) abs($number)) : 'other';
        }

        return self::cardinal($this->language, (int) abs(is_finite($number) ? $number : 2), $isInteger);
    }

    public static function cardinal(string $language, int $whole, bool $isInteger): string
    {
        if ($language === 'pt') {
            return $whole < 2 ? 'one' : ($isInteger && $whole % 1_000_000 === 0 ? 'many' : 'other');
        }

        return $whole === 1 && $isInteger ? 'one' : 'other';
    }

    private static function englishOrdinal(int $number): string
    {
        if (intdiv($number % 100, 10) === 1) {
            return 'other';
        }

        return match ($number % 10) {
            1 => 'one',
            2 => 'two',
            3 => 'few',
            default => 'other',
        };
    }

    /** @return list<string> */
    public function categories(): array
    {
        return match (true) {
            $this->type === 'ordinal' => $this->language === 'en' ? ['few', 'one', 'two', 'other'] : ['other'],
            $this->language === 'pt' => ['one', 'many', 'other'],
            default => ['one', 'other'],
        };
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        return ['locale' => $this->language, 'type' => $this->type, 'notation' => 'standard', 'minimumIntegerDigits' => 1, 'minimumFractionDigits' => 0, 'maximumFractionDigits' => 3, 'pluralCategories' => $this->categories()];
    }
}
