<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Runtime\ScriptFunction;
use RuntimeException;
use WeakMap;

final class JSDispatchTable
{
    /** @var WeakMap<ScriptFunction,int> */
    private WeakMap $handles;
    /** @var list<ScriptFunction> */
    private array $functions = [];

    public function __construct(private readonly IsolateData $data, private readonly int $trampoline)
    {
        $this->handles = new WeakMap();
    }

    public function handleOf(ScriptFunction $function): int
    {
        if (!isset($this->handles[$function])) {
            if (count($this->functions) >= IsolateData::DISPATCH_TABLE_SIZE) {
                throw new RuntimeException('Dispatch table exhausted');
            }
            $this->handles[$function] = count($this->functions);
            $this->functions[] = $function;
            $this->reset($this->handles[$function]);
        }

        return $this->handles[$function];
    }

    public function functionAt(int $handle): ScriptFunction
    {
        return $this->functions[$handle];
    }

    public function install(int $handle, int $address): void
    {
        $this->data->write(IsolateData::DISPATCH_TABLE + $handle * IsolateData::WORD, $address);
    }

    public function reset(int $handle): void
    {
        $this->install($handle, $this->trampoline);
    }
}
