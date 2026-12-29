<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Closure;
use Phpromium\Js\Runtime\BoundFunction;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsSymbol;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\ScriptFunction;

final class FunctionBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $engine = $this->engine;
        $prototype = $engine->realm->functionPrototype;
        $this->constructor($global, 'Function', 1, $prototype, $this->creator('function'));
        $this->installKind('AsyncFunction', 'async function', $engine->realm->asyncFunctionPrototype);
        $this->installKind('GeneratorFunction', 'function*', $engine->realm->generatorFunctionPrototype, $engine->realm->generatorPrototype);
        $this->installKind('AsyncGeneratorFunction', 'async function*', $engine->realm->asyncGeneratorFunctionPrototype, $engine->realm->asyncGeneratorPrototype);
        $this->method($prototype, '[Symbol.hasInstance]', 1, static fn(mixed $self, array $arguments) => $engine->operators->hasInstance($self, $arguments[0] ?? null), JsSymbol::HAS_INSTANCE);
        $this->method($prototype, 'call', 1, static fn(JsFunction $self, array $arguments) => $self->call(array_shift($arguments), $arguments));
        $this->method($prototype, 'apply', 2, static function (JsFunction $self, array $arguments) use ($engine): mixed {
            $list = $arguments[1] ?? null;
            return $self->call($arguments[0] ?? null, $list === null || $list === JsNull::Null ? [] : ArrayBuiltins::listFrom($engine, $list));
        });
        $this->method($prototype, 'bind', 1, static fn(JsFunction $self, array $arguments) => new BoundFunction($self, array_shift($arguments), $arguments));
        $this->method($prototype, 'toString', 0, static fn(JsFunction $self) => $self instanceof ScriptFunction
            ? $self->code->literal->sourceText()
            : "function {$self->displayName()}() { [native code] }");
    }

    private function creator(string $keyword): Closure
    {
        return function (mixed $self, array $arguments) use ($keyword): ScriptFunction {
            $body = $this->string(array_pop($arguments) ?? '');

            return $this->engine->createFunction(array_map($this->string(...), $arguments), $body, $keyword);
        };
    }

    private function installKind(string $name, string $keyword, JsObject $prototype, ?JsObject $instances = null): void
    {
        $constructor = new NativeFunction($this->engine, $name, 1, $this->creator($keyword), true);
        $constructor->define('prototype', $prototype, JsObject::HIDDEN | JsObject::READ_ONLY | JsObject::LOCKED);
        $prototype->define('constructor', $constructor, JsObject::HIDDEN | JsObject::READ_ONLY);
        $prototype->define(JsSymbol::TO_STRING_TAG, $name, JsObject::HIDDEN | JsObject::READ_ONLY);
        if ($instances !== null) {
            $prototype->define('prototype', $instances, JsObject::HIDDEN | JsObject::READ_ONLY);
            $instances->define('constructor', $prototype, JsObject::HIDDEN | JsObject::READ_ONLY);
        }
    }
}
