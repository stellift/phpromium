<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Fragment\BoxFragment;

final class BoxMemory
{
    private const INLINE = 'inline';

    private int $generation = 0;
    private int $oldestGeneration = 0;
    /** @var array<int,true> */
    private array $unchanged = [];
    private bool $hasNumberedText = false;
    private ?Box $rootBox = null;
    private ?BoxFragment $rootFragment = null;

    /** @param array<int,true> $unchanged by the object id of the nodes whose boxes would come out the same */
    public function begin(array $unchanged): void
    {
        $this->generation++;
        $this->unchanged = $this->hasNumberedText ? [] : $unchanged;
        $this->hasNumberedText = false;
        if ($this->unchanged === []) {
            $this->oldestGeneration = $this->generation;
        }
        $this->rootFragment?->restorePlaceholders();
        $this->rootFragment = null;
    }

    public function finish(Box $box, BoxFragment $fragment): void
    {
        $this->unchanged = [];
        $this->rootBox?->release($this->generation);
        $this->rootBox = $box;
        $this->rootFragment = $fragment;
    }

    public function noteNumberedText(): void
    {
        $this->hasNumberedText = true;
    }

    public function find(Node $node, string $display, bool $isItem): ?Box
    {
        $box = isset($this->unchanged[spl_object_id($node)]) ? $node->box : null;
        if ($box === null || $box->generation < $this->oldestGeneration || $box->display !== $display || $box->isItem !== $isItem) {
            return null;
        }
        $box->generation = $this->generation;

        return $box;
    }

    public function remember(Box $box): Box
    {
        if ($box->node->tag !== Node::TEXT && ($box->isReplaced || $box->display !== self::INLINE)) {
            $box->generation = $this->generation;
            $box->node->box = $box;
        }

        return $box;
    }
}
