<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Frame;
use Phpromium\Js\Jit\Codegen\DeoptimizeKind;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\JSDispatchTable;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\NativeCode;
use Phpromium\Js\Jit\Maglev\StackSlot;
use Phpromium\Js\Runtime\ScriptFunction;

final class Deoptimizer
{
    /** @var array<int,DeoptInfo> */
    private array $deoptInfos = [];
    /** @var list<list<mixed>> values that the code of a frame may still refer to, even if a newer version replaced it */
    private array $heapConstants = [];

    /** @param list<int> $adaptorReturns */
    public function __construct(private readonly IsolateData $data, private readonly JSDispatchTable $dispatchTable, private readonly array $adaptorReturns) {}

    public function register(NativeCode $code): void
    {
        $this->deoptInfos += $code->deoptInfos;
        $this->heapConstants[] = $code->heapConstants;
    }

    public function kind(): DeoptimizeKind
    {
        return DeoptimizeKind::from($this->data->read(IsolateData::DEOPT_KIND));
    }

    public function calleeName(): string
    {
        $frame = ($this->deoptInfos[$this->data->read(IsolateData::CALLER_PC)] ?? null)?->frame;
        if ($frame === null) {
            return 'value';
        }
        $code = $frame->function->code;
        $code->ensureBytecode();

        return $code->calleeNames[$frame->pc - 1] ?? 'value';
    }

    public function eagerDeoptInfo(): EagerDeoptInfo
    {
        return $this->deoptInfos[$this->data->read(IsolateData::DEOPT_PC)];
    }

    /** @return list<TranslatedFrame> frames that remain after an exception, starting with the one that handles it */
    public function computeHandlingFrames(): array
    {
        [$infos, $descriptions] = $this->callerFrames();
        foreach ($infos as $index => $info) {
            if ($info->frame->handler !== Frame::NO_HANDLER) {
                return array_merge(...array_map($this->translate(...), array_slice($infos, $index), array_slice($descriptions, $index)));
            }
        }

        return [];
    }

    /** @return non-empty-list<TranslatedFrame> */
    public function computeOutputFrames(ScriptFunction $outermost): array
    {
        $input = FrameDescription::innermost($this->data);
        [$callerInfos, $callerFrames] = $this->callerFrames();
        $frames = $this->kind() === DeoptimizeKind::Eager
            ? $this->translate($this->eagerDeoptInfo(), $input)
            : [$this->translateInterpreterEntry($callerInfos[0]->target ?? $outermost, $input)];
        foreach ($callerInfos as $index => $info) {
            array_push($frames, ...$this->translate($info, $callerFrames[$index]));
        }

        return $frames;
    }

    /** @return array{list<DeoptInfo>,list<FrameDescription>} native frames that wait for a call */
    private function callerFrames(): array
    {
        $isEager = $this->kind() === DeoptimizeKind::Eager;
        $input = FrameDescription::innermost($this->data);
        $callerInfos = [];
        $callerFrames = [];
        $frame = $input;
        $returnAddress = $isEager ? $frame->callerPc() : $input->readStack(0);
        $frame = $isEager ? $frame->caller() : $frame;
        while (!$frame->isEntryFrame()) {
            if (!in_array($returnAddress, $this->adaptorReturns, true)) {
                $callerInfos[] = $this->deoptInfos[$returnAddress];
                $callerFrames[] = $frame;
            }
            $returnAddress = $frame->callerPc();
            $frame = $frame->caller();
        }

        return [$callerInfos, $callerFrames];
    }

    /** @return non-empty-list<TranslatedFrame> */
    private function translate(DeoptInfo $info, FrameDescription $description): array
    {
        $values = array_map($description->valueOf(...), $info->inputs);
        $frames = [];
        foreach ($info->frame->withParents() as $frame) {
            $live = array_combine(array_keys($frame->registers), array_splice($values, 0, count($frame->registers)));
            $frames[] = $frame->scopeRegister === null
                ? new TranslatedFrame($frame->function, $frame->pc, $live + $this->initialRegisters($frame->function), $frame->resultRegister)
                : $this->translateGeneric($frame, $live, $description);
        }

        return $frames;
    }

    /** @param array<int,mixed> $live */
    private function translateGeneric(DeoptFrame $frame, array $live, FrameDescription $description): TranslatedFrame
    {
        $function = $description->argument(StackSlot::FUNCTION_INDEX);
        $scope = $live[$frame->scopeRegister] ?? $function->scope;
        unset($live[$frame->scopeRegister]);

        return new TranslatedFrame($function, $frame->pc, $live + $this->initialRegisters($function), $frame->resultRegister, $description->argument(StackSlot::RECEIVER_INDEX), $scope, $frame->handler, $description->arguments(), $frame->isConstructing);
    }

    private function translateInterpreterEntry(ScriptFunction $function, FrameDescription $frame): TranslatedFrame
    {
        $registers = $this->initialRegisters($function);
        for ($index = 0; $index < $function->code->literal->parameterCount; $index++) {
            $registers[$index] = TaggedValue::decode($frame->readStack(($index + 3) * IsolateData::WORD));
        }

        return new TranslatedFrame($function, 0, $registers, null);
    }

    /** @return list<mixed> */
    private function initialRegisters(ScriptFunction $function): array
    {
        return $function->code->initialRegisters;
    }
}
