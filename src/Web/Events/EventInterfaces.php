<?php

declare(strict_types=1);

namespace Phpromium\Web\Events;

use Phpromium\Js\Runtime\JsNull;

final class EventInterfaces
{
    private const MODIFIERS = ['ctrlKey' => false, 'shiftKey' => false, 'altKey' => false, 'metaKey' => false];

    /** @var array<string,array{?string,array<string,mixed>}> */
    public const ATTRIBUTES = [
        'Event' => [null, ['bubbles' => false, 'cancelable' => false, 'composed' => false]],
        'CustomEvent' => ['Event', ['detail' => JsNull::Null]],
        'UIEvent' => ['Event', ['view' => JsNull::Null, 'detail' => 0, 'which' => 0]],
        'MouseEvent' => ['UIEvent', self::MODIFIERS + [
            'screenX' => 0, 'screenY' => 0, 'clientX' => 0, 'clientY' => 0, 'pageX' => 0, 'pageY' => 0, 'offsetX' => 0, 'offsetY' => 0,
            'movementX' => 0, 'movementY' => 0, 'button' => 0, 'buttons' => 0, 'relatedTarget' => JsNull::Null,
        ]],
        'PointerEvent' => ['MouseEvent', [
            'pointerId' => 0, 'width' => 1, 'height' => 1, 'pressure' => 0, 'tangentialPressure' => 0, 'tiltX' => 0, 'tiltY' => 0, 'twist' => 0,
            'pointerType' => '', 'isPrimary' => false,
        ]],
        'WheelEvent' => ['MouseEvent', ['deltaX' => 0, 'deltaY' => 0, 'deltaZ' => 0, 'deltaMode' => 0]],
        'DragEvent' => ['MouseEvent', ['dataTransfer' => JsNull::Null]],
        'KeyboardEvent' => ['UIEvent', self::MODIFIERS + [
            'key' => '', 'code' => '', 'location' => 0, 'repeat' => false, 'isComposing' => false, 'charCode' => 0, 'keyCode' => 0,
        ]],
        'InputEvent' => ['UIEvent', ['data' => JsNull::Null, 'inputType' => '', 'isComposing' => false, 'dataTransfer' => JsNull::Null]],
        'FocusEvent' => ['UIEvent', ['relatedTarget' => JsNull::Null]],
        'CompositionEvent' => ['UIEvent', ['data' => '']],
        'TouchEvent' => ['UIEvent', self::MODIFIERS + ['touches' => null, 'targetTouches' => null, 'changedTouches' => null]],
        'ClipboardEvent' => ['Event', ['clipboardData' => JsNull::Null]],
        'MessageEvent' => ['Event', ['data' => JsNull::Null, 'origin' => '', 'lastEventId' => '', 'source' => JsNull::Null, 'ports' => null]],
        'ErrorEvent' => ['Event', ['message' => '', 'filename' => '', 'lineno' => 0, 'colno' => 0, 'error' => null]],
        'PromiseRejectionEvent' => ['Event', ['promise' => null, 'reason' => null]],
        'ProgressEvent' => ['Event', ['lengthComputable' => false, 'loaded' => 0, 'total' => 0]],
        'PopStateEvent' => ['Event', ['state' => JsNull::Null, 'hasUAVisualTransition' => false]],
        'HashChangeEvent' => ['Event', ['oldURL' => '', 'newURL' => '']],
        'PageTransitionEvent' => ['Event', ['persisted' => false]],
        'StorageEvent' => ['Event', ['key' => JsNull::Null, 'oldValue' => JsNull::Null, 'newValue' => JsNull::Null, 'url' => '', 'storageArea' => JsNull::Null]],
        'TransitionEvent' => ['Event', ['propertyName' => '', 'elapsedTime' => 0, 'pseudoElement' => '']],
        'AnimationEvent' => ['Event', ['animationName' => '', 'elapsedTime' => 0, 'pseudoElement' => '']],
        'SubmitEvent' => ['Event', ['submitter' => JsNull::Null]],
        'ToggleEvent' => ['Event', ['oldState' => '', 'newState' => '']],
        'MediaQueryListEvent' => ['Event', ['media' => '', 'matches' => false]],
        'CloseEvent' => ['Event', ['wasClean' => false, 'code' => 0, 'reason' => '']],
        'BeforeUnloadEvent' => ['Event', []],
    ];

    /** @var array<string,array{string,list<string>}> */
    public const INITIALIZERS = [
        'initEvent' => ['Event', ['bubbles', 'cancelable']],
        'initCustomEvent' => ['CustomEvent', ['bubbles', 'cancelable', 'detail']],
        'initUIEvent' => ['UIEvent', ['bubbles', 'cancelable', 'view', 'detail']],
        'initMouseEvent' => ['MouseEvent', [
            'bubbles', 'cancelable', 'view', 'detail', 'screenX', 'screenY', 'clientX', 'clientY', 'ctrlKey', 'altKey', 'shiftKey', 'metaKey',
            'button', 'relatedTarget',
        ]],
        'initKeyboardEvent' => ['KeyboardEvent', ['bubbles', 'cancelable', 'view', 'key', 'location', 'ctrlKey', 'altKey', 'shiftKey', 'metaKey']],
        'initCompositionEvent' => ['CompositionEvent', ['bubbles', 'cancelable', 'view', 'data']],
        'initMessageEvent' => ['MessageEvent', ['bubbles', 'cancelable', 'data', 'origin', 'lastEventId', 'source', 'ports']],
        'initStorageEvent' => ['StorageEvent', ['bubbles', 'cancelable', 'key', 'oldValue', 'newValue', 'url', 'storageArea']],
    ];

    public const LEGACY_NAMES = [
        'event' => 'Event', 'events' => 'Event', 'htmlevents' => 'Event', 'svgevents' => 'Event', 'mouseevents' => 'MouseEvent', 'uievents' => 'UIEvent',
    ];

    public const TRUSTED_TYPES = [
        'click' => 'PointerEvent', 'auxclick' => 'PointerEvent', 'contextmenu' => 'PointerEvent', 'pointerdown' => 'PointerEvent', 'pointerup' => 'PointerEvent',
        'pointermove' => 'PointerEvent', 'pointerover' => 'PointerEvent', 'pointerout' => 'PointerEvent', 'pointerenter' => 'PointerEvent',
        'pointerleave' => 'PointerEvent', 'mousedown' => 'MouseEvent', 'mouseup' => 'MouseEvent', 'mousemove' => 'MouseEvent', 'mouseover' => 'MouseEvent',
        'mouseout' => 'MouseEvent', 'mouseenter' => 'MouseEvent', 'mouseleave' => 'MouseEvent', 'dblclick' => 'MouseEvent', 'wheel' => 'WheelEvent',
        'keydown' => 'KeyboardEvent', 'keyup' => 'KeyboardEvent', 'keypress' => 'KeyboardEvent', 'input' => 'InputEvent', 'beforeinput' => 'InputEvent',
        'copy' => 'ClipboardEvent', 'cut' => 'ClipboardEvent', 'paste' => 'ClipboardEvent',
        'focus' => 'FocusEvent', 'blur' => 'FocusEvent', 'focusin' => 'FocusEvent', 'focusout' => 'FocusEvent', 'submit' => 'SubmitEvent',
        'popstate' => 'PopStateEvent', 'hashchange' => 'HashChangeEvent', 'pageshow' => 'PageTransitionEvent', 'pagehide' => 'PageTransitionEvent',
        'error' => 'ErrorEvent', 'unhandledrejection' => 'PromiseRejectionEvent',
    ];

    public const HANDLERS = [
        'abort', 'animationcancel', 'animationend', 'animationiteration', 'animationstart', 'auxclick', 'beforeinput', 'blur', 'cancel', 'canplay',
        'canplaythrough', 'change', 'click', 'close', 'contextmenu', 'copy', 'cuechange', 'cut', 'dblclick', 'drag', 'dragend', 'dragenter', 'dragleave',
        'dragover', 'dragstart', 'drop', 'durationchange', 'emptied', 'ended', 'error', 'focus', 'formdata', 'gotpointercapture', 'input', 'invalid',
        'keydown', 'keypress', 'keyup', 'load', 'loadeddata', 'loadedmetadata', 'loadstart', 'lostpointercapture', 'mousedown', 'mouseenter',
        'mouseleave', 'mousemove', 'mouseout', 'mouseover', 'mouseup', 'mousewheel', 'paste', 'pause', 'play', 'playing', 'pointercancel', 'pointerdown',
        'pointerenter', 'pointerleave', 'pointermove', 'pointerout', 'pointerover', 'pointerup', 'progress', 'ratechange', 'reset', 'resize', 'scroll',
        'scrollend', 'securitypolicyviolation', 'seeked', 'seeking', 'select', 'selectionchange', 'selectstart', 'slotchange', 'stalled', 'submit',
        'suspend', 'timeupdate', 'toggle', 'touchcancel', 'touchend', 'touchmove', 'touchstart', 'transitioncancel', 'transitionend', 'transitionrun',
        'transitionstart', 'volumechange', 'waiting', 'webkitanimationend', 'webkittransitionend', 'wheel',
    ];

    public const WINDOW_HANDLERS = [
        'afterprint', 'beforeprint', 'beforeunload', 'hashchange', 'languagechange', 'message', 'messageerror', 'offline', 'online', 'pagehide',
        'pageshow', 'popstate', 'rejectionhandled', 'storage', 'unhandledrejection', 'unload',
    ];

    public const DOCUMENT_HANDLERS = ['readystatechange', 'visibilitychange', 'fullscreenchange', 'fullscreenerror', 'pointerlockchange'];

    /** @return array<string,mixed> */
    public static function defaults(string $interface): array
    {
        [$parent, $attributes] = self::ATTRIBUTES[$interface];

        return $parent === null ? $attributes : $attributes + self::defaults($parent);
    }
}
