<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class NativeIteratorRecord extends IteratorRecord
{
    public function __construct(private readonly JsIterator $iterator) {}

    public function advance(): bool
    {
        $exists = $this->iterator->advance();
        $this->value = $exists ? $this->iterator->current() : null;

        return $exists;
    }
}
