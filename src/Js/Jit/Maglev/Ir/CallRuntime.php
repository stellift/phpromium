<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class CallRuntime extends CallNode
{
    public function __construct(private readonly string $method, private readonly int $resultType, LazyDeoptInfo $lazyDeoptInfo, ValueNode ...$inputs)
    {
        parent::__construct($lazyDeoptInfo, ...$inputs);
    }

    public function type(): int
    {
        return $this->resultType;
    }

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->rootValues([...$this->inputs, ...$this->lazyDeoptInfo->inputs], $this->rooted);
        foreach (array_reverse($this->inputs) as $input) {
            $masm->push($input->location);
        }
        $masm->callRuntime($this->method, count($this->inputs), $this->lazyDeoptInfo);
    }
}
