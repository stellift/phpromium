<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Closure;
use Phpromium\Js\Jit\Zend\ZendLayout;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\NativeFunction;

final class FunctionBuiltins
{
    private const SELF = 2 * IsolateData::WORD;
    private const FIRST_ARGUMENT = 3 * IsolateData::WORD;
    private const SECOND_ARGUMENT = 4 * IsolateData::WORD;
    private const ABSOLUTE_MASK = PHP_INT_MAX;
    private const ONE = 0x3FF0_0000_0000_0000;

    /** @var array<string,int> */
    public private(set) array $offsets = [];

    public function __construct(private readonly HeapAssembler $masm) {}

    public function generate(): void
    {
        $this->define('String.prototype.charCodeAt', $this->generateCharCodeAt(...));
        $this->define('String.prototype.charAt', $this->generateCharAt(...));
        $this->define('String.fromCharCode', $this->generateFromCharCode(...));
        $this->define('Math.floor', fn() => $this->generateRounding(Condition::Above, $this->masm->subsd(...)));
        $this->define('Math.ceil', fn() => $this->generateRounding(Condition::Below, $this->masm->addsd(...)));
        $this->define('Math.abs', $this->generateAbs(...));
        $this->define('Math.sqrt', $this->generateSqrt(...));
        $this->define('Math.max', fn() => $this->generateExtreme(Condition::Above));
        $this->define('Math.min', fn() => $this->generateExtreme(Condition::Below));
        $this->define('Math.random', $this->generateRandom(...));
        $this->define('Math.imul', $this->generateImul(...));
        $this->define('Array.prototype.push', $this->generatePush(...));
        $this->define('Object.prototype.hasOwnProperty', $this->generateHasOwnProperty(...));
        $this->define('callReplacement', fn() => $this->generateCallReplacement(1));
        $this->define('callReplacementWithInitial', fn() => $this->generateCallReplacement(2));
        $this->define('Function.prototype.call', $this->generateCall(...));
    }

    /** @param Closure(HeapAssembler): void $generate */
    private function define(string $path, Closure $generate): void
    {
        $this->masm->align(16);
        $this->offsets[$path] = $this->masm->pcOffset();
        $generate($this->masm);
    }

    private function loadString(): void
    {
        $masm = $this->masm;
        $masm->testl(Register::RAX, Register::RAX);
        $masm->j(Condition::Equal, $masm->callSlow);
        $masm->movl(Register::R12, Register::RAX);
        $masm->movq(Register::RDI, new Operand(Register::RSP, self::SELF));
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::STRING_TAG_SHORT, $masm->callSlow);
        $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->jumpIfNotSmi(Register::RSI, $masm->callSlow);
        $masm->untag(Register::R14, Register::RDI);
    }

    private function loadCharacter(Label $isOutside): void
    {
        $masm = $this->masm;
        $isAscii = new Label();
        $this->loadString();
        $masm->call($masm->compareWithAscii);
        $masm->j(Condition::Equal, $isAscii);
        $masm->movl(Register::RAX, Register::R12);
        $masm->jmp($masm->callSlow);
        $masm->bind($isAscii);
        $masm->movl(Register::RCX, Register::RSI);
        $masm->cmpq(Register::RCX, new Operand(Register::R14, ZendLayout::STRING_LENGTH));
        $masm->j(Condition::AboveEqual, $isOutside);
        $masm->addq(Register::RCX, Register::R14);
        $masm->movzbl(Register::RAX, new Operand(Register::RCX, ZendLayout::STRING_BYTES));
    }

    private function generateCharCodeAt(HeapAssembler $masm): void
    {
        $isOutside = new Label();
        $this->loadCharacter($isOutside);
        $masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
        $masm->bind($isOutside);
        $masm->returnConstant(TaggedValue::CANONICAL_NAN);
    }

    private function generateCharAt(HeapAssembler $masm): void
    {
        $isOutside = new Label();
        $this->loadCharacter($isOutside);
        $this->returnCharacter();
        $masm->bind($isOutside);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::EMPTY_STRING));
        $masm->returnTagged(Register::RAX, TaggedValue::STRING_TAG);
    }

    private function returnCharacter(): void
    {
        $masm = $this->masm;
        $masm->shlq(Register::RAX, 3);
        $masm->addq(Register::RAX, IsolateData::field(IsolateData::CHARACTERS));
        $masm->movq(Register::RAX, new Operand(Register::RAX));
        $masm->returnTagged(Register::RAX, TaggedValue::STRING_TAG);
    }

    private function generateFromCharCode(HeapAssembler $masm): void
    {
        $masm->cmpl(Register::RAX, 1);
        $masm->j(Condition::NotEqual, $masm->callSlow);
        $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->jumpIfNotSmi(Register::RSI, $masm->callSlow);
        $masm->cmpl(Register::RSI, 0x80);
        $masm->j(Condition::AboveEqual, $masm->callSlow);
        $masm->movl(Register::RAX, Register::RSI);
        $this->returnCharacter();
    }

    private function loadNumbers(int $count): void
    {
        $masm = $this->masm;
        $masm->cmpl(Register::RAX, $count);
        $masm->j(Condition::Less, $masm->callSlow);
        foreach ([DoubleRegister::XMM0, DoubleRegister::XMM1] as $index => $register) {
            if ($index < $count) {
                $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT + $index * IsolateData::WORD));
                $masm->loadCheckedNumber($register, Register::RSI, $masm->callSlow);
            }
        }
    }

    /** @param Closure(DoubleRegister, DoubleRegister): void $adjust */
    private function generateRounding(Condition $needsAdjustment, Closure $adjust): void
    {
        $masm = $this->masm;
        [$value, $rounded, $one] = [DoubleRegister::XMM0, DoubleRegister::XMM1, DoubleRegister::XMM2];
        [$isExact, $isRounded] = [new Label(), new Label()];
        $this->loadNumbers(1);
        $masm->cvttsd2siq(Register::RCX, $value);
        $masm->cmpq(Register::RCX, 1);
        $masm->j(Condition::Overflow, $masm->callSlow);
        $masm->xorpd($rounded, $rounded);
        $masm->cvtqsi2sd($rounded, Register::RCX);
        $masm->ucomisd($rounded, $value);
        $masm->j(Condition::Equal, $isExact);
        $masm->j($needsAdjustment->negate(), $isRounded);
        $masm->movq(Register::RCX, self::ONE);
        $masm->movqToDouble($one, Register::RCX);
        $adjust($rounded, $one);
        $masm->bind($isRounded);
        $masm->xorpd($one, $one);
        $masm->ucomisd($value, $one);
        $masm->movsd($value, $rounded);
        $masm->j(Condition::AboveEqual, $isExact);
        $masm->ucomisd($rounded, $one);
        $masm->j(Condition::Equal, $masm->callSlow);
        $masm->bind($isExact);
        $masm->returnNumber();
    }

    private function generateAbs(HeapAssembler $masm): void
    {
        $this->loadNumbers(1);
        $masm->movqFromDouble(Register::RAX, DoubleRegister::XMM0);
        $masm->movq(Register::RCX, self::ABSOLUTE_MASK);
        $masm->andq(Register::RAX, Register::RCX);
        $masm->movqToDouble(DoubleRegister::XMM0, Register::RAX);
        $masm->returnNumber();
    }

    private function generateSqrt(HeapAssembler $masm): void
    {
        $this->loadNumbers(1);
        $masm->sqrtsd(DoubleRegister::XMM0, DoubleRegister::XMM0);
        $masm->returnNumber();
    }

    private function generateExtreme(Condition $keepsFirst): void
    {
        $masm = $this->masm;
        [$isFirst, $isEqual] = [new Label(), new Label()];
        $masm->cmpl(Register::RAX, 2);
        $masm->j(Condition::NotEqual, $masm->callSlow);
        $this->loadNumbers(2);
        $masm->ucomisd(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->j(Condition::ParityEven, $masm->callSlow);
        $masm->j($keepsFirst, $isFirst);
        $masm->j(Condition::Equal, $isEqual);
        $masm->movsd(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->bind($isFirst);
        $masm->returnNumber();
        $masm->bind($isEqual);
        $masm->movqFromDouble(Register::RCX, DoubleRegister::XMM0);
        $masm->movqFromDouble(Register::RDX, DoubleRegister::XMM1);
        $masm->cmpq(Register::RCX, Register::RDX);
        $masm->j(Condition::Equal, $isFirst);
        $masm->jmp($masm->callSlow);
    }

    private function generateRandom(HeapAssembler $masm): void
    {
        [$first, $second] = [Register::RAX, Register::RCX];
        $masm->movq($first, IsolateData::field(IsolateData::RANDOM_STATE_0));
        $masm->movq($second, IsolateData::field(IsolateData::RANDOM_STATE_1));
        $masm->movq(IsolateData::field(IsolateData::RANDOM_STATE_0), $second);
        foreach ([[$first, 23, true], [$first, 17, false]] as [$value, $count, $isLeft]) {
            $masm->movq(Register::R10, $value);
            $isLeft ? $masm->shlq(Register::R10, $count) : $masm->shrq(Register::R10, $count);
            $masm->xorq($value, Register::R10);
        }
        $masm->xorq($first, $second);
        $masm->shrq($second, 26);
        $masm->xorq($first, $second);
        $masm->movq(IsolateData::field(IsolateData::RANDOM_STATE_1), $first);
        $masm->shrq($first, 12);
        $masm->movq($second, self::ONE);
        $masm->orq($first, $second);
        $masm->movqToDouble(DoubleRegister::XMM0, $first);
        $masm->movqToDouble(DoubleRegister::XMM1, $second);
        $masm->subsd(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->returnNumber();
    }

    private function generateImul(HeapAssembler $masm): void
    {
        $masm->cmpl(Register::RAX, 2);
        $masm->j(Condition::Less, $masm->callSlow);
        $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->movq(Register::RDX, new Operand(Register::RSP, self::SECOND_ARGUMENT));
        $masm->jumpIfNotSmi(Register::RSI, $masm->callSlow);
        $masm->jumpIfNotSmi(Register::RDX, $masm->callSlow);
        $masm->movl(Register::RAX, Register::RSI);
        $masm->imull(Register::RAX, Register::RDX);
        $masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
    }

    private function loadObject(): void
    {
        $masm = $this->masm;
        $masm->cmpl(Register::RAX, 1);
        $masm->j(Condition::NotEqual, $masm->callSlow);
        $masm->movq(Register::RDI, new Operand(Register::RSP, self::SELF));
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $masm->callSlow);
        $masm->untag(Register::R14, Register::RDI);
    }

    private function generatePush(HeapAssembler $masm): void
    {
        $fail = new Label();
        $this->loadObject();
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_ARRAY, $fail);
        $masm->movq(Register::RDX, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->call($masm->appendElement);
        $masm->j(Condition::Below, $fail);
        $masm->ret();
        $masm->bind($fail);
        $masm->movl(Register::RAX, 1);
        $masm->jmp($masm->callSlow);
    }

    private function generateCallReplacement(int $maxCount): void
    {
        $masm = $this->masm;
        $fail = new Label();
        $masm->testl(Register::RAX, Register::RAX);
        $masm->j(Condition::Equal, $masm->callSlow);
        $masm->cmpl(Register::RAX, $maxCount);
        $masm->j(Condition::Above, $masm->callSlow);
        $masm->movl(Register::R12, Register::RAX);
        $masm->movq(Register::R14, new Operand(Register::RSP, self::SELF));
        $masm->jumpIfNotTag(Register::R14, TaggedValue::OBJECT_TAG_SHORT, $masm->callSlow);
        $masm->untag(Register::R14, Register::R14);
        $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::OBJECT_TAG_SHORT, $masm->callSlow);
        $masm->untag(Register::RSI, Register::RSI);
        $masm->movq(Register::R10, new Operand(Register::RSI, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::R10, IsolateData::field(IsolateData::SCRIPT_FUNCTION_CLASS));
        $masm->j(Condition::NotEqual, $masm->callSlow);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_ARRAY, $fail);
        $masm->movq(Register::R10, $masm->slot(Register::R14, JsObject::class, 'prototype'));
        $masm->cmpq(Register::R10, IsolateData::field(IsolateData::ARRAY_PROTOTYPE));
        $masm->j(Condition::NotEqual, $fail);
        $masm->movq(Register::RDI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->untag(Register::RDI, Register::RDI);
        $masm->movq(Register::RCX, $masm->slot(Register::RDI, NativeFunction::class, 'replacement'));
        $masm->movq(Register::R10, TaggedValue::OBJECT_TAG);
        $masm->orq(Register::RCX, Register::R10);
        $masm->movq(new Operand(Register::RSP, IsolateData::WORD), Register::RCX);
        $masm->movl(Register::RAX, Register::R12);
        $masm->jmp($masm->callFunction);
        $masm->bind($fail);
        $masm->movl(Register::RAX, Register::R12);
        $masm->jmp($masm->callSlow);
    }

    private function generateHasOwnProperty(HeapAssembler $masm): void
    {
        [$isMissing, $fail, $hasHash] = array_map(static fn() => new Label(), range(0, 2));
        $this->loadObject();
        $masm->movq(Register::R10, new Operand(Register::R14, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::R10, IsolateData::field(IsolateData::JS_OBJECT_CLASS));
        $masm->j(Condition::NotEqual, $masm->callSlow);
        $masm->movq(Register::RSI, new Operand(Register::RSP, self::FIRST_ARGUMENT));
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::STRING_TAG_SHORT, $masm->callSlow);
        $masm->untag(Register::R9, Register::RSI);
        $masm->cmpq(new Operand(Register::R9, ZendLayout::STRING_HASH), 0);
        $masm->j(Condition::NotEqual, $hasHash);
        $masm->call($masm->computeHash);
        $masm->bind($hasHash);
        $masm->movl(Register::RAX, 1);
        $masm->movzbl(Register::RCX, new Operand(Register::R9, ZendLayout::STRING_BYTES));
        $masm->cmpl(Register::RCX, ord('9'));
        $masm->j(Condition::BelowEqual, $masm->callSlow);
        $masm->loadArray(Register::R8, Register::R14, JsObject::class, 'accessors');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::NotEqual, $fail);
        $masm->loadArray(Register::R8, Register::R14, JsObject::class, 'properties');
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $isMissing);
        $masm->returnConstant(TaggedValue::TRUE);
        $masm->bind($isMissing);
        $masm->returnConstant(TaggedValue::FALSE);
        $masm->bind($fail);
        $masm->movl(Register::RAX, 1);
        $masm->jmp($masm->callSlow);
    }

    private function generateCall(HeapAssembler $masm): void
    {
        $copy = new Label();
        $masm->testl(Register::RAX, Register::RAX);
        $masm->j(Condition::Equal, $masm->callSlow);
        $masm->pushq(Register::RBP);
        $masm->movq(Register::RBP, Register::RSP);
        $masm->movl(Register::RCX, Register::RAX);
        $masm->shlq(Register::RCX, 3);
        $masm->leaq(Register::RDI, new Operand(Register::RBP, 3 * IsolateData::WORD));
        $masm->addq(Register::RDI, Register::RCX);
        $masm->leaq(Register::RCX, new Operand(Register::RAX, 1));
        $masm->bind($copy);
        $masm->pushq(new Operand(Register::RDI));
        $masm->subq(Register::RDI, IsolateData::WORD);
        $masm->subl(Register::RCX, 1);
        $masm->j(Condition::NotEqual, $copy);
        $masm->subl(Register::RAX, 1);
        $masm->call($masm->callFunction);
        $masm->recordAdaptorReturn();
        $masm->movq(Register::RSP, Register::RBP);
        $masm->popq(Register::RBP);
        $masm->ret();
    }
}
