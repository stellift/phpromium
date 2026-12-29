<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Frame;
use Phpromium\Js\Jit\Deoptimizer\DeoptTranslation;
use Phpromium\Js\Jit\Deoptimizer\TranslationArrayBuilder;
use Phpromium\Js\Runtime\ScriptFunction;

final class NativeCode
{
    public readonly int $argumentCount;
    /** @var array<int,DeoptTranslation> */
    private array $decodedTranslations = [];

    /**
     * @param list<int> $entryRegisters
     * @param array<int,string> $translations by offset of the return address
     * @param list<mixed> $literals values that the translations refer to
     * @param list<mixed> $heapConstants values that the code refers to by address
     * @param array<int,ScriptFunction> $callees
     * @param list<Dependency> $dependencies
     */
    public function __construct(
        public readonly ScriptFunction $function,
        public readonly int $address,
        public readonly int $size,
        public readonly array $entryRegisters,
        private readonly int $scopeRegister,
        private readonly array $translations,
        private readonly array $literals,
        public readonly array $heapConstants,
        public readonly array $callees = [],
        private readonly array $dependencies = [],
        private readonly bool $isScopeSpecialized = false,
    ) {
        $this->argumentCount = count($entryRegisters) + 2;
    }

    public function isIndependent(): bool
    {
        return !$this->isScopeSpecialized && $this->dependencies === [] && $this->callees === [];
    }

    public function translationAt(int $address): ?DeoptTranslation
    {
        $offset = $address - $this->address;

        return isset($this->translations[$offset])
            ? $this->decodedTranslations[$offset] ??= TranslationArrayBuilder::read($this->translations[$offset], $this->literals, $this->function)
            : null;
    }

    /** @return list<mixed> */
    public function entryValues(Frame $frame): array
    {
        $registers = $frame->registers + [$this->scopeRegister => $frame->scope];

        return array_map(static fn(int $register) => $registers[$register], $this->entryRegisters);
    }

    public function isValidFor(ScriptFunction $function): bool
    {
        return (!$this->isScopeSpecialized || $this->function->scope === $function->scope)
            && array_all($this->dependencies, static fn(Dependency $dependency) => $dependency->holds());
    }
}
