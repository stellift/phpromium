<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use FFI\CData;
use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ScriptFunction;
use Phpromium\Js\Runtime\UndetectableObject;
use ReflectionMethod;

final class ClassTable
{
    public const SIZE = 4096;
    public const HASH_SHIFT = 5;
    public const ENTRY_SIZE_LOG2 = 4;
    public const KIND = 8;

    public const JS_OBJECT = 1;
    public const HAS_ORDINARY_GET = 2;
    public const IS_ARRAY = 4;
    public const IS_FUNCTION = 8;
    public const IS_TRUTHY = 16;
    public const HAS_ORDINARY_SET = 32;

    private readonly CData $words;
    public readonly int $address;
    /** @var array<class-string,true> */
    private array $known = [];

    public function __construct(NativeMemory $memory, private readonly ZendHeap $heap)
    {
        $block = $memory->map(self::SIZE << self::ENTRY_SIZE_LOG2);
        $this->address = $memory->addressOf($block);
        $this->words = $memory->wordsAt($block);
    }

    public function learn(object $object): void
    {
        $class = $object::class;
        if (isset($this->known[$class])) {
            return;
        }
        $this->known[$class] = true;
        $address = $this->heap->classAddress($class);
        $index = ($address >> self::HASH_SHIFT & self::SIZE - 1) << 1;
        $this->words[$index] = $address;
        $this->words[$index + 1] = self::kindOf($object);
    }

    private static function kindOf(object $object): int
    {
        $isTruthy = $object instanceof JsBigInt || $object instanceof UndetectableObject ? 0 : self::IS_TRUTHY;
        if (!$object instanceof JsObject) {
            return $isTruthy;
        }
        $getter = (new ReflectionMethod($object, 'get'))->class;
        $setter = (new ReflectionMethod($object, 'set'))->class;
        $isOrdinary = static fn(string $class) => in_array($class, [JsObject::class, JsArray::class, ScriptFunction::class], true);

        return $isTruthy | self::JS_OBJECT
            | ($isOrdinary($getter) ? self::HAS_ORDINARY_GET : 0)
            | ($isOrdinary($setter) ? self::HAS_ORDINARY_SET : 0)
            | ($getter === JsArray::class ? self::IS_ARRAY : 0)
            | ($object instanceof JsFunction ? self::IS_FUNCTION : 0);
    }
}
