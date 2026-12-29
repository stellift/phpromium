<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;

final class EventBindings extends Bindings
{
    public function install(JsObject $global): void
    {
        $this->installTarget($global);
        foreach (EventInterfaces::ATTRIBUTES as $name => [$parent, $attributes]) {
            $prototype = $this->interface($name, $parent, fn(mixed $self, array $arguments, ?JsObject $newTarget) => $this->create($name, $arguments, $this->requireNew($newTarget, $name)), 1);
            foreach (array_keys($attributes) as $attribute) {
                $this->getter($prototype, $attribute, static fn(JsEvent $self) => $self->details[$attribute] ?? null);
            }
        }
        $this->installState($this->prototype('Event'));
        $this->installMethods($this->prototype('Event'));
        $this->installPointer();
        $this->installClipboard($this->interface('DataTransfer'));
        foreach (EventInterfaces::INITIALIZERS as $method => [$interface, $parameters]) {
            $this->installInitializer($this->prototype($interface), $method, $parameters);
        }
        $this->getter($global, 'event', fn() => $this->host->events->current);
    }

    private function installClipboard(JsObject $prototype): void
    {
        $this->method($prototype, 'getData', 1, fn(ClipboardData $self, array $arguments) => $self->read($this->string($arguments[0] ?? '')));
        $this->method($prototype, 'setData', 2, fn(ClipboardData $self, array $arguments) => $self->write($this->string($arguments[0] ?? ''), $this->string($arguments[1] ?? '')));
        $this->getter($prototype, 'types', fn(ClipboardData $self) => $this->engine->newArray($self->formats()));
        foreach (['items', 'files'] as $name) {
            $this->getter($prototype, $name, fn() => $this->engine->newArray());
        }
    }

    private function create(string $interface, array $arguments, JsObject $newTarget): JsEvent
    {
        if ($arguments === []) {
            $this->fail('TypeError', "Failed to construct '$interface': 1 argument required, but only 0 present.");
        }
        $details = EventInterfaces::defaults($interface);
        $options = $arguments[1] ?? null;
        foreach ($options instanceof JsObject ? $details : [] as $name => $default) {
            $value = $options->get($name);
            $details[$name] = $value === null ? $default : $this->coerce($value, $default);
        }
        $details = self::completeCoordinates($details);

        return new JsEvent($this->engine->prototypeFor($newTarget, $this->prototype($interface)), $this->string($arguments[0]), $details, $this->host->now());
    }

    /**
     * @param array<string,mixed> $details
     * @return array<string,mixed>
     */
    private static function completeCoordinates(array $details): array
    {
        foreach (isset($details['clientX']) ? ['X', 'Y'] : [] as $axis) {
            foreach (['page', 'offset'] as $kind) {
                $details["$kind$axis"] = $details["$kind$axis"] === 0 ? $details["client$axis"] : $details["$kind$axis"];
            }
        }

        return $details;
    }

    private function coerce(mixed $value, mixed $default): mixed
    {
        return match (true) {
            is_bool($default) => Conversions::truthy($value),
            is_int($default) => is_int($value) || is_float($value) ? $value : $this->number($value),
            is_string($default) => $this->string($value),
            default => $value,
        };
    }

    private function installTarget(JsObject $global): void
    {
        $prototype = $this->interface('EventTarget', null, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsObject($this->engine->prototypeFor($newTarget, $this->prototype('EventTarget'))));
        $this->method($prototype, 'addEventListener', 2, function (mixed $self, array $arguments) use ($global): void {
            [$type, $callback, $options] = $arguments + [null, null, null];
            if ($callback instanceof JsObject) {
                $this->listen($self ?? $global, $this->string($type), $callback, $options);
            }
        });
        $this->method($prototype, 'removeEventListener', 2, function (mixed $self, array $arguments) use ($global): void {
            [$type, $callback, $options] = $arguments + [null, null, null];
            $this->host->events->remove($self ?? $global, $this->string($type), $callback, self::isCapture($options));
        });
        $this->method($prototype, 'dispatchEvent', 1, function (mixed $self, array $arguments) use ($global): bool {
            $event = $arguments[0] ?? null;
            if (!$event instanceof JsEvent) {
                $this->fail('TypeError', "Failed to execute 'dispatchEvent' on 'EventTarget': parameter 1 is not of type 'Event'.");
            }
            if ($event->isDispatching || $event->type === '') {
                $this->host->exceptions->throw('InvalidStateError', 'The event is already being dispatched.');
            }
            return $this->host->activation->dispatch($self ?? $global, $event);
        });
    }

    private function listen(JsObject $target, string $type, JsObject $callback, mixed $options): void
    {
        $read = static fn(string $name) => $options instanceof JsObject && Conversions::truthy($options->get($name));
        $signal = $options instanceof JsObject ? $options->get('signal') : null;
        if ($signal instanceof JsObject && $signal->get('aborted') === true) {
            return;
        }
        $isCapture = self::isCapture($options);
        $this->host->events->add($target, $type, new EventListener($callback, $isCapture, $read('once'), $read('passive')));
        if ($signal instanceof JsObject) {
            $abort = $this->engine->nativeFunction('', 0, fn() => $this->host->events->remove($target, $type, $callback, $isCapture));
            $this->host->events->add($signal, 'abort', new EventListener($abort, isOnce: true));
        }
    }

    private static function isCapture(mixed $options): bool
    {
        return Conversions::truthy($options instanceof JsObject ? $options->get('capture') : $options);
    }

    private function installState(JsObject $prototype): void
    {
        $this->getter($prototype, 'type', static fn(JsEvent $self) => $self->type);
        $this->getter($prototype, 'target', static fn(JsEvent $self) => $self->target ?? JsNull::Null);
        $this->getter($prototype, 'srcElement', static fn(JsEvent $self) => $self->target ?? JsNull::Null);
        $this->getter($prototype, 'currentTarget', static fn(JsEvent $self) => $self->currentTarget ?? JsNull::Null);
        $this->getter($prototype, 'eventPhase', static fn(JsEvent $self) => $self->phase);
        $this->getter($prototype, 'timeStamp', static fn(JsEvent $self) => $self->timeStamp);
        $this->getter($prototype, 'isTrusted', static fn(JsEvent $self) => $self->isTrusted);
        $this->getter($prototype, 'defaultPrevented', static fn(JsEvent $self) => $self->isDefaultPrevented);
        $this->getter($prototype, 'returnValue', static fn(JsEvent $self) => !$self->isDefaultPrevented, static function (JsEvent $self, mixed $value): void {
            Conversions::truthy($value) || $self->preventDefault();
        });
        $this->getter($prototype, 'cancelBubble', static fn(JsEvent $self) => $self->isPropagationStopped, static function (JsEvent $self, mixed $value): void {
            $self->isPropagationStopped = $self->isPropagationStopped || Conversions::truthy($value);
        });
        foreach ([$prototype, $this->host->interfaces->constructor('Event')] as $target) {
            $this->constants($target, ['NONE' => 0, 'CAPTURING_PHASE' => 1, 'AT_TARGET' => 2, 'BUBBLING_PHASE' => 3]);
        }
    }

    private function installMethods(JsObject $prototype): void
    {
        $this->method($prototype, 'preventDefault', 0, static fn(JsEvent $self) => $self->preventDefault());
        $this->method($prototype, 'stopPropagation', 0, static function (JsEvent $self): void {
            $self->isPropagationStopped = true;
        });
        $this->method($prototype, 'stopImmediatePropagation', 0, static function (JsEvent $self): void {
            $self->isPropagationStopped = $self->isImmediatelyStopped = true;
        });
        $this->method($prototype, 'composedPath', 0, fn(JsEvent $self) => $this->engine->newArray(array_map(static fn(EventPathStep $step) => $step->current, $self->path)));
    }

    private function installPointer(): void
    {
        $mouse = $this->prototype('MouseEvent');
        $this->getter($mouse, 'x', static fn(JsEvent $self) => $self->details['clientX']);
        $this->getter($mouse, 'y', static fn(JsEvent $self) => $self->details['clientY']);
        foreach (['MouseEvent', 'KeyboardEvent'] as $interface) {
            $this->method($this->prototype($interface), 'getModifierState', 1, fn(JsEvent $self, array $arguments) => $self->is(match ($this->string($arguments[0] ?? null)) {
                'Control' => 'ctrlKey',
                'Shift' => 'shiftKey',
                'Alt' => 'altKey',
                'Meta' => 'metaKey',
                default => '',
            }));
        }
        $this->method($this->prototype('PointerEvent'), 'getCoalescedEvents', 0, fn() => $this->engine->newArray());
        $this->constants($this->host->interfaces->constructor('WheelEvent'), ['DOM_DELTA_PIXEL' => 0, 'DOM_DELTA_LINE' => 1, 'DOM_DELTA_PAGE' => 2]);
    }

    /** @param list<string> $parameters */
    private function installInitializer(JsObject $prototype, string $method, array $parameters): void
    {
        $this->method($prototype, $method, 1, function (JsEvent $self, array $arguments) use ($parameters): void {
            if ($self->isDispatching) {
                return;
            }
            $self->type = $this->string($arguments[0] ?? null);
            $self->isDefaultPrevented = false;
            foreach ($parameters as $index => $name) {
                $value = $arguments[$index + 1] ?? null;
                if ($value !== null) {
                    $self->details[$name] = $this->coerce($value, $self->details[$name] ?? null);
                }
            }
        });
    }
}
