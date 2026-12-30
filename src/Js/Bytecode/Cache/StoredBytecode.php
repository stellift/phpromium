<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode\Cache;

use Phpromium\Js\Bytecode\LiteralTemplate;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;

final class StoredBytecode
{
    public function __construct(
        private readonly BytecodeStorage $storage,
        private readonly int $offset,
        private readonly int $length,
    ) {}

    public function __serialize(): array
    {
        return [$this->storage, $this->offset, $this->length];
    }

    public function __unserialize(array $data): void
    {
        [$this->storage, $this->offset, $this->length] = $data;
    }

    public function moveTo(BytecodeStorage $storage, int $distance): self
    {
        return new self($storage, $this->offset + $distance, $this->length);
    }

    public function bytes(): string
    {
        return $this->storage->read($this->offset, $this->length);
    }

    /** @return array{list<array>,int,array<int,string>,list<array>} */
    public function read(): array
    {
        return unserialize($this->bytes(), ['allowed_classes' => [Hole::class, JsNull::class, LiteralTemplate::class]]);
    }
}
