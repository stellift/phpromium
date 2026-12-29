<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Nodes\JsNode;
use Phpromium\Web\Nodes\NodeWrappers;

final readonly class EventPath
{
    public function __construct(private NodeWrappers $wrappers, private JsObject $window) {}

    /** @return list<EventPathStep> */
    public function of(JsObject $target, JsEvent $event): array
    {
        $related = $event->details['relatedTarget'] ?? null;
        if (!$target instanceof JsNode) {
            return [new EventPathStep($target, $target, $related)];
        }
        $steps = [];
        $targetRoot = $target->node->root();
        for ($node = $target->node; $node !== null; $node = $this->parentOf($node, $targetRoot, $event->is('composed'))) {
            $relative = $related instanceof JsNode ? $this->retarget($related->node, $node) : $related;
            $steps[] = $step = new EventPathStep($this->wrappers->wrap($node), $this->retarget($target->node, $node), $relative);
            if ($relative instanceof JsNode && $relative === $step->target && $related !== $target) {
                array_pop($steps);
                break;
            }
            if ($node->tag === Node::DOCUMENT && $event->type !== 'load') {
                $steps[] = new EventPathStep($this->window, $step->target, $relative);
            }
        }

        return $steps;
    }

    private function parentOf(Node $node, Node $targetRoot, bool $isComposed): ?Node
    {
        if ($node->host !== null) {
            return $isComposed || $node !== $targetRoot ? $node->host : null;
        }

        return $node->assignedSlot() ?? $node->parent;
    }

    private function retarget(Node $target, Node $against): JsNode
    {
        for ($root = $target->root(); $root->host !== null && !$root->containsComposed($against); $root = $target->root()) {
            $target = $root->host;
        }

        return $this->wrappers->wrap($target);
    }
}
