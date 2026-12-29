<?php

declare(strict_types=1);

namespace Phpromium\Dom;

use Phpromium\Css\CustomProperties;

final class Node
{
    public const TEXT = '#text';
    public const DOCUMENT = '#document';
    public const FRAGMENT = '#document-fragment';

    /** @var list<Node> */
    public array $children = [];
    public ?Node $parent = null;
    /** @var array<string,mixed> */
    public array $style = [];
    public ?CustomProperties $customProperties = null;
    public ?Node $before = null;
    public ?Node $after = null;
    public ?Node $shadowRoot = null;
    public ?Node $host = null;
    public ?string $styleText = null;
    /** @var list<string> */
    public array $adoptedStyles = [];
    public float $scrollX = 0.0;
    public float $scrollY = 0.0;
    /** @var ?array<string,int> */
    private ?array $classes = null;

    /** @param array<string,string> $attributes */
    public function __construct(public readonly string $tag, public array $attributes = [], public string $text = '') {}

    public static function text(string $text): self
    {
        return new self(self::TEXT, [], $text);
    }

    public function isElement(): bool
    {
        return $this->tag[0] !== '#';
    }

    public function append(Node $child): Node
    {
        return $this->insertBefore($child, null);
    }

    public function insertBefore(Node $child, ?Node $reference): Node
    {
        if ($child->tag === self::FRAGMENT) {
            foreach ($child->children as $grandchild) {
                $this->insertBefore($grandchild, $reference);
            }
            return $child;
        }
        $child->detach();
        $child->parent = $this;
        if ($reference === null) {
            $this->children[] = $child;
        } else {
            array_splice($this->children, $reference->index(), 0, [$child]);
        }

        return $child;
    }

    public function detach(): void
    {
        if ($this->parent !== null) {
            array_splice($this->parent->children, $this->index(), 1);
            $this->parent = null;
        }
    }

    public function removeChildren(): void
    {
        foreach ($this->children as $child) {
            $child->parent = null;
        }
        $this->children = [];
    }

    public function index(): int
    {
        return (int) array_search($this, $this->parent->children, true);
    }

    public function sibling(int $offset): ?Node
    {
        return $this->parent?->children[$this->index() + $offset] ?? null;
    }

    public function contains(Node $other): bool
    {
        for ($node = $other; $node !== null; $node = $node->parent) {
            if ($node === $this) {
                return true;
            }
        }

        return false;
    }

    public function attribute(string $name): ?string
    {
        return $this->attributes[$name] ?? null;
    }

    public function setAttribute(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
        $this->classes = null;
    }

    public function removeAttribute(string $name): void
    {
        unset($this->attributes[$name]);
        $this->classes = null;
    }

    /** @return array<string,int> */
    public function classes(): array
    {
        return $this->classes ??= array_flip(preg_split('/\s+/', $this->attributes['class'] ?? '', -1, PREG_SPLIT_NO_EMPTY));
    }

    /** @return list<Node> */
    public function renderedChildren(): array
    {
        return $this->shadowRoot === null ? $this->children : $this->shadowRoot->children;
    }

    public function renderedParent(): ?Node
    {
        return $this->parent?->host ?? $this->parent;
    }

    /** @return list<Node> */
    public function elements(): array
    {
        return array_values(array_filter($this->children, static fn(Node $child) => $child->isElement()));
    }

    /** @return list<Node> */
    public function descendants(): array
    {
        $nodes = [];
        $stack = [$this];
        while ($stack !== []) {
            $node = array_pop($stack);
            $nodes[] = $node;
            for ($index = count($node->children) - 1; $index >= 0; $index--) {
                $stack[] = $node->children[$index];
            }
        }

        return $nodes;
    }

    public function textContent(): string
    {
        return implode('', array_column($this->descendants(), 'text'));
    }

    public function closest(string ...$tags): ?Node
    {
        for ($node = $this; $node !== null; $node = $node->parent) {
            if (in_array($node->tag, $tags, true)) {
                return $node;
            }
        }

        return null;
    }

    public function find(string $tag): ?Node
    {
        foreach ($this->descendants() as $node) {
            if ($node->tag === $tag) {
                return $node;
            }
        }

        return null;
    }

    public function copy(bool $isDeep): self
    {
        $copy = new self($this->tag, $this->attributes, $this->text);
        foreach ($isDeep ? $this->children : [] as $child) {
            $copy->append($child->copy(true));
        }

        return $copy;
    }
}
