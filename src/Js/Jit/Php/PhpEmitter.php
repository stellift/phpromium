<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Php;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;

final class PhpEmitter
{
    private const INTEGER = 'int';
    private const NUMBER = 'number';
    private const STRING = 'string';
    private const BOOLEAN = 'bool';
    private const NULLISH = 'nullish';

    private const TEMPLATES = [
        Op::MOVE => '{a} = {b};',
        Op::LOAD_GLOBAL => '{a} = $global->properties[#b] ?? $runtime->loadGlobal(#b);',
        Op::STORE_GLOBAL => '$runtime->storeGlobal(#a, {b}, #c);',
        Op::DECLARE_GLOBAL => '$runtime->declareGlobal(#a);',
        Op::TYPEOF_GLOBAL => '{a} = $runtime->typeofGlobal(#b);',
        Op::CHECK_INITIALIZED => 'if ({a} === Hole::Uninitialized) { $runtime->throwUninitialized(#b); }',
        Op::LOAD_THIS => '{a} = $self ?? $runtime->loadThis($callee, $self);',
        Op::LOAD_ARGUMENTS => '{a} = $runtime->argumentsObject($arguments);',
        Op::LOAD_REST => '{a} = $engine->newArray(array_slice($arguments, #b));',
        Op::LOAD_NEW_TARGET => '{a} = $newTarget;',
        Op::LOAD_HOME_OBJECT => '{a} = $callee->homeObject;',
        Op::LOAD_CALLEE => '{a} = $callee;',
        Op::LOAD_EXCEPTION => '{a} = $exception;',
        Op::PUSH_SCOPE => '$scope = new Scope($scope, #a);',
        Op::CLONE_SCOPE => '$scope = $scope->copy();',
        Op::SAVE_SCOPE => '{a} = $scope;',
        Op::RESTORE_SCOPE => '$scope = {a};',
        Op::EXP => '{a} = $operators->power({b}, {c});',
        Op::INSTANCE_OF => '{a} = $operators->instanceOf({b}, {c});',
        Op::IN => '{a} = $operators->in({b}, {c});',
        Op::NEGATE => '{a} = is_int({b}) && {b} !== 0 ? -{b} : $operators->negate({b});',
        Op::BIT_NOT => '{a} = $operators->bitNot({b});',
        Op::TYPEOF => '{a} = is_string({b}) ? \'string\' : ({b} === null ? \'undefined\' : ({b} instanceof JsFunction ? \'function\' : $operators->typeOf({b})));',
        Op::JUMP_IF_NULLISH => 'if ({a} === null || {a} === JsNull::Null) { goto L#b; }',
        Op::JUMP_IF_DEFINED => 'if ({a} !== null) { goto L#b; }',
        Op::JUMP => 'goto L#a;',
        Op::JUMP_LOOP => 'if (--$budget < 0) { $budget = $engine->checkInterrupts(); } goto L#a;',
        Op::GET_KEYED => 'if ({b} instanceof JsArray && is_int({c}) && isset({b}->items[{c}])) { {a} = {b}->items[{c}]; } elseif ({b} instanceof JsObject && is_string({c}) && isset({b}->properties[{c}])) { {a} = {b}->properties[{c}]; } else { {a} = $properties->getKeyed({b}, {c}); }',
        Op::SET_KEYED => 'if ({a} instanceof JsArray && is_int({b}) && isset({a}->items[{b}]) && !{a}->frozen) { {a}->items[{b}] = {c}; } elseif ({a} instanceof JsObject && is_string({b}) && isset({a}->properties[{b}]) && !isset({a}->flags[{b}])) { {a}->properties[{b}] = {c}; } else { $properties->setKeyed({a}, {b}, {c}, #d); }',
        Op::SET_NAMED => 'if ({a} instanceof JsObject && isset({a}->properties[#b]) && !isset({a}->flags[#b])) { {a}->properties[#b] = {c}; } else { $properties->setNamed({a}, #b, {c}, #d); }',
        Op::DELETE_KEYED => '{a} = $properties->delete({b}, {c});',
        Op::GET_SUPER => '{a} = $runtime->getSuper({b}, {c}, {d});',
        Op::REQUIRE_OBJECT => '$runtime->requireObject({a});',
        Op::SUPER_CALL => '{a} = $runtime->superCall(@b, {c}, {d});',
        Op::SUPER_CALL_SPREAD => '{a} = $runtime->superCall({b}->items, {c}, {d});',
        Op::CONSTRUCT_RESULT => '{a} = $runtime->constructResult({b}, {c});',
        Op::NEW_OBJECT => '{a} = $engine->newObject();',
        Op::NEW_ARRAY => '{a} = $engine->newArray(@b);',
        Op::ARRAY_PUSH => '{a}->items[] = {b};',
        Op::INSTANTIATE_TEMPLATE => '{a} = $code->literals[#b]->instantiate($engine);',
        Op::APPEND_HOLE => '{a}->appendHoles(1);',
        Op::ARRAY_SPREAD => '$runtime->spreadInto({a}, {b});',
        Op::DEFINE_FIELD => '$runtime->defineField({a}, {b}, {c});',
        Op::DEFINE_METHOD => '$runtime->defineMethod({a}, {b}, {c});',
        Op::DEFINE_GETTER => '$runtime->defineGetter({a}, {b}, {c}, #d);',
        Op::DEFINE_SETTER => '$runtime->defineSetter({a}, {b}, {c}, #d);',
        Op::COPY_PROPERTIES => '$runtime->copyProperties({a}, {b}, @c);',
        Op::NEW_REGEXP => '{a} = $runtime->newRegExp(#b, #c);',
        Op::NEW_FUNCTION => '{a} = new ScriptFunction($engine, $code->children[#b], $scope, {c});',
        Op::TEMPLATE_OBJECT => '{a} = $runtime->templateObject($code, #b);',
        Op::CONCAT => '{a} = $runtime->concat(@b);',
        Op::GET_ITERATOR => '{a} = $engine->iteration->open({b});',
        Op::GET_KEYS_ITERATOR => '{a} = $engine->iteration->keys({b});',
        Op::ITERATOR_NEXT => '$hasNext = {b}->advance(); {a} = {b}->value; if (!$hasNext) { goto L#c; }',
        Op::ITERATOR_CLOSE => '{a}->close();',
        Op::RETURN => '$engine->depth = $depth - 1; return {a};',
        Op::THROW => 'throw {a} instanceof GeneratorReturn ? {a} : new JsThrow({a});',
        Op::THROW_CONST_ASSIGN => '$runtime->throwConstAssign();',
        Op::SET_HANDLER => '$handler = #a;',
        Op::ASYNC_YIELD => '{a} = $runtime->asyncYield({b});',
        Op::ASYNC_YIELD_DELEGATE => '{a} = $runtime->asyncYieldDelegate({b});',
        Op::GET_ASYNC_ITERATOR => '{a} = $engine->iteration->openAsync({b});',
        Op::ASYNC_ITERATOR_NEXT => '{a} = {b}->advance();',
        Op::UNPACK_ITERATOR_RESULT => 'if ($engine->iteration->isDone({b})) { goto L#c; } {a} = {b}->get(\'value\');',
        Op::ASYNC_ITERATOR_CLOSE => '{a} = {b}->close();',
        Op::RETHROW_RETURN => 'if ({a} instanceof GeneratorReturn) { throw {a}; }',
        Op::NEW_BIGINT => '{a} = Phpromium\Js\Runtime\JsBigInt::parse(#b);',
        Op::TO_OBJECT => '{a} = $engine->conversions->toObject({b});',
        Op::HAS_BINDING => '{a} = $runtime->hasBinding({b}, #c);',
        Op::YIELD => '{a} = $runtime->yieldValue({b});',
        Op::YIELD_DELEGATE => '{a} = $runtime->yieldDelegate({b});',
        Op::AWAIT => '{a} = $runtime->await({b});',
    ];

    private const CALLEE_LOOKAHEAD = 40;
    private const LOCALS = [
        'code' => '$callee->code',
        'runtime' => '$engine->runtime',
        'operators' => '$engine->operators',
        'properties' => '$engine->properties',
        'global' => '$engine->realm->global',
        'stringPrototype' => '$engine->realm->stringPrototype',
        'budget' => 'Engine::LOOP_BUDGET',
        'exception' => 'null',
    ];

    private const ARITHMETIC = [
        Op::ADD => ['+', 'add'], Op::SUB => ['-', 'subtract'], Op::MUL => ['*', 'multiply'],
    ];
    private const BITWISE = [
        Op::BIT_AND => ['%s & %s', 'bitAnd'],
        Op::BIT_OR => ['%s | %s', 'bitOr'],
        Op::BIT_XOR => ['%s ^ %s', 'bitXor'],
        Op::SHIFT_LEFT => ['%s << (%s & 31)', 'shiftLeft'],
    ];
    private const RELATIONAL = [
        Op::LESS => ['<', 'less', false], Op::LESS_EQUAL => ['<=', 'lessOrEqual', false],
        Op::GREATER => ['>', 'less', true], Op::GREATER_EQUAL => ['>=', 'lessOrEqual', true],
    ];
    private const TARGETS = [
        Op::JUMP => 1, Op::JUMP_LOOP => 1, Op::SET_HANDLER => 1, Op::JUMP_IF_TRUE => 2, Op::JUMP_IF_FALSE => 2,
        Op::JUMP_IF_NULLISH => 2, Op::JUMP_IF_DEFINED => 2, Op::ITERATOR_NEXT => 3, Op::UNPACK_ITERATOR_RESULT => 3,
    ];

    /** @var array<int,true> */
    private array $labels = [];
    /** @var array<int,true> */
    private array $entries = [];
    /** @var array<int,string> */
    private array $known = [];
    private bool $canDeoptimize = false;
    private readonly bool $hasHandlers;

    public function __construct(private readonly CodeObject $code)
    {
        $hasHandlers = false;
        foreach ($code->instructions as $instruction) {
            $target = $instruction[self::TARGETS[$instruction[0]] ?? 0];
            if (!isset(self::TARGETS[$instruction[0]]) || $target < 0) {
                continue;
            }
            $this->labels[$target] = true;
            if ($instruction[0] === Op::JUMP_LOOP || $instruction[0] === Op::SET_HANDLER) {
                $this->entries[$target] = true;
            }
            $hasHandlers = $hasHandlers || $instruction[0] === Op::SET_HANDLER;
        }
        $this->hasHandlers = $hasHandlers;
    }

    public function emit(): string
    {
        $body = $this->dispatch() . $this->instructions() . $this->deoptimizationExit();

        $source = $this->prologue() . ($this->hasHandlers ? $this->protect($body) : $body) . "};\n";

        return $this->header() . self::locals($source) . $source;
    }

    private function header(): string
    {
        return <<<'PHP'
            <?php

            use Phpromium\Js\Engine;
            use Phpromium\Js\Frame;
            use Phpromium\Js\Runtime\Conversions;
            use Phpromium\Js\Runtime\GeneratorReturn;
            use Phpromium\Js\Runtime\Hole;
            use Phpromium\Js\Runtime\JsArray;
            use Phpromium\Js\Runtime\JsBigInt;
            use Phpromium\Js\Runtime\JsFunction;
            use Phpromium\Js\Runtime\JsNull;
            use Phpromium\Js\Runtime\JsObject;
            use Phpromium\Js\Runtime\JsThrow;
            use Phpromium\Js\Runtime\Scope;
            use Phpromium\Js\Runtime\ScriptFunction;
            use Phpromium\Js\Runtime\Strings;

            return static function (Engine $engine, ScriptFunction $callee, mixed $self, array $arguments, mixed $newTarget, ?Frame $frame): mixed {
            $depth = ++$engine->depth;
            if ($depth > Engine::MAX_DEPTH || --$engine->callBudget < 0) { $engine->guardStack(); }

            PHP;
    }

    private static function locals(string $source): string
    {
        $locals = '';
        foreach (self::LOCALS as $name => $value) {
            if (str_contains($source, "\$$name")) {
                $locals .= "\$$name = $value;\n";
            }
        }

        return $locals;
    }

    private function prologue(): string
    {
        $count = $this->code->registerCount;
        $parameterCount = min($count, $this->code->literal->parameterCount);
        $initial = '';
        for ($register = 0; $register < $count; $register++) {
            $initial .= "\$r$register = " . ($register < $parameterCount ? "\$arguments[$register] ?? null" : $this->literal($this->code->initialRegisters[$register])) . ";\n";
        }
        $restore = $count > 0 ? '[' . $this->allRegisters() . "] = \$frame->registers;\n" : '';

        return "if (\$frame === null) {\n$initial\$scope = \$callee->scope; \$handler = Frame::NO_HANDLER; \$pc = 0;\n"
            . "} else {\n$restore\$scope = \$frame->scope; \$handler = \$frame->handler; \$pc = \$frame->pc;\n}\n";
    }

    private function allRegisters(): string
    {
        return implode(', ', array_map(static fn(int $register) => "\$r$register", range(0, $this->code->registerCount - 1)));
    }

    private function dispatch(): string
    {
        if ($this->entries === []) {
            return '';
        }
        $cases = '';
        foreach (array_keys($this->entries) as $entry) {
            $cases .= "case $entry: goto L$entry;\n";
        }

        return "switch (\$pc) {\n$cases}\n";
    }

    private function protect(string $body): string
    {
        return "while (true) {\ntry {\n$body} catch (JsThrow|GeneratorReturn \$thrown) {\n"
            . "if (\$handler === Frame::NO_HANDLER) { throw \$thrown; }\n"
            . "\$engine->depth = \$depth; \$exception = \$thrown instanceof JsThrow ? \$thrown->value : \$thrown; \$pc = \$handler;\n}\n}\n";
    }

    private function deoptimizationExit(): string
    {
        if (!$this->canDeoptimize) {
            return '';
        }
        $registers = $this->allRegisters();

        return "deoptimize:\n\$state = new Frame(\$callee, \$self, \$arguments, \$newTarget, [$registers], \$scope, \$pc, \$handler);\n"
            . "\$handler = Frame::NO_HANDLER;\n\$engine->depth = \$depth - 1;\nreturn \$engine->deoptimize(\$state);\n";
    }

    private function instructions(): string
    {
        $firstConstant = $this->code->registerCount - count($this->code->constants);
        $constants = [];
        foreach ($this->code->constants as $index => $value) {
            $constants[$firstConstant + $index] = self::typeOf($value);
        }
        $constants = array_filter($constants);
        $this->known = $constants;
        $source = '';
        foreach ($this->code->instructions as $pc => $instruction) {
            if (isset($this->labels[$pc])) {
                $source .= "L$pc:\n";
                $this->known = $constants;
            }
            $source .= $this->instruction($pc, $instruction) . "\n";
        }

        return $source;
    }

    private function instruction(int $pc, array $instruction): string
    {
        [$op, $a, $b, $c, $d] = $instruction;
        if (isset(self::ARITHMETIC[$op])) {
            return $this->arithmetic($pc, $op, $a, $b, $c);
        }
        if (isset(self::BITWISE[$op])) {
            return $this->bitwise($pc, $op, $a, $b, $c);
        }
        if (isset(self::RELATIONAL[$op])) {
            return $this->relational($pc, $op, $a, $b, $c);
        }

        return match ($op) {
            Op::LOAD_CONST => $this->loadConstant($a, $b),
            Op::MOVE => $this->move($a, $b),
            Op::DIV => $this->divide($pc, $a, $b, $c),
            Op::MOD => $this->modulo($pc, $a, $b, $c),
            Op::SHIFT_RIGHT, Op::SHIFT_RIGHT_UNSIGNED => $this->shiftRight($pc, $op, $a, $b, $c),
            Op::STRICT_EQUAL, Op::STRICT_NOT_EQUAL => $this->strictEquality($op, $a, $b, $c),
            Op::EQUAL, Op::NOT_EQUAL => $this->looseEquality($op, $a, $b, $c),
            Op::INCREMENT, Op::DECREMENT => $this->step($pc, $op, $a, $b),
            Op::TO_NUMBER => $this->toNumber($a, $b),
            Op::NOT => $this->assign($a, '!' . $this->condition($b), self::BOOLEAN),
            Op::JUMP_IF_TRUE => "if ({$this->condition($a)}) { goto L$b; }",
            Op::JUMP_IF_FALSE => "if (!{$this->condition($a)}) { goto L$b; }",
            Op::LOAD_SCOPED => $this->assign($a, '$scope' . str_repeat('->parent', $b) . "->slots[$c]"),
            Op::STORE_SCOPED => '$scope' . str_repeat('->parent', $a) . "->slots[$b] = \$r$c;",
            Op::POP_SCOPE => '$scope = $scope' . str_repeat('->parent', $a) . ';',
            Op::GET_NAMED => $this->isCallee($pc, $a) ? $this->getMethod($a, $b, $c) : $this->getNamed($a, $b, $c),
            Op::CALL => $this->call($pc, $a, $b, $c, $d),
            Op::CALL_SPREAD => $this->assign($a, "\$engine->call(\$r$b, \$r$c, \$r{$d}->items, {$this->calleeName($pc)})"),
            Op::CONSTRUCT => $this->assign($a, "\$r$b instanceof ScriptFunction && \$r{$b}->isConstructor() ? \$r{$b}->construct({$this->registerList($c)}, \$r$b) : \$engine->construct(\$r$b, {$this->registerList($c)}, {$this->calleeName($pc)})"),
            Op::CONSTRUCT_SPREAD => $this->assign($a, "\$engine->construct(\$r$b, \$r{$c}->items, {$this->calleeName($pc)})"),
            Op::NEW_LITERAL => $this->newLiteral($a, $b, $c),
            Op::NEW_CLASS => $this->newClass($a, $b, $c, $d),
            default => $this->template($op, ['a' => $a, 'b' => $b, 'c' => $c, 'd' => $d]),
        };
    }

    private function template(int $op, array $operands): string
    {
        $template = self::TEMPLATES[$op];
        if (str_contains($template, '{a} = ')) {
            unset($this->known[$operands['a']]);
        }

        return preg_replace_callback('/\{([a-d])\}|([#@])([a-d])/', fn(array $match) => match ($match[2] ?? '') {
            '#' => $this->literal($operands[$match[3]]),
            '@' => $this->registerList($operands[$match[3]]),
            default => $operands[$match[1]] === null ? 'null' : "\$r{$operands[$match[1]]}",
        }, $template);
    }

    private function literal(mixed $value): string
    {
        return is_float($value) && !is_finite($value) ? (is_nan($value) ? 'NAN' : ($value > 0 ? 'INF' : '-INF')) : var_export($value, true);
    }

    /** @param list<int> $registers */
    private function registerList(array $registers): string
    {
        return '[' . implode(', ', array_map(static fn(int $register) => "\$r$register", $registers)) . ']';
    }

    private function calleeName(int $pc): string
    {
        return $this->literal($this->code->calleeNames[$pc]);
    }

    private function assign(int $target, string $expression, ?string $type = null): string
    {
        $this->learn($target, $type);

        return "\$r$target = $expression;";
    }

    private function learn(int $register, ?string $type): void
    {
        unset($this->known[$register]);
        if ($type !== null) {
            $this->known[$register] = $type;
        }
    }

    private function knows(int $register, string $type): bool
    {
        $known = $this->known[$register] ?? null;

        return $known === $type || ($type === self::NUMBER && $known === self::INTEGER);
    }

    private function guard(int $pc, string $type, int ...$registers): string
    {
        $failures = [];
        foreach (array_unique($registers) as $register) {
            if ($this->knows($register, $type)) {
                continue;
            }
            $failures[] = match ($type) {
                self::INTEGER => "!is_int(\$r$register)",
                self::STRING => "!is_string(\$r$register)",
                self::NUMBER => "!is_int(\$r$register) && !is_float(\$r$register)",
            };
            $this->known[$register] = $type;
        }
        if ($failures === []) {
            return '';
        }
        $this->canDeoptimize = true;

        return 'if (' . implode(' || ', $failures) . ") { \$pc = $pc; goto deoptimize; }\n";
    }

    private function speculation(int $pc): ?string
    {
        return match ($this->code->feedback[$pc]) {
            Feedback::INTEGER => self::INTEGER,
            Feedback::NUMBER, Feedback::INTEGER | Feedback::NUMBER => self::NUMBER,
            Feedback::STRING => self::STRING,
            default => null,
        };
    }

    private function numericResult(int $pc, string $type): ?string
    {
        return $this->speculation($pc) === null ? null : $type;
    }

    private function condition(int $register): string
    {
        return $this->knows($register, self::BOOLEAN) ? "\$r$register" : "(\$r$register === true || (\$r$register !== false && \$r$register !== null && (\$r$register instanceof JsObject || Conversions::truthy(\$r$register))))";
    }

    private function loadConstant(int $target, mixed $value): string
    {
        return $this->assign($target, $this->literal($value), self::typeOf($value));
    }

    private static function typeOf(mixed $value): ?string
    {
        return match (true) {
            is_int($value) => self::INTEGER,
            is_float($value) => self::NUMBER,
            is_string($value) => self::STRING,
            is_bool($value) => self::BOOLEAN,
            $value === null, $value === JsNull::Null => self::NULLISH,
            default => null,
        };
    }

    private function move(int $target, int $source): string
    {
        return $this->assign($target, "\$r$source", $this->known[$source] ?? null);
    }

    private function arithmetic(int $pc, int $op, int $target, int $left, int $right): string
    {
        [$operator, $method] = self::ARITHMETIC[$op];
        $type = $this->speculation($pc);
        if ($type === self::STRING && $op === Op::ADD) {
            return $this->concatenate($pc, $target, $left, $right);
        }
        if ($type === null || $type === self::STRING) {
            return $this->assign($target, "\$operators->$method(\$r$left, \$r$right)", $type === null || $op === Op::ADD ? null : self::NUMBER);
        }
        $guard = $this->guard($pc, $type, $left, $right);
        $negativeZero = $op === Op::MUL ? "if (\$t === 0 && (\$r$left < 0 || \$r$right < 0)) { \$t = -0.0; }\n" : '';

        return "$guard\$t = \$r$left $operator \$r$right;\n$negativeZero{$this->clamp('$t')}\n" . $this->assign($target, '$t', self::NUMBER);
    }

    private function clamp(string $variable): string
    {
        $limit = Conversions::MAX_SAFE_INTEGER;

        return "if (($variable > $limit || $variable < -$limit) && is_int($variable)) { $variable = (float) $variable; }";
    }

    private function concatenate(int $pc, int $target, int $left, int $right): string
    {
        $guard = $this->guard($pc, self::STRING, $left, $right);
        if ($target === $left) {
            return "$guard\$r$target .= \$r$right;";
        }

        return $guard . $this->assign($target, "\$r$left . \$r$right", self::STRING);
    }

    private function divide(int $pc, int $target, int $left, int $right): string
    {
        $type = $this->speculation($pc);
        if ($type === null || $type === self::STRING) {
            return $this->assign($target, "\$operators->divide(\$r$left, \$r$right)", $type === null ? null : self::NUMBER);
        }
        $guard = $this->guard($pc, $type, $left, $right);

        return $guard . $this->assign($target, "\$r$left != 0 && \$r$right != 0 ? \$r$left / \$r$right : \$operators->divide(\$r$left, \$r$right)", self::NUMBER);
    }

    private function modulo(int $pc, int $target, int $left, int $right): string
    {
        if ($this->speculation($pc) !== self::INTEGER) {
            return $this->assign($target, "\$operators->modulo(\$r$left, \$r$right)", $this->numericResult($pc, self::NUMBER));
        }
        $guard = $this->guard($pc, self::INTEGER, $left, $right);

        return $guard . $this->assign($target, "\$r$left >= 0 && \$r$right > 0 ? \$r$left % \$r$right : \$operators->modulo(\$r$left, \$r$right)", self::NUMBER);
    }

    private function bitwise(int $pc, int $op, int $target, int $left, int $right): string
    {
        [$expression, $method] = self::BITWISE[$op];
        if ($this->speculation($pc) !== self::INTEGER) {
            return $this->assign($target, "\$operators->$method(\$r$left, \$r$right)", $this->numericResult($pc, self::INTEGER));
        }
        $guard = $this->guard($pc, self::INTEGER, $left, $right);

        return $guard . $this->assign($target, $this->toInt32(sprintf($expression, "\$r$left", "\$r$right")), self::INTEGER);
    }

    private function shiftRight(int $pc, int $op, int $target, int $left, int $right): string
    {
        $isUnsigned = $op === Op::SHIFT_RIGHT_UNSIGNED;
        if ($this->speculation($pc) !== self::INTEGER) {
            $method = $isUnsigned ? 'shiftRightUnsigned' : 'shiftRight';
            return $this->assign($target, "\$operators->$method(\$r$left, \$r$right)", $this->numericResult($pc, self::INTEGER));
        }
        $guard = $this->guard($pc, self::INTEGER, $left, $right);
        $value = $isUnsigned ? "(\$r$left & 0xFFFFFFFF)" : '(' . $this->toInt32("\$r$left") . ')';

        return $guard . $this->assign($target, "$value >> (\$r$right & 31)", self::INTEGER);
    }

    private function toInt32(string $expression): string
    {
        return "((($expression) & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000";
    }

    private function relational(int $pc, int $op, int $target, int $left, int $right): string
    {
        [$operator, $method, $isSwapped] = self::RELATIONAL[$op];
        $type = $this->speculation($pc);
        if ($type === self::INTEGER || $type === self::NUMBER) {
            return $this->guard($pc, $type, $left, $right) . $this->assign($target, "\$r$left $operator \$r$right", self::BOOLEAN);
        }
        [$first, $second] = $isSwapped ? [$right, $left] : [$left, $right];

        return $this->assign($target, "\$operators->$method(\$r$first, \$r$second)", self::BOOLEAN);
    }

    private function strictEquality(int $op, int $target, int $left, int $right): string
    {
        $isExact = ($this->knows($left, self::INTEGER) && $this->knows($right, self::INTEGER)) || $this->isIdentityComparable($left) || $this->isIdentityComparable($right);
        $equal = $isExact
            ? "\$r$left === \$r$right"
            : "(\$r$left === \$r$right || ((is_float(\$r$left) || is_float(\$r$right) || \$r$left instanceof JsBigInt) && \$operators->strictEquals(\$r$left, \$r$right)))";

        return $this->assign($target, $op === Op::STRICT_EQUAL ? $equal : "!($equal)", self::BOOLEAN);
    }

    private function isIdentityComparable(int $register): bool
    {
        return in_array($this->known[$register] ?? null, [self::STRING, self::BOOLEAN, self::NULLISH], true);
    }

    private function looseEquality(int $op, int $target, int $left, int $right): string
    {
        $negation = $op === Op::EQUAL ? '' : '!';
        $other = $this->knows($right, self::NULLISH) ? $left : ($this->knows($left, self::NULLISH) ? $right : null);
        $equal = $other === null ? "\$operators->looseEquals(\$r$left, \$r$right)" : "(\$r$other === null || \$r$other === JsNull::Null)";

        return $this->assign($target, $negation . $equal, self::BOOLEAN);
    }

    private function step(int $pc, int $op, int $target, int $source): string
    {
        $isIncrement = $op === Op::INCREMENT;
        $type = $this->speculation($pc);
        if ($type === null || $type === self::STRING) {
            $method = $isIncrement ? 'increment' : 'decrement';
            return $this->assign($target, "\$operators->$method(\$r$source)", $this->numericResult($pc, self::NUMBER));
        }
        $guard = $this->guard($pc, $type, $source);
        $operator = $isIncrement ? '+' : '-';

        return "$guard\$t = \$r$source $operator 1;\n{$this->clamp('$t')}\n" . $this->assign($target, '$t', self::NUMBER);
    }

    private function toNumber(int $target, int $source): string
    {
        if ($this->knows($source, self::NUMBER)) {
            return $this->move($target, $source);
        }

        return $this->assign($target, "is_int(\$r$source) ? \$r$source : \$engine->conversions->toNumeric(\$r$source)");
    }

    private function getNamed(int $target, int $object, string $key): string
    {
        $literal = $this->literal($key);
        if ($key === 'length') {
            return $this->assign($target, "\$r$object instanceof JsArray ? count(\$r{$object}->items) : (is_string(\$r$object) ? Strings::length(\$r$object) : \$properties->getNamed(\$r$object, 'length'))");
        }

        return $this->assign($target, "\$r$object instanceof JsObject ? \$r{$object}->properties[$literal] ?? \$r{$object}->get($literal) : \$properties->getNamed(\$r$object, $literal)");
    }

    private function isCallee(int $pc, int $register): bool
    {
        foreach (array_slice($this->code->instructions, $pc + 1, self::CALLEE_LOOKAHEAD) as $instruction) {
            if ($instruction[0] === Op::CALL && $instruction[2] === $register) {
                return true;
            }
        }

        return false;
    }

    private function getMethod(int $target, int $object, string|int $key): string
    {
        if (is_int($key) || in_array($key, ['length', 'name', 'prototype'], true)) {
            return $this->getNamed($target, $object, $key);
        }
        $literal = $this->literal($key);
        $this->learn($target, null);

        return <<<PHP
            if (\$r$object instanceof JsObject) {
            if (isset(\$r{$object}->properties[$literal])) { \$r$target = \$r{$object}->properties[$literal]; }
            elseif (isset(\$r{$object}->prototype->properties[$literal]) && (\$r$object::class === JsObject::class || \$r$object::class === JsArray::class) && !isset(\$r{$object}->accessors[$literal]) && !array_key_exists($literal, \$r{$object}->properties)) { \$r$target = \$r{$object}->prototype->properties[$literal]; }
            else { \$r$target = \$r{$object}->get($literal); }
            } else { \$r$target = is_string(\$r$object) ? \$stringPrototype->properties[$literal] ?? \$properties->getNamed(\$r$object, $literal) : \$properties->getNamed(\$r$object, $literal); }
            PHP;
    }

    private function call(int $pc, int $target, int $function, int $receiver, array $arguments): string
    {
        $list = $this->registerList($arguments);

        return $this->assign($target, "\$r$function instanceof ScriptFunction && (\$entry = \$r{$function}->code->directEntry) !== null"
            . " ? \$entry(\$engine, \$r$function, \$r$receiver, $list, null, null)"
            . " : (\$r$function instanceof JsFunction ? \$r{$function}->call(\$r$receiver, $list) : \$engine->call(\$r$function, \$r$receiver, $list, {$this->calleeName($pc)}))");
    }

    /**
     * @param list<string|int> $keys
     * @param list<int> $registers
     */
    private function newLiteral(int $target, array $keys, array $registers): string
    {
        $fields = array_map(fn(string|int $key, int $register) => "{$this->literal($key)} => \$r$register", $keys, $registers);

        return $this->assign($target, '$engine->newObject([' . implode(', ', $fields) . '])');
    }

    private function newClass(int $target, int $index, ?int $superclass, array $fields): string
    {
        $hasSuperclass = $superclass !== null;
        $value = $hasSuperclass ? "\$r$superclass" : 'null';

        return $this->assign($target, "\$runtime->newClass(\$code, $index, \$scope, {$this->literal($hasSuperclass)}, $value, {$this->literal($fields)})");
    }
}
