<?php

declare(strict_types=1);

namespace Phpromium\Js\Syntax;

final class TemplateChunk
{
    public function __construct(
        public readonly ?string $cooked,
        public readonly string $raw,
        public readonly bool $isTail,
        public readonly bool $isHead,
    ) {}
}
