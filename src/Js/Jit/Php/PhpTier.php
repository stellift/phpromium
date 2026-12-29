<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Php;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Jit\Tier;

final class PhpTier implements Tier
{
    private readonly CodeCache $cache;

    public function __construct()
    {
        $this->cache = new CodeCache();
    }

    public function name(): string
    {
        return 'php';
    }

    public function compile(CodeObject $code): Closure
    {
        return $this->cache->load((new PhpEmitter($code))->emit());
    }
}
