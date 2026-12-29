<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ValueGrammar
{
    private const NUMBER = '[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?';
    private const LENGTH = '/^(?:[+-]?0+(?:\.0*)?|' . self::NUMBER . '(?:px|em|__qem|rem|%|[sld]?v(?:w|h|i|b|min|max)|cq(?:w|h|i|b|min|max)|pt|pc|cm|mm|q|in|ch|ex|cap|ic|lh|rlh)|(?:calc|min|max|clamp|round|mod|rem|abs|sign|hypot|sqrt|pow|fit-content)\((?!.*\banchor(?:-size)?\().*\)|auto|normal|none|content|min-content|max-content|fit-content|stretch|thin|medium|thick)$/is';
    private const NUMERIC = '/^(?:' . self::NUMBER . '%?|(?:calc|min|max|clamp|round|mod|rem|abs|sign|pow|sqrt)\(.*\)|auto)$/is';
    private const VENDOR = '/^-(?:webkit|moz|ms|o)-/i';
    private const VENDOR_GRADIENT = '/-(?:webkit|moz|ms|o)-[\w-]*gradient\(|-webkit-image-set\(/i';
    private const LINE_STYLES = 'none|hidden|solid|dashed|dotted|double|groove|ridge|inset|outset|auto';
    private const ALIGNMENTS = 'normal|stretch|auto|(?:(?:first|last|safe|unsafe|legacy)\s+)?(?:baseline|center|start|end|flex-start|flex-end|self-start|self-end|left|right)|space-between|space-around|space-evenly|legacy';

    private const KEYWORDS = [
        'display' => 'none|contents|block|inline|inline-block|flex|inline-flex|grid|inline-grid|flow-root|list-item|table|inline-table|table-(?:row|cell|column|caption|row-group|header-group|footer-group|column-group)|(?:block|inline) (?:flow|flow-root|flex|grid|table)|-webkit-box|-webkit-inline-box|-webkit-flex|-webkit-inline-flex|ruby|math',
        'position' => 'static|relative|absolute|fixed|sticky|-webkit-sticky',
        'float' => 'none|left|right|inline-start|inline-end',
        'clear' => 'none|left|right|both|inline-start|inline-end',
        'visibility' => 'visible|hidden|collapse',
        'box-sizing' => 'content-box|border-box',
        'flex-direction' => 'row|row-reverse|column|column-reverse',
        'flex-wrap' => 'nowrap|wrap|wrap-reverse',
        'align-items' => self::ALIGNMENTS,
        'align-self' => self::ALIGNMENTS,
        'align-content' => self::ALIGNMENTS,
        'justify-items' => self::ALIGNMENTS,
        'justify-self' => self::ALIGNMENTS,
        'justify-content' => self::ALIGNMENTS,
        'text-align' => 'left|right|center|justify|start|end|match-parent|-webkit-center|-webkit-left|-webkit-right|-webkit-match-parent',
        'text-transform' => 'none|capitalize|uppercase|lowercase|full-width',
        'white-space' => 'normal|wrap|nowrap|pre|pre-wrap|pre-line|break-spaces|collapse|preserve|preserve nowrap',
        'word-break' => 'normal|break-all|keep-all|break-word|auto-phrase',
        'overflow-wrap' => 'normal|break-word|anywhere',
        'overflow-x' => 'visible|hidden|clip|scroll|auto|overlay',
        'overflow-y' => 'visible|hidden|clip|scroll|auto|overlay',
        'object-fit' => 'fill|contain|cover|none|scale-down',
        'border-collapse' => 'collapse|separate',
        'table-layout' => 'auto|fixed',
        'column-count' => 'auto|0*[1-9]\d*',
        'column-fill' => 'auto|balance|balance-all',
        'column-span' => 'none|all',
        'column-rule-style' => self::LINE_STYLES,
        'isolation' => 'auto|isolate',
        'border-top-style' => self::LINE_STYLES,
        'border-right-style' => self::LINE_STYLES,
        'border-bottom-style' => self::LINE_STYLES,
        'border-left-style' => self::LINE_STYLES,
        'outline-style' => self::LINE_STYLES,
        'font-style' => 'normal|italic|oblique(?:\s.*)?',
        '-webkit-box-orient' => 'horizontal|vertical|inline-axis|block-axis',
    ];
    private const KEYWORD_ALIASES = [
        'display' => [
            '-webkit-flex' => 'flex', '-webkit-inline-flex' => 'inline-flex', 'block flow' => 'block', 'block flow-root' => 'flow-root',
            'inline flow' => 'inline', 'inline flow-root' => 'inline-block', 'block flex' => 'flex', 'inline flex' => 'inline-flex',
            'block grid' => 'grid', 'inline grid' => 'inline-grid', 'block table' => 'table', 'inline table' => 'inline-table',
        ],
        'position' => ['-webkit-sticky' => 'sticky'],
        'float' => ['inline-start' => 'left', 'inline-end' => 'right'],
        'clear' => ['inline-start' => 'left', 'inline-end' => 'right'],
        'text-align' => ['start' => 'left', 'end' => 'right'],
        'white-space' => ['wrap' => 'normal', 'collapse' => 'normal', 'preserve' => 'pre-wrap', 'preserve nowrap' => 'pre'],
        'overflow-x' => ['overlay' => 'auto'],
        'overflow-y' => ['overlay' => 'auto'],
    ];
    private const LINE_WIDTHS = ['thin' => '1px', 'medium' => '3px', 'thick' => '5px'];
    private const LENGTHS = [
        'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height', 'top', 'right', 'bottom', 'left', 'margin-top',
        'margin-right', 'margin-bottom', 'margin-left', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'row-gap',
        'column-gap', 'column-width', 'column-rule-width', 'flex-basis', 'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
        'outline-width', 'outline-offset', 'letter-spacing', 'word-spacing', 'text-indent',
    ];
    private const NUMBERS = ['opacity', 'order', 'z-index', 'flex-grow', 'flex-shrink'];

    public static function isNumeric(string $property): bool
    {
        return in_array($property, self::NUMBERS, true);
    }

    public static function isColor(string $property): bool
    {
        return $property === 'color' || str_ends_with($property, '-color');
    }

    public static function isLength(string $value): bool
    {
        return preg_match(self::LENGTH, $value) === 1;
    }

    public static function accepts(string $property, string $value): bool
    {
        if ($value === '') {
            return false;
        }
        if (isset(self::KEYWORDS[$property])) {
            return preg_match('/^(?:' . self::KEYWORDS[$property] . ')$/i', $value) === 1;
        }
        if (in_array($property, self::LENGTHS, true)) {
            return self::isLength($value);
        }
        if (self::isNumeric($property)) {
            return preg_match(self::NUMERIC, $value) === 1;
        }
        if (self::isColor($property) && $property !== 'scrollbar-color') {
            return Color::isValid($value) || $value === 'auto';
        }

        return !preg_match(self::VENDOR, $value) && !(str_contains($property, 'image') && preg_match(self::VENDOR_GRADIENT, $value));
    }

    public static function normalize(string $property, string $value): string
    {
        if (isset(self::KEYWORDS[$property])) {
            return self::KEYWORD_ALIASES[$property][strtolower($value)] ?? strtolower($value);
        }

        if ($property === 'opacity' && is_numeric(rtrim($value, '%')) && str_ends_with($value, '%')) {
            return (string) ((float) $value / 100);
        }

        return str_ends_with($property, '-width') ? self::LINE_WIDTHS[strtolower($value)] ?? $value : $value;
    }
}
