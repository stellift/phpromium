<?php

declare(strict_types=1);

namespace Phpromium\Web\Observers;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Web\ScriptHost;
use WeakMap;

final class MutationObservers
{
    /** @var WeakMap<Node,array<int,MutationRegistration>> */
    private WeakMap $registrations;
    /** @var array<int,JsMutationObserver> */
    private array $pending = [];

    public function __construct(private readonly ScriptHost $host)
    {
        $this->registrations = new WeakMap();
    }

    public function isActive(): bool
    {
        return count($this->registrations) > 0;
    }

    public function register(Node $target, MutationRegistration $registration): void
    {
        $existing = $this->registrations[$target] ?? [];
        $existing[spl_object_id($registration->observer)] = $registration;
        $this->registrations[$target] = $existing;
    }

    public function disconnect(JsMutationObserver $observer): void
    {
        $id = spl_object_id($observer);
        $targets = [];
        foreach ($this->registrations as $target => $registrations) {
            if (isset($registrations[$id])) {
                $targets[] = $target;
            }
        }
        foreach ($targets as $target) {
            $remaining = array_diff_key($this->registrations[$target], [$id => true]);
            if ($remaining === []) {
                unset($this->registrations[$target]);
            } else {
                $this->registrations[$target] = $remaining;
            }
        }
        $observer->takeRecords();
    }

    /**
     * @param list<Node> $added
     * @param list<Node> $removed
     */
    public function recordChildren(Node $target, array $added, array $removed, ?Node $previous, ?Node $next): void
    {
        $this->record($target, 'childList', fn() => [
            'addedNodes' => $this->host->wrappers->staticList($added),
            'removedNodes' => $this->host->wrappers->staticList($removed),
            'previousSibling' => $this->host->wrappers->wrap($previous),
            'nextSibling' => $this->host->wrappers->wrap($next),
        ]);
    }

    public function recordAttribute(Node $target, string $name, ?string $old): void
    {
        $this->record($target, 'attributes', static fn() => ['attributeName' => $name], $old, $name);
    }

    public function recordText(Node $target, string $old): void
    {
        $this->record($target, 'characterData', static fn() => [], $old);
    }

    private function record(Node $target, string $type, \Closure $details, ?string $old = null, ?string $attribute = null): void
    {
        /** @var array<int,array{JsMutationObserver,bool}> $interested */
        $interested = [];
        for ($node = $target; $node !== null; $node = $node->parent) {
            foreach ($this->registrations[$node] ?? [] as $id => $registration) {
                if ($registration->accepts($type, $node === $target, $attribute)) {
                    $interested[$id] = [$registration->observer, ($interested[$id][1] ?? false) || $registration->wantsOldValue($type)];
                }
            }
        }
        foreach ($interested as $id => [$observer, $wantsOldValue]) {
            $observer->records[] = $this->createRecord($target, $type, $details() + ['oldValue' => $wantsOldValue ? $old ?? JsNull::Null : JsNull::Null]);
            if ($this->pending === []) {
                $this->host->engine->enqueueMicrotask($this->deliver(...));
            }
            $this->pending[$id] = $observer;
        }
    }

    /** @param array<string,mixed> $details */
    private function createRecord(Node $target, string $type, array $details): JsObject
    {
        $wrappers = $this->host->wrappers;

        return $this->host->engine->newObject($details + [
            'type' => $type, 'target' => $wrappers->wrap($target), 'addedNodes' => $wrappers->staticList([]), 'removedNodes' => $wrappers->staticList([]),
            'previousSibling' => JsNull::Null, 'nextSibling' => JsNull::Null, 'attributeName' => JsNull::Null, 'attributeNamespace' => JsNull::Null,
        ], $this->host->interfaces->prototype('MutationRecord'));
    }

    private function deliver(): void
    {
        $observers = $this->pending;
        $this->pending = [];
        foreach ($observers as $observer) {
            $records = $observer->takeRecords();
            if ($records === []) {
                continue;
            }
            try {
                $observer->callback->call($observer, [$this->host->engine->newArray($records), $observer]);
            } catch (JsThrow $thrown) {
                $this->host->engine->reportUnhandled($thrown->value);
            }
        }
    }
}
