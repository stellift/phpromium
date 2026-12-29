<?php

declare(strict_types=1);

namespace Phpromium\Dom;

use Closure;
use Phpromium\Css\CustomProperties;
use Phpromium\Css\Lineage;
use Phpromium\Css\StyledNode;
use Phpromium\Layout\Box;

final class Node
{
    public const TEXT = '#text';
    public const COMMENT = '#comment';
    public const DOCTYPE = '#doctype';
    public const DOCUMENT = '#document';
    public const FRAGMENT = '#document-fragment';
    public const SHADOW_ROOT = '#shadow-root';
    public const HTML_NAMESPACE = 'http://www.w3.org/1999/xhtml';
    public const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
    public const MATHML_NAMESPACE = 'http://www.w3.org/1998/Math/MathML';

    public static int $version = 0;
    /** @var array<string,true> every id and name given to an element so far */
    public static array $usedNames = [];
    private static ?Node $inertDocument = null;

    /** @var list<Node> */
    public array $children = [];
    public ?Node $parent = null;
    /** @var array<string,mixed> */
    public array $style = [];
    public ?CustomProperties $customProperties = null;
    public ?StyledNode $styled = null;
    public ?Lineage $lineage = null;
    /** @var ?array<string,mixed> */
    public ?array $placeholderStyle = null;
    public ?Node $before = null;
    public ?Node $after = null;
    public ?Node $shadowRoot = null;
    public ?Node $host = null;
    public ?Node $content = null;
    public ?Node $ownerDocument = null;
    public ?object $wrapper = null;
    public ?Box $box = null;
    public ?string $styleText = null;
    /** @var list<string> */
    public array $adoptedStyles = [];
    public float $scrollX = 0.0;
    public float $scrollY = 0.0;
    private int $position = 0;
    private bool $hasConcealedChildren = false;
    private ?SlotMap $slots = null;
    /** @var ?array<string,int> */
    private ?array $classes = null;

    /** @param array<string,string> $attributes */
    public function __construct(
        public readonly string $tag,
        public array $attributes = [],
        public string $text = '',
        public readonly string $namespace = self::HTML_NAMESPACE,
    ) {
        if (isset($attributes['id'])) {
            self::$usedNames[$attributes['id']] = true;
        }
        if (isset($attributes['name'])) {
            self::$usedNames[$attributes['name']] = true;
        }
        if ($tag === 'template' && $namespace === self::HTML_NAMESPACE) {
            $this->content = new self(self::FRAGMENT);
            $this->content->ownerDocument = self::inertDocument();
        }
    }

    private static function inertDocument(): self
    {
        return self::$inertDocument ??= new self(self::DOCUMENT);
    }

    public static function text(string $text): self
    {
        return new self(self::TEXT, [], $text);
    }

    public static function comment(string $text): self
    {
        return new self(self::COMMENT, [], $text);
    }

    public function isElement(): bool
    {
        return $this->tag[0] !== '#';
    }

    public function isHtml(): bool
    {
        return $this->namespace === self::HTML_NAMESPACE;
    }

    public function isCharacterData(): bool
    {
        return $this->tag === self::TEXT || $this->tag === self::COMMENT;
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
        $this->hasConcealedChildren = $this->hasConcealedChildren || $child->tag === self::COMMENT || $child->tag === self::DOCTYPE;
        if ($reference === null) {
            $child->position = count($this->children);
            $this->children[] = $child;
        } else {
            array_splice($this->children, $reference->index(), 0, [$child]);
        }
        self::$version++;

        return $child;
    }

    public function detach(): void
    {
        if ($this->parent !== null) {
            $this->ownerDocument = $this->document();
            array_splice($this->parent->children, $this->index(), 1);
            $this->parent = null;
            self::$version++;
        }
    }

    public function removeChildren(): void
    {
        $document = $this->children === [] ? null : $this->document();
        foreach ($this->children as $child) {
            $child->ownerDocument = $document;
            $child->parent = null;
        }
        $this->children = [];
        self::$version++;
    }

    public function index(): int
    {
        $siblings = $this->parent->children;
        if (($siblings[$this->position] ?? null) !== $this) {
            foreach ($siblings as $position => $sibling) {
                $sibling->position = $position;
            }
        }

        return $this->position;
    }

    public function sibling(int $offset): ?Node
    {
        return $this->parent === null ? null : $this->parent->children[$this->index() + $offset] ?? null;
    }

    public function root(): Node
    {
        for ($node = $this; $node->parent !== null; $node = $node->parent);

        return $node;
    }

    public function composedRoot(): Node
    {
        for ($root = $this->root(); $root->host !== null; $root = $root->host->root());

        return $root;
    }

    public function document(): ?Node
    {
        $root = $this->composedRoot();

        return $root->tag === self::DOCUMENT ? $root : $root->ownerDocument;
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

    public function containsComposed(Node $other): bool
    {
        for ($node = $other; $node !== null; $node = $node->parent ?? $node->host) {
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
        if ($name === 'id' || $name === 'name') {
            self::$usedNames[$value] = true;
        }
        $this->classes = null;
        self::$version++;
    }

    public function removeAttribute(string $name): void
    {
        unset($this->attributes[$name]);
        $this->classes = null;
        self::$version++;
    }

    /** @return array<string,int> */
    public function classes(): array
    {
        return $this->classes ??= array_flip(preg_split('/\s+/', $this->attributes['class'] ?? '', -1, PREG_SPLIT_NO_EMPTY));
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

    /** @return list<Node> */
    public function composedDescendants(): array
    {
        $nodes = [];
        $stack = [$this];
        while ($stack !== []) {
            $node = array_pop($stack);
            $nodes[] = $node;
            for ($index = count($node->children) - 1; $index >= 0; $index--) {
                $stack[] = $node->children[$index];
            }
            if ($node->shadowRoot !== null) {
                $stack[] = $node->shadowRoot;
            }
        }

        return $nodes;
    }

    /** @param Closure(Node): bool $test */
    public function findDescendant(Closure $test): ?Node
    {
        $stack = array_reverse($this->children);
        while ($stack !== []) {
            $node = array_pop($stack);
            if ($test($node)) {
                return $node;
            }
            for ($index = count($node->children) - 1; $index >= 0; $index--) {
                $stack[] = $node->children[$index];
            }
        }

        return null;
    }

    /** @return list<Node> */
    public function renderedChildren(): array
    {
        if ($this->shadowRoot !== null) {
            return $this->shadowRoot->renderedChildren();
        }
        if ($this->tag === 'slot') {
            $assigned = $this->assignedNodes();
            if ($assigned !== []) {
                return $assigned;
            }
        }

        return $this->hasConcealedChildren
            ? array_values(array_filter($this->children, static fn(Node $child) => $child->tag !== self::COMMENT && $child->tag !== self::DOCTYPE))
            : $this->children;
    }

    public function renderedParent(): ?Node
    {
        return $this->assignedSlot() ?? $this->parent?->host ?? $this->parent;
    }

    /** @return list<Node> */
    public function assignedNodes(): array
    {
        $root = $this->root();

        return $root->host === null ? [] : $root->slots()->assignedTo($this);
    }

    public function assignedSlot(): ?Node
    {
        return $this->parent?->shadowRoot?->slots()->slotFor($this);
    }

    private function slots(): SlotMap
    {
        if ($this->slots === null || $this->slots->version !== self::$version) {
            $this->slots = new SlotMap($this);
        }

        return $this->slots;
    }

    public function textContent(): string
    {
        if ($this->isCharacterData()) {
            return $this->text;
        }
        $text = '';
        foreach ($this->descendants() as $node) {
            if ($node->tag === self::TEXT) {
                $text .= $node->text;
            }
        }

        return $text;
    }

    public function styleText(): string
    {
        return $this->styleText ?? $this->textContent();
    }

    public function closest(string ...$tags): ?Node
    {
        for ($node = $this; $node !== null; $node = $node->parent ?? $node->host) {
            if (in_array($node->tag, $tags, true)) {
                return $node;
            }
        }

        return null;
    }

    public function find(string $tag): ?Node
    {
        return $this->tag === $tag ? $this : $this->findDescendant(static fn(Node $node) => $node->tag === $tag);
    }

    public function copy(bool $isDeep): self
    {
        $copy = new self($this->tag, $this->attributes, $this->text, $this->namespace);
        foreach ($isDeep ? $this->children : [] as $child) {
            $copy->append($child->copy(true));
        }
        if ($isDeep && $this->content !== null) {
            $copy->content = $this->content->copy(true);
        }

        return $copy;
    }
}
