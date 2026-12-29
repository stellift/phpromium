<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class DateField
{
    private const PLACEHOLDERS = [
        'date' => 'dd/mm/aaaa',
        'time' => '--:--',
        'datetime-local' => 'dd/mm/aaaa, --:--',
        'month' => '--------- de ----',
        'week' => 'Semana --, ----',
    ];
    private const PART_COUNTS = ['date' => 3, 'time' => 2, 'datetime-local' => 5, 'month' => 2, 'week' => 2];
    private const PATTERNS = [
        'date' => '/^(?<year>\d{4,})-(?<month>\d\d)-(?<day>\d\d)$/',
        'time' => '/^(?<time>\d\d:\d\d)/',
        'datetime-local' => '/^(?<year>\d{4,})-(?<month>\d\d)-(?<day>\d\d)[T ](?<time>\d\d:\d\d)/',
        'month' => '/^(?<year>\d{4,})-(?<month>0[1-9]|1[0-2])$/',
        'week' => '/^(?<year>\d{4,})-W(?<week>\d\d)$/',
    ];
    private const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    private const PART_PADDING = 2;
    private const ICON_PADDING = 2;
    private const CLOCK_GAP = 10;
    private const CALENDAR_GAP_EM = 1.17;

    public static function is(Node $control): bool
    {
        return $control->tag === 'input' && isset(self::PLACEHOLDERS[FormControl::type($control)]);
    }

    public static function text(Node $control): string
    {
        $type = FormControl::type($control);
        if (!preg_match(self::PATTERNS[$type], FormControl::value($control), $match)) {
            return self::PLACEHOLDERS[$type];
        }

        return match ($type) {
            'date' => "{$match['day']}/{$match['month']}/{$match['year']}",
            'time' => $match['time'],
            'datetime-local' => "{$match['day']}/{$match['month']}/{$match['year']}, {$match['time']}",
            'month' => self::MONTHS[(int) $match['month'] - 1] . " de {$match['year']}",
            'week' => "Semana {$match['week']}, {$match['year']}",
        };
    }

    public static function width(Node $control, Font $font, float $fontSize): float
    {
        $type = FormControl::type($control);
        $gap = $type === 'time' ? self::CLOCK_GAP : $fontSize * self::CALENDAR_GAP_EM;

        return $font->width(self::PLACEHOLDERS[$type], $fontSize) + self::PART_COUNTS[$type] * self::PART_PADDING + $gap + $fontSize + self::ICON_PADDING;
    }

    public static function height(float $lineHeight, float $fontSize): float
    {
        return max($lineHeight, $fontSize + self::ICON_PADDING);
    }
}
