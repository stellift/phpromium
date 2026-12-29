<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Keyframes
{
    private const FIRST = ['from', '0%'];
    private const LAST = ['to', '100%'];

    private ?Declarations $firstDeclarations = null;
    private ?Declarations $lastDeclarations = null;

    private function __construct(private readonly string $first, private readonly string $last, private readonly string $baseUrl) {}

    public static function parse(string $body, string $baseUrl): self
    {
        $first = $last = '';
        foreach (BlockReader::read($body) as [$prelude, $declarations]) {
            $selectors = Splitter::split(strtolower($prelude), ',');
            if (array_intersect($selectors, self::FIRST) !== []) {
                $first .= "$declarations;";
            }
            if (array_intersect($selectors, self::LAST) !== []) {
                $last .= "$declarations;";
            }
        }

        return new self($first, $last, $baseUrl);
    }

    public function finalDeclarations(bool $isReversed): Declarations
    {
        return $isReversed
            ? $this->firstDeclarations ??= Declarations::parse($this->first, $this->baseUrl)
            : $this->lastDeclarations ??= Declarations::parse($this->last, $this->baseUrl);
    }
}
