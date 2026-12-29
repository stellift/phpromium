<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

final class HandleScope
{
    public const HANDLE_COST = 64;
    public const MAX_PRESSURE = 0x100_0000;
    public const BUFFER_SIZE = 0x200_0000;
    public const FRAME_WORDS = 2;
    public const FRAME_TOP = -8;
    public const FRAME_PRESSURE = -16;
}
