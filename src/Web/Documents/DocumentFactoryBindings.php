<?php

declare(strict_types=1);

namespace Phpromium\Web\Documents;

use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Html\Serializer;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Events\EventInterfaces;
use Phpromium\Web\Events\JsEvent;
use Phpromium\Web\Nodes\JsNode;

final class DocumentFactoryBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $prototype = $this->prototype('Document');
        $this->installElements($prototype);
        $this->installNodes($prototype);
        $this->installEvents($prototype);
        $this->installImplementation($prototype);
        $this->installParser();
        foreach (['Image' => 'img', 'Audio' => 'audio', 'Option' => 'option'] as $name => $tag) {
            $this->constructor($global, $name, 0, $this->prototype($name === 'Image' ? 'HTMLImageElement' : "HTML{$name}Element"), fn(mixed $self, array $arguments) => $this->createNamed($tag, $arguments));
        }
        $this->prototype('HTMLImageElement')->define('constructor', $global->get('HTMLImageElement'), JsObject::HIDDEN);
        $this->prototype('HTMLAudioElement')->define('constructor', $global->get('HTMLAudioElement'), JsObject::HIDDEN);
        $this->prototype('HTMLOptionElement')->define('constructor', $global->get('HTMLOptionElement'), JsObject::HIDDEN);
    }

    private function createNamed(string $tag, array $arguments): JsNode
    {
        $element = $this->wrap(new Node($tag));
        $names = ['img' => ['width', 'height'], 'audio' => ['src'], 'option' => ['text', 'value']][$tag];
        foreach ($names as $index => $name) {
            ($arguments[$index] ?? null) === null || $element->set($name, $arguments[$index]);
        }

        return $element;
    }

    private function installElements(JsObject $prototype): void
    {
        $this->method($prototype, 'createElement', 1, function (JsNode $self, array $arguments): JsNode {
            $tag = strtolower($this->string($arguments[0] ?? null));
            $this->checkName($tag);
            return $this->createElement($self->node, $tag, $arguments[1] ?? null);
        });
        $this->method($prototype, 'createElementNS', 2, function (JsNode $self, array $arguments): JsNode {
            $namespace = ($arguments[0] ?? null) === JsNull::Null ? '' : $this->string($arguments[0] ?? null);
            $tag = $this->string($arguments[1] ?? null);
            $this->checkName($tag);
            return $namespace === Node::HTML_NAMESPACE ? $this->createElement($self->node, $tag, $arguments[2] ?? null) : $this->wrap(new Node($tag, [], '', $namespace));
        });
    }

    private function checkName(string $tag): void
    {
        if (preg_match('/^[a-zA-Z_:\x80-\xff][^\s\/>\0]*$/', $tag) !== 1) {
            $this->host->exceptions->throw('InvalidCharacterError', "The tag name provided ('$tag') is not a valid name.");
        }
    }

    private function createElement(Node $document, string $tag, mixed $options): JsNode
    {
        $is = $options instanceof JsObject ? $options->get('is') : null;
        $isMain = $document === $this->host->page->document;
        $custom = $isMain ? $this->host->customElements->create($tag, $is === null ? null : $this->string($is)) : null;
        if ($custom !== null) {
            return $custom;
        }
        $node = new Node($tag, $is === null ? [] : ['is' => $this->string($is)]);
        $node->ownerDocument = $isMain ? null : $document;

        return $this->wrap($node);
    }

    private function installNodes(JsObject $prototype): void
    {
        $create = function (JsNode $document, Node $node): JsNode {
            $node->ownerDocument = $document->node === $this->host->page->document ? null : $document->node;
            return $this->wrap($node);
        };
        $this->method($prototype, 'createTextNode', 1, fn(JsNode $self, array $arguments) => $create($self, Node::text($this->string($arguments[0] ?? null))));
        $this->method($prototype, 'createComment', 1, fn(JsNode $self, array $arguments) => $create($self, Node::comment($this->string($arguments[0] ?? null))));
        $this->method($prototype, 'createDocumentFragment', 0, static fn(JsNode $self) => $create($self, new Node(Node::FRAGMENT)));
        $this->method($prototype, 'importNode', 1, function (JsNode $self, array $arguments) use ($create): JsNode {
            $copy = $this->requireNode($arguments[0] ?? null)->copy(Conversions::truthy($arguments[1] ?? null));
            $wrapper = $create($self, $copy);
            $this->host->isInert($copy) || $this->host->customElements->upgradeTree($copy);
            return $wrapper;
        });
        $this->method($prototype, 'adoptNode', 1, function (JsNode $self, array $arguments): JsNode {
            $this->host->tree->adopt($this->requireNode($arguments[0] ?? null), $self->node);
            return $arguments[0];
        });
    }

    private function installEvents(JsObject $prototype): void
    {
        $this->method($prototype, 'createEvent', 1, function (JsNode $self, array $arguments): JsEvent {
            $requested = strtolower($this->string($arguments[0] ?? null));
            $interface = EventInterfaces::LEGACY_NAMES[$requested] ?? array_find_key(EventInterfaces::ATTRIBUTES, static fn(array $entry, string $name) => strtolower($name) === $requested);
            if ($interface === null) {
                $this->host->exceptions->throw('NotSupportedError', "The provided event type ('$requested') is invalid.");
            }
            return new JsEvent($this->prototype($interface), '', EventInterfaces::defaults($interface), $this->host->now());
        });
    }

    private function installImplementation(JsObject $prototype): void
    {
        $implementation = $this->engine->newObject([], $this->interface('DOMImplementation'));
        $this->getter($prototype, 'implementation', static fn() => $implementation);
        $target = $this->prototype('DOMImplementation');
        $this->method($target, 'createHTMLDocument', 0, fn(mixed $self, array $arguments) => $this->wrap(Parser::parseDocument('<!doctype html><title>' . htmlspecialchars($this->string($arguments[0] ?? '')) . '</title><body>', true)));
        $this->method($target, 'createDocument', 2, function (mixed $self, array $arguments): mixed {
            $document = new Node(Node::DOCUMENT);
            $name = ($arguments[1] ?? JsNull::Null) === JsNull::Null ? '' : $this->string($arguments[1]);
            $name === '' || $document->append(new Node($name, [], '', ($arguments[0] ?? JsNull::Null) === JsNull::Null ? '' : $this->string($arguments[0])));
            return $this->wrap($document);
        });
        $this->method($target, 'createDocumentType', 3, fn(mixed $self, array $arguments) => $this->wrap(new Node(Node::DOCTYPE, ['name' => $this->string($arguments[0] ?? null), 'publicId' => $this->string($arguments[1] ?? ''), 'systemId' => $this->string($arguments[2] ?? '')])));
        $this->method($target, 'hasFeature', 0, static fn() => true);
    }

    private function installParser(): void
    {
        $parser = $this->interface('DOMParser', null, fn() => $this->engine->newObject([], $this->prototype('DOMParser')));
        $this->method($parser, 'parseFromString', 2, function (mixed $self, array $arguments): mixed {
            $markup = $this->string($arguments[0] ?? null);
            if ($this->string($arguments[1] ?? 'text/html') === 'text/html') {
                return $this->wrap(Parser::parseDocument($markup, false));
            }
            $document = new Node(Node::DOCUMENT);
            foreach (Parser::parseFragment(preg_replace('/^\s*<\?xml[^>]*\?>/', '', $markup))->children as $child) {
                $document->append($child);
            }
            return $this->wrap($document);
        });
        $serializer = $this->interface('XMLSerializer', null, fn() => $this->engine->newObject([], $this->prototype('XMLSerializer')));
        $this->method($serializer, 'serializeToString', 1, fn(mixed $self, array $arguments) => Serializer::outer($this->requireNode($arguments[0] ?? null)));
        $this->getter($this->prototype('HTMLTemplateElement'), 'content', fn(JsNode $self) => $this->wrap($self->node->content));
    }
}
