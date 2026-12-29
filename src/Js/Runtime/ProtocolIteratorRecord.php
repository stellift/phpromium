<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class ProtocolIteratorRecord extends IteratorRecord
{
    private readonly mixed $next;

    public function __construct(private readonly Engine $engine, private readonly JsObject $iterator)
    {
        $this->next = $iterator->get('next');
    }

    public function advance(): bool
    {
        $result = $this->engine->call($this->next, $this->iterator, [], 'iterator.next');
        if (!$result instanceof JsObject) {
            $this->engine->throwError('TypeError', 'The iterator result is not an object');
        }
        $done = Conversions::truthy($result->get('done'));
        $this->value = $done ? null : $result->get('value');
        $this->returnValue = $done ? $result->get('value') : null;

        return !$done;
    }

    public function close(): void
    {
        $return = $this->iterator->get('return');
        if ($return instanceof JsFunction) {
            $return->call($this->iterator, []);
        }
    }
}
