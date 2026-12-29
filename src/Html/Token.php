<?php

declare(strict_types=1);

namespace Phpromium\Html;

final readonly class Token
{
    public const START = 'start';
    public const END = 'end';
    public const TEXT = 'text';
    public const COMMENT = 'comment';
    public const DOCTYPE = 'doctype';

    /** @param array<string,string> $attributes */
    public function __construct(
        public string $kind,
        public string $data,
        public array $attributes = [],
        public bool $isSelfClosing = false,
    ) {}
}
