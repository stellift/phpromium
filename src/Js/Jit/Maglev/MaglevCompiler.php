<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\CodeSpace;

final class MaglevCompiler
{
    private const MAX_STACK_SLOTS = 500;

    public function __construct(private readonly CodeSpace $codeSpace, private readonly RuntimeMethods $methods) {}

    public function compile(MaglevCompilationInfo $info): NativeCode
    {
        $graph = (new MaglevGraphBuilder($info))->build();
        (new MaglevInliner($graph, $info))->run();
        (new MaglevPhiRepresentationSelector($graph))->run();
        (new AnyUseMarking($graph))->sweepDeadNodes();
        (new PropagateTruncationProcessor($graph))->run();
        (new TruncationProcessor($graph))->run();
        (new AnyUseMarking($graph))->sweepDeadNodes();
        (new LiveRangeAndNextUseProcessor($graph))->run();
        (new StraightForwardRegisterAllocator($graph))->run();
        if ($graph->stackSlots > self::MAX_STACK_SLOTS) {
            throw new MaglevBailout('frame too large');
        }
        $masm = (new MaglevCodeGenerator($graph, $this->methods))->assemble();
        $code = $masm->code();
        $address = $this->codeSpace->install($code);
        $deoptInfos = [];
        foreach ($masm->deoptInfos as $offset => $deoptInfo) {
            $deoptInfos[$address + $offset] = $deoptInfo;
        }

        return new NativeCode($info, $address, strlen($code), $deoptInfos, $graph->callees(), $graph->heapConstants());
    }
}
