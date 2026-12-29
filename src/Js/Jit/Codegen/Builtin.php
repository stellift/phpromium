<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

enum Builtin: int
{
    case LoadNamed = 0;
    case LoadSpecialNamed = 1;
    case LoadLength = 2;
    case LoadKeyed = 3;
    case StoreNamed = 4;
    case StoreKeyed = 5;
    case StoreScopeSlot = 6;
    case StrictEqual = 7;
    case LooseEqual = 8;
    case LoadScopeSlot = 9;
    case CallFunction = 10;
    case CallRuntime = 11;
    case RootValue = 12;
    case ReleaseHandles = 13;
    case ToBoolean = 14;
    case LoadOwnNamed = 15;
    case Add = 16;
    case Subtract = 17;
    case Multiply = 18;
    case Divide = 19;
    case Modulo = 20;
    case BitAnd = 21;
    case BitOr = 22;
    case BitXor = 23;
    case ShiftLeft = 24;
    case ShiftRight = 25;
    case ShiftRightUnsigned = 26;
    case Less = 27;
    case LessOrEqual = 28;
    case Greater = 29;
    case GreaterOrEqual = 30;
    case Increment = 31;
    case Decrement = 32;
    case Negate = 33;
    case BitNot = 34;
    case TypeOf = 35;
    case CloneObject = 36;
    case NewObject = 37;
    case FastNewObject = 38;
    case CallConstructor = 39;
    case CreateObjectLiteral = 40;
    case CreateArray = 41;
    case PushScope = 42;
    case NewFunction = 43;
    case ArrayPush = 44;
    case IteratorNext = 45;
    case CompactHandles = 46;
    case ConstructResult = 47;
    case HasProperty = 48;
    case RequireObject = 49;
    case DefineField = 50;
    case NewSuperObject = 51;
    case SuperConstructResult = 52;
    case DerivedConstructorResult = 53;

    public function returnsHandle(): bool
    {
        return in_array($this, [self::Add, self::CloneObject, self::NewObject, self::PushScope, self::NewFunction], true);
    }
}
