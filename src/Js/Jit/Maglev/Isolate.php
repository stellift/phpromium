<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use FFI;
use FFI\CData;
use Phpromium\Js\Builtins\SelfHostedArrayFunctions;
use Phpromium\Js\Engine;
use Phpromium\Js\Jit\Codegen\Builtins;
use Phpromium\Js\Jit\Codegen\ClassTable;
use Phpromium\Js\Jit\Codegen\CodeSpace;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\JSDispatchTable;
use Phpromium\Js\Jit\Codegen\NativeMemory;
use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Runtime\ArrayIteratorRecord;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsBigInt;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ListIteratorRecord;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\ScriptFunction;
use RuntimeException;

final class Isolate
{
    private const MIN_INTERRUPT_BUDGET = 2_000;
    private const MAX_INTERRUPT_BUDGET = 20_000_000;
    private const INTERRUPT_INTERVAL = 20_000_000;
    private const JS_ENTRY_TYPE = 'int64_t (*)(int64_t, int64_t, int64_t)';
    private const CHARACTER_COUNT = 128;
    private const C_FUNCTIONS = [
        IsolateData::ALLOCATE => '_emalloc', IsolateData::CLONE_OBJECT => 'zend_objects_clone_obj', IsolateData::DUPLICATE_ARRAY => 'zend_array_dup',
        IsolateData::APPEND_ELEMENT => 'zend_hash_next_index_insert', IsolateData::ADD_PROPERTY => 'zend_hash_add_new', IsolateData::NEW_ARRAY => '_zend_new_array',
        IsolateData::INITIALIZE_PACKED => 'zend_hash_real_init_packed', IsolateData::LONG_TO_STRING => 'zend_long_to_str', IsolateData::HASH_STRING => 'zend_string_hash_func',
    ];
    private const STRINGS = [
        IsolateData::EMPTY_STRING => '', IsolateData::PROTOTYPE_KEY => 'prototype', IsolateData::TYPE_UNDEFINED => 'undefined', IsolateData::TYPE_OBJECT => 'object',
        IsolateData::TYPE_BOOLEAN => 'boolean', IsolateData::TYPE_NUMBER => 'number', IsolateData::TYPE_STRING => 'string', IsolateData::TYPE_FUNCTION => 'function',
    ];
    private const RELEASE_ENTRY_TYPE = 'void (*)(int64_t)';

    public readonly IsolateData $data;
    public readonly CodeSpace $codeSpace;
    public readonly JSDispatchTable $dispatchTable;
    public readonly RuntimeMethods $methods;
    public readonly ClassTable $classes;
    /** @var list<int> */
    public readonly array $adaptorReturns;
    /** @var array<string,int> */
    private readonly array $functions;
    private readonly CData $jsEntry;
    private readonly CData $releaseEntry;
    private MaglevRuntime $runtime;
    private JsObject $boilerplate;
    private int $interruptBudget = self::MIN_INTERRUPT_BUDGET;
    private int $lastInterrupt = 0;

    public function __construct()
    {
        $heap = ZendHeap::shared();
        $memory = new NativeMemory();
        $this->data = new IsolateData($memory);
        $this->codeSpace = new CodeSpace($memory);
        $builtins = new Builtins($this->codeSpace, $heap);
        $this->data->write(IsolateData::DEOPTIMIZATION_ENTRY, $builtins->deoptimizationEntry);
        $this->data->write(IsolateData::DOUBLE_TO_I_ENTRY, $builtins->doubleToI);
        $this->dispatchTable = new JSDispatchTable($this->data, $builtins->interpreterEntryTrampoline);
        $this->jsEntry = $this->codeSpace->functionAt($builtins->jsEntry, self::JS_ENTRY_TYPE);
        $this->releaseEntry = $this->codeSpace->functionAt($builtins->releaseEntry, self::RELEASE_ENTRY_TYPE);
        $this->adaptorReturns = $builtins->adaptorReturns;
        $this->functions = $builtins->functions;
        foreach ($builtins->addresses as $index => $address) {
            $this->data->write(IsolateData::BUILTINS + $index * IsolateData::WORD, $address);
        }
        $this->methods = new RuntimeMethods($heap);
        $this->classes = new ClassTable($memory, $heap);
        $this->initializeHeapFields($heap, $memory);
        $this->resetInterruptBudget();
    }

    private function initializeHeapFields(ZendHeap $heap, NativeMemory $memory): void
    {
        $handles = $memory->addressOf($memory->map(HandleScope::BUFFER_SIZE));
        $fields = [
            IsolateData::HANDLE_TOP => $handles,
            IsolateData::HANDLE_BASE => $handles,
            IsolateData::NULL_OBJECT => $heap->addressOf(JsNull::Null),
            IsolateData::HOLE_OBJECT => $heap->addressOf(Hole::Uninitialized),
            IsolateData::RUNTIME_CLASS => $heap->classAddress(MaglevRuntime::class),
            IsolateData::CALL_KNOWN_FUNCTION => $heap->functionAddress('zend_call_known_function'),
            IsolateData::ZVAL_DESTRUCTOR => $heap->functionAddress('zval_ptr_dtor'),
            IsolateData::ARGUMENTS_ZVAL => $heap->staticPropertyAddress('arguments'),
            IsolateData::RESULT_ZVAL => $heap->staticPropertyAddress('result'),
            IsolateData::CLASS_TABLE => $this->classes->address,
            IsolateData::SCRIPT_FUNCTION_CLASS => $heap->classAddress(ScriptFunction::class),
            IsolateData::BIGINT_CLASS => $heap->classAddress(JsBigInt::class),
            IsolateData::CALL_METHOD => $this->methods->addressOf('call'),
            IsolateData::TRUTHY_METHOD => $this->methods->addressOf('toBoolean'),
            IsolateData::JS_OBJECT_CLASS => $heap->classAddress(JsObject::class),
            IsolateData::NATIVE_FUNCTION_CLASS => $heap->classAddress(NativeFunction::class),
            IsolateData::LIST_ITERATOR_CLASS => $heap->classAddress(ListIteratorRecord::class),
            IsolateData::ARRAY_ITERATOR_CLASS => $heap->classAddress(ArrayIteratorRecord::class),
            IsolateData::GUARDED_KEYS => $heap->staticPropertyAddress('guardedKeys', JsObject::class),
            IsolateData::HAS_PROXIES => $heap->staticPropertyAddress('hasProxies', JsObject::class),
            IsolateData::ASCII_HASHES => $memory->addressOf($memory->map(IsolateData::ASCII_HASH_COUNT * IsolateData::WORD)),
            IsolateData::RANDOM_STATE_0 => random_int(1, PHP_INT_MAX),
            IsolateData::RANDOM_STATE_1 => random_int(1, PHP_INT_MAX),
        ];
        foreach (self::C_FUNCTIONS as $offset => $name) {
            $fields[$offset] = $heap->functionAddress($name);
        }
        foreach (self::STRINGS as $offset => $text) {
            PropertyKeys::ensureHash($text);
            $fields[$offset] = $heap->addressOf($text);
        }
        $fields[IsolateData::CHARACTERS] = $this->createCharacters($heap, $memory);
        array_walk($fields, fn(int $value, int $offset) => $this->data->write($offset, $value));
    }

    private function createCharacters(ZendHeap $heap, NativeMemory $memory): int
    {
        $block = $memory->map(self::CHARACTER_COUNT * IsolateData::WORD);
        $words = $memory->wordsAt($block);
        for ($code = 0; $code < self::CHARACTER_COUNT; $code++) {
            $words[$code] = $heap->addressOf(chr($code));
        }

        return $memory->addressOf($block);
    }

    private function attachFunctions(Engine $engine): void
    {
        $realm = $engine->realm;
        $holders = [
            'String' => $realm->global->get('String'), 'String.prototype' => $realm->stringPrototype, 'Math' => $realm->global->get('Math'),
            'Array.prototype' => $realm->arrayPrototype, 'Object.prototype' => $realm->objectPrototype, 'Function.prototype' => $realm->functionPrototype,
        ];
        foreach ($this->functions as $path => $address) {
            $separator = strrpos($path, '.');
            if ($separator === false) {
                continue;
            }
            $name = substr($path, $separator + 1);
            $function = $holders[substr($path, 0, $separator)]?->properties[$name] ?? null;
            if ($function instanceof NativeFunction && $function->displayName() === $name) {
                $function->fastEntry = $address;
            }
        }
        $library = SelfHostedArrayFunctions::load($engine);
        $realm->mapItems = $library['mapItems'];
        foreach ($library as $name => $replacement) {
            $function = $realm->arrayPrototype->properties[$name] ?? null;
            if ($function instanceof NativeFunction && $function->displayName() === $name) {
                $function->replacement = $replacement;
                $function->fastEntry = $this->functions[$replacement->code->literal->parameterCount > 1 ? 'callReplacementWithInitial' : 'callReplacement'];
            }
        }
    }

    public function attach(MaglevRuntime $runtime, Engine $engine): void
    {
        $this->runtime = $runtime;
        $stringPrototype = $engine->realm->stringPrototype;
        $this->boilerplate = new JsObject(null);
        $this->data->write(IsolateData::OBJECT_BOILERPLATE, ZendHeap::shared()->addressOf($this->boilerplate));
        $this->data->write(IsolateData::OBJECT_PROTOTYPE, ZendHeap::shared()->addressOf($engine->realm->objectPrototype));
        $this->classes->learn($this->boilerplate);
        $this->data->write(IsolateData::ARRAY_PROTOTYPE, ZendHeap::shared()->addressOf($engine->realm->arrayPrototype));
        $this->attachFunctions($engine);
        $this->data->write(IsolateData::RUNTIME_OBJECT, ZendHeap::shared()->addressOf($runtime));
        $this->data->write(IsolateData::STRING_PROTOTYPE, ZendHeap::shared()->addressOf($stringPrototype));
        for ($object = $stringPrototype; $object !== null; $object = $object->prototype) {
            $this->classes->learn($object);
        }
    }

    public static function isSupported(): bool
    {
        if (PHP_OS_FAMILY !== 'Linux' || php_uname('m') !== 'x86_64' || PHP_INT_SIZE !== 8 || !extension_loaded('ffi')) {
            return false;
        }
        try {
            $memory = new NativeMemory();
            $memory->makeExecutable($memory->map(IsolateData::WORD), IsolateData::WORD);
        } catch (FFI\Exception|RuntimeException) {
            return false;
        }

        return ZendHeap::isSupported();
    }

    public function resetInterruptBudget(): void
    {
        $now = hrtime(true);
        $scale = self::INTERRUPT_INTERVAL / max($now - $this->lastInterrupt, 1);
        $this->interruptBudget = (int) min(max($this->interruptBudget * $scale, self::MIN_INTERRUPT_BUDGET), self::MAX_INTERRUPT_BUDGET);
        $this->lastInterrupt = $now;
        $this->data->write(IsolateData::INTERRUPT_BUDGET, $this->interruptBudget);
    }

    public function call(int $address, int $count): int
    {
        return ($this->jsEntry)($this->data->address, $address, $count);
    }

    public function releaseActivation(): void
    {
        ($this->releaseEntry)($this->data->address);
    }
}
