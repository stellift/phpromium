<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Zend;

use FFI;
use FFI\CData;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Runtime\Accessor;
use Phpromium\Js\Runtime\ArrayIteratorRecord;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ListIteratorRecord;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

final class ZendHeap
{
    private const SUPPORTED_VERSIONS = ['8.5'];
    private const SLOTS = [
        [JsObject::class, 'properties'], [JsObject::class, 'accessors'], [JsObject::class, 'flags'], [JsObject::class, 'prototype'],
        [JsArray::class, 'items'], [JsArray::class, 'frozen'], [ScriptFunction::class, 'code'], [ScriptFunction::class, 'scope'], [ScriptFunction::class, 'homeObject'],
        [Scope::class, 'parent'], [Scope::class, 'slots'], [CodeObject::class, 'nativeEntry'],
        [CodeObject::class, 'nativeConstruct'], [JsObject::class, 'extensible'], [ScriptFunction::class, 'fieldInitializers'], [NativeFunction::class, 'fastEntry'],
        [NativeFunction::class, 'replacement'],
        [Accessor::class, 'getter'], [ListIteratorRecord::class, 'index'], [ListIteratorRecord::class, 'values'], [ArrayIteratorRecord::class, 'index'], [ArrayIteratorRecord::class, 'array'],
    ];
    private const DECLARATIONS = <<<'C'
        typedef struct { int64_t value; uint32_t type; uint32_t extra; } Zval;
        void *memchr(const char *text, int byte, size_t length);
        void *zend_lookup_class(void *name);
        Zval *zend_std_get_static_property(void *class, void *name, int type);
        void *zend_std_get_static_method(void *class, void *name, void *key);
        void zend_call_known_function(void *function, void *object, void *scope, Zval *result, uint32_t count, Zval *arguments, void *named);
        void zval_ptr_dtor(Zval *value);
        void *_emalloc(size_t size);
        void *zend_objects_clone_obj(void *object);
        void *zend_array_dup(void *array);
        Zval *zend_hash_next_index_insert(void *array, Zval *value);
        Zval *zend_hash_add_new(void *array, void *key, Zval *value);
        void *_zend_new_array(uint32_t size);
        void zend_hash_real_init_packed(void *array);
        void *zend_long_to_str(int64_t number);
        uint64_t zend_string_hash_func(void *string);
        C;

    /** @var list<mixed> arguments of the native function being entered */
    public static array $arguments = [];
    public static mixed $result = null;
    private static mixed $probe = null;
    private static ?self $shared = null;
    private static ?bool $isSupported = null;

    private readonly FFI $ffi;
    private readonly CData $probeValue;
    /** @var array<string,int> */
    private array $offsets = [];

    private function __construct()
    {
        $this->ffi = FFI::cdef(self::DECLARATIONS);
        $this->probeValue = $this->staticProperty('probe');
        foreach (self::SLOTS as [$class, $property]) {
            $this->offsets["$class::$property"] = $this->findSlot($class, $property);
        }
    }

    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    public static function isSupported(): bool
    {
        return self::$isSupported ??= self::detectSupport();
    }

    private static function detectSupport(): bool
    {
        if (PHP_ZTS || PHP_DEBUG || !in_array(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, self::SUPPORTED_VERSIONS, true)) {
            return false;
        }
        try {
            return self::shared()->hasExpectedLayout();
        } catch (FFI\Exception|RuntimeException) {
            return false;
        }
    }

    private function hasExpectedLayout(): bool
    {
        $key = 'layout' . PHP_VERSION;
        $inner = new Scope(null, 2);
        $object = new JsObject(null);
        $object->properties = ['first' => 11, $key => $inner, 'last' => 2.5];
        $list = [7, $object, $key];
        $address = $this->addressOf($object);
        $table = $this->word($address + $this->offsetOf(JsObject::class, 'properties'));
        $bucket = $this->word($table + ZendLayout::ARRAY_DATA) + (1 << ZendLayout::BUCKET_SIZE_LOG2);
        self::$probe = $list;
        $packed = $this->probeValue->value;
        $items = $this->word($packed + ZendLayout::ARRAY_DATA);
        self::$probe = null;

        return $this->half($address + 8) === spl_object_id($object)
            && $this->word($address + ZendLayout::OBJECT_CLASS) === $this->classAddress(JsObject::class)
            && $this->word($bucket) === $this->addressOf($inner)
            && $this->word($bucket + ZendLayout::BUCKET_KEY) === $this->addressOf($key)
            && $this->word($bucket + ZendLayout::BUCKET_HASH) === $this->word($this->addressOf($key) + ZendLayout::STRING_HASH)
            && $this->half($bucket + ZendLayout::ZVAL_TYPE) === ZendLayout::COUNTED_OBJECT
            && $this->half($table + ZendLayout::ARRAY_COUNT) === 3
            && $this->half($table + ZendLayout::ARRAY_USED) === 3
            && $this->word($packed + ZendLayout::ARRAY_NEXT_INDEX) === 3
            && $this->word($this->addressOf($key) + ZendLayout::STRING_LENGTH) === strlen($key)
            && $this->word($items) === 7
            && $this->word($items + ZendLayout::ZVAL_SIZE) === $address
            && $this->valueAt($address, false) === $object;
    }

    public function offsetOf(string $class, string $property): int
    {
        return $this->offsets["$class::$property"];
    }

    private function findSlot(string $class, string $property): int
    {
        $properties = [];
        for ($reflection = new ReflectionClass($class); $reflection !== false; $reflection = $reflection->getParentClass()) {
            $own = array_filter($reflection->getProperties(), static fn(ReflectionProperty $candidate) => !$candidate->isStatic() && !$candidate->isVirtual() && $candidate->class === $reflection->name);
            $properties = [...array_map(static fn(ReflectionProperty $candidate) => $candidate->name, array_values($own)), ...$properties];
        }
        $index = array_search($property, $properties, true);
        if ($index === false) {
            throw new RuntimeException("$class::$property has no slot");
        }

        return ZendLayout::OBJECT_SLOTS + $index * ZendLayout::ZVAL_SIZE;
    }

    public function functionAddress(string $name): int
    {
        return $this->ffi->cast('intptr_t', $this->ffi->$name)->cdata;
    }

    public function staticPropertyAddress(string $name, string $class = self::class): int
    {
        return $this->address($this->staticProperty($name, $class));
    }

    private function staticProperty(string $name, string $class = self::class): CData
    {
        return $this->ffi->zend_std_get_static_property($this->ffi->zend_lookup_class($this->text($class)), $this->text($name), 0)
            ?? throw new RuntimeException("Static property $name not found");
    }

    public function classAddress(string $class): int
    {
        return $this->address($this->ffi->zend_lookup_class($this->text($class)));
    }

    public function methodAddress(string $class, string $method): int
    {
        $function = $this->ffi->zend_std_get_static_method($this->ffi->zend_lookup_class($this->text($class)), $this->text($method), null);

        return $function === null ? throw new RuntimeException("$class::$method not found") : $this->address($function);
    }

    private function address(CData $pointer): int
    {
        return $this->ffi->cast('int64_t *', FFI::addr($pointer))[0];
    }

    private function text(string $text): CData
    {
        return $this->ffi->cast('char *', $this->ffi->memchr($text, ord($text[0]), strlen($text))) - ZendLayout::STRING_BYTES;
    }

    public function addressOf(object|string $value): int
    {
        self::$probe = $value;
        $address = $this->probeValue->value;
        self::$probe = null;

        return $address;
    }

    public function valueAt(int $address, bool $isString): object|string
    {
        $counter = $this->ffi->cast('uint32_t *', $address);
        $isCounted = ($counter[1] & ZendLayout::IMMUTABLE) === 0;
        if ($isCounted) {
            $counter[0] = $counter[0] + 1;
        }
        self::$probe = null;
        $this->probeValue->value = $address;
        $this->probeValue->type = $isString ? ($isCounted ? ZendLayout::COUNTED_STRING : ZendLayout::TYPE_STRING) : ZendLayout::COUNTED_OBJECT;
        $value = self::$probe;
        self::$probe = null;

        return $value;
    }

    private function word(int $address): int
    {
        return $this->ffi->cast('int64_t *', $address)[0];
    }

    private function half(int $address): int
    {
        return $this->ffi->cast('uint32_t *', $address)[0];
    }
}
