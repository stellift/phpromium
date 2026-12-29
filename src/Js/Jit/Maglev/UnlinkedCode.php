<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Runtime\ScriptFunction;

final readonly class UnlinkedCode
{
    /**
     * @param array<int,int> $constantOffsets index of the constant whose address goes to each offset
     * @param array<int,string> $methodOffsets runtime method whose address goes to each offset
     * @param list<mixed> $constants
     * @param list<mixed> $literals
     * @param array<int,string> $translations
     * @param list<int> $entryRegisters
     */
    public function __construct(
        public string $instructions,
        public array $constantOffsets,
        public array $methodOffsets,
        public array $constants,
        public array $literals,
        public array $translations,
        public array $entryRegisters,
        public int $scopeRegister,
    ) {}

    /**
     * @param array<int,ScriptFunction> $callees
     * @param list<Dependency> $dependencies
     */
    public function installedAt(int $address, ScriptFunction $function, array $callees = [], array $dependencies = [], bool $isScopeSpecialized = false): NativeCode
    {
        return new NativeCode(
            $function,
            $address,
            strlen($this->instructions),
            $this->entryRegisters,
            $this->scopeRegister,
            $this->translations,
            $this->literals,
            $this->constants,
            $callees,
            $dependencies,
            $isScopeSpecialized,
        );
    }
}
