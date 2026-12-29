<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsObject;

final class LiteralTemplate
{
    /** @param array<string|int,mixed> $values */
    public function __construct(
        private readonly bool $isArray,
        private readonly array $values,
        private readonly bool $isNested,
    ) {}

    public function isShallow(): bool
    {
        return !$this->isNested;
    }

    public function instantiate(Engine $engine): JsObject
    {
        $values = $this->values;
        if ($this->isNested) {
            foreach ($values as $key => $value) {
                if ($value instanceof self) {
                    $values[$key] = $value->instantiate($engine);
                }
            }
        }

        return $this->isArray ? $engine->newArray($values) : $engine->newObject($values);
    }

    public function __serialize(): array
    {
        return [$this->isArray, $this->values, $this->isNested];
    }

    public function __unserialize(array $data): void
    {
        [$this->isArray, $this->values, $this->isNested] = $data;
    }
}
