<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Jit\Zend\ZendLayout;
use Phpromium\Js\Runtime\Accessor;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\NativeFunction;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class HeapBuiltins
{
    private const MAX_UNCACHED_LENGTH = 32;
    private const NON_ASCII_MASK = -0x7F7F_7F7F_7F7F_7F80;
    private const MAX_SAFE_INTEGER = 0x1F_FFFF_FFFF_FFFF;
    private const SPECIAL_KEY = 1;
    private const OWN_ONLY = 2;
    private const LAST_DIGIT = 0x39;

    private readonly Label $loadNamed;
    private readonly Label $findInherited;

    public function __construct(private readonly HeapAssembler $masm, private readonly Label $unwindException)
    {
        $this->loadNamed = new Label();
        $this->findInherited = new Label();
    }

    public function generate(): void
    {
        $masm = $this->masm;
        $masm->bind($masm->slow);
        $masm->xorl(Register::R11, Register::R11);
        $masm->stc();
        $masm->ret();
        $this->generateTaggedToZval();
        $this->generateZvalToTagged();
        $this->generateFindProperty();
        $masm->define(Builtin::CallRuntime, $this->generateCallRuntime(...));
        $this->generateComputeHash();
        $this->generateFindInherited();
        $this->generateSeparateArray();
        $this->generateAppendElement();
        $this->generateCompareWithAscii();
        $this->generateWriteElement();
        $masm->define(Builtin::LoadNamed, $this->generateLoadNamed(...));
        $masm->define(Builtin::LoadSpecialNamed, $this->generateLoadSpecialNamed(...));
        $masm->define(Builtin::LoadOwnNamed, $this->generateLoadOwnNamed(...));
        $masm->define(Builtin::LoadLength, $this->generateLoadLength(...));
        $masm->define(Builtin::LoadKeyed, $this->generateLoadKeyed(...));
        $masm->define(Builtin::StoreNamed, $this->generateStoreNamed(...));
        $masm->define(Builtin::StoreKeyed, $this->generateStoreKeyed(...));
        $masm->define(Builtin::StoreScopeSlot, $this->generateStoreScopeSlot(...));
        $masm->define(Builtin::LoadScopeSlot, $this->generateLoadScopeSlot(...));
        $masm->define(Builtin::StrictEqual, $this->generateStrictEqual(...));
        $masm->define(Builtin::LooseEqual, $this->generateLooseEqual(...));
        $masm->define(Builtin::CallFunction, $this->generateCallFunction(...));
        $masm->define(Builtin::RootValue, $this->generateRootValue(...));
        $masm->define(Builtin::ReleaseHandles, $this->generateReleaseHandles(...));
        $masm->define(Builtin::ToBoolean, $this->generateToBoolean(...));
        $masm->define(Builtin::HasProperty, $this->generateHasProperty(...));
        $masm->define(Builtin::RequireObject, $this->generateRequireObject(...));
        $masm->define(Builtin::DefineField, $this->generateDefineField(...));
        $masm->define(Builtin::ArrayPush, $this->generateArrayPush(...));
        $masm->define(Builtin::CallConstructor, $this->generateCallConstructor(...));
        $masm->define(Builtin::CompactHandles, $this->generateCompactHandles(...));
    }





    private function generateTaggedToZval(): void
    {
        $masm = $this->masm;
        [$isSmi, $isDouble, $isObject, $isString, $isFloat, $store, $storeType, $isNull, $isHole, $isFalse, $isTrue] = array_map(static fn() => new Label(), range(0, 10));
        $masm->align(16);
        $masm->bind($masm->taggedToZval);
        $masm->movq(Register::RCX, Register::RAX);
        $masm->shrq(Register::RCX, 32);
        $masm->cmpl(Register::RCX, TaggedValue::SMI_TAG_HIGH_WORD);
        $masm->j(Condition::Equal, $isSmi);
        $masm->cmpl(Register::RCX, TaggedValue::FIRST_NON_DOUBLE_HIGH_WORD);
        $masm->j(Condition::Below, $isDouble);
        $masm->shrl(Register::RCX, 16);
        $masm->cmpl(Register::RCX, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $isObject);
        $masm->cmpl(Register::RCX, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::RAX, 1);
        $masm->j(Condition::Equal, $isNull);
        $masm->cmpl(Register::RAX, 2);
        $masm->j(Condition::Equal, $isFalse);
        $masm->cmpl(Register::RAX, 3);
        $masm->j(Condition::Equal, $isTrue);
        $masm->cmpl(Register::RAX, 4);
        $masm->j(Condition::Equal, $isHole);
        $masm->movl(Register::RCX, ZendLayout::TYPE_NULL);
        $masm->jmp($store);
        $masm->bind($isSmi);
        $masm->movslq(Register::RAX, Register::RAX);
        $masm->movl(Register::RCX, ZendLayout::TYPE_LONG);
        $masm->jmp($store);
        $masm->bind($isDouble);
        $masm->movqToDouble(DoubleRegister::SCRATCH, Register::RAX);
        $masm->cvttsd2siq(Register::RCX, DoubleRegister::SCRATCH);
        $masm->cvtqsi2sd(DoubleRegister::XMM14, Register::RCX);
        $masm->ucomisd(DoubleRegister::XMM14, DoubleRegister::SCRATCH);
        $masm->j(Condition::NotEqual, $isFloat);
        $masm->j(Condition::ParityEven, $isFloat);
        $masm->testq(Register::RCX, Register::RCX);
        $masm->j(Condition::Equal, $isFloat);
        $masm->movq(Register::R10, self::MAX_SAFE_INTEGER);
        $masm->cmpq(Register::RCX, Register::R10);
        $masm->j(Condition::Greater, $isFloat);
        $masm->movq(Register::R10, -self::MAX_SAFE_INTEGER);
        $masm->cmpq(Register::RCX, Register::R10);
        $masm->j(Condition::Less, $isFloat);
        $masm->movq(Register::RAX, Register::RCX);
        $masm->movl(Register::RCX, ZendLayout::TYPE_LONG);
        $masm->jmp($store);
        $masm->bind($isFloat);
        $masm->movl(Register::RCX, ZendLayout::TYPE_DOUBLE);
        $masm->jmp($store);
        $masm->bind($isNull);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::NULL_OBJECT));
        $masm->movl(Register::RCX, ZendLayout::COUNTED_OBJECT);
        $masm->jmp($store);
        $masm->bind($isHole);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::HOLE_OBJECT));
        $masm->movl(Register::RCX, ZendLayout::COUNTED_OBJECT);
        $masm->jmp($store);
        $masm->bind($isFalse);
        $masm->movl(Register::RCX, ZendLayout::TYPE_FALSE);
        $masm->jmp($store);
        $masm->bind($isTrue);
        $masm->movl(Register::RCX, ZendLayout::TYPE_TRUE);
        $masm->jmp($store);
        $masm->bind($isObject);
        $masm->untag(Register::RAX, Register::RAX);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_OBJECT);
        $masm->jmp($store);
        $masm->bind($isString);
        $masm->untag(Register::RAX, Register::RAX);
        $masm->movl(Register::R10, new Operand(Register::RAX, ZendLayout::GC_INFO));
        $masm->andl(Register::R10, ZendLayout::IMMUTABLE);
        $masm->movl(Register::RCX, ZendLayout::TYPE_STRING);
        $masm->j(Condition::NotEqual, $storeType);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_STRING);
        $masm->bind($storeType);
        $masm->bind($store);
        $masm->movq(new Operand(Register::RDI), Register::RAX);
        $masm->movl(new Operand(Register::RDI, ZendLayout::ZVAL_TYPE), Register::RCX);
        $masm->ret();
    }

    private function generateZvalToTagged(): void
    {
        $masm = $this->masm;
        [$isLong, $isBig, $isDouble, $isNaN, $isString, $isObject, $isNull, $isHole, $isFalse, $isTrue, $isReference, $isIndirect] = array_map(static fn() => new Label(), range(0, 11));
        $masm->align(16);
        $masm->bind($masm->zvalToTagged);
        $masm->movzbl(Register::RCX, new Operand(Register::RSI, ZendLayout::ZVAL_TYPE));
        $masm->movq(Register::RAX, new Operand(Register::RSI));
        foreach ([
            [ZendLayout::TYPE_OBJECT, $isObject], [ZendLayout::TYPE_STRING, $isString], [ZendLayout::TYPE_LONG, $isLong],
            [ZendLayout::TYPE_DOUBLE, $isDouble], [ZendLayout::TYPE_FALSE, $isFalse], [ZendLayout::TYPE_TRUE, $isTrue],
            [ZendLayout::TYPE_REFERENCE, $isReference], [ZendLayout::TYPE_INDIRECT, $isIndirect],
        ] as [$type, $target]) {
            $masm->cmpl(Register::RCX, $type);
            $masm->j(Condition::Equal, $target);
        }
        $masm->returnConstant(TaggedValue::UNDEFINED);
        $masm->bind($isObject);
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::NULL_OBJECT));
        $masm->j(Condition::Equal, $isNull);
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::HOLE_OBJECT));
        $masm->j(Condition::Equal, $isHole);
        $masm->movq(Register::RCX, TaggedValue::OBJECT_TAG);
        $masm->orq(Register::RAX, Register::RCX);
        $masm->succeed();
        $masm->bind($isString);
        $masm->movq(Register::RCX, TaggedValue::STRING_TAG);
        $masm->orq(Register::RAX, Register::RCX);
        $masm->succeed();
        $masm->bind($isLong);
        $masm->movslq(Register::RCX, Register::RAX);
        $masm->cmpq(Register::RCX, Register::RAX);
        $masm->j(Condition::NotEqual, $isBig);
        $masm->movl(Register::RAX, Register::RAX);
        $masm->movq(Register::RCX, TaggedValue::SMI_TAG);
        $masm->orq(Register::RAX, Register::RCX);
        $masm->succeed();
        $masm->bind($isBig);
        $masm->cvtqsi2sd(DoubleRegister::SCRATCH, Register::RAX);
        $masm->movqFromDouble(Register::RAX, DoubleRegister::SCRATCH);
        $masm->succeed();
        $masm->bind($isDouble);
        $masm->movqToDouble(DoubleRegister::SCRATCH, Register::RAX);
        $masm->ucomisd(DoubleRegister::SCRATCH, DoubleRegister::SCRATCH);
        $masm->j(Condition::ParityEven, $isNaN);
        $masm->succeed();
        foreach ([
            [$isNaN, TaggedValue::CANONICAL_NAN], [$isNull, TaggedValue::NULL], [$isHole, TaggedValue::HOLE],
            [$isFalse, TaggedValue::FALSE], [$isTrue, TaggedValue::TRUE],
        ] as [$label, $bits]) {
            $masm->bind($label);
            $masm->returnConstant($bits);
        }
        $masm->bind($isReference);
        $masm->leaq(Register::RSI, new Operand(Register::RAX, ZendLayout::REFERENCE_VALUE));
        $masm->jmp($masm->zvalToTagged);
        $masm->bind($isIndirect);
        $masm->movq(Register::RSI, Register::RAX);
        $masm->jmp($masm->zvalToTagged);
    }

    private function generateFindProperty(): void
    {
        $masm = $this->masm;
        [$array, $key, $bucket] = [Register::R8, Register::R9, Register::R11];
        [$loop, $next, $differs, $found, $missing] = array_map(static fn() => new Label(), range(0, 4));
        $masm->align(16);
        $masm->bind($masm->findProperty);
        $masm->movl(Register::RAX, new Operand($array, ZendLayout::ARRAY_FLAGS));
        $masm->andl(Register::RAX, ZendLayout::ARRAY_IS_PACKED);
        $masm->j(Condition::NotEqual, $missing);
        $masm->movq(Register::RCX, new Operand($key, ZendLayout::STRING_HASH));
        $masm->movl(Register::RAX, new Operand($array, ZendLayout::ARRAY_MASK));
        $masm->orl(Register::RAX, Register::RCX);
        $masm->movslq(Register::RAX, Register::RAX);
        $masm->shlq(Register::RAX, 2);
        $masm->movq(Register::R10, new Operand($array, ZendLayout::ARRAY_DATA));
        $masm->addq(Register::RAX, Register::R10);
        $masm->movl(Register::RAX, new Operand(Register::RAX));
        $masm->bind($loop);
        $masm->cmpl(Register::RAX, -1);
        $masm->j(Condition::Equal, $missing);
        $masm->movl($bucket, Register::RAX);
        $masm->shlq($bucket, ZendLayout::BUCKET_SIZE_LOG2);
        $masm->addq($bucket, Register::R10);
        $masm->cmpq(new Operand($bucket, ZendLayout::BUCKET_KEY), $key);
        $masm->j(Condition::Equal, $found);
        $masm->cmpq(new Operand($bucket, ZendLayout::BUCKET_HASH), Register::RCX);
        $masm->j(Condition::NotEqual, $next);
        $masm->cmpq(new Operand($bucket, ZendLayout::BUCKET_KEY), 0);
        $masm->j(Condition::Equal, $next);
        array_map($masm->pushq(...), [Register::RSI, Register::RDI, Register::RCX]);
        $masm->movq(Register::RSI, new Operand($bucket, ZendLayout::BUCKET_KEY));
        $masm->movq(Register::RCX, new Operand($key, ZendLayout::STRING_LENGTH));
        $masm->cmpq(Register::RCX, new Operand(Register::RSI, ZendLayout::STRING_LENGTH));
        $masm->j(Condition::NotEqual, $differs);
        $masm->leaq(Register::RSI, new Operand(Register::RSI, ZendLayout::STRING_BYTES));
        $masm->leaq(Register::RDI, new Operand($key, ZendLayout::STRING_BYTES));
        $masm->repeCmpsb();
        $masm->bind($differs);
        array_map($masm->popq(...), [Register::RCX, Register::RDI, Register::RSI]);
        $masm->j(Condition::Equal, $found);
        $masm->bind($next);
        $masm->movl(Register::RAX, new Operand($bucket, ZendLayout::BUCKET_NEXT));
        $masm->jmp($loop);
        $masm->bind($found);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->ret();
        $masm->bind($missing);
        $masm->orl(Register::RAX, 1);
        $masm->ret();
    }

    private function generateCallRuntime(HeapAssembler $masm): void
    {
        [$loop, $converted, $threw, $isString, $uncounted, $keep] = array_map(static fn() => new Label(), range(0, 5));
        [$count, $index, $values, $savedStack] = [Register::R14, Register::R15, Register::R12, Register::RBX];
        $masm->bind($masm->callRuntime);
        $masm->movq(Register::RAX, new Operand(Register::RSP));
        $masm->movq(IsolateData::field(IsolateData::CALLER_PC), Register::RAX);
        $masm->leaq(Register::RSI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->movq($savedStack, Register::RSP);
        $masm->movl($count, Register::R10);
        $masm->movq(Register::RAX, $count);
        $masm->shlq(Register::RAX, 4);
        $masm->addq(Register::RAX, ZendLayout::ZVAL_SIZE);
        $masm->subq(Register::RSP, Register::RAX);
        $masm->andq(Register::RSP, -16);
        $masm->movq($values, Register::RSP);
        $masm->leaq(Register::RDI, new Operand($values, ZendLayout::ZVAL_SIZE));
        $masm->movl($index, $count);
        $masm->bind($loop);
        $masm->subl($index, 1);
        $masm->j(Condition::Negative, $converted);
        $masm->movq(Register::RAX, new Operand(Register::RSI));
        $masm->call($masm->taggedToZval);
        $masm->addq(Register::RSI, IsolateData::WORD);
        $masm->addq(Register::RDI, ZendLayout::ZVAL_SIZE);
        $masm->jmp($loop);
        $masm->bind($converted);
        $masm->movl(new Operand($values, ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_UNDEFINED);
        $masm->movq(Register::RDI, Register::R11);
        $masm->movq(Register::RSI, IsolateData::field(IsolateData::RUNTIME_OBJECT));
        $masm->movq(Register::RDX, IsolateData::field(IsolateData::RUNTIME_CLASS));
        $masm->movq(Register::RCX, $values);
        $masm->movl(Register::R8, $count);
        $masm->leaq(Register::R9, new Operand($values, ZendLayout::ZVAL_SIZE));
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->pushq(Register::RAX);
        $masm->pushq(Register::RAX);
        $masm->call(IsolateData::field(IsolateData::CALL_KNOWN_FUNCTION));
        $masm->movl(Register::RDX, new Operand($values, ZendLayout::ZVAL_TYPE));
        $masm->testl(Register::RDX, Register::RDX);
        $masm->j(Condition::Equal, $threw);
        $masm->movl(Register::RCX, Register::RDX);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $uncounted);
        $masm->movq(Register::RAX, new Operand($values));
        $masm->pushHandle(Register::RAX, Register::RDX, Register::RCX);
        $masm->cmpl(Register::RDX, ZendLayout::COUNTED_STRING);
        $masm->j(Condition::NotEqual, $uncounted);
        $masm->movq(Register::RCX, new Operand(Register::RAX, ZendLayout::STRING_LENGTH));
        $masm->addq(IsolateData::field(IsolateData::HANDLE_PRESSURE), Register::RCX);
        $masm->bind($uncounted);
        $masm->movq(Register::RSI, $values);
        $masm->call($masm->zvalToTagged);
        $masm->movq(Register::RSP, $savedStack);
        $masm->ret();
        $masm->bind($threw);
        $masm->movq(Register::RSP, $savedStack);
        $masm->jmp($this->unwindException);
    }

    private function generateLoadSpecialNamed(HeapAssembler $masm): void
    {
        $masm->movl(Register::R12, self::SPECIAL_KEY);
        $masm->jmp($this->loadNamed);
    }

    private function generateLoadOwnNamed(HeapAssembler $masm): void
    {
        $masm->movl(Register::R12, self::OWN_ONLY);
        $masm->jmp($this->loadNamed);
    }

    private function generateLoadNamed(HeapAssembler $masm): void
    {
        [$object, $kind] = [Register::R14, Register::R15];
        [$isString, $hasObject, $lookUp, $found, $missing, $isNull, $isUndefined, $noAccessors, $isOrdinary, $isAccessor] = array_map(static fn() => new Label(), range(0, 9));
        $masm->xorl(Register::R12, Register::R12);
        $masm->bind($this->loadNamed);
        $masm->untag(Register::R9, Register::RSI);
        $masm->loadTag(Register::RDI);
        $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::NotEqual, $isString);
        $masm->untag($object, Register::RDI);
        $masm->loadClassKind($kind, $object);
        $masm->jumpUnlessKind($kind, ClassTable::JS_OBJECT, $masm->slow);
        $masm->bind($lookUp);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'properties');
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $missing);
        $masm->movzbl(Register::RAX, new Operand(Register::R11, ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_NULL);
        $masm->j(Condition::BelowEqual, $isNull);
        $masm->pushq(Register::RSI);
        $masm->movq(Register::RSI, Register::R11);
        $masm->call($masm->zvalToTagged);
        $masm->popq(Register::RSI);
        $masm->succeed();
        $masm->bind($isNull);
        $masm->cmpl(Register::R12, self::OWN_ONLY);
        $masm->j(Condition::Equal, $masm->slow);
        $masm->jumpUnlessKind($kind, ClassTable::HAS_ORDINARY_GET, $masm->slow);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'accessors');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->bind($isUndefined);
        $masm->returnConstant(TaggedValue::UNDEFINED);
        $masm->bind($missing);
        $masm->jumpUnlessKind($kind, ClassTable::HAS_ORDINARY_GET, $masm->slow);
        $masm->testl(Register::R12, Register::R12);
        $masm->j(Condition::Equal, $isOrdinary);
        $masm->cmpl(Register::R12, self::OWN_ONLY);
        $masm->j(Condition::Equal, $masm->slow);
        $masm->jumpIfKind($kind, ClassTable::IS_ARRAY | ClassTable::IS_FUNCTION, $masm->slow);
        $masm->bind($isOrdinary);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'accessors');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::Equal, $noAccessors);
        $masm->call($masm->findProperty);
        $masm->j(Condition::Equal, $isAccessor);
        $masm->bind($noAccessors);
        $masm->movzbl(Register::RAX, $masm->slot($object, JsObject::class, 'prototype', ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_OBJECT);
        $masm->j(Condition::NotEqual, $isUndefined);
        $masm->movq($object, $masm->slot($object, JsObject::class, 'prototype'));
        $masm->bind($hasObject);
        $masm->loadClassKind($kind, $object);
        $masm->jumpUnlessKind($kind, ClassTable::HAS_ORDINARY_GET, $masm->slow);
        $masm->jmp($lookUp);
        $masm->bind($isString);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq($object, IsolateData::field(IsolateData::STRING_PROTOTYPE));
        $masm->jmp($hasObject);
        $masm->bind($isAccessor);
        $this->exitWithGetter();
    }

    private function exitWithGetter(): void
    {
        $masm = $this->masm;
        $masm->movq(Register::RAX, new Operand(Register::R11));
        $masm->movzbl(Register::RCX, $masm->slot(Register::RAX, Accessor::class, 'getter', ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RCX, ZendLayout::TYPE_OBJECT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::RCX, $masm->slot(Register::RAX, Accessor::class, 'getter'));
        $masm->tag(Register::R11, Register::RCX, TaggedValue::OBJECT_TAG);
        $masm->stc();
        $masm->ret();
    }

    private function generateLoadLength(HeapAssembler $masm): void
    {
        [$object, $kind] = [Register::R14, Register::R15];
        [$isString, $isArray] = [new Label(), new Label()];
        $masm->loadTag(Register::RDI);
        $masm->untag($object, Register::RDI);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->loadClassKind($kind, $object);
        $masm->jumpIfKind($kind, ClassTable::IS_ARRAY, $isArray);
        $masm->movl(Register::R12, self::SPECIAL_KEY);
        $masm->jmp($this->loadNamed);
        $masm->bind($isArray);
        $masm->loadArray(Register::R8, $object, JsArray::class, 'items');
        $masm->movl(Register::RAX, new Operand(Register::R8, ZendLayout::ARRAY_COUNT));
        $masm->tag(Register::RCX, Register::RAX, TaggedValue::SMI_TAG);
        $masm->movq(Register::RAX, Register::RCX);
        $masm->succeed();
        $masm->bind($isString);
        $masm->call($masm->compareWithAscii);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::RAX, new Operand($object, ZendLayout::STRING_LENGTH));
        $masm->tag(Register::RCX, Register::RAX, TaggedValue::SMI_TAG);
        $masm->movq(Register::RAX, Register::RCX);
        $masm->succeed();
    }


    private function loadKeyIfOrdinary(): void
    {
        $masm = $this->masm;
        $masm->jumpIfNotTag(Register::RSI, TaggedValue::STRING_TAG_SHORT, $masm->slow);
        $hasHash = new Label();
        $masm->untag(Register::R9, Register::RSI);
        $masm->cmpq(new Operand(Register::R9, ZendLayout::STRING_HASH), 0);
        $masm->j(Condition::NotEqual, $hasHash);
        $masm->call($masm->computeHash);
        $masm->bind($hasHash);
        $masm->movzbl(Register::RAX, new Operand(Register::R9, ZendLayout::STRING_BYTES));
        $masm->cmpl(Register::RAX, self::LAST_DIGIT);
        $masm->j(Condition::BelowEqual, $masm->slow);
    }

    private function generateLoadKeyed(HeapAssembler $masm): void
    {
        [$isNamed, $isNotObject] = [new Label(), new Label()];
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $isNotObject);
        $masm->jumpIfNotSmi(Register::RSI, $isNamed);
        $this->loadArrayElement();
        $masm->pushq(Register::RSI);
        $masm->movq(Register::RSI, Register::R11);
        $masm->call($masm->zvalToTagged);
        $masm->popq(Register::RSI);
        $masm->succeed();
        $masm->bind($isNamed);
        $this->loadKeyIfOrdinary();
        $masm->movl(Register::R12, self::SPECIAL_KEY);
        $masm->jmp($this->loadNamed);
        $masm->bind($isNotObject);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->jumpIfNotSmi(Register::RSI, $masm->slow);
        $masm->untag(Register::R14, Register::RDI);
        $masm->call($masm->compareWithAscii);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movl(Register::RCX, Register::RSI);
        $masm->cmpq(Register::RCX, new Operand(Register::R14, ZendLayout::STRING_LENGTH));
        $masm->j(Condition::AboveEqual, $masm->slow);
        $masm->addq(Register::RCX, Register::R14);
        $masm->movzbl(Register::RAX, new Operand(Register::RCX, ZendLayout::STRING_BYTES));
        $masm->shlq(Register::RAX, 3);
        $masm->addq(Register::RAX, IsolateData::field(IsolateData::CHARACTERS));
        $masm->movq(Register::RAX, new Operand(Register::RAX));
        $masm->returnTagged(Register::RAX, TaggedValue::STRING_TAG);
    }

    private function loadArrayElement(): void
    {
        $masm = $this->masm;
        $masm->untag(Register::R14, Register::RDI);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_ARRAY, $masm->slow);
        $masm->loadArray(Register::R8, Register::R14, JsArray::class, 'items');
        $masm->jumpUnlessPacked(Register::R8, $masm->slow);
        $masm->cmpl(Register::RSI, new Operand(Register::R8, ZendLayout::ARRAY_USED));
        $masm->j(Condition::AboveEqual, $masm->slow);
        $masm->loadElementAddress(Register::R11, Register::R8, Register::RSI);
        $masm->movzbl(Register::RAX, new Operand(Register::R11, ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_NULL);
        $masm->j(Condition::BelowEqual, $masm->slow);
    }

    private function generateWriteElement(): void
    {
        $masm = $this->masm;
        [$hasNoOldValue, $done] = [new Label(), new Label()];
        $masm->align(16);
        $masm->bind($masm->writeElement);
        $masm->movl(Register::RCX, new Operand(Register::R11, ZendLayout::ZVAL_TYPE));
        $masm->movl(Register::RAX, Register::RCX);
        $masm->andl(Register::RAX, 0xFF);
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_REFERENCE);
        $masm->j(Condition::AboveEqual, $masm->slow);
        $masm->movl(Register::RAX, Register::RCX);
        $masm->andl(Register::RAX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $hasNoOldValue);
        $masm->movq(Register::RAX, new Operand(Register::R11));
        $masm->pushHandle(Register::RAX, Register::RCX, Register::R8);
        $masm->bind($hasNoOldValue);
        $masm->pushq(Register::RDI);
        $masm->movq(Register::RAX, Register::RDX);
        $masm->movq(Register::RDI, Register::R11);
        $masm->call($masm->taggedToZval);
        $masm->popq(Register::RDI);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $done);
        $masm->retain(Register::RAX);
        $masm->bind($done);
        $masm->succeed();
    }

    private function generateStoreNamed(HeapAssembler $masm): void
    {
        $masm->untag(Register::R9, Register::RSI);
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $this->storeProperty();
    }

    private function storeProperty(): void
    {
        $masm = $this->masm;
        $object = Register::R14;
        [$hasNoFlags, $isNew, $isUnguarded] = array_map(static fn() => new Label(), range(0, 2));
        $masm->untag($object, Register::RDI);
        $masm->loadClassKind(Register::R15, $object);
        $masm->jumpUnlessKind(Register::R15, ClassTable::HAS_ORDINARY_SET, $masm->slow);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'flags');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::Equal, $hasNoFlags);
        $masm->call($masm->findProperty);
        $masm->j(Condition::Equal, $masm->slow);
        $masm->bind($hasNoFlags);
        $masm->leaq(Register::R11, $masm->slot($object, JsObject::class, 'properties'));
        $masm->call($masm->separateArray);
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $isNew);
        $masm->jmp($masm->writeElement);
        $masm->bind($isNew);
        $masm->jumpIfKind(Register::R15, ClassTable::IS_FUNCTION, $masm->slow);
        $masm->cmpl($masm->slot($object, JsObject::class, 'extensible', ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_TRUE);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::HAS_PROXIES));
        $masm->cmpl(new Operand(Register::RAX, ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_FALSE);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->movq(Register::R12, Register::R8);
        $masm->movq(Register::RAX, IsolateData::field(IsolateData::GUARDED_KEYS));
        $masm->movq(Register::R8, new Operand(Register::RAX));
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $isUnguarded);
        $masm->call($this->findInherited);
        $masm->bind($isUnguarded);
        $masm->movq(Register::RSI, Register::R9);
        $this->insert(Register::R12, IsolateData::ADD_PROPERTY, Register::RDX);
        $masm->succeed();
    }

    private function insert(Register $array, int $function, Register $valueParameter): void
    {
        $masm = $this->masm;
        $isUncounted = new Label();
        $masm->subq(Register::RSP, 2 * IsolateData::WORD);
        $masm->movq(Register::RAX, Register::RDX);
        $masm->movq(Register::RDI, Register::RSP);
        $masm->call($masm->taggedToZval);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $isUncounted);
        $masm->retain(Register::RAX);
        $masm->bind($isUncounted);
        $masm->movq(Register::RDI, $array);
        $masm->movq($valueParameter, Register::RSP);
        $masm->callAligned(IsolateData::field($function));
        $masm->addq(Register::RSP, 2 * IsolateData::WORD);
    }

    private function generateComputeHash(): void
    {
        $masm = $this->masm;
        $masm->align(16);
        $masm->bind($masm->computeHash);
        $saved = [Register::RDI, Register::RSI, Register::RDX, Register::R9];
        array_map($masm->pushq(...), $saved);
        $masm->movq(Register::RDI, Register::R9);
        $masm->callAligned(IsolateData::field(IsolateData::HASH_STRING));
        array_map($masm->popq(...), array_reverse($saved));
        $masm->ret();
    }

    private function generateFindInherited(): void
    {
        $masm = $this->masm;
        [$object, $kind] = [Register::R14, Register::R15];
        [$loop, $hasNoAccessors, $isDone, $next, $fail] = array_map(static fn() => new Label(), range(0, 4));
        $masm->align(16);
        $masm->bind($this->findInherited);
        $masm->bind($loop);
        $masm->loadClassKind($kind, $object);
        $masm->jumpUnlessKind($kind, ClassTable::HAS_ORDINARY_GET, $fail);
        $masm->jumpIfKind($kind, ClassTable::IS_ARRAY | ClassTable::IS_FUNCTION, $fail);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'accessors');
        $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
        $masm->j(Condition::Equal, $hasNoAccessors);
        $masm->call($masm->findProperty);
        $masm->j(Condition::Equal, $fail);
        $masm->bind($hasNoAccessors);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'properties');
        $masm->call($masm->findProperty);
        $masm->j(Condition::NotEqual, $next);
        $masm->loadArray(Register::R8, $object, JsObject::class, 'flags');
        $masm->call($masm->findProperty);
        $masm->j(Condition::Equal, $fail);
        $masm->bind($isDone);
        $masm->ret();
        $masm->bind($next);
        $this->loadPrototype($object, $isDone);
        $masm->jmp($loop);
        $masm->bind($fail);
        $masm->addq(Register::RSP, IsolateData::WORD);
        $masm->jmp($masm->slow);
    }

    private function loadPrototype(Register $object, Label $isMissing): void
    {
        $masm = $this->masm;
        $masm->movzbl(Register::RAX, $masm->slot($object, JsObject::class, 'prototype', ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_OBJECT);
        $masm->j(Condition::NotEqual, $isMissing);
        $masm->movq($object, $masm->slot($object, JsObject::class, 'prototype'));
    }

    private function jumpUnlessPlainObject(Register $object, Label $target): void
    {
        $masm = $this->masm;
        $masm->movq(Register::RAX, new Operand($object, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::JS_OBJECT_CLASS));
        $masm->j(Condition::NotEqual, $target);
    }

    private function generateHasProperty(HeapAssembler $masm): void
    {
        $object = Register::R14;
        [$loop, $isMissing, $isFound] = array_map(static fn() => new Label(), range(0, 2));
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $masm->untag($object, Register::RDI);
        $this->loadKeyIfOrdinary();
        $masm->bind($loop);
        $this->jumpUnlessPlainObject($object, $masm->slow);
        foreach (['properties', 'accessors'] as $property) {
            $masm->loadArray(Register::R8, $object, JsObject::class, $property);
            $masm->call($masm->findProperty);
            $masm->j(Condition::Equal, $isFound);
        }
        $this->loadPrototype($object, $isMissing);
        $masm->jmp($loop);
        $masm->bind($isFound);
        $masm->returnConstant(TaggedValue::TRUE);
        $masm->bind($isMissing);
        $masm->returnConstant(TaggedValue::FALSE);
    }

    private function generateRequireObject(HeapAssembler $masm): void
    {
        $this->jumpIfNullish(Register::RDI, $masm->slow);
        $masm->succeed();
    }

    private function generateDefineField(HeapAssembler $masm): void
    {
        $object = Register::R14;
        $masm->untag($object, Register::RDI);
        $this->jumpUnlessPlainObject($object, $masm->slow);
        $this->loadKeyIfOrdinary();
        foreach (['flags', 'accessors'] as $property) {
            $masm->loadArray(Register::R8, $object, JsObject::class, $property);
            $masm->cmpl(new Operand(Register::R8, ZendLayout::ARRAY_COUNT), 0);
            $masm->j(Condition::NotEqual, $masm->slow);
        }
        $masm->leaq(Register::R11, $masm->slot($object, JsObject::class, 'properties'));
        $masm->call($masm->separateArray);
        $masm->call($masm->findProperty);
        $masm->j(Condition::Equal, $masm->writeElement);
        $masm->movq(Register::R12, Register::R8);
        $masm->movq(Register::RSI, Register::R9);
        $this->insert(Register::R12, IsolateData::ADD_PROPERTY, Register::RDX);
        $masm->succeed();
    }

    private function generateSeparateArray(): void
    {
        $masm = $this->masm;
        [$isValue, $isShared, $isImmutable] = array_map(static fn() => new Label(), range(0, 2));
        $masm->align(16);
        $masm->bind($masm->separateArray);
        $masm->movzbl(Register::RAX, new Operand(Register::R11, ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_ARRAY);
        $masm->j(Condition::Equal, $isValue);
        $masm->movq(Register::R11, new Operand(Register::R11));
        $masm->addq(Register::R11, ZendLayout::REFERENCE_VALUE);
        $masm->bind($isValue);
        $masm->movq(Register::R8, new Operand(Register::R11));
        $masm->jumpUnlessWritable(Register::R8, $isShared);
        $masm->ret();
        $masm->bind($isShared);
        $saved = [Register::RDI, Register::RSI, Register::RDX, Register::R9, Register::R11, Register::R8];
        array_map($masm->pushq(...), $saved);
        $masm->movq(Register::RDI, Register::R8);
        $masm->callAligned(IsolateData::field(IsolateData::DUPLICATE_ARRAY));
        array_map($masm->popq(...), array_reverse($saved));
        $masm->movq(new Operand(Register::R11), Register::RAX);
        $masm->movl(new Operand(Register::R11, ZendLayout::ZVAL_TYPE), ZendLayout::COUNTED_ARRAY);
        $masm->jumpIfImmutable(Register::R8, Register::RCX, $isImmutable);
        $masm->subl(new Operand(Register::R8, ZendLayout::REFCOUNT), 1);
        $masm->bind($isImmutable);
        $masm->movq(Register::R8, Register::RAX);
        $masm->ret();
    }

    private function generateAppendElement(): void
    {
        $masm = $this->masm;
        [$isNext, $isFirst] = [new Label(), new Label()];
        $masm->align(16);
        $masm->bind($masm->appendElement);
        $masm->cmpl($masm->slot(Register::R14, JsArray::class, 'frozen', ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_FALSE);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->cmpl($masm->slot(Register::R14, JsObject::class, 'extensible', ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_TRUE);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->leaq(Register::R11, $masm->slot(Register::R14, JsArray::class, 'items'));
        $masm->call($masm->separateArray);
        $masm->movl(Register::RCX, new Operand(Register::R8, ZendLayout::ARRAY_COUNT));
        $masm->cmpl(Register::RCX, new Operand(Register::R8, ZendLayout::ARRAY_USED));
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->testl(Register::RCX, Register::RCX);
        $masm->j(Condition::Equal, $isFirst);
        $masm->jumpUnlessPacked(Register::R8, $masm->slow);
        $masm->cmpq(Register::RCX, new Operand(Register::R8, ZendLayout::ARRAY_NEXT_INDEX));
        $masm->j(Condition::Equal, $isNext);
        $masm->jmp($masm->slow);
        $masm->bind($isFirst);
        $masm->cmpq(new Operand(Register::R8, ZendLayout::ARRAY_NEXT_INDEX), 0);
        $masm->j(Condition::Greater, $masm->slow);
        $masm->bind($isNext);
        $masm->movq(Register::R12, Register::R8);
        $this->insert(Register::R12, IsolateData::APPEND_ELEMENT, Register::RSI);
        $masm->movl(Register::RAX, new Operand(Register::R12, ZendLayout::ARRAY_COUNT));
        $masm->returnTagged(Register::RAX, TaggedValue::SMI_TAG);
    }

    private function generateArrayPush(HeapAssembler $masm): void
    {
        $masm->movq(Register::RDX, Register::RSI);
        $masm->untag(Register::R14, Register::RDI);
        $masm->jmp($masm->appendElement);
    }

    private function generateCompareWithAscii(): void
    {
        $masm = $this->masm;
        $string = Register::R14;
        [$scan, $hasHash, $isAscii, $isDone] = array_map(static fn() => new Label(), range(0, 3));
        $masm->align(16);
        $masm->bind($masm->compareWithAscii);
        $masm->movq(Register::RCX, new Operand($string, ZendLayout::STRING_LENGTH));
        $masm->cmpq(Register::RCX, self::MAX_UNCACHED_LENGTH);
        $masm->j(Condition::BelowEqual, $scan);
        $masm->movq(Register::RAX, new Operand($string, ZendLayout::STRING_HASH));
        $masm->testq(Register::RAX, Register::RAX);
        $masm->j(Condition::NotEqual, $hasHash);
        $saved = [Register::RDI, Register::RSI, Register::RDX];
        array_map($masm->pushq(...), $saved);
        $masm->movq(Register::RDI, $string);
        $masm->callAligned(IsolateData::field(IsolateData::HASH_STRING));
        array_map($masm->popq(...), array_reverse($saved));
        $masm->bind($hasHash);
        $masm->movl(Register::RCX, Register::RAX);
        $masm->andl(Register::RCX, IsolateData::ASCII_HASH_COUNT - 1);
        $masm->shlq(Register::RCX, 3);
        $masm->addq(Register::RCX, IsolateData::field(IsolateData::ASCII_HASHES));
        $masm->cmpq(new Operand(Register::RCX), Register::RAX);
        $masm->j(Condition::Equal, $isDone);
        $masm->pushq(Register::RCX);
        $masm->pushq(Register::RAX);
        $masm->call($scan);
        $masm->popq(Register::RAX);
        $masm->popq(Register::RCX);
        $masm->j(Condition::NotEqual, $isDone);
        $masm->movq(new Operand(Register::RCX), Register::RAX);
        $masm->bind($isDone);
        $masm->ret();
        $masm->bind($scan);
        $this->scanForNonAscii($string);
    }

    private function scanForNonAscii(Register $string): void
    {
        $masm = $this->masm;
        [$words, $bytes, $done, $isOther] = array_map(static fn() => new Label(), range(0, 3));
        $masm->movq(Register::RCX, new Operand($string, ZendLayout::STRING_LENGTH));
        $masm->leaq(Register::R8, new Operand($string, ZendLayout::STRING_BYTES));
        $masm->movq(Register::R10, self::NON_ASCII_MASK);
        $masm->bind($words);
        $masm->cmpq(Register::RCX, IsolateData::WORD);
        $masm->j(Condition::Below, $bytes);
        $masm->movq(Register::RAX, new Operand(Register::R8));
        $masm->testq(Register::RAX, Register::R10);
        $masm->j(Condition::NotEqual, $isOther);
        $masm->addq(Register::R8, IsolateData::WORD);
        $masm->subq(Register::RCX, IsolateData::WORD);
        $masm->jmp($words);
        $masm->bind($bytes);
        $masm->subl(Register::RCX, 1);
        $masm->j(Condition::Negative, $done);
        $masm->movzbl(Register::RAX, new Operand(Register::R8));
        $masm->cmpl(Register::RAX, 0x80);
        $masm->j(Condition::AboveEqual, $isOther);
        $masm->addq(Register::R8, 1);
        $masm->jmp($bytes);
        $masm->bind($done);
        $masm->cmpl(Register::RAX, Register::RAX);
        $masm->ret();
        $masm->bind($isOther);
        $masm->orl(Register::RAX, 1);
        $masm->ret();
    }

    private function generateStoreKeyed(HeapAssembler $masm): void
    {
        [$isNamed, $isBeyond] = [new Label(), new Label()];
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $masm->slow);
        $masm->jumpIfNotSmi(Register::RSI, $isNamed);
        $masm->untag(Register::R14, Register::RDI);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_ARRAY, $masm->slow);
        $masm->jumpUnlessKind(Register::R15, ClassTable::HAS_ORDINARY_SET, $masm->slow);
        $masm->loadArray(Register::R8, Register::R14, JsArray::class, 'items');
        $masm->cmpl(Register::RSI, new Operand(Register::R8, ZendLayout::ARRAY_USED));
        $masm->j(Condition::AboveEqual, $isBeyond);
        $masm->jumpUnlessPacked(Register::R8, $masm->slow);
        $masm->cmpl($masm->slot(Register::R14, JsArray::class, 'frozen', ZendLayout::ZVAL_TYPE), ZendLayout::TYPE_FALSE);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->loadElementAddress(Register::R11, Register::R8, Register::RSI);
        $masm->movzbl(Register::RAX, new Operand(Register::R11, ZendLayout::ZVAL_TYPE));
        $masm->cmpl(Register::RAX, ZendLayout::TYPE_NULL);
        $masm->j(Condition::BelowEqual, $masm->slow);
        $masm->leaq(Register::R11, $masm->slot(Register::R14, JsArray::class, 'items'));
        $masm->call($masm->separateArray);
        $masm->loadElementAddress(Register::R11, Register::R8, Register::RSI);
        $masm->jmp($masm->writeElement);
        $masm->bind($isBeyond);
        $masm->j(Condition::Equal, $masm->appendElement);
        $masm->jmp($masm->slow);
        $masm->bind($isNamed);
        $this->loadKeyIfOrdinary();
        $this->storeProperty();
    }

    private function loadScopeElement(): void
    {
        $masm = $this->masm;
        $masm->untag(Register::R8, Register::RDI);
        $masm->loadArray(Register::R8, Register::R8, Scope::class, 'slots');
        $masm->loadElementAddress(Register::R11, Register::R8, Register::RSI);
    }

    private function generateLoadScopeSlot(HeapAssembler $masm): void
    {
        $this->loadScopeElement();
        $masm->movq(Register::RSI, Register::R11);
        $masm->jmp($masm->zvalToTagged);
    }

    private function generateStoreScopeSlot(HeapAssembler $masm): void
    {
        $masm->untag(Register::R14, Register::RDI);
        $masm->leaq(Register::R11, $masm->slot(Register::R14, Scope::class, 'slots'));
        $masm->call($masm->separateArray);
        $masm->loadElementAddress(Register::R11, Register::R8, Register::RSI);
        $masm->jmp($masm->writeElement);
    }



    private function compareStrings(Label $isEqual, Label $differs): void
    {
        $masm = $this->masm;
        $masm->untag(Register::R8, Register::RDI);
        $masm->untag(Register::R9, Register::RSI);
        $masm->movq(Register::RCX, new Operand(Register::R8, ZendLayout::STRING_LENGTH));
        $masm->cmpq(Register::RCX, new Operand(Register::R9, ZendLayout::STRING_LENGTH));
        $masm->j(Condition::NotEqual, $differs);
        $masm->movzbl(Register::RAX, new Operand(Register::R8, ZendLayout::STRING_BYTES));
        $masm->movzbl(Register::R10, new Operand(Register::R9, ZendLayout::STRING_BYTES));
        $masm->cmpl(Register::RAX, Register::R10);
        $masm->j(Condition::NotEqual, $differs);
        $masm->pushq(Register::RDI);
        $masm->pushq(Register::RSI);
        $masm->leaq(Register::RDI, new Operand(Register::R8, ZendLayout::STRING_BYTES));
        $masm->leaq(Register::RSI, new Operand(Register::R9, ZendLayout::STRING_BYTES));
        $masm->cmpl(Register::RAX, Register::RAX);
        $masm->repeCmpsb();
        $masm->popq(Register::RSI);
        $masm->popq(Register::RDI);
        $masm->j(Condition::Equal, $isEqual);
        $masm->jmp($differs);
    }

    private function compareNumbers(Label $isEqual, Label $differs): void
    {
        $masm = $this->masm;
        $masm->loadNumber(DoubleRegister::XMM0, Register::RDI);
        $masm->loadNumber(DoubleRegister::XMM1, Register::RSI);
        $masm->ucomisd(DoubleRegister::XMM0, DoubleRegister::XMM1);
        $masm->j(Condition::ParityEven, $differs);
        $masm->j(Condition::Equal, $isEqual);
        $masm->jmp($differs);
    }

    private function generateStrictEqual(HeapAssembler $masm): void
    {
        [$isSame, $isEqual, $differs, $leftIsNumber, $isString, $isObject] = array_map(static fn() => new Label(), range(0, 5));
        $masm->cmpq(Register::RDI, Register::RSI);
        $masm->j(Condition::Equal, $isSame);
        $masm->jumpIfNumber(Register::RDI, $leftIsNumber);
        $masm->loadTag(Register::RDI);
        $masm->movl(Register::RAX, Register::R10);
        $masm->loadTag(Register::RSI);
        $masm->cmpl(Register::RAX, Register::R10);
        $masm->j(Condition::NotEqual, $differs);
        $masm->cmpl(Register::RAX, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::RAX, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $isObject);
        $masm->bind($differs);
        $masm->returnConstant(TaggedValue::FALSE);
        $masm->bind($isObject);
        $masm->untag(Register::R8, Register::RDI);
        $masm->movq(Register::RAX, new Operand(Register::R8, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::RAX, IsolateData::field(IsolateData::BIGINT_CLASS));
        $masm->j(Condition::Equal, $masm->slow);
        $masm->jmp($differs);
        $masm->bind($isSame);
        $masm->movq(Register::RAX, TaggedValue::CANONICAL_NAN);
        $masm->cmpq(Register::RDI, Register::RAX);
        $masm->j(Condition::Equal, $differs);
        $masm->bind($isEqual);
        $masm->returnConstant(TaggedValue::TRUE);
        $masm->bind($leftIsNumber);
        $bothNumbers = new Label();
        $masm->jumpIfNumber(Register::RSI, $bothNumbers);
        $masm->jmp($differs);
        $masm->bind($bothNumbers);
        $this->compareNumbers($isEqual, $differs);
        $masm->bind($isString);
        $this->compareStrings($isEqual, $differs);
    }

    private function generateLooseEqual(HeapAssembler $masm): void
    {
        [$isSame, $isEqual, $differs, $leftIsNumber, $isString, $isObject, $leftIsNullish, $rightIsNullish, $bothNumbers] = array_map(static fn() => new Label(), range(0, 8));
        $masm->cmpq(Register::RDI, Register::RSI);
        $masm->j(Condition::Equal, $isSame);
        $this->jumpIfNullish(Register::RSI, $rightIsNullish);
        $this->jumpIfNullish(Register::RDI, $leftIsNullish);
        $masm->jumpIfNumber(Register::RDI, $leftIsNumber);
        $masm->loadTag(Register::RDI);
        $masm->movl(Register::RAX, Register::R10);
        $masm->loadTag(Register::RSI);
        $masm->cmpl(Register::RAX, Register::R10);
        $masm->j(Condition::NotEqual, $masm->slow);
        $masm->cmpl(Register::RAX, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::RAX, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $masm->slow);
        $masm->bind($differs);
        $masm->returnConstant(TaggedValue::FALSE);
        $masm->bind($isSame);
        $masm->movq(Register::RAX, TaggedValue::CANONICAL_NAN);
        $masm->cmpq(Register::RDI, Register::RAX);
        $masm->j(Condition::Equal, $differs);
        $masm->bind($isEqual);
        $masm->returnConstant(TaggedValue::TRUE);
        $masm->bind($leftIsNumber);
        $masm->jumpIfNumber(Register::RSI, $bothNumbers);
        $masm->jmp($masm->slow);
        $masm->bind($bothNumbers);
        $this->compareNumbers($isEqual, $differs);
        $masm->bind($isString);
        $this->compareStrings($isEqual, $differs);
        foreach ([[$rightIsNullish, Register::RDI], [$leftIsNullish, Register::RSI]] as [$label, $other]) {
            $masm->bind($label);
            $this->jumpIfNullish($other, $isEqual);
            $masm->loadTag($other);
            $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
            $masm->j(Condition::NotEqual, $differs);
            $masm->untag(Register::R14, $other);
            $masm->loadClassKind(Register::R15, Register::R14);
            $masm->jumpUnlessKind(Register::R15, ClassTable::IS_TRUTHY, $masm->slow);
            $masm->jmp($differs);
        }
    }

    private function jumpIfNullish(Register $value, Label $target): void
    {
        foreach ([TaggedValue::UNDEFINED, TaggedValue::NULL] as $bits) {
            $this->masm->movq(Register::R10, $bits);
            $this->masm->cmpq($value, Register::R10);
            $this->masm->j(Condition::Equal, $target);
        }
    }

    private function generateCallFunction(HeapAssembler $masm): void
    {
        [$isOther, $slow] = [new Label(), $masm->callSlow];
        $masm->bind($masm->callFunction);
        [$argumentCount, $entry] = [Register::RAX, Register::RSI];
        $masm->movq(Register::RDI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->jumpIfNotTag(Register::RDI, TaggedValue::OBJECT_TAG_SHORT, $slow);
        $masm->untag(Register::RDI, Register::RDI);
        $masm->movq(Register::R10, new Operand(Register::RDI, ZendLayout::OBJECT_CLASS));
        $masm->cmpq(Register::R10, IsolateData::field(IsolateData::SCRIPT_FUNCTION_CLASS));
        $masm->j(Condition::NotEqual, $isOther);
        $masm->movq($entry, $masm->slot(Register::RDI, ScriptFunction::class, 'code'));
        $masm->movq($entry, $masm->slot($entry, CodeObject::class, 'nativeEntry'));
        $masm->testq($entry, $entry);
        $masm->j(Condition::Equal, $slow);
        $this->enterFunction();
        $masm->bind($isOther);
        $masm->cmpq(Register::R10, IsolateData::field(IsolateData::NATIVE_FUNCTION_CLASS));
        $masm->j(Condition::NotEqual, $slow);
        $masm->movq($entry, $masm->slot(Register::RDI, NativeFunction::class, 'fastEntry'));
        $masm->testq($entry, $entry);
        $masm->j(Condition::Equal, $slow);
        $masm->jmp($entry);
        $masm->bind($slow);
        $masm->leaq(Register::R10, new Operand($argumentCount, 2));
        $masm->movq(Register::R11, IsolateData::field(IsolateData::CALL_METHOD));
        $masm->jmp($masm->callRuntime);
    }

    private function enterFunction(): void
    {
        $masm = $this->masm;
        [$adapt, $padded, $copy] = array_map(static fn() => new Label(), range(0, 2));
        [$argumentCount, $formalCount, $entry] = [Register::RAX, Register::RCX, Register::RSI];
        $masm->movq($formalCount, $entry);
        $masm->shrq($formalCount, TaggedValue::TAG_SHIFT);
        $masm->untag($entry, $entry);
        $masm->cmpl($argumentCount, $formalCount);
        $masm->j(Condition::Less, $adapt);
        $masm->jmp($entry);
        $masm->bind($adapt);
        $masm->pushq(Register::RBP);
        $masm->movq(Register::RBP, Register::RSP);
        $masm->movq(Register::R10, TaggedValue::UNDEFINED);
        $masm->movl(Register::RDX, $argumentCount);
        $masm->subl($formalCount, $argumentCount);
        $masm->bind($padded);
        $masm->pushq(Register::R10);
        $masm->subl($formalCount, 1);
        $masm->j(Condition::NotEqual, $padded);
        $masm->addl($argumentCount, 2);
        $masm->movl($formalCount, $argumentCount);
        $masm->shlq($formalCount, 3);
        $masm->leaq(Register::RDI, new Operand(Register::RBP, 2 * IsolateData::WORD));
        $masm->addq(Register::RDI, $formalCount);
        $masm->bind($copy);
        $masm->subq(Register::RDI, IsolateData::WORD);
        $masm->pushq(new Operand(Register::RDI));
        $masm->subl($argumentCount, 1);
        $masm->j(Condition::NotEqual, $copy);
        $masm->movl($argumentCount, Register::RDX);
        $masm->call($entry);
        $masm->recordAdaptorReturn();
        $masm->movq(Register::RSP, Register::RBP);
        $masm->popq(Register::RBP);
        $masm->ret();
    }

    private function generateCallConstructor(HeapAssembler $masm): void
    {
        $masm->movq(Register::RDI, new Operand(Register::RSP, IsolateData::WORD));
        $masm->untag(Register::RDI, Register::RDI);
        $masm->movq(Register::RSI, $masm->slot(Register::RDI, ScriptFunction::class, 'code'));
        $masm->movq(Register::RSI, $masm->slot(Register::RSI, CodeObject::class, 'nativeConstruct'));
        $masm->shlq(Register::RSI, 1);
        $masm->shrq(Register::RSI, 1);
        $this->enterFunction();
    }

    private function generateCompactHandles(HeapAssembler $masm): void
    {
        [$loop, $isShared, $isReleased, $move, $done] = array_map(static fn() => new Label(), range(0, 4));
        [$mark, $cursor, $base] = [Register::R14, Register::R15, Register::R12];
        $registers = Register::ALLOCATABLE;
        $doubles = DoubleRegister::ALLOCATABLE;
        $masm->movq(Register::SCRATCH, new Operand(Register::RSP, IsolateData::WORD));
        array_map($masm->pushq(...), $registers);
        $masm->subq(Register::RSP, count($doubles) * IsolateData::WORD);
        foreach ($doubles as $index => $register) {
            $masm->movsd(new Operand(Register::RSP, $index * IsolateData::WORD), $register);
        }
        $masm->movq($mark, Register::SCRATCH);
        $masm->movq($cursor, $mark);
        $masm->movq($base, new Operand(Register::RBP, HandleScope::FRAME_TOP));
        $masm->subq(Register::RSP, 2 * IsolateData::WORD);
        $masm->bind($loop);
        $masm->cmpq($cursor, $base);
        $masm->j(Condition::BelowEqual, $isReleased);
        $masm->subq($cursor, ZendLayout::ZVAL_SIZE);
        $masm->movq(Register::RAX, new Operand($cursor));
        $masm->cmpl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->j(Condition::NotEqual, $isShared);
        $masm->movq(new Operand(Register::RSP), Register::RAX);
        $masm->movl(Register::RCX, new Operand($cursor, ZendLayout::ZVAL_TYPE));
        $masm->movl(new Operand(Register::RSP, IsolateData::WORD), Register::RCX);
        $masm->movq(Register::RDI, Register::RSP);
        $masm->callAligned(IsolateData::field(IsolateData::ZVAL_DESTRUCTOR));
        $masm->jmp($loop);
        $masm->bind($isShared);
        $masm->subl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->jmp($loop);
        $masm->bind($isReleased);
        $masm->movq(Register::RCX, new Operand(Register::RBP, HandleScope::FRAME_PRESSURE));
        $masm->bind($move);
        $masm->cmpq($mark, IsolateData::field(IsolateData::HANDLE_TOP));
        $masm->j(Condition::AboveEqual, $done);
        foreach ([0, IsolateData::WORD] as $offset) {
            $masm->movq(Register::RAX, new Operand($mark, $offset));
            $masm->movq(new Operand($base, $offset), Register::RAX);
        }
        $masm->addq($mark, ZendLayout::ZVAL_SIZE);
        $masm->addq($base, ZendLayout::ZVAL_SIZE);
        $masm->addq(Register::RCX, HandleScope::HANDLE_COST);
        $masm->jmp($move);
        $masm->bind($done);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_TOP), $base);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_PRESSURE), Register::RCX);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->movq(new Operand(Register::RBP, HandleScope::FRAME_APPENDABLE), Register::RAX);
        $masm->addq(Register::RSP, 2 * IsolateData::WORD);
        foreach ($doubles as $index => $register) {
            $masm->movsd($register, new Operand(Register::RSP, $index * IsolateData::WORD));
        }
        $masm->addq(Register::RSP, count($doubles) * IsolateData::WORD);
        array_map($masm->popq(...), array_reverse($registers));
        $masm->ret();
    }

    private function generateRootValue(HeapAssembler $masm): void
    {
        [$isPointer, $done] = [new Label(), new Label()];
        $masm->bind($masm->rootValue);
        $masm->pushq(Register::RAX);
        $masm->pushq(Register::RCX);
        $masm->pushq(Register::R11);
        $masm->movq(Register::RAX, Register::R10);
        $masm->shrq(Register::R10, TaggedValue::TAG_SHIFT);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_OBJECT);
        $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::Equal, $isPointer);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::NotEqual, $done);
        $masm->untag(Register::RAX, Register::RAX);
        $masm->movl(Register::RCX, new Operand(Register::RAX, ZendLayout::GC_INFO));
        $masm->andl(Register::RCX, ZendLayout::IMMUTABLE);
        $masm->j(Condition::NotEqual, $done);
        $masm->movl(Register::RCX, ZendLayout::COUNTED_STRING);
        $masm->bind($isPointer);
        $masm->untag(Register::RAX, Register::RAX);
        $masm->retain(Register::RAX);
        $masm->pushHandle(Register::RAX, Register::RCX, Register::R11);
        $masm->bind($done);
        $masm->popq(Register::R11);
        $masm->popq(Register::RCX);
        $masm->popq(Register::RAX);
        $masm->ret();
    }

    private function generateReleaseHandles(HeapAssembler $masm): void
    {
        [$loop, $isShared, $done, $uncounted] = array_map(static fn() => new Label(), range(0, 3));
        [$result, $resultType, $base] = [Register::R14, Register::R15, Register::R12];
        $masm->pushq(Register::RBP);
        $masm->movq(Register::RBP, Register::RSP);
        $masm->subq(Register::RSP, 6 * IsolateData::WORD);
        $masm->movq($base, Register::R10);
        $masm->movq(new Operand(Register::RBP, -8), Register::RAX);
        $masm->leaq(Register::RDI, new Operand(Register::RBP, -32));
        $masm->call($masm->taggedToZval);
        $masm->movq($result, Register::RAX);
        $masm->movl($resultType, Register::RCX);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $loop);
        $masm->retain($result);
        $masm->bind($loop);
        $masm->movq(Register::RDX, IsolateData::field(IsolateData::HANDLE_TOP));
        $masm->cmpq(Register::RDX, $base);
        $masm->j(Condition::BelowEqual, $done);
        $masm->subq(Register::RDX, ZendLayout::ZVAL_SIZE);
        $masm->movq(IsolateData::field(IsolateData::HANDLE_TOP), Register::RDX);
        $masm->movq(Register::RAX, new Operand(Register::RDX));
        $masm->cmpl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->j(Condition::NotEqual, $isShared);
        $masm->movq(new Operand(Register::RBP, -48), Register::RAX);
        $masm->movl(Register::RCX, new Operand(Register::RDX, ZendLayout::ZVAL_TYPE));
        $masm->movl(new Operand(Register::RBP, -40), Register::RCX);
        $masm->leaq(Register::RDI, new Operand(Register::RBP, -48));
        $masm->callAligned(IsolateData::field(IsolateData::ZVAL_DESTRUCTOR));
        $masm->jmp($loop);
        $masm->bind($isShared);
        $masm->subl(new Operand(Register::RAX, ZendLayout::REFCOUNT), 1);
        $masm->jmp($loop);
        $masm->bind($done);
        $masm->movl(Register::RCX, $resultType);
        $masm->andl(Register::RCX, ZendLayout::REFCOUNTED_TYPES);
        $masm->j(Condition::Equal, $uncounted);
        $masm->pushHandle($result, $resultType, Register::RCX);
        $masm->bind($uncounted);
        $masm->movq(Register::RAX, new Operand(Register::RBP, -8));
        $masm->movq(Register::RSP, Register::RBP);
        $masm->popq(Register::RBP);
        $masm->ret();
    }

    private function generateToBoolean(HeapAssembler $masm): void
    {
        [$isString, $isFalse, $isTrue, $done, $runtime, $primitive] = array_map(static fn() => new Label(), range(0, 5));
        $general = Register::ALLOCATABLE;
        array_map($masm->pushq(...), $general);
        $masm->movq(Register::RDI, Register::R10);
        $masm->shrq(Register::R10, TaggedValue::TAG_SHIFT);
        $masm->untag(Register::R14, Register::RDI);
        $masm->cmpl(Register::R10, TaggedValue::STRING_TAG_SHORT);
        $masm->j(Condition::Equal, $isString);
        $masm->cmpl(Register::R10, TaggedValue::OBJECT_TAG_SHORT);
        $masm->j(Condition::NotEqual, $primitive);
        $masm->loadClassKind(Register::R15, Register::R14);
        $masm->jumpUnlessKind(Register::R15, ClassTable::IS_TRUTHY, $runtime);
        $masm->bind($isTrue);
        $masm->xorl(Register::R10, Register::R10);
        $masm->addl(Register::R10, 1);
        $masm->bind($done);
        array_map($masm->popq(...), array_reverse($general));
        $masm->ret();
        $masm->bind($primitive);
        $masm->movq(Register::R10, TaggedValue::TRUE);
        $masm->cmpq(Register::RDI, Register::R10);
        $masm->j(Condition::Equal, $isTrue);
        $masm->bind($isFalse);
        $masm->xorl(Register::R10, Register::R10);
        $masm->jmp($done);
        $masm->bind($isString);
        $masm->cmpq(new Operand(Register::R14, ZendLayout::STRING_LENGTH), 0);
        $masm->j(Condition::NotEqual, $isTrue);
        $masm->jmp($isFalse);
        $masm->bind($runtime);
        $doubles = DoubleRegister::ALLOCATABLE;
        $masm->subq(Register::RSP, count($doubles) * IsolateData::WORD);
        foreach ($doubles as $index => $register) {
            $masm->movsd(new Operand(Register::RSP, $index * IsolateData::WORD), $register);
        }
        $masm->pushq(Register::RDI);
        $masm->movl(Register::R10, 1);
        $masm->movq(Register::R11, IsolateData::field(IsolateData::TRUTHY_METHOD));
        $masm->call($masm->callRuntime);
        $masm->addq(Register::RSP, IsolateData::WORD);
        foreach ($doubles as $index => $register) {
            $masm->movsd($register, new Operand(Register::RSP, $index * IsolateData::WORD));
        }
        $masm->addq(Register::RSP, count($doubles) * IsolateData::WORD);
        $masm->movq(Register::RDI, Register::RAX);
        $masm->jmp($primitive);
    }
}
