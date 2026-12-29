<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class ProtocolIteratorRecord extends IteratorRecord
{
    private readonly mixed $next;
    private bool $isDone = false;

    public function __construct(private readonly Engine $engine, private readonly JsObject $iterator)
    {
        $this->next = $iterator->get('next');
    }

    public function advance(): bool
    {
        if ($this->isDone) {
            $this->value = null;
            return false;
        }
        $this->isDone = true;

        return $this->accept($this->engine->call($this->next, $this->iterator, [], 'iterator.next'));
    }

    public function resume(string $mode, mixed $value): bool
    {
        if ($mode === JsGenerator::NEXT) {
            return $this->accept($this->engine->call($this->next, $this->iterator, [$value], 'iterator.next'));
        }
        $method = $this->iterator->get($mode);
        if (!$method instanceof JsFunction) {
            return parent::resume($mode, $value);
        }

        return $this->accept($method->call($this->iterator, [$value]));
    }

    private function accept(mixed $result): bool
    {
        if (!$result instanceof JsObject) {
            $this->engine->throwError('TypeError', 'The iterator result is not an object');
        }
        $this->isDone = Conversions::truthy($result->get('done'));
        $value = $result->get('value');
        $this->value = $this->isDone ? null : $value;
        $this->returnValue = $this->isDone ? $value : null;

        return !$this->isDone;
    }

    public function close(): void
    {
        if ($this->isDone) {
            return;
        }
        $this->isDone = true;
        $return = $this->iterator->get('return');
        if ($return instanceof JsFunction) {
            $return->call($this->iterator, []);
        }
    }
}
