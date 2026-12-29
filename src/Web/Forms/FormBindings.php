<?php

declare(strict_types=1);

namespace Phpromium\Web\Forms;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Dom\TextCaret;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Strings;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class FormBindings extends Bindings
{
    private const CONTROLS = ['button', 'fieldset', 'input', 'object', 'output', 'select', 'textarea'];
    private const INPUT_TYPES = [
        'hidden', 'text', 'search', 'tel', 'url', 'email', 'password', 'date', 'month', 'week', 'time', 'datetime-local', 'number', 'range', 'color',
        'checkbox', 'radio', 'file', 'submit', 'image', 'reset', 'button',
    ];

    public function install(JsObject $global): void
    {
        foreach (['Input', 'TextArea', 'Select', 'Button', 'Option', 'Output', 'FieldSet', 'Label', 'Object', 'Legend'] as $name) {
            $this->getter($this->prototype("HTML{$name}Element"), 'form', fn(JsNode $self) => $this->wrap(FormControl::owner($self->node)));
        }
        foreach (['Input', 'TextArea', 'Select', 'Button', 'Output', 'FieldSet'] as $name) {
            $this->installValidation($this->prototype("HTML{$name}Element"));
        }
        foreach (['Input', 'TextArea', 'Select', 'Option', 'Button', 'Output', 'Data'] as $name) {
            $this->installValue($this->prototype("HTML{$name}Element"));
        }
        foreach (['Input', 'TextArea'] as $name) {
            $this->installSelection($this->prototype("HTML{$name}Element"));
        }
        $this->installInput($this->prototype('HTMLInputElement'));
        $this->installSelect($this->prototype('HTMLSelectElement'));
        $this->installOption($this->prototype('HTMLOptionElement'));
        $this->installForm($this->prototype('HTMLFormElement'));
        $this->getter($this->prototype('HTMLLabelElement'), 'control', fn(JsNode $self) => $this->wrap(FormControl::labelled($self->node)));
        $text = $this->prototype('HTMLTextAreaElement');
        $this->getter($text, 'type', static fn() => 'textarea');
        $this->getter($text, 'textLength', static fn(JsNode $self) => Strings::length(FormControl::value($self->node)));
        $button = $this->prototype('HTMLButtonElement');
        $this->getter($button, 'type', static fn(JsNode $self) => in_array(FormControl::type($self->node), ['button', 'reset'], true) ? FormControl::type($self->node) : 'submit', function (JsNode $self, mixed $value): void {
            $this->host->tree->setAttribute($self->node, 'type', $this->string($value));
        });
    }

    private function installValue(JsObject $prototype): void
    {
        $this->getter($prototype, 'value', static fn(JsNode $self) => $self->node->tag === 'option' ? FormControl::optionValue($self->node) : FormControl::value($self->node), function (JsNode $self, mixed $value): void {
            $text = $value === JsNull::Null ? '' : $this->string($value);
            if ($self->node->tag === 'select') {
                FormControl::select($self->node, array_find(FormControl::options($self->node), static fn(Node $option) => FormControl::optionValue($option) === $text));
            } else {
                $self->node->setAttribute('value', $text);
            }
            $this->host->markChanged();
        });
    }

    private function installValidation(JsObject $prototype): void
    {
        $this->getter($prototype, 'willValidate', static fn(JsNode $self) => $self->node->attribute('disabled') === null);
        $this->getter($prototype, 'validationMessage', static fn(JsNode $self) => FormValidity::message($self->node));
        $this->getter($prototype, 'validity', fn(JsNode $self) => $this->engine->newObject(FormValidity::of($self->node)));
        foreach (['checkValidity', 'reportValidity'] as $name) {
            $this->method($prototype, $name, 0, fn(JsNode $self) => $this->validate($self->node));
        }
        $this->method($prototype, 'setCustomValidity', 1, fn(JsNode $self, array $arguments) => FormValidity::setCustomMessage($self->node, $this->string($arguments[0] ?? '')));
        $this->getter($prototype, 'labels', fn(JsNode $self) => $this->host->wrappers->staticList(FormControl::labels($self->node)));
    }

    private function validate(Node $control): bool
    {
        $isValid = FormValidity::of($control)['valid'];
        $isValid || $this->host->fire($control, 'invalid', ['cancelable' => true]);

        return $isValid;
    }

    private function installSelection(JsObject $prototype): void
    {
        $select = function (JsNode $self, mixed $start, mixed $end, bool $isBackward = false): void {
            $value = FormControl::value($self->node);
            $length = Strings::length($value);
            $end = max(0, min($this->integer($end), $length));
            $offsets = array_map(static fn(int $units) => Strings::toByteOffset($value, $units), [max(0, min($this->integer($start), $end)), $end]);
            $isBackward ? TextCaret::place($self->node, ...$offsets) : TextCaret::place($self->node, ...array_reverse($offsets));
            $this->host->markChanged();
        };
        $edge = static fn(JsNode $self, int $side) => Strings::toUnitOffset(FormControl::value($self->node), TextCaret::range($self->node)[$side]);
        $this->getter($prototype, 'selectionStart', static fn(JsNode $self) => $edge($self, 0), fn(JsNode $self, mixed $value) => $select($self, $value, max($this->integer($value), $edge($self, 1))));
        $this->getter($prototype, 'selectionEnd', static fn(JsNode $self) => $edge($self, 1), static fn(JsNode $self, mixed $value) => $select($self, $edge($self, 0), $value));
        $this->getter($prototype, 'selectionDirection', static fn(JsNode $self) => TextCaret::offset($self->node) < TextCaret::anchor($self->node) ? 'backward' : 'forward', static fn() => null);
        $this->method($prototype, 'select', 0, function (JsNode $self) use ($select): void {
            $select($self, 0, PHP_INT_MAX);
            $this->host->fire($self->node, 'select', ['bubbles' => true]);
        });
        $this->method($prototype, 'setSelectionRange', 2, fn(JsNode $self, array $arguments) => $select($self, $arguments[0] ?? 0, $arguments[1] ?? 0, $this->string($arguments[2] ?? '') === 'backward'));
        $this->method($prototype, 'setRangeText', 1, fn(JsNode $self, array $arguments) => $self->set('value', FormControl::value($self->node) . $this->string($arguments[0] ?? '')));
    }

    private function installInput(JsObject $prototype): void
    {
        $this->getter($prototype, 'type', static fn(JsNode $self) => in_array(FormControl::type($self->node), self::INPUT_TYPES, true) ? FormControl::type($self->node) : 'text', function (JsNode $self, mixed $value): void {
            $this->host->tree->setAttribute($self->node, 'type', $this->string($value));
        });
        $this->getter($prototype, 'checked', static fn(JsNode $self) => $self->node->attribute('checked') !== null, function (JsNode $self, mixed $value): void {
            if (Conversions::truthy($value) !== ($self->node->attribute('checked') !== null)) {
                Conversions::truthy($value) ? FormControl::tick($self->node, $self->node->root()) : $self->node->removeAttribute('checked');
                $this->host->markChanged();
            }
        });
        $this->getter($prototype, 'indeterminate', static fn() => false, static fn() => null);
        $this->getter($prototype, 'files', fn(JsNode $self) => FormControl::type($self->node) === 'file' ? $this->engine->newArray() : JsNull::Null);
        $this->getter($prototype, 'valueAsNumber', fn(JsNode $self) => FormControl::value($self->node) === '' ? NAN : $this->number(FormControl::value($self->node)), static fn(JsNode $self, mixed $value) => $self->set('value', $value));
        foreach (['stepUp' => 1, 'stepDown' => -1] as $name => $direction) {
            $this->method($prototype, $name, 0, fn(JsNode $self, array $arguments) => $self->set('value', $this->number(FormControl::value($self->node)) + $direction * $this->integer($arguments[0] ?? 1) * (float) ($self->node->attribute('step') ?? 1)));
        }
    }

    private function installSelect(JsObject $prototype): void
    {
        $options = fn(JsNode $self) => $self->facet('options', fn() => $this->host->wrappers->collection(static fn() => FormControl::options($self->node), 'HTMLOptionsCollection'));
        $this->getter($prototype, 'options', $options);
        $this->getter($prototype, 'length', static fn(JsNode $self) => count(FormControl::options($self->node)));
        $this->getter($prototype, 'type', static fn(JsNode $self) => $self->node->attribute('multiple') === null ? 'select-one' : 'select-multiple');
        $this->getter($prototype, 'selectedOptions', fn(JsNode $self) => $this->host->wrappers->collection(static fn() => array_values(array_filter([FormControl::selectedOption($self->node)]))));
        $this->getter($prototype, 'selectedIndex', static function (JsNode $self): int {
            $index = array_search(FormControl::selectedOption($self->node), FormControl::options($self->node), true);
            return $index === false ? -1 : $index;
        }, function (JsNode $self, mixed $value): void {
            FormControl::select($self->node, FormControl::options($self->node)[$this->integer($value)] ?? null);
            $this->host->markChanged();
        });
        $this->method($prototype, 'item', 1, static fn(JsNode $self, array $arguments) => $options($self)->get('item')->call($options($self), $arguments));
        $this->method($prototype, 'add', 1, fn(JsNode $self, array $arguments) => $this->host->tree->insert($self->node, $this->requireNode($arguments[0] ?? null), ($arguments[1] ?? null) instanceof JsNode ? $arguments[1]->node : null));
    }

    private function installOption(JsObject $prototype): void
    {
        $this->getter($prototype, 'selected', static function (JsNode $self): bool {
            $select = $self->node->closest('select');
            return $select === null ? $self->node->attribute('selected') !== null : FormControl::selectedOption($select) === $self->node;
        }, function (JsNode $self, mixed $value): void {
            $select = $self->node->closest('select');
            match (true) {
                !Conversions::truthy($value) => $self->node->removeAttribute('selected'),
                $select === null => $self->node->setAttribute('selected', ''),
                default => FormControl::select($select, $self->node),
            };
            $this->host->markChanged();
        });
        $this->getter($prototype, 'index', static fn(JsNode $self) => ($select = $self->node->closest('select')) === null ? 0 : (int) array_search($self->node, FormControl::options($select), true));
        foreach (['text', 'label'] as $name) {
            $this->getter($prototype, $name, static fn(JsNode $self) => trim(preg_replace('/\s+/', ' ', $self->node->textContent())), fn(JsNode $self, mixed $value) => $this->host->tree->replaceChildren($self->node, Node::text($this->string($value))));
        }
    }

    private function installForm(JsObject $prototype): void
    {
        $elements = fn(JsNode $self) => $self->facet('elements', fn() => $this->host->wrappers->collection(static fn() => self::controls($self->node), 'HTMLFormControlsCollection'));
        $this->getter($prototype, 'elements', $elements);
        $this->getter($prototype, 'length', static fn(JsNode $self) => count(self::controls($self->node)));
        $this->method($prototype, 'submit', 0, fn(JsNode $self) => $this->host->activation->navigateForm($self->node, null));
        $this->method($prototype, 'requestSubmit', 0, fn(JsNode $self, array $arguments) => $this->host->activation->submit($self->node, $this->optionalNode($arguments[0] ?? null)));
        $this->method($prototype, 'reset', 0, fn(JsNode $self) => $this->host->fire($self->node, 'reset', ['bubbles' => true, 'cancelable' => true]));
        foreach (['checkValidity', 'reportValidity'] as $name) {
            $this->method($prototype, $name, 0, fn(JsNode $self) => array_all(self::controls($self->node), $this->validate(...)));
        }
    }

    /** @return list<Node> */
    private static function controls(Node $form): array
    {
        return self::search($form->root(), static fn(Node $node) => in_array($node->tag, self::CONTROLS, true) && FormControl::owner($node) === $form && FormControl::type($node) !== 'image');
    }
}
