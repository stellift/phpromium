<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsPrimitiveWrapper extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly string|int|float|bool $value)
    {
        parent::__construct($prototype);
        if (is_string($value)) {
            $this->define('length', Strings::length($value), self::HIDDEN | self::READ_ONLY);
        }
    }

    public function className(): string
    {
        return is_string($this->value) ? 'String' : (is_bool($this->value) ? 'Boolean' : 'Number');
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (is_int($key) && is_string($this->value)) {
            return Strings::at($this->value, $key);
        }

        return parent::get($key, $receiver);
    }
}
