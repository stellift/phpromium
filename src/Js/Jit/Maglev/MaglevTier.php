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
use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Runtime\GeneratorReturn;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\ScriptFunction;
use Phpromium\Js\Syntax\FunctionLiteral;
use RuntimeException;
use Throwable;
use WeakMap;

final class MaglevTier implements Tier
{
    private const FUNCTION_ENTRY = 'entry';
    private const INTERPRETER_ENTRIES_BEFORE_COMPILING = 2;
    private const MAX_NESTING = 400;
    private const MAX_ARGUMENTS = 1000;

    public bool $traceOptimizations = false;
    public bool $traceDeoptimizations = false;

    private ?Isolate $isolate = null;
    private Deoptimizer $deoptimizer;
    private MaglevCompiler $compiler;
    private CodeSerializer $serializer;
    /** @var WeakMap<CodeObject,OptimizationState> */
    private WeakMap $states;
    /** @var array<int,ScriptFunction> */
    private array $installed = [];
    private int $nesting = 0;
    private ?Frame $continuation = null;
    private MaglevRuntime $runtime;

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
        return $this->stateOf($code)->isDisabled ? null : $this->enter(...);
    }

    private function stateOf(CodeObject $code): OptimizationState
    {
        if (!isset($this->states[$code])) {
            $state = $this->states[$code] = new OptimizationState();
            if ($code->storedNatives !== []) {
                $state->isGeneric = true;

                return $state;
            }
            if (!BytecodeAnalysis::isSupported($code)) {
                $state->disable();
            }
            $state->isGeneric = !BytecodeAnalysis::hasLoopOrCall($code) || !BytecodeAnalysis::isSpecializable($code);
        }

        return $this->states[$code];
    }

    private function enter(Engine $engine, ScriptFunction $callee, mixed $self, array $arguments, mixed $newTarget, ?Frame $frame): mixed
    {
        do {
            if ($this->nesting >= self::MAX_NESTING || count($arguments) > self::MAX_ARGUMENTS) {
                return InterpreterTier::interpret($engine, $callee, $self, $arguments, $newTarget, $frame);
            }
            $native = $frame === null ? $callee->code->nativeCode : null;
            if ($native === null) {
                $native = $this->prepare($engine, $callee, $arguments, $frame);
                if ($native === null) {
                    return $this->fallback($callee->code)($engine, $callee, $self, $arguments, $newTarget, $frame);
                }
            }
            $depth = ++$engine->depth;
            if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) {
                $engine->guardStack();
            }
            ZendHeap::$arguments = $frame === null ? [$callee, $self, ...$arguments] : [$callee, $self, ...$native->entryValues($frame)];
            $this->nesting++;
            try {
                $kind = $this->isolate->call($native->address, $native->argumentCount);
                $this->nesting--;
                $engine->depth = $depth - 1;
                if ($kind === 0) {
                    return ZendHeap::$result;
                }
                $thrown = null;
            } catch (Throwable $thrown) {
            }
            $frame ??= new Frame($callee, $self, $arguments, $newTarget, [], $callee->scope);
            $result = $thrown === null ? $this->resumeInInterpreter($engine, $frame) : $this->handleException($engine, $frame, $thrown, $depth);
            $frame = $this->continuation;
            $this->continuation = null;
        } while ($frame !== null);

        return $result;
    }

    private function handleException(Engine $engine, Frame $entry, Throwable $thrown, int $depth): mixed
    {
        try {
            $isCatchable = $thrown instanceof JsThrow || $thrown instanceof GeneratorReturn;
            $frames = $isCatchable ? $this->deoptimizer->computeHandlingFrames() : [];
            $this->isolate->releaseActivation();
            if (!$isCatchable) {
                throw $thrown;
            }
            $engine->depth = $depth - 1;

            return $this->resumeFrames($engine, $entry, $frames, $thrown);
        } finally {
            $this->nesting--;
        }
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
            $this->discard($function->code);
            $this->stateOf($function->code)->isGeneric = true;

            return $this->ensureCompiled($engine, $function, $frame?->pc, $frame->registers ?? $arguments);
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
        $this->initialize($engine);
        $code = $function->code;
        $start = hrtime(true);
        $native = $this->loadStored($function, $osrOffset) ?? $this->tryCompile($engine, $function, $osrOffset, $observedTypes);
        if ($native === null) {
            return null;
        }
        $this->deoptimizer->register($native);
        $milliseconds = (hrtime(true) - $start) / 1e6;
        $entry = $osrOffset === null ? '' : " OSR @$osrOffset";
        $this->trace($this->traceOptimizations, sprintf('[maglev %s%s: %d bytes in %.2f ms]', $code->displayName(), $entry, $native->size, $milliseconds));

        $state = $this->stateOf($code);
        if ($state->isGeneric && $osrOffset === null && $code->isPlain) {
            $code->nativeEntry = $native->address | $code->literal->parameterCount << TaggedValue::TAG_SHIFT;
        }
        if ($state->isGeneric && $osrOffset === null && $code->literal->isConstructor()) {
            $isDerived = $code->literal->kind === FunctionLiteral::DERIVED_CONSTRUCTOR;
            $code->nativeConstruct = $native->address | $code->literal->parameterCount << TaggedValue::TAG_SHIFT | ($isDerived ? PHP_INT_MIN : 0);
        }

        if ($osrOffset === null && $native->isIndependent()) {
            $code->nativeCode = $native;
        }

        return $state->codes[$osrOffset ?? self::FUNCTION_ENTRY] = $native;
    }

    private function loadStored(ScriptFunction $function, ?int $osrOffset): ?NativeCode
    {
        $stored = $function->code->storedNatives[$osrOffset ?? self::FUNCTION_ENTRY] ?? null;
        if ($stored === null) {
            return null;
        }
        $this->stateOf($function->code)->isGeneric = true;

        return $this->serializer->deserialize($stored->bytes(), $function);
    }

    /** @param array<int,int> $observedTypes */
    private function tryCompile(Engine $engine, ScriptFunction $function, ?int $osrOffset, array $observedTypes): ?NativeCode
    {
        $code = $function->code;
        $code->ensureBytecode();
        $state = $this->stateOf($code);
        $store = fn(UnlinkedCode $unlinked) => $code->storeNative($osrOffset ?? self::FUNCTION_ENTRY, $this->serializer->serialize($unlinked, $code));
        do {
            $isSpecialized = !$state->isGeneric;
            try {
                $info = new MaglevCompilationInfo($function, $osrOffset, $observedTypes, $isSpecialized, $engine, $this->isolate->dispatchTable, $this->isCallable(...));

                return $this->compiler->compile($info, $isSpecialized || !$code->isStorable() ? null : $store);
            } catch (RuntimeException $bailout) {
                $this->trace($this->traceOptimizations, "[maglev {$code->displayName()}: bailed out, {$bailout->getMessage()}]");
                $state->isGeneric = true;
            }
        } while ($isSpecialized);
        $this->disable($code);

        return null;
    }

    private function initialize(Engine $engine): void
    {
        if ($this->isolate === null) {
            $this->isolate = new Isolate();
            $this->deoptimizer = new Deoptimizer($this->isolate->data, $this->isolate->dispatchTable, $this->isolate->adaptorReturns);
            $this->serializer = new CodeSerializer($engine, $this->isolate->codeSpace, $this->isolate->methods);
            $this->compiler = new MaglevCompiler($this->isolate->codeSpace, $this->isolate->methods);
            $this->runtime = new MaglevRuntime($engine, $this->isolate->classes, $this->deoptimizer->calleeName(...));
            $this->isolate->attach($this->runtime, $engine);
        }
    }

    private function isCallable(ScriptFunction $function): bool
    {
        $function->code->ensureBytecode();

        $state = $this->stateOf($function->code);

        return !$state->isDisabled && !$state->isGeneric;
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
            $state = $this->stateOf($callee->code);
            if ($state->isDisabled || $state->isGeneric) {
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

    private function resumeInInterpreter(Engine $engine, Frame $entry): mixed
    {
        $frames = $this->deoptimizer->computeOutputFrames($entry->callee);
        $this->isolate->releaseActivation();
        $this->recordDeoptimization($engine, $frames[0]);

        return $this->resumeFrames($engine, $entry, $frames, null);
    }

    /** @param list<TranslatedFrame> $frames */
    private function resumeFrames(Engine $engine, Frame $entry, array $frames, JsThrow|GeneratorReturn|null $thrown): mixed
    {
        $depth = $engine->depth;
        $result = null;
        foreach ($frames as $index => $frame) {
            $engine->depth = $depth + count($frames) - $index - 1;
            if ($thrown === null && $frame->resultRegister !== null) {
                $result = $frame->isConstructing && !$result instanceof JsObject ? $frames[$index - 1]->self : $result;
                $thrown = $frame->isSuperCall ? $this->initializeFields($frame->function, $result) : null;
                $frame->registers[$frame->resultRegister] = $result;
            }
            if ($thrown !== null && $frame->handler === Frame::NO_HANDLER) {
                continue;
            }
            try {
                $resumed = $this->interpretedFrame($frame, $index === count($frames) - 1 ? $entry : null, $thrown);
                $result = $engine->resume($resumed);
                $this->continuation = $resumed->continuation;
                $thrown = null;
            } catch (JsThrow|GeneratorReturn $next) {
                $thrown = $next;
            }
        }

        return $thrown === null ? $result : throw $thrown;
    }

    private function initializeFields(ScriptFunction $class, JsObject $self): JsThrow|GeneratorReturn|null
    {
        try {
            $class->initialize($self);
        } catch (JsThrow|GeneratorReturn $thrown) {
            return $thrown;
        }

        return null;
    }

    private function interpretedFrame(TranslatedFrame $frame, ?Frame $entry, JsThrow|GeneratorReturn|null $thrown): Frame
    {
        return new Frame(
            $entry->callee ?? $frame->function,
            $entry === null ? $frame->self : $entry->self,
            $entry->arguments ?? $frame->arguments,
            $entry === null && $frame->function->code->literal->kind === FunctionLiteral::DERIVED_CONSTRUCTOR ? $frame->self : $entry?->newTarget,
            $frame->registers,
            $frame->scope ?? $entry->scope ?? $frame->function->scope,
            $thrown === null ? $frame->pc : $frame->handler,
            $frame->handler,
            exception: $thrown instanceof JsThrow ? $thrown->value : $thrown,
            isResumedByTier: $entry !== null,
        );
    }

    private function recordDeoptimization(Engine $engine, TranslatedFrame $frame): void
    {
        $code = $frame->function->code;
        if ($this->deoptimizer->kind() === DeoptimizeKind::InterpreterEntry) {
            $this->stateOf($code)->interpreterEntries++;
            return;
        }
        $translation = $this->deoptimizer->eagerTranslation();
        $reason = $translation->reason;
        $isLoopEntry = $translation->frames[0]->isLoopEntry;
        $this->trace($this->traceDeoptimizations, "[maglev deopt {$code->displayName()} @{$frame->pc}: {$reason->value}]");
        if ($reason === DeoptimizeReason::InterruptBudget) {
            $this->isolate->resetInterruptBudget();
            $engine->callBudget = $engine->checkInterrupts();
        }
        if (!$reason->invalidatesCode()) {
            return;
        }
        if ($reason->disprovesInt32() && !$isLoopEntry) {
            $code->feedback[$frame->pc] |= Feedback::NUMBER;
        } elseif ($reason === DeoptimizeReason::NotANumber && !$isLoopEntry) {
            $code->feedback[$frame->pc] |= Feedback::ANY;
        }
        $optimized = array_last($translation->frames)->function->code;
        $this->discard($optimized);
        $optimized->discardOptimizedCode();
    }

    private function discard(CodeObject $code): void
    {
        $this->stateOf($code)->recordDeoptimization();
        $code->storedNatives = [];
        $this->uninstall($code);
    }

    private function disable(CodeObject $code): void
    {
        $this->stateOf($code)->disable();
        $this->uninstall($code);
    }

    private function uninstall(CodeObject $code): void
    {
        $code->nativeEntry = $code->nativeConstruct = 0;
        $code->nativeCode = null;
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
