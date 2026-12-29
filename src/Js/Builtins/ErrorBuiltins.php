<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\JsError;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\StackTrace;

final class ErrorBuiltins extends BuiltinSet
{
    public function install(JsObject $global): void
    {
        $base = null;
        foreach ($this->engine->realm->errorPrototypes as $type => $prototype) {
            $constructor = $this->constructor($global, $type, 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($type, $prototype): JsError {
                $errors = $type === 'AggregateError' ? array_shift($arguments) : null;
                $error = $this->create($this->engine->prototypeFor($newTarget, $prototype), $arguments);
                if ($errors !== null) {
                    $error->define('errors', $errors, JsObject::HIDDEN);
                }
                return $error;
            });
            $prototype->define('name', $type, JsObject::HIDDEN);
            $prototype->define('message', '', JsObject::HIDDEN);
            $constructor->prototype = $base ?? $constructor->prototype;
            $base ??= $constructor;
        }
        $this->method($base, 'captureStackTrace', 1, static function (mixed $self, array $arguments): void {
            if (($arguments[0] ?? null) instanceof JsObject) {
                $arguments[0]->define('stack', Inspector::formatError($arguments[0]) . StackTrace::capture(), JsObject::HIDDEN);
            }
        });
        $base->define('stackTraceLimit', 10);
        $this->method($this->engine->realm->errorPrototypes['Error'], 'toString', 0, static fn(JsObject $self) => Inspector::formatError($self));
    }

    private function create(JsObject $prototype, array $arguments): JsError
    {
        $error = new JsError($prototype);
        if (($arguments[0] ?? null) !== null) {
            $error->define('message', $this->string($arguments[0]), JsObject::HIDDEN);
        }
        if (($arguments[1] ?? null) instanceof JsObject && $arguments[1]->has('cause')) {
            $error->define('cause', $arguments[1]->get('cause'), JsObject::HIDDEN);
        }
        $error->define('stack', Inspector::formatError($error) . StackTrace::capture(), JsObject::HIDDEN);

        return $error;
    }
}
