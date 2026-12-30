<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Web\Nodes\JsNode;
use Phpromium\Web\ScriptHost;

final class CustomElements
{
    private const CALLBACKS = ['connectedCallback', 'disconnectedCallback', 'adoptedCallback', 'attributeChangedCallback'];
    private const RESERVED_NAMES = ['annotation-xml', 'color-profile', 'font-face', 'font-face-src', 'font-face-uri', 'font-face-format', 'font-face-name', 'missing-glyph'];

    /** @var array<string,CustomElementDefinition> */
    private array $byName = [];
    /** @var array<int,CustomElementDefinition> */
    private array $byConstructor = [];
    /** @var array<string,JsPromise> */
    private array $awaited = [];
    /** @var array<string,list<Node>> elements of the document by tag */
    private array $elements = [];
    private int $elementsVersion = -1;

    public function __construct(private readonly ScriptHost $host) {}

    public function isValidName(string $name): bool
    {
        return \Phpromium\Web\Nodes\NodeWrappers::isCustomName($name) && !in_array($name, self::RESERVED_NAMES, true);
    }

    public function define(string $name, JsFunction $constructor, ?string $extends): void
    {
        if (!$this->isValidName($name)) {
            $this->host->exceptions->throw('SyntaxError', "\"$name\" is not a valid custom element name");
        }
        if (isset($this->byName[$name]) || isset($this->byConstructor[spl_object_id($constructor)])) {
            $this->host->exceptions->throw('NotSupportedError', "the name \"$name\" or this constructor has already been used with this registry");
        }
        $prototype = $constructor->get('prototype');
        if (!$prototype instanceof JsObject) {
            $this->host->engine->throwError('TypeError', 'constructor prototype is not an object');
        }
        $callbacks = $this->readCallbacks($prototype);
        $observed = isset($callbacks['attributeChangedCallback']) ? $constructor->get('observedAttributes') : null;
        $names = $observed === null ? [] : array_map($this->host->engine->conversions->toString(...), $this->host->engine->iteration->toList($observed));
        $definition = new CustomElementDefinition($name, $extends ?? $name, $constructor, $callbacks, array_flip($names));
        $this->byName[$name] = $this->byConstructor[spl_object_id($constructor)] = $definition;
        foreach ($this->elementsOf($definition->localName) as $node) {
            $this->definitionFor($node) === $definition && $this->connect($node);
        }
        if (isset($this->awaited[$name])) {
            $this->awaited[$name]->resolve($constructor);
            unset($this->awaited[$name]);
        }
    }

    /** @return list<Node> */
    private function elementsOf(string $tag): array
    {
        if ($this->elementsVersion !== Node::$version) {
            $this->elementsVersion = Node::$version;
            $this->elements = [];
            foreach ($this->host->page->document->composedDescendants() as $node) {
                $this->elements[$node->tag][] = $node;
            }
        }

        return $this->elements[$tag] ?? [];
    }

    /** @return array<string,JsFunction> */
    private function readCallbacks(JsObject $prototype): array
    {
        $callbacks = [];
        foreach (self::CALLBACKS as $name) {
            $callback = $prototype->get($name);
            if ($callback instanceof JsFunction) {
                $callbacks[$name] = $callback;
            }
        }

        return $callbacks;
    }

    public function constructorOf(string $name): ?JsFunction
    {
        return isset($this->byName[$name]) ? $this->byName[$name]->constructor : null;
    }

    public function nameOf(mixed $constructor): ?string
    {
        return $constructor instanceof JsObject && isset($this->byConstructor[spl_object_id($constructor)]) ? $this->byConstructor[spl_object_id($constructor)]->name : null;
    }

    public function whenDefined(string $name): JsPromise
    {
        if (isset($this->byName[$name])) {
            return JsPromise::resolved($this->host->engine, $this->byName[$name]->constructor);
        }

        return $this->awaited[$name] ??= new JsPromise($this->host->engine);
    }

    private function definitionFor(Node $node): ?CustomElementDefinition
    {
        if ($this->byName === [] || !$node->isElement() || !$node->isHtml()) {
            return null;
        }
        $definition = $this->byName[$node->tag] ?? $this->byName[$node->attribute('is') ?? ''] ?? null;

        return $definition?->localName === $node->tag ? $definition : null;
    }

    public function create(string $tag, ?string $is): ?JsNode
    {
        $definition = $this->byName[$is ?? $tag] ?? null;
        if ($definition === null || $definition->localName !== $tag) {
            return null;
        }
        if ($is !== null) {
            $wrapper = $this->host->wrappers->wrap(new Node($tag, ['is' => $is]));
            $this->upgrade($wrapper->node, $definition);
            return $wrapper;
        }
        try {
            $element = $definition->constructor->construct([], $definition->constructor);
            return $element instanceof JsNode ? $element : $this->host->engine->throwError('TypeError', 'The result must implement HTMLElement interface');
        } catch (JsThrow $thrown) {
            $this->host->engine->reportUnhandled($thrown->value);
            return null;
        }
    }

    public function constructBase(?JsObject $newTarget): JsNode
    {
        $definition = $newTarget === null ? null : $this->byConstructor[spl_object_id($newTarget)] ?? null;
        if ($definition === null) {
            $this->host->engine->throwError('TypeError', 'Illegal constructor');
        }
        $prototype = $newTarget->get('prototype');
        $last = array_key_last($definition->constructionStack);
        $element = $last === null ? $this->host->wrappers->wrap(new Node($definition->localName)) : $definition->constructionStack[$last];
        if ($element === null) {
            $this->host->engine->throwError('TypeError', 'This instance is already constructed');
        }
        if ($last === null) {
            $element->definition = $definition;
        } else {
            $definition->constructionStack[$last] = null;
        }
        $element->prototype = $prototype instanceof JsObject ? $prototype : $element->prototype;

        return $element;
    }

    private function upgrade(Node $node, CustomElementDefinition $definition): void
    {
        $element = $this->host->wrappers->wrap($node);
        $element->definition = $definition;
        $definition->constructionStack[] = $element;
        try {
            $result = $definition->constructor->construct([], $definition->constructor);
            if ($result !== $element) {
                $this->host->engine->throwError('TypeError', 'The custom element constructor returned a different object');
            }
        } catch (JsThrow $thrown) {
            $element->definition = null;
            $element->hasFailedUpgrade = true;
            $this->host->engine->reportUnhandled($thrown->value);
            return;
        } finally {
            array_pop($definition->constructionStack);
        }
        foreach ($definition->observedAttributes as $name => $_) {
            $value = $node->attribute((string) $name);
            $value === null || $this->attributeChanged($node, (string) $name, null, $value);
        }
    }

    public function upgradeIfDefined(Node $node): void
    {
        $definition = $this->definitionFor($node);
        if ($definition !== null && ($node->wrapper === null || ($node->wrapper->definition === null && !$node->wrapper->hasFailedUpgrade))) {
            $this->upgrade($node, $definition);
        }
    }

    public function upgradeTree(Node $root): void
    {
        foreach ($this->byName === [] ? [] : $root->composedDescendants() as $node) {
            $this->upgradeIfDefined($node);
        }
    }

    public function connect(Node $node): void
    {
        $this->upgradeIfDefined($node);
        $element = $node->wrapper;
        if ($element?->definition !== null && !$element->isConnected && $this->host->isConnected($node)) {
            $element->isConnected = true;
            $this->react($element, 'connectedCallback', []);
        }
    }

    public function disconnectTree(Node $root): void
    {
        foreach ($this->byName === [] || $root->tag === Node::TEXT ? [] : $root->composedDescendants() as $node) {
            $element = $node->wrapper;
            if ($element?->definition !== null && $element->isConnected && !$this->host->isConnected($node)) {
                $element->isConnected = false;
                $this->react($element, 'disconnectedCallback', []);
            }
        }
    }

    public function adoptTree(Node $root, ?Node $from, ?Node $to): void
    {
        foreach ($this->byName === [] ? [] : $root->composedDescendants() as $node) {
            if ($node->wrapper?->definition !== null) {
                $documents = array_map(fn(?Node $document) => $this->host->wrappers->wrap($document ?? $this->host->page->document), [$from, $to]);
                $this->react($node->wrapper, 'adoptedCallback', $documents);
            }
        }
    }

    public function attributeChanged(Node $node, string $name, ?string $old, ?string $new): void
    {
        $definition = $node->wrapper?->definition;
        if ($definition !== null && isset($definition->observedAttributes[$name])) {
            $this->react($node->wrapper, 'attributeChangedCallback', [$name, $old ?? JsNull::Null, $new ?? JsNull::Null, JsNull::Null]);
        }
    }

    /** @param list<mixed> $arguments */
    private function react(JsNode $element, string $name, array $arguments): void
    {
        $callback = $element->definition->callbacks[$name] ?? null;
        if ($callback === null) {
            return;
        }
        try {
            $callback->call($element, $arguments);
        } catch (JsThrow $thrown) {
            $this->host->engine->reportUnhandled($thrown->value);
        }
    }
}
