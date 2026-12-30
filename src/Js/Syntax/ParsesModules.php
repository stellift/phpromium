<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

trait ParsesModules
{
    private ?ModuleSyntax $module = null;

    public static function parseModule(string|ScriptSource $text, ?bool $isLazy = null): FunctionLiteral
    {
        $source = $text instanceof ScriptSource ? $text : new ScriptSource($text, $isLazy);
        $parser = new self($source);
        $function = new FunctionLiteral('', FunctionLiteral::MODULE, true);
        $function->isStrict = true;
        $function->scope = new StaticScope(null, $function, true);
        $parser->module = $function->module = new ModuleSyntax();
        $parser->function = $function;
        $parser->scope = $function->scope;
        while ($parser->token->type !== Token::END) {
            $function->body[] = $parser->parseModuleItem();
        }
        $parser->resolveLocalExports();
        self::declareHostParameters($function, $function->module->parameterNames());
        $function->scope->resolveReferences(true);
        $function->locate($source, 0, strlen($source->text));

        return $function;
    }

    /** @param list<string> $names */
    private static function declareHostParameters(FunctionLiteral $function, array $names): void
    {
        foreach ($names as $name) {
            $function->scope->declare($name, 'param', 0)->captured = true;
            $function->parameters[] = ['type' => 'Identifier', 'name' => $name, 'position' => 0];
        }
        $function->parameterCount = count($function->parameters);
    }

    private function parseModuleItem(): array
    {
        if ($this->token->isKeyword('import') && !$this->startsImportExpression()) {
            return $this->parseImportDeclaration();
        }

        return $this->token->isKeyword('export') ? $this->parseExportDeclaration() : $this->parseStatement();
    }

    private function startsImportExpression(): bool
    {
        return $this->peek()->is('(') || $this->peek()->is('.');
    }

    private function parseImportExpression(): array
    {
        $this->next();
        $name = ModuleSyntax::IMPORT;
        if ($this->eat('.')) {
            $this->token->isName('meta') && $this->isInsideModule() || $this->fail("Cannot use 'import.meta' outside a module");
            $this->next();
            $name = ModuleSyntax::META;
        } elseif (!$this->token->is('(')) {
            $this->fail('Unexpected token');
        }
        $this->reference($name);

        return ['type' => 'Identifier', 'name' => $name, 'position' => 0];
    }

    private function isInsideModule(): bool
    {
        for ($scope = $this->scope; $scope->parent !== null; $scope = $scope->parent);

        return $scope->function->kind === FunctionLiteral::MODULE;
    }

    private function parseImportDeclaration(): array
    {
        $this->next();
        $bindings = [];
        if ($this->token->type !== Token::STRING) {
            $bindings = $this->parseImportClause();
            $this->expectWord('from');
        }
        $request = $this->parseModuleRequest();
        $this->consumeSemicolon();
        foreach ($bindings as [$local, $imported]) {
            isset($this->scope->variables[$local->value]) && $this->fail("Identifier '{$local->value}' has already been declared");
            $this->scope->declare($local->value, 'const', $local->start)->import = [ModuleSyntax::namespaceName($request), $imported];
            if ($imported !== null) {
                $this->module->imports[] = [$request, $imported];
            }
        }

        return ['type' => 'EmptyStatement'];
    }

    /** @return list<array{Token,?string}> */
    private function parseImportClause(): array
    {
        $bindings = [];
        if ($this->token->type === Token::NAME) {
            $bindings[] = [$this->next(), 'default'];
            if (!$this->eat(',')) {
                return $bindings;
            }
        }
        if ($this->eat('*')) {
            $this->expectWord('as');
            return [...$bindings, [$this->expectName(), null]];
        }
        $this->expect('{');
        while (!$this->eat('}')) {
            $imported = $this->token;
            $name = $this->parseModuleExportName();
            $bindings[] = [$this->eatWord('as') || $imported->type !== Token::NAME ? $this->expectName() : $imported, $name];
            $this->token->is('}') || $this->expect(',');
        }

        return $bindings;
    }

    private function parseModuleRequest(): int
    {
        $this->token->type === Token::STRING || $this->fail('Expected a module specifier');
        $specifier = $this->next()->value;
        if ($this->eatKeyword('with')) {
            $this->parseImportAttributes();
        }

        return $this->module->request($specifier);
    }

    private function parseImportAttributes(): void
    {
        $this->expect('{');
        while (!$this->eat('}')) {
            $this->parsePropertyKey();
            $this->expect(':');
            $this->token->type === Token::STRING ? $this->next() : $this->fail('Expected a string');
            $this->token->is('}') || $this->expect(',');
        }
    }

    private function parseModuleExportName(): string
    {
        $this->token->isPropertyName() || $this->token->type === Token::STRING || $this->fail('Expected an export name');

        return $this->next()->value;
    }

    private function eatWord(string $word): bool
    {
        return $this->token->isName($word) && $this->next();
    }

    private function expectWord(string $word): void
    {
        $this->eatWord($word) || $this->fail("Expected '$word'");
    }

    private function parseExportDeclaration(): array
    {
        $this->next();
        if ($this->eatKeyword('default')) {
            return $this->parseDefaultExport();
        }
        if ($this->token->is('*') || $this->token->is('{')) {
            $this->token->is('*') ? $this->parseStarExport() : $this->parseExportClause();
            $this->consumeSemicolon();
            return ['type' => 'EmptyStatement'];
        }
        $declaration = $this->parseStatement();
        $names = match ($declaration['type']) {
            'VariableDeclaration' => array_merge(...array_map(self::boundNames(...), array_column($declaration['declarations'], 'target'))),
            'FunctionDeclaration', 'ClassDeclaration' => [$declaration['name']],
            default => $this->fail('Unexpected export'),
        };
        foreach ($names as $name) {
            $this->exportLocal($name, $name);
        }

        return $declaration;
    }

    private function parseDefaultExport(): array
    {
        $isFunction = $this->token->isKeyword('function') || ($this->token->isName('async') && $this->peek()->isKeyword('function') && !$this->peek()->newlineBefore);
        if ($isFunction || $this->token->isKeyword('class')) {
            $declaration = $isFunction ? $this->parseFunctionDeclaration(true) : $this->parseClassDeclaration(true);
            $this->exportLocal('default', $declaration['name']);
            return $declaration;
        }
        $target = ['type' => 'Identifier', 'name' => ModuleSyntax::DEFAULT_BINDING, 'position' => $this->token->start];
        $this->declare($target['name'], 'const', $target['position']);
        $this->exportLocal('default', $target['name']);
        $value = $this->nameAnonymous($this->parseAssignment(), ['name' => 'default']);
        $this->consumeSemicolon();

        return ['type' => 'VariableDeclaration', 'kind' => 'const', 'declarations' => [['target' => $target, 'init' => $value]]];
    }

    private function parseStarExport(): void
    {
        $this->next();
        $name = $this->eatWord('as') ? $this->parseModuleExportName() : null;
        $this->expectWord('from');
        $request = $this->parseModuleRequest();
        if ($name === null) {
            $this->module->starExports[] = $request;
        } else {
            $this->ensureUnusedExport($name);
            $this->module->indirectExports[$name] = [$request, null];
        }
    }

    private function parseExportClause(): void
    {
        $this->next();
        $specifiers = [];
        while (!$this->eat('}')) {
            $local = $this->parseModuleExportName();
            $specifiers[] = [$this->eatWord('as') ? $this->parseModuleExportName() : $local, $local];
            $this->token->is('}') || $this->expect(',');
        }
        $request = $this->eatWord('from') ? $this->parseModuleRequest() : null;
        foreach ($specifiers as [$exported, $local]) {
            if ($request === null) {
                $this->exportLocal($exported, $local);
            } else {
                $this->ensureUnusedExport($exported);
                $this->module->indirectExports[$exported] = [$request, $local];
            }
        }
    }

    private function exportLocal(string $exported, string $local): void
    {
        $this->ensureUnusedExport($exported);
        $this->module->localExports[$exported] = $local;
    }

    private function ensureUnusedExport(string $name): void
    {
        if (isset($this->module->localExports[$name]) || isset($this->module->indirectExports[$name])) {
            $this->fail("Duplicate export of '$name'");
        }
    }

    private function resolveLocalExports(): void
    {
        foreach ($this->module->localExports as $exported => $local) {
            $variable = $this->scope->variables[$local] ?? $this->fail("Export '$local' is not defined in module");
            if ($variable->import === null) {
                $variable->isExported = $variable->captured = true;
                continue;
            }
            unset($this->module->localExports[$exported]);
            [$namespace, $imported] = $variable->import;
            $this->module->indirectExports[$exported] = [ModuleSyntax::requestOf($namespace), $imported];
        }
    }

    /** @return list<string> */
    private static function boundNames(?array $pattern): array
    {
        return match ($pattern['type'] ?? null) {
            null => [],
            'Identifier' => [$pattern['name']],
            'AssignmentPattern', 'RestElement' => self::boundNames($pattern['target']),
            'ArrayPattern' => array_merge(...array_map(self::boundNames(...), $pattern['elements'])),
            'ObjectPattern' => array_merge(self::boundNames($pattern['rest']), ...array_map(self::boundNames(...), array_column($pattern['properties'], 'value'))),
        };
    }
}
