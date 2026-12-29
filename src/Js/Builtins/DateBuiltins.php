<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\JsDate;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;

final class DateBuiltins extends BuiltinSet
{
    private const COMPONENTS = ['FullYear' => 'Y', 'Month' => 'n', 'Date' => 'j', 'Hours' => 'G', 'Minutes' => 'i', 'Seconds' => 's', 'Day' => 'w'];
    private const SETTERS = ['FullYear' => 0, 'Month' => 1, 'Date' => 2, 'Hours' => 3, 'Minutes' => 4, 'Seconds' => 5, 'Milliseconds' => 6];

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->datePrototype;
        $date = $this->constructor($global, 'Date', 7, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): mixed {
            if ($newTarget === null) {
                return self::format('D M d Y H:i:s \G\M\TO', self::now());
            }
            return new JsDate($this->engine->prototypeFor($newTarget, $prototype), $this->timeFrom($arguments));
        });
        $this->method($date, 'now', 0, static fn() => self::now());
        $this->method($date, 'parse', 1, fn(mixed $self, array $arguments) => self::parse($this->string($arguments[0] ?? null)));
        $this->method($date, 'UTC', 7, fn(mixed $self, array $arguments) => self::compose(array_map($this->number(...), $arguments), true));
        $this->installComponents($prototype);
        $this->installFormatting($prototype);
    }

    private static function now(): int
    {
        return (int) (microtime(true) * 1000);
    }

    private function timeFrom(array $arguments): int|float
    {
        if (count($arguments) > 1) {
            return self::compose(array_map($this->number(...), $arguments), false);
        }
        if ($arguments === []) {
            return self::now();
        }
        $value = $arguments[0] instanceof JsDate ? $arguments[0]->time : $this->engine->conversions->toPrimitive($arguments[0]);

        return is_string($value) ? self::parse($value) : $this->number($value);
    }

    private static function parse(string $text): int|float
    {
        $isDateOnly = preg_match('/^\d{4}(-\d\d){0,2}$/', $text) === 1;
        $padded = $isDateOnly ? str_pad($text, 10, substr('0000-01-01', strlen($text))) . 'T00:00:00Z' : $text;
        $date = date_create_immutable($padded);

        return $date === false || $text === '' ? NAN : $date->getTimestamp() * 1000 + (int) $date->format('v');
    }

    /** @param list<int|float> $parts */
    private static function compose(array $parts, bool $isUtc): int|float
    {
        foreach ($parts as $part) {
            if (!is_finite($part)) {
                return NAN;
            }
        }
        [$year, $month, $day, $hours, $minutes, $seconds, $milliseconds] = array_map(intval(...), $parts) + [1970, 0, 1, 0, 0, 0, 0];
        $year += $year >= 0 && $year <= 99 ? 1900 : 0;
        $make = $isUtc ? gmmktime(...) : mktime(...);

        return $make($hours, $minutes, $seconds, $month + 1, $day, $year) * 1000 + $milliseconds;
    }

    private static function format(string $format, int|float $time, bool $isUtc = false): string
    {
        $seconds = (int) floor($time / 1000);

        return $isUtc ? gmdate($format, $seconds) : date($format, $seconds);
    }

    private static function milliseconds(int|float $time): int
    {
        return (int) ($time - floor($time / 1000) * 1000);
    }

    /** @return list<int> */
    private static function decompose(int|float $time, bool $isUtc): array
    {
        $parts = array_map(intval(...), explode(' ', self::format('Y n j G i s', $time, $isUtc)));
        $parts[1]--;

        return [...$parts, self::milliseconds($time)];
    }

    private function installComponents(JsObject $prototype): void
    {
        foreach (['getTime', 'valueOf'] as $name) {
            $this->method($prototype, $name, 0, static fn(JsDate $self) => $self->time);
        }
        $this->method($prototype, 'setTime', 1, fn(JsDate $self, array $arguments) => $self->time = $this->number($arguments[0] ?? null));
        $this->method($prototype, 'getTimezoneOffset', 0, static fn(JsDate $self) => intdiv(-(int) self::format('Z', $self->time), 60));
        foreach (['' => false, 'UTC' => true] as $prefix => $isUtc) {
            foreach (self::COMPONENTS as $name => $format) {
                $this->method($prototype, "get$prefix$name", 0, static fn(JsDate $self) => is_nan($self->time) ? NAN : (int) self::format($format, $self->time, $isUtc) - ($name === 'Month' ? 1 : 0));
            }
            $this->method($prototype, "get{$prefix}Milliseconds", 0, static fn(JsDate $self) => is_nan($self->time) ? NAN : self::milliseconds($self->time));
            foreach (self::SETTERS as $name => $position) {
                $this->method($prototype, "set$prefix$name", 1, function (JsDate $self, array $arguments) use ($position, $isUtc): int|float {
                    $parts = array_replace(self::decompose(is_nan($self->time) ? 0 : $self->time, $isUtc), array_combine(
                        range($position, $position + count($arguments) - 1),
                        array_map($this->number(...), $arguments),
                    ));
                    return $self->time = self::compose($parts, $isUtc);
                });
            }
        }
    }

    private function installFormatting(JsObject $prototype): void
    {
        $formats = [
            'toString' => 'D M d Y H:i:s \G\M\TO', 'toDateString' => 'D M d Y', 'toTimeString' => 'H:i:s \G\M\TO',
            'toLocaleString' => 'd/m/Y, H:i:s', 'toLocaleDateString' => 'd/m/Y', 'toLocaleTimeString' => 'H:i:s',
        ];
        foreach ($formats as $name => $format) {
            $this->method($prototype, $name, 0, static fn(JsDate $self) => is_nan($self->time) ? 'Invalid Date' : self::format($format, $self->time));
        }
        $this->method($prototype, 'toUTCString', 0, static fn(JsDate $self) => self::format('D, d M Y H:i:s \G\M\T', $self->time, true));
        $this->method($prototype, 'toISOString', 0, function (JsDate $self): string {
            if (is_nan($self->time)) {
                $this->fail('RangeError', 'Invalid time value');
            }
            return self::format('Y-m-d\TH:i:s', $self->time, true) . sprintf('.%03dZ', self::milliseconds($self->time));
        });
        $this->method($prototype, 'toJSON', 1, static fn(JsDate $self) => is_nan($self->time) ? JsNull::Null : $self->get('toISOString')->call($self, []));
    }
}
