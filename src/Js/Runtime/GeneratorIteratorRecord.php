<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class GeneratorIteratorRecord extends IteratorRecord
{
    public function __construct(private readonly JsGenerator $generator) {}

    public function advance(): bool
    {
        [$value, $done] = $this->generator->resume(JsGenerator::NEXT, null);
        $this->value = $done ? null : $value;
        $this->returnValue = $done ? $value : null;

        return !$done;
    }

    public function close(): void
    {
        $this->generator->resume(JsGenerator::RETURN, null);
    }
}
