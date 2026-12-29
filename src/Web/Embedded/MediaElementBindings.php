<?php

declare(strict_types=1);

namespace Phpromium\Web\Embedded;

use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPromise;
use Phpromium\Web\Bindings;
use Phpromium\Web\Nodes\JsNode;

final class MediaElementBindings extends Bindings
{
    private const READ_ONLY = [
        'paused' => true, 'ended' => false, 'seeking' => false, 'duration' => NAN, 'readyState' => 0, 'networkState' => 0, 'currentSrc' => '', 'error' => JsNull::Null,
        'mediaKeys' => JsNull::Null,
    ];
    private const WRITABLE = ['currentTime' => 0, 'volume' => 1, 'playbackRate' => 1, 'defaultPlaybackRate' => 1, 'preservesPitch' => true, 'srcObject' => JsNull::Null];

    private const STATES = [
        'NETWORK_EMPTY' => 0, 'NETWORK_IDLE' => 1, 'NETWORK_LOADING' => 2, 'NETWORK_NO_SOURCE' => 3,
        'HAVE_NOTHING' => 0, 'HAVE_METADATA' => 1, 'HAVE_CURRENT_DATA' => 2, 'HAVE_FUTURE_DATA' => 3, 'HAVE_ENOUGH_DATA' => 4,
    ];

    public function install(JsObject $global): void
    {
        $prototype = $this->prototype('HTMLMediaElement');
        $this->constants($prototype, self::STATES);
        $this->constants($this->host->interfaces->constructor('HTMLMediaElement'), self::STATES);
        foreach (self::READ_ONLY as $name => $value) {
            $this->getter($prototype, $name, static fn() => $value);
        }
        foreach (self::WRITABLE as $name => $default) {
            $this->getter($prototype, $name, static fn(JsNode $self) => $self->mediaState[$name] ?? $default, static function (JsNode $self, mixed $value) use ($name): void {
                $self->mediaState[$name] = $value;
            });
        }
        $this->getter($prototype, 'muted', static fn(JsNode $self) => $self->mediaState['muted'] ?? $self->node->attribute('muted') !== null, static function (JsNode $self, mixed $value): void {
            $self->mediaState['muted'] = $value === true;
        });
        foreach (['buffered', 'played', 'seekable'] as $name) {
            $this->getter($prototype, $name, $this->emptyRanges(...));
        }
        $this->method($prototype, 'canPlayType', 1, static fn() => '');
        $this->method($prototype, 'load', 0, static fn() => null);
        $this->method($prototype, 'pause', 0, static fn() => null);
        $this->method($prototype, 'play', 0, function (): JsPromise {
            $promise = new JsPromise($this->engine);
            $promise->reject($this->host->exceptions->create('NotSupportedError', 'The element has no supported sources.'));
            return $promise;
        });
        foreach (['videoWidth', 'videoHeight'] as $name) {
            $this->getter($this->prototype('HTMLVideoElement'), $name, static fn() => 0);
        }
    }

    private function emptyRanges(): JsObject
    {
        $ranges = $this->engine->newObject(['length' => 0]);
        foreach (['start', 'end'] as $name) {
            $this->method($ranges, $name, 1, fn() => $this->host->exceptions->throw('IndexSizeError', 'The index is outside the range.'));
        }

        return $ranges;
    }
}
