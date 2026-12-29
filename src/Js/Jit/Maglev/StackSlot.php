<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;

final readonly class StackSlot
{
    public const FUNCTION_INDEX = -2;
    public const RECEIVER_INDEX = -1;
    private const FIRST_ARGUMENT_OFFSET = 32;

    public function __construct(public int $offset) {}

    public static function argument(int $index): self
    {
        return new self(self::FIRST_ARGUMENT_OFFSET + $index * IsolateData::WORD);
    }

    public static function local(int $index): self
    {
        return new self(-($index + 1) * IsolateData::WORD);
    }

    public function isLocal(): bool
    {
        return $this->offset < 0;
    }

    public function operand(): Operand
    {
        return new Operand(Register::RBP, $this->offset);
    }
}
