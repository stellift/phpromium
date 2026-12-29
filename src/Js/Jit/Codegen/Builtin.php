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
}
