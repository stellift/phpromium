<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

use LogicException;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Syntax\FunctionLiteral;
use Phpromium\Js\Syntax\ModuleSyntax;
use Phpromium\Js\Syntax\StaticScope;
use Phpromium\Js\Syntax\Variable;

final class BytecodeGenerator
{
    private const BINARY = [
        '+' => Op::ADD, '-' => Op::SUB, '*' => Op::MUL, '/' => Op::DIV, '%' => Op::MOD, '**' => Op::EXP,
        '&' => Op::BIT_AND, '|' => Op::BIT_OR, '^' => Op::BIT_XOR, '<<' => Op::SHIFT_LEFT, '>>' => Op::SHIFT_RIGHT, '>>>' => Op::SHIFT_RIGHT_UNSIGNED,
        '==' => Op::EQUAL, '!=' => Op::NOT_EQUAL, '===' => Op::STRICT_EQUAL, '!==' => Op::STRICT_NOT_EQUAL,
        '<' => Op::LESS, '<=' => Op::LESS_EQUAL, '>' => Op::GREATER, '>=' => Op::GREATER_EQUAL,
        'instanceof' => Op::INSTANCE_OF, 'in' => Op::IN,
    ];
    private const LOGICAL_JUMPS = ['&&' => Op::JUMP_IF_FALSE, '||' => Op::JUMP_IF_TRUE];
    private const UNARY = ['-' => Op::NEGATE, '+' => Op::TO_NUMBER, '!' => Op::NOT, '~' => Op::BIT_NOT, 'typeof' => Op::TYPEOF];
    private const WRITES_LAST = ['Literal' => 1, 'NullLiteral' => 1, 'Identifier' => 1, 'BinaryExpression' => 1, 'CallExpression' => 1, 'MemberExpression' => 1];

    private const COMPLETION_NORMAL = 0;
    private const COMPLETION_THROW = 1;
    private const FIRST_DEFERRED = 2;

    /** @var list<array> */
    private array $instructions = [];
    private const MAX_LITERAL_REGISTERS = 32;

    private ?int $completion = null;
    private int $nextRegister = 0;
    private int $registerCount = 0;
    private StaticScope $scope;
    /** @var list<StaticScope> */
    private array $heapScopes = [];
    /** @var list<ControlEntry> */
    private array $control = [];
    private ?Label $handler = null;
    /** @var list<string> */
    private array $pendingLabels = [];
    /** @var list<Label> */
    private array $chainExits = [];

    private function __construct(private readonly CodeObject $code, private readonly FunctionLiteral $function)
    {
        $this->scope = $function->scope;
    }

    public static function generate(CodeObject $code): void
    {
        $generator = new self($code, $code->literal);
        $generator->generateFunction();
        $code->instructions = $generator->resolveLabels();
        $code->registerCount = $generator->registerCount;
        RegisterOptimizer::optimize($code);
    }

    private function emit(int $op, mixed $a = null, mixed $b = null, mixed $c = null, mixed $d = null): int
    {
        $this->instructions[] = [$op, $a, $b, $c, $d];

        return count($this->instructions) - 1;
    }

    private function bind(Label $label): void
    {
        $label->position = count($this->instructions);
    }

    /** @return list<array> */
    private function resolveLabels(): array
    {
        foreach ($this->instructions as &$instruction) {
            $operand = Operands::JUMP_TARGET[$instruction[0]] ?? null;
            if ($operand !== null && $instruction[$operand] instanceof Label) {
                $instruction[$operand] = $instruction[$operand]->position;
            }
        }

        return $this->instructions;
    }

    private function newRegister(): int
    {
        $register = $this->nextRegister++;
        $this->registerCount = max($this->registerCount, $this->nextRegister);

        return $register;
    }

    private function withTemporaries(callable $body): void
    {
        $mark = $this->nextRegister;
        $body();
        $this->nextRegister = $mark;
    }

    private function loadConstant(mixed $value, ?int $target = null): int
    {
        $target ??= $this->newRegister();
        $this->emit(Op::LOAD_CONST, $target, $value);

        return $target;
    }

    private function move(?int $target, int $source): void
    {
        if ($target !== null && $target !== $source) {
            $this->emit(Op::MOVE, $target, $source);
        }
    }

    private function setHandler(?Label $handler): void
    {
        $this->handler = $handler;
        $this->emit(Op::SET_HANDLER, $handler ?? -1);
    }

    private function heapDepth(): int
    {
        return count($this->heapScopes);
    }

    private function popHeapScopes(int $depth): void
    {
        if ($this->heapDepth() > $depth) {
            $this->emit(Op::POP_SCOPE, $this->heapDepth() - $depth);
        }
    }

    private function generateFunction(): void
    {
        $parameters = $this->function->parameters;
        $this->nextRegister = $this->registerCount = $this->function->parameterCount;
        $this->keepParametersInPlace($parameters);
        if ($this->function->kind === FunctionLiteral::DERIVED_CONSTRUCTOR) {
            $this->function->scope->find(StaticScope::THIS);
        }
        $this->allocate($this->function->scope);
        $this->initializeImplicitVariables();
        foreach ($parameters as $index => $parameter) {
            $this->bindParameter($parameter, $index);
        }
        $this->hoistFunctions($this->function->body);
        if ($this->function->kind === FunctionLiteral::MODULE) {
            $this->finishInstantiation();
        }
        if ($this->function->returnsCompletion) {
            $this->completion = $this->newRegister();
            $this->loadConstant(null, $this->completion);
        }
        $statements = $this->function->body;
        $this->function->body = [];
        foreach (array_keys($statements) as $index) {
            $statement = $statements[$index];
            $statements[$index] = null;
            $this->statement($statement);
        }
        $this->emitReturn($this->completion);
    }

    private function finishInstantiation(): void
    {
        $this->withTemporaries(function (): void {
            $undefined = $this->loadConstant(null);
            foreach ($this->scope->variables as $variable) {
                if ($variable->isExported && $variable->kind === 'var') {
                    $this->storeVariable($variable, $undefined);
                }
            }
            $this->emit(Op::YIELD, $undefined, $undefined);
        });
    }

    private function keepParametersInPlace(array $parameters): void
    {
        foreach ($parameters as $index => $parameter) {
            if ($parameter['type'] === 'Identifier') {
                $this->function->scope->variables[$parameter['name']]->register = $index;
            }
        }
    }

    private function bindParameter(array $parameter, int $index): void
    {
        if ($parameter['type'] === 'RestElement') {
            $this->emit(Op::LOAD_REST, $index, $index);
            $parameter = $parameter['target'];
        }
        $this->withTemporaries(fn() => $this->bindPattern($parameter, $index, true));
    }

    private function initializeImplicitVariables(): void
    {
        $loads = [
            StaticScope::THIS => $this->function->kind === FunctionLiteral::DERIVED_CONSTRUCTOR ? Op::LOAD_CONST : Op::LOAD_THIS,
            StaticScope::ARGUMENTS => Op::LOAD_ARGUMENTS,
            StaticScope::NEW_TARGET => Op::LOAD_NEW_TARGET,
            StaticScope::HOME_OBJECT => Op::LOAD_HOME_OBJECT,
        ];
        foreach ($this->function->scope->variables as $variable) {
            if ($variable->isImplicit()) {
                $this->initializeWith($variable, $loads[$variable->name]);
            }
        }
        if ($this->function->selfReference !== null) {
            $this->initializeWith($this->function->selfReference, Op::LOAD_CALLEE);
        }
    }

    private function initializeWith(Variable $variable, int $op): void
    {
        $this->withTemporaries(function () use ($variable, $op): void {
            $register = $variable->captured ? $this->newRegister() : $variable->register;
            $this->emit($op, $register);
            $this->storeVariable($variable, $register);
        });
    }

    private function allocate(StaticScope $scope): void
    {
        $captured = $scope->capturedVariables();
        $scope->heapSize = count($captured);
        if ($captured !== []) {
            $this->emit(Op::PUSH_SCOPE, count($captured));
            $this->heapScopes[] = $scope;
        }
        foreach ($captured as $slot => $variable) {
            $variable->slot = $slot;
        }
        foreach ($scope->variables as $variable) {
            if ($scope->isGlobal($variable) || $variable->import !== null) {
                continue;
            }
            $isInPlace = $variable->kind === 'param' && $variable->register >= 0;
            if (!$variable->captured && !$isInPlace) {
                $variable->register = $this->newRegister();
            }
            if ($variable->hasDeadZone()) {
                $this->withTemporaries(fn() => $this->storeBinding($variable, $this->loadConstant(Hole::Uninitialized)));
            }
        }
    }

    private function withScope(StaticScope $scope, callable $body): void
    {
        $outer = $this->scope;
        $depth = $this->heapDepth();
        $this->withTemporaries(function () use ($scope, $body, $depth): void {
            $this->scope = $scope;
            $this->allocate($scope);
            $body();
            $this->popHeapScopes($depth);
        });
        $this->heapScopes = array_slice($this->heapScopes, 0, $depth);
        $this->scope = $outer;
    }

    private function resolve(string $name): ?Variable
    {
        $variable = $this->scope->find($name);

        return $variable === null || $variable->scope->isGlobal($variable) ? null : $variable;
    }

    private function resolveLocal(string $name): ?Variable
    {
        return $this->withVariables($name) === [] ? $this->resolve($name) : null;
    }

    /** @return list<Variable> */
    private function withVariables(string $name): array
    {
        $variables = [];
        for ($scope = $this->scope; $scope !== null && $scope->isInsideWith; $scope = $scope->parent) {
            if (isset($scope->variables[$name])) {
                break;
            }
            if ($scope->isWith) {
                $variables[] = $scope->variables[StaticScope::WITH_OBJECT];
            }
        }

        return $variables;
    }

    private function throughWith(string $name, callable $onObject, callable $otherwise): void
    {
        $end = new Label();
        foreach ($this->withVariables($name) as $variable) {
            $this->withTemporaries(function () use ($variable, $name, $onObject, $end): void {
                $object = $this->newRegister();
                $found = $this->newRegister();
                $next = new Label();
                $this->emit(Op::LOAD_SCOPED, $object, $this->heapDistance($variable), $variable->slot);
                $this->emit(Op::HAS_BINDING, $found, $object, $name);
                $this->emit(Op::JUMP_IF_FALSE, $found, $next);
                $onObject($object);
                $this->emit(Op::JUMP, $end);
                $this->bind($next);
            });
        }
        $otherwise();
        $this->bind($end);
    }

    private function heapDistance(Variable $variable): int
    {
        $index = array_search($variable->scope, $this->heapScopes, true);
        if ($index !== false) {
            return $this->heapDepth() - 1 - $index;
        }
        $distance = $this->heapDepth();
        for ($scope = $this->function->scope->parent; $scope !== $variable->scope; $scope = $scope->parent) {
            $distance += $scope->heapSize > 0 ? 1 : 0;
        }

        return $distance;
    }

    private function loadVariable(string $name, int $position, ?int $target): int
    {
        if (!$this->scope->isInsideWith || $this->withVariables($name) === []) {
            return $this->loadResolved($name, $position, $target);
        }
        $target ??= $this->newRegister();
        $this->throughWith(
            $name,
            fn(int $object) => $this->emit(Op::GET_NAMED, $target, $object, $name),
            fn() => $this->move($target, $this->loadResolved($name, $position, $target)),
        );

        return $target;
    }

    private function loadResolved(string $name, int $position, ?int $target): int
    {
        $variable = $this->resolve($name);
        if ($variable === null) {
            if ($name === 'undefined') {
                return $this->loadConstant(null, $target);
            }
            $target ??= $this->newRegister();
            $this->emit(Op::LOAD_GLOBAL, $target, $name);
            return $target;
        }
        if ($variable->import !== null) {
            return $this->loadImport($variable->import, $target);
        }
        $register = $variable->register;
        if ($variable->captured) {
            $register = $target ?? $this->newRegister();
            $this->emit(Op::LOAD_SCOPED, $register, $this->heapDistance($variable), $variable->slot);
        }
        if ($variable->hasDeadZone() && $position < $variable->position) {
            $this->emit(Op::CHECK_INITIALIZED, $register, $name);
        }

        return $register;
    }

    /** @param array{string,?string} $import */
    private function loadImport(array $import, ?int $target): int
    {
        [$namespace, $name] = $import;
        if ($name === null) {
            return $this->loadVariable($namespace, PHP_INT_MAX, $target);
        }
        $target ??= $this->newRegister();
        $this->withTemporaries(fn() => $this->emit(Op::GET_NAMED, $target, $this->loadVariable($namespace, PHP_INT_MAX, null), $name));

        return $target;
    }

    private function loadImplicit(string $name): int
    {
        return $this->loadVariable($name, PHP_INT_MAX, null);
    }

    private function storeVariable(Variable $variable, int $source): void
    {
        $this->storeBinding($variable, $source);
        if ($variable->isExported) {
            $this->withTemporaries(fn() => $this->emit(Op::SET_NAMED, $this->loadVariable(ModuleSyntax::EXPORTS, PHP_INT_MAX, null), $variable->name, $source, false));
        }
    }

    private function storeBinding(Variable $variable, int $source): void
    {
        if ($variable->captured) {
            $this->emit(Op::STORE_SCOPED, $this->heapDistance($variable), $variable->slot, $source);
        } else {
            $this->move($variable->register, $source);
        }
    }

    private function assignVariable(string $name, int $source, bool $isDeclaration): void
    {
        if (!$this->scope->isInsideWith || $this->withVariables($name) === []) {
            $this->assignResolved($name, $source, $isDeclaration);
            return;
        }
        $this->throughWith(
            $name,
            fn(int $object) => $this->emit(Op::SET_NAMED, $object, $name, $source, $this->function->isStrict),
            fn() => $this->assignResolved($name, $source, $isDeclaration),
        );
    }

    private function assignResolved(string $name, int $source, bool $isDeclaration): void
    {
        $variable = $this->scope->find($name);
        if (!$isDeclaration && $variable?->kind === 'const') {
            $this->emit(Op::THROW_CONST_ASSIGN, $name);
        } elseif ($variable === null || $variable->scope->isGlobal($variable)) {
            $this->emit(Op::STORE_GLOBAL, $name, $source, !$isDeclaration && $this->function->isStrict);
        } elseif ($variable->kind !== 'self') {
            $this->storeVariable($variable, $source);
        }
    }

    /** @param list<array> $statements */
    private function hoistFunctions(array $statements): void
    {
        foreach ($statements as $statement) {
            if ($statement['type'] === 'FunctionDeclaration') {
                $this->withTemporaries(fn() => $this->assignVariable($statement['name'], $this->newFunction($statement['function'], null), true));
            }
        }
        if ($this->scope->isScript()) {
            $this->declareGlobals();
        }
    }

    private function declareGlobals(): void
    {
        foreach ($this->scope->variables as $variable) {
            if ($variable->kind === 'var') {
                $this->emit(Op::DECLARE_GLOBAL, $variable->name);
            }
        }
    }

    private function statement(array $node): void
    {
        $this->withTemporaries(function () use ($node): void {
            match ($node['type']) {
                'ExpressionStatement' => $this->completion === null ? $this->effect($node['expression']) : $this->expression($node['expression'], $this->completion),
                'VariableDeclaration' => $this->variableDeclaration($node),
                'FunctionDeclaration', 'EmptyStatement' => null,
                'ClassDeclaration' => $this->assignVariable($node['name'], $this->classExpression($node['class']), true),
                'ReturnStatement' => $this->returnStatement($node),
                'IfStatement' => $this->ifStatement($node),
                'BlockStatement' => $this->block($node),
                'ForStatement' => $this->forStatement($node),
                'ForOfStatement', 'ForInStatement' => $this->forEachStatement($node),
                'WhileStatement' => $this->whileStatement($node),
                'DoWhileStatement' => $this->doWhileStatement($node),
                'BreakStatement', 'ContinueStatement' => $this->jumpStatement($node),
                'ThrowStatement' => $this->emit(Op::THROW, $this->expression($node['argument'])),
                'TryStatement' => $this->tryStatement($node),
                'SwitchStatement' => $this->switchStatement($node),
                'WithStatement' => $this->withStatement($node),
                'LabeledStatement' => $this->labeledStatement($node),
                'FieldDefinition' => $this->fieldDefinition($node),
                default => throw new LogicException("Unsupported statement: {$node['type']}"),
            };
        });
    }

    private function block(array $node): void
    {
        $this->withScope($node['scope'], function () use ($node): void {
            $this->hoistFunctions($node['body']);
            foreach ($node['body'] as $statement) {
                $this->statement($statement);
            }
        });
    }

    private function variableDeclaration(array $node): void
    {
        foreach ($node['declarations'] as ['target' => $target, 'init' => $init]) {
            if ($init === null && $node['kind'] === 'var') {
                continue;
            }
            $value = $init === null ? $this->loadConstant(null) : $this->expressionForTarget($init, $target, true);
            $this->bindPattern($target, $value, true);
        }
    }

    private function expressionForTarget(array $value, array $target, bool $isDeclaration): int
    {
        if ($target['type'] === 'Identifier' && isset(self::WRITES_LAST[$value['type']])) {
            $variable = $this->resolveLocal($target['name']);
            $isWritable = $isDeclaration || ($variable !== null && !in_array($variable->kind, ['const', 'self'], true));
            if ($variable !== null && !$variable->captured && $isWritable) {
                return $this->expression($value, $variable->register);
            }
        }

        return $this->expression($value);
    }

    private function returnStatement(array $node): void
    {
        $value = $node['argument'] === null ? null : $this->expression($node['argument']);
        if ($value !== null && $this->function->isAsync && $this->function->isGenerator) {
            $awaited = $this->newRegister();
            $this->emit(Op::AWAIT, $awaited, $value);
            $value = $awaited;
        }
        $this->emitReturn($value);
    }

    private function emitReturn(?int $value): void
    {
        if ($this->function->kind === FunctionLiteral::DERIVED_CONSTRUCTOR) {
            $result = $this->newRegister();
            $this->emit(Op::CONSTRUCT_RESULT, $result, $value ?? $this->loadConstant(null), $this->loadImplicit(StaticScope::THIS));
            $value = $result;
        }
        $value ??= $this->loadConstant(null);
        $this->unwind(null, $value, fn(int $register) => $this->emit(Op::RETURN, $register));
    }

    private function ifStatement(array $node): void
    {
        $else = new Label();
        $end = new Label();
        $this->jumpIfFalse($node['test'], $else);
        $this->statement($node['consequent']);
        if ($node['alternate'] === null) {
            $this->bind($else);
            return;
        }
        $this->emit(Op::JUMP, $end);
        $this->bind($else);
        $this->statement($node['alternate']);
        $this->bind($end);
    }

    private function jumpIfFalse(array $test, Label $target): void
    {
        $this->jumpIf(false, $test, $target);
    }

    private function jumpIf(bool $expected, array $test, Label $target): void
    {
        $operator = $test['operator'] ?? null;
        if ($test['type'] === 'UnaryExpression' && $operator === '!') {
            $this->jumpIf(!$expected, $test['argument'], $target);
        } elseif ($test['type'] === 'LogicalExpression' && $operator === ($expected ? '||' : '&&')) {
            $this->jumpIf($expected, $test['left'], $target);
            $this->jumpIf($expected, $test['right'], $target);
        } elseif ($test['type'] === 'LogicalExpression' && $operator === ($expected ? '&&' : '||')) {
            $skip = new Label();
            $this->jumpIf(!$expected, $test['left'], $skip);
            $this->jumpIf($expected, $test['right'], $target);
            $this->bind($skip);
        } else {
            $this->withTemporaries(fn() => $this->emit($expected ? Op::JUMP_IF_TRUE : Op::JUMP_IF_FALSE, $this->expression($test), $target));
        }
    }

    private function forStatement(array $node): void
    {
        $this->withScope($node['scope'], function () use ($node): void {
            $init = $node['init'];
            if ($init !== null) {
                $init['type'] === 'VariableDeclaration' ? $this->statement($init) : $this->withTemporaries(fn() => $this->effect($init));
            }
            $clonesScope = $node['scope']->heapSize > 0;
            $this->loop($node['test'], $node['body'], function () use ($node, $clonesScope): void {
                if ($clonesScope) {
                    $this->emit(Op::CLONE_SCOPE);
                }
                if ($node['update'] !== null) {
                    $this->withTemporaries(fn() => $this->effect($node['update']));
                }
            });
        });
    }

    private function whileStatement(array $node): void
    {
        $this->loop($node['test'], $node['body'], static fn() => null);
    }

    private function loop(?array $test, array $body, callable $update): void
    {
        $entry = $this->enterBreakable(new Label());
        $start = new Label();
        $this->bind($start);
        if ($test !== null) {
            $this->jumpIfFalse($test, $entry->break);
        }
        $this->statement($body);
        $this->bind($entry->continue);
        $update();
        $this->emit(Op::JUMP_LOOP, $start);
        $this->leaveBreakable($entry);
    }

    private function doWhileStatement(array $node): void
    {
        $entry = $this->enterBreakable(new Label());
        $start = new Label();
        $this->bind($start);
        $this->statement($node['body']);
        $this->bind($entry->continue);
        $this->jumpIfFalse($node['test'], $entry->break);
        $this->emit(Op::JUMP_LOOP, $start);
        $this->leaveBreakable($entry);
    }

    private function forEachStatement(array $node): void
    {
        $isOf = $node['type'] === 'ForOfStatement';
        $source = $this->newRegister();
        $this->withScope($node['scope'], fn() => $this->expression($node['right'], $source));
        $iterator = $this->newRegister();
        $value = $this->newRegister();
        $isAsync = $node['await'];
        $this->emit($isAsync ? Op::GET_ASYNC_ITERATOR : ($isOf ? Op::GET_ITERATOR : Op::GET_KEYS_ITERATOR), $iterator, $source);

        $outer = $this->handler;
        $onThrow = new Label();
        $savedScope = $isOf ? $this->newRegister() : -1;
        $cleanup = new ControlEntry(ControlEntry::ITERATOR, $this->heapDepth(), $outer);
        $cleanup->iterator = $iterator;
        $cleanup->isAsync = $isAsync;
        $this->control[] = $cleanup;
        if ($isOf) {
            $this->emit(Op::SAVE_SCOPE, $savedScope);
            $this->setHandler($onThrow);
        }
        $loop = $this->enterBreakable(new Label());
        $exhausted = new Label();
        $start = new Label();
        $this->bind($start);
        if ($isAsync) {
            $this->emit(Op::ASYNC_ITERATOR_NEXT, $value, $iterator);
            $this->emit(Op::AWAIT, $value, $value);
            $this->emit(Op::UNPACK_ITERATOR_RESULT, $value, $value, $exhausted);
        } else {
            $this->emit(Op::ITERATOR_NEXT, $value, $iterator, $exhausted);
        }
        $this->withScope($node['scope'], function () use ($node, $value): void {
            $left = $node['left'];
            $isDeclaration = $left['type'] === 'VariableDeclaration';
            $this->bindPattern($isDeclaration ? $left['declarations'][0]['target'] : $left['pattern'], $value, $isDeclaration);
            $this->statement($node['body']);
        });
        $this->bind($loop->continue);
        $this->emit(Op::JUMP_LOOP, $start);
        $this->leaveBreakable($loop);
        array_pop($this->control);
        if (!$isOf) {
            $this->bind($exhausted);
            return;
        }
        $end = new Label();
        $this->setHandler($outer);
        $this->closeIterator($cleanup);
        $this->emit(Op::JUMP, $end);
        $this->bind($onThrow);
        $exception = $this->enterHandler($outer, $savedScope);
        $this->closeIterator($cleanup);
        $this->emit(Op::THROW, $exception);
        $this->bind($exhausted);
        $this->setHandler($outer);
        $this->bind($end);
    }

    private function closeIterator(ControlEntry $entry): void
    {
        if (!$entry->isAsync) {
            $this->emit(Op::ITERATOR_CLOSE, $entry->iterator);
            return;
        }
        $this->withTemporaries(function () use ($entry): void {
            $pending = $this->newRegister();
            $this->emit(Op::ASYNC_ITERATOR_CLOSE, $pending, $entry->iterator);
            $this->emit(Op::AWAIT, $pending, $pending);
        });
    }

    private function enterBreakable(?Label $continue, bool $acceptsUnlabeled = true): ControlEntry
    {
        $entry = new ControlEntry(ControlEntry::BREAKABLE, $this->heapDepth(), $this->handler);
        $entry->labels = $this->pendingLabels;
        $entry->acceptsUnlabeled = $acceptsUnlabeled;
        $entry->break = new Label();
        $entry->continue = $continue;
        $this->pendingLabels = [];
        $this->control[] = $entry;

        return $entry;
    }

    private function leaveBreakable(ControlEntry $entry): void
    {
        array_pop($this->control);
        $this->bind($entry->break);
    }

    private function jumpStatement(array $node): void
    {
        foreach (array_reverse($this->control) as $entry) {
            $target = $node['type'] === 'BreakStatement' ? $entry->break : $entry->continue;
            $matches = $node['label'] === null ? $entry->acceptsUnlabeled : in_array($node['label'], $entry->labels, true);
            if ($target !== null && $matches) {
                $this->unwind($entry, null, fn() => $this->emit(Op::JUMP, $target));
                return;
            }
        }
        throw new LogicException('break or continue outside of a loop');
    }

    private function unwind(?ControlEntry $target, ?int $value, callable $finish): void
    {
        for ($index = count($this->control) - 1; $index >= 0 && $this->control[$index] !== $target; $index--) {
            $entry = $this->control[$index];
            if ($entry->type === ControlEntry::ITERATOR) {
                $this->closeIterator($entry);
            } elseif ($entry->type === ControlEntry::FINALLY) {
                if ($value !== null) {
                    $this->move($entry->completionValue, $value);
                }
                $this->loadConstant(self::FIRST_DEFERRED + count($entry->deferred), $entry->completionKind);
                $entry->deferred[] = fn() => $this->unwind($target, $value === null ? null : $entry->completionValue, $finish);
                $this->emit(Op::JUMP, $entry->finally);
                return;
            }
        }
        if ($target !== null) {
            $this->popHeapScopes($target->scopeDepth);
            if ($target->handler !== $this->handler) {
                $this->emit(Op::SET_HANDLER, $target->handler ?? -1);
            }
        }
        $finish($value);
    }

    private function labeledStatement(array $node): void
    {
        $this->pendingLabels[] = $node['label'];
        $isLoop = in_array($node['body']['type'], ['ForStatement', 'ForOfStatement', 'ForInStatement', 'WhileStatement', 'DoWhileStatement', 'LabeledStatement'], true);
        if ($isLoop) {
            $this->statement($node['body']);
            return;
        }
        $entry = $this->enterBreakable(null, false);
        $this->statement($node['body']);
        $this->leaveBreakable($entry);
    }

    private function switchStatement(array $node): void
    {
        $value = $this->newRegister();
        $this->expression($node['discriminant'], $value);
        $entry = $this->enterBreakable(null);
        $this->withScope($node['scope'], function () use ($node, $value, $entry): void {
            $this->hoistFunctions(array_merge(...array_column($node['cases'], 'body')));
            $labels = array_map(static fn() => new Label(), $node['cases']);
            $default = null;
            foreach ($node['cases'] as $index => $case) {
                if ($case['test'] === null) {
                    $default = $labels[$index];
                    continue;
                }
                $this->withTemporaries(function () use ($case, $value, $labels, $index): void {
                    $matches = $this->newRegister();
                    $this->emit(Op::STRICT_EQUAL, $matches, $value, $this->expression($case['test']));
                    $this->emit(Op::JUMP_IF_TRUE, $matches, $labels[$index]);
                });
            }
            $end = new Label();
            $this->emit(Op::JUMP, $default ?? $end);
            foreach ($node['cases'] as $index => $case) {
                $this->bind($labels[$index]);
                foreach ($case['body'] as $statement) {
                    $this->statement($statement);
                }
            }
            $this->bind($end);
        });
        $this->leaveBreakable($entry);
    }

    private function withStatement(array $node): void
    {
        $object = $this->newRegister();
        $this->emit(Op::TO_OBJECT, $object, $this->expression($node['object']));
        $this->withScope($node['scope'], function () use ($node, $object): void {
            $this->storeVariable($this->scope->variables[StaticScope::WITH_OBJECT], $object);
            $this->statement($node['body']);
        });
    }

    private function tryStatement(array $node): void
    {
        $savedScope = $this->newRegister();
        $this->emit(Op::SAVE_SCOPE, $savedScope);
        if ($node['finalizer'] === null) {
            $this->tryCatch($node, $savedScope);
        } else {
            $this->tryFinally($node, $savedScope);
        }
    }

    private function tryCatch(array $node, int $savedScope): void
    {
        $outer = $this->handler;
        $catch = new Label();
        $end = new Label();
        $this->setHandler($catch);
        $this->statement($node['block']);
        $this->setHandler($outer);
        $this->emit(Op::JUMP, $end);

        $this->bind($catch);
        $exception = $this->enterHandler($outer, $savedScope);
        if ($this->function->isGenerator) {
            $this->emit(Op::RETHROW_RETURN, $exception);
        }
        $clause = $node['handler'];
        $this->withScope($clause['scope'], function () use ($clause, $exception): void {
            if ($clause['parameter'] !== null) {
                $this->bindPattern($clause['parameter'], $exception, true);
            }
            $this->statement($clause['body']);
        });
        $this->bind($end);
    }

    private function enterHandler(?Label $outer, int $savedScope): int
    {
        $exception = $this->newRegister();
        $this->emit(Op::LOAD_EXCEPTION, $exception);
        $this->setHandler($outer);
        $this->emit(Op::RESTORE_SCOPE, $savedScope);

        return $exception;
    }

    private function tryFinally(array $node, int $savedScope): void
    {
        $outer = $this->handler;
        $entry = new ControlEntry(ControlEntry::FINALLY, $this->heapDepth(), $outer);
        $entry->finally = new Label();
        $entry->completionKind = $this->newRegister();
        $entry->completionValue = $this->newRegister();
        $onThrow = new Label();

        $this->setHandler($onThrow);
        $this->control[] = $entry;
        $node['handler'] === null ? $this->statement($node['block']) : $this->tryCatch($node, $savedScope);
        array_pop($this->control);
        $this->loadConstant(self::COMPLETION_NORMAL, $entry->completionKind);
        $this->emit(Op::JUMP, $entry->finally);

        $this->bind($onThrow);
        $this->emit(Op::LOAD_EXCEPTION, $entry->completionValue);
        $this->loadConstant(self::COMPLETION_THROW, $entry->completionKind);

        $this->bind($entry->finally);
        $this->setHandler($outer);
        $this->emit(Op::RESTORE_SCOPE, $savedScope);
        $this->statement($node['finalizer']);
        $this->resumeCompletion($entry, self::COMPLETION_THROW, fn() => $this->emit(Op::THROW, $entry->completionValue));
        foreach ($entry->deferred as $index => $continue) {
            $this->resumeCompletion($entry, self::FIRST_DEFERRED + $index, $continue);
        }
    }

    private function resumeCompletion(ControlEntry $entry, int $kind, callable $continue): void
    {
        $this->withTemporaries(function () use ($entry, $kind, $continue): void {
            $skip = new Label();
            $matches = $this->newRegister();
            $this->emit(Op::STRICT_EQUAL, $matches, $entry->completionKind, $this->loadConstant($kind));
            $this->emit(Op::JUMP_IF_FALSE, $matches, $skip);
            $continue();
            $this->bind($skip);
        });
    }

    private function bindPattern(array $pattern, int $value, bool $isDeclaration): void
    {
        match ($pattern['type']) {
            'Identifier' => $this->assignVariable($pattern['name'], $value, $isDeclaration),
            'MemberExpression' => $this->storeMember($pattern, $value),
            'AssignmentPattern' => $this->bindWithDefault($pattern, $value, $isDeclaration),
            'ArrayPattern' => $this->bindArrayPattern($pattern, $value, $isDeclaration),
            'ObjectPattern' => $this->bindObjectPattern($pattern, $value, $isDeclaration),
            default => throw new LogicException("Unsupported pattern: {$pattern['type']}"),
        };
    }

    private function bindWithDefault(array $pattern, int $value, bool $isDeclaration): void
    {
        $result = $this->newRegister();
        $defined = new Label();
        $this->move($result, $value);
        $this->emit(Op::JUMP_IF_DEFINED, $result, $defined);
        $this->withTemporaries(fn() => $this->move($result, $this->expression($pattern['default'])));
        $this->bind($defined);
        $this->bindPattern($pattern['target'], $result, $isDeclaration);
    }

    private function bindArrayPattern(array $pattern, int $value, bool $isDeclaration): void
    {
        $iterator = $this->newRegister();
        $this->emit(Op::GET_ITERATOR, $iterator, $value);
        foreach ($pattern['elements'] as $element) {
            $this->withTemporaries(function () use ($element, $iterator, $isDeclaration): void {
                $item = $this->newRegister();
                if (($element['type'] ?? null) === 'RestElement') {
                    $this->emit(Op::NEW_ARRAY, $item, []);
                    $this->emit(Op::ARRAY_SPREAD, $item, $iterator);
                    $this->bindPattern($element['target'], $item, $isDeclaration);
                    return;
                }
                $exhausted = new Label();
                $this->emit(Op::ITERATOR_NEXT, $item, $iterator, $exhausted);
                $this->bind($exhausted);
                if ($element !== null) {
                    $this->bindPattern($element, $item, $isDeclaration);
                }
            });
        }
        $this->emit(Op::ITERATOR_CLOSE, $iterator);
    }

    private function bindObjectPattern(array $pattern, int $value, bool $isDeclaration): void
    {
        $this->emit(Op::REQUIRE_OBJECT, $value);
        $usedKeys = [];
        foreach ($pattern['properties'] as $property) {
            $key = $this->propertyKey($property['key']);
            $usedKeys[] = $key;
            $item = $this->newRegister();
            $this->emit(Op::GET_KEYED, $item, $value, $key);
            $this->bindPattern($property['value'], $item, $isDeclaration);
        }
        if ($pattern['rest'] !== null) {
            $rest = $this->newRegister();
            $this->emit(Op::NEW_OBJECT, $rest);
            $this->emit(Op::COPY_PROPERTIES, $rest, $value, $usedKeys);
            $this->bindPattern($pattern['rest'], $rest, $isDeclaration);
        }
    }

    private function effect(array $node): void
    {
        if ($node['type'] === 'UpdateExpression') {
            $this->updateExpression(['prefix' => true] + $node, null);
        } elseif ($node['type'] === 'AssignmentExpression') {
            $this->assignmentExpression($node, null);
        } elseif ($node['type'] === 'SequenceExpression') {
            array_walk($node['expressions'], fn(array $expression) => $this->effect($expression));
        } else {
            $this->expression($node);
        }
    }

    private function expression(array $node, ?int $target = null): int
    {
        $result = match ($node['type']) {
            'Identifier' => $this->loadVariable($node['name'], $node['position'], $target),
            'ThisExpression' => $this->loadImplicit(StaticScope::THIS),
            'NewTargetExpression' => $this->loadImplicit(StaticScope::NEW_TARGET),
            default => null,
        };
        if ($result !== null) {
            if ($target !== null) {
                $this->move($target, $result);
            }
            return $target ?? $result;
        }
        $target ??= $this->newRegister();
        $this->withTemporaries(fn() => $this->expressionInto($node, $target));

        return $target;
    }

    private function expressionInto(array $node, int $target): void
    {
        match ($node['type']) {
            'Literal' => $this->loadConstant($node['value'], $target),
            'NullLiteral' => $this->loadConstant(JsNull::Null, $target),
            'BigIntLiteral' => $this->emit(Op::NEW_BIGINT, $target, $node['digits']),
            'RegExpLiteral' => $this->emit(Op::NEW_REGEXP, $target, $node['pattern'], $node['flags']),
            'TemplateLiteral' => $this->templateLiteral($node, $target),
            'TaggedTemplate' => $this->taggedTemplate($node, $target),
            'ArrayExpression' => $this->instantiateTemplate($node, $target) || $this->arrayExpression($node['elements'], $target),
            'ObjectExpression' => $this->instantiateTemplate($node, $target) || $this->objectExpression($node, $target),
            'FunctionExpression' => $this->newFunction($node['function'], null, $target),
            'ClassExpression' => $this->classExpression($node, $target),
            'BinaryExpression' => $this->binaryExpression($node, $target),
            'LogicalExpression' => $this->logicalExpression($node, $target),
            'UnaryExpression' => $this->unaryExpression($node, $target),
            'UpdateExpression' => $this->updateExpression($node, $target),
            'AssignmentExpression' => $this->assignmentExpression($node, $target),
            'ConditionalExpression' => $this->conditionalExpression($node, $target),
            'SequenceExpression' => $this->sequenceExpression($node, $target),
            'MemberExpression' => $this->memberExpression($node, $target),
            'ChainExpression' => $this->chainExpression($node, $target),
            'CallExpression' => $this->callExpression($node, $target),
            'NewExpression' => $this->newExpression($node, $target),
            'SuperCall' => $this->superCall($node, $target),
            'YieldExpression' => $this->yieldExpression($node, $target),
            'AwaitExpression' => $this->emit(Op::AWAIT, $target, $this->expression($node['argument'])),
            default => throw new LogicException("Unsupported expression: {$node['type']}"),
        };
    }

    private function operand(array $node, ?array ...$later): int
    {
        $register = $this->expression($node);
        if ($node['type'] !== 'Identifier' || !self::containsAssignment($later)) {
            return $register;
        }
        $copy = $this->newRegister();
        $this->move($copy, $register);

        return $copy;
    }

    private static function containsAssignment(array $tree): bool
    {
        $type = $tree['type'] ?? null;
        if ($type === 'AssignmentExpression' || $type === 'UpdateExpression') {
            return true;
        }
        foreach ($tree as $child) {
            if (is_array($child) && self::containsAssignment($child)) {
                return true;
            }
        }

        return false;
    }

    private function binaryExpression(array $node, int $target): void
    {
        $left = $this->operand($node['left'], $node['right']);
        $right = $this->expression($node['right']);
        $this->emit(self::BINARY[$node['operator']], $target, $left, $right);
    }

    private function logicalExpression(array $node, int $target): void
    {
        $result = $this->newRegister();
        $end = new Label();
        $this->expression($node['left'], $result);
        $this->shortCircuit($node['operator'], $result, $end);
        $this->expression($node['right'], $result);
        $this->bind($end);
        $this->move($target, $result);
    }

    private function shortCircuit(string $operator, int $value, Label $end): void
    {
        if ($operator !== '??') {
            $this->emit(self::LOGICAL_JUMPS[$operator], $value, $end);
            return;
        }
        $isNullish = new Label();
        $this->emit(Op::JUMP_IF_NULLISH, $value, $isNullish);
        $this->emit(Op::JUMP, $end);
        $this->bind($isNullish);
    }

    private function unaryExpression(array $node, int $target): void
    {
        $argument = $node['argument'];
        if ($node['operator'] === 'delete') {
            $this->deleteExpression($argument, $target);
        } elseif ($node['operator'] === 'void') {
            $this->effect($argument);
            $this->loadConstant(null, $target);
        } elseif ($node['operator'] === 'typeof' && $argument['type'] === 'Identifier' && $this->resolve($argument['name']) === null) {
            $this->throughWith(
                $argument['name'],
                function (int $object) use ($target, $argument): void {
                    $this->emit(Op::GET_NAMED, $target, $object, $argument['name']);
                    $this->emit(Op::TYPEOF, $target, $target);
                },
                fn() => $this->emit(Op::TYPEOF_GLOBAL, $target, $argument['name']),
            );
        } elseif (($constant = ConstantFolder::evaluate($node)) !== Hole::Absent) {
            $this->loadConstant($constant, $target);
        } else {
            $this->emit(self::UNARY[$node['operator']], $target, $this->expression($argument));
        }
    }

    private function deleteExpression(array $argument, int $target): void
    {
        if ($argument['type'] !== 'MemberExpression') {
            $this->loadConstant(true, $target);
            return;
        }
        $object = $this->operand($argument['object'], $argument['key']);
        $this->emit(Op::DELETE_KEYED, $target, $object, $this->propertyKey($argument['key']));
    }

    private function updateExpression(array $node, ?int $target): void
    {
        $op = $node['operator'] === '++' ? Op::INCREMENT : Op::DECREMENT;
        $isPostfix = !$node['prefix'];
        $variable = $node['target']['type'] === 'Identifier' ? $this->resolveLocal($node['target']['name']) : null;
        if ($variable !== null && !$variable->captured && $variable->kind !== 'const') {
            $this->updateLocal($op, $variable->register, $target, $isPostfix);
            return;
        }
        $reference = $this->reference($node['target']);
        $old = $this->loadReference($reference);
        if ($isPostfix) {
            $this->emit(Op::TO_NUMBER, $target, $old);
            $old = $target;
        }
        $new = $this->newRegister();
        $this->emit($op, $new, $old);
        $this->storeReference($reference, $new);
        if (!$isPostfix) {
            $this->move($target, $new);
        }
    }

    private function updateLocal(int $op, int $register, ?int $target, bool $isPostfix): void
    {
        if ($isPostfix) {
            $this->emit(Op::TO_NUMBER, $target, $register);
        }
        $this->emit($op, $register, $register);
        if (!$isPostfix) {
            $this->move($target, $register);
        }
    }

    private function assignmentExpression(array $node, ?int $target): void
    {
        $operator = $node['operator'];
        if ($operator === '=') {
            $this->simpleAssignment($node, $target);
            return;
        }
        $reference = $this->reference($node['target'], $node['value']);
        $binary = substr($operator, 0, -1);
        if (!isset(self::BINARY[$binary])) {
            $this->logicalAssignment($binary, $reference, $node['value'], $target);
            return;
        }
        $variable = $reference['type'] === 'variable' ? $this->resolveLocal($reference['name']) : null;
        $old = $this->loadReference($reference);
        if ($variable !== null && !$variable->captured && !in_array($variable->kind, ['const', 'self'], true)) {
            if (self::containsAssignment($node['value'])) {
                $this->move($copy = $this->newRegister(), $old);
                $old = $copy;
            }
            $this->emit(self::BINARY[$binary], $variable->register, $old, $this->expression($node['value']));
            $this->move($target, $variable->register);
            return;
        }
        $result = $this->newRegister();
        $this->emit(self::BINARY[$binary], $result, $old, $this->expression($node['value']));
        $this->storeReference($reference, $result);
        $this->move($target, $result);
    }

    private function simpleAssignment(array $node, ?int $target): void
    {
        $pattern = $node['target'];
        if ($pattern['type'] === 'MemberExpression') {
            $reference = $this->reference($pattern, $node['value']);
            $value = $this->expression($node['value']);
            $this->storeReference($reference, $value);
        } else {
            $value = $this->expressionForTarget($node['value'], $pattern, false);
            $this->bindPattern($pattern, $value, false);
        }
        $this->move($target, $value);
    }

    private function logicalAssignment(string $operator, array $reference, array $value, ?int $target): void
    {
        $result = $this->newRegister();
        $end = new Label();
        $this->move($result, $this->loadReference($reference));
        $this->shortCircuit($operator, $result, $end);
        $this->expression($value, $result);
        $this->storeReference($reference, $result);
        $this->bind($end);
        $this->move($target, $result);
    }

    private function reference(array $node, ?array ...$later): array
    {
        if ($node['type'] === 'Identifier') {
            return ['type' => 'variable', 'name' => $node['name'], 'position' => $node['position']];
        }
        if ($node['type'] !== 'MemberExpression') {
            throw new LogicException('Invalid assignment target');
        }
        if ($node['object']['type'] === 'SuperExpression') {
            return ['type' => 'super', 'key' => $this->propertyKey($node['key'])];
        }
        $object = $this->operand($node['object'], $node['key'], ...$later);
        if (self::isNamedKey($node['key'])) {
            return ['type' => 'named', 'object' => $object, 'key' => $node['key']['value']];
        }

        return ['type' => 'keyed', 'object' => $object, 'key' => $this->operand($node['key'], ...$later)];
    }

    private function loadReference(array $reference): int
    {
        if ($reference['type'] === 'variable') {
            return $this->loadVariable($reference['name'], $reference['position'], null);
        }
        $value = $this->newRegister();
        match ($reference['type']) {
            'named' => $this->emit(Op::GET_NAMED, $value, $reference['object'], $reference['key']),
            'keyed' => $this->emit(Op::GET_KEYED, $value, $reference['object'], $reference['key']),
            'super' => $this->getSuper($value, $reference['key']),
        };

        return $value;
    }

    private function storeReference(array $reference, int $value): void
    {
        match ($reference['type']) {
            'variable' => $this->assignVariable($reference['name'], $value, false),
            'named' => $this->emit(Op::SET_NAMED, $reference['object'], $reference['key'], $value, $this->function->isStrict),
            'keyed' => $this->emit(Op::SET_KEYED, $reference['object'], $reference['key'], $value, $this->function->isStrict),
            'super' => $this->emit(Op::SET_KEYED, $this->loadImplicit(StaticScope::THIS), $reference['key'], $value, $this->function->isStrict),
        };
    }

    private function storeMember(array $node, int $value): void
    {
        $this->storeReference($this->reference($node), $value);
    }

    private function conditionalExpression(array $node, int $target): void
    {
        $result = $this->newRegister();
        $else = new Label();
        $end = new Label();
        $this->jumpIfFalse($node['test'], $else);
        $this->expression($node['consequent'], $result);
        $this->emit(Op::JUMP, $end);
        $this->bind($else);
        $this->expression($node['alternate'], $result);
        $this->bind($end);
        $this->move($target, $result);
    }

    private function sequenceExpression(array $node, int $target): void
    {
        $last = array_pop($node['expressions']);
        foreach ($node['expressions'] as $expression) {
            $this->withTemporaries(fn() => $this->effect($expression));
        }
        $this->expression($last, $target);
    }

    private static function isNamedKey(array $key): bool
    {
        return $key['type'] === 'Literal' && is_string($key['value']);
    }

    private function propertyKey(array $key): int
    {
        return $this->expression($key['type'] === 'ComputedKey' ? $key['expression'] : $key);
    }

    private function memberExpression(array $node, int $target): void
    {
        $this->loadMember($node, $target);
    }

    private function loadMember(array $node, int $target): int
    {
        if ($node['object']['type'] === 'SuperExpression') {
            $this->getSuper($target, $this->propertyKey($node['key']));
            return $this->loadImplicit(StaticScope::THIS);
        }
        $object = $this->operand($node['object'], $node['key']);
        if ($node['optional']) {
            $this->emit(Op::JUMP_IF_NULLISH, $object, end($this->chainExits));
        }
        if (self::isNamedKey($node['key'])) {
            $this->emit(Op::GET_NAMED, $target, $object, $node['key']['value']);
        } else {
            $this->emit(Op::GET_KEYED, $target, $object, $this->propertyKey($node['key']));
        }

        return $object;
    }

    private function getSuper(int $target, int $key): void
    {
        $this->emit(Op::GET_SUPER, $target, $this->loadImplicit(StaticScope::HOME_OBJECT), $key, $this->loadImplicit(StaticScope::THIS));
    }

    private function chainExpression(array $node, int $target): void
    {
        $result = $this->newRegister();
        $exit = new Label();
        $end = new Label();
        $this->chainExits[] = $exit;
        $this->expression($node['expression'], $result);
        array_pop($this->chainExits);
        $this->emit(Op::JUMP, $end);
        $this->bind($exit);
        $this->loadConstant(null, $result);
        $this->bind($end);
        $this->move($target, $result);
    }

    private function callExpression(array $node, int $target): void
    {
        [$callee, $receiver] = $this->loadCallee($node['callee'], $node['arguments']);
        if ($node['optional']) {
            $this->emit(Op::JUMP_IF_NULLISH, $callee, end($this->chainExits));
        }
        $this->emitCall($target, $callee, $receiver, $node['arguments'], self::describe($node['callee']));
    }

    /** @return array{int,int} */
    private function loadCallee(array $callee, array $arguments): array
    {
        if ($callee['type'] === 'ChainExpression' && $callee['expression']['type'] === 'MemberExpression') {
            $callee = $callee['expression'];
        }
        if ($callee['type'] === 'Identifier' && $this->withVariables($callee['name']) !== []) {
            return $this->loadCalleeThroughWith($callee);
        }
        if ($callee['type'] !== 'MemberExpression') {
            return [$this->operand($callee, ...$arguments), $this->loadConstant(null)];
        }
        $function = $this->newRegister();
        $receiver = $this->loadMember($callee, $function);
        if (self::containsAssignment($arguments)) {
            $copy = $this->newRegister();
            $this->move($copy, $receiver);
            $receiver = $copy;
        }

        return [$function, $receiver];
    }

    /** @return array{int,int} */
    private function loadCalleeThroughWith(array $callee): array
    {
        $function = $this->newRegister();
        $receiver = $this->loadConstant(null);
        $this->throughWith(
            $callee['name'],
            function (int $object) use ($function, $receiver, $callee): void {
                $this->emit(Op::GET_NAMED, $function, $object, $callee['name']);
                $this->move($receiver, $object);
            },
            fn() => $this->move($function, $this->loadResolved($callee['name'], $callee['position'], $function)),
        );

        return [$function, $receiver];
    }

    private function emitCall(int $target, int $callee, int $receiver, array $arguments, string $name): void
    {
        if (self::hasSpread($arguments)) {
            $array = $this->argumentsArray($arguments);
            $pc = $this->emit(Op::CALL_SPREAD, $target, $callee, $receiver, $array);
        } else {
            $registers = $this->argumentRegisters($arguments);
            $pc = $this->emit(Op::CALL, $target, $callee, $receiver, $registers);
        }
        $this->code->calleeNames[$pc] = $name;
    }

    private static function hasSpread(array $arguments): bool
    {
        return in_array('SpreadElement', array_column(array_filter($arguments), 'type'), true);
    }

    /** @return list<int> */
    private function argumentRegisters(array $arguments): array
    {
        $registers = [];
        $lastAssignment = self::lastAssignment($arguments);
        foreach ($arguments as $index => $argument) {
            $register = $this->expression($argument);
            if ($index < $lastAssignment && $argument['type'] === 'Identifier') {
                $copy = $this->newRegister();
                $this->move($copy, $register);
                $register = $copy;
            }
            $registers[] = $register;
        }

        return $registers;
    }

    private static function lastAssignment(array $arguments): int
    {
        if (!in_array('Identifier', array_column($arguments, 'type'), true)) {
            return -1;
        }
        for ($index = count($arguments) - 1; $index >= 0 && !self::containsAssignment($arguments[$index]); $index--);

        return $index;
    }

    private function argumentsArray(array $arguments): int
    {
        $array = $this->newRegister();
        $this->arrayExpression($arguments, $array);

        return $array;
    }

    private static function describe(array $callee): string
    {
        return match ($callee['type']) {
            'Identifier' => $callee['name'],
            'ThisExpression' => 'this',
            'SuperExpression' => 'super',
            'CallExpression' => self::describe($callee['callee']) . '(...)',
            'MemberExpression' => self::describe($callee['object']) . (self::isNamedKey($callee['key']) ? '.' . ltrim($callee['key']['value'], "\0") : '[...]'),
            default => 'expression',
        };
    }

    private function newExpression(array $node, int $target): void
    {
        $callee = $this->operand($node['callee'], ...$node['arguments']);
        if (self::hasSpread($node['arguments'])) {
            $pc = $this->emit(Op::CONSTRUCT_SPREAD, $target, $callee, $this->argumentsArray($node['arguments']));
        } else {
            $registers = $this->argumentRegisters($node['arguments']);
            $pc = $this->emit(Op::CONSTRUCT, $target, $callee, $registers);
        }
        $this->code->calleeNames[$pc] = self::describe($node['callee']);
    }

    private function superCall(array $node, int $target): void
    {
        $hasSpread = self::hasSpread($node['arguments']);
        $arguments = $hasSpread ? $this->argumentsArray($node['arguments']) : $this->argumentRegisters($node['arguments']);
        $this->emit($hasSpread ? Op::SUPER_CALL_SPREAD : Op::SUPER_CALL, $target, $arguments, $this->loadImplicit(StaticScope::HOME_OBJECT), $this->loadImplicit(StaticScope::NEW_TARGET));
        $this->storeVariable($this->resolve(StaticScope::THIS), $target);
    }

    private function yieldExpression(array $node, int $target): void
    {
        $argument = $node['argument'] === null ? $this->loadConstant(null) : $this->expression($node['argument']);
        if (!$this->function->isAsync) {
            $this->emit($node['delegate'] ? Op::YIELD_DELEGATE : Op::YIELD, $target, $argument);
            return;
        }
        if ($node['delegate']) {
            $this->emit(Op::ASYNC_YIELD_DELEGATE, $target, $argument);
            return;
        }
        $awaited = $this->newRegister();
        $this->emit(Op::AWAIT, $awaited, $argument);
        $this->emit(Op::ASYNC_YIELD, $target, $awaited);
    }

    private function templateLiteral(array $node, int $target): void
    {
        $registers = [];
        foreach ($node['cooked'] as $index => $text) {
            if ($text !== '' || $index === 0) {
                $registers[] = $this->loadConstant($text);
            }
            if (isset($node['expressions'][$index])) {
                $registers[] = $this->operand($node['expressions'][$index], ...array_slice($node['expressions'], $index + 1));
            }
        }
        $this->emit(Op::CONCAT, $target, $registers);
    }

    private function taggedTemplate(array $node, int $target): void
    {
        $template = $node['template'];
        [$callee, $receiver] = $this->loadCallee($node['tag'], $template['expressions']);
        $strings = $this->newRegister();
        $this->emit(Op::TEMPLATE_OBJECT, $strings, count($this->code->templates));
        $this->code->templates[] = [$template['cooked'], $template['raw']];
        $pc = $this->emit(Op::CALL, $target, $callee, $receiver, [$strings, ...$this->argumentRegisters($template['expressions'])]);
        $this->code->calleeNames[$pc] = self::describe($node['tag']);
    }

    private function instantiateTemplate(array $node, int $target): bool
    {
        $template = ConstantFolder::evaluate($node);
        if (!$template instanceof LiteralTemplate || ($node['elements'] ?? $node['properties']) === []) {
            return false;
        }
        $this->emit(Op::INSTANTIATE_TEMPLATE, $target, count($this->code->literals));
        $this->code->literals[] = $template;

        return true;
    }

    private function arrayExpression(array $elements, int $target): void
    {
        if (!self::hasSpread($elements) && !in_array(null, $elements, true)) {
            $this->emit(Op::NEW_ARRAY, $target, $this->argumentRegisters($elements));
            return;
        }
        $array = $this->newRegister();
        $this->emit(Op::NEW_ARRAY, $array, []);
        foreach ($elements as $element) {
            $this->withTemporaries(function () use ($element, $array): void {
                if ($element === null) {
                    $this->emit(Op::APPEND_HOLE, $array);
                } elseif ($element['type'] === 'SpreadElement') {
                    $this->emit(Op::ARRAY_SPREAD, $array, $this->expression($element['argument']));
                } else {
                    $this->emit(Op::ARRAY_PUSH, $array, $this->expression($element));
                }
            });
        }
        $this->move($target, $array);
    }

    private function objectExpression(array $node, int $target): void
    {
        $object = $this->newRegister();
        $plain = self::leadingPlainProperties($node['properties']);
        if ($plain === []) {
            $this->emit(Op::NEW_OBJECT, $object);
        } else {
            $keys = array_map(static fn(array $property) => $property['key']['value'], $plain);
            $this->withTemporaries(fn() => $this->emit(Op::NEW_LITERAL, $object, $keys, $this->argumentRegisters(array_column($plain, 'value'))));
        }
        foreach (array_slice($node['properties'], count($plain)) as $property) {
            $this->withTemporaries(fn() => $this->objectProperty($object, $property));
        }
        $this->move($target, $object);
    }

    /**
     * @param list<array> $properties
     * @return list<array>
     */
    private static function leadingPlainProperties(array $properties): array
    {
        $plain = [];
        foreach ($properties as $property) {
            if (!ConstantFolder::isPlain($property) || count($plain) === self::MAX_LITERAL_REGISTERS) {
                break;
            }
            $plain[] = $property;
        }

        return $plain;
    }

    private function objectProperty(int $object, array $property): void
    {
        $value = $property['value'];
        if ($property['kind'] === 'spread') {
            $this->emit(Op::COPY_PROPERTIES, $object, $this->expression($value), []);
            return;
        }
        if ($property['kind'] === 'init' && ($property['key']['value'] ?? null) === '__proto__') {
            $this->emit(Op::SET_NAMED, $object, '__proto__', $this->expression($value));
            return;
        }
        $key = $this->operand($property['key']['type'] === 'ComputedKey' ? $property['key']['expression'] : $property['key'], $value);
        $register = $property['kind'] === 'init' ? $this->expression($value) : $this->newFunction($value['function'], $object);
        match ($property['kind']) {
            'get' => $this->emit(Op::DEFINE_GETTER, $object, $key, $register, true),
            'set' => $this->emit(Op::DEFINE_SETTER, $object, $key, $register, true),
            default => $this->emit(Op::DEFINE_FIELD, $object, $key, $register),
        };
    }

    private function newFunction(FunctionLiteral $function, ?int $homeObject, ?int $target = null): int
    {
        $target ??= $this->newRegister();
        $this->emit(Op::NEW_FUNCTION, $target, $this->addChild($function), $homeObject);

        return $target;
    }

    private function addChild(FunctionLiteral $function): int
    {
        $this->code->children[] = new CodeObject($function);

        return count($this->code->children) - 1;
    }

    private function classExpression(array $node, ?int $target = null): int
    {
        $target ??= $this->newRegister();
        $this->withScope($node['scope'], function () use ($node, $target): void {
            $class = $this->newRegister();
            $superclass = $node['superclass'] === null ? null : $this->expression($node['superclass']);
            $fields = array_map($this->addChild(...), $node['fields']);
            $this->emit(Op::NEW_CLASS, $class, $this->addChild($node['constructor']['function']), $superclass, $fields);
            $prototype = $this->newRegister();
            $this->emit(Op::GET_NAMED, $prototype, $class, 'prototype');
            foreach ($node['methods'] as $method) {
                $this->withTemporaries(fn() => $this->classMethod($method['static'] ? $class : $prototype, $method));
            }
            if ($node['name'] !== null) {
                $this->storeVariable($this->scope->variables[$node['name']], $class);
            }
            foreach ($node['statics'] as $initializer) {
                $this->withTemporaries(function () use ($class, $initializer): void {
                    $function = $this->newFunction($initializer, $class);
                    $pc = $this->emit(Op::CALL, $this->newRegister(), $function, $class, []);
                    $this->code->calleeNames[$pc] = 'static';
                });
            }
            $this->move($target, $class);
        });

        return $target;
    }

    private function classMethod(int $home, array $method): void
    {
        $key = $this->propertyKey($method['key']);
        $function = $this->newFunction($method['value']['function'], $home);
        match ($method['kind']) {
            'get' => $this->emit(Op::DEFINE_GETTER, $home, $key, $function, false),
            'set' => $this->emit(Op::DEFINE_SETTER, $home, $key, $function, false),
            default => $this->emit(Op::DEFINE_METHOD, $home, $key, $function),
        };
    }

    private function fieldDefinition(array $node): void
    {
        $self = $this->newRegister();
        $this->emit(Op::LOAD_THIS, $self);
        $key = $this->propertyKey($node['key']);
        $value = $node['value'] === null ? $this->loadConstant(null) : $this->expression($node['value']);
        $this->emit(Op::DEFINE_FIELD, $self, $key, $value);
    }
}
