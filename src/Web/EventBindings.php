<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;

final class EventBindings extends Bindings
{
    private const EVENT_TYPES = ['CustomEvent', 'UIEvent', 'MouseEvent', 'KeyboardEvent', 'InputEvent', 'FocusEvent', 'PointerEvent', 'MessageEvent'];

    public function install(JsObject $global): void
    {
        $this->installTarget($global);
        $prototype = $this->host->eventPrototype;
        foreach (['Event', ...self::EVENT_TYPES] as $name) {
            $this->constructor($global, $name, 1, $prototype, fn(mixed $self, array $arguments) => $this->create($arguments));
        }
        $this->installEvent($prototype);
    }

    private function create(array $arguments): JsEvent
    {
        $details = $arguments[1] ?? null;

        return new JsEvent($this->host->eventPrototype, $this->string($arguments[0] ?? null), ($details instanceof JsObject ? $details->properties : []) + ['detail' => null]);
    }

    private function installTarget(JsObject $global): void
    {
        $prototype = $this->host->wrappers->eventTargetPrototype;
        $this->constructor($global, 'EventTarget', 0, $prototype, fn(mixed $self, array $arguments, ?JsObject $newTarget) => new JsObject($this->engine->prototypeFor($newTarget, $prototype)));
        $global->prototype = $prototype;
        $this->method($prototype, 'addEventListener', 2, function (mixed $self, array $arguments) use ($global): void {
            [$type, $listener, $options] = $arguments + [null, null, null];
            if ($listener instanceof JsObject) {
                $this->host->events->add($self ?? $global, $this->string($type), $listener, self::option($options, 'capture'), $options instanceof JsObject && self::option($options, 'once'));
            }
        });
        $this->method($prototype, 'removeEventListener', 2, function (mixed $self, array $arguments) use ($global): void {
            [$type, $listener, $options] = $arguments + [null, null, null];
            $this->host->events->remove($self ?? $global, $this->string($type), $listener, self::option($options, 'capture'));
        });
        $this->method($prototype, 'dispatchEvent', 1, fn(mixed $self, array $arguments) => $this->host->events->dispatch($self ?? $global, $arguments[0]));
    }

    private static function option(mixed $options, string $name): bool
    {
        return Conversions::truthy($options instanceof JsObject ? $options->get($name) : $options);
    }

    private function installEvent(JsObject $prototype): void
    {
        $this->method($prototype, 'preventDefault', 0, static function (JsEvent $self): void {
            $self->isDefaultPrevented = $self->isDefaultPrevented || $self->properties['cancelable'] === true;
        });
        $this->method($prototype, 'stopPropagation', 0, static function (JsEvent $self): void {
            $self->isPropagationStopped = true;
        });
        $this->method($prototype, 'stopImmediatePropagation', 0, static function (JsEvent $self): void {
            $self->isPropagationStopped = $self->isImmediatelyStopped = true;
        });
        $this->getter($prototype, 'defaultPrevented', static fn(JsEvent $self) => $self->isDefaultPrevented);
    }
}
