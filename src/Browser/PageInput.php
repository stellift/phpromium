<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Phpromium\Css\InteractionState;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Dom\TextCaret;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Web\ScriptHost;

final class PageInput
{
    private const FOCUSABLE = ['a', 'button', 'input', 'textarea', 'select', 'summary', 'iframe'];

    public bool $needsRefresh = false;
    private ?Node $hovered = null;
    private ?Node $pressed = null;
    private string $valueAtFocus = '';

    public function __construct(private readonly Page $page, private readonly ?ScriptHost $scripts) {}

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
            $focused !== null && FormControl::isEditable($focused) && $this->placeCaret($focused, $position['clientX']);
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
        } elseif (FormControl::isEditable($field) && $field->attribute('readonly') === null) {
            $this->edit($field, $key);
        }

        return null;
    }

    private function edit(Node $field, Key $key): void
    {
        $isErasing = $key->symbol === Key::BACKSPACE || $key->symbol === Key::DELETE;
        $text = $key->isEnter() ? "\n" : $key->text;
        if (!$isErasing && $text === '') {
            $this->moveCaret($field, $key);
            return;
        }
        $kind = match (true) {
            $key->symbol === Key::BACKSPACE => 'deleteContentBackward',
            $key->symbol === Key::DELETE => 'deleteContentForward',
            $key->isEnter() => 'insertLineBreak',
            default => 'insertText',
        };
        $details = ['inputType' => $kind, 'data' => $isErasing || $key->isEnter() ? JsNull::Null : $text];
        if (!$this->dispatch($field, 'beforeinput', $details)) {
            return;
        }
        [$before, $after] = TextCaret::split($field);
        if ($key->symbol === Key::DELETE) {
            $after = substr($after, strlen(TextCaret::firstCharacter($after)));
        } else {
            $before = $isErasing ? substr($before, 0, strlen($before) - strlen(TextCaret::lastCharacter($before))) : $before . $text;
        }
        $field->setAttribute('value', $before . $after);
        TextCaret::place($field, strlen($before));
        $this->needsRefresh = true;
        $this->dispatch($field, 'input', $details + ['cancelable' => false]);
    }

    private function moveCaret(Node $field, Key $key): void
    {
        match ($key->symbol) {
            Key::LEFT => TextCaret::moveBy($field, -1),
            Key::RIGHT => TextCaret::moveBy($field, 1),
            Key::HOME => TextCaret::moveToLineEdge($field, false),
            Key::END => TextCaret::moveToLineEdge($field, true),
            default => null,
        };
        $this->needsRefresh = $this->needsRefresh || in_array($key->symbol, [Key::LEFT, Key::RIGHT, Key::HOME, Key::END], true);
    }

    private function placeCaret(Node $field, float $x): void
    {
        $item = array_find($this->page->layout->items, static fn(object $item) => $item instanceof TextItem && $item->node === $field);
        if ($item === null || $field->tag !== 'input' || FormControl::type($field) === 'password') {
            return;
        }
        $value = FormControl::value($field);
        if (!str_ends_with($value, $item->text)) {
            return;
        }
        $offset = strlen($value) - strlen($item->text);
        $left = $item->x;
        foreach (preg_split('/(?=\X)/u', $item->text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $width = $item->font->width($character, $item->size);
            if ($x < $left + $width / 2) {
                break;
            }
            $left += $width;
            $offset += strlen($character);
        }
        TextCaret::place($field, $offset);
        $this->needsRefresh = true;
    }

    public function forgetPointer(): void
    {
        InteractionState::hover(null);
        InteractionState::activate(null);
        InteractionState::focus(null);
    }
}
