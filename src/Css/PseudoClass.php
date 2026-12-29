<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;

final readonly class PseudoClass implements SimpleSelector
{
    private const CONTROLS = ['input', 'button', 'select', 'textarea', 'option', 'optgroup', 'fieldset'];
    private const EDITABLE = ['input', 'textarea', 'select'];
    private const NEVER = [
        'visited', 'target', 'fullscreen', '-webkit-full-screen', 'modal', 'autofill', '-webkit-autofill',
        'indeterminate', 'default', 'invalid', 'user-invalid', 'user-valid', 'out-of-range', 'picture-in-picture', 'playing',
        'target-within', 'active-view-transition', 'future', 'past', 'current',
    ];
    private const NAMES = [
        'link', 'any-link', '-webkit-any-link', 'root', 'scope', 'checked', 'disabled', 'enabled', 'required', 'optional',
        'read-only', 'read-write', 'placeholder-shown', 'empty', 'first-child', 'last-child', 'only-child', 'first-of-type',
        'last-of-type', 'only-of-type', 'hover', 'active', 'focus', 'focus-visible', 'focus-within', 'defined', 'open', 'popover-open',
        'valid', 'in-range', 'paused', 'lang', 'dir',
    ];

    private const BEYOND_LINEAGE = ['placeholder-shown', 'empty'];

    private function __construct(private string $name, private string $argument) {}

    public static function create(string $name, string $argument): ?self
    {
        return in_array($name, self::NAMES, true) || in_array($name, self::NEVER, true)
            ? new self($name, strtolower(CssString::unquote($argument)))
            : null;
    }

    public function matches(Node $node): bool
    {
        return match ($this->name) {
            'link', 'any-link', '-webkit-any-link' => ($node->tag === 'a' || $node->tag === 'area') && isset($node->attributes['href']),
            'root', 'scope' => $node->tag === 'html',
            'checked' => isset($node->attributes[$node->tag === 'option' ? 'selected' : 'checked']),
            'disabled' => in_array($node->tag, self::CONTROLS, true) && self::isDisabled($node),
            'enabled' => in_array($node->tag, self::CONTROLS, true) && !self::isDisabled($node),
            'required' => isset($node->attributes['required']),
            'optional' => in_array($node->tag, self::EDITABLE, true) && !isset($node->attributes['required']),
            'read-write' => self::isWritable($node),
            'read-only' => !self::isWritable($node),
            'placeholder-shown' => isset($node->attributes['placeholder']) && FormControl::value($node) === '',
            'empty' => self::isEmpty($node),
            'first-child' => Siblings::previous($node) === null,
            'last-child' => Siblings::next($node) === null,
            'only-child' => Siblings::previous($node) === null && Siblings::next($node) === null,
            'first-of-type' => !Siblings::hasOfSameType($node, -1),
            'last-of-type' => !Siblings::hasOfSameType($node, 1),
            'only-of-type' => !Siblings::hasOfSameType($node, -1) && !Siblings::hasOfSameType($node, 1),
            'hover' => InteractionState::isHovered($node),
            'active' => InteractionState::isActive($node),
            'focus' => InteractionState::isFocused($node),
            'focus-visible' => InteractionState::isFocused($node) && FormControl::isEditable($node),
            'focus-within' => InteractionState::hasFocusWithin($node),
            'open' => isset($node->attributes['open']),
            'popover-open' => isset($node->attributes['data-popover-open']),
            'lang' => $this->matchesLanguage($node),
            'dir' => ($this->inherited($node, 'dir') ?? 'ltr') === $this->argument,
            'defined', 'valid', 'in-range', 'paused' => true,
            default => false,
        };
    }

    public static function isDisabled(Node $node): bool
    {
        if (isset($node->attributes['disabled'])) {
            return true;
        }
        $fieldset = $node->parent?->closest('fieldset');

        return $fieldset !== null && isset($fieldset->attributes['disabled']);
    }

    private static function isWritable(Node $node): bool
    {
        return (FormControl::isEditable($node) && !isset($node->attributes['readonly']) && !self::isDisabled($node))
            || in_array($node->attributes['contenteditable'] ?? null, ['', 'true', 'plaintext-only'], true);
    }

    private static function isEmpty(Node $node): bool
    {
        return array_all($node->children, static fn(Node $child) => !$child->isElement() && ($child->tag !== Node::TEXT || $child->text === ''));
    }

    private function matchesLanguage(Node $node): bool
    {
        $language = $this->inherited($node, 'lang');

        return $language !== null && array_any(
            preg_split('/["\'\s,]+/', $this->argument, -1, PREG_SPLIT_NO_EMPTY),
            static fn(string $expected) => $language === $expected || str_starts_with($language, "$expected-"),
        );
    }

    private function inherited(Node $node, string $attribute): ?string
    {
        for ($ancestor = $node; $ancestor !== null; $ancestor = $ancestor->parent ?? $ancestor->host) {
            if (isset($ancestor->attributes[$attribute])) {
                return strtolower($ancestor->attributes[$attribute]);
            }
        }

        return null;
    }

    public function specificity(): int
    {
        return Specificity::CLASS_LIKE;
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return $this->name === 'root' || ($knowsAttributes && in_array($this->name, ['link', 'any-link', '-webkit-any-link'], true));
    }

    public function isDecidedByLineage(): bool
    {
        return !in_array($this->name, self::BEYOND_LINEAGE, true);
    }
}
