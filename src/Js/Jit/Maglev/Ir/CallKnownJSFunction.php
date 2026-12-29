<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class CallKnownJSFunction extends ValueNode
{
    public function __construct(
        public readonly int $dispatchHandle,
        public readonly LazyDeoptInfo $lazyDeoptInfo,
        ValueNode ...$arguments,
    ) {
        parent::__construct(...$arguments);
    }

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function isRequiredWhenUnused(): bool
    {
        return true;
    }

    public function expressionKey(): ?string
    {
        return null;
    }

    public function setValueLocationConstraints(): void
    {
        $this->defineAsFixed(Register::RETURN);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        foreach (array_reverse($this->inputs) as $argument) {
            $masm->push($argument->location);
        }
        $masm->movl(Register::DISPATCH_HANDLE, $this->dispatchHandle);
        $masm->call(IsolateData::dispatchEntry($this->dispatchHandle));
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        if ($this->inputs !== []) {
            $masm->addq(Register::RSP, count($this->inputs) * IsolateData::WORD);
        }
    }
}
