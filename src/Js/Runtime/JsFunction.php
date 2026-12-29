<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

abstract class JsFunction extends JsObject
{
    /** @param list<mixed> $arguments */
    abstract public function call(mixed $self, array $arguments): mixed;

    /** @param list<mixed> $arguments */
    abstract public function construct(array $arguments, JsObject $newTarget): JsObject;

    abstract public function isConstructor(): bool;

    abstract public function displayName(): string;

    public function className(): string
    {
        return 'Function';
    }
}
