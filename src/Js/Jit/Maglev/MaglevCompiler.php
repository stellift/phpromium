<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Closure;
use Phpromium\Js\Jit\Codegen\CodeSpace;
use Phpromium\Js\Jit\Deoptimizer\TranslationArrayBuilder;

final class MaglevCompiler
{
    private const MAX_STACK_SLOTS = 500;

    public function __construct(private readonly CodeSpace $codeSpace, private readonly RuntimeMethods $methods) {}

    /** @param ?Closure(UnlinkedCode): void $store receives the code if it does not depend on the state of this run */
    public function compile(MaglevCompilationInfo $info, ?Closure $store = null): NativeCode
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
        $code = $this->finish($masm, $info);
        $native = $code->installedAt($this->codeSpace->install($code->instructions), $info->function, $graph->callees(), $info->dependencies, $info->isScopeSpecialized);
        if ($store !== null && $native->isIndependent()) {
            $store($code);
        }

        return $native;
    }

    private function finish(MaglevAssembler $masm, MaglevCompilationInfo $info): UnlinkedCode
    {
        $translations = new TranslationArrayBuilder($info->function);
        $words = array_map($translations->add(...), $masm->deoptInfos);
        $constants = [];
        $offsets = [];
        foreach ($masm->embeddedConstants as $offset => $value) {
            $key = is_string($value) ? "string$value" : 'object' . spl_object_id($value);
            $constants[$key] ??= [count($constants), $value];
            $offsets[$offset] = $constants[$key][0];
        }

        return new UnlinkedCode(
            $masm->code(),
            $offsets,
            $masm->embeddedMethods,
            array_column($constants, 1),
            $translations->literals,
            $words,
            $info->entryRegisters(),
            $info->analysis->scopeRegister,
        );
    }
}
