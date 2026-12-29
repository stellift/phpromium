<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Closure;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsDataset extends JsObject
{
    /** @param Closure(): void $onChange */
    public function __construct(?JsObject $prototype, private readonly Node $node, private readonly Closure $onChange)
    {
        parent::__construct($prototype);
    }

    private static function attributeName(string|int $key): string
    {
        return 'data-' . strtolower(preg_replace('/[A-Z]/', '-$0', (string) $key));
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        return $this->node->attribute(self::attributeName($key)) ?? $this->prototype?->get($key, $receiver);
    }

    public function set(string|int $key, mixed $value): bool
    {
        $this->node->setAttribute(self::attributeName($key), is_scalar($value) ? (string) $value : '');
        ($this->onChange)();

        return true;
    }

    public function hasOwn(string|int $key): bool
    {
        return $this->node->attribute(self::attributeName($key)) !== null;
    }

    public function delete(string|int $key): bool
    {
        $this->node->removeAttribute(self::attributeName($key));
        ($this->onChange)();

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
