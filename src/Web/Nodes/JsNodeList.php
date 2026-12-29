<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsNodeList extends JsObject
{
    private int $version = -1;
    /** @var list<Node> */
    private array $cached = [];

    /** @param Closure(): list<Node> $source */
    public function __construct(?JsObject $prototype, private readonly NodeWrappers $wrappers, private readonly Closure $source, private readonly bool $isNamed)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return $this->isNamed ? 'HTMLCollection' : 'NodeList';
    }

    /** @return list<Node> */
    public function nodes(): array
    {
        if ($this->version !== Node::$version) {
            $this->cached = ($this->source)();
            $this->version = Node::$version;
        }

        return $this->cached;
    }

    public function named(string $name): ?Node
    {
        return $name === '' ? null : array_find($this->nodes(), static fn(Node $node) => $node->attribute('id') === $name || $node->attribute('name') === $name);
    }

    private static function index(string|int $key): ?int
    {
        return is_int($key) ? $key : ((string) (int) $key === $key ? (int) $key : null);
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if ($key === 'length') {
            return count($this->nodes());
        }
        $index = self::index($key);
        if ($index !== null) {
            $node = $this->nodes()[$index] ?? null;
            return $node === null ? null : $this->wrappers->wrap($node);
        }
        if ($this->isNamed && is_string($key) && $this->prototype?->has($key) !== true && ($node = $this->named($key)) !== null) {
            return $this->wrappers->wrap($node);
        }

        return parent::get($key, $receiver);
    }

    public function hasOwn(string|int $key): bool
    {
        $index = self::index($key);

        return $index === null ? parent::hasOwn($key) || ($this->isNamed && is_string($key) && $this->named($key) !== null) : isset($this->nodes()[$index]);
    }

    /** @return list<string|int> */
    public function ownKeys(): array
    {
        return [...array_keys($this->nodes()), ...parent::ownKeys()];
    }
}
