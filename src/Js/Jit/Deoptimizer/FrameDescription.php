<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\StackSlot;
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

    /** @param list<mixed> $literals */
    public function valueOf(int $value, array $literals): mixed
    {
        $payload = $value >> TranslationArrayBuilder::PAYLOAD_SHIFT;
        $kind = $value & TranslationArrayBuilder::KIND_MASK;
        if ($kind === TranslationArrayBuilder::LITERAL) {
            return $literals[$payload];
        }
        $bits = match ($kind) {
            TranslationArrayBuilder::REGISTER => $this->data->read(IsolateData::REGISTERS + $payload * IsolateData::WORD),
            TranslationArrayBuilder::DOUBLE_REGISTER => $this->data->read(IsolateData::DOUBLE_REGISTERS + $payload * IsolateData::WORD),
            TranslationArrayBuilder::STACK_SLOT => $this->readFrame($payload),
        };

        return match ($value >> TranslationArrayBuilder::REPRESENTATION_SHIFT & 3) {
            TranslationArrayBuilder::TAGGED => TaggedValue::decode($bits),
            TranslationArrayBuilder::INT32 => TaggedValue::signExtend($bits & 0xFFFF_FFFF),
            TranslationArrayBuilder::UINT32 => $bits & 0xFFFF_FFFF,
            TranslationArrayBuilder::FLOAT64 => Conversions::normalize(TaggedValue::bitsToDouble($bits)),
        };
    }
}
