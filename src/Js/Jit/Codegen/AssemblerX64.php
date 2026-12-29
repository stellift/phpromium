<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

class AssemblerX64
{
    private const SCALAR_DOUBLE = "\xF2";
    private const PACKED_DOUBLE = "\x66";

    private string $buffer = '';

    public function pcOffset(): int
    {
        return strlen($this->buffer);
    }

    public function code(): string
    {
        return $this->buffer;
    }

    public function bind(Label $label): void
    {
        $label->position = strlen($this->buffer);
        foreach ($label->fixups as $fixup) {
            $bytes = pack('V', $label->position - $fixup - 4);
            for ($index = 0; $index < 4; $index++) {
                $this->buffer[$fixup + $index] = $bytes[$index];
            }
        }
        $label->fixups = [];
    }

    public function align(int $size): void
    {
        $this->buffer .= str_repeat("\x90", -strlen($this->buffer) & ($size - 1));
    }

    private function emit(string $opcode, int $register, Register|DoubleRegister|Operand $target, bool $isWide = false, string $prefix = ''): void
    {
        $isMemory = $target instanceof Operand;
        $base = $isMemory ? $target->base->value : $target->value;
        $rex = ($isWide ? 8 : 0) | ($register & 8) >> 1 | $base >> 3;
        $this->buffer .= $prefix . ($rex !== 0 ? chr(0x40 | $rex) : '') . $opcode;
        $modRm = ($register & 7) << 3 | $base & 7;
        if (!$isMemory) {
            $this->buffer .= chr(0xC0 | $modRm);
            return;
        }
        $isShort = $target->displacement >= -128 && $target->displacement <= 127;
        $this->buffer .= chr(($isShort ? 0x40 : 0x80) | $modRm)
            . (($base & 7) === Register::RSP->value ? "\x24" : '')
            . ($isShort ? chr($target->displacement & 0xFF) : pack('V', $target->displacement));
    }

    private function emitArithmetic(int $operation, Register|Operand $target, Register|Operand|int $source, bool $isWide): void
    {
        if ($source instanceof Register) {
            $this->emit(chr($operation << 3 | 1), $source->value, $target, $isWide);
        } elseif ($source instanceof Operand) {
            $this->emit(chr($operation << 3 | 3), $target->value, $source, $isWide);
        } elseif ($source >= -128 && $source <= 127) {
            $this->emit("\x83", $operation, $target, $isWide);
            $this->buffer .= chr($source & 0xFF);
        } else {
            $this->emit("\x81", $operation, $target, $isWide);
            $this->buffer .= pack('V', $source);
        }
    }

    public function addl(Register|Operand $target, Register|int $source): void
    {
        $this->emitArithmetic(0, $target, $source, false);
    }

    public function orl(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(1, $target, $source, false);
    }

    public function andl(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(4, $target, $source, false);
    }

    public function subl(Register|Operand $target, Register|int $source): void
    {
        $this->emitArithmetic(5, $target, $source, false);
    }

    public function xorl(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(6, $target, $source, false);
    }

    public function cmpl(Register|Operand $left, Register|Operand|int $right): void
    {
        $this->emitArithmetic(7, $left, $right, false);
    }

    public function addq(Register|Operand $target, Register|Operand|int $source): void
    {
        $this->emitArithmetic(0, $target, $source, true);
    }

    public function andq(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(4, $target, $source, true);
    }

    public function orq(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(1, $target, $source, true);
    }

    public function subq(Register|Operand $target, Register|int $source): void
    {
        $this->emitArithmetic(5, $target, $source, true);
    }

    public function xorq(Register $target, Register|int $source): void
    {
        $this->emitArithmetic(6, $target, $source, true);
    }

    public function cmpq(Register|Operand $left, Register|Operand|int $right): void
    {
        $this->emitArithmetic(7, $left, $right, true);
    }

    public function testl(Register $left, Register $right): void
    {
        $this->emit("\x85", $right->value, $left);
    }

    public function testq(Register $left, Register $right): void
    {
        $this->emit("\x85", $right->value, $left, true);
    }

    public function imull(Register $target, Register|int $source): void
    {
        if ($source instanceof Register) {
            $this->emit("\x0F\xAF", $target->value, $source);
            return;
        }
        $this->emit("\x69", $target->value, $target);
        $this->buffer .= pack('V', $source);
    }

    public function notl(Register $target): void
    {
        $this->emit("\xF7", 2, $target);
    }

    public function negl(Register $target): void
    {
        $this->emit("\xF7", 3, $target);
    }

    public function idivl(Register $divisor): void
    {
        $this->emit("\xF7", 7, $divisor);
    }

    public function cdq(): void
    {
        $this->buffer .= "\x99";
    }

    public function shll(Register $target, ?int $count = null): void
    {
        $this->emitShift(4, $target, $count, false);
    }

    public function shrl(Register $target, ?int $count = null): void
    {
        $this->emitShift(5, $target, $count, false);
    }

    public function sarl(Register $target, ?int $count = null): void
    {
        $this->emitShift(7, $target, $count, false);
    }

    public function shlq(Register $target, int $count): void
    {
        $this->emitShift(4, $target, $count, true);
    }

    public function shrq(Register $target, int $count): void
    {
        $this->emitShift(5, $target, $count, true);
    }

    private function emitShift(int $operation, Register $target, ?int $count, bool $isWide): void
    {
        $this->emit($count === null ? "\xD3" : "\xC1", $operation, $target, $isWide);
        $this->buffer .= $count === null ? '' : chr($count);
    }

    public function movl(Register|Operand $target, Register|Operand|int $source): void
    {
        if ($target instanceof Operand) {
            $this->emit($source instanceof Register ? "\x89" : "\xC7", $source instanceof Register ? $source->value : 0, $target);
            $this->buffer .= is_int($source) ? pack('V', $source) : '';
            return;
        }
        if (is_int($source)) {
            $this->buffer .= ($target->value > 7 ? "\x41" : '') . chr(0xB8 | $target->value & 7) . pack('V', $source);
            return;
        }
        $this->emit("\x8B", $target->value, $source);
    }

    public function movq(Register|Operand $target, Register|Operand|int $source): void
    {
        if (is_int($source)) {
            $this->buffer .= ($target->value > 7 ? "\x49" : "\x48") . chr(0xB8 | $target->value & 7) . pack('P', $source);
        } elseif ($target instanceof Operand) {
            $this->emit("\x89", $source->value, $target, true);
        } else {
            $this->emit("\x8B", $target->value, $source, true);
        }
    }

    public function movzbl(Register $target, Operand $source): void
    {
        $this->emit("\x0F\xB6", $target->value, $source);
    }

    public function movslq(Register $target, Register $source): void
    {
        $this->emit("\x63", $target->value, $source, true);
    }

    public function leaq(Register $target, Operand $source): void
    {
        $this->emit("\x8D", $target->value, $source, true);
    }

    public function pushq(Register|Operand $source): void
    {
        if ($source instanceof Operand) {
            $this->emit("\xFF", 6, $source);
            return;
        }
        $this->buffer .= ($source->value > 7 ? "\x41" : '') . chr(0x50 | $source->value & 7);
    }

    public function popq(Register|Operand $target): void
    {
        if ($target instanceof Operand) {
            $this->emit("\x8F", 0, $target);
            return;
        }
        $this->buffer .= ($target->value > 7 ? "\x41" : '') . chr(0x58 | $target->value & 7);
    }

    public function call(Register|Operand|Label $target): void
    {
        if ($target instanceof Label) {
            $this->emitJump("\xE8", $target);
            return;
        }
        $this->emit("\xFF", 2, $target);
    }

    public function jmp(Register|Operand|Label $target): void
    {
        if ($target instanceof Label) {
            $this->emitJump("\xE9", $target);
            return;
        }
        $this->emit("\xFF", 4, $target);
    }

    public function j(Condition $condition, Label $target): void
    {
        $this->emitJump("\x0F" . chr(0x80 | $condition->value), $target);
    }

    private function emitJump(string $opcode, Label $target): void
    {
        $this->buffer .= $opcode;
        if ($target->position === null) {
            $target->fixups[] = strlen($this->buffer);
        }
        $this->buffer .= pack('V', $target->position === null ? 0 : $target->position - strlen($this->buffer) - 4);
    }

    public function ret(): void
    {
        $this->buffer .= "\xC3";
    }

    public function clc(): void
    {
        $this->buffer .= "\xF8";
    }

    public function stc(): void
    {
        $this->buffer .= "\xF9";
    }

    public function repeCmpsb(): void
    {
        $this->buffer .= "\xFC\xF3\xA6";
    }

    public function repMovsb(): void
    {
        $this->buffer .= "\xF3\xA4";
    }

    public function movb(Operand $target, int $source): void
    {
        $this->emit("\xC6", 0, $target);
        $this->buffer .= chr($source);
    }

    public function sqrtsd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x51", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function repmovsq(): void
    {
        $this->buffer .= "\xFC\xF3\x48\xA5";
    }

    public function movsd(DoubleRegister|Operand $target, DoubleRegister|Operand $source): void
    {
        match (true) {
            $target instanceof Operand => $this->emit("\x0F\x11", $source->value, $target, false, self::SCALAR_DOUBLE),
            $source instanceof Operand => $this->emit("\x0F\x10", $target->value, $source, false, self::SCALAR_DOUBLE),
            default => $this->emit("\x0F\x28", $target->value, $source, false, self::PACKED_DOUBLE),
        };
    }

    public function movqToDouble(DoubleRegister $target, Register $source): void
    {
        $this->emit("\x0F\x6E", $target->value, $source, true, self::PACKED_DOUBLE);
    }

    public function movqFromDouble(Register $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x7E", $source->value, $target, true, self::PACKED_DOUBLE);
    }

    public function addsd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x58", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function mulsd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x59", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function subsd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x5C", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function divsd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x5E", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function xorpd(DoubleRegister $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x57", $target->value, $source, false, self::PACKED_DOUBLE);
    }

    public function ucomisd(DoubleRegister $left, DoubleRegister $right): void
    {
        $this->emit("\x0F\x2E", $left->value, $right, false, self::PACKED_DOUBLE);
    }

    public function cvtlsi2sd(DoubleRegister $target, Register $source): void
    {
        $this->emit("\x0F\x2A", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function cvtqsi2sd(DoubleRegister $target, Register $source): void
    {
        $this->emit("\x0F\x2A", $target->value, $source, true, self::SCALAR_DOUBLE);
    }

    public function cvttsd2si(Register $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x2C", $target->value, $source, false, self::SCALAR_DOUBLE);
    }

    public function cvttsd2siq(Register $target, DoubleRegister $source): void
    {
        $this->emit("\x0F\x2C", $target->value, $source, true, self::SCALAR_DOUBLE);
    }

    public function fldD(Operand $source): void
    {
        $this->emit("\xDD", 0, $source);
    }

    public function fstpD(Operand $target): void
    {
        $this->emit("\xDD", 3, $target);
    }

    public function fstp(int $index): void
    {
        $this->buffer .= "\xDD" . chr(0xD8 | $index);
    }

    public function fprem(): void
    {
        $this->buffer .= "\xD9\xF8";
    }

    public function fnstswAx(): void
    {
        $this->buffer .= "\xDF\xE0";
    }

    public function sahf(): void
    {
        $this->buffer .= "\x9E";
    }
}
