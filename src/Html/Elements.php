<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class Elements
{
    public const VOID = ['area', 'base', 'basefont', 'bgsound', 'br', 'col', 'embed', 'frame', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
    public const RAW = ['script', 'style', 'textarea', 'title', 'iframe', 'noembed', 'noframes', 'xmp'];
    public const HEAD = ['base', 'basefont', 'bgsound', 'link', 'meta', 'title', 'noscript', 'noframes', 'style', 'script', 'template'];
    public const DECODED_RAW = ['textarea', 'title'];
    public const HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
    public const CLOSES_PARAGRAPH = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'dialog', 'dir', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer',
        'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'hr', 'listing', 'main', 'menu', 'nav', 'ol', 'p', 'plaintext', 'pre',
        'search', 'section', 'summary', 'table', 'ul', 'xmp', 'li', 'dd', 'dt',
    ];
    public const FORMATTING = ['a', 'b', 'big', 'code', 'em', 'font', 'i', 'nobr', 's', 'small', 'strike', 'strong', 'tt', 'u'];
    public const FORMATTING_MARKERS = ['applet', 'marquee', 'object'];
    public const TABLE_CONTEXT = ['table', 'tbody', 'thead', 'tfoot', 'tr', 'colgroup'];
    public const TABLE_SECTIONS = ['tbody', 'thead', 'tfoot'];
    public const TABLE_STRUCTURE = ['caption', 'colgroup', 'col', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th'];
    public const DEFAULT_SCOPE = ['applet', 'caption', 'html', 'table', 'td', 'th', 'marquee', 'object', 'template', 'foreignObject', 'desc'];
    public const LIST_SCOPE = [...self::DEFAULT_SCOPE, 'ol', 'ul'];
    public const BUTTON_SCOPE = [...self::DEFAULT_SCOPE, 'button'];
    public const TABLE_SCOPE = ['html', 'table', 'template'];
    public const IMPLIED_END = ['dd', 'dt', 'li', 'optgroup', 'option', 'p', 'rb', 'rp', 'rt', 'rtc'];
    public const SPECIAL = [
        'address', 'applet', 'area', 'article', 'aside', 'base', 'basefont', 'bgsound', 'blockquote', 'body', 'br', 'button', 'caption', 'center',
        'col', 'colgroup', 'dd', 'details', 'dir', 'div', 'dl', 'dt', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'frame',
        'frameset', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hgroup', 'hr', 'html', 'iframe', 'img', 'input', 'keygen', 'li', 'link',
        'listing', 'main', 'marquee', 'menu', 'meta', 'nav', 'noembed', 'noframes', 'noscript', 'object', 'ol', 'p', 'param', 'plaintext', 'pre',
        'script', 'search', 'section', 'select', 'source', 'style', 'summary', 'table', 'tbody', 'td', 'template', 'textarea', 'tfoot', 'th',
        'thead', 'title', 'tr', 'track', 'ul', 'wbr', 'xmp', 'foreignObject', 'desc',
    ];
}
