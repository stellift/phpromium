<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class CreateFromStack extends CallNode
{
    public function __construct(private readonly Builtin $builtin, private readonly Constant $boilerplate, LazyDeoptInfo $lazyDeoptInfo, ValueNode ...$values)
    {
        parent::__construct($lazyDeoptInfo, ...$values);
    }

    public function type(): int
    {
        return NodeType::OBJECT;
    }

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $count = count($this->inputs);
        foreach (array_reverse($this->inputs) as $input) {
            $masm->push($input->location);
        }
        $masm->moveConstant(Register::RDI, $this->boilerplate);
        $masm->movl(Register::RSI, $count);
        $masm->callBuiltin($this->builtin);
        if ($count > 0) {
            $masm->addq(Register::RSP, $count * IsolateData::WORD);
        }
    }
}
