<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class ContainerCondition
{
    private const PRELUDE = '/^\s*(?:(?!not\b)(?<name>-?[a-z_][\w-]*)\s*(?=\(|not\b|style\()|(?=\(|not\b|style\())(?<query>.+)$/is';
    private const BLOCK_FEATURE = '/height|block-size|aspect-ratio|orientation/i';
    private const NEVER = '(unknown)';

    private readonly string $name;
    private readonly string $query;
    private readonly bool $needsHeight;
    /** @var array<string,bool> */
    private array $results = [];

    public function __construct(string $prelude, private readonly ?self $outer)
    {
        $isValid = preg_match(self::PRELUDE, $prelude, $match) === 1;
        $this->name = $match['name'] ?? '';
        $this->query = $isValid ? $match['query'] : self::NEVER;
        $this->needsHeight = preg_match(self::BLOCK_FEATURE, $this->query) === 1;
    }

    public function accepts(?Node $start): bool
    {
        if ($this->outer !== null && !$this->outer->accepts($start)) {
            return false;
        }
        for ($node = $start; $node !== null; $node = $node->renderedParent()) {
            if ($this->isAnsweredBy($node->style)) {
                $isMet = $this->isMetBy(ContainerSizes::of($node));
                ContainerSizes::remember($node, $this, $isMet);

                return $isMet;
            }
        }

        return false;
    }

    /** @param array{float,float} $size */
    public function isMetBy(array $size): bool
    {
        return $this->results["$size[0]x$size[1]"] ??= ContainerQuery::matches($this->query, $size);
    }

    /** @param array<string,mixed> $style */
    private function isAnsweredBy(array $style): bool
    {
        $type = $style['container-type'] ?? 'normal';

        return ($type === 'size' || ($type === 'inline-size' && !$this->needsHeight))
            && ($this->name === '' || in_array($this->name, explode(' ', $style['container-name'] ?? ''), true));
    }
}
