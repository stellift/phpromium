<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Closure;
use Phpromium\Js\Engine;
use TypeError;

final class NativeFunction extends JsFunction
{
    private const MIN_LENGTH_WITH_NATIVE_CALLBACK = 4;
    private const MIN_LENGTH_THAT_WARMS_CALLBACK = 256;

    public int $fastEntry = 0;
    public ?ScriptFunction $replacement = null;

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
        if ($this->replacement !== null && $this->canReplace($self, $arguments)) {
            return $this->replacement->call($self, $arguments);
        }
        try {
            return ($this->body)($self, $arguments, null);
        } catch (TypeError $error) {
            $this->failInvocation($error);
        }
    }

    private function canReplace(mixed $self, array $arguments): bool
    {
        return $self instanceof JsArray
            && $self->prototype === $this->engine->realm->arrayPrototype
            && self::isWorthReplacing($arguments[0] ?? null, count($self->items))
            && count($arguments) <= $this->replacement->code->literal->parameterCount;
    }

    public static function isWorthReplacing(mixed $callback, int $length): bool
    {
        return $callback instanceof ScriptFunction
            && $length >= ($callback->code->nativeEntry === 0 ? self::MIN_LENGTH_THAT_WARMS_CALLBACK : self::MIN_LENGTH_WITH_NATIVE_CALLBACK);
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
