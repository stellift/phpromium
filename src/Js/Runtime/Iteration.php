<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class Iteration
{
    public function __construct(private readonly Engine $engine) {}

    public function open(mixed $iterable): IteratorRecord
    {
        if ($iterable instanceof IteratorRecord) {
            return $iterable;
        }
        if ($iterable instanceof JsArray) {
            return new ArrayIteratorRecord($iterable);
        }
        if (is_string($iterable)) {
            return new ListIteratorRecord(Strings::characters($iterable));
        }
        $method = $iterable instanceof JsObject ? $iterable->get(JsSymbol::ITERATOR) : null;
        if (!$method instanceof JsFunction) {
            $this->engine->throwError('TypeError', Inspector::summary($iterable) . ' is not iterable');
        }

        return $this->wrap($method->call($iterable, []));
    }

    private function wrap(mixed $iterator): IteratorRecord
    {
        return match (true) {
            $iterator instanceof JsGenerator => new GeneratorIteratorRecord($iterator),
            $iterator instanceof JsIterator => new NativeIteratorRecord($iterator),
            $iterator instanceof JsObject => new ProtocolIteratorRecord($this->engine, $iterator),
            default => $this->engine->throwError('TypeError', 'The iterator is not an object'),
        };
    }

    public function keys(mixed $object): IteratorRecord
    {
        if (is_string($object)) {
            return new ListIteratorRecord(array_map('strval', array_keys(Strings::characters($object))));
        }
        $keys = [];
        for ($current = $object instanceof JsObject ? $object : null; $current !== null; $current = $current->prototype) {
            foreach ($current->enumerableKeys() as $key) {
                $keys[$key] = (string) $key;
            }
        }

        return new ListIteratorRecord(array_values($keys));
    }

    /** @return list<mixed> */
    public function toList(mixed $iterable): array
    {
        if ($iterable instanceof JsArray) {
            return $iterable->items;
        }
        $record = $this->open($iterable);
        $values = [];
        while ($record->advance()) {
            $values[] = $record->value;
        }

        return $values;
    }
}
