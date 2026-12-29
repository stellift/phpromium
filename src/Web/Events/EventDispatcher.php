<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Dom\Node;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Web\Nodes\JsNode;
use Phpromium\Web\Nodes\NodeWrappers;
use WeakMap;

final class EventDispatcher
{
    private const PASSIVE_BY_DEFAULT = ['touchstart', 'touchmove', 'wheel', 'mousewheel'];

    private readonly EventPath $path;
    /** @var WeakMap<JsObject,array<string,list<EventListener>>> */
    private WeakMap $listeners;
    /** @var WeakMap<Node,array<string,array{string,?JsFunction}>> */
    private WeakMap $attributeHandlers;
    public ?JsEvent $current = null;

    public function __construct(private readonly Engine $engine, NodeWrappers $wrappers)
    {
        $this->path = new EventPath($wrappers, $engine->realm->global);
        $this->listeners = new WeakMap();
        $this->attributeHandlers = new WeakMap();
    }

    public function add(JsObject $target, string $type, EventListener $listener): bool
    {
        $byType = $this->listeners[$target] ?? [];
        if ($this->find($byType[$type] ?? [], $listener->callback, $listener->isCapture) !== null) {
            return false;
        }
        $byType[$type][] = $listener;
        $this->listeners[$target] = $byType;

        return true;
    }

    public function remove(JsObject $target, string $type, mixed $callback, bool $isCapture): void
    {
        $listener = $this->find($this->listeners[$target][$type] ?? [], $callback, $isCapture);
        if ($listener !== null) {
            $this->discard($target, $type, $listener);
        }
    }

    /** @param list<EventListener> $listeners */
    private function find(array $listeners, mixed $callback, bool $isCapture): ?EventListener
    {
        return array_find($listeners, static fn(EventListener $listener) => $listener->callback === $callback && $listener->isCapture === $isCapture && !$listener->isHandler);
    }

    private function discard(JsObject $target, string $type, EventListener $listener): void
    {
        $listener->isRemoved = true;
        $byType = $this->listeners[$target];
        $byType[$type] = array_values(array_filter($byType[$type], static fn(EventListener $entry) => $entry !== $listener));
        $this->listeners[$target] = $byType;
    }

    public function handler(JsObject $target, string $type): ?JsObject
    {
        $listener = array_find($this->listeners[$target][$type] ?? [], static fn(EventListener $listener) => $listener->isHandler);

        return $listener?->callback ?? $this->attributeHandler($target, $type);
    }

    public function setHandler(JsObject $target, string $type, mixed $callback): void
    {
        $existing = array_find($this->listeners[$target][$type] ?? [], static fn(EventListener $listener) => $listener->isHandler);
        if (!$callback instanceof JsObject) {
            $existing === null || $this->discard($target, $type, $existing);
        } elseif ($existing !== null) {
            $existing->callback = $callback;
        } else {
            $byType = $this->listeners[$target] ?? [];
            $byType[$type][] = new EventListener($callback, isHandler: true);
            $this->listeners[$target] = $byType;
        }
    }

    public function dispatch(JsObject $target, JsEvent $event): bool
    {
        $event->path = $this->path->of($target, $event);
        $event->isDispatching = true;
        for ($index = count($event->path) - 1; $index >= 0; $index--) {
            $this->visit($event->path[$index], $event, true);
        }
        foreach ($event->path as $step) {
            if ($event->is('bubbles') || $step->current === $step->target) {
                $this->visit($step, $event, false);
            }
        }
        $event->target = array_last($event->path)?->target ?? $target;
        $event->currentTarget = null;
        $event->phase = JsEvent::NONE;
        $event->path = [];
        $event->isDispatching = $event->isPropagationStopped = $event->isImmediatelyStopped = false;

        return !$event->isDefaultPrevented;
    }

    private function visit(EventPathStep $step, JsEvent $event, bool $isCapture): void
    {
        $current = $step->current;
        $listeners = $this->listeners[$current][$event->type] ?? [];
        $attributeHandler = $isCapture ? null : $this->fallbackHandler($current, $event->type, $listeners);
        if ($event->isPropagationStopped || ($listeners === [] && $attributeHandler === null)) {
            return;
        }
        $event->target = $step->target;
        $event->currentTarget = $current;
        $event->phase = $current === $step->target ? JsEvent::AT_TARGET : ($isCapture ? JsEvent::CAPTURING : JsEvent::BUBBLING);
        if ($step->relatedTarget !== null) {
            $event->details['relatedTarget'] = $step->relatedTarget;
        }
        if ($attributeHandler !== null) {
            $this->runHandler($attributeHandler, $current, $event);
        }
        foreach ($listeners as $listener) {
            if ($listener->isCapture === $isCapture && !$listener->isRemoved && !$event->isImmediatelyStopped) {
                $this->run($listener, $current, $event);
            }
        }
    }

    private function run(EventListener $listener, JsObject $current, JsEvent $event): void
    {
        if ($listener->isHandler) {
            $this->runHandler($listener->callback, $current, $event);
            return;
        }
        if ($listener->isOnce) {
            $this->discard($current, $event->type, $listener);
        }
        $event->isPassive = $listener->isPassive;
        $this->call($listener->callback, $current, [$event]);
        $event->isPassive = false;
    }

    private function runHandler(JsObject $handler, JsObject $current, JsEvent $event): void
    {
        $isWindowError = $event->type === 'error' && $current === $this->engine->realm->global;
        $arguments = $isWindowError ? array_map(static fn(string $name) => $event->details[$name] ?? null, ['message', 'filename', 'lineno', 'colno', 'error']) : [$event];
        $result = $this->call($handler, $current, $arguments);
        if ($result === $isWindowError && $result !== null) {
            $event->preventDefault();
        }
    }

    /** @param list<EventListener> $listeners */
    private function fallbackHandler(JsObject $current, string $type, array $listeners): ?JsFunction
    {
        return array_any($listeners, static fn(EventListener $listener) => $listener->isHandler) ? null : $this->attributeHandler($current, $type);
    }

    private function attributeHandler(JsObject $current, string $type): ?JsFunction
    {
        if (!$current instanceof JsNode) {
            $property = $current === $this->engine->realm->global ? null : $current->get("on$type");
            return $property instanceof JsFunction ? $property : null;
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

    /** @param list<mixed> $arguments */
    private function call(JsObject $listener, JsObject $current, array $arguments): mixed
    {
        $previous = $this->current;
        $this->current = $arguments[0] instanceof JsEvent ? $arguments[0] : $previous;
        try {
            $isFunction = $listener instanceof JsFunction;
            $function = $isFunction ? $listener : $listener->get('handleEvent');
            if ($function === null || $function === JsNull::Null) {
                return null;
            }

            return $this->engine->call($function, $isFunction ? $current : $listener, $arguments, 'handleEvent');
        } catch (JsThrow $thrown) {
            $this->engine->reportUnhandled($thrown->value);
            return null;
        } finally {
            $this->current = $previous;
        }
    }
}
