<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\BoundFunction;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ScriptFunction;

final class FunctionBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $engine = $this->engine;
        $prototype = $engine->realm->functionPrototype;
        $this->constructor($global, 'Function', 1, $prototype, function (mixed $self, array $arguments) use ($engine): mixed {
            $body = $this->string(array_pop($arguments) ?? '');

            return $engine->createFunction(array_map($this->string(...), $arguments), $body);
        });
        $this->method($prototype, 'call', 1, static fn(JsFunction $self, array $arguments) => $self->call(array_shift($arguments), $arguments));
        $this->method($prototype, 'apply', 2, static function (JsFunction $self, array $arguments) use ($engine): mixed {
            $list = $arguments[1] ?? null;
            return $self->call($arguments[0] ?? null, $list === null || $list === JsNull::Null ? [] : ArrayBuiltins::listFrom($engine, $list));
        });
        $this->method($prototype, 'bind', 1, static fn(JsFunction $self, array $arguments) => new BoundFunction($self, array_shift($arguments), $arguments));
        $this->method($prototype, 'toString', 0, static fn(JsFunction $self) => $self instanceof ScriptFunction
            ? $self->code->literal->sourceText
            : "function {$self->displayName()}() { [native code] }");
    }
}
