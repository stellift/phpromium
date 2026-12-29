<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

enum Register: int
{
    case RAX = 0;
    case RCX = 1;
    case RDX = 2;
    case RBX = 3;
    case RSP = 4;
    case RBP = 5;
    case RSI = 6;
    case RDI = 7;
    case R8 = 8;
    case R9 = 9;
    case R10 = 10;
    case R11 = 11;
    case R12 = 12;
    case R13 = 13;
    case R14 = 14;
    case R15 = 15;

    public const self SCRATCH = self::R10;
    public const self ROOT = self::R13;
    public const self RETURN = self::RAX;
    public const self DISPATCH_HANDLE = self::R15;
    public const array ALLOCATABLE = [
        self::RAX, self::RCX, self::RDX, self::RBX, self::RSI, self::RDI,
        self::R8, self::R9, self::R11, self::R12, self::R14, self::R15,
    ];
}
