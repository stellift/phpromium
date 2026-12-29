<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\TreeMutator;

final class JsDataset extends JsObject
{
    public function __construct(?JsObject $prototype, private readonly Node $node, private readonly TreeMutator $tree)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'DOMStringMap';
    }

    private static function attributeName(string|int $key): string
    {
        return 'data-' . strtolower(preg_replace('/[A-Z]/', '-$0', (string) $key));
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->node->attribute(self::attributeName($key)) ?? $this->prototype?->get($key, $receiver ?? $this);
    }

    public function set(string|int $key, mixed $value): bool
    {
        $this->tree->setAttribute($this->node, self::attributeName($key), $this->tree->toText($value));

        return true;
    }

    public function define(string|int $key, mixed $value, int $flags = 0): void
    {
        $this->set($key, $value);
    }

    public function hasOwn(string|int $key): bool
    {
        return $this->node->attribute(self::attributeName($key)) !== null;
    }

    public function delete(string|int $key): bool
    {
        $this->tree->setAttribute($this->node, self::attributeName($key), null);

        return true;
    }

    public function ownKeys(): array
    {
        $keys = [];
        foreach (array_keys($this->node->attributes) as $name) {
            if (str_starts_with((string) $name, 'data-')) {
                $keys[] = preg_replace_callback('/-([a-z])/', static fn(array $match) => strtoupper($match[1]), substr($name, 5));
            }
        }

        return $keys;
    }
}
