<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\TreeMutator;

final class JsTokenList extends JsObject
{
    public function __construct(?JsObject $prototype, private readonly Node $node, private readonly string $attribute, private readonly TreeMutator $tree)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'DOMTokenList';
    }

    public function value(): string
    {
        return $this->node->attribute($this->attribute) ?? '';
    }

    public function replaceValue(string $value): void
    {
        $this->tree->setAttribute($this->node, $this->attribute, $value);
    }

    /** @return list<string> */
    public function tokens(): array
    {
        $tokens = $this->attribute === 'class' ? $this->node->classes() : array_flip(preg_split('/\s+/', $this->value(), -1, PREG_SPLIT_NO_EMPTY));

        return array_map(strval(...), array_keys($tokens));
    }

    public function contains(string $token): bool
    {
        return $this->attribute === 'class' ? isset($this->node->classes()[$token]) : in_array($token, $this->tokens(), true);
    }

    /**
     * @param list<string> $added
     * @param list<string> $removed
     */
    public function change(array $added, array $removed): void
    {
        $current = $this->tokens();
        $updated = array_values(array_unique([...array_diff($current, $removed), ...$added]));
        if ($updated !== $current) {
            $this->replaceValue(implode(' ', $updated));
        }
    }

    public function get(string|int $key, mixed $receiver = null): mixed
    {
        if (is_int($key) || (string) (int) $key === $key) {
            return $this->tokens()[(int) $key] ?? null;
        }

        return $key === 'length' ? count($this->tokens()) : parent::get($key, $receiver);
    }

    public function hasOwn(string|int $key): bool
    {
        return is_int($key) ? isset($this->tokens()[$key]) : parent::hasOwn($key);
    }

    public function ownKeys(): array
    {
        return [...array_keys($this->tokens()), ...parent::ownKeys()];
    }
}
