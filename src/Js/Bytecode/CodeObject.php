<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use Closure;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Syntax\FunctionLiteral;

final class CodeObject
{
    /** @var ?list<array{int,mixed,mixed,mixed,mixed}> */
    public ?array $instructions = null;
    public int $registerCount = 0;
    /** @var list<CodeObject> */
    public array $children = [];
    /** @var array<int,string> */
    public array $calleeNames = [];
    /** @var list<array{list<?string>,list<string>}> */
    public array $templates = [];
    /** @var array<int,JsArray> */
    public array $templateObjects = [];

    /** @var list<int> */
    public array $feedback = [];
    public int $hotness = 0;
    public int $deoptimizations = 0;
    public bool $optimizationDisabled = false;

    public ?Closure $compiled = null;
    public ?Closure $directEntry = null;

    public function __construct(public readonly FunctionLiteral $literal) {}

    public function ensureBytecode(): void
    {
        if ($this->instructions === null) {
            $this->literal->ensureParsed();
            BytecodeGenerator::generate($this);
            $this->literal->releaseSyntax();
        }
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
