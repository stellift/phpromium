<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsAttributeMap extends JsObject
{
    /** @var array<string,JsAttribute> */
    private array $attributes = [];

    public function __construct(?JsObject $prototype, private readonly JsObject $attributePrototype, public readonly Node $node)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'NamedNodeMap';
    }

    public function named(string $name): ?JsAttribute
    {
        if ($this->node->attribute($name) === null) {
            unset($this->attributes[$name]);
            return null;
        }

        return $this->attributes[$name] ??= new JsAttribute($this->attributePrototype, $name, $this->node);
    }

    public function at(int $index): ?JsAttribute
    {
        $name = array_keys($this->node->attributes)[$index] ?? null;

        return $name === null ? null : $this->named((string) $name);
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return match (true) {
            $key === 'length' => count($this->node->attributes),
            is_int($key), (string) (int) $key === $key => $this->at((int) $key),
            default => parent::get($key, $receiver) ?? $this->named($key),
        };
    }

    public function hasOwn(string|int $key): bool
    {
        return is_int($key) ? $key < count($this->node->attributes) : parent::hasOwn($key) || $this->node->attribute($key) !== null;
    }

    public function ownKeys(): array
    {
        return [...array_keys(array_keys($this->node->attributes)), ...parent::ownKeys()];
    }
}
