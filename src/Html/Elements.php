<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class Elements
{
    public const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    public const RAW = ['script', 'style', 'textarea', 'title', 'iframe', 'template'];
    public const HEAD = ['head', 'title', 'meta', 'link', 'style', 'script', 'base', 'noscript', 'template'];
    public const DECODED_RAW = ['textarea', 'title'];
    public const CLOSES_PARAGRAPH = [
        'address', 'article', 'aside', 'blockquote', 'center', 'details', 'div', 'dl', 'fieldset', 'figure', 'footer', 'form', 'h1', 'h2', 'h3',
        'h4', 'h5', 'h6', 'header', 'hr', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul',
    ];
    public const PARAGRAPH_BARRIERS = ['table', 'td', 'th', 'button', 'li', 'div'];
    public const TABLE_PARTS = ['tr', 'table', 'tbody', 'thead', 'tfoot'];

    /** @var array<string,array{list<string>,list<string>}> */
    public const IMPLIED_END = [
        'li' => [['li'], ['ul', 'ol']],
        'dt' => [['dt', 'dd'], ['dl']],
        'dd' => [['dt', 'dd'], ['dl']],
        'option' => [['option'], ['select']],
        'tr' => [['tr'], ['table']],
        'td' => [['td', 'th'], ['tr', 'table']],
        'th' => [['td', 'th'], ['tr', 'table']],
        'tbody' => [['thead', 'tbody', 'tfoot'], ['table']],
        'thead' => [['thead', 'tbody'], ['table']],
        'tfoot' => [['thead', 'tbody'], ['table']],
    ];
}
