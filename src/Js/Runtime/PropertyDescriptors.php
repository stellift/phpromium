<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class PropertyDescriptors
{
    private const FLAGS = ['enumerable' => JsObject::HIDDEN, 'writable' => JsObject::READ_ONLY, 'configurable' => JsObject::LOCKED];

    public function __construct(private readonly Engine $engine) {}

    public function describe(JsObject $object, string|int $key): ?JsObject
    {
        if ($object instanceof ProxyObject) {
            return $object->describeOwn($key);
        }
        if (!$object->hasOwn($key)) {
            return null;
        }
        $flags = $this->flagsOf($object, $key);
        $accessor = $object->accessors[$key] ?? null;
        $value = $accessor === null
            ? ['value' => $object->get($key), 'writable' => ($flags & JsObject::READ_ONLY) === 0]
            : ['get' => $accessor->getter, 'set' => $accessor->setter];

        return $this->engine->newObject($value + ['enumerable' => ($flags & JsObject::HIDDEN) === 0, 'configurable' => ($flags & JsObject::LOCKED) === 0]);
    }

    private function flagsOf(JsObject $object, string|int $key): int
    {
        if ($object instanceof JsPrimitiveWrapper && $object->character($key) !== null) {
            return JsObject::READ_ONLY | JsObject::LOCKED;
        }
        if (!$object instanceof JsArray || (!array_key_exists($key, $object->items) && $key !== 'length')) {
            return $object->flags[$key] ?? 0;
        }
        $restricted = $object->frozen ? JsObject::READ_ONLY | JsObject::LOCKED : 0;

        return $key === 'length' ? $restricted | JsObject::HIDDEN | JsObject::LOCKED : $restricted;
    }

    public function define(JsObject $target, string|int $key, JsObject $descriptor): bool
    {
        if ($target instanceof ProxyObject) {
            return $target->defineOwn($key, $descriptor);
        }
        $getter = $this->accessorFunction($descriptor, 'get');
        $setter = $this->accessorFunction($descriptor, 'set');
        $isAccessor = $descriptor->has('get') || $descriptor->has('set');
        if ($isAccessor && ($descriptor->has('value') || $descriptor->has('writable'))) {
            $this->engine->throwError('TypeError', 'Invalid property descriptor. Cannot both specify accessors and a value or writable attribute');
        }
        $exists = $target->hasOwn($key);
        $current = $exists ? $this->flagsOf($target, $key) : 0;
        if ($exists ? !$this->isAllowed($target, $key, $descriptor, $current) : !$target->isExtensible()) {
            return false;
        }
        $flags = 0;
        foreach (self::FLAGS as $name => $flag) {
            $isRestricted = $descriptor->has($name) ? !Conversions::truthy($descriptor->get($name)) : (!$exists || ($current & $flag) !== 0);
            $flags |= $isRestricted ? $flag : 0;
        }
        if ($isAccessor || (isset($target->accessors[$key]) && !$descriptor->has('value') && !$descriptor->has('writable'))) {
            $existing = $target->accessors[$key] ?? null;
            unset($target->accessors[$key]);
            $target->defineAccessor(
                $key,
                $descriptor->has('get') ? $getter : $existing?->getter,
                $descriptor->has('set') ? $setter : $existing?->setter,
                $flags & ~JsObject::READ_ONLY,
            );
            return true;
        }
        $value = $descriptor->has('value') ? $descriptor->get('value') : ($exists && !isset($target->accessors[$key]) ? $target->get($key) : null);
        $target->define($key, $value, $flags);

        return true;
    }

    private function accessorFunction(JsObject $descriptor, string $name): ?JsFunction
    {
        $function = $descriptor->get($name);
        if ($function !== null && !$function instanceof JsFunction) {
            $this->engine->throwError('TypeError', ($name === 'get' ? 'Getter' : 'Setter') . ' must be a function: ' . Inspector::summary($function));
        }

        return $function;
    }

    private function isAllowed(JsObject $target, string|int $key, JsObject $descriptor, int $current): bool
    {
        if (($current & JsObject::LOCKED) === 0) {
            return true;
        }
        $changesVisibility = $descriptor->has('enumerable') && Conversions::truthy($descriptor->get('enumerable')) !== (($current & JsObject::HIDDEN) === 0);
        if ($changesVisibility || Conversions::truthy($descriptor->get('configurable'))) {
            return false;
        }
        $accessor = $target->accessors[$key] ?? null;
        if ($accessor !== null) {
            return !$descriptor->has('value') && !$descriptor->has('writable')
                && (!$descriptor->has('get') || $descriptor->get('get') === $accessor->getter)
                && (!$descriptor->has('set') || $descriptor->get('set') === $accessor->setter);
        }
        if ($descriptor->has('get') || $descriptor->has('set')) {
            return false;
        }

        return ($current & JsObject::READ_ONLY) === 0
            || (!Conversions::truthy($descriptor->get('writable'))
                && (!$descriptor->has('value') || $this->engine->operators->sameValue($descriptor->get('value'), $target->get($key))));
    }
}
