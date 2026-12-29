<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Zend\ZendHeap;

final class RuntimeMethods
{
    /** @var array<string,int> */
    private array $addresses = [];

    public function __construct(private readonly ZendHeap $heap) {}

    public function addressOf(string $method): int
    {
        return $this->addresses[$method] ??= $this->heap->methodAddress(MaglevRuntime::class, strtolower($method));
    }
}
