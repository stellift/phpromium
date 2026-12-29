<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

final class ControlEntry
{
    public const BREAKABLE = 'breakable';
    public const ITERATOR = 'iterator';
    public const FINALLY = 'finally';

    /** @var list<string> */
    public array $labels = [];
    public bool $acceptsUnlabeled = true;
    public ?Label $break = null;
    public ?Label $continue = null;
    public int $iterator = -1;
    public bool $isAsync = false;

    public ?Label $finally = null;
    public int $completionKind = -1;
    public int $completionValue = -1;
    /** @var list<callable> */
    public array $deferred = [];

    public function __construct(
        public readonly string $type,
        public readonly int $scopeDepth,
        public readonly ?Label $handler,
    ) {}
}
