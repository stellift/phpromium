<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Engine;
use Phpromium\Js\Frame;
use Phpromium\Js\Jit\Codegen\DeoptimizeKind;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\Deoptimizer;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Deoptimizer\TranslatedFrame;
use Phpromium\Js\Jit\InterpreterTier;
use Phpromium\Js\Jit\Tier;
use Phpromium\Js\Runtime\ScriptFunction;
use RuntimeException;
use WeakMap;

final class MaglevTier implements Tier
{
    private const FUNCTION_ENTRY = 'entry';
    private const INTERPRETER_ENTRIES_BEFORE_COMPILING = 2;

    public bool $traceOptimizations = false;
    public bool $traceDeoptimizations = false;

    private ?Isolate $isolate = null;
    private Deoptimizer $deoptimizer;
    private MaglevCompiler $compiler;
    /** @var WeakMap<CodeObject,OptimizationState> */
    private WeakMap $states;
    /** @var array<int,ScriptFunction> */
    private array $installed = [];

    public function __construct(private readonly Tier $fallbackTier)
    {
        $this->states = new WeakMap();
    }

    public static function isSupported(): bool
    {
        return Isolate::isSupported();
    }

    public function name(): string
    {
        return 'maglev';
    }

    public function compile(CodeObject $code): ?Closure
    {
        if ($this->stateOf($code)->isDisabled || !BytecodeAnalysis::hasLoopOrCall($code)) {
            return null;
        }

        return $this->enter(...);
    }

    private function stateOf(CodeObject $code): OptimizationState
    {
        if (!isset($this->states[$code])) {
            $state = $this->states[$code] = new OptimizationState();
            if (!BytecodeAnalysis::isSupported($code)) {
                $state->disable();
            }
        }

        return $this->states[$code];
    }

    private function enter(Engine $engine, ScriptFunction $callee, mixed $self, array $arguments, mixed $newTarget, ?Frame $frame): mixed
    {
        $native = $this->prepare($engine, $callee, $arguments, $frame);
        $encoded = $native === null ? null : $this->encodeArguments($native, $frame->registers ?? $arguments);
        if ($encoded === null) {
            return $this->fallback($callee->code)($engine, $callee, $self, $arguments, $newTarget, $frame);
        }
        $depth = ++$engine->depth;
        if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) {
            $engine->guardStack();
        }
        $result = $this->isolate->call($native->address, $encoded);
        $engine->depth = $depth - 1;
        if ($this->deoptimizer->kind() === DeoptimizeKind::None) {
            return TaggedValue::decode($result);
        }
        $entry = $frame ?? new Frame($callee, $self, $arguments, $newTarget, [], $callee->scope);

        return $this->resumeInInterpreter($engine, $entry);
    }

    private function fallback(CodeObject $code): Closure
    {
        $state = $this->stateOf($code);
        $state->fallback ??= $this->fallbackTier->compile($code);
        if ($state->isDisabled && $code->compiled !== null) {
            $this->replace($code, $state->fallback);
        }

        return $state->fallback;
    }

    private function replace(CodeObject $code, Closure $fallback): void
    {
        if ($this->fallbackTier instanceof InterpreterTier) {
            $code->discardOptimizedCode();
            $code->optimizationDisabled = true;
        } else {
            $code->install($fallback);
        }
    }

    private function prepare(Engine $engine, ScriptFunction $function, array $arguments, ?Frame $frame): ?NativeCode
    {
        $native = $this->ensureCompiled($engine, $function, $frame?->pc, $frame->registers ?? $arguments);
        if ($native !== null && !$this->ensureCallees($engine, $native)) {
            $this->disable($function->code);
            return null;
        }

        return $native;
    }

    /** @param array<int,mixed> $values */
    private function ensureCompiled(Engine $engine, ScriptFunction $function, ?int $osrOffset, array $values): ?NativeCode
    {
        $state = $this->stateOf($function->code);
        $key = $osrOffset ?? self::FUNCTION_ENTRY;
        $native = $state->codes[$key] ?? null;
        if ($native !== null && $native->isValidFor($function)) {
            return $native;
        }
        if ($native !== null) {
            $this->discard($function->code);
        }
        if ($state->isDisabled) {
            return null;
        }
        foreach ($values as $register => $value) {
            $state->observedTypes[$key][$register] = ($state->observedTypes[$key][$register] ?? 0) | NodeType::ofValue($value);
        }

        return $this->optimize($engine, $function, $osrOffset, $state->observedTypes[$key] ?? []);
    }

    /** @param array<int,int> $observedTypes */
    private function optimize(Engine $engine, ScriptFunction $function, ?int $osrOffset, array $observedTypes): ?NativeCode
    {
        $this->initialize();
        $code = $function->code;
        $code->ensureBytecode();
        $start = hrtime(true);
        try {
            $info = new MaglevCompilationInfo($function, $osrOffset, $observedTypes, $engine->realm->global, $this->isolate->dispatchTable, $this->isCallable(...));
            $native = $this->compiler->compile($info);
        } catch (RuntimeException $bailout) {
            $this->trace($this->traceOptimizations, "[maglev {$code->displayName()}: bailed out, {$bailout->getMessage()}]");
            $this->disable($code);
            return null;
        }
        $this->deoptimizer->register($native);
        $milliseconds = (hrtime(true) - $start) / 1e6;
        $entry = $osrOffset === null ? '' : " OSR @$osrOffset";
        $this->trace($this->traceOptimizations, sprintf('[maglev %s%s: %d bytes in %.2f ms]', $code->displayName(), $entry, $native->size, $milliseconds));

        return $this->stateOf($code)->codes[$osrOffset ?? self::FUNCTION_ENTRY] = $native;
    }

    private function initialize(): void
    {
        if ($this->isolate === null) {
            $this->isolate = new Isolate();
            $this->deoptimizer = new Deoptimizer($this->isolate->data, $this->isolate->dispatchTable);
            $this->compiler = new MaglevCompiler($this->isolate->codeSpace);
        }
    }

    private function isCallable(ScriptFunction $function): bool
    {
        $function->code->ensureBytecode();

        return !$this->stateOf($function->code)->isDisabled;
    }

    private function ensureCallees(Engine $engine, NativeCode $native): bool
    {
        $pending = $native->callees;
        $visited = [];
        while ($pending !== []) {
            $handle = array_key_last($pending);
            $callee = array_pop($pending);
            if (isset($visited[$handle])) {
                continue;
            }
            $visited[$handle] = true;
            $compiled = $this->ensureCallee($engine, $handle, $callee);
            if ($this->stateOf($callee->code)->isDisabled) {
                return false;
            }
            $pending += $compiled->callees ?? [];
        }

        return true;
    }

    private function ensureCallee(Engine $engine, int $handle, ScriptFunction $callee): ?NativeCode
    {
        $state = $this->stateOf($callee->code);
        $hasFeedback = array_any($callee->code->feedback, static fn(int $feedback) => $feedback !== 0);
        if (!$hasFeedback && $state->interpreterEntries < self::INTERPRETER_ENTRIES_BEFORE_COMPILING) {
            return null;
        }
        $native = $this->ensureCompiled($engine, $callee, null, []);
        if ($native !== null) {
            $this->isolate->dispatchTable->install($handle, $native->address);
            $this->installed[$handle] = $callee;
        }

        return $native;
    }

    /**
     * @param array<int,mixed> $values
     * @return ?list<int>
     */
    private function encodeArguments(NativeCode $native, array $values): ?array
    {
        $encoded = [];
        foreach ($native->entryRegisters as $register) {
            $bits = TaggedValue::encode($values[$register] ?? null);
            if ($bits === null) {
                return null;
            }
            $encoded[] = $bits;
        }

        return $encoded;
    }

    private function resumeInInterpreter(Engine $engine, Frame $entry): mixed
    {
        $frames = $this->deoptimizer->computeOutputFrames($entry->callee);
        $this->recordDeoptimization($engine, $frames[0]);
        $depth = $engine->depth;
        $result = null;
        foreach ($frames as $index => $frame) {
            if ($frame->resultRegister !== null) {
                $frame->registers[$frame->resultRegister] = $result;
            }
            $engine->depth = $depth + count($frames) - $index - 1;
            $isOutermost = $index === count($frames) - 1;
            $result = $engine->resume($isOutermost
                ? new Frame($entry->callee, $entry->self, $entry->arguments, $entry->newTarget, $frame->registers, $entry->scope, $frame->pc)
                : new Frame($frame->function, null, [], null, $frame->registers, $frame->function->scope, $frame->pc));
        }

        return $result;
    }

    private function recordDeoptimization(Engine $engine, TranslatedFrame $frame): void
    {
        $code = $frame->function->code;
        if ($this->deoptimizer->kind() === DeoptimizeKind::InterpreterEntry) {
            $this->stateOf($code)->interpreterEntries++;
            return;
        }
        $info = $this->deoptimizer->eagerDeoptInfo();
        $reason = $info->reason;
        $this->trace($this->traceDeoptimizations, "[maglev deopt {$code->displayName()} @{$frame->pc}: {$reason->value}]");
        if ($reason === DeoptimizeReason::InterruptBudget) {
            $this->isolate->resetInterruptBudget();
            $engine->callBudget = $engine->checkInterrupts();
        }
        if (!$reason->invalidatesCode()) {
            return;
        }
        if ($reason->disprovesInt32() && !$info->frame->isLoopEntry) {
            $code->feedback[$frame->pc] |= Feedback::NUMBER;
        }
        $optimized = array_last($info->frame->withParents())->function->code;
        $this->discard($optimized);
        $optimized->discardOptimizedCode();
    }

    private function discard(CodeObject $code): void
    {
        $this->stateOf($code)->recordDeoptimization();
        $this->uninstall($code);
    }

    private function disable(CodeObject $code): void
    {
        $this->stateOf($code)->disable();
        $this->uninstall($code);
    }

    private function uninstall(CodeObject $code): void
    {
        foreach ($this->installed as $handle => $function) {
            if ($function->code === $code) {
                $this->isolate->dispatchTable->reset($handle);
                unset($this->installed[$handle]);
            }
        }
    }

    private function trace(bool $isEnabled, string $message): void
    {
        if ($isEnabled) {
            fwrite(STDERR, "$message\n");
        }
    }
}
