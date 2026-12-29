<?php

declare(strict_types=1);

namespace Phpromium\Web\Nodes;

final class HtmlInterfaces
{
    public const TAGS = [
        'a' => 'HTMLAnchorElement', 'area' => 'HTMLAreaElement', 'audio' => 'HTMLAudioElement', 'base' => 'HTMLBaseElement',
        'blockquote' => 'HTMLQuoteElement', 'body' => 'HTMLBodyElement', 'br' => 'HTMLBRElement', 'button' => 'HTMLButtonElement',
        'canvas' => 'HTMLCanvasElement', 'caption' => 'HTMLTableCaptionElement', 'col' => 'HTMLTableColElement', 'colgroup' => 'HTMLTableColElement',
        'data' => 'HTMLDataElement', 'datalist' => 'HTMLDataListElement', 'del' => 'HTMLModElement', 'details' => 'HTMLDetailsElement',
        'dialog' => 'HTMLDialogElement', 'div' => 'HTMLDivElement', 'dl' => 'HTMLDListElement', 'embed' => 'HTMLEmbedElement',
        'fieldset' => 'HTMLFieldSetElement', 'form' => 'HTMLFormElement', 'h1' => 'HTMLHeadingElement', 'h2' => 'HTMLHeadingElement',
        'h3' => 'HTMLHeadingElement', 'h4' => 'HTMLHeadingElement', 'h5' => 'HTMLHeadingElement', 'h6' => 'HTMLHeadingElement',
        'head' => 'HTMLHeadElement', 'hr' => 'HTMLHRElement', 'html' => 'HTMLHtmlElement', 'iframe' => 'HTMLIFrameElement', 'img' => 'HTMLImageElement',
        'input' => 'HTMLInputElement', 'ins' => 'HTMLModElement', 'label' => 'HTMLLabelElement', 'legend' => 'HTMLLegendElement', 'li' => 'HTMLLIElement',
        'link' => 'HTMLLinkElement', 'map' => 'HTMLMapElement', 'menu' => 'HTMLMenuElement', 'meta' => 'HTMLMetaElement', 'meter' => 'HTMLMeterElement',
        'object' => 'HTMLObjectElement', 'ol' => 'HTMLOListElement', 'optgroup' => 'HTMLOptGroupElement', 'option' => 'HTMLOptionElement',
        'output' => 'HTMLOutputElement', 'p' => 'HTMLParagraphElement', 'param' => 'HTMLParamElement', 'picture' => 'HTMLPictureElement',
        'pre' => 'HTMLPreElement', 'progress' => 'HTMLProgressElement', 'q' => 'HTMLQuoteElement', 'script' => 'HTMLScriptElement',
        'select' => 'HTMLSelectElement', 'slot' => 'HTMLSlotElement', 'source' => 'HTMLSourceElement', 'span' => 'HTMLSpanElement',
        'style' => 'HTMLStyleElement', 'table' => 'HTMLTableElement', 'tbody' => 'HTMLTableSectionElement', 'td' => 'HTMLTableCellElement',
        'template' => 'HTMLTemplateElement', 'textarea' => 'HTMLTextAreaElement', 'tfoot' => 'HTMLTableSectionElement', 'th' => 'HTMLTableCellElement',
        'thead' => 'HTMLTableSectionElement', 'time' => 'HTMLTimeElement', 'title' => 'HTMLTitleElement', 'tr' => 'HTMLTableRowElement',
        'track' => 'HTMLTrackElement', 'ul' => 'HTMLUListElement', 'video' => 'HTMLVideoElement',
    ];

    public const PLAIN_TAGS = [
        'abbr', 'acronym', 'address', 'article', 'aside', 'b', 'basefont', 'bdi', 'bdo', 'big', 'center', 'cite', 'code', 'dd', 'dfn', 'dt', 'em',
        'figcaption', 'figure', 'footer', 'header', 'hgroup', 'i', 'kbd', 'main', 'mark', 'nav', 'nobr', 'noembed', 'noframes', 'noscript',
        'plaintext', 'rb', 'rp', 'rt', 'rtc', 'ruby', 's', 'samp', 'search', 'section', 'small', 'strike', 'strong', 'sub', 'summary', 'sup', 'tt',
        'u', 'var', 'wbr',
    ];

    public const SVG_TAGS = [
        'svg' => 'SVGSVGElement', 'g' => 'SVGGElement', 'path' => 'SVGPathElement', 'circle' => 'SVGCircleElement', 'rect' => 'SVGRectElement',
        'line' => 'SVGLineElement', 'polygon' => 'SVGPolygonElement', 'polyline' => 'SVGPolylineElement', 'ellipse' => 'SVGEllipseElement',
        'text' => 'SVGTextElement', 'use' => 'SVGUseElement', 'image' => 'SVGImageElement', 'defs' => 'SVGDefsElement', 'symbol' => 'SVGSymbolElement',
        'linearGradient' => 'SVGLinearGradientElement', 'radialGradient' => 'SVGRadialGradientElement', 'stop' => 'SVGStopElement',
        'mask' => 'SVGMaskElement', 'clipPath' => 'SVGClipPathElement', 'foreignObject' => 'SVGForeignObjectElement', 'title' => 'SVGTitleElement',
    ];

    public const SVG_GRAPHICS = ['svg', 'g', 'path', 'circle', 'rect', 'line', 'polygon', 'polyline', 'ellipse', 'text', 'use', 'image', 'defs', 'foreignObject'];
}
