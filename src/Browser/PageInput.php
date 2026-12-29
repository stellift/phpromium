<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\InteractionState;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Platform\Display;
use Phpromium\Web\ScriptHost;

final class PageInput
{
    private const FOCUSABLE = ['a', 'button', 'input', 'textarea', 'select', 'summary', 'iframe'];

    public bool $needsRefresh = false;
    private ?Node $hovered = null;
    private ?Node $pressed = null;
    private ?Node $pressedField = null;
    private string $valueAtFocus = '';

    private readonly FieldEditor $editor;

    public function __construct(private readonly Page $page, private readonly ?ScriptHost $scripts, ?Display $display = null)
    {
        $this->editor = new FieldEditor($page, $this->dispatch(...), $display, $scripts?->interfaces->prototype('DataTransfer'));
    }

    /** @param array<string,mixed> $details */
    private function dispatch(?Node $target, string $type, array $details = []): bool
    {
        return $this->scripts === null || $this->scripts->dispatch($target ?? $this->page->root(), $type, $details);
    }

    /** @param array<string,mixed> $position */
    public function move(Node $target, array $position): void
    {
        if ($target !== $this->hovered) {
            $this->needsRefresh = InteractionState::hover($target) || $this->needsRefresh;
            $this->cross($this->hovered, $target, $position);
            $this->hovered = $target;
        }
        $this->dispatch($target, 'pointermove', $position);
        $this->dispatch($target, 'mousemove', $position);
        $this->pointToText($position['clientX'], true);
    }

    /** @param array<string,mixed> $position */
    private function cross(?Node $from, Node $to, array $position): void
    {
        if ($this->scripts === null) {
            return;
        }
        $wrap = $this->scripts->wrappers->wrap(...);
        $left = self::path($from);
        $entered = self::path($to);
        foreach (['pointer', 'mouse'] as $device) {
            if ($from !== null) {
                $this->dispatch($from, "{$device}out", $position + ['relatedTarget' => $wrap($to)]);
            }
            foreach (array_diff_key($left, $entered) as $node) {
                $this->dispatch($node, "{$device}leave", $position + ['relatedTarget' => $wrap($to), 'bubbles' => false, 'cancelable' => false]);
            }
            $this->dispatch($to, "{$device}over", $position + ['relatedTarget' => $from === null ? JsNull::Null : $wrap($from)]);
            foreach (array_reverse(array_diff_key($entered, $left)) as $node) {
                $this->dispatch($node, "{$device}enter", $position + ['relatedTarget' => $from === null ? JsNull::Null : $wrap($from), 'bubbles' => false, 'cancelable' => false]);
            }
        }
    }

    /** @return array<int,Node> */
    private static function path(?Node $node): array
    {
        $path = [];
        for (; $node !== null && $node->isElement(); $node = $node->renderedParent()) {
            $path[spl_object_id($node)] = $node;
        }

        return $path;
    }

    /** @param array<string,mixed> $position */
    public function press(Node $target, array $position): void
    {
        $this->pressed = $target;
        $this->needsRefresh = InteractionState::activate($target) || $this->needsRefresh;
        $this->dispatch($target, 'pointerdown', $position + ['buttons' => 1]);
        if ($this->dispatch($target, 'mousedown', $position + ['buttons' => 1, 'detail' => 1])) {
            $focused = self::focusable($target);
            $this->focus($focused);
            $this->pressedField = $focused !== null && FormControl::isEditable($focused) ? $focused : null;
            $this->pointToText($position['clientX'], false);
        }
    }

    private function pointToText(float $x, bool $isExtending): void
    {
        if ($this->pressedField !== null) {
            $this->needsRefresh = $this->editor->pointTo($this->pressedField, $x, $isExtending) || $this->needsRefresh;
        }
    }

    private static function focusable(Node $target): ?Node
    {
        for ($node = $target; $node !== null && $node->isElement(); $node = $node->renderedParent()) {
            $isFocusable = in_array($node->tag, self::FOCUSABLE, true) || $node->attribute('tabindex') !== null;
            if ($isFocusable && $node->attribute('disabled') === null) {
                return $node;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $position */
    public function release(Node $target, array $position): ?Node
    {
        [$pressed, $this->pressed] = [$this->pressed, null];
        $this->pressedField = null;
        $this->needsRefresh = InteractionState::activate(null) || $this->needsRefresh;
        $this->dispatch($target, 'pointerup', $position);
        $this->dispatch($target, 'mouseup', $position + ['detail' => 1]);
        $clicked = $pressed === null ? null : self::commonAncestor($pressed, $target);
        if ($clicked === null || !$this->dispatch($clicked, 'click', $position + ['detail' => 1])) {
            return null;
        }
        $select = $clicked->closest('select');
        if ($select !== null && $select->attribute('disabled') === null) {
            $this->selectNextOption($select);
        }

        return $clicked;
    }

    private static function commonAncestor(Node $first, Node $second): ?Node
    {
        $path = self::path($first);
        for ($node = $second; $node !== null; $node = $node->renderedParent()) {
            if (isset($path[spl_object_id($node)])) {
                return $node;
            }
        }

        return null;
    }

    private function selectNextOption(Node $select): void
    {
        $options = FormControl::options($select);
        if ($options !== []) {
            $current = array_search(FormControl::selectedOption($select), $options, true);
            FormControl::select($select, $options[($current + 1) % count($options)]);
            $this->needsRefresh = true;
            $this->dispatch($select, 'input');
            $this->dispatch($select, 'change');
        }
    }

    public function focus(?Node $node): void
    {
        $previous = $this->page->focused;
        if ($previous === $node) {
            return;
        }
        $this->commit($previous);
        if ($this->scripts === null) {
            $this->page->focus($node);
        } else {
            $this->scripts->guard(fn() => $this->scripts->moveFocus($node));
        }
        $this->needsRefresh = true;
        $this->valueAtFocus = $node === null ? '' : FormControl::value($node);
    }

    private function commit(?Node $field): void
    {
        if ($field !== null && FormControl::isEditable($field) && FormControl::value($field) !== $this->valueAtFocus) {
            $this->valueAtFocus = FormControl::value($field);
            $this->dispatch($field, 'change', ['cancelable' => false]);
        }
    }

    public function isEditing(): bool
    {
        $focused = $this->page->focused;

        return $focused !== null && (FormControl::isEditable($focused) || $focused->attribute('contenteditable') !== null);
    }

    public function keyDown(Key $key): bool
    {
        return $this->dispatch($this->page->focused, 'keydown', $key->toEventProperties());
    }

    public function keyUp(Key $key): void
    {
        $this->dispatch($this->page->focused, 'keyup', $key->toEventProperties());
    }

    public function type(Key $key): ?Node
    {
        $field = $this->page->focused;
        $properties = $key->toEventProperties();
        if (($key->text !== '' || $key->isEnter()) && !$this->dispatch($field, 'keypress', ['charCode' => $properties['keyCode']] + $properties)) {
            return null;
        }
        if ($key->symbol === Key::ESCAPE) {
            $this->focus(null);
        } elseif ($key->isEnter() && $field->tag === 'input') {
            $this->commit($field);
            return $field;
        } elseif (FormControl::isEditable($field)) {
            $this->needsRefresh = $this->editor->type($field, $key) || $this->needsRefresh;
        }

        return null;
    }

    public function useShortcut(Key $key): void
    {
        $target = $this->page->focused ?? $this->page->root();
        $this->needsRefresh = $this->editor->useShortcut($target, $key) || $this->needsRefresh;
    }

    public function paste(string $text): void
    {
        $target = $this->page->focused ?? $this->page->root();
        $this->needsRefresh = $this->editor->paste($target, $text) || $this->needsRefresh;
    }

    public function forgetPointer(): void
    {
        InteractionState::hover(null);
        InteractionState::activate(null);
        InteractionState::focus(null);
    }
}
