<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use Closure;
use Phpromium\Js\Bytecode\Cache\BytecodeStorage;
use Phpromium\Js\Bytecode\Cache\StoredBytecode;
use Phpromium\Js\Jit\Maglev\NativeCode;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Syntax\FunctionLiteral;

final class CodeObject
{
    /** @var ?list<array{int,mixed,mixed,mixed,mixed}> */
    public ?array $instructions = null;
    public int $registerCount = 0;
    /** @var list<mixed> values of the last registers, which no instruction writes */
    public array $constants = [];
    /** @var list<mixed> what the registers hold when the function starts */
    public array $initialRegisters = [];
    /** @var list<CodeObject> */
    public array $children = [];
    /** @var array<int,string> */
    public array $calleeNames = [];
    /** @var list<array{list<?string>,list<string>}> */
    public array $templates = [];
    /** @var list<LiteralTemplate> */
    public array $literals = [];
    /** @var array<int,JsArray> */
    public array $templateObjects = [];

    /** @var list<int> */
    public array $feedback = [];
    public int $hotness = 0;
    public int $deoptimizations = 0;
    public bool $optimizationDisabled = false;
    public int $nativeEntry = 0;
    public int $nativeConstruct = 0;
    public ?NativeCode $nativeCode = null;

    public ?Closure $compiled = null;
    public ?Closure $directEntry = null;

    public ?BytecodeStorage $storage = null;
    public ?StoredBytecode $stored = null;
    /** @var array<int|string,StoredBytecode> machine code by loop offset or name of the entry */
    public array $storedNatives = [];
    private int $hotnessAtLastRelease = 0;
    /** @var list<array{LiteralTemplate|string,LiteralTemplate|string,int}> old constant, new one and which of the copies */
    private array $replacements = [];

    public readonly bool $isPlain;

    public function __construct(public readonly FunctionLiteral $literal)
    {
        $this->isPlain = !$literal->isAsync && !$literal->isGenerator && !$literal->isClassConstructor();
    }

    /** @return bool true if an optimized version runs or is due; counts the call otherwise */
    public function isWarm(): bool
    {
        return $this->compiled !== null || (!$this->optimizationDisabled && ($this->hotness += TierManager::CALL_WEIGHT) > TierManager::HOT);
    }

    public function ensureBytecode(): void
    {
        if ($this->instructions !== null) {
            return;
        }
        $precompiled = $this->stored === null ? $this->literal->takePrecompiled() : null;
        if ($precompiled !== null) {
            $this->adopt(...$precompiled);
        }
        if ($this->stored !== null) {
            [$this->instructions, $this->registerCount, $this->calleeNames, $this->templates, $this->literals, $this->constants] = $this->stored->read();
            foreach ($this->replacements as [$old, $new, $copy]) {
                $positions = $this->positionsOf($old);
                $this->write($positions[$copy], $new);
            }
        } else {
            $this->literal->ensureParsed();
            BytecodeGenerator::generate($this);
            $this->literal->releaseSyntax();
            $this->store();
        }
        $this->initialRegisters = $this->createRegisters();
        if ($this->feedback === []) {
            $this->feedback = array_fill(0, count($this->instructions), Feedback::NONE);
        }
        $this->storage?->track($this);
    }

    private function store(): void
    {
        if ($this->storage !== null) {
            $this->stored = $this->storage->append(serialize([$this->instructions, $this->registerCount, $this->calleeNames, $this->templates, $this->literals, $this->constants]));
            foreach ($this->children as $child) {
                $child->storage = $this->storage;
            }
        }
    }

    private function adopt(CodeObject $compiled, string $bytecode): void
    {
        $offset = $this->storage->length;
        $this->storage->append($bytecode);
        $this->literal->adopt($compiled->literal);
        $this->stored = $compiled->stored->moveTo($this->storage, $offset);
        $this->children = $pending = $compiled->children;
        while ($pending !== []) {
            $code = array_pop($pending);
            $code->storage = $this->storage;
            $code->stored = $code->stored?->moveTo($this->storage, $offset);
            $code->literal->moveTo($this->literal->source);
            array_push($pending, ...$code->children);
        }
    }

    public function discardBytecode(): void
    {
        $this->instructions = null;
        $this->initialRegisters = $this->constants = $this->calleeNames = $this->templates = $this->literals = $this->feedback = [];
    }

    public function isStorable(): bool
    {
        return $this->storage !== null;
    }

    public function storeNative(int|string $entry, ?string $native): void
    {
        if ($native !== null) {
            $this->storedNatives[$entry] = $this->storage->append($native);
        }
    }

    /** @return bool false if a constant is missing or the code does not use the old one as often as expected */
    public function replaceConstant(LiteralTemplate|string|null $old, LiteralTemplate|string|null $new, int $copy, int $copyCount): bool
    {
        if ($old === null || $new === null || is_string($old) !== is_string($new)) {
            return false;
        }
        $this->ensureBytecode();
        $positions = $this->positionsOf($old);
        if (count($positions) !== $copyCount || count(array_unique(array_column($positions, 0))) !== 1) {
            return false;
        }
        $this->write($positions[$copy], $new);
        $this->initialRegisters = $this->createRegisters();
        $this->replacements[] = [$old, $new, $copy];
        $this->storedNatives = [];
        $this->hotness = 0;

        return true;
    }

    /** @return list<array{string,int}> the list and the index of every copy of the constant */
    private function positionsOf(LiteralTemplate|string $constant): array
    {
        $isText = is_string($constant);
        $found = $isText ? [
            'constants' => array_keys($this->constants, $constant, true),
            'instructions' => array_keys(array_filter($this->instructions, static fn(array $instruction) => $instruction[0] === Op::LOAD_CONST && $instruction[2] === $constant)),
        ] : ['literals' => array_keys(array_map(serialize(...), $this->literals), serialize($constant), true)];
        $positions = [];
        foreach ($found as $list => $indexes) {
            foreach ($indexes as $index) {
                $positions[] = [$list, $index];
            }
        }

        return $positions;
    }

    /** @param array{string,int} $position */
    private function write(array $position, LiteralTemplate|string $value): void
    {
        [$list, $index] = $position;
        if ($list === 'instructions') {
            $this->instructions[$index][2] = $value;
        } else {
            $this->{$list}[$index] = $value;
        }
    }

    /** @return list<mixed> */
    private function createRegisters(): array
    {
        return $this->registerCount === 0 ? [] : [...array_fill(0, $this->registerCount - count($this->constants), null), ...$this->constants];
    }

    public function releaseUnusedInstructions(): bool
    {
        if ($this->compiled === null && $this->hotness !== $this->hotnessAtLastRelease) {
            $this->hotnessAtLastRelease = $this->hotness;
            return false;
        }
        $this->instructions = null;

        return true;
    }

    public function __serialize(): array
    {
        return [$this->literal, $this->children, $this->storage, $this->stored, $this->storedNatives, $this->hotness > TierManager::WARM];
    }

    public function __unserialize(array $data): void
    {
        [$this->literal, $this->children, $this->storage, $this->stored, $this->storedNatives, $wasWarm] = $data;
        $this->hotness = match (true) {
            $this->storedNatives !== [] => TierManager::HOT,
            $wasWarm => TierManager::HOT - TierManager::WARM,
            default => 0,
        };
        $this->isPlain = !$this->literal->isAsync && !$this->literal->isGenerator && !$this->literal->isClassConstructor();
    }

    public function install(Closure $compiled): void
    {
        $literal = $this->literal;
        $this->compiled = $compiled;
        $this->directEntry = $literal->isClassConstructor() || $literal->isAsync || $literal->isGenerator ? null : $compiled;
    }

    public function discardOptimizedCode(): void
    {
        $this->compiled = $this->directEntry = null;
        $this->hotness = 0;
    }

    public function displayName(): string
    {
        return $this->literal->name !== '' ? $this->literal->name : ($this->literal->kind === FunctionLiteral::SCRIPT ? '(script)' : '(anonymous)');
    }

    public function disassemble(): string
    {
        $this->ensureBytecode();
        $lines = ["[{$this->displayName()}] {$this->registerCount} registers"];
        foreach ($this->instructions as $pc => $instruction) {
            $operands = array_map(static fn(mixed $operand) => json_encode($operand, JSON_PARTIAL_OUTPUT_ON_ERROR), array_slice($instruction, 1));
            $lines[] = sprintf('%5d  %-22s %s', $pc, Op::name($instruction[0]), implode(', ', $operands));
        }

        return implode("\n", $lines) . "\n";
    }
}
