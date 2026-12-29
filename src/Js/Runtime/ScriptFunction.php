<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Syntax\FunctionLiteral;

final class ScriptFunction extends JsFunction
{
    /** @var list<ScriptFunction> */
    public array $fieldInitializers = [];
    private bool $hasOwnMetadata = false;

    public function __construct(
        private readonly Engine $engine,
        public readonly CodeObject $code,
        public readonly ?Scope $scope,
        public readonly ?JsObject $homeObject = null,
    ) {
        $literal = $code->literal;
        $this->prototype = $literal->isAsync || $literal->isGenerator ? $engine->realm->functionPrototypeOf($literal) : $engine->realm->functionPrototype;
    }

    public function call(mixed $self, array $arguments): mixed
    {
        $entry = $this->code->directEntry;

        return $entry === null ? $this->engine->invoke($this, $self, $arguments) : $entry($this->engine, $this, $self, $arguments, null, null);
    }

    public function construct(array $arguments, JsObject $newTarget): JsObject
    {
        $engine = $this->engine;
        $literal = $this->code->literal;
        if ($literal->kind === FunctionLiteral::DERIVED_CONSTRUCTOR) {
            return $literal->isImplicitConstructor && $this->prototype instanceof JsFunction
                ? $this->initialize($this->prototype->construct($arguments, $newTarget))
                : $engine->execute($this, $newTarget, $arguments, $newTarget);
        }
        $self = $this->initialize(new JsObject($engine->prototypeFor($newTarget, $engine->realm->objectPrototype)));
        $compiled = $this->code->compiled;
        $result = $compiled === null ? $engine->execute($this, $self, $arguments, $newTarget) : $compiled($engine, $this, $self, $arguments, $newTarget, null);

        return $result instanceof JsObject ? $result : $self;
    }

    public function initialize(JsObject $self): JsObject
    {
        foreach ($this->fieldInitializers as $initializer) {
            $this->engine->execute($initializer, $self, []);
        }

        return $self;
    }

    public function isConstructor(): bool
    {
        return $this->code->literal->isConstructor();
    }

    public function displayName(): string
    {
        return $this->code->literal->name;
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        $this->materialize($key);

        return parent::get($key, $receiver);
    }

    public function set(string|int $key, mixed $value): bool
    {
        $this->materialize($key);

        return parent::set($key, $value);
    }

    public function storeOwn(string|int $key, mixed $value): bool
    {
        $this->materialize($key);

        return parent::storeOwn($key, $value);
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        $this->materialize($key);
        parent::define($key, $value, $flags);
    }

    public function hasOwn(string|int $key): bool
    {
        $this->materialize($key);

        return parent::hasOwn($key);
    }

    private function materialize(string|int $key): void
    {
        if ($this->hasOwnMetadata || ($key !== 'prototype' && $key !== 'name' && $key !== 'length')) {
            return;
        }
        $this->hasOwnMetadata = true;
        $literal = $this->code->literal;
        parent::define('name', $literal->name, self::HIDDEN | self::READ_ONLY);
        parent::define('length', $literal->arity(), self::HIDDEN | self::READ_ONLY);
        if ($literal->isGenerator) {
            parent::define('prototype', $this->engine->newObject([], $literal->isAsync ? $this->engine->realm->asyncGeneratorPrototype : $this->engine->realm->generatorPrototype), self::HIDDEN);
        } elseif ($literal->isConstructor()) {
            $this->createPrototype($literal);
        }
    }

    private function createPrototype(FunctionLiteral $literal): void
    {
        $prototype = $this->engine->newObject();
        $prototype->define('constructor', $this, self::HIDDEN);
        parent::define('prototype', $prototype, $literal->isClassConstructor() ? self::HIDDEN | self::READ_ONLY : self::HIDDEN);
    }
}
