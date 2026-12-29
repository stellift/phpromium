<?php

declare(strict_types=1);

namespace Phpromium\Web\Traversal;

use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;

final class TraversalBindings extends Bindings
{
    private const SHOW_ALL = 0xFFFFFFFF;
    private const FILTER_CONSTANTS = [
        'FILTER_ACCEPT' => NodeFilter::ACCEPT, 'FILTER_REJECT' => NodeFilter::REJECT, 'FILTER_SKIP' => NodeFilter::SKIP, 'SHOW_ALL' => self::SHOW_ALL,
        'SHOW_ELEMENT' => 1, 'SHOW_ATTRIBUTE' => 2, 'SHOW_TEXT' => 4, 'SHOW_CDATA_SECTION' => 8, 'SHOW_PROCESSING_INSTRUCTION' => 64,
        'SHOW_COMMENT' => 128, 'SHOW_DOCUMENT' => 256, 'SHOW_DOCUMENT_TYPE' => 512, 'SHOW_DOCUMENT_FRAGMENT' => 1024,
    ];

    public function install(JsObject $global): void
    {
        $this->interface('NodeFilter');
        $this->constants($this->host->interfaces->constructor('NodeFilter'), self::FILTER_CONSTANTS);
        $walker = $this->interface('TreeWalker');
        $iterator = $this->interface('NodeIterator');
        $document = $this->prototype('Document');
        $this->method($document, 'createTreeWalker', 1, function (mixed $self, array $arguments) use ($walker): JsTreeWalker {
            $root = $this->requireNode($arguments[0] ?? null);
            return new JsTreeWalker($walker, $root, $this->createFilter($arguments), $root);
        });
        $this->method($document, 'createNodeIterator', 1, function (mixed $self, array $arguments) use ($iterator): JsNodeIterator {
            $root = $this->requireNode($arguments[0] ?? null);
            return new JsNodeIterator($iterator, $root, $this->createFilter($arguments), $root);
        });
        $this->installWalker($walker);
        $this->installIterator($iterator);
        foreach ([$walker, $iterator] as $prototype) {
            $this->getter($prototype, 'root', fn(JsTreeWalker|JsNodeIterator $self) => $this->wrap($self->root));
            $this->getter($prototype, 'whatToShow', static fn(JsTreeWalker|JsNodeIterator $self) => $self->filter->whatToShow);
            $this->getter($prototype, 'filter', static fn(JsTreeWalker|JsNodeIterator $self) => $self->filter->callback ?? JsNull::Null);
        }
    }

    private function createFilter(array $arguments): NodeFilter
    {
        $whatToShow = $arguments[1] ?? null;

        return new NodeFilter($this->engine, $this->host->wrappers, $whatToShow === null ? self::SHOW_ALL : $this->integer($whatToShow) & self::SHOW_ALL, $arguments[2] ?? null);
    }

    private function installWalker(JsObject $prototype): void
    {
        $this->getter($prototype, 'currentNode', fn(JsTreeWalker $self) => $this->wrap($self->current), function (JsTreeWalker $self, mixed $value): void {
            $self->current = $this->requireNode($value);
        });
        $this->method($prototype, 'nextNode', 0, fn(JsTreeWalker $self) => $this->wrap($self->nextNode()));
        $this->method($prototype, 'previousNode', 0, fn(JsTreeWalker $self) => $this->wrap($self->previousNode()));
        $this->method($prototype, 'parentNode', 0, fn(JsTreeWalker $self) => $this->wrap($self->parentNode()));
        $this->method($prototype, 'firstChild', 0, fn(JsTreeWalker $self) => $this->wrap($self->child(true)));
        $this->method($prototype, 'lastChild', 0, fn(JsTreeWalker $self) => $this->wrap($self->child(false)));
        $this->method($prototype, 'nextSibling', 0, fn(JsTreeWalker $self) => $this->wrap($self->sibling(true)));
        $this->method($prototype, 'previousSibling', 0, fn(JsTreeWalker $self) => $this->wrap($self->sibling(false)));
    }

    private function installIterator(JsObject $prototype): void
    {
        $this->getter($prototype, 'referenceNode', fn(JsNodeIterator $self) => $this->wrap($self->reference));
        $this->getter($prototype, 'pointerBeforeReferenceNode', static fn(JsNodeIterator $self) => $self->isBefore());
        $this->method($prototype, 'nextNode', 0, fn(JsNodeIterator $self) => $this->wrap($self->advance(true)));
        $this->method($prototype, 'previousNode', 0, fn(JsNodeIterator $self) => $this->wrap($self->advance(false)));
        $this->method($prototype, 'detach', 0, static fn() => null);
    }
}
