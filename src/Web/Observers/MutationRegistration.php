<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

final readonly class MutationRegistration
{
    /** @param ?list<string> $attributeFilter */
    public function __construct(
        public JsMutationObserver $observer,
        public bool $childList,
        public bool $attributes,
        public bool $characterData,
        public bool $subtree,
        public bool $attributeOldValue,
        public bool $characterDataOldValue,
        public ?array $attributeFilter,
    ) {}

    public function accepts(string $type, bool $isTarget, ?string $attribute): bool
    {
        return ($isTarget || $this->subtree) && match ($type) {
            'childList' => $this->childList,
            'attributes' => $this->attributes && ($this->attributeFilter === null || in_array($attribute, $this->attributeFilter, true)),
            default => $this->characterData,
        };
    }

    public function wantsOldValue(string $type): bool
    {
        return $type === 'attributes' ? $this->attributeOldValue : $this->characterDataOldValue;
    }
}
