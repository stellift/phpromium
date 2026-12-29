<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

enum DoubleRegister: int
{
    case XMM0 = 0;
    case XMM1 = 1;
    case XMM2 = 2;
    case XMM3 = 3;
    case XMM4 = 4;
    case XMM5 = 5;
    case XMM6 = 6;
    case XMM7 = 7;
    case XMM8 = 8;
    case XMM9 = 9;
    case XMM10 = 10;
    case XMM11 = 11;
    case XMM12 = 12;
    case XMM13 = 13;
    case XMM14 = 14;
    case XMM15 = 15;

    public const self SCRATCH = self::XMM15;
    public const array ALLOCATABLE = [
        self::XMM0, self::XMM1, self::XMM2, self::XMM3, self::XMM4, self::XMM5, self::XMM6, self::XMM7,
        self::XMM8, self::XMM9, self::XMM10, self::XMM11, self::XMM12, self::XMM13, self::XMM14,
    ];
}
