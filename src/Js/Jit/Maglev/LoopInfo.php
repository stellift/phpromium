<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class LoopInfo
{
    /** @var array<int,ValueNode> */
    public array $usedNodes = [];
    /** @var array<int,array{int,int}> */
    public array $registerUses = [];
    public ?int $firstCall = null;
    public ?int $lastCall = null;

    public function recordCall(int $id): void
    {
        $this->firstCall ??= $id;
        $this->lastCall = $id;
    }

    public function recordUse(ValueNode $node, int $id, bool $needsRegister): void
    {
        $key = spl_object_id($node);
        $this->usedNodes[$key] = $node;
        if ($needsRegister) {
            $this->registerUses[$key] = [min($id, $this->registerUses[$key][0] ?? $id), $id];
        }
    }

    public function absorb(self $inner, int $firstId): void
    {
        foreach ($inner->registerUses as $key => [$first, $last]) {
            if ($inner->usedNodes[$key]->id >= $firstId) {
                continue;
            }
            $this->recordUse($inner->usedNodes[$key], $first, true);
            $this->registerUses[$key][1] = $last;
        }
        if ($inner->firstCall !== null) {
            $this->recordCall($inner->firstCall);
            $this->lastCall = $inner->lastCall;
        }
    }

    public function wantsRegister(ValueNode $node): bool
    {
        [$first, $last] = $this->registerUses[spl_object_id($node)] ?? [null, null];

        return $first !== null && ($this->firstCall === null || $first < $this->firstCall || $last > $this->lastCall);
    }
}
