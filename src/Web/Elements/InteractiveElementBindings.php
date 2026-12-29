<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class InteractiveElementBindings extends Bindings
{
    private const MODULE_METHODS = [
        'HTMLElement' => ['attachInternals'],
        'Element' => ['animate', 'requestFullscreen'],
        'HTMLDialogElement' => ['show', 'showModal', 'close'],
        'Document' => ['exitFullscreen', 'getAnimations'],
        'HTMLMediaElement' => ['addTextTrack'],
        'HTMLVideoElement' => ['getVideoPlaybackQuality', 'requestVideoFrameCallback', 'cancelVideoFrameCallback'],
    ];

    public function install(JsObject $global): void
    {
        foreach (self::MODULE_METHODS as $interface => $names) {
            foreach ($names as $name) {
                $this->method($this->prototype($interface), $name, 0, fn(mixed $self, array $arguments) => $this->host->modules->internal('elements', $name)->call($self, $arguments));
            }
        }
        $this->method($this->prototype('Document'), 'createRange', 0, static fn() => $global->get('Range')->construct([], $global->get('Range')));
        $this->method($this->prototype('Document'), 'getSelection', 0, static fn() => $global->get('getSelection')->call(null, []));
        $this->getter($this->prototype('Document'), 'timeline', fn() => $this->host->modules->internal('elements', 'timeline'));
        $this->getter($this->prototype('HTMLMediaElement'), 'textTracks', fn(JsNode $self) => $self->facet('textTracks', fn() => $this->host->modules->internal('elements', 'createTrackList')->call(null, [])));
        $element = $this->prototype('Element');
        $this->method($element, 'getAnimations', 0, fn() => $this->engine->newArray());
        $this->method($element, 'setPointerCapture', 1, static fn() => null);
        $this->method($element, 'releasePointerCapture', 1, static fn() => null);
        $this->method($element, 'hasPointerCapture', 1, static fn() => false);
        $this->method($element, 'checkVisibility', 0, function (JsNode $self, array $arguments): bool {
            $options = ($arguments[0] ?? null) instanceof JsObject ? $arguments[0] : null;
            return $this->isVisible($self->node, $this->isEnabled($options, 'opacity'), $this->isEnabled($options, 'visibility'));
        });
        $dialog = $this->prototype('HTMLDialogElement');
        $this->getter($dialog, 'returnValue', static fn(JsNode $self) => $self->mediaState['returnValue'] ?? '', function (JsNode $self, mixed $value): void {
            $self->mediaState['returnValue'] = $this->string($value);
        });
        foreach (['HTMLAnchorElement', 'HTMLLinkElement', 'HTMLAreaElement'] as $interface) {
            $this->installTokens($interface, 'relList', 'rel');
        }
        $this->installTokens('HTMLIFrameElement', 'sandbox', 'sandbox');
    }

    private function installTokens(string $interface, string $property, string $attribute): void
    {
        $this->getter(
            $this->prototype($interface),
            $property,
            fn(JsNode $self) => $self->facet($property, fn() => new JsTokenList($this->prototype('DOMTokenList'), $self->node, $attribute, $this->host->tree)),
            fn(JsNode $self, mixed $value) => $this->host->tree->setAttribute($self->node, $attribute, $this->string($value)),
        );
    }

    private function isEnabled(?JsObject $options, string $kind): bool
    {
        return $options !== null && (Conversions::truthy($options->get("{$kind}Property")) || Conversions::truthy($options->get($kind === 'opacity' ? 'checkOpacity' : 'checkVisibilityCSS')));
    }

    private function isVisible(Node $element, bool $checksOpacity, bool $checksVisibility): bool
    {
        if (!$this->host->isConnected($element)) {
            return false;
        }
        $this->host->refreshLayout();
        if ($checksVisibility && ($element->style['visibility'] ?? 'visible') !== 'visible') {
            return false;
        }
        for ($node = $element; $node !== null && $node->isElement(); $node = $node->renderedParent()) {
            if (($node->style['display'] ?? 'none') === 'none' || ($checksOpacity && (float) ($node->style['opacity'] ?? 1) === 0.0)) {
                return false;
            }
        }

        return true;
    }
}
