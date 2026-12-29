<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\Strings;
use Phpromium\Web\Bindings;

final class CharacterDataBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $prototype = $this->interface('CharacterData', 'Node');
        $text = $this->interface('Text', 'CharacterData', fn(mixed $self, array $arguments) => $this->wrap(Node::text($this->string($arguments[0] ?? ''))));
        $this->interface('CDATASection', 'Text');
        $this->interface('ProcessingInstruction', 'CharacterData');
        $this->interface('Comment', 'CharacterData', fn(mixed $self, array $arguments) => $this->wrap(Node::comment($this->string($arguments[0] ?? ''))));
        $doctype = $this->interface('DocumentType', 'Node');
        $this->getter($doctype, 'name', static fn(JsNode $self) => $self->node->attribute('name'));
        $this->getter($doctype, 'publicId', static fn(JsNode $self) => $self->node->attribute('publicId') ?? '');
        $this->getter($doctype, 'systemId', static fn(JsNode $self) => $self->node->attribute('systemId') ?? '');
        $this->getter($prototype, 'data', static fn(JsNode $self) => $self->node->text, fn(JsNode $self, mixed $value) => $this->host->tree->setText($self->node, $value === JsNull::Null ? '' : $this->string($value)));
        $this->getter($prototype, 'length', static fn(JsNode $self) => Strings::length($self->node->text));
        $this->installEditing($prototype);
        $this->installText($text);
    }

    private function installEditing(JsObject $prototype): void
    {
        $this->method($prototype, 'appendData', 1, fn(JsNode $self, array $arguments) => $this->host->tree->setText($self->node, $self->node->text . $this->string($arguments[0] ?? null)));
        $this->method($prototype, 'substringData', 2, fn(JsNode $self, array $arguments) => Strings::slice($self->node->text, $this->integer($arguments[0] ?? null), $this->integer($arguments[0] ?? null) + $this->integer($arguments[1] ?? null)));
        $this->method($prototype, 'insertData', 2, fn(JsNode $self, array $arguments) => $this->replace($self->node, $this->integer($arguments[0] ?? null), 0, $this->string($arguments[1] ?? null)));
        $this->method($prototype, 'deleteData', 2, fn(JsNode $self, array $arguments) => $this->replace($self->node, $this->integer($arguments[0] ?? null), $this->integer($arguments[1] ?? null), ''));
        $this->method($prototype, 'replaceData', 3, fn(JsNode $self, array $arguments) => $this->replace($self->node, $this->integer($arguments[0] ?? null), $this->integer($arguments[1] ?? null), $this->string($arguments[2] ?? null)));
    }

    private function replace(Node $node, int $offset, int $count, string $text): void
    {
        $length = Strings::length($node->text);
        if ($offset < 0 || $offset > $length) {
            $this->host->exceptions->throw('IndexSizeError', "The offset $offset is larger than the node's length ($length).");
        }
        $this->host->tree->setText($node, Strings::slice($node->text, 0, $offset) . $text . Strings::slice($node->text, min($length, $offset + $count), $length));
    }

    private function installText(JsObject $prototype): void
    {
        $this->getter($prototype, 'wholeText', static function (JsNode $self): string {
            $first = $self->node;
            while ($first->parent !== null && $first->index() > 0 && $first->sibling(-1)->tag === Node::TEXT) {
                $first = $first->sibling(-1);
            }
            $text = '';
            for ($node = $first; $node?->tag === Node::TEXT; $node = $node->sibling(1)) {
                $text .= $node->text;
            }
            return $text;
        });
        $this->getter($prototype, 'assignedSlot', fn(JsNode $self) => $this->wrap($self->node->assignedSlot()));
        $this->method($prototype, 'splitText', 1, function (JsNode $self, array $arguments): mixed {
            $offset = $this->integer($arguments[0] ?? null);
            $length = Strings::length($self->node->text);
            $rest = Node::text(Strings::slice($self->node->text, $offset, $length));
            $this->replace($self->node, $offset, $length - $offset, '');
            $self->node->parent === null || $this->host->tree->insert($self->node->parent, $rest, $self->node->sibling(1));
            return $this->wrap($rest);
        });
    }
}
