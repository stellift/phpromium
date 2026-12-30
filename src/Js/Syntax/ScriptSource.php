<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

use Phpromium\Js\Bytecode\Background\PrecompiledFunctions;
use Phpromium\Js\Bytecode\CodeObject;

final class ScriptSource
{
    public const LAZY_LENGTH = 4_000;

    /** @var ?array<int,PreparsedFunction> */
    private ?array $functions;
    private string $storedFunctions = '';
    /** @var list<array{int,string,string}> offset, text in the parsed source and text in the script itself */
    private array $edits = [];
    /** @var array<int,int> ends of the functions compiled elsewhere by the offset of their parameters */
    private array $compiledElsewhere = [];
    public ?PrecompiledFunctions $precompiled = null;

    /** @param ?array<int,PreparsedFunction> $functions */
    public function __construct(public private(set) string $text, ?bool $isLazy = null, ?array $functions = null)
    {
        $this->functions = $functions ?? ($isLazy ?? strlen($text) >= self::LAZY_LENGTH ? Preparser::scan($text) ?? [] : []);
    }

    /** @return array<int,PreparsedFunction> */
    public function functions(): array
    {
        return $this->functions ??= unserialize($this->storedFunctions, ['allowed_classes' => [PreparsedFunction::class]]);
    }

    public function take(int $start): PreparsedFunction
    {
        $function = $this->functions()[$start];
        unset($this->functions[$start]);

        return $function;
    }

    /** @return ?array{CodeObject,string} code of the function whose parameters start there, or of the segment within that scope */
    public function takePrecompiled(int $start, int $end, ?StaticScope $segmentScope): ?array
    {
        $function = $segmentScope === null ? $this->precompiled?->take($start) : $this->precompiled?->takeSegment($start, $segmentScope);
        if ($function !== null) {
            $this->compiledElsewhere[$start] = $end;
        }

        return $function;
    }

    private function forgetCompiledElsewhere(): void
    {
        $compiled = $this->compiledElsewhere;
        $this->compiledElsewhere = [];
        $functions = $this->functions();
        ksort($compiled);
        ksort($functions);
        $end = 0;
        $starts = array_keys($compiled);
        $next = 0;
        foreach (array_keys($functions) as $start) {
            while (isset($starts[$next]) && $starts[$next] <= $start) {
                $end = max($end, $compiled[$starts[$next++]]);
            }
            if ($start < $end) {
                unset($functions[$start]);
            }
        }
        $this->functions = $functions;
    }

    public function hasUnparsedFunctionAt(int $offset): bool
    {
        return array_any($this->functions(), static fn(PreparsedFunction $function, int $start) => $start <= $offset && $offset < $function->end);
    }

    /** @param list<array{int,string,string}> $edits in the order of their offsets */
    public function edit(array $edits): void
    {
        $this->edits = $edits;
    }

    public function slice(int $start, int $end): string
    {
        $slice = substr($this->text, $start, $end - $start);
        foreach (array_reverse($this->edits) as [$offset, $old, $new]) {
            if ($start <= $offset && $offset < $end) {
                $slice = substr_replace($slice, $new, $offset - $start, strlen($old));
            }
        }

        return $slice;
    }

    public function storedFunctions(): string
    {
        if ($this->compiledElsewhere !== []) {
            $this->forgetCompiledElsewhere();
        }

        return $this->functions === null ? $this->storedFunctions : serialize($this->functions);
    }

    public function restore(string $text, string $storedFunctions): void
    {
        $this->text = $text;
        $this->storedFunctions = $storedFunctions;
    }

    public function __serialize(): array
    {
        return [];
    }

    public function __unserialize(array $data): void
    {
        $this->functions = null;
    }
}
