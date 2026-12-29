<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\StackSlot;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;
use Phpromium\Js\Runtime\Conversions;

final readonly class FrameDescription
{
    private function __construct(private IsolateData $data, private int $stackTop, private int $framePointer) {}

    public static function innermost(IsolateData $data): self
    {
        return new self($data, self::savedRegister($data, Register::RSP), self::savedRegister($data, Register::RBP));
    }

    private static function savedRegister(IsolateData $data, Register $register): int
    {
        return $data->read(IsolateData::REGISTERS + $register->value * IsolateData::WORD);
    }

    public function caller(): self
    {
        return new self($this->data, $this->stackTop, $this->readFrame(0));
    }

    public function callerPc(): int
    {
        return $this->readFrame(IsolateData::WORD);
    }

    public function isEntryFrame(): bool
    {
        return $this->framePointer === 0;
    }

    public function readStack(int $offset): int
    {
        return $this->data->read(IsolateData::STACK_COPY + $offset);
    }

    private function readFrame(int $offset): int
    {
        return $this->readStack($this->framePointer - $this->stackTop + $offset);
    }

    public function argument(int $index): mixed
    {
        return TaggedValue::decode($this->readFrame(StackSlot::argument($index)->offset));
    }

    /** @return list<mixed> */
    public function arguments(): array
    {
        $count = $this->isEntryFrame() || $this->caller()->isEntryFrame() ? 0 : $this->readFrame(HandleScope::FRAME_ARGUMENT_COUNT) & 0xFFFF_FFFF;

        return $count === 0 ? [] : array_map($this->argument(...), range(0, $count - 1));
    }

    public function valueOf(Input $input): mixed
    {
        $location = $input->location;
        if ($location instanceof Constant) {
            return is_float($location->value) ? Conversions::normalize($location->value) : $location->value;
        }
        $bits = match (true) {
            $location instanceof Register => self::savedRegister($this->data, $location),
            $location instanceof DoubleRegister => $this->data->read(IsolateData::DOUBLE_REGISTERS + $location->value * IsolateData::WORD),
            default => $this->readFrame($location->offset),
        };

        return match ($input->node->representation()) {
            ValueRepresentation::Tagged => TaggedValue::decode($bits),
            ValueRepresentation::Int32 => TaggedValue::signExtend($bits & 0xFFFF_FFFF),
            ValueRepresentation::Uint32 => $bits & 0xFFFF_FFFF,
            ValueRepresentation::Float64 => Conversions::normalize(TaggedValue::bitsToDouble($bits)),
        };
    }
}
