<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Jit\Zend\ZendLayout;
use Phpromium\Js\Runtime\ArrayIteratorRecord;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\ListIteratorRecord;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class AllocationBuiltins
{
    private const MIN_ARRAY_SIZE = 8;

    private readonly Label $clone;
    private readonly Label $newObject;
    private readonly Label $newReceiver;

    public function __construct(private readonly HeapAssembler $masm)
    {
        $this->clone = new Label();
        $this->newObject = new Label();
        $this->newReceiver = new Label();
    }

    public function generate(): void
    {
        $masm = $this->masm;
        $this->generateClone();
        $this->generateNewObjectWithPrototype();
        $masm->define(Builtin::CloneObject, $this->generateCloneObject(...));
        $masm->define(Builtin::NewObject, $this->generateNewObject(...));
        $masm->define(Builtin::FastNewObject, $this->generateFastNewObject(...));
        $masm->define(Builtin::NewSuperObject, $this->generateNewSuperObject(...));
        $masm->define(Builtin::SuperConstructResult, $this->generateSuperConstructResult(...));
        $masm->define(Builtin::DerivedConstructorResult, $this->generateDerivedConstructorResult(...));
        $masm->define(Builtin::CreateObjectLiteral, $this->generateCreateObjectLiteral(...));
        $masm->define(Builtin::CreateArray, $this->generateCreateArray(...));
        $masm->define(Builtin::PushScope, $this->generatePushScope(...));
        $masm->define(Builtin::NewFunction, $this->generateNewFunction(...));
        $masm->define(Builtin::ConstructResult, $this->generateConstructResult(...));
        $masm->define(Builtin::IteratorNext, $this->generateIteratorNext(...));
    }

    private function generateClone(): void
    {
        $masm = $this->masm;
        $masm->align(16);
        $masm->bind($this->clone);
        $masm->callAligned(IsolateData::field(IsolateData::CLONE_OBJECT));
        $masm->movl(Register::RCX, ZendLayout::COUNTED_OBJECT);
        $masm->pushHandle(Register::RAX, Register::RCX, Register::R8);
        $masm->ret();
    }

    private function generateCloneObject(HeapAssembler $masm): void
    {
        $masm->untag(Register::RDI, Register::RDI);
        $masm->call($this->clone);
        $masm->returnTagged(Register::RAX, TaggedValue::OBJECT_TAG);
    }

    private function generateNewObject(HeapAssembler $masm): void
    {
        $masm->movq(Register::R12, IsolateData::field(IsolateData::OBJECT_PROTOTYPE));
        $masm->jmp($this->newObject);
    }

    private function generateNewObjectWithPrototype(): void
    {
        $masm = $this->masm;
        $masm->align(16);
        $masm->bind($this->newObject);
        $masm->movq(Register::RDI, IsolateData::field(IsolateData::OBJECT_BOILERPLATE));
        $masm->call($this->clone);
        $masm->movq($masm->slot(Register::RAX, JsObject::class, 'prototype'), Register::R12);
        $masm->movl($masm->slot(Register::RAX, JsObject::class, 'prototype', ZendLayout::ZVAL_TYPE), ZendLayout::COUNTED_OBJECT);
        $masm->retain(Register::R12);
        $masm->returnTagged(Register::RAX, TaggedValue::OBJECT_TAG);
    }

    private function generateNewSuperObject(HeapAssembler $masm): void
    {
        $masm->untag(Register::R14, Register::RDI);
        $masm->cmpl($masm->slot(Register::R14, JsObject::class, 'prototype', ZendLayout::ZVAL_TYPE), ZendLayout::COUNTED_OBJECT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::RDI, $masm->slot(Register::R14, JsObject::class, 'prototype'));
        $masm->movq(Register::R10, TaggedValue::OBJECT_TAG);
        $masm->orq(Register::RDI, Register::R10);
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $masm->movq(new Operand(Register::RSP, IsolateData::WORD), Register::RDI);
        $masm->jmp($this->newReceiver);
    }

    private function generateSuperConstructResult(HeapAssembler $masm): void
    {
        [$isReceiver, $isKnown, $hasFields] = array_map(static fn() => new Label(), range(0, 2));
        $masm->movq(Register::R12, Register::RSI);
        $masm->movq(Register::RSI, Register::RAX);
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::OBJECT_TAG_SHORT, $isReceiver);
        $masm->untag(Register::R14, Register::RSI);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpIfKind(Register::R15, ClassTable::JS_OBJECT, $isKnown);
        $masm->bind($isReceiver);
        $masm->movq(Register::RSI, Register::RDI);
        $masm->bind($isKnown);
        $masm->movq(Register::R10, Register::RSI);
        $masm->call($masm->rootValue);
        $masm->untag(Register::R14, Register::R12);
        $masm->loadArray(Register::R8, Register::R14, ScriptFunction::class, 'fieldInitializers');
        $masm->movq(Register::RAX, Register::RSI);
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::NotEqual, $hasFields);
        $masm->succeed();
        $masm->bind($hasFields);
        $masm->stc();
        $masm->ret();
    }

    private function generateDerivedConstructorResult(HeapAssembler $masm): void
    {
        $masm->movq(Register::R10, TaggedValue::UNDEFINED);
        $masm->cmpq(Register::RDI, Register::R10);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $masm->movq(Register::RAX, Register::RSI);
        $masm->succeed();
    }

    private function generateFastNewObject(HeapAssembler $masm): void
    {
        $function = Register::R14;
        $isBase = new Label();
        $masm->movq(Register::RSI, Register::RDI);
        $masm->bind($this->newReceiver);
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $masm->untag($function, Register::RDI);
        $masm->movq(Register::RAX, new Operand($function, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::SCRIPT_FUNCTION_CLASS));
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::RAX, $masm->slot($function, ScriptFunction::class, 'code'));
        $masm->movq(Register::RAX, $masm->slot(Register::RAX, CodeObject::class, 'nativeConstruct'));
        $masm->testq(Register::RAX, Register::RAX);
        $masm->j(Condition::Equal, $masm->slow);
        $masm->j(Condition::Positive, $isBase);
        $masm->movq(Register::RAX, Register::RSI);
        $masm->succeed();
        $masm->bind($isBase);
        $masm->loadArray(Register::R8, $function, ScriptFunction::class, 'fieldInitializers');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->untag($function, Register::RSI);
        $masm->movq(Register::RAX, new Operand($function, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::SCRIPT_FUNCTION_CLASS));
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->loadArray(Register::R8, $function, JsObject::class, 'properties');
        $masm->movq(Register::R9, IsolateData::field(IsolateData::PROTOTYPE_KEY));
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->cmpl(new Operand(Register::R11, ZendLayout::ZVAL_TYPE), ZendLayout::COUNTED_OBJECT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::R12, new Operand(Register::R11));
        $masm->loadClassKind(Register::R15, Register::R12);
        $masm->jumpIfKind(Register::R15, ClassTable::JS_OBJECT, $this->newObject);
        $masm->jmp($masm->slow);
    }

    private function generateCreateObjectLiteral(HeapAssembler $masm): void
    {
        [$object, $count] = [Register::R14, Register::R12];
        $masm->movl($count, Register::RSI);
        $masm->untag(Register::RDI, Register::RDI);
        $masm->call($this->clone);
        $masm->movq($object, Register::RAX);
        $masm->leaq(Register::R11, $masm->slot($object, JsObject::class, 'properties'));
        $masm->call($masm->separateArray);
        $masm->leaq(Register::RSI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->movq(Register::RDI, new Operand(Register::R8, ZendLayout::ARRAY_DATA));
        $this->fill($count, 1 << ZendLayout::BUCKET_SIZE_LOG2);
        $masm->returnTagged($object, TaggedValue::OBJECT_TAG);
    }

    private function generateCreateArray(HeapAssembler $masm): void
    {
        [$object, $count, $array] = [Register::R14, Register::R12, Register::R15];
        [$isEmpty, $isLarge] = [new Label(), new Label()];
        $masm->movl($count, Register::RSI);
        $masm->untag(Register::RDI, Register::RDI);
        $masm->call($this->clone);
        $masm->movq($object, Register::RAX);
        $masm->testl($count, $count);
        $masm->j(Condition::Equal, $isEmpty);
        $masm->movl(Register::RDI, $count);
        $masm->cmpl(Register::RDI, self::MIN_ARRAY_SIZE);
        $masm->j(Condition::AboveEqual, $isLarge);
        $masm->movl(Register::RDI, self::MIN_ARRAY_SIZE);
        $masm->bind($isLarge);
        $masm->callAligned(IsolateData::field(IsolateData::NEW_ARRAY));
        $masm->movq($array, Register::RAX);
        $masm->movq(Register::RDI, Register::RAX);
        $masm->callAligned(IsolateData::field(IsolateData::INITIALIZE_PACKED));
        $masm->movq($masm->slot($object, JsArray::class, 'items'), $array);
        $masm->movl($masm->slot($object, JsArray::class, 'items', ZendLayout::ZVAL_TYPE), ZendLayout::COUNTED_ARRAY);
        $masm->movl(new Operand($array, ZendLayout::ARRAY_USED), $count);
        $masm->movl(new Operand($array, ZendLayout::ARRAY_COUNT), $count);
        $masm->movq(new Operand($array, ZendLayout::ARRAY_NEXT_INDEX), $count);
        $masm->leaq(Register::RSI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->movq(Register::RDI, new Operand($array, ZendLayout::ARRAY_DATA));
        $this->fill($count, ZendLayout::ZVAL_SIZE);
        $masm->bind($isEmpty);
        $masm->returnTagged($object, TaggedValue::OBJECT_TAG);
    }

    private function fill(Register $count, int $stride): void
    {
        $masm = $this->masm;
        $loop = new Label();
        $masm->bind($loop);
        $masm->movq(Register::RAX, new Operand(Register::RSI));
        $this->storeTagged();
        $masm->addq(Register::RSI, IsolateData::WORD);
        $masm->addq(Register::RDI, $stride);
        $masm->subl($count, 1);
        $masm->j(Condition::NotEqual, $loop);
    }

    private function storeTagged(): void
    {
        $masm = $this->masm;
        $isUncounted = new Label();
        $masm->call($masm->taggedToZval);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $isUncounted);
        $masm->retain(Register::RAX);
        $masm->bind($isUncounted);
    }

    private function generatePushScope(HeapAssembler $masm): void
    {
        $this->cloneWith(Scope::class, 'parent');
        $masm->leaq(Register::R11, $masm->slot(Register::R14, Scope::class, 'slots'));
        $masm->call($masm->separateArray);
        $masm->returnTagged(Register::R14, TaggedValue::OBJECT_TAG);
    }

    private function generateNewFunction(HeapAssembler $masm): void
    {
        $this->cloneWith(ScriptFunction::class, 'scope');
        $masm->returnTagged(Register::R14, TaggedValue::OBJECT_TAG);
    }

    private function cloneWith(string $class, string $property): void
    {
        $masm = $this->masm;
        $masm->movq(Register::R12, Register::RDI);
        $masm->untag(Register::RDI, Register::RSI);
        $masm->call($this->clone);
        $masm->movq(Register::R14, Register::RAX);
        $masm->leaq(Register::RDI, $masm->slot(Register::R14, $class, $property));
        $masm->movq(Register::RAX, Register::R12);
        $this->storeTagged();
    }

    private function generateConstructResult(HeapAssembler $masm): void
    {
        $isObject = new Label();
        $masm->movq(Register::RSI, Register::RAX);
        $masm->untag(Register::R14, Register::RSI);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpIfKind(Register::R15, ClassTable::JS_OBJECT, $isObject);
        $masm->movq(Register::RSI, Register::RDI);
        $masm->bind($isObject);
        $masm->movq(Register::R10, Register::RSI);
        $masm->call($masm->rootValue);
        $masm->movq(Register::RAX, Register::RSI);
        $masm->succeed();
    }

    private function generateIteratorNext(HeapAssembler $masm): void
    {
        [$isArray, $isFinished] = [new Label(), new Label()];
        $iterator = Register::R14;
        $masm->untag($iterator, Register::RDI);
        $masm->movq(Register::RAX, new Operand($iterator, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::ARRAY_ITERATOR_CLASS));
        $masm->j(Condition::Equal, $isArray);
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::LIST_ITERATOR_CLASS));
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->loadArray(Register::R8, $iterator, ListIteratorRecord::class, 'values');
        $this->advance($iterator, ListIteratorRecord::class, $isFinished);
        $masm->bind($isArray);
        $masm->movq(Register::R8, $masm->slot($iterator, ArrayIteratorRecord::class, 'array'));
        $masm->loadArray(Register::R8, Register::R8, JsArray::class, 'items');
        $this->advance($iterator, ArrayIteratorRecord::class, $isFinished);
        $masm->bind($isFinished);
        $masm->returnConstant(TaggedValue::HOLE);
    }

    private function advance(Register $iterator, string $class, Label $isFinished): void
    {
        $masm = $this->masm;
        $index = $masm->slot($iterator, $class, 'index');
        $masm->movq(Register::RCX, $index);
        $masm->cmpl(Register::RCX, new Operand(Register::R8, ZendLayout::ARRAY_COUNT));
        $masm->j(Condition::AboveEqual, $isFinished);
        $masm->jumpUnlessPacked(Register::R8, $masm->slow);
        $masm->cmpl(Register::RCX, new Operand(Register::R8, ZendLayout::ARRAY_USED));
        $masm->j(Condition::AboveEqual, $masm->slow);
        $masm->loadElementAddress(Register::RSI, Register::R8, Register::RCX);
        $masm->movzbl(Register::RAX, new Operand(Register::RSI, ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_NULL);
        $masm->j(Condition::BelowEqual, $masm->slow);
        $masm->addq($index, 1);
        $masm->jmp($masm->zvalToTagged);
    }
}
