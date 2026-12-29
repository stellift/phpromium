<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Phpromium\Dom\Node;

final class ForeignContent
{
    public const HTML_INTEGRATION_POINTS = ['foreignObject', 'desc', 'title', 'annotation-xml', 'mi', 'mo', 'mn', 'ms', 'mtext'];
    public const BREAKOUT = [
        'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby', 's', 'small', 'span', 'strong', 'strike',
        'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var',
    ];
    private const SVG_TAGS = [
        'altGlyph', 'altGlyphDef', 'altGlyphItem', 'animateColor', 'animateMotion', 'animateTransform', 'clipPath', 'feBlend', 'feColorMatrix',
        'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting', 'feDisplacementMap', 'feDistantLight', 'feDropShadow',
        'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feImage', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset',
        'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence', 'foreignObject', 'glyphRef', 'linearGradient',
        'radialGradient', 'textPath',
    ];
    private const SVG_ATTRIBUTES = [
        'attributeName', 'attributeType', 'baseFrequency', 'baseProfile', 'calcMode', 'clipPathUnits', 'diffuseConstant', 'edgeMode', 'filterUnits',
        'glyphRef', 'gradientTransform', 'gradientUnits', 'kernelMatrix', 'kernelUnitLength', 'keyPoints', 'keySplines', 'keyTimes', 'lengthAdjust',
        'limitingConeAngle', 'markerHeight', 'markerUnits', 'markerWidth', 'maskContentUnits', 'maskUnits', 'numOctaves', 'pathLength',
        'patternContentUnits', 'patternTransform', 'patternUnits', 'pointsAtX', 'pointsAtY', 'pointsAtZ', 'preserveAlpha', 'preserveAspectRatio',
        'primitiveUnits', 'refX', 'refY', 'repeatCount', 'repeatDur', 'requiredExtensions', 'requiredFeatures', 'specularConstant',
        'specularExponent', 'spreadMethod', 'startOffset', 'stdDeviation', 'stitchTiles', 'surfaceScale', 'systemLanguage', 'tableValues',
        'targetX', 'targetY', 'textLength', 'viewBox', 'viewTarget', 'xChannelSelector', 'yChannelSelector', 'zoomAndPan',
    ];

    /** @var ?array<string,string> */
    private static ?array $tags = null;
    /** @var ?array<string,string> */
    private static ?array $attributes = null;

    /** @param array<string,string> $attributes */
    public static function create(string $tag, array $attributes, string $namespace): Node
    {
        if ($namespace !== Node::SVG_NAMESPACE) {
            return new Node($tag, $attributes, '', $namespace);
        }
        self::$tags ??= array_combine(array_map(strtolower(...), self::SVG_TAGS), self::SVG_TAGS);
        self::$attributes ??= array_combine(array_map(strtolower(...), self::SVG_ATTRIBUTES), self::SVG_ATTRIBUTES);
        $adjusted = [];
        foreach ($attributes as $name => $value) {
            $adjusted[self::$attributes[$name] ?? $name] = $value;
        }

        return new Node(self::$tags[$tag] ?? $tag, $adjusted, '', $namespace);
    }
}
