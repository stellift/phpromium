<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use FFI;
use FFI\CData;
use Phpromium\Js\Jit\Codegen\Builtins;
use Phpromium\Js\Jit\Codegen\CodeSpace;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\JSDispatchTable;
use Phpromium\Js\Jit\Codegen\NativeMemory;
use RuntimeException;

final class Isolate
{
    private const INTERRUPT_BUDGET = 20_000_000;
    private const JS_ENTRY_TYPE = 'int64_t (*)(int64_t, int64_t, int64_t, int64_t)';

    public readonly IsolateData $data;
    public readonly CodeSpace $codeSpace;
    public readonly JSDispatchTable $dispatchTable;
    private readonly CData $jsEntry;

    public function __construct()
    {
        $memory = new NativeMemory();
        $this->data = new IsolateData($memory);
        $this->codeSpace = new CodeSpace($memory);
        $builtins = new Builtins($this->codeSpace);
        $this->data->write(IsolateData::DEOPTIMIZATION_ENTRY, $builtins->deoptimizationEntry);
        $this->data->write(IsolateData::DOUBLE_TO_I_ENTRY, $builtins->doubleToI);
        $this->dispatchTable = new JSDispatchTable($this->data, $builtins->interpreterEntryTrampoline);
        $this->jsEntry = $this->codeSpace->functionAt($builtins->jsEntry, self::JS_ENTRY_TYPE);
        $this->resetInterruptBudget();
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

        return true;
    }

    public function resetInterruptBudget(): void
    {
        $this->data->write(IsolateData::INTERRUPT_BUDGET, self::INTERRUPT_BUDGET);
    }

    /** @param list<int> $arguments */
    public function call(int $address, array $arguments): int
    {
        foreach ($arguments as $index => $argument) {
            $this->data->write(IsolateData::ARGUMENTS + $index * IsolateData::WORD, $argument);
        }

        return ($this->jsEntry)($this->data->address, $address, count($arguments), $this->data->address + IsolateData::ARGUMENTS);
    }
}
