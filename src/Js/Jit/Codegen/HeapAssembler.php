<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Jit\Zend\ZendHeap;
use Phpromium\Js\Jit\Zend\ZendLayout;

class HeapAssembler extends AssemblerX64
{
    public readonly Label $taggedToZval;
    public readonly Label $zvalToTagged;
    public readonly Label $findProperty;

    public function __construct(public readonly ZendHeap $heap)
    {
        $this->taggedToZval = new Label();
        $this->zvalToTagged = new Label();
        $this->findProperty = new Label();
    }

    /** @param class-string $class */
    public function slot(Register $object, string $class, string $property, int $displacement = 0): Operand
    {
        return new Operand($object, $this->heap->offsetOf($class, $property) + $displacement);
    }

    /** @param class-string $class */
    public function loadArray(Register $target, Register $object, string $class, string $property): void
    {
        $isArray = new Label();
        $this->movzbl(Register::RAX, $this->slot($object, $class, $property, ZendLayout::ZVAL_TYPE));
        $this->movq($target, $this->slot($object, $class, $property));
        $this->cmpl(Register::RAX, ZendLayout::TYPE_ARRAY);
        $this->j(Condition::Equal, $isArray);
        $this->movq($target, new Operand($target, ZendLayout::REFERENCE_VALUE));
        $this->bind($isArray);
    }

    public function loadTag(Register $value): void
    {
        $this->movq(Register::R10, $value);
        $this->shrq(Register::R10, TaggedValue::TAG_SHIFT);
    }

    public function jumpIfNotTag(Register $value, int $tag, Label $target): void
    {
        $this->loadTag($value);
        $this->cmpl(Register::R10, $tag);
        $this->j(Condition::NotEqual, $target);
    }

    public function jumpIfNotSmi(Register $value, Label $target): void
    {
        $this->movq(Register::R10, $value);
        $this->shrq(Register::R10, 32);
        $this->cmpl(Register::R10, TaggedValue::SMI_TAG_HIGH_WORD);
        $this->j(Condition::NotEqual, $target);
    }

    public function untag(Register $target, Register $value): void
    {
        $this->movq($target, $value);
        $this->shlq($target, 16);
        $this->shrq($target, 16);
    }

    public function tag(Register $target, Register $pointer, int $tag): void
    {
        $this->movq($target, $tag);
        $this->orq($target, $pointer);
    }

    public function loadClassKind(Register $kind, Register $object): void
    {
        $done = new Label();
        $this->movq(Register::RAX, new Operand($object, ZendLayout::OBJECT_CLASS));
        $this->movq(Register::RCX, Register::RAX);
        $this->shrq(Register::RCX, ClassTable::HASH_SHIFT);
        $this->andl(Register::RCX, ClassTable::SIZE - 1);
        $this->shlq(Register::RCX, ClassTable::ENTRY_SIZE_LOG2);
        $this->addq(Register::RCX, IsolateData::field(IsolateData::CLASS_TABLE));
        $this->xorl($kind, $kind);
        $this->cmpq(new Operand(Register::RCX), Register::RAX);
        $this->j(Condition::NotEqual, $done);
        $this->movl($kind, new Operand(Register::RCX, ClassTable::KIND));
        $this->bind($done);
    }

    public function jumpUnlessKind(Register $kind, int $mask, Label $target): void
    {
        $this->movl(Register::RAX, $kind);
        $this->andl(Register::RAX, $mask);
        $this->j(Condition::Equal, $target);
    }

    public function jumpIfKind(Register $kind, int $mask, Label $target): void
    {
        $this->movl(Register::RAX, $kind);
        $this->andl(Register::RAX, $mask);
        $this->j(Condition::NotEqual, $target);
    }

    public function jumpUnlessWritable(Register $array, Label $target): void
    {
        $this->cmpl(new Operand($array, ZendLayout::REFCOUNT), 1);
        $this->j(Condition::NotEqual, $target);
        $this->movl(Register::RAX, new Operand($array, ZendLayout::GC_INFO));
        $this->andl(Register::RAX, ZendLayout::IMMUTABLE);
        $this->j(Condition::NotEqual, $target);
    }

    public function jumpUnlessPacked(Register $array, Label $target): void
    {
        $this->movl(Register::RAX, new Operand($array, ZendLayout::ARRAY_FLAGS));
        $this->andl(Register::RAX, ZendLayout::ARRAY_IS_PACKED);
        $this->j(Condition::Equal, $target);
    }

    public function loadElementAddress(Register $target, Register $array, Register $index): void
    {
        $this->movl($target, $index);
        $this->shlq($target, 4);
        $this->addq($target, new Operand($array, ZendLayout::ARRAY_DATA));
    }

    public function retain(Register $pointer): void
    {
        $this->addl(new Operand($pointer, ZendLayout::REFCOUNT), 1);
    }

    public function pushHandle(Register $pointer, Register $type, Register $scratch): void
    {
        $this->movq($scratch, IsolateData::field(IsolateData::HANDLE_TOP));
        $this->movq(new Operand($scratch), $pointer);
        $this->movl(new Operand($scratch, ZendLayout::ZVAL_TYPE), $type);
        $this->addq(IsolateData::field(IsolateData::HANDLE_TOP), ZendLayout::ZVAL_SIZE);
        $this->addq(IsolateData::field(IsolateData::HANDLE_PRESSURE), HandleScope::HANDLE_COST);
    }

    public function callAligned(Operand $function): void
    {
        $this->movq(Register::RBX, Register::RSP);
        $this->andq(Register::RSP, -16);
        $this->call($function);
        $this->movq(Register::RSP, Register::RBX);
    }
}
