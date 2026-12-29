<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class ArrayIteratorRecord extends IteratorRecord
{
    private int $index = 0;

    public function __construct(private readonly JsArray $array) {}

    public function advance(): bool
    {
        $exists = $this->index < count($this->array->items);
        $this->value = $exists ? $this->array->items[$this->index] ?? $this->array->get($this->index) : null;
        $this->index++;

        return $exists;
    }
}
