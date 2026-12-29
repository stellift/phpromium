<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\NativeFunction;

final class InterfaceRegistry
{
    private const LOCKED = JsObject::HIDDEN | JsObject::READ_ONLY | JsObject::LOCKED;

    /** @var array<string,JsObject> */
    private array $prototypes = [];
    /** @var array<string,NativeFunction> */
    private array $constructors = [];

    public function __construct(private readonly Engine $engine) {}

    /** @param ?Closure(mixed, list<mixed>, ?JsObject): mixed $construct */
    public function define(string $name, ?string $parent = null, ?Closure $construct = null, int $arity = 0): JsObject
    {
        $prototype = new JsObject($parent === null ? $this->engine->realm->objectPrototype : $this->prototypes[$parent]);
        $constructor = new NativeFunction($this->engine, $name, $arity, $construct ?? $this->rejectConstruction(...), true);
        if ($parent !== null) {
            $constructor->prototype = $this->constructors[$parent];
        }
        $constructor->define('prototype', $prototype, self::LOCKED);
        $prototype->define('constructor', $constructor, JsObject::HIDDEN);
        $prototype->define(JsSymbol::TO_STRING_TAG, $name, JsObject::HIDDEN | JsObject::READ_ONLY);
        $this->engine->realm->global->define($name, $constructor, JsObject::HIDDEN);
        $this->constructors[$name] = $constructor;

        return $this->prototypes[$name] = $prototype;
    }

    public function prototype(string $name): JsObject
    {
        return $this->prototypes[$name];
    }

    public function constructor(string $name): NativeFunction
    {
        return $this->constructors[$name];
    }

    private function rejectConstruction(): never
    {
        $this->engine->throwError('TypeError', 'Illegal constructor');
    }
}
