<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Operand;
use Phpromium\Js\Jit\Codegen\Register;

final readonly class StackSlot
{
    private const FIRST_ARGUMENT_OFFSET = 16;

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
