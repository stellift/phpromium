<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

use Phpromium\Js\Bytecode\CodeObject;

final class FunctionLiteral
{
    public const SCRIPT = 'script';
    public const MODULE = 'module';
    public const NORMAL = 'normal';
    public const ARROW = 'arrow';
    public const METHOD = 'method';
    public const CONSTRUCTOR = 'constructor';
    public const DERIVED_CONSTRUCTOR = 'derivedConstructor';

    public ?StaticScope $scope = null;
    public ?StaticScope $outerScope = null;
    /** @var list<array> */
    public array $parameters = [];
    /** @var list<array> */
    public array $body = [];
    public bool $isStrict = false;
    public bool $isParsed = true;
    public bool $isSegment = false;
    public bool $returnsCompletion = false;
    public bool $isImplicitConstructor = false;
    public ?string $selfName = null;
    public ?Variable $selfReference = null;
    public ?ModuleSyntax $module = null;
    public int $parameterCount = 0;
    public int $parametersStart = 0;
    private int $arity = PreparsedFunction::UNKNOWN_ARITY;

    public private(set) ?ScriptSource $source = null;
    private int $start = 0;
    private int $end = 0;

    public function __construct(
        public string $name,
        public readonly string $kind,
        public readonly bool $isAsync = false,
        public readonly bool $isGenerator = false,
    ) {}

    public function __serialize(): array
    {
        $this->isParsed && $this->arity();

        return [$this->name, $this->kind, $this->isAsync, $this->isGenerator, $this->scope, $this->outerScope, $this->parameters, $this->body, $this->isStrict, $this->isParsed, $this->isImplicitConstructor, $this->selfName, $this->parameterCount, $this->parametersStart, $this->arity, $this->source, $this->start, $this->end, $this->module, $this->isSegment];
    }

    public function __unserialize(array $data): void
    {
        [$this->name, $this->kind, $this->isAsync, $this->isGenerator, $this->scope, $this->outerScope, $this->parameters, $this->body, $this->isStrict, $this->isParsed, $this->isImplicitConstructor, $this->selfName, $this->parameterCount, $this->parametersStart, $this->arity, $this->source, $this->start, $this->end, $this->module, $this->isSegment] = $data;
    }

    public function isArrow(): bool
    {
        return $this->kind === self::ARROW;
    }

    public function isClassConstructor(): bool
    {
        return $this->kind === self::CONSTRUCTOR || $this->kind === self::DERIVED_CONSTRUCTOR;
    }

    public function isConstructor(): bool
    {
        return $this->isClassConstructor() || ($this->kind === self::NORMAL && !$this->isAsync && !$this->isGenerator);
    }

    public function locate(ScriptSource $source, int $start, int $end): void
    {
        [$this->source, $this->start, $this->end] = [$source, $start, $end];
    }

    public function sourceText(): string
    {
        return $this->source?->slice($this->start, $this->end) ?? '';
    }

    public function spans(int $offset): bool
    {
        return $this->start <= $offset && $offset < $this->end;
    }

    public function defer(PreparsedFunction $function, int $parametersStart, StaticScope $outerScope): void
    {
        $this->isParsed = false;
        $this->arity = $function->arity;
        $this->parametersStart = $parametersStart;
        $this->outerScope = $outerScope;
    }

    public function ensureParsed(): void
    {
        if (!$this->isParsed) {
            Parser::parseDeferred($this, $this->source);
            $this->isParsed = true;
        }
    }

    public function length(): int
    {
        return $this->end - $this->start;
    }

    /** @return ?array{CodeObject,string} */
    public function takePrecompiled(): ?array
    {
        return $this->isParsed ? null : $this->source?->takePrecompiled($this->parametersStart, $this->isSegment ? $this->parametersStart + 1 : $this->end, $this->isSegment ? $this->outerScope : null);
    }

    public function adopt(FunctionLiteral $compiled): void
    {
        [$this->isStrict, $this->isImplicitConstructor, $this->parameterCount, $this->arity] = [$compiled->isStrict, $compiled->isImplicitConstructor, $compiled->parameterCount, $compiled->arity];
        $this->isParsed = true;
        $this->releaseSyntax();
    }

    public function moveTo(ScriptSource $source): void
    {
        $this->source = $source;
    }

    public function arity(): int
    {
        if ($this->arity === PreparsedFunction::UNKNOWN_ARITY) {
            $this->ensureParsed();
            $this->arity = $this->countRequiredParameters();
        }

        return $this->arity;
    }

    private function countRequiredParameters(): int
    {
        foreach ($this->parameters as $index => $parameter) {
            if ($parameter['type'] === 'AssignmentPattern' || $parameter['type'] === 'RestElement') {
                return $index;
            }
        }

        return count($this->parameters);
    }

    public function releaseSyntax(): void
    {
        $this->arity();
        $this->scope?->keepCaptured();
        $this->parameters = $this->body = [];
        $this->scope = $this->outerScope = $this->selfReference = null;
    }
}
