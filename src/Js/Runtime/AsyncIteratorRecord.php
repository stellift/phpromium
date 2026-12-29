<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class AsyncIteratorRecord
{
    private readonly mixed $next;

    public function __construct(private readonly Engine $engine, private readonly JsObject $iterator, private readonly bool $isSync)
    {
        $this->next = $iterator->get('next');
    }

    public function advance(): mixed
    {
        return $this->adapt($this->engine->call($this->next, $this->iterator, [], 'iterator.next'));
    }

    public function resume(string $mode, mixed $value): mixed
    {
        if ($mode === JsGenerator::NEXT) {
            return $this->adapt($this->engine->call($this->next, $this->iterator, [$value], 'iterator.next'));
        }
        $method = $this->iterator->get($mode);
        if ($method instanceof JsFunction) {
            return $this->adapt($method->call($this->iterator, [$value]));
        }

        return $mode === JsGenerator::THROW ? throw new JsThrow($value) : $this->engine->iteration->result($value, true);
    }

    public function close(): mixed
    {
        $return = $this->iterator->get('return');

        return $return instanceof JsFunction ? $return->call($this->iterator, []) : null;
    }

    private function adapt(mixed $result): mixed
    {
        if (!$this->isSync || !$result instanceof JsObject) {
            return $result;
        }
        $isDone = Conversions::truthy($result->get('done'));
        $promise = new JsPromise($this->engine);
        JsPromise::resolved($this->engine, $result->get('value'))->subscribe(
            fn(mixed $value) => $promise->resolve($this->engine->iteration->result($value, $isDone)),
            $promise->reject(...),
        );

        return $promise;
    }
}
