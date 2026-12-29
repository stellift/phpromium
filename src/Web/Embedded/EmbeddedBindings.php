<?php

declare(strict_types=1);

namespace Phpromium\Web\Embedded;

use Phpromium\Html\Parser;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class EmbeddedBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installCanvas($this->prototype('HTMLCanvasElement'));
        $this->installImage($this->prototype('HTMLImageElement'));
        $this->installFrame($this->prototype('HTMLIFrameElement'));
        $this->installScript($this->prototype('HTMLScriptElement'));
    }

    private function installCanvas(JsObject $prototype): void
    {
        $this->method($prototype, 'getContext', 1, fn(JsNode $self, array $arguments) => $this->host->modules->internal('canvas', 'getContext')->call(null, [$self, $this->string($arguments[0] ?? null)]));
        $this->method($prototype, 'toDataURL', 0, static fn() => 'data:,');
        $this->method($prototype, 'toBlob', 1, function (JsNode $self, array $arguments): void {
            $callback = $this->requireFunction($arguments[0] ?? null);
            $this->host->tasks->schedule(static fn() => $callback->call(null, [JsNull::Null]), 0);
        });
    }

    private function installImage(JsObject $prototype): void
    {
        $resources = $this->host->resources;
        $this->getter($prototype, 'complete', static fn(JsNode $self) => $resources->isComplete($self->node));
        $this->getter($prototype, 'currentSrc', static fn(JsNode $self) => $resources->currentSource($self->node));
        foreach (['Width', 'Height'] as $index => $dimension) {
            $this->getter($prototype, "natural$dimension", static fn(JsNode $self) => $resources->imageSize($self->node)[$index] ?? 0);
            $attribute = strtolower($dimension);
            $this->getter($prototype, $attribute, function (JsNode $self) use ($attribute, $index): int {
                $isConnected = $this->host->isConnected($self->node);
                return $isConnected ? (int) round($this->host->bounds($self->node)[$index + 2]) : (int) ($self->node->attribute($attribute) ?? $this->host->resources->imageSize($self->node)[$index] ?? 0);
            }, function (JsNode $self, mixed $value) use ($attribute): void {
                $this->host->tree->setAttribute($self->node, $attribute, (string) $this->integer($value));
            });
        }
        $this->method($prototype, 'decode', 0, function (JsNode $self) use ($resources): JsPromise {
            $promise = new JsPromise($this->engine);
            if ($resources->isComplete($self->node)) {
                $promise->resolve(null);
            } else {
                foreach (['load', 'error'] as $type) {
                    $this->host->events->add($self, $type, new \Phpromium\Web\Events\EventListener($this->engine->nativeFunction('', 0, static fn() => $promise->resolve(null)), isOnce: true));
                }
            }
            return $promise;
        });
    }

    private function installFrame(JsObject $prototype): void
    {
        $window = fn(JsNode $self) => $self->facet('contentWindow', $this->createFrameWindow(...));
        $isAvailable = fn(JsNode $self) => $this->host->isConnected($self->node);
        $this->getter($prototype, 'contentWindow', static fn(JsNode $self) => $isAvailable($self) ? $window($self) : JsNull::Null);
        $this->getter($prototype, 'contentDocument', static fn(JsNode $self) => $isAvailable($self) ? $window($self)->get('document') : JsNull::Null);
    }

    private function createFrameWindow(): JsObject
    {
        $global = $this->engine->realm->global;
        $window = $this->engine->newObject([], $this->prototype('EventTarget'));
        $document = $this->wrap(Parser::parseDocument('', true));
        $location = $this->engine->newObject(['href' => 'about:blank', 'protocol' => 'about:', 'host' => '', 'pathname' => 'blank', 'search' => '', 'hash' => '']);
        $this->method($location, 'replace', 1, static fn() => null);
        foreach (['document' => $document, 'location' => $location, 'parent' => $global, 'top' => $global, 'window' => $window, 'self' => $window, 'closed' => false] as $name => $value) {
            $window->define($name, $value);
        }
        $this->method($window, 'postMessage', 2, static fn() => null);

        return $window;
    }

    private function installScript(JsObject $prototype): void
    {
        $this->getter($prototype, 'text', static fn(JsNode $self) => $self->node->textContent(), function (JsNode $self, mixed $value): void {
            $self->set('textContent', $this->string($value));
        });
        $this->getter($prototype, 'async', fn(JsNode $self) => $this->host->scripts->isAsync($self->node), function (JsNode $self, mixed $value): void {
            $isAsync = Conversions::truthy($value);
            $this->host->scripts->preserveOrder($self->node, !$isAsync);
            $this->host->tree->setAttribute($self->node, 'async', $isAsync ? '' : null);
        });
        $this->method($this->host->interfaces->constructor('HTMLScriptElement'), 'supports', 1, fn(mixed $self, array $arguments) => in_array($this->string($arguments[0] ?? null), ['classic', 'module', 'importmap'], true));
    }
}
