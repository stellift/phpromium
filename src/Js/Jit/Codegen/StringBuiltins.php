<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Jit\Zend\ZendLayout;

final class StringBuiltins
{
    private const MAX_LENGTH = 0x3FFF_FFFF;

    public readonly Label $add;
    private readonly Label $fromSmi;
    private readonly Label $concatenate;
    private readonly Label $copyBytes;

    public function __construct(private readonly HeapAssembler $masm)
    {
        $this->add = new Label();
        $this->fromSmi = new Label();
        $this->concatenate = new Label();
        $this->copyBytes = new Label();
    }

    public function generate(): void
    {
        $this->generateFromSmi();
        $this->generateCopyBytes();
        $this->generateConcatenate();
        $this->generateAdd();
    }

    private function generateFromSmi(): void
    {
        $masm = $this->masm;
        $isShared = new Label();
        $masm->align(16);
        $masm->bind($this->fromSmi);
        $saved = [Register::RDI, Register::RSI, Register::RDX];
        array_map($masm->pushq(...), $saved);
        $masm->movslq(Register::RDI, Register::RAX);
        $masm->callAligned(IsolateData::field(IsolateData::LONG_TO_STRING));
        array_map($masm->popq(...), array_reverse($saved));
        $masm->jumpIfImmutable(Register::RAX, Register::RCX, $isShared);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_STRING);
        $masm->pushHandle(Register::RAX, Register::RCX, Register::R8);
        $masm->bind($isShared);
        $masm->ret();
    }

    private function generateCopyBytes(): void
    {
        $masm = $this->masm;
        [$loop, $isLong] = [new Label(), new Label()];
        $masm->align(16);
        $masm->bind($this->copyBytes);
        $masm->movq(Register::RCX, new Operand(Register::RSI, ZendLayout::STRING_LENGTH));
        $masm->addq(Register::RSI, ZendLayout::STRING_BYTES);
        $masm->cmpq(Register::RCX, 128);
        $masm->j(Condition::Above, $isLong);
        $masm->bind($loop);
        $masm->cmpq(Register::RCX, IsolateData::WORD);
        $masm->j(Condition::Below, $isLong);
        $masm->movq(Register::RAX, new Operand(Register::RSI));
        $masm->movq(new Operand(Register::RDI), Register::RAX);
        $masm->addq(Register::RSI, IsolateData::WORD);
        $masm->addq(Register::RDI, IsolateData::WORD);
        $masm->subq(Register::RCX, IsolateData::WORD);
        $masm->jmp($loop);
        $masm->bind($isLong);
        $masm->repMovsb();
        $masm->ret();
    }

    private function generateAdd(): void
    {
        $masm = $this->masm;
        [$leftIsOther, $rightIsOther] = [new Label(), new Label()];
        $masm->align(16);
        $masm->bind($this->add);
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::STRING_TAG_SHORT, $leftIsOther);
        $masm->untag(Register::R14, Register::RDI);
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::STRING_TAG_SHORT, $rightIsOther);
        $masm->untag(Register::R15, Register::RSI);
        $masm->jmp($this->concatenate);
        $masm->bind($rightIsOther);
        $masm->jumpIfNotSmi(Register::RSI, $masm->slow);
        $masm->movq(Register::RAX, Register::RSI);
        $masm->call($this->fromSmi);
        $masm->movq(Register::R15, Register::RAX);
        $masm->jmp($this->concatenate);
        $masm->bind($leftIsOther);
        $masm->jumpIfNotSmi(Register::RDI, $masm->slow);
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::STRING_TAG_SHORT, $masm->slow);
        $masm->untag(Register::R15, Register::RSI);
        $masm->movq(Register::RAX, Register::RDI);
        $masm->call($this->fromSmi);
        $masm->movq(Register::R14, Register::RAX);
        $masm->xorl(Register::RDX, Register::RDX);
        $masm->jmp($this->concatenate);
    }

    private function generateConcatenate(): void
    {
        $masm = $this->masm;
        [$left, $right, $length] = [Register::R14, Register::R15, Register::R12];
        [$returnLeft, $returnRight, $isExact, $grow] = array_map(static fn() => new Label(), range(0, 3));
        $masm->align(16);
        $masm->bind($this->concatenate);
        $masm->cmpq(new Operand($left, ZendLayout::STRING_LENGTH), 0);
        $masm->j(Condition::Equal, $returnRight);
        $masm->cmpq(new Operand($right, ZendLayout::STRING_LENGTH), 0);
        $masm->j(Condition::Equal, $returnLeft);
        $masm->movq($length, new Operand($left, ZendLayout::STRING_LENGTH));
        $masm->addq($length, new Operand($right, ZendLayout::STRING_LENGTH));
        $masm->cmpq($length, self::MAX_LENGTH);
        $masm->j(Condition::Above, $masm->slow);
        $masm->leaq(Register::RDI, new Operand($length, ZendLayout::STRING_BYTES + IsolateData::WORD));
        $masm->testl(Register::RDX, Register::RDX);
        $masm->j(Condition::Equal, $isExact);
        $masm->cmpq($left, new Operand(Register::RBP, HandleScope::FRAME_APPENDABLE));
        $masm->j(Condition::NotEqual, $isExact);
        $masm->cmpl(new Operand($left, ZendLayout::REFCOUNT), 1);
        $masm->j(Condition::NotEqual, $isExact);
        $masm->cmpq($left, $right);
        $masm->j(Condition::Equal, $isExact);
        $masm->cmpq($length, new Operand(Register::RBP, HandleScope::FRAME_CAPACITY));
        $masm->j(Condition::AboveEqual, $grow);
        $this->appendInPlace();
        $masm->bind($grow);
        $masm->addq(Register::RDI, $length);
        $masm->bind($isExact);
        $masm->andq(Register::RDI, -IsolateData::WORD);
        $this->allocateResult();
        $masm->bind($returnLeft);
        $this->returnRooted($left);
        $masm->bind($returnRight);
        $this->returnRooted($right);
    }

    private function appendInPlace(): void
    {
        $masm = $this->masm;
        [$left, $right, $length] = [Register::R14, Register::R15, Register::R12];
        $masm->movq(Register::RDI, new Operand($left, ZendLayout::STRING_LENGTH));
        $masm->addq(Register::RDI, $left);
        $masm->addq(Register::RDI, ZendLayout::STRING_BYTES);
        $masm->movq(Register::RSI, $right);
        $masm->call($this->copyBytes);
        $masm->movb(new Operand(Register::RDI), 0);
        $masm->movq(Register::RAX, new Operand($right, ZendLayout::STRING_LENGTH));
        $masm->addq(IsolateData::field(IsolateData::HANDLE_PRESSURE), Register::RAX);
        $this->writeHeader($left, $length);
        $masm->returnTagged($left, TaggedValue::STRING_TAG);
    }

    private function writeHeader(Register $string, Register $length): void
    {
        $masm = $this->masm;
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->movq(new Operand($string, ZendLayout::STRING_HASH), Register::RAX);
        $masm->movq(new Operand($string, ZendLayout::STRING_LENGTH), $length);
        $masm->movl(new Operand($string, ZendLayout::GC_INFO), ZendLayout::STRING_GC_INFO);
    }

    private function allocateResult(): void
    {
        $masm = $this->masm;
        [$left, $right, $length, $result] = [Register::R14, Register::R15, Register::R12, Register::R9];
        $masm->pushq(Register::RDI);
        $masm->callAligned(IsolateData::field(IsolateData::ALLOCATE));
        $masm->popq(Register::RCX);
        $masm->subq(Register::RCX, ZendLayout::STRING_BYTES);
        $masm->movq($result, Register::RAX);
        $masm->movl(new Operand($result, ZendLayout::REFCOUNT), 1);
        $this->writeHeader($result, $length);
        $masm->movq(new Operand(Register::RBP, HandleScope::FRAME_APPENDABLE), $result);
        $masm->movq(new Operand(Register::RBP, HandleScope::FRAME_CAPACITY), Register::RCX);
        $masm->leaq(Register::RDI, new Operand($result, ZendLayout::STRING_BYTES));
        $masm->movq(Register::RSI, $left);
        $masm->call($this->copyBytes);
        $masm->movq(Register::RSI, $right);
        $masm->call($this->copyBytes);
        $masm->movb(new Operand(Register::RDI), 0);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_STRING);
        $masm->pushHandle($result, Register::RCX, Register::R8);
        $masm->addq(IsolateData::field(IsolateData::HANDLE_PRESSURE), $length);
        $masm->returnTagged($result, TaggedValue::STRING_TAG);
    }

    private function returnRooted(Register $string): void
    {
        $masm = $this->masm;
        $masm->tag(Register::RCX, $string, TaggedValue::STRING_TAG);
        $masm->movq(Register::R10, Register::RCX);
        $masm->call($masm->rootValue);
        $masm->movq(Register::RAX, Register::RCX);
        $masm->succeed();
    }
}
