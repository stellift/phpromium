<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class GeneratorIteratorRecord extends IteratorRecord
{
    public function __construct(private readonly JsGenerator $generator) {}

    public function advance(): bool
    {
        return $this->resume(JsGenerator::NEXT, null);
    }

    public function resume(string $mode, mixed $value): bool
    {
        [$value, $isDone] = $this->generator->resume($mode, $value);
        $this->value = $isDone ? null : $value;
        $this->returnValue = $isDone ? $value : null;

        return !$isDone;
    }

    public function close(): void
    {
        $this->generator->resume(JsGenerator::RETURN, null);
    }
}
