<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Jit\Codegen\DeoptimizeKind;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\JSDispatchTable;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\NativeCode;
use Phpromium\Js\Runtime\ScriptFunction;

final class Deoptimizer
{
    /** @var array<int,DeoptInfo> */
    private array $deoptInfos = [];

    public function __construct(private readonly IsolateData $data, private readonly JSDispatchTable $dispatchTable) {}

    public function register(NativeCode $code): void
    {
        $this->deoptInfos += $code->deoptInfos;
    }

    public function kind(): DeoptimizeKind
    {
        return DeoptimizeKind::from($this->data->read(IsolateData::DEOPT_KIND));
    }

    public function eagerDeoptInfo(): EagerDeoptInfo
    {
        return $this->deoptInfos[$this->data->read(IsolateData::DEOPT_PC)];
    }

    /** @return non-empty-list<TranslatedFrame> */
    public function computeOutputFrames(ScriptFunction $outermost): array
    {
        $isEager = $this->kind() === DeoptimizeKind::Eager;
        $input = FrameDescription::innermost($this->data);
        $callerInfos = [];
        $callerFrames = [];
        $frame = $input;
        $returnAddress = $isEager ? $frame->callerPc() : $input->readStack(0);
        $frame = $isEager ? $frame->caller() : $frame;
        while (!$frame->isEntryFrame()) {
            $callerInfos[] = $this->deoptInfos[$returnAddress];
            $callerFrames[] = $frame;
            $returnAddress = $frame->callerPc();
            $frame = $frame->caller();
        }
        $frames = $isEager
            ? $this->translate($this->eagerDeoptInfo(), $input)
            : [$this->translateInterpreterEntry($callerInfos[0]->target ?? $outermost, $input)];
        foreach ($callerInfos as $index => $info) {
            array_push($frames, ...$this->translate($info, $callerFrames[$index]));
        }

        return $frames;
    }

    /** @return non-empty-list<TranslatedFrame> */
    private function translate(DeoptInfo $info, FrameDescription $description): array
    {
        $values = array_map($description->valueOf(...), $info->inputs);
        $frames = [];
        foreach ($info->frame->withParents() as $frame) {
            $live = array_combine(array_keys($frame->registers), array_splice($values, 0, count($frame->registers)));
            $registers = $live + $this->undefinedRegisters($frame->function);
            $frames[] = new TranslatedFrame($frame->function, $frame->pc, $registers, $frame->resultRegister);
        }

        return $frames;
    }

    private function translateInterpreterEntry(ScriptFunction $function, FrameDescription $frame): TranslatedFrame
    {
        $registers = $this->undefinedRegisters($function);
        for ($index = 0; $index < $function->code->literal->parameterCount; $index++) {
            $registers[$index] = TaggedValue::decode($frame->readStack(($index + 1) * IsolateData::WORD));
        }

        return new TranslatedFrame($function, 0, $registers, null);
    }

    /** @return array<int,null> */
    private function undefinedRegisters(ScriptFunction $function): array
    {
        return $function->code->registerCount > 0 ? array_fill(0, $function->code->registerCount, null) : [];
    }
}
