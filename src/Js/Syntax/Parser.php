<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class Parser
{
    use ParsesModules;

    private const TOKENS_BETWEEN_RELEASES = 100_000;

    private const BINARY_PRECEDENCE = [
        '??' => 1, '||' => 2, '&&' => 3, '|' => 4, '^' => 5, '&' => 6,
        '==' => 7, '!=' => 7, '===' => 7, '!==' => 7,
        '<' => 8, '>' => 8, '<=' => 8, '>=' => 8, 'instanceof' => 8, 'in' => 8,
        '<<' => 9, '>>' => 9, '>>>' => 9, '+' => 10, '-' => 10, '*' => 11, '/' => 11, '%' => 11, '**' => 12,
    ];
    private const ASSIGNMENT_OPERATORS = [
        '=' => 1, '+=' => 1, '-=' => 1, '*=' => 1, '/=' => 1, '%=' => 1, '**=' => 1, '<<=' => 1, '>>=' => 1, '>>>=' => 1,
        '&=' => 1, '|=' => 1, '^=' => 1, '&&=' => 1, '||=' => 1, '??=' => 1,
    ];
    private const UNARY_PUNCTUATORS = ['!' => 1, '-' => 1, '+' => 1, '~' => 1];
    private const UNARY_KEYWORDS = ['typeof' => 1, 'void' => 1, 'delete' => 1];

    /** @var list<Token> */
    private array $tokens;
    private int $firstKeptToken = 0;
    /** @var array<int,int> */
    private array $matching;
    private int $index = 0;
    private Token $token;
    private StaticScope $scope;
    private FunctionLiteral $function;
    private bool $inAllowed = true;
    private ?FunctionLiteral $deferredFunction = null;

    private function __construct(private readonly ScriptSource $source, int $start = 0, ?int $end = null)
    {
        [$this->tokens, $this->matching] = Lexer::tokenize($source, $start, $end);
        $this->token = $this->tokens[0];
    }

    public static function parseScript(string|ScriptSource $text, ?bool $isLazy = null): FunctionLiteral
    {
        $source = $text instanceof ScriptSource ? $text : new ScriptSource($text, $isLazy);
        $parser = new self($source);
        $script = new FunctionLiteral('', FunctionLiteral::SCRIPT);
        $script->scope = new StaticScope(null, $script, true);
        $parser->function = $script;
        $parser->scope = $script->scope;
        $script->isStrict = $parser->hasStrictDirective();
        while ($parser->token->type !== Token::END) {
            $script->body[] = $parser->parseStatement();
        }
        if (isset($script->scope->references[ModuleSyntax::IMPORT])) {
            self::declareHostParameters($script, [ModuleSyntax::IMPORT]);
        }
        $script->scope->resolveReferences(true);
        $script->locate($source, 0, strlen($source->text));

        return $script;
    }

    public static function parseDeferred(FunctionLiteral $function, ScriptSource $source): void
    {
        $start = $function->parametersStart;
        $parser = new self($source, $start, $source->functions()[$start]->end);
        $parser->function = $function->outerScope->function;
        $parser->scope = $function->outerScope;
        $parser->deferredFunction = $function;
        match (true) {
            $function->isSegment => $parser->parseSegmentRest($function, $start),
            $function->isArrow() => $parser->parseArrowRest($function, $start),
            default => $parser->parseFunctionRest($function, $start),
        };
        $source->take($start);
    }

    private function next(): Token
    {
        $token = $this->token;
        $this->index++;
        $this->token = $this->tokens[$this->index] ?? $token;

        return $token;
    }

    private function peek(int $distance = 1): Token
    {
        return $this->tokens[$this->index + $distance] ?? $this->token;
    }

    private function eat(string $punctuator): bool
    {
        if (!$this->token->is($punctuator)) {
            return false;
        }
        $this->next();

        return true;
    }

    private function eatKeyword(string $keyword): bool
    {
        if (!$this->token->isKeyword($keyword)) {
            return false;
        }
        $this->next();

        return true;
    }

    private function expect(string $punctuator): Token
    {
        return $this->token->is($punctuator) ? $this->next() : $this->fail("Expected '$punctuator'");
    }

    private function expectKeyword(string $keyword): void
    {
        $this->eatKeyword($keyword) || $this->fail("Expected '$keyword'");
    }

    private function expectName(): Token
    {
        return $this->token->type === Token::NAME ? $this->next() : $this->fail('Expected an identifier');
    }

    private function consumeSemicolon(): void
    {
        if ($this->eat(';') || $this->token->is('}') || $this->token->type === Token::END || $this->token->newlineBefore) {
            return;
        }
        $this->fail('Unexpected token');
    }

    private function fail(string $message): never
    {
        $found = is_string($this->token->value) ? " near '{$this->token->value}'" : '';
        throw SyntaxError::at($message . $found, $this->source->text, $this->token->start);
    }

    private function withBlockScope(callable $parse, bool $isWith = false): array
    {
        $outer = $this->scope;
        $scope = $this->scope = new StaticScope($outer, $this->function, false, $isWith);
        try {
            $result = $parse();
            $scope->resolveReferences(false);
            return [$result, $scope];
        } finally {
            $this->scope = $outer;
        }
    }

    private function declare(string $name, string $kind, int $position): void
    {
        $scope = $kind === 'var' ? $this->scope->functionScope() : $this->scope;
        if ($scope === $this->deferredFunction?->outerScope?->functionScope() && !isset($scope->variables[$name])) {
            $this->fail('Undeclared variable of a segment');
        }
        $scope->declare($name, $kind, $position);
    }

    private function reference(string $name): void
    {
        $this->scope->references[$name] ??= false;
    }

    private function parseStatement(): array
    {
        $token = $this->token;
        if ($token->type === Token::PUNCTUATOR) {
            if ($token->value === '{') {
                return $this->parseBlock();
            }
            if ($token->value === ';') {
                $this->next();
                return ['type' => 'EmptyStatement'];
            }
        }
        if ($token->type === Token::KEYWORD && ($statement = $this->parseKeywordStatement($token->value))) {
            return $statement;
        }
        if ($token->type === Token::FUNCTION && $token->value->isSegment()) {
            return $this->deferSegment();
        }
        if ($token->type === Token::NAME) {
            if ($token->value === 'let' && $this->startsLetDeclaration()) {
                return $this->parseVariableStatement();
            }
            if ($token->value === 'async' && $this->peek()->isKeyword('function') && !$this->peek()->newlineBefore) {
                return $this->parseFunctionDeclaration();
            }
            if ($this->peek()->is(':')) {
                $label = $this->next()->value;
                $this->next();
                return ['type' => 'LabeledStatement', 'label' => $label, 'body' => $this->parseStatement()];
            }
        }
        $expression = $this->parseExpression();
        $this->consumeSemicolon();

        return ['type' => 'ExpressionStatement', 'expression' => $expression];
    }

    private function parseKeywordStatement(string $keyword): ?array
    {
        return match ($keyword) {
            'var', 'const' => $this->parseVariableStatement(),
            'function' => $this->parseFunctionDeclaration(),
            'class' => $this->parseClassDeclaration(),
            'if' => $this->parseIf(),
            'for' => $this->parseFor(),
            'while' => $this->parseWhile(),
            'do' => $this->parseDoWhile(),
            'return' => $this->parseReturn(),
            'break', 'continue' => $this->parseJump($keyword),
            'throw' => $this->parseThrow(),
            'try' => $this->parseTry(),
            'switch' => $this->parseSwitch(),
            'debugger' => $this->parseDebugger(),
            'import' => $this->startsImportExpression() ? null : $this->fail('Cannot use import statement outside a module'),
            'export' => $this->fail('Unexpected token'),
            'with' => $this->parseWith(),
            default => null,
        };
    }

    private function startsLetDeclaration(): bool
    {
        $next = $this->peek();

        return $next->type === Token::NAME || $next->is('[') || $next->is('{');
    }

    private function parseBlock(): array
    {
        [$body, $scope] = $this->withBlockScope(fn() => $this->parseStatementList());

        return ['type' => 'BlockStatement', 'body' => $body, 'scope' => $scope];
    }

    /** @return list<array> */
    private function parseStatementList(): array
    {
        $this->expect('{');
        $statements = [];
        while (!$this->token->is('}')) {
            if ($this->token->type === Token::END) {
                $this->fail("Missing '}'");
            }
            $statements[] = $this->parseStatement();
            if ($this->index - $this->firstKeptToken > self::TOKENS_BETWEEN_RELEASES) {
                $this->releaseConsumedTokens();
            }
        }
        $this->next();

        return $statements;
    }

    private function releaseConsumedTokens(): void
    {
        for ($end = $this->index - 1; $this->firstKeptToken < $end; $this->firstKeptToken++) {
            $this->tokens[$this->firstKeptToken] = null;
        }
        gc_mem_caches();
    }

    private function parseVariableStatement(): array
    {
        $declaration = $this->parseVariableDeclaration();
        $this->consumeSemicolon();

        return $declaration;
    }

    private function parseVariableDeclaration(): array
    {
        $kind = $this->next()->value;
        $declarations = [];
        do {
            $target = $this->parseBindingTarget($kind);
            $initializer = $this->eat('=') ? $this->nameAnonymous($this->parseAssignment(), $target) : null;
            $declarations[] = ['target' => $target, 'init' => $initializer];
        } while ($this->eat(','));

        return ['type' => 'VariableDeclaration', 'kind' => $kind, 'declarations' => $declarations];
    }

    private function parseFunctionDeclaration(bool $isDefaultExport = false): array
    {
        $start = $this->token->start;
        $isAsync = $this->token->isName('async') && $this->next();
        $this->expectKeyword('function');
        $isGenerator = $this->eat('*');
        $isNamed = !$isDefaultExport || $this->token->type === Token::NAME;
        $name = $isNamed ? $this->expectName()->value : ModuleSyntax::DEFAULT_BINDING;
        $scope = $this->function->isStrict ? $this->scope : $this->scope->functionScope();
        $scope->declare($name, 'function', $start);
        $function = new FunctionLiteral($isNamed ? $name : 'default', FunctionLiteral::NORMAL, $isAsync, $isGenerator);

        return ['type' => 'FunctionDeclaration', 'name' => $name, 'function' => $this->parseFunctionRest($function, $start)];
    }

    private function parseIf(): array
    {
        $this->next();
        $test = $this->parseParenthesized();
        $consequent = $this->parseStatement();
        $alternate = $this->eatKeyword('else') ? $this->parseStatement() : null;

        return ['type' => 'IfStatement', 'test' => $test, 'consequent' => $consequent, 'alternate' => $alternate];
    }

    private function parseParenthesized(): array
    {
        $this->expect('(');
        $expression = $this->parseExpression();
        $this->expect(')');

        return $expression;
    }

    private function parseFor(): array
    {
        $this->next();
        $isAwait = $this->token->isName('await') && $this->next();
        $this->expect('(');
        [$node, $scope] = $this->withBlockScope(fn() => $this->parseForRest($isAwait));

        return $node + ['scope' => $scope];
    }

    private function parseForRest(bool $isAwait): array
    {
        $init = $this->parseForInit();
        $isOf = $this->token->isName('of');
        if ($init !== null && ($isOf || $this->token->isKeyword('in'))) {
            $this->next();
            $left = $init['type'] === 'VariableDeclaration' ? $init : ['type' => 'PatternTarget', 'pattern' => $this->toPattern($init)];
            $right = $isOf ? $this->parseAssignment() : $this->parseExpression();
            $this->expect(')');

            return ['type' => $isOf ? 'ForOfStatement' : 'ForInStatement', 'left' => $left, 'right' => $right, 'await' => $isAwait, 'body' => $this->parseStatement()];
        }
        $this->expect(';');
        $test = $this->token->is(';') ? null : $this->parseExpression();
        $this->expect(';');
        $update = $this->token->is(')') ? null : $this->parseExpression();
        $this->expect(')');

        return ['type' => 'ForStatement', 'init' => $init, 'test' => $test, 'update' => $update, 'body' => $this->parseStatement()];
    }

    private function parseForInit(): ?array
    {
        if ($this->token->is(';')) {
            return null;
        }
        $this->inAllowed = false;
        $isDeclaration = $this->token->isKeyword('var') || $this->token->isKeyword('const') || ($this->token->isName('let') && $this->startsLetDeclaration());
        $init = $isDeclaration ? $this->parseVariableDeclaration() : $this->parseExpression();
        $this->inAllowed = true;

        return $init;
    }

    private function parseWhile(): array
    {
        $this->next();

        return ['type' => 'WhileStatement', 'test' => $this->parseParenthesized(), 'body' => $this->parseStatement()];
    }

    private function parseWith(): array
    {
        $this->next();
        if ($this->function->isStrict) {
            $this->fail("Strict mode code may not include a 'with' statement");
        }
        $object = $this->parseParenthesized();
        [$body, $scope] = $this->withBlockScope(function (): array {
            $this->scope->declare(StaticScope::WITH_OBJECT, 'const', 0)->captured = true;

            return $this->parseStatement();
        }, true);

        return ['type' => 'WithStatement', 'object' => $object, 'body' => $body, 'scope' => $scope];
    }

    private function parseDoWhile(): array
    {
        $this->next();
        $body = $this->parseStatement();
        $this->expectKeyword('while');
        $test = $this->parseParenthesized();
        $this->eat(';');

        return ['type' => 'DoWhileStatement', 'body' => $body, 'test' => $test];
    }

    private function parseReturn(): array
    {
        $this->next();
        $hasArgument = !$this->token->is(';') && !$this->token->is('}') && $this->token->type !== Token::END && !$this->token->newlineBefore;
        $argument = $hasArgument ? $this->parseExpression() : null;
        $this->consumeSemicolon();

        return ['type' => 'ReturnStatement', 'argument' => $argument];
    }

    private function parseJump(string $keyword): array
    {
        $this->next();
        $label = $this->token->type === Token::NAME && !$this->token->newlineBefore ? $this->next()->value : null;
        $this->consumeSemicolon();

        return ['type' => $keyword === 'break' ? 'BreakStatement' : 'ContinueStatement', 'label' => $label];
    }

    private function parseThrow(): array
    {
        $this->next();
        $argument = $this->parseExpression();
        $this->consumeSemicolon();

        return ['type' => 'ThrowStatement', 'argument' => $argument];
    }

    private function parseTry(): array
    {
        $this->next();
        $block = $this->parseBlock();
        $handler = $this->eatKeyword('catch') ? $this->parseCatchClause() : null;
        $finalizer = $this->eatKeyword('finally') ? $this->parseBlock() : null;
        if ($handler === null && $finalizer === null) {
            $this->fail("Missing 'catch' or 'finally'");
        }

        return ['type' => 'TryStatement', 'block' => $block, 'handler' => $handler, 'finalizer' => $finalizer];
    }

    private function parseCatchClause(): array
    {
        [$clause, $scope] = $this->withBlockScope(function (): array {
            $parameter = null;
            if ($this->eat('(')) {
                $parameter = $this->parseBindingTarget('catch');
                $this->expect(')');
            }

            return ['parameter' => $parameter, 'body' => $this->parseBlock()];
        });

        return $clause + ['scope' => $scope];
    }

    private function parseSwitch(): array
    {
        $this->next();
        $discriminant = $this->parseParenthesized();
        [$cases, $scope] = $this->withBlockScope(function (): array {
            $this->expect('{');
            $cases = [];
            while (!$this->eat('}')) {
                $cases[] = $this->parseSwitchCase();
            }

            return $cases;
        });

        return ['type' => 'SwitchStatement', 'discriminant' => $discriminant, 'cases' => $cases, 'scope' => $scope];
    }

    private function parseSwitchCase(): array
    {
        $test = null;
        if (!$this->eatKeyword('default')) {
            $this->expectKeyword('case');
            $test = $this->parseExpression();
        }
        $this->expect(':');
        $body = [];
        while (!$this->token->is('}') && !$this->token->isKeyword('case') && !$this->token->isKeyword('default')) {
            $body[] = $this->parseStatement();
        }

        return ['test' => $test, 'body' => $body];
    }

    private function parseDebugger(): array
    {
        $this->next();
        $this->consumeSemicolon();

        return ['type' => 'EmptyStatement'];
    }

    private function parseBindingTarget(string $kind): array
    {
        if ($this->token->is('[')) {
            return $this->parseArrayBinding($kind);
        }
        if ($this->token->is('{')) {
            return $this->parseObjectBinding($kind);
        }
        $name = $this->expectName();
        $this->declare($name->value, $kind, $name->start);

        return ['type' => 'Identifier', 'name' => $name->value, 'position' => $name->start];
    }

    private function parseBindingElement(string $kind): array
    {
        $target = $this->parseBindingTarget($kind);
        if (!$this->eat('=')) {
            return $target;
        }

        return ['type' => 'AssignmentPattern', 'target' => $target, 'default' => $this->nameAnonymous($this->parseAssignmentAllowingIn(), $target)];
    }

    private function parseArrayBinding(string $kind): array
    {
        $this->next();
        $elements = [];
        while (!$this->eat(']')) {
            if ($this->eat(',')) {
                $elements[] = null;
                continue;
            }
            $elements[] = $this->eat('...') ? ['type' => 'RestElement', 'target' => $this->parseBindingTarget($kind)] : $this->parseBindingElement($kind);
            $this->token->is(']') || $this->expect(',');
        }

        return ['type' => 'ArrayPattern', 'elements' => $elements];
    }

    private function parseObjectBinding(string $kind): array
    {
        $this->next();
        $properties = [];
        $rest = null;
        while (!$this->eat('}')) {
            if ($this->eat('...')) {
                $rest = $this->parseBindingTarget($kind);
            } elseif ($this->token->type === Token::NAME && !$this->peek()->is(':')) {
                $key = ['type' => 'Literal', 'value' => $this->token->value];
                $properties[] = ['key' => $key, 'value' => $this->parseBindingElement($kind)];
            } else {
                $key = $this->parsePropertyKey();
                $this->expect(':');
                $properties[] = ['key' => $key, 'value' => $this->parseBindingElement($kind)];
            }
            $this->token->is('}') || $this->expect(',');
        }

        return ['type' => 'ObjectPattern', 'properties' => $properties, 'rest' => $rest];
    }

    private function toPattern(array $node): array
    {
        return match ($node['type']) {
            'Identifier', 'MemberExpression', 'ArrayPattern', 'ObjectPattern', 'AssignmentPattern' => $node,
            'AssignmentExpression' => ['type' => 'AssignmentPattern', 'target' => $node['target'], 'default' => $node['value']],
            'ArrayExpression' => ['type' => 'ArrayPattern', 'elements' => array_map($this->elementToPattern(...), $node['elements'])],
            'ObjectExpression' => $this->objectToPattern($node),
            default => $this->fail('Invalid assignment target'),
        };
    }

    private function elementToPattern(?array $element): ?array
    {
        if ($element === null) {
            return null;
        }

        return $element['type'] === 'SpreadElement' ? ['type' => 'RestElement', 'target' => $this->toPattern($element['argument'])] : $this->toPattern($element);
    }

    private function objectToPattern(array $node): array
    {
        $properties = [];
        $rest = null;
        foreach ($node['properties'] as $property) {
            if ($property['kind'] === 'spread') {
                $rest = $this->toPattern($property['value']);
            } else {
                $properties[] = ['key' => $property['key'], 'value' => $this->toPattern($property['value'])];
            }
        }

        return ['type' => 'ObjectPattern', 'properties' => $properties, 'rest' => $rest];
    }

    private function parseFunctionRest(FunctionLiteral $function, int $start): FunctionLiteral
    {
        if ($this->token->type === Token::FUNCTION) {
            return $this->deferFunction($function, $start);
        }

        return $this->withFunction($function, $start, function () use ($function): void {
            $this->expect('(');
            $this->parseParameters($function);
            $function->isStrict = $function->isStrict || ($this->token->is('{') && $this->hasStrictDirective(1));
            $function->body = $this->parseStatementList();
            if ($function->selfName !== null && !isset($function->scope->variables[$function->selfName])) {
                $function->selfReference = $function->scope->declare($function->selfName, 'self', 0);
            }
        });
    }

    private function deferFunction(FunctionLiteral $function, int $start): FunctionLiteral
    {
        $token = $this->next();
        $function->isStrict = $this->function->isStrict;
        $function->defer($token->value, $token->start, $this->scope);
        $function->locate($this->source, $start, $token->end);
        foreach ($token->value->freeNames() as $name) {
            if ($name !== $function->selfName) {
                $this->scope->refer($name, true);
            }
        }

        return $function;
    }

    private function deferSegment(): array
    {
        $segment = new FunctionLiteral('', FunctionLiteral::ARROW);
        $segment->isSegment = true;
        $scope = $this->scope->functionScope();
        foreach ($this->token->value->variableNames() as $name) {
            $scope->declare($name, 'var', $this->token->start);
            $this->scope->refer($name, true);
        }
        $callee = self::functionNode($this->deferFunction($segment, $this->token->start));

        return ['type' => 'ExpressionStatement', 'expression' => ['type' => 'CallExpression', 'callee' => $callee, 'arguments' => [], 'optional' => false]];
    }

    private function parseSegmentRest(FunctionLiteral $segment, int $start): void
    {
        $this->withFunction($segment, $start, function () use ($segment): void {
            while ($this->token->type !== Token::END) {
                $segment->body[] = $this->parseStatement();
            }
        });
    }

    private function parseParameters(FunctionLiteral $function): void
    {
        while (!$this->eat(')')) {
            $function->parameters[] = $this->eat('...')
                ? ['type' => 'RestElement', 'target' => $this->parseBindingTarget('param')]
                : $this->parseBindingElement('param');
            $this->token->is(')') || $this->expect(',');
        }
        $function->parameterCount = count($function->parameters);
    }

    private function withFunction(FunctionLiteral $function, int $start, callable $parse): FunctionLiteral
    {
        [$outerFunction, $outerScope, $outerIn] = [$this->function, $this->scope, $this->inAllowed];
        $function->isStrict = $function->isStrict || $outerFunction->isStrict;
        $function->scope = new StaticScope($outerScope, $function, true);
        [$this->function, $this->scope, $this->inAllowed] = [$function, $function->scope, true];
        $parse();
        [$this->function, $this->scope, $this->inAllowed] = [$outerFunction, $outerScope, $outerIn];
        $isDeferred = $function === $this->deferredFunction;
        $function->scope->resolveReferences($isDeferred);
        if (!$isDeferred) {
            $function->locate($this->source, $start, $this->tokens[$this->index - 1]->end);
        }

        return $function;
    }

    private function hasStrictDirective(int $distance = 0): bool
    {
        $token = $this->peek($distance);

        return $token->type === Token::STRING && $token->value === 'use strict';
    }

    private function parseFunctionExpression(): array
    {
        $start = $this->token->start;
        $isAsync = $this->token->isName('async') && $this->next();
        $this->expectKeyword('function');
        $isGenerator = $this->eat('*');
        $name = $this->token->type === Token::NAME ? $this->next() : null;
        $function = new FunctionLiteral($name->value ?? '', FunctionLiteral::NORMAL, $isAsync, $isGenerator);
        $function->selfName = $name?->value;

        return self::functionNode($this->parseFunctionRest($function, $start));
    }

    private function parseArrowFunction(): array
    {
        $start = $this->token->start;
        $isAsync = $this->token->isName('async') && !$this->peek()->is('=>') && $this->next();
        $function = new FunctionLiteral('', FunctionLiteral::ARROW, $isAsync);

        return self::functionNode($this->token->isPreparsedArrow() ? $this->deferFunction($function, $start) : $this->parseArrowRest($function, $start));
    }

    private function parseArrowRest(FunctionLiteral $function, int $start): FunctionLiteral
    {
        return $this->withFunction($function, $start, function () use ($function): void {
            if ($this->eat('(')) {
                $this->parseParameters($function);
            } else {
                $function->parameters[] = $this->parseBindingTarget('param');
                $function->parameterCount = 1;
            }
            $this->expect('=>');
            $function->isStrict = $function->isStrict || ($this->token->is('{') && $this->hasStrictDirective(1));
            $function->body = $this->token->is('{')
                ? $this->parseStatementList()
                : [['type' => 'ReturnStatement', 'argument' => $this->parseAssignment()]];
        });
    }

    private function parseMethod(string $name, string $kind = FunctionLiteral::METHOD, bool $isAsync = false, bool $isGenerator = false): array
    {
        return self::functionNode($this->parseFunctionRest(new FunctionLiteral($name, $kind, $isAsync, $isGenerator), $this->token->start));
    }

    private static function functionNode(FunctionLiteral $function): array
    {
        return ['type' => 'FunctionExpression', 'function' => $function];
    }

    private function parseClassDeclaration(bool $isDefaultExport = false): array
    {
        $token = $this->peek();
        $name = $isDefaultExport && $token->type !== Token::NAME ? ModuleSyntax::DEFAULT_BINDING : $token->value;
        $this->declare($name, 'class', $token->start);

        return ['type' => 'ClassDeclaration', 'name' => $name, 'position' => $token->start, 'class' => $this->parseClass($name === ModuleSyntax::DEFAULT_BINDING ? 'default' : '')];
    }

    private function parseClass(string $anonymousName = ''): array
    {
        $start = $this->next()->start;
        $isOuterStrict = $this->function->isStrict;
        $this->function->isStrict = true;
        [$class, $scope] = $this->withBlockScope(function () use ($start, $anonymousName): array {
            $name = $this->token->type === Token::NAME ? $this->next() : null;
            if ($name !== null) {
                $this->declare($name->value, 'const', $name->start);
            }
            $superclass = $this->eatKeyword('extends') ? $this->parseUnaryOrHigher() : null;

            return ['type' => 'ClassExpression', 'name' => $name?->value, 'superclass' => $superclass] + $this->parseClassBody($name->value ?? $anonymousName, $superclass !== null, $start);
        });
        $this->function->isStrict = $isOuterStrict;

        return $class + ['scope' => $scope];
    }

    private function parseClassBody(string $className, bool $isDerived, int $start): array
    {
        $constructor = null;
        $methods = $instanceFields = $staticElements = [];
        $this->expect('{');
        while (!$this->eat('}')) {
            if ($this->eat(';')) {
                continue;
            }
            $member = $this->parseClassMember($className, $isDerived);
            match ($member['kind']) {
                'constructor' => $constructor = $member['value'],
                'field' => $member['static'] ? $staticElements[] = $member['statement'] : $instanceFields[] = $member['statement'],
                'block' => $staticElements[] = $member['statement'],
                default => $methods[] = $member,
            };
        }
        $constructor ??= $this->synthesizeConstructor($className, $isDerived);
        $constructor['function']->locate($this->source, $start, $this->tokens[$this->index - 1]->end);

        return [
            'constructor' => $constructor,
            'methods' => $methods,
            'fields' => $this->synthesizeInitializer($instanceFields),
            'statics' => $this->synthesizeInitializer($staticElements),
        ];
    }

    private function parseClassMember(string $className, bool $isDerived): array
    {
        $isStatic = $this->token->isName('static') && !$this->startsMemberValue($this->peek()) && $this->next();
        if ($isStatic && $this->token->is('{')) {
            return ['kind' => 'block', 'statement' => $this->parseInitializerStatement(fn() => $this->parseBlock())];
        }
        [$kind, $isAsync, $isGenerator] = $this->parseMemberModifiers();
        $key = $this->parsePropertyKey();
        if (!$this->token->startsParameters()) {
            return ['kind' => 'field', 'static' => $isStatic, 'statement' => $this->parseField($key)];
        }
        $name = $key['type'] === 'Literal' ? (string) $key['value'] : '';
        if ($name === 'constructor' && !$isStatic) {
            $constructorKind = $isDerived ? FunctionLiteral::DERIVED_CONSTRUCTOR : FunctionLiteral::CONSTRUCTOR;
            return ['kind' => 'constructor', 'value' => $this->parseMethod($className, $constructorKind)];
        }

        return ['kind' => $kind, 'static' => $isStatic, 'key' => $key, 'value' => $this->parseMethod($name, FunctionLiteral::METHOD, $isAsync, $isGenerator)];
    }

    /** @return array{string,bool,bool} */
    private function parseMemberModifiers(): array
    {
        $kind = 'method';
        $isAsync = false;
        if (($this->token->isName('get') || $this->token->isName('set')) && !$this->startsMemberValue($this->peek())) {
            $kind = $this->next()->value;
        } elseif ($this->token->isName('async') && !$this->startsMemberValue($this->peek()) && !$this->peek()->newlineBefore) {
            $isAsync = (bool) $this->next();
        }

        return [$kind, $isAsync, $this->eat('*')];
    }

    private function startsMemberValue(Token $token): bool
    {
        return $token->type === Token::FUNCTION || ($token->type === Token::PUNCTUATOR && in_array($token->value, ['(', '=', ';', '}', ',', ':'], true));
    }

    private function parseField(array $key): array
    {
        $statement = $this->parseInitializerStatement(fn() => [
            'type' => 'FieldDefinition',
            'key' => $key,
            'value' => $this->eat('=') ? $this->nameAnonymous($this->parseAssignment(), $key) : null,
        ]);
        $this->consumeSemicolon();

        return $statement;
    }

    private function parseInitializerStatement(callable $parse): array
    {
        $function = new FunctionLiteral('', FunctionLiteral::METHOD);
        $this->withFunction($function, $this->token->start, static function () use ($function, $parse): void {
            $function->body = [$parse()];
        });

        return self::functionNode($function);
    }

    /** @param list<array> $initializers */
    private function synthesizeInitializer(array $initializers): array
    {
        return array_column($initializers, 'function');
    }

    private function synthesizeConstructor(string $name, bool $isDerived): array
    {
        $function = new FunctionLiteral($name, $isDerived ? FunctionLiteral::DERIVED_CONSTRUCTOR : FunctionLiteral::CONSTRUCTOR);
        $function->isImplicitConstructor = true;
        $this->withFunction($function, $this->token->start, function () use ($function, $isDerived): void {
            $function->isStrict = true;
            if (!$isDerived) {
                return;
            }
            $function->scope->declare('args', 'param', 0);
            $target = ['type' => 'Identifier', 'name' => 'args', 'position' => 0];
            $function->parameters = [['type' => 'RestElement', 'target' => $target]];
            $function->parameterCount = 1;
            $function->body = [['type' => 'ExpressionStatement', 'expression' => $this->superCall([['type' => 'SpreadElement', 'argument' => $target]])]];
        });

        return self::functionNode($function);
    }

    private function parseExpression(): array
    {
        $expression = $this->parseAssignment();
        if (!$this->token->is(',')) {
            return $expression;
        }
        $expressions = [$expression];
        while ($this->eat(',')) {
            $expressions[] = $this->parseAssignment();
        }

        return ['type' => 'SequenceExpression', 'expressions' => $expressions];
    }

    private function parseAssignmentAllowingIn(): array
    {
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $expression = $this->parseAssignment();
        $this->inAllowed = $outer;

        return $expression;
    }

    private function parseAssignment(): array
    {
        if ($this->startsArrowFunction()) {
            return $this->parseArrowFunction();
        }
        if ($this->token->isName('yield') && $this->function->isGenerator) {
            return $this->parseYield();
        }
        $left = $this->parseConditional();
        if ($this->token->type !== Token::PUNCTUATOR || !isset(self::ASSIGNMENT_OPERATORS[$this->token->value])) {
            return $left;
        }
        $operator = $this->next()->value;
        $target = $operator === '=' ? $this->toPattern($left) : $left;
        if ($operator !== '=' && $left['type'] !== 'Identifier' && $left['type'] !== 'MemberExpression') {
            $this->fail('Invalid assignment target');
        }

        return ['type' => 'AssignmentExpression', 'operator' => $operator, 'target' => $target, 'value' => $this->nameAnonymous($this->parseAssignment(), $target)];
    }

    private function startsArrowFunction(): bool
    {
        $type = $this->token->type;
        if ($type !== Token::NAME && $type !== Token::PUNCTUATOR && $type !== Token::FUNCTION) {
            return false;
        }
        $offset = $this->token->isName('async') && !$this->peek()->newlineBefore && ($this->peek()->startsParameters() || $this->peek()->type === Token::NAME) ? 1 : 0;
        $token = $this->peek($offset);
        if ($token->isPreparsedArrow()) {
            return true;
        }
        if ($token->type === Token::NAME) {
            return $this->peek($offset + 1)->is('=>');
        }
        if (!$token->is('(')) {
            return false;
        }
        $closing = $this->matching[$this->index + $offset] ?? null;

        return $closing !== null && $this->tokens[$closing + 1]->is('=>');
    }

    private function parseYield(): array
    {
        $this->next();
        $isDelegate = $this->eat('*');
        $endsHere = $this->token->newlineBefore || $this->token->type === Token::END
            || ($this->token->type === Token::PUNCTUATOR && in_array($this->token->value, [')', ']', '}', ',', ';', ':'], true));

        return ['type' => 'YieldExpression', 'delegate' => $isDelegate, 'argument' => $endsHere && !$isDelegate ? null : $this->parseAssignment()];
    }

    private function parseConditional(): array
    {
        $test = $this->parseBinary(0);
        if (!$this->eat('?')) {
            return $test;
        }
        $consequent = $this->parseAssignmentAllowingIn();
        $this->expect(':');

        return ['type' => 'ConditionalExpression', 'test' => $test, 'consequent' => $consequent, 'alternate' => $this->parseAssignment()];
    }

    private function parseBinary(int $minimum): array
    {
        $left = $this->token->type === Token::PRIVATE_NAME ? self::privateKey($this->next()->value) : $this->parseUnaryOrHigher();
        while (true) {
            $operator = $this->token->value;
            $precedence = $this->binaryPrecedence();
            if ($precedence <= $minimum) {
                return $left;
            }
            $this->next();
            $right = $this->parseBinary($operator === '**' ? $precedence - 1 : $precedence);
            $type = $precedence <= 3 ? 'LogicalExpression' : 'BinaryExpression';
            $left = ['type' => $type, 'operator' => $operator, 'left' => $left, 'right' => $right];
        }
    }

    private function binaryPrecedence(): int
    {
        if ($this->token->type !== Token::PUNCTUATOR && $this->token->type !== Token::KEYWORD) {
            return 0;
        }
        if ($this->token->value === 'in' && !$this->inAllowed) {
            return 0;
        }

        return self::BINARY_PRECEDENCE[$this->token->value] ?? 0;
    }

    private function parseUnaryOrHigher(): array
    {
        $token = $this->token;
        if ($token->is('++') || $token->is('--')) {
            $this->next();
            return ['type' => 'UpdateExpression', 'operator' => $token->value, 'prefix' => true, 'target' => $this->parseUnaryOrHigher()];
        }
        $isUnary = ($token->type === Token::PUNCTUATOR && isset(self::UNARY_PUNCTUATORS[$token->value]))
            || ($token->type === Token::KEYWORD && isset(self::UNARY_KEYWORDS[$token->value]));
        if ($isUnary) {
            $this->next();
            return ['type' => 'UnaryExpression', 'operator' => $token->value, 'argument' => $this->parseUnaryOrHigher()];
        }
        if ($token->isName('await') && $this->function->isAsync) {
            $this->next();
            return ['type' => 'AwaitExpression', 'argument' => $this->parseUnaryOrHigher()];
        }
        $expression = $this->parseCallOrMember($this->parsePrimary());
        if (($this->token->is('++') || $this->token->is('--')) && !$this->token->newlineBefore) {
            return ['type' => 'UpdateExpression', 'operator' => $this->next()->value, 'prefix' => false, 'target' => $expression];
        }

        return $expression;
    }

    private function parseCallOrMember(array $expression, bool $allowCalls = true): array
    {
        $isChain = false;
        while (true) {
            if ($this->eat('.')) {
                $expression = self::member($expression, $this->parseMemberName());
            } elseif ($this->eat('[')) {
                $expression = self::member($expression, $this->parseComputedKey());
            } elseif ($this->token->isTemplateHead()) {
                $expression = ['type' => 'TaggedTemplate', 'tag' => $expression, 'template' => $this->parseTemplate()];
            } elseif ($allowCalls && $this->token->is('(')) {
                $expression = ['type' => 'CallExpression', 'callee' => $expression, 'arguments' => $this->parseArguments(), 'optional' => false];
            } elseif ($allowCalls && $this->eat('?.')) {
                $isChain = true;
                $expression = $this->parseOptionalLink($expression);
            } else {
                return $isChain ? ['type' => 'ChainExpression', 'expression' => $expression] : $expression;
            }
        }
    }

    private function parseOptionalLink(array $object): array
    {
        if ($this->token->is('(')) {
            return ['type' => 'CallExpression', 'callee' => $object, 'arguments' => $this->parseArguments(), 'optional' => true];
        }
        $key = $this->eat('[') ? $this->parseComputedKey() : $this->parseMemberName();

        return self::member($object, $key, true);
    }

    private function parseComputedKey(): array
    {
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $key = $this->parseExpression();
        $this->inAllowed = $outer;
        $this->expect(']');

        return $key;
    }

    private function parseMemberName(): array
    {
        if ($this->token->type === Token::PRIVATE_NAME) {
            return self::privateKey($this->next()->value);
        }
        $this->token->isPropertyName() || $this->fail('Expected a property name');

        return ['type' => 'Literal', 'value' => $this->next()->value];
    }

    private static function member(array $object, array $key, bool $optional = false): array
    {
        return ['type' => 'MemberExpression', 'object' => $object, 'key' => $key, 'optional' => $optional];
    }

    private static function privateKey(string $name): array
    {
        return ['type' => 'Literal', 'value' => "\0#$name"];
    }

    /** @return list<array> */
    private function parseArguments(): array
    {
        $this->expect('(');
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $arguments = $this->parseElements(')');
        $this->inAllowed = $outer;

        return $arguments;
    }

    private function parseElements(string $closing): array
    {
        $elements = [];
        while (!$this->eat($closing)) {
            if ($this->token->is(',')) {
                $this->next();
                $elements[] = null;
                continue;
            }
            $elements[] = $this->eat('...') ? ['type' => 'SpreadElement', 'argument' => $this->parseAssignment()] : $this->parseAssignment();
            $this->token->is($closing) || $this->expect(',');
        }

        return $elements;
    }

    private function parsePrimary(): array
    {
        $token = $this->token;
        switch ($token->type) {
            case Token::NUMBER:
            case Token::STRING:
                $this->next();
                return ['type' => 'Literal', 'value' => $token->value];
            case Token::BIGINT:
                $this->next();
                return ['type' => 'BigIntLiteral', 'digits' => $token->value];
            case Token::TEMPLATE:
                return $this->parseTemplate();
            case Token::REGEXP:
                $this->next();
                return ['type' => 'RegExpLiteral', 'pattern' => $token->value[0], 'flags' => $token->value[1]];
            case Token::KEYWORD:
                return $this->parseKeywordExpression($token->value);
            case Token::NAME:
                if ($token->value === 'async' && $this->peek()->isKeyword('function') && !$this->peek()->newlineBefore) {
                    return $this->parseFunctionExpression();
                }
                $this->next();
                $this->reference($token->value);
                return ['type' => 'Identifier', 'name' => $token->value, 'position' => $token->start];
        }

        return match (true) {
            $token->is('(') => $this->parseGroup(),
            $token->is('[') => $this->parseArrayLiteral(),
            $token->is('{') => $this->parseObjectLiteral(),
            default => $this->fail('Unexpected token'),
        };
    }

    private function parseKeywordExpression(string $keyword): array
    {
        switch ($keyword) {
            case 'function':
                return $this->parseFunctionExpression();
            case 'class':
                return $this->parseClass();
            case 'new':
                return $this->parseNew();
            case 'super':
                return $this->parseSuper();
            case 'import':
                return $this->parseImportExpression();
            case 'this':
                $this->next();
                $this->reference(StaticScope::THIS);
                return ['type' => 'ThisExpression'];
            case 'true':
            case 'false':
                $this->next();
                return ['type' => 'Literal', 'value' => $keyword === 'true'];
            case 'null':
                $this->next();
                return ['type' => 'NullLiteral'];
        }
        $this->fail('Unexpected token');
    }

    private function parseGroup(): array
    {
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $expression = $this->parseParenthesized();
        $this->inAllowed = $outer;

        return $expression;
    }

    private function parseNew(): array
    {
        $this->next();
        if ($this->eat('.')) {
            $this->next();
            $this->reference(StaticScope::NEW_TARGET);
            return ['type' => 'NewTargetExpression'];
        }
        $callee = $this->token->isKeyword('new') ? $this->parseNew() : $this->parsePrimary();
        $callee = $this->parseCallOrMember($callee, false);

        return ['type' => 'NewExpression', 'callee' => $callee, 'arguments' => $this->token->is('(') ? $this->parseArguments() : []];
    }

    private function parseSuper(): array
    {
        $this->next();
        if ($this->token->is('(')) {
            return $this->superCall($this->parseArguments());
        }
        $this->reference(StaticScope::HOME_OBJECT);
        $this->reference(StaticScope::THIS);
        $key = $this->eat('[') ? $this->parseComputedKey() : ($this->expect('.') ? $this->parseMemberName() : []);

        return self::member(['type' => 'SuperExpression'], $key);
    }

    private function superCall(array $arguments): array
    {
        $this->reference(StaticScope::HOME_OBJECT);
        $this->reference(StaticScope::NEW_TARGET);
        $this->reference(StaticScope::THIS);

        return ['type' => 'SuperCall', 'arguments' => $arguments];
    }

    private function parseTemplate(): array
    {
        $cooked = $raw = $expressions = [];
        while (true) {
            $chunk = $this->token;
            $chunk->type === Token::TEMPLATE || $this->fail('Malformed template');
            $this->next();
            $cooked[] = $chunk->value->cooked;
            $raw[] = $chunk->value->raw;
            if ($chunk->value->isTail) {
                return ['type' => 'TemplateLiteral', 'cooked' => $cooked, 'raw' => $raw, 'expressions' => $expressions];
            }
            $expressions[] = $this->parseExpression();
        }
    }

    private function parseArrayLiteral(): array
    {
        $this->next();
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $elements = $this->parseElements(']');
        $this->inAllowed = $outer;

        return ['type' => 'ArrayExpression', 'elements' => $elements];
    }

    private function parseObjectLiteral(): array
    {
        $this->next();
        $outer = $this->inAllowed;
        $this->inAllowed = true;
        $properties = [];
        while (!$this->eat('}')) {
            $properties[] = $this->parseObjectProperty();
            $this->token->is('}') || $this->expect(',');
        }
        $this->inAllowed = $outer;

        return ['type' => 'ObjectExpression', 'properties' => $properties];
    }

    private function parseObjectProperty(): array
    {
        if ($this->eat('...')) {
            return ['kind' => 'spread', 'value' => $this->parseAssignment()];
        }
        if ($this->token->type === Token::NAME && ($this->peek()->is(',') || $this->peek()->is('}') || $this->peek()->is('='))) {
            return $this->parseShorthandProperty();
        }
        [$kind, $isAsync, $isGenerator] = $this->parseMemberModifiers();
        $key = $this->parsePropertyKey();
        if ($this->token->startsParameters()) {
            $name = $key['type'] === 'Literal' ? (string) $key['value'] : '';
            return ['kind' => $kind, 'key' => $key, 'value' => $this->parseMethod($name, FunctionLiteral::METHOD, $isAsync, $isGenerator)];
        }
        $this->expect(':');

        return ['kind' => 'init', 'key' => $key, 'value' => $this->nameAnonymous($this->parseAssignment(), $key)];
    }

    private function parseShorthandProperty(): array
    {
        $name = $this->next();
        $this->reference($name->value);
        $value = ['type' => 'Identifier', 'name' => $name->value, 'position' => $name->start];
        if ($this->eat('=')) {
            $value = ['type' => 'AssignmentPattern', 'target' => $value, 'default' => $this->parseAssignment()];
        }

        return ['kind' => 'init', 'key' => ['type' => 'Literal', 'value' => $name->value], 'value' => $value];
    }

    private function parsePropertyKey(): array
    {
        if ($this->eat('[')) {
            return ['type' => 'ComputedKey', 'expression' => $this->parseComputedKey()];
        }
        if ($this->token->type === Token::PRIVATE_NAME) {
            return self::privateKey($this->next()->value);
        }
        if ($this->token->isPropertyName() || $this->token->type === Token::STRING || $this->token->type === Token::NUMBER || $this->token->type === Token::BIGINT) {
            return ['type' => 'Literal', 'value' => $this->next()->value];
        }
        $this->fail('Invalid property name');
    }

    private function nameAnonymous(array $value, array $target): array
    {
        $name = $target['name'] ?? $target['value'] ?? null;
        if ($value['type'] === 'FunctionExpression' && $value['function']->name === '' && is_string($name)) {
            $value['function']->name = $name;
        }

        return $value;
    }
}
