<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use WeakMap;

final class EventDispatcher
{
    /** @var WeakMap<JsObject,array<string,list<array{JsObject,bool,bool}>>> */
    private WeakMap $listeners;
    /** @var WeakMap<Node,array<string,array{string,?JsFunction}>> */
    private WeakMap $attributeHandlers;

    public function __construct(private readonly Engine $engine, private readonly NodeWrappers $wrappers)
    {
        $this->listeners = new WeakMap();
        $this->attributeHandlers = new WeakMap();
    }

    public function add(JsObject $target, string $type, JsObject $listener, bool $isCapture, bool $isOnce): void
    {
        $byType = $this->listeners[$target] ?? [];
        foreach ($byType[$type] ?? [] as [$existing, $existingCapture]) {
            if ($existing === $listener && $existingCapture === $isCapture) {
                return;
            }
        }
        $byType[$type][] = [$listener, $isCapture, $isOnce];
        $this->listeners[$target] = $byType;
    }

    public function remove(JsObject $target, string $type, mixed $listener, bool $isCapture): void
    {
        $byType = $this->listeners[$target] ?? [];
        $byType[$type] = array_values(array_filter(
            $byType[$type] ?? [],
            static fn(array $entry) => $entry[0] !== $listener || $entry[1] !== $isCapture,
        ));
        $this->listeners[$target] = $byType;
    }

    public function dispatch(JsObject $target, JsEvent $event): bool
    {
        $path = $this->path($target);
        $event->properties['target'] = $event->properties['srcElement'] = $target;
        foreach (array_reverse($path) as $current) {
            $this->invoke($current, $event, true);
        }
        foreach ($event->bubbles() ? $path : [$target] as $current) {
            $this->invoke($current, $event, false);
        }
        $event->properties['currentTarget'] = null;

        return !$event->isDefaultPrevented;
    }

    /** @return list<JsObject> */
    private function path(JsObject $target): array
    {
        $path = [$target];
        if (!$target instanceof JsNode) {
            return $path;
        }
        for ($node = $target->node; $node->parent !== null; $node = $node->parent) {
            $path[] = $this->wrappers->wrap($node->parent);
        }
        if ($node->tag === Node::DOCUMENT) {
            $path[] = $this->engine->realm->global;
        }

        return $path;
    }

    private function invoke(JsObject $current, JsEvent $event, bool $isCapture): void
    {
        if ($event->isPropagationStopped) {
            return;
        }
        $event->properties['currentTarget'] = $current;
        if (!$isCapture) {
            $handler = $this->inlineHandler($current, $event->type);
            if ($handler !== null && $this->call($handler, $current, $event) === false) {
                $event->isDefaultPrevented = true;
            }
        }
        foreach (($this->listeners[$current] ?? [])[$event->type] ?? [] as [$listener, $listensCapture, $isOnce]) {
            if ($event->isImmediatelyStopped) {
                return;
            }
            if ($listensCapture === $isCapture) {
                if ($isOnce) {
                    $this->remove($current, $event->type, $listener, $listensCapture);
                }
                $this->call($listener, $current, $event);
            }
        }
    }

    private function inlineHandler(JsObject $current, string $type): ?JsFunction
    {
        $property = $current->properties["on$type"] ?? null;
        if ($property !== null) {
            return $property instanceof JsFunction ? $property : null;
        }
        if (!$current instanceof JsNode) {
            return null;
        }
        $source = $current->node->attribute("on$type");

        return $source === null ? null : $this->compileAttribute($current->node, $type, $source);
    }

    private function compileAttribute(Node $node, string $type, string $source): ?JsFunction
    {
        $compiled = $this->attributeHandlers[$node] ?? [];
        if (($compiled[$type][0] ?? null) !== $source) {
            try {
                $handler = $this->engine->createFunction(['event'], $source);
            } catch (JsThrow $thrown) {
                $this->engine->reportUnhandled($thrown->value);
                $handler = null;
            }
            $compiled[$type] = [$source, $handler];
            $this->attributeHandlers[$node] = $compiled;
        }

        return $compiled[$type][1];
    }

    private function call(JsObject $listener, JsObject $current, JsEvent $event): mixed
    {
        try {
            $isFunction = $listener instanceof JsFunction;
            $function = $isFunction ? $listener : $listener->get('handleEvent');

            return $this->engine->call($function, $isFunction ? $current : $listener, [$event], 'handleEvent');
        } catch (JsThrow $thrown) {
            $this->engine->reportUnhandled($thrown->value);

            return null;
        }
    }
}
