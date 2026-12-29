<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

abstract class IteratorRecord
{
    public mixed $value = null;
    public mixed $returnValue = null;

    abstract public function advance(): bool;

    public function close(): void {}
}
