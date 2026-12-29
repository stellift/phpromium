<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Closure;
use Phpromium\Dom\Node;

final class FormattingElements
{
    private const MAX_ADOPTIONS = 8;
    private const MAX_REPLACEMENTS = 3;

    /** @var list<?Node> */
    private array $entries = [];

    /** @param Closure(Node): Node $insert */
    public function __construct(private readonly OpenElements $open, private readonly Closure $insert) {}

    public function add(Node $node): void
    {
        $this->entries[] = $node;
    }

    public function addMarker(): void
    {
        $this->entries[] = null;
    }

    public function clearToMarker(): void
    {
        while ($this->entries !== [] && array_pop($this->entries) !== null);
    }

    public function find(string $tag): ?Node
    {
        for ($index = count($this->entries) - 1; $index >= 0 && $this->entries[$index] !== null; $index--) {
            if ($this->entries[$index]->tag === $tag) {
                return $this->entries[$index];
            }
        }

        return null;
    }

    public function remove(Node $node): void
    {
        $this->entries = array_values(array_filter($this->entries, static fn(?Node $entry) => $entry !== $node));
    }

    public function reconstruct(): void
    {
        $start = count($this->entries);
        while ($start > 0 && $this->entries[$start - 1] !== null && $this->open->position($this->entries[$start - 1]) === null) {
            $start--;
        }
        for ($index = $start; $index < count($this->entries); $index++) {
            $clone = ($this->insert)($this->entries[$index]->copy(false));
            $this->open->push($clone);
            $this->entries[$index] = $clone;
        }
    }

    public function adopt(string $tag): bool
    {
        if ($this->open->current()->tag === $tag && !in_array($this->open->current(), $this->entries, true)) {
            $this->open->pop();
            return true;
        }
        for ($round = 0; $round < self::MAX_ADOPTIONS; $round++) {
            $formatting = $this->find($tag);
            if ($formatting === null) {
                return $round > 0;
            }
            $position = $this->open->position($formatting);
            if ($position === null || !$this->open->hasInScope($tag)) {
                $this->remove($formatting);
                return true;
            }
            $furthest = $this->furthestBlock($position);
            if ($furthest === null) {
                $this->open->popFrom($position);
                $this->remove($formatting);
                return true;
            }
            $this->relocate($formatting, $furthest, $this->open->at($position - 1));
        }

        return true;
    }

    private function furthestBlock(int $position): ?Node
    {
        foreach (array_slice(array_reverse($this->open->fromTop()), $position + 1) as $node) {
            if (in_array($node->tag, Elements::SPECIAL, true)) {
                return $node;
            }
        }

        return null;
    }

    private function relocate(Node $formatting, Node $furthest, Node $ancestor): void
    {
        $bookmark = $formatting;
        $last = $furthest;
        $path = array_slice(array_reverse($this->open->fromTop()), $this->open->position($formatting) + 1, $this->open->position($furthest) - $this->open->position($formatting) - 1);
        foreach (array_reverse($path) as $depth => $node) {
            $entry = array_search($node, $this->entries, true);
            if ($entry === false || $depth >= self::MAX_REPLACEMENTS) {
                $entry === false || $this->remove($node);
                $this->open->remove($node);
                continue;
            }
            $clone = $node->copy(false);
            $this->entries[$entry] = $clone;
            $this->open->replace($node, $clone);
            $bookmark = $last === $furthest ? $clone : $bookmark;
            $clone->append($last);
            $last = $clone;
        }
        $this->place($last, $ancestor);
        $clone = $formatting->copy(false);
        foreach ($furthest->children as $child) {
            $clone->append($child);
        }
        $furthest->append($clone);
        $this->moveEntry($formatting, $bookmark, $clone);
        $this->open->remove($formatting);
        $this->open->insertAfter($furthest, $clone);
    }

    private function place(Node $node, Node $ancestor): void
    {
        if (in_array($ancestor->tag, Elements::TABLE_CONTEXT, true)) {
            $table = $ancestor->closest('table');
            if ($table?->parent !== null) {
                $table->parent->insertBefore($node, $table);
                return;
            }
        }
        ($ancestor->content ?? $ancestor)->append($node);
    }

    private function moveEntry(Node $formatting, Node $bookmark, Node $clone): void
    {
        $position = (int) array_search($bookmark, $this->entries, true) + ($bookmark === $formatting ? 0 : 1);
        array_splice($this->entries, $position, 0, [$clone]);
        $this->remove($formatting);
    }
}
