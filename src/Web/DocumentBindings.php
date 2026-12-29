<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Js\Runtime\JsObject;

final class DocumentBindings extends Bindings
{
    /** @var array<string,string> */
    private array $cookies = [];

    public function install(JsObject $global): void
    {
        $prototype = $this->host->wrappers->documentPrototype;
        $this->interface($global, 'Document', $prototype);
        $global->define('document', $this->host->wrappers->wrap($this->host->page->document));
        $this->installQueries($prototype);
        $this->installStructure($prototype);
        $this->installFactories($prototype);
        $this->installState($prototype, $global);
    }

    private function installStructure(JsObject $prototype): void
    {
        $page = $this->host->page;
        $wrap = $this->host->wrappers->wrap(...);
        $this->getter($prototype, 'documentElement', static fn(JsNode $self) => $wrap(self::root($self)));
        $this->getter($prototype, 'body', static fn(JsNode $self) => $wrap(self::root($self)->find('body')));
        $this->getter($prototype, 'head', static fn(JsNode $self) => $wrap(self::root($self)->find('head') ?? self::root($self)->insertBefore(new Node('head'), self::root($self)->children[0] ?? null)));
        $this->getter($prototype, 'activeElement', static fn() => $wrap(array_find($page->document->descendants(), static fn(Node $node) => $node->attribute('data-foco') !== null) ?? $page->root()->find('body')));
        $this->getter($prototype, 'currentScript', fn() => $wrap($this->host->currentScript));
        $this->method($prototype, 'getElementById', 1, function (JsNode $self, array $arguments) use ($wrap): mixed {
            $id = $this->string($arguments[0] ?? null);
            return $wrap(array_find($self->node->descendants(), static fn(Node $node) => $node->attribute('id') === $id));
        });
        $this->method($prototype, 'getElementsByName', 1, function (JsNode $self, array $arguments): JsObject {
            $name = $this->string($arguments[0] ?? null);
            return $this->host->wrappers->wrapAll(self::search($self->node, static fn(Node $node) => $node->attribute('name') === $name));
        });
        foreach (['forms' => 'form', 'images' => 'img', 'links' => 'a', 'scripts' => 'script'] as $name => $tag) {
            $this->getter($prototype, $name, fn() => $this->host->wrappers->wrapAll(self::search($page->document, static fn(Node $node) => $node->tag === $tag)));
        }
    }

    private static function root(JsNode $document): Node
    {
        return $document->node->elements()[0] ?? $document->node->append(new Node('html'));
    }

    private function installFactories(JsObject $prototype): void
    {
        $wrap = $this->host->wrappers->wrap(...);
        $this->method($prototype, 'createElement', 1, function (JsNode $self, array $arguments) use ($wrap): mixed {
            $tag = strtolower($this->string($arguments[0] ?? null));
            return preg_match('/^[a-z][^\s\/>\0]*$/', $tag) ? $wrap(new Node($tag)) : $this->fail('Error', "The tag name provided ('$tag') is not a valid name");
        });
        $this->method($prototype, 'createElementNS', 2, fn(JsNode $self, array $arguments) => $wrap(new Node(strtolower($this->string($arguments[1] ?? null)))));
        $this->method($prototype, 'createTextNode', 1, fn(JsNode $self, array $arguments) => $wrap(Node::text($this->string($arguments[0] ?? null))));
        $this->method($prototype, 'createComment', 1, static fn() => $wrap(Node::text('')));
        $this->method($prototype, 'createDocumentFragment', 0, static fn() => $wrap(new Node(Node::FRAGMENT)));
        $this->method($prototype, 'createEvent', 1, fn() => $this->engine->newObject(['initEvent' => $this->engine->nativeFunction('initEvent', 1, static fn() => null)]));
        $implementation = $this->engine->newObject();
        $this->getter($prototype, 'implementation', static fn() => $implementation);
        $this->method($implementation, 'createHTMLDocument', 1, static fn() => $wrap(Parser::parseDocument('<head></head><body></body>', true)));
        $this->method($implementation, 'hasFeature', 0, static fn() => true);
        foreach (['write', 'writeln'] as $name) {
            $this->method($prototype, $name, 1, function (JsNode $self, array $arguments): void {
                $script = $this->host->currentScript;
                $parent = $script?->parent ?? $this->host->page->root()->find('body') ?? $this->host->page->root();
                $parent->insertBefore(Parser::parseFragment(implode('', array_map($this->string(...), $arguments))), $script?->sibling(1));
                $this->host->markChanged();
            });
        }
    }

    private function installState(JsObject $prototype, JsObject $global): void
    {
        $page = $this->host->page;
        $this->getter($prototype, 'title', static fn() => trim($page->document->find('title')?->textContent() ?? ''), function (JsNode $self, mixed $value) use ($page): void {
            $title = $page->document->find('title') ?? $page->root()->insertBefore(new Node('title'), $page->root()->children[0] ?? null);
            $title->removeChildren();
            $title->append(Node::text($this->string($value)));
            $this->host->markChanged();
        });
        $this->getter($prototype, 'readyState', fn() => $this->host->readyState);
        $this->getter($prototype, 'URL', static fn() => $page->url);
        $this->getter($prototype, 'baseURI', static fn() => $page->baseUrl);
        $this->getter($prototype, 'referrer', static fn() => '');
        $this->getter($prototype, 'hidden', static fn() => false);
        $this->getter($prototype, 'visibilityState', static fn() => 'visible');
        $this->getter($prototype, 'compatMode', static fn() => 'CSS1Compat');
        $this->getter($prototype, 'defaultView', static fn() => $global);
        $this->getter($prototype, 'location', static fn() => $global->get('location'), fn(JsNode $self, mixed $value) => $this->host->navigate($this->string($value)));
        $this->getter(
            $prototype,
            'cookie',
            fn() => implode('; ', array_map(static fn(string $name, string $value) => "$name=$value", array_keys($this->cookies), $this->cookies)),
            function (JsNode $self, mixed $value): void {
                [$name, $content] = explode('=', explode(';', $this->string($value))[0], 2) + [1 => ''];
                $this->cookies[trim($name)] = trim($content);
            },
        );
    }
}
