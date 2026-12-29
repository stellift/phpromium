<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

use DateTimeImmutable;
use DateTimeZone;

final class DateTimeFormat
{
    private const TEXT = ['narrow', 'short', 'long'];
    private const DIGITS = ['numeric', '2-digit'];
    private const DATE_FIELDS = ['weekday', 'year', 'month', 'day'];
    private const TIME_FIELDS = ['hour', 'minute', 'second', 'dayPeriod', 'fractionalSecondDigits'];
    private const DATE_STYLES = [
        'full' => ['weekday' => 'long', 'year' => 'numeric', 'month' => 'long', 'day' => 'numeric'],
        'long' => ['year' => 'numeric', 'month' => 'long', 'day' => 'numeric'],
        'medium' => ['year' => 'numeric', 'month' => 'short', 'day' => 'numeric'],
        'short' => ['year' => '2-digit', 'month' => 'numeric', 'day' => 'numeric'],
    ];
    private const TIME_STYLES = [
        'full' => ['hour' => 'numeric', 'minute' => '2-digit', 'second' => '2-digit', 'timeZoneName' => 'long'],
        'long' => ['hour' => 'numeric', 'minute' => '2-digit', 'second' => '2-digit', 'timeZoneName' => 'short'],
        'medium' => ['hour' => 'numeric', 'minute' => '2-digit', 'second' => '2-digit'],
        'short' => ['hour' => 'numeric', 'minute' => '2-digit'],
    ];
    public const DATE = ['year' => 'numeric', 'month' => 'numeric', 'day' => 'numeric'];
    public const TIME = ['hour' => 'numeric', 'minute' => '2-digit', 'second' => '2-digit'];
    private const DAY_PERIOD_GAP = "\u{202F}";

    private readonly string $language;
    private readonly DateTimeZone $timeZone;
    private readonly ?string $dateStyle;
    private readonly ?string $timeStyle;
    private readonly bool $isTwelveHour;
    private readonly string $hourCycle;
    /** @var array<string,string|int> */
    private readonly array $fields;

    /**
     * @param list<string> $required
     * @param array<string,string> $defaults
     */
    public function __construct(public readonly string $locale, Options $options, array $required = [...self::DATE_FIELDS, ...self::TIME_FIELDS], array $defaults = self::DATE)
    {
        $this->language = Locales::language($locale);
        $this->timeZone = self::zone($options);
        $this->dateStyle = $options->choice('dateStyle', ['full', 'long', 'medium', 'short']);
        $this->timeStyle = $options->choice('timeStyle', ['full', 'long', 'medium', 'short']);
        $fields = self::readFields($options);
        if ($this->dateStyle !== null || $this->timeStyle !== null) {
            if ($fields !== []) {
                $options->fail('TypeError', "Can't set option " . array_key_first($fields) . ' when dateStyle or timeStyle is used');
            }
            $fields = (self::DATE_STYLES[$this->dateStyle ?? ''] ?? []) + (self::TIME_STYLES[$this->timeStyle ?? ''] ?? []);
            if ($this->language === 'pt' && $this->dateStyle === 'short') {
                $fields['year'] = 'numeric';
            }
        } elseif (array_intersect_key($fields, array_flip($required)) === []) {
            $fields += $defaults;
        }
        $this->fields = $fields;
        $cycle = $options->choice('hourCycle', ['h11', 'h12', 'h23', 'h24']);
        $this->isTwelveHour = $options->flag('hour12') ?? ($cycle === null ? $this->language === 'en' : in_array($cycle, ['h11', 'h12'], true));
        $this->hourCycle = $this->isTwelveHour ? 'h12' : 'h23';
    }

    private static function zone(Options $options): DateTimeZone
    {
        $name = $options->text('timeZone');
        if ($name === null) {
            return new DateTimeZone(date_default_timezone_get());
        }
        $isOffset = preg_match('/^[+-]\d\d(:?\d\d)?$/D', $name) === 1;
        $known = $isOffset || in_array(strtoupper($name), ['UTC', 'GMT'], true)
            ? $name
            : array_find(timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), static fn(string $candidate) => strcasecmp($candidate, $name) === 0);

        return $known === null ? $options->fail('RangeError', "Invalid time zone specified: $name") : new DateTimeZone(strtoupper($known) === 'GMT' ? 'UTC' : $known);
    }

    /** @return array<string,string|int> */
    private static function readFields(Options $options): array
    {
        return array_filter([
            'weekday' => $options->choice('weekday', self::TEXT),
            'year' => $options->choice('year', self::DIGITS),
            'month' => $options->choice('month', [...self::DIGITS, ...self::TEXT]),
            'day' => $options->choice('day', self::DIGITS),
            'hour' => $options->choice('hour', self::DIGITS),
            'minute' => $options->choice('minute', self::DIGITS),
            'second' => $options->choice('second', self::DIGITS),
            'fractionalSecondDigits' => $options->integer('fractionalSecondDigits', 1, 3),
            'timeZoneName' => $options->choice('timeZoneName', ['short', 'long', 'shortOffset', 'longOffset', 'shortGeneric', 'longGeneric']),
        ], static fn(string|int|null $value) => $value !== null);
    }

    public function format(int|float $time): string
    {
        return str_replace(self::DAY_PERIOD_GAP, ' ', implode('', array_column($this->formatToParts($time), 1)));
    }

    public function formatRange(int|float $start, int|float $end): string
    {
        [$first, $last] = [$this->format($start), $this->format($end)];

        return $first === $last ? $first : "$first – $last";
    }

    /** @return list<array{string,string}> */
    public function formatToParts(int|float $time): array
    {
        $milliseconds = (int) floor($time);
        $seconds = intdiv($milliseconds - (($milliseconds % 1000 + 1000) % 1000), 1000);
        $moment = (new DateTimeImmutable("@$seconds"))->setTimezone($this->timeZone);
        $date = $this->dateParts($moment);
        $clock = $this->clockParts($moment, $milliseconds - $seconds * 1000);
        $zone = isset($this->fields['timeZoneName']) ? ['timeZoneName', $this->zoneName($moment)] : null;
        if ($zone !== null) {
            $clock = $clock === [] ? [$zone] : [...$clock, ['literal', ' '], $zone];
        }
        if ($date === [] || $clock === []) {
            return [...$date, ...$clock];
        }
        $isLong = in_array($this->dateStyle, ['full', 'long'], true);

        return [...$date, ['literal', $isLong ? LocaleData::DATES[$this->language]['longSeparator'] : ', '], ...$clock];
    }

    /** @return list<array{string,string}> */
    private function dateParts(DateTimeImmutable $moment): array
    {
        $names = LocaleData::DATES[$this->language];
        $values = [];
        foreach (array_intersect_key($this->fields, array_flip(self::DATE_FIELDS)) as $field => $width) {
            $values[$field] = match ($field) {
                'weekday' => self::name($names['weekdays'], $names['shortWeekdays'], (int) $moment->format('w'), $width),
                'year' => $width === '2-digit' ? $moment->format('y') : (string) (int) $moment->format('Y'),
                'month' => in_array($width, self::TEXT, true)
                    ? self::name($names['months'], $names['shortMonths'], (int) $moment->format('n') - 1, $width)
                    : $moment->format($this->isPadded($width) ? 'm' : 'n'),
                default => $moment->format($this->isPadded($width) ? 'd' : 'j'),
            };
        }

        return $this->language === 'en' ? $this->englishDate($values) : $this->portugueseDate($values);
    }

    private function hasTextMonth(): bool
    {
        return in_array($this->fields['month'] ?? null, self::TEXT, true);
    }

    private function isPadded(string $width): bool
    {
        $isNumericDate = isset($this->fields['month']) && !$this->hasTextMonth() && (isset($this->fields['day']) || isset($this->fields['year']));

        return $width === '2-digit' || ($this->language === 'pt' && $isNumericDate);
    }

    /**
     * @param list<string> $long
     * @param list<string> $short
     */
    private static function name(array $long, array $short, int $index, string $width): string
    {
        return match ($width) {
            'long' => $long[$index],
            'short' => $short[$index],
            default => strtoupper(substr($long[$index], 0, 1)),
        };
    }

    /**
     * @param array<string,string> $values
     * @return list<array{string,string}>
     */
    private function englishDate(array $values): array
    {
        if (!$this->hasTextMonth()) {
            return self::join($values, ['weekday' => ', ', 'month' => '/', 'day' => '/', 'year' => '']);
        }

        return self::join($values, ['weekday' => ', ', 'month' => ' ', 'day' => ', ', 'year' => '']);
    }

    /**
     * @param array<string,string> $values
     * @return list<array{string,string}>
     */
    private function portugueseDate(array $values): array
    {
        $separator = $this->hasTextMonth() ? ' de ' : '/';

        return self::join($values, ['weekday' => ', ', 'day' => $separator, 'month' => $separator, 'year' => '']);
    }

    /**
     * @param array<string,string> $values
     * @param array<string,string> $separators
     * @return list<array{string,string}>
     */
    private static function join(array $values, array $separators): array
    {
        $parts = [];
        $pending = null;
        foreach ($separators as $field => $separator) {
            if (!isset($values[$field])) {
                continue;
            }
            if ($pending !== null) {
                $parts[] = ['literal', $pending];
            }
            $parts[] = [$field, $values[$field]];
            $pending = $separator;
        }

        return $parts;
    }

    /** @return list<array{string,string}> */
    private function clockParts(DateTimeImmutable $moment, int $milliseconds): array
    {
        $values = [];
        if (isset($this->fields['hour'])) {
            $isPadded = $this->fields['hour'] === '2-digit' || !$this->isTwelveHour;
            $values['hour'] = $moment->format($this->isTwelveHour ? ($isPadded ? 'h' : 'g') : 'H');
        }
        if (isset($this->fields['minute'])) {
            $isAlone = !isset($this->fields['hour']) && !isset($this->fields['second']);
            $values['minute'] = $isAlone ? (string) (int) $moment->format('i') : $moment->format('i');
        }
        if (isset($this->fields['second'])) {
            $values['second'] = isset($this->fields['minute']) ? $moment->format('s') : (string) (int) $moment->format('s');
        }
        $parts = self::join($values, ['hour' => ':', 'minute' => ':', 'second' => '']);
        if (isset($this->fields['fractionalSecondDigits'])) {
            $fraction = substr(sprintf('%03d', $milliseconds), 0, $this->fields['fractionalSecondDigits']);
            $parts = [...$parts, ...($parts === [] ? [] : [['literal', LocaleData::NUMBERS[$this->language]['decimal']]]), ['fractionalSecond', $fraction]];
        }

        return isset($values['hour']) && $this->isTwelveHour ? [...$parts, ['literal', self::DAY_PERIOD_GAP], ['dayPeriod', $moment->format('A')]] : $parts;
    }

    private function zoneName(DateTimeImmutable $moment): string
    {
        $width = $this->fields['timeZoneName'];
        $isLong = str_starts_with($width, 'long');
        if (!str_ends_with($width, 'Offset')) {
            $known = $isLong ? LocaleData::DATES[$this->language]['zones'][$this->timeZone->getName()] ?? null : $this->abbreviation($moment);
            if ($known !== null) {
                return $known;
            }
        }
        if ($moment->getOffset() === 0) {
            return 'GMT';
        }

        return 'GMT' . ($isLong ? $moment->format('P') : preg_replace(['/([+-])0/', '/:00$/'], ['$1', ''], $moment->format('P')));
    }

    private function abbreviation(DateTimeImmutable $moment): ?string
    {
        $zone = $this->timeZone->getName();

        return match (true) {
            $zone === 'UTC' => 'UTC',
            $this->language === 'pt' && $zone === 'America/Sao_Paulo' => $moment->format('I') === '1' ? 'BRST' : 'BRT',
            $this->language === 'en' && preg_match('/^(?:[ECMP][SD]T|AK[SD]T|HST)$/D', $moment->format('T')) === 1 => $moment->format('T'),
            default => null,
        };
    }

    /** @return array<string,mixed> */
    public function resolvedOptions(): array
    {
        $isStyled = $this->dateStyle !== null || $this->timeStyle !== null;
        $fields = $this->fields;
        if (isset($fields['hour'])) {
            $fields['hour'] = $this->isTwelveHour ? $fields['hour'] : '2-digit';
        }
        foreach (['month', 'day'] as $field) {
            if (isset($fields[$field]) && $fields[$field] === 'numeric' && $this->isPadded('numeric')) {
                $fields[$field] = '2-digit';
            }
        }

        return array_filter([
            'locale' => $this->locale,
            'calendar' => 'gregory',
            'numberingSystem' => 'latn',
            'timeZone' => $this->timeZone->getName(),
            'hourCycle' => isset($fields['hour']) ? $this->hourCycle : null,
            'hour12' => isset($fields['hour']) ? $this->isTwelveHour : null,
            ...($isStyled ? ['dateStyle' => $this->dateStyle, 'timeStyle' => $this->timeStyle] : $fields),
        ], static fn(mixed $value) => $value !== null);
    }
}
