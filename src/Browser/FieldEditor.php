<?php

declare(strict_types=1);

namespace Phpromium\Browser;

use Closure;
use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Dom\TextCaret;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Platform\Display;
use Phpromium\Web\Events\ClipboardData;

final class FieldEditor
{
    /** @param Closure(Node, string, array<string,mixed>): bool $dispatch */
    public function __construct(private readonly Page $page, private readonly Closure $dispatch, private readonly ?Display $display, private readonly ?JsObject $clipboardPrototype) {}

    private static function isWritable(Node $field): bool
    {
        return FormControl::isEditable($field) && $field->attribute('readonly') === null && $field->attribute('disabled') === null;
    }

    public function type(Node $field, Key $key): bool
    {
        if ($key->symbol === Key::BACKSPACE || $key->symbol === Key::DELETE) {
            return $this->erase($field, $key->symbol === Key::BACKSPACE);
        }
        if ($key->isEnter()) {
            return $this->replaceSelection($field, "\n", 'insertLineBreak');
        }

        return $key->text === '' ? self::moveCaret($field, $key) : $this->replaceSelection($field, $key->text, 'insertText');
    }

    private function erase(Node $field, bool $isBackward): bool
    {
        [$before, $after] = TextCaret::surroundings($field);
        if (TextCaret::selectedText($field) === '') {
            $before = $isBackward ? substr($before, 0, strlen($before) - strlen(TextCaret::lastCharacter($before))) : $before;
            $after = $isBackward ? $after : substr($after, strlen(TextCaret::firstCharacter($after)));
        }

        return $this->rewrite($field, $before, $after, $isBackward ? 'deleteContentBackward' : 'deleteContentForward', JsNull::Null);
    }

    private function replaceSelection(Node $field, string $text, string $kind): bool
    {
        [$before, $after] = TextCaret::surroundings($field);

        return $this->rewrite($field, $before . $text, $after, $kind, $kind === 'insertText' ? $text : JsNull::Null);
    }

    private function rewrite(Node $field, string $before, string $after, string $kind, string|JsNull $data): bool
    {
        if (!self::isWritable($field)) {
            return false;
        }
        $details = ['inputType' => $kind, 'data' => $data];
        if (!($this->dispatch)($field, 'beforeinput', $details)) {
            return false;
        }
        $field->setAttribute('value', $before . $after);
        TextCaret::place($field, strlen($before));
        ($this->dispatch)($field, 'input', $details + ['cancelable' => false]);

        return true;
    }

    private static function moveCaret(Node $field, Key $key): bool
    {
        match ($key->symbol) {
            Key::LEFT => TextCaret::moveBy($field, -1, $key->hasShift),
            Key::RIGHT => TextCaret::moveBy($field, 1, $key->hasShift),
            Key::HOME => TextCaret::moveToLineEdge($field, false, $key->hasShift),
            Key::END => TextCaret::moveToLineEdge($field, true, $key->hasShift),
            default => null,
        };

        return in_array($key->symbol, [Key::LEFT, Key::RIGHT, Key::HOME, Key::END], true);
    }

    public function useShortcut(Node $target, Key $key): bool
    {
        $isField = FormControl::isEditable($target);
        if ($key->is('a') && $isField) {
            TextCaret::selectAll($target);
            return true;
        }
        if ($key->is('v') && $isField) {
            $this->display?->requestClipboard();
            return false;
        }
        if (!$key->is('c') && !$key->is('x')) {
            return false;
        }
        $selected = $isField && FormControl::type($target) !== 'password' ? TextCaret::selectedText($target) : '';
        $clipboard = new ClipboardData($this->clipboardPrototype, $selected);
        $isHandled = !($this->dispatch)($target, $key->is('c') ? 'copy' : 'cut', ['clipboardData' => $clipboard]);
        $text = $isHandled ? $clipboard->text : $selected;
        $text === '' || $this->display?->offerClipboard($text);

        return !$isHandled && $selected !== '' && $key->is('x') && $this->replaceSelection($target, '', 'deleteByCut');
    }

    public function paste(Node $target, string $text): bool
    {
        if (!($this->dispatch)($target, 'paste', ['clipboardData' => new ClipboardData($this->clipboardPrototype, $text)]) || !self::isWritable($target)) {
            return false;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return $this->replaceSelection($target, $target->tag === 'input' ? str_replace("\n", '', $text) : $text, 'insertFromPaste');
    }

    public function pointTo(Node $field, float $x, bool $isExtending): bool
    {
        $offset = $this->offsetAt($field, $x);
        if ($offset !== null) {
            TextCaret::place($field, $offset, $isExtending ? TextCaret::anchor($field) : null);
        }

        return $offset !== null;
    }

    private function offsetAt(Node $field, float $x): ?int
    {
        $item = array_find($this->page->layout->items, static fn(object $item) => $item instanceof TextItem && $item->node === $field);
        $value = FormControl::value($field);
        if ($item === null || $field->tag !== 'input' || FormControl::type($field) === 'password' || !str_ends_with($value, $item->text)) {
            return null;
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

        return $offset;
    }
}
