<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class RegisteredProperty
{
    private function __construct(public string $name, public bool $isInherited, public ?string $initialValue) {}

    public static function parse(string $name, string $body): self
    {
        $isInherited = !preg_match('/inherits\s*:\s*false/i', $body);
        $initialValue = preg_match('/initial-value\s*:\s*([^;]*)/i', $body, $match) ? trim($match[1]) : null;

        return new self(trim($name), $isInherited, $initialValue);
    }
}
