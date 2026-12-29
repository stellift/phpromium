<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class JsFunctionProxy extends JsFunction implements ProxyObject
{
    use InterceptsAccess;

    public function call(mixed $self, array $arguments): mixed
    {
        $trap = $this->trap('apply');

        return $trap === null ? $this->target->call($self, $arguments) : $this->run($trap, [$self, $this->engine->newArray($arguments)]);
    }

    public function construct(array $arguments, JsObject $newTarget): JsObject
    {
        $trap = $this->trap('construct');
        if ($trap === null) {
            return $this->target->construct($arguments, $newTarget === $this ? $this->target : $newTarget);
        }
        $created = $this->run($trap, [$this->engine->newArray($arguments), $newTarget]);

        return $created instanceof JsObject ? $created : $this->engine->throwError('TypeError', 'proxy [[Construct]] must return an object');
    }

    public function isConstructor(): bool
    {
        return $this->target->isConstructor();
    }

    public function displayName(): string
    {
        return $this->target->displayName();
    }
}
