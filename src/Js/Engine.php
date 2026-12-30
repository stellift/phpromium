<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Closure;
use Fiber;
use LogicException;
use Phpromium\Js\Bytecode\Cache\CodeCache;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\GarbageCollector;
use Phpromium\Js\Runtime\Inspector;
use Phpromium\Js\Runtime\Iteration;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsAsyncGenerator;
use Phpromium\Js\Runtime\JsError;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsGenerator;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\Operators;
use Phpromium\Js\Runtime\PropertyAccess;
use Phpromium\Js\Runtime\PropertyDescriptors;
use Phpromium\Js\Runtime\RuntimeFunctions;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptAborted;
use Phpromium\Js\Runtime\ScriptFunction;
use Phpromium\Js\Runtime\StackTrace;
use Phpromium\Js\Syntax\FunctionLiteral;
use Phpromium\Js\Syntax\Parser;
use Phpromium\Js\Syntax\SyntaxError;
use SplQueue;

final class Engine
{
    public const MAX_DEPTH = 5000;
    public const LOOP_BUDGET = 50_000;
    private const MAX_OVERFLOWS = 2000;
    private const MODULE_MARK = "\n//module";

    public readonly Realm $realm;
    public readonly Conversions $conversions;
    public readonly Operators $operators;
    public readonly PropertyAccess $properties;
    public readonly PropertyDescriptors $descriptors;
    public readonly Iteration $iteration;
    public readonly RuntimeFunctions $runtime;
    public readonly TierManager $tiers;
    private readonly Interpreter $interpreter;

    public int $depth = 0;
    public int $callBudget = self::LOOP_BUDGET;
    public ?bool $parsesLazily = null;
    public ?JsFunction $importer = null;
    /** @var ?Closure(mixed): bool */
    public ?Closure $onUncaught = null;
    public ?Closure $onInterrupt = null;
    /** @var ?Closure(JsPromise):bool */
    public ?Closure $onUnhandledRejection = null;
    /** @var list<JsPromise> */
    private array $rejections = [];
    private float $deadline = INF;
    private int $overflowCount = 0;

    /** @var SplQueue<Closure> */
    private SplQueue $microtasks;
    private readonly GarbageCollector $garbageCollector;
    private bool $isDraining = false;

    /** @param Closure(string, string): void $log */
    public function __construct(private readonly Closure $log, private readonly float $timeLimit = 10.0)
    {
        CodeCache::shared()->flush();
        $this->garbageCollector = new GarbageCollector(CodeCache::shared());
        $this->microtasks = new SplQueue();
        $this->conversions = new Conversions($this);
        $this->operators = new Operators($this);
        $this->properties = new PropertyAccess($this);
        $this->descriptors = new PropertyDescriptors($this);
        $this->iteration = new Iteration($this);
        $this->tiers = new TierManager();
        $this->interpreter = new Interpreter($this);
        $this->realm = new Realm();
        $this->runtime = new RuntimeFunctions($this);
        $this->realm->installBuiltins($this);
    }

    public function evaluate(string $source): mixed
    {
        return $this->runTask(fn() => $this->compile($source)->call(null, []));
    }

    public function compile(string $source, bool $returnsCompletion = false): ScriptFunction
    {
        $code = $this->load($source, !$returnsCompletion, function () use ($source, $returnsCompletion): FunctionLiteral {
            $literal = Parser::parseScript($source, $this->parsesLazily);
            $literal->returnsCompletion = $returnsCompletion;

            return $literal;
        });

        return new ScriptFunction($this, $code, null);
    }

    public static function moduleSource(string $source): string
    {
        return $source . self::MODULE_MARK;
    }

    public function compileModule(string $source): CodeObject
    {
        $source = self::moduleSource($source);

        return $this->load($source, true, fn() => Parser::parseModule($source, $this->parsesLazily));
    }

    /** @param Closure(): FunctionLiteral $parse */
    private function load(string $source, bool $isStorable, Closure $parse): CodeObject
    {
        $isStorable = $isStorable && $this->parsesLazily === null;
        try {
            $code = $isStorable ? CodeCache::shared()->find($source) : null;
            if ($code === null) {
                $code = new CodeObject($parse());
                $isStorable && CodeCache::shared()->remember($source, $code);
            }
        } catch (SyntaxError $error) {
            $this->throwError('SyntaxError', $error->getMessage());
        }
        $this->prepare($code);

        return $code;
    }

    public function prepare(CodeObject $code): void
    {
        try {
            $code->ensureBytecode();
        } catch (SyntaxError|LogicException $error) {
            $this->throwError('SyntaxError', $error->getMessage());
        }
    }

    /** @param list<string> $parameters */
    public function createFunction(array $parameters, string $body, string $keyword = 'function'): ScriptFunction
    {
        $source = "$keyword anonymous(" . implode(',', $parameters) . "\n) {\n$body\n}";
        $this->compile("($source)");
        $script = $this->compile($source);

        return new ScriptFunction($this, $script->code->children[0], $this->importScope($script->code));
    }

    private function importScope(CodeObject $script): ?Scope
    {
        if ($script->literal->parameterCount === 0) {
            return null;
        }
        $scope = new Scope(null, 1);
        $scope->slots[0] = $this->importer;

        return $scope;
    }

    public function runTask(Closure $task): mixed
    {
        $this->depth = 0;
        $this->deadline = microtime(true) + $this->timeLimit;
        $this->overflowCount = 0;
        try {
            return $task();
        } finally {
            $this->depth = 0;
            $this->drainMicrotasks();
            $this->deadline = INF;
            $this->garbageCollector->collectIfGrown();
        }
    }

    public function enqueueMicrotask(Closure $job): void
    {
        $this->microtasks->enqueue($job);
    }

    private function drainMicrotasks(): void
    {
        if ($this->isDraining) {
            return;
        }
        $this->isDraining = true;
        try {
            while (!$this->microtasks->isEmpty()) {
                try {
                    ($this->microtasks->dequeue())();
                } catch (JsThrow $thrown) {
                    $this->reportUnhandled($thrown->value);
                }
                $this->depth = 0;
            }
        } finally {
            $this->microtasks = new SplQueue();
            $this->isDraining = false;
        }
        $this->reportRejections();
    }

    public function trackRejection(JsPromise $promise): void
    {
        $this->rejections[] = $promise;
        if (count($this->rejections) === 1) {
            $this->enqueueMicrotask(static fn() => null);
        }
    }

    private function reportRejections(): void
    {
        [$rejections, $this->rejections] = [$this->rejections, []];
        foreach ($rejections as $promise) {
            if (!$promise->isHandled && ($this->onUnhandledRejection === null || !($this->onUnhandledRejection)($promise))) {
                $this->logUncaught($promise->result);
            }
        }
    }

    /** @param list<mixed> $arguments */
    public function call(mixed $function, mixed $self, array $arguments, string $name = 'value'): mixed
    {
        if ($function instanceof ScriptFunction) {
            return $this->invoke($function, $self, $arguments);
        }
        if (!$function instanceof JsFunction) {
            $this->throwError('TypeError', "$name is not a function");
        }

        return $function->call($self, $arguments);
    }

    /** @param list<mixed> $arguments */
    public function construct(mixed $constructor, array $arguments, string $name = 'value'): JsObject
    {
        if (!$constructor instanceof JsFunction || !$constructor->isConstructor()) {
            $this->throwError('TypeError', "$name is not a constructor");
        }

        return $constructor->construct($arguments, $constructor);
    }

    /** @param list<mixed> $arguments */
    public function invoke(ScriptFunction $function, mixed $self, array $arguments): mixed
    {
        $literal = $function->code->literal;
        if ($literal->isGenerator) {
            return $this->startGenerator($function, $self, $arguments);
        }
        if ($literal->isAsync) {
            return $this->startAsync(fn() => $this->execute($function, $self, $arguments));
        }
        if ($literal->isClassConstructor()) {
            $this->throwError('TypeError', "Class constructor {$literal->name} cannot be invoked without 'new'");
        }

        return $this->execute($function, $self, $arguments);
    }

    public function prototypeFor(?JsObject $newTarget, JsObject $default): JsObject
    {
        $prototype = $newTarget?->properties['prototype'] ?? $newTarget?->get('prototype');

        return $prototype instanceof JsObject ? $prototype : $default;
    }

    /** @param list<mixed> $arguments */
    public function execute(ScriptFunction $function, mixed $self, array $arguments, ?JsObject $newTarget = null): mixed
    {
        $code = $function->code;
        $compiled = $code->compiled;
        if ($compiled === null) {
            if ($code->instructions === null && $code->storedNatives === []) {
                $this->prepare($code);
            }
            $compiled = $this->tiers->onCall($code);
        }
        if ($compiled !== null) {
            return $compiled($this, $function, $self, $arguments, $newTarget, null);
        }
        if ($code->instructions === null) {
            $this->prepare($code);
        }
        $registers = $code->initialRegisters;
        for ($index = $code->literal->parameterCount - 1; $index >= 0; $index--) {
            $registers[$index] = $arguments[$index] ?? null;
        }

        return $this->interpreter->run(new Frame($function, $self, $arguments, $newTarget, $registers, $function->scope));
    }

    public function deoptimize(Frame $frame): mixed
    {
        $this->tiers->onDeoptimization($frame->callee->code, $frame->pc);

        return $this->resume($frame);
    }

    public function resume(Frame $frame): mixed
    {
        return $this->interpreter->run($frame);
    }

    private function startGenerator(ScriptFunction $function, mixed $self, array $arguments): JsGenerator|JsAsyncGenerator
    {
        if ($function->code->literal->isAsync) {
            return new JsAsyncGenerator($this, $this->prototypeFor($function, $this->realm->asyncGeneratorPrototype), fn() => $this->execute($function, $self, $arguments));
        }
        $prototype = $this->prototypeFor($function, $this->realm->generatorPrototype);

        return new JsGenerator($this, $prototype, fn() => $this->execute($function, $self, $arguments));
    }

    private function startAsync(Closure $body): JsPromise
    {
        $promise = new JsPromise($this);
        $fiber = new Fiber($body);
        $this->stepAsync($fiber, $promise, static fn() => $fiber->start());

        return $promise;
    }

    public function resumeAsync(Fiber $fiber): JsPromise
    {
        $promise = new JsPromise($this);
        $this->stepAsync($fiber, $promise, static fn() => $fiber->resume([JsGenerator::NEXT, null]));

        return $promise;
    }

    private function stepAsync(Fiber $fiber, JsPromise $promise, Closure $advance): void
    {
        $depth = $this->depth;
        try {
            $awaited = $advance();
        } catch (JsThrow $thrown) {
            $promise->reject($thrown->value);
            return;
        } finally {
            $this->depth = $depth;
        }
        if ($fiber->isTerminated()) {
            $promise->resolve($fiber->getReturn());
            return;
        }
        JsPromise::resolved($this, $awaited)->subscribe(
            fn(mixed $value) => $this->stepAsync($fiber, $promise, static fn() => $fiber->resume([JsGenerator::NEXT, $value])),
            fn(mixed $reason) => $this->stepAsync($fiber, $promise, static fn() => $fiber->resume([JsGenerator::THROW, $reason])),
        );
    }

    public function guardStack(): void
    {
        if ($this->depth > self::MAX_DEPTH) {
            if (++$this->overflowCount > self::MAX_OVERFLOWS) {
                throw new ScriptAborted('Script terminated after too many stack overflows');
            }
            throw self::createShallowThrow($this->newError('RangeError', 'Maximum call stack size exceeded'));
        }
        $this->callBudget = $this->checkInterrupts();
    }

    private static function createShallowThrow(JsObject $error): JsThrow
    {
        $fiber = new Fiber(static fn() => new JsThrow($error));
        $fiber->start();

        return $fiber->getReturn();
    }

    public function checkInterrupts(): int
    {
        if ($this->onInterrupt !== null) {
            ($this->onInterrupt)();
        }
        $this->garbageCollector->collectIfGrown();
        if (microtime(true) > $this->deadline) {
            throw new ScriptAborted("Script terminated after {$this->timeLimit} s");
        }

        return self::LOOP_BUDGET;
    }

    /** @param array<string|int,mixed> $properties */
    public function newObject(array $properties = [], ?JsObject $prototype = null): JsObject
    {
        $object = new JsObject($prototype ?? $this->realm->objectPrototype);
        $object->properties = $properties;

        return $object;
    }

    /** @param list<mixed> $items */
    public function newArray(array $items = []): JsArray
    {
        return new JsArray($this->realm->arrayPrototype, $items);
    }

    /** @param Closure(mixed, list<mixed>, ?JsObject): mixed $body */
    public function nativeFunction(string $name, int $arity, Closure $body): NativeFunction
    {
        return new NativeFunction($this, $name, $arity, $body);
    }

    public function newError(string $type, string $message): JsError
    {
        $error = new JsError($this->realm->errorPrototypes[$type]);
        $error->define('message', $message, JsObject::HIDDEN);
        $error->define('stack', "$type: $message" . StackTrace::capture(), JsObject::HIDDEN);

        return $error;
    }

    public function throwError(string $type, string $message): never
    {
        throw new JsThrow($this->newError($type, $message));
    }

    public function log(string $level, string $message): void
    {
        ($this->log)($level, $message);
    }

    public function reportUnhandled(mixed $error): void
    {
        if ($this->onUncaught === null || !($this->onUncaught)($error)) {
            $this->logUncaught($error);
        }
    }

    public function logUncaught(mixed $error): void
    {
        $this->log('error', 'Uncaught ' . Inspector::format($error));
    }
}
