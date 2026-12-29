<?php

declare(strict_types=1);

namespace Phpromium\Web\Elements;

final class ReflectedAttributes
{
    public const STRING = 'string';
    public const BOOLEAN = 'boolean';
    public const INTEGER = 'integer';
    public const URL = 'url';

    private const MEDIA = [
        'src' => self::URL, 'preload' => self::STRING, 'crossOrigin' => ['crossorigin', self::STRING], 'autoplay' => self::BOOLEAN, 'loop' => self::BOOLEAN,
        'controls' => self::BOOLEAN, 'defaultMuted' => ['muted', self::BOOLEAN],
    ];

    /** @var array<string,array<string,string|array{string,string,2?:int}>> */
    public const BY_INTERFACE = [
        'HTMLElement' => [
            'title' => self::STRING, 'lang' => self::STRING, 'dir' => self::STRING, 'accessKey' => ['accesskey', self::STRING], 'hidden' => self::BOOLEAN,
            'inert' => self::BOOLEAN, 'autofocus' => self::BOOLEAN, 'nonce' => self::STRING, 'enterKeyHint' => ['enterkeyhint', self::STRING],
            'inputMode' => ['inputmode', self::STRING], 'popover' => self::STRING,
        ],
        'HTMLAnchorElement' => [
            'target' => self::STRING, 'download' => self::STRING, 'rel' => self::STRING, 'hreflang' => self::STRING, 'type' => self::STRING,
            'name' => self::STRING, 'referrerPolicy' => ['referrerpolicy', self::STRING],
        ],
        'HTMLAreaElement' => ['alt' => self::STRING, 'coords' => self::STRING, 'shape' => self::STRING, 'target' => self::STRING],
        'HTMLBaseElement' => ['href' => self::URL, 'target' => self::STRING],
        'HTMLButtonElement' => ['name' => self::STRING, 'disabled' => self::BOOLEAN, 'formAction' => ['formaction', self::URL]],
        'HTMLCanvasElement' => ['width' => ['width', self::INTEGER, 300], 'height' => ['height', self::INTEGER, 150]],
        'HTMLDetailsElement' => ['open' => self::BOOLEAN, 'name' => self::STRING],
        'HTMLDialogElement' => ['open' => self::BOOLEAN],
        'HTMLEmbedElement' => ['src' => self::URL, 'type' => self::STRING, 'width' => self::STRING, 'height' => self::STRING],
        'HTMLFieldSetElement' => ['name' => self::STRING, 'disabled' => self::BOOLEAN],
        'HTMLFormElement' => [
            'name' => self::STRING, 'method' => self::STRING, 'target' => self::STRING, 'enctype' => self::STRING, 'encoding' => ['enctype', self::STRING],
            'acceptCharset' => ['accept-charset', self::STRING], 'autocomplete' => self::STRING, 'noValidate' => ['novalidate', self::BOOLEAN], 'action' => self::URL,
        ],
        'HTMLIFrameElement' => [
            'src' => self::URL, 'srcdoc' => self::STRING, 'name' => self::STRING, 'width' => self::STRING, 'height' => self::STRING,
            'allow' => self::STRING, 'loading' => self::STRING, 'referrerPolicy' => ['referrerpolicy', self::STRING], 'allowFullscreen' => ['allowfullscreen', self::BOOLEAN],
        ],
        'HTMLImageElement' => [
            'src' => self::URL, 'alt' => self::STRING, 'srcset' => self::STRING, 'sizes' => self::STRING, 'crossOrigin' => ['crossorigin', self::STRING],
            'useMap' => ['usemap', self::STRING], 'isMap' => ['ismap', self::BOOLEAN], 'loading' => self::STRING, 'decoding' => self::STRING,
            'fetchPriority' => ['fetchpriority', self::STRING], 'referrerPolicy' => ['referrerpolicy', self::STRING], 'name' => self::STRING,
        ],
        'HTMLInputElement' => [
            'name' => self::STRING, 'placeholder' => self::STRING, 'pattern' => self::STRING, 'accept' => self::STRING, 'alt' => self::STRING,
            'autocomplete' => self::STRING, 'min' => self::STRING, 'max' => self::STRING, 'step' => self::STRING, 'src' => self::URL,
            'disabled' => self::BOOLEAN, 'readOnly' => ['readonly', self::BOOLEAN], 'required' => self::BOOLEAN, 'multiple' => self::BOOLEAN,
            'maxLength' => ['maxlength', self::INTEGER, -1], 'minLength' => ['minlength', self::INTEGER, -1], 'size' => ['size', self::INTEGER, 20],
            'defaultValue' => ['value', self::STRING], 'defaultChecked' => ['checked', self::BOOLEAN],
        ],
        'HTMLLabelElement' => ['htmlFor' => ['for', self::STRING]],
        'HTMLLIElement' => ['value' => ['value', self::INTEGER, 0]],
        'HTMLLinkElement' => [
            'href' => self::URL, 'rel' => self::STRING, 'as' => self::STRING, 'media' => self::STRING, 'type' => self::STRING, 'hreflang' => self::STRING,
            'integrity' => self::STRING, 'crossOrigin' => ['crossorigin', self::STRING], 'disabled' => self::BOOLEAN, 'referrerPolicy' => ['referrerpolicy', self::STRING],
        ],
        'HTMLMetaElement' => ['name' => self::STRING, 'content' => self::STRING, 'httpEquiv' => ['http-equiv', self::STRING], 'media' => self::STRING],
        'HTMLMediaElement' => self::MEDIA,
        'HTMLObjectElement' => ['data' => self::URL, 'type' => self::STRING, 'name' => self::STRING, 'width' => self::STRING, 'height' => self::STRING],
        'HTMLOListElement' => ['start' => ['start', self::INTEGER, 1], 'reversed' => self::BOOLEAN, 'type' => self::STRING],
        'HTMLOptGroupElement' => ['label' => self::STRING, 'disabled' => self::BOOLEAN],
        'HTMLOptionElement' => ['disabled' => self::BOOLEAN, 'defaultSelected' => ['selected', self::BOOLEAN]],
        'HTMLParamElement' => ['name' => self::STRING, 'value' => self::STRING],
        'HTMLQuoteElement' => ['cite' => self::URL],
        'HTMLScriptElement' => [
            'src' => self::URL, 'type' => self::STRING, 'charset' => self::STRING, 'defer' => self::BOOLEAN, 'noModule' => ['nomodule', self::BOOLEAN],
            'crossOrigin' => ['crossorigin', self::STRING], 'integrity' => self::STRING, 'referrerPolicy' => ['referrerpolicy', self::STRING],
            'fetchPriority' => ['fetchpriority', self::STRING],
        ],
        'HTMLSelectElement' => ['name' => self::STRING, 'disabled' => self::BOOLEAN, 'multiple' => self::BOOLEAN, 'required' => self::BOOLEAN, 'size' => ['size', self::INTEGER, 0]],
        'HTMLSlotElement' => ['name' => self::STRING],
        'HTMLSourceElement' => ['src' => self::URL, 'type' => self::STRING, 'srcset' => self::STRING, 'sizes' => self::STRING, 'media' => self::STRING],
        'HTMLStyleElement' => ['media' => self::STRING, 'type' => self::STRING],
        'HTMLTableCellElement' => ['colSpan' => ['colspan', self::INTEGER, 1], 'rowSpan' => ['rowspan', self::INTEGER, 1], 'headers' => self::STRING, 'scope' => self::STRING],
        'HTMLTableColElement' => ['span' => ['span', self::INTEGER, 1]],
        'HTMLTextAreaElement' => [
            'name' => self::STRING, 'placeholder' => self::STRING, 'disabled' => self::BOOLEAN, 'readOnly' => ['readonly', self::BOOLEAN],
            'required' => self::BOOLEAN, 'maxLength' => ['maxlength', self::INTEGER, -1], 'rows' => ['rows', self::INTEGER, 2], 'cols' => ['cols', self::INTEGER, 20],
            'autocomplete' => self::STRING, 'wrap' => self::STRING,
        ],
        'HTMLTimeElement' => ['dateTime' => ['datetime', self::STRING]],
        'HTMLTrackElement' => ['src' => self::URL, 'kind' => self::STRING, 'srclang' => self::STRING, 'label' => self::STRING, 'default' => self::BOOLEAN],
        'HTMLVideoElement' => ['poster' => self::URL, 'width' => ['width', self::INTEGER, 0], 'height' => ['height', self::INTEGER, 0], 'playsInline' => ['playsinline', self::BOOLEAN]],
    ];

    public const ARIA = [
        'Atomic', 'AutoComplete', 'Busy', 'Checked', 'ColCount', 'ColIndex', 'ColSpan', 'Current', 'Description', 'Disabled', 'Expanded', 'HasPopup',
        'Hidden', 'KeyShortcuts', 'Label', 'Level', 'Live', 'Modal', 'MultiLine', 'MultiSelectable', 'Orientation', 'Placeholder', 'PosInSet',
        'Pressed', 'ReadOnly', 'Required', 'RoleDescription', 'RowCount', 'RowIndex', 'RowSpan', 'Selected', 'SetSize', 'Sort', 'ValueMax',
        'ValueMin', 'ValueNow', 'ValueText',
    ];
}
