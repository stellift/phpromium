<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class CallKnownJSFunction extends CallNode
{
    public function __construct(public readonly int $dispatchHandle, LazyDeoptInfo $lazyDeoptInfo, ValueNode ...$inputs)
    {
        parent::__construct($lazyDeoptInfo, ...$inputs);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        foreach (array_reverse($this->inputs) as $argument) {
            $masm->push($argument->location);
        }
        $masm->movl(Register::DISPATCH_HANDLE, $this->dispatchHandle);
        $masm->call(IsolateData::dispatchEntry($this->dispatchHandle));
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        $masm->addq(Register::RSP, count($this->inputs) * IsolateData::WORD);
    }
}
