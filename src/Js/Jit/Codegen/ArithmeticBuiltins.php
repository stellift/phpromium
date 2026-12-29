<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Closure;

final class ArithmeticBuiltins
{
    private const SIGN_BIT = PHP_INT_MIN;
    private const ONE = 0x3FF0_0000_0000_0000;

    private readonly StringBuiltins $strings;

    public function __construct(private readonly HeapAssembler $masm)
    {
        $this->strings = new StringBuiltins($masm);
    }

    public function generate(): void
    {
        $masm = $this->masm;
        $this->strings->generate();
        $masm->define(Builtin::Add, $this->generateAdd(...));
        $masm->define(Builtin::Subtract, fn() => $this->generateFloat64Operation($masm->subsd(...)));
        $masm->define(Builtin::Multiply, fn() => $this->generateFloat64Operation($masm->mulsd(...)));
        $masm->define(Builtin::Divide, fn() => $this->generateFloat64Operation($masm->divsd(...)));
        $masm->define(Builtin::Modulo, $this->generateModulo(...));
        $masm->define(Builtin::BitAnd, fn() => $this->generateInt32Operation($masm->andl(...)));
        $masm->define(Builtin::BitOr, fn() => $this->generateInt32Operation($masm->orl(...)));
        $masm->define(Builtin::BitXor, fn() => $this->generateInt32Operation($masm->xorl(...)));
        $masm->define(Builtin::ShiftLeft, fn() => $this->generateInt32Operation(static fn(Register $value) => $masm->shll($value)));
        $masm->define(Builtin::ShiftRight, fn() => $this->generateInt32Operation(static fn(Register $value) => $masm->sarl($value)));
        $masm->define(Builtin::ShiftRightUnsigned, $this->generateShiftRightUnsigned(...));
        $masm->define(Builtin::BitNot, $this->generateBitNot(...));
        $masm->define(Builtin::Less, fn() => $this->generateComparison(Condition::Above, true));
        $masm->define(Builtin::LessOrEqual, fn() => $this->generateComparison(Condition::AboveEqual, true));
        $masm->define(Builtin::Greater, fn() => $this->generateComparison(Condition::Above, false));
        $masm->define(Builtin::GreaterOrEqual, fn() => $this->generateComparison(Condition::AboveEqual, false));
        $masm->define(Builtin::Increment, fn() => $this->generateIncrement($masm->addsd(...)));
        $masm->define(Builtin::Decrement, fn() => $this->generateIncrement($masm->subsd(...)));
        $masm->define(Builtin::Negate, $this->generateNegate(...));
        $masm->define(Builtin::TypeOf, $this->generateTypeOf(...));
    }

    private function generateAdd(HeapAssembler $masm): void
    {
        $isNotNumeric = new Label();
        $masm->loadCheckedNumber(DoubleRegister::XMM0, Register::RDI, $isNotNumeric);
        $masm->loadCheckedNumber(DoubleRegister::XMM1, Register::RSI, $isNotNumeric);
        $masm->addsd(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->returnNumber();
        $masm->bind($isNotNumeric);
        $masm->jmp($this->strings->add);
    }

    /** @param Closure(DoubleRegister, DoubleRegister): void $operation */
    private function generateFloat64Operation(Closure $operation): void
    {
        $this->loadFloat64Operands();
        $operation(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $this->masm->returnNumber();
    }

    private function loadFloat64Operands(): void
    {
        $this->masm->loadCheckedNumber(DoubleRegister::XMM0, Register::RDI, $this->masm->slow);
        $this->masm->loadCheckedNumber(DoubleRegister::XMM1, Register::RSI, $this->masm->slow);
    }

    private function generateModulo(HeapAssembler $masm): void
    {
        $masm->jumpIfNotSmi(Register::RDI, $masm->slow);
        $masm->jumpIfNotSmi(Register::RSI, $masm->slow);
        $masm->movl(Register::RAX, Register::RDI);
        $masm->movl(Register::RCX, Register::RSI);
        $masm->testl(Register::RAX, Register::RAX);
        $masm->j(Condition::Negative, $masm->slow);
        $masm->cmpl(Register::RCX, 0);
        $masm->j(Condition::LessEqual, $masm->slow);
        $masm->cdq();
        $masm->idivl(Register::RCX);
        $masm->movl(Register::RAX, Register::RDX);
        $masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
    }

    /** @param Closure(Register, Register): void $operation */
    private function generateInt32Operation(Closure $operation): void
    {
        $this->loadTruncated(Register::RCX, Register::RSI);
        $this->loadTruncated(Register::RAX, Register::RDI);
        $operation(Register::RAX, Register::RCX);
        $this->masm->movl(Register::RAX, Register::RAX);
        $this->masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
    }

    private function loadTruncated(Register $target, Register $value): void
    {
        $masm = $this->masm;
        [$isNotSmi, $isDouble, $done] = array_map(static fn() => new Label(), range(0, 2));
        $masm->jumpIfNotSmi($value, $isNotSmi);
        $masm->movl($target, $value);
        $masm->jmp($done);
        $masm->bind($isNotSmi);
        $masm->jumpIfNumber($value, $isDouble);
        $masm->jmp($masm->slow);
        $masm->bind($isDouble);
        $masm->movqToDouble(DoubleRegister::XMM0, $value);
        $masm->cvttsd2siq($target, DoubleRegister::XMM0);
        $masm->cmpq($target, 1);
        $masm->j(Condition::Overflow, $masm->slow);
        $masm->bind($done);
    }

    private function generateShiftRightUnsigned(HeapAssembler $masm): void
    {
        $this->loadTruncated(Register::RCX, Register::RSI);
        $this->loadTruncated(Register::RAX, Register::RDI);
        $masm->shrl(Register::RAX);
        $masm->movl(Register::RAX, Register::RAX);
        $masm->xorpd(DoubleRegister::XMM0, DoubleRegister::XMM0);
        $masm->cvtqsi2sd(DoubleRegister::XMM0, Register::RAX);
        $masm->returnNumber();
    }

    private function generateBitNot(HeapAssembler $masm): void
    {
        $this->loadTruncated(Register::RAX, Register::RDI);
        $masm->notl(Register::RAX);
        $masm->movl(Register::RAX, Register::RAX);
        $masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
    }

    private function generateComparison(Condition $condition, bool $isSwapped): void
    {
        $masm = $this->masm;
        $isFalse = new Label();
        $this->loadFloat64Operands();
        [$left, $right] = $isSwapped ? [DoubleRegister::XMM1, DoubleRegister::XMM0] : [DoubleRegister::XMM0, DoubleRegister::XMM1];
        $masm->ucomisd($left, $right);
        $masm->j($condition->negate(), $isFalse);
        $masm->returnConstant(TaggedValue::TRUE);
        $masm->bind($isFalse);
        $masm->returnConstant(TaggedValue::FALSE);
    }

    /** @param Closure(DoubleRegister, DoubleRegister): void $operation */
    private function generateIncrement(Closure $operation): void
    {
        $masm = $this->masm;
        $masm->loadCheckedNumber(DoubleRegister::XMM0, Register::RDI, $masm->slow);
        $masm->movq(Register::RAX, self::ONE);
        $masm->movqToDouble(DoubleRegister::XMM1, Register::RAX);
        $operation(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->returnNumber();
    }

    private function generateNegate(HeapAssembler $masm): void
    {
        $masm->loadCheckedNumber(DoubleRegister::XMM0, Register::RDI, $masm->slow);
        $masm->movqFromDouble(Register::RAX, DoubleRegister::XMM0);
        $masm->movq(Register::RCX, self::SIGN_BIT);
        $masm->xorq(Register::RAX, Register::RCX);
        $masm->movqToDouble(DoubleRegister::XMM0, Register::RAX);
        $masm->returnNumber();
    }

    private function generateTypeOf(HeapAssembler $masm): void
    {
        [$isNumber, $isString, $isObject, $isUndefined, $isFunction, $isBoolean] = array_map(static fn() => new Label(), range(0, 5));
        $masm->jumpIfNumber(Register::RDI, $isNumber);
        $masm->loadTag(Register::RDI);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $isObject);
        foreach ([[TaggedValue::UNDEFINED, $isUndefined], [TaggedValue::TRUE, $isBoolean], [TaggedValue::FALSE, $isBoolean]] as [$bits, $label]) {
            $masm->movq(Register::RAX, $bits);
            $masm->cmpq(Register::RDI, Register::RAX);
            $masm->j(Condition::Equal, $label);
        }
        $masm->jmp($masm->slow);
        $masm->bind($isObject);
        $masm->untag(Register::R14, Register::RDI);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::JS_OBJECT, $masm->slow);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_TRUTHY, $masm->slow);
        $masm->jumpIfKind(Register::R15, ClassTable::IS_FUNCTION, $isFunction);
        $this->returnString(IsolateData::TYPE_OBJECT);
        foreach ([
            [$isNumber, IsolateData::TYPE_NUMBER], [$isString, IsolateData::TYPE_STRING], [$isUndefined, IsolateData::TYPE_UNDEFINED],
            [$isFunction, IsolateData::TYPE_FUNCTION], [$isBoolean, IsolateData::TYPE_BOOLEAN],
        ] as [$label, $field]) {
            $masm->bind($label);
            $this->returnString($field);
        }
    }

    private function returnString(int $field): void
    {
        $this->masm->movq(Register::RAX, IsolateData::field($field));
        $this->masm->returnTagged(Register::RAX, TaggedValue::STRING_TAG);
    }
}
