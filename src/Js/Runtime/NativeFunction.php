<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;
use Phpromium\Js\Engine;
use TypeError;

final class NativeFunction extends JsFunction
{
    public int $fastEntry = 0;

    /** @param Closure(mixed, list<mixed>, ?JsObject): mixed $body */
    public function __construct(
        private readonly Engine $engine,
        private readonly string $name,
        int $arity,
        private readonly Closure $body,
        private readonly bool $isConstructor = false,
    ) {
        parent::__construct($engine->realm->functionPrototype);
        $this->properties = ['name' => $name, 'length' => $arity];
        $this->flags = ['name' => self::HIDDEN | self::READ_ONLY, 'length' => self::HIDDEN | self::READ_ONLY];
    }

    public function call(mixed $self, array $arguments): mixed
    {
        try {
            return ($this->body)($self, $arguments, null);
        } catch (TypeError $error) {
            $this->failInvocation($error);
        }
    }

    public function construct(array $arguments, JsObject $newTarget): JsObject
    {
        try {
            return ($this->body)(null, $arguments, $newTarget);
        } catch (TypeError $error) {
            $this->failInvocation($error);
        }
    }

    private function failInvocation(TypeError $error): never
    {
        $this->engine->throwError('TypeError', "Illegal invocation of {$this->name}: {$error->getMessage()}");
    }

    public function isConstructor(): bool
    {
        return $this->isConstructor;
    }

    public function displayName(): string
    {
        return $this->name;
    }
}
