<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsArray;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class ObserverBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installMutationObserver();
        $this->interface('ResizeObserverEntry');
        $this->interface('IntersectionObserverEntry');
        $resize = $this->interface('ResizeObserver', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsRenderingObserver(
            $this->engine->prototypeFor($newTarget, $this->prototype('ResizeObserver')),
            JsRenderingObserver::RESIZE,
            $this->requireFunction($arguments[0] ?? null),
        ), 1);
        $intersection = $this->interface('IntersectionObserver', null, $this->createIntersectionObserver(...), 1);
        array_map($this->installRenderingObserver(...), [$resize, $intersection]);
        foreach (['intersectionRatio', 'isIntersecting', 'target', 'time', 'boundingClientRect', 'intersectionRect', 'rootBounds'] as $name) {
            $this->getter($this->prototype('IntersectionObserverEntry'), $name, static fn() => null);
        }
        $this->getter($intersection, 'root', fn(JsRenderingObserver $self) => $this->wrap($self->root));
        $this->getter($intersection, 'rootMargin', static fn(JsRenderingObserver $self) => $self->margin);
        $this->getter($intersection, 'thresholds', fn(JsRenderingObserver $self) => $this->engine->newArray(array_map(Conversions::normalize(...), $self->thresholds)));
    }

    private function installMutationObserver(): void
    {
        $this->interface('MutationRecord');
        $prototype = $this->interface('MutationObserver', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsMutationObserver(
            $this->engine->prototypeFor($newTarget, $this->prototype('MutationObserver')),
            $this->requireFunction($arguments[0] ?? null),
        ), 1);
        $this->engine->realm->global->define('WebKitMutationObserver', $this->host->interfaces->constructor('MutationObserver'), JsObject::HIDDEN);
        $this->method($prototype, 'observe', 1, function (JsMutationObserver $self, array $arguments): void {
            $target = $this->requireNode($arguments[0] ?? null);
            $options = ($arguments[1] ?? null) instanceof JsObject ? $arguments[1] : $this->engine->newObject();
            $this->host->mutations->register($target, $this->createRegistration($self, $options));
        });
        $this->method($prototype, 'disconnect', 0, fn(JsMutationObserver $self) => $this->host->mutations->disconnect($self));
        $this->method($prototype, 'takeRecords', 0, fn(JsMutationObserver $self) => $this->engine->newArray($self->takeRecords()));
    }

    private function createRegistration(JsMutationObserver $observer, JsObject $options): MutationRegistration
    {
        $read = static fn(string $name) => Conversions::truthy($options->get($name));
        $filter = $options->get('attributeFilter');
        $attributes = $options->get('attributes') === null ? $filter !== null || $read('attributeOldValue') : $read('attributes');
        $characterData = $options->get('characterData') === null ? $read('characterDataOldValue') : $read('characterData');
        if (!$read('childList') && !$attributes && !$characterData) {
            $this->fail('TypeError', "The options object must set at least one of 'attributes', 'characterData', or 'childList' to true.");
        }

        return new MutationRegistration(
            $observer,
            $read('childList'),
            $attributes,
            $characterData,
            $read('subtree'),
            $read('attributeOldValue'),
            $read('characterDataOldValue'),
            $filter === null ? null : array_map($this->string(...), $this->engine->iteration->toList($filter)),
        );
    }

    private function createIntersectionObserver(mixed $self, array $arguments, ?JsObject $newTarget): JsRenderingObserver
    {
        $options = ($arguments[1] ?? null) instanceof JsObject ? $arguments[1] : $this->engine->newObject();
        $threshold = $options->get('threshold') ?? 0;
        $thresholds = array_map(fn(mixed $value) => (float) $this->number($value), $threshold instanceof JsArray ? $threshold->values() : [$threshold]);
        $root = $options->get('root');
        sort($thresholds);

        return new JsRenderingObserver(
            $this->engine->prototypeFor($newTarget, $this->prototype('IntersectionObserver')),
            JsRenderingObserver::INTERSECTION,
            $this->requireFunction($arguments[0] ?? null),
            $root instanceof JsNode ? $root->node : null,
            $this->string($options->get('rootMargin') ?? '0px'),
            $thresholds === [] ? [0.0] : $thresholds,
        );
    }

    private function installRenderingObserver(JsObject $prototype): void
    {
        $this->method($prototype, 'observe', 1, fn(JsRenderingObserver $self, array $arguments) => $this->host->renderingObservers->observe($self, $this->requireNode($arguments[0] ?? null)));
        $this->method($prototype, 'unobserve', 1, function (JsRenderingObserver $self, array $arguments): void {
            $self->unobserve($this->requireNode($arguments[0] ?? null));
            $this->host->renderingObservers->release($self);
        });
        $this->method($prototype, 'disconnect', 0, function (JsRenderingObserver $self): void {
            $self->targets = $self->previous = $self->entries = [];
            $this->host->renderingObservers->release($self);
        });
        $this->method($prototype, 'takeRecords', 0, fn(JsRenderingObserver $self) => $this->engine->newArray($self->takeEntries()));
    }
}
