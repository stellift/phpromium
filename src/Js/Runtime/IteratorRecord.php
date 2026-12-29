<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

abstract class IteratorRecord
{
    public mixed $value = null;
    public mixed $returnValue = null;

    abstract public function advance(): bool;

    public function resume(string $mode, mixed $value): bool
    {
        return match ($mode) {
            JsGenerator::NEXT => $this->advance(),
            JsGenerator::THROW => throw new JsThrow($value),
            JsGenerator::RETURN => throw new GeneratorReturn($value),
        };
    }

    public function close(): void {}
}
