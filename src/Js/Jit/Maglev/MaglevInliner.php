<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Runtime\ScriptFunction;

final class MaglevInliner
{
    private const MAX_INLINE_DEPTH = 1;
    private const MAX_INLINE_DEPTH_SMALL = 10;
    private const MAX_INLINED_SIZE = 35;
    private const MAX_INLINED_SIZE_CUMULATIVE = 300;
    private const MAX_INLINED_SIZE_SMALL = 9;
    private const MAX_INLINED_SIZE_SMALL_TOTAL = 1000;

    private int $inlinedSize = 0;
    private int $inlinedSizeSmall = 0;

    public function __construct(private readonly Graph $graph, private readonly MaglevCompilationInfo $info) {}

    public static function canInlineCall(ScriptFunction $target, int $inliningDepth): bool
    {
        $target->code->ensureBytecode();
        $size = count($target->code->instructions);
        $isSmall = $size <= self::MAX_INLINED_SIZE_SMALL;

        return $size <= self::MAX_INLINED_SIZE
            && $inliningDepth <= ($isSmall ? self::MAX_INLINE_DEPTH_SMALL : self::MAX_INLINE_DEPTH)
            && BytecodeAnalysis::hasFeedback($target->code);
    }

    public function run(): void
    {
        while (!$this->graph->inlineableCalls->isEmpty() && $this->hasSmallBudget()) {
            $this->inlineCallSites();
            (new MaglevGraphOptimizer($this->graph))->run();
        }
    }

    private function hasSmallBudget(): bool
    {
        return $this->inlinedSizeSmall < self::MAX_INLINED_SIZE_SMALL_TOTAL;
    }

    private function inlineCallSites(): void
    {
        while (!$this->graph->inlineableCalls->isEmpty() && $this->hasSmallBudget()) {
            $callSite = $this->graph->inlineableCalls->extract();
            $size = $callSite->bytecodeSize();
            $isSmall = $size <= self::MAX_INLINED_SIZE_SMALL;
            if (!$isSmall && $this->inlinedSize + $size > self::MAX_INLINED_SIZE_CUMULATIVE) {
                continue;
            }
            if (!$this->buildInlineFunction($callSite)) {
                continue;
            }
            $isSmall ? $this->inlinedSizeSmall += $size : $this->inlinedSize += $size;
        }
    }

    private function buildInlineFunction(MaglevCallSiteInfo $callSite): bool
    {
        $call = $callSite->call;
        $callBlock = array_find($this->graph->blocks, static fn(BasicBlock $block) => in_array($call, $block->nodes, true));
        if ($callBlock === null) {
            return false;
        }
        $control = $callBlock->control;
        $nodes = $callBlock->nodes;
        $remainingNodes = $callBlock->splitAt($call);
        $savedBlocks = $this->truncateGraphAt($callBlock);
        $innerInfo = $this->info->forInlinedFunction($callSite->target());
        $builder = new MaglevGraphBuilder($innerInfo, $this->graph, $callSite);
        try {
            $returned = $builder->buildInlineFunction($callBlock);
        } catch (MaglevBailout) {
            $callBlock->nodes = $nodes;
            $callBlock->control = $control;
            $this->truncateGraphAt($callBlock);
            array_push($this->graph->blocks, ...$savedBlocks);

            return false;
        }
        $this->info->absorb($innerInfo);
        if ($returned !== null) {
            $call->overwriteWith($returned);
            $finalBlock = $builder->finishInlinedBlockForCaller($control, $remainingNodes);
            foreach ($control->successors() as $successor) {
                $successor->replacePredecessor($callBlock, $finalBlock);
            }
        }
        array_push($this->graph->blocks, ...$savedBlocks);
        $returned === null ? $this->graph->removeUnreachableBlocks() : $this->graph->resolveInputs();

        return true;
    }

    /** @return list<BasicBlock> */
    private function truncateGraphAt(BasicBlock $block): array
    {
        return array_splice($this->graph->blocks, array_search($block, $this->graph->blocks, true) + 1);
    }
}
