<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\ScriptFunction;

final class TranslationArrayBuilder
{
    public const LITERAL = 0;
    public const REGISTER = 1;
    public const DOUBLE_REGISTER = 2;
    public const STACK_SLOT = 3;
    public const TAGGED = 0;
    public const INT32 = 1;
    public const UINT32 = 2;
    public const FLOAT64 = 3;
    public const KIND_MASK = 3;
    public const REPRESENTATION_SHIFT = 2;
    public const PAYLOAD_SHIFT = 4;

    private const NONE = -1;
    private const OWN_FUNCTION = -2;
    private const LOOP_ENTRY = 1;
    private const CONSTRUCTING = 2;
    private const SUPER_CALL = 4;

    /** @var list<mixed> */
    public private(set) array $literals = [];
    /** @var array<string,int> */
    private array $literalIndices = [];

    public function __construct(private readonly ScriptFunction $function) {}

    public function add(DeoptInfo $info): string
    {
        $frames = $info->frame->withParents();
        $words = [
            $info instanceof EagerDeoptInfo ? array_search($info->reason, DeoptimizeReason::cases(), true) : self::NONE,
            $info instanceof LazyDeoptInfo ? $this->functionIndex($info->target) : self::NONE,
            count($frames),
        ];
        $position = 0;
        foreach ($frames as $frame) {
            array_push(
                $words,
                $this->functionIndex($frame->function),
                $frame->pc,
                $frame->resultRegister ?? self::NONE,
                ($frame->isLoopEntry ? self::LOOP_ENTRY : 0) | ($frame->isConstructing ? self::CONSTRUCTING : 0) | ($frame->isSuperCall ? self::SUPER_CALL : 0),
                $frame->scopeRegister ?? self::NONE,
                $frame->handler,
                count($frame->registers),
            );
            foreach ($frame->registers as $register => $node) {
                $words[] = $register;
                $words[] = $this->describe($info->inputs[$position++]);
            }
        }

        return pack('l*', ...$words);
    }

    private function describe(Input $input): int
    {
        $location = $input->location;
        [$kind, $payload] = match (true) {
            $location instanceof Constant => [self::LITERAL, $this->literalIndex(is_float($location->value) ? Conversions::normalize($location->value) : $location->value)],
            $location instanceof Register => [self::REGISTER, $location->value],
            $location instanceof DoubleRegister => [self::DOUBLE_REGISTER, $location->value],
            default => [self::STACK_SLOT, $location->offset],
        };
        $representation = match ($input->node->representation()) {
            ValueRepresentation::Tagged => self::TAGGED,
            ValueRepresentation::Int32 => self::INT32,
            ValueRepresentation::Uint32 => self::UINT32,
            ValueRepresentation::Float64 => self::FLOAT64,
        };

        return $kind | $representation << self::REPRESENTATION_SHIFT | $payload << self::PAYLOAD_SHIFT;
    }

    private function functionIndex(?ScriptFunction $function): int
    {
        return match ($function) {
            null => self::NONE,
            $this->function => self::OWN_FUNCTION,
            default => $this->literalIndex($function),
        };
    }

    private function literalIndex(mixed $value): int
    {
        $key = match (true) {
            is_object($value) => 'object' . spl_object_id($value),
            is_string($value) => "string$value",
            is_float($value) => 'float' . TaggedValue::doubleToBits($value),
            default => var_export($value, true),
        };
        if (!isset($this->literalIndices[$key])) {
            $this->literalIndices[$key] = count($this->literals);
            $this->literals[] = $value;
        }

        return $this->literalIndices[$key];
    }

    /** @param list<mixed> $literals */
    public static function read(string $translation, array $literals, ScriptFunction $function): DeoptTranslation
    {
        $words = array_values(unpack('l*', $translation));
        $functionAt = static fn(int $index) => match ($index) {
            self::NONE => null,
            self::OWN_FUNCTION => $function,
            default => $literals[$index],
        };
        $frames = [];
        for ($position = 3; count($frames) < $words[2]; $position += 7 + $count * 2) {
            [$owner, $pc, $resultRegister, $flags, $scopeRegister, $handler, $count] = array_slice($words, $position, 7);
            $registers = [];
            for ($index = 0; $index < $count; $index++) {
                $registers[$words[$position + 7 + $index * 2]] = $words[$position + 8 + $index * 2];
            }
            $frames[] = new FrameTranslation(
                $functionAt($owner),
                $pc,
                $registers,
                $resultRegister === self::NONE ? null : $resultRegister,
                ($flags & self::LOOP_ENTRY) !== 0,
                $scopeRegister === self::NONE ? null : $scopeRegister,
                $handler,
                ($flags & self::CONSTRUCTING) !== 0,
                ($flags & self::SUPER_CALL) !== 0,
            );
        }

        return new DeoptTranslation($frames, $words[0] === self::NONE ? null : DeoptimizeReason::cases()[$words[0]], $functionAt($words[1]), $literals);
    }
}
