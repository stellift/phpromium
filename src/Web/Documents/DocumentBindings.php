<?php

declare(strict_types=1);

namespace Phpromium\Web\Documents;

use Phpromium\Dom\DocumentMode;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class DocumentBindings extends Bindings
{
    private const COLLECTIONS = ['forms' => ['form'], 'images' => ['img'], 'links' => ['a', 'area'], 'scripts' => ['script'], 'embeds' => ['embed'], 'plugins' => ['embed']];

    public function install(JsObject $global): void
    {
        $prototype = $this->interface('Document', 'Node', fn() => $this->wrap(new Node(Node::DOCUMENT)));
        $this->interface('HTMLDocument', 'Document');
        $this->interface('XMLDocument', 'Document');
        $global->define('document', $this->wrap($this->host->page->document), JsObject::LOCKED);
        $this->installStructure($prototype);
        $this->installAll($prototype);
        $this->installState($prototype, $global);
        $this->installCommands($prototype);
    }

    private static function root(JsNode $document): ?Node
    {
        return array_find($document->node->children, static fn(Node $node) => $node->isElement());
    }

    private static function section(JsNode $document, string $tag): ?Node
    {
        return array_find(self::root($document)->children ?? [], static fn(Node $node) => $node->tag === $tag);
    }

    private function installStructure(JsObject $prototype): void
    {
        $this->getter($prototype, 'documentElement', fn(JsNode $self) => $this->wrap(self::root($self)));
        $this->getter($prototype, 'scrollingElement', fn(JsNode $self) => $this->wrap(self::root($self)));
        $this->getter($prototype, 'head', fn(JsNode $self) => $this->wrap(self::section($self, 'head')));
        $this->getter($prototype, 'body', fn(JsNode $self) => $this->wrap(self::section($self, 'body')), function (JsNode $self, mixed $value): void {
            $current = self::section($self, 'body');
            $this->host->tree->insert(self::root($self), $this->requireNode($value), $current);
            $current === null || $this->host->tree->remove($current);
        });
        $this->getter($prototype, 'doctype', fn(JsNode $self) => $this->wrap(array_find($self->node->children, static fn(Node $node) => $node->tag === Node::DOCTYPE)));
        $this->getter($prototype, 'activeElement', function (JsNode $self): mixed {
            for ($node = $this->host->page->focused; $node !== null && $node->root()->host !== null; $node = $node->root()->host);

            return $this->wrap($node ?? self::section($self, 'body'));
        });
        $this->getter($prototype, 'currentScript', fn() => $this->wrap($this->host->scripts->current));
        $this->method($prototype, 'getElementsByName', 1, function (JsNode $self, array $arguments): JsObject {
            $name = $this->string($arguments[0] ?? null);
            return $this->host->wrappers->nodeList(static fn() => self::search($self->node, static fn(Node $node) => $node->attribute('name') === $name));
        });
        foreach (self::COLLECTIONS as $name => $tags) {
            $this->getter($prototype, $name, fn(JsNode $self) => $self->facet($name, fn() => $this->host->wrappers->collection(static fn() => self::search($self->node, static fn(Node $node) => in_array($node->tag, $tags, true)))));
        }
    }

    private function installAll(JsObject $prototype): void
    {
        $collection = $this->interface('HTMLAllCollection');
        $this->getter($collection, 'length', static fn(JsAllCollection $self) => count($self->nodes()));
        foreach (['item', 'namedItem'] as $name) {
            $this->method($collection, $name, 1, static fn(JsAllCollection $self, array $arguments) => $self->get(is_int($arguments[0] ?? null) ? $arguments[0] : (string) ($arguments[0] ?? '')) ?? JsNull::Null);
        }
        $this->getter($prototype, 'all', fn(JsNode $self) => $self->facet('all', fn() => new JsAllCollection(
            $collection,
            $this->host->wrappers->collection(static fn() => self::search($self->node, static fn(Node $node) => $node->isElement())),
        )));
    }

    private function installState(JsObject $prototype, JsObject $global): void
    {
        $page = $this->host->page;
        $isMain = static fn(JsNode $self) => $self->node === $page->document;
        $this->getter($prototype, 'title', static fn(JsNode $self) => trim(preg_replace('/\s+/', ' ', $self->node->find('title')?->textContent() ?? '')), function (JsNode $self, mixed $value): void {
            $title = $self->node->find('title');
            if ($title === null) {
                $title = new Node('title');
                $this->host->tree->insert(self::section($self, 'head') ?? self::root($self), $title, null);
            }
            $this->host->tree->replaceChildren($title, Node::text($this->string($value)));
        });
        $this->getter($prototype, 'readyState', fn(JsNode $self) => $isMain($self) ? $this->host->readyState : 'complete');
        foreach (['URL', 'documentURI'] as $name) {
            $this->getter($prototype, $name, static fn(JsNode $self) => $isMain($self) ? $page->url : 'about:blank');
        }
        $this->getter($prototype, 'domain', static fn() => (string) parse_url($page->url, PHP_URL_HOST), static fn() => null);
        $this->getter($prototype, 'referrer', static fn() => $page->referrer);
        $this->getter($prototype, 'lastModified', static fn() => date('m/d/Y H:i:s'));
        foreach (['hidden' => false, 'webkitHidden' => false, 'visibilityState' => 'visible', 'characterSet' => 'UTF-8', 'charset' => 'UTF-8', 'inputEncoding' => 'UTF-8', 'contentType' => 'text/html', 'designMode' => 'off', 'dir' => '', 'fullscreenElement' => JsNull::Null, 'fullscreenEnabled' => false, 'pictureInPictureEnabled' => false, 'pictureInPictureElement' => JsNull::Null, 'pointerLockElement' => JsNull::Null, 'prerendering' => false, 'wasDiscarded' => false] as $name => $value) {
            $this->getter($prototype, $name, static fn() => $value, static fn() => null);
        }
        $this->getter($prototype, 'compatMode', static fn(JsNode $self) => array_any($self->node->children, DocumentMode::isQuirky(...)) ? 'BackCompat' : 'CSS1Compat');
        $this->getter($prototype, 'defaultView', static fn(JsNode $self) => $isMain($self) ? $global : JsNull::Null);
        $this->getter($prototype, 'location', static fn(JsNode $self) => $isMain($self) ? $global->get('location') : JsNull::Null, static fn(JsNode $self, mixed $value) => $global->set('location', $value));
        $this->getter($prototype, 'cookie', fn() => $page->client->cookies->visibleTo($page->url), fn(JsNode $self, mixed $value) => $page->client->cookies->storeFromScript($page->url, $this->string($value)));
        $this->getter($prototype, 'fonts', fn() => $this->host->modules->internal('environment', 'fonts'));
    }

    private function installCommands(JsObject $prototype): void
    {
        $this->method($prototype, 'hasFocus', 0, static fn() => true);
        foreach (['execCommand', 'queryCommandSupported', 'queryCommandEnabled', 'queryCommandState'] as $name) {
            $this->method($prototype, $name, 1, static fn() => false);
        }
        foreach (['write' => '', 'writeln' => "\n"] as $name => $suffix) {
            $this->method($prototype, $name, 1, fn(JsNode $self, array $arguments) => $this->host->loader->write(implode('', array_map($this->string(...), $arguments)) . $suffix));
        }
        $this->method($prototype, 'open', 0, static fn(JsNode $self) => $self);
        $this->method($prototype, 'close', 0, static fn() => null);
    }
}
