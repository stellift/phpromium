<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Events\JsEvent;
use Phpromium\Web\Forms\FormValidity;
use Phpromium\Web\Nodes\JsNode;

final class Activation
{
    private const ACTIVATABLE = ['a', 'area', 'button', 'input', 'label', 'summary'];

    public function __construct(private readonly ScriptHost $host) {}

    public function dispatch(JsObject $target, JsEvent $event): bool
    {
        $node = $event->type === 'click' && $target instanceof JsNode ? $this->activationTarget($target->node) : null;
        if ($node === null) {
            return $this->host->events->dispatch($target, $event);
        }
        $undo = FormControl::isTickable($node) ? $this->tick($node) : null;
        $isAllowed = $this->host->events->dispatch($target, $event);
        if ($isAllowed) {
            $this->activate($node, $target->node);
        } elseif ($undo !== null) {
            $undo();
        }

        return $isAllowed;
    }

    private function activationTarget(Node $node): ?Node
    {
        for (; $node !== null; $node = $node->renderedParent()) {
            if (in_array($node->tag, self::ACTIVATABLE, true) && $node->attribute('disabled') === null) {
                return $node;
            }
        }

        return null;
    }

    private function tick(Node $control): \Closure
    {
        $root = $control->root();
        $checked = array_filter($root->descendants(), static fn(Node $node) => $node->tag === 'input' && $node->attribute('checked') !== null);
        FormControl::tick($control, $root);
        $this->host->markChanged();

        return function () use ($control, $checked): void {
            $control->removeAttribute('checked');
            foreach ($checked as $node) {
                $node->setAttribute('checked', '');
            }
        };
    }

    private function activate(Node $node, Node $origin): void
    {
        if ($node->tag === 'a' || $node->tag === 'area') {
            $reference = $node->attribute('href');
            $reference === null || $this->host->followLink($reference);
        } elseif (FormControl::isTickable($node)) {
            $this->host->fire($node, 'input', ['bubbles' => true, 'composed' => true]);
            $this->host->fire($node, 'change', ['bubbles' => true]);
        } elseif ($node->tag === 'label') {
            $this->activateLabel($node, $origin);
        } elseif ($node->tag === 'summary' && $node->parent?->tag === 'details') {
            $this->host->tree->setAttribute($node->parent, 'open', $node->parent->attribute('open') === null ? '' : null);
            $this->host->scheduleEvent($node->parent, 'toggle');
        } elseif (FormControl::isSubmitter($node) && ($form = FormControl::owner($node)) !== null) {
            $this->submit($form, $node);
        }
    }

    private function activateLabel(Node $label, Node $origin): void
    {
        $control = FormControl::labelled($label);
        if ($control === null || $control->contains($origin)) {
            return;
        }
        $this->host->moveFocus($control);
        $this->dispatch($this->host->wrappers->wrap($control), $this->host->createEvent('click', ['bubbles' => true, 'cancelable' => true, 'composed' => true]));
    }

    public function submit(Node $form, ?Node $submitter): void
    {
        if ($form->attribute('novalidate') === null && $submitter?->attribute('formnovalidate') === null) {
            foreach ($form->descendants() as $control) {
                if (in_array($control->tag, ['input', 'select', 'textarea'], true) && !FormValidity::of($control)['valid']) {
                    $this->host->fire($control, 'invalid', ['cancelable' => true]);
                    return;
                }
            }
        }
        $details = ['bubbles' => true, 'cancelable' => true, 'submitter' => $this->host->wrappers->wrap($submitter)];
        if ($this->host->fire($form, 'submit', $details)) {
            $this->navigateForm($form, $submitter);
        }
    }

    public function navigateForm(Node $form, ?Node $submitter): void
    {
        $request = FormControl::submission($form, $submitter, $this->host->page->baseUrl);
        if ($request !== null) {
            $this->host->navigate($request);
        }
    }
}
