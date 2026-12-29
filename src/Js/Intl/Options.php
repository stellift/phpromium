<?php

declare(strict_types=1);

namespace Phpromium\Js\Intl;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;

final class Options
{
    private readonly ?JsObject $source;

    public function __construct(private readonly Engine $engine, mixed $source)
    {
        if ($source === JsNull::Null) {
            $engine->throwError('TypeError', 'Cannot convert undefined or null to object');
        }
        $this->source = $source instanceof JsObject ? $source : null;
    }

    public function none(): self
    {
        return new self($this->engine, null);
    }

    /** @param list<string> $allowed */
    public function choice(string $name, array $allowed, ?string $default = null): ?string
    {
        $value = $this->text($name);
        if ($value !== null && !in_array($value, $allowed, true)) {
            $this->engine->throwError('RangeError', "Value $value out of range for Intl options property $name");
        }

        return $value ?? $default;
    }

    public function text(string $name): ?string
    {
        $value = $this->source?->get($name);

        return $value === null ? null : $this->engine->conversions->toString($value);
    }

    public function flag(string $name): ?bool
    {
        $value = $this->source?->get($name);

        return $value === null ? null : Conversions::truthy($value);
    }

    public function integer(string $name, int $minimum, int $maximum): ?int
    {
        $value = $this->source?->get($name);
        if ($value === null) {
            return null;
        }
        $number = $this->engine->conversions->toNumber($value);
        if (is_nan((float) $number) || $number < $minimum || $number > $maximum) {
            $this->engine->throwError('RangeError', "$name value is out of range.");
        }

        return (int) floor($number);
    }

    public function fail(string $type, string $message): never
    {
        $this->engine->throwError($type, $message);
    }
}
