<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class ListIteratorRecord extends IteratorRecord
{
    private int $index = 0;

    /** @param list<mixed> $values */
    public function __construct(private readonly array $values) {}

    public function advance(): bool
    {
        $exists = $this->index < count($this->values);
        $this->value = $exists ? $this->values[$this->index++] : null;

        return $exists;
    }
}
