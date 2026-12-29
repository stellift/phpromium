<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Css\ColorScheme;
use Phpromium\Css\MediaQuery;
use Phpromium\Css\SheetParser;
use Phpromium\Css\Stylesheet;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use WeakMap;

final class SchemeStyles
{
    /** @var ?WeakMap<Node,string> images with a query about the scheme and the one they are styled for */
    private static ?WeakMap $applied = null;

    public static function applyTo(Node $svg): void
    {
        $sources = [];
        foreach ($svg->descendants() as $node) {
            if ($node->tag === 'style') {
                $sources[] = $node->textContent();
            }
        }
        if (array_any($sources, MediaQuery::dependsOnColorScheme(...))) {
            self::$applied ??= new WeakMap();
            self::$applied[$svg] = ColorScheme::current();
        }
        $pageFontSize = Viewport::$rootFontSize;
        $stylesheet = new Stylesheet();
        $stylesheet->replaceSheets(array_map(SheetParser::parse(...), $sources), [], '');
        $stylesheet->apply($svg);
        Viewport::$rootFontSize = $pageFontSize;
    }

    /** @return string the scheme an image follows inside an element with this color-scheme, empty when it follows none */
    public static function adapt(Node $svg, string $declared): string
    {
        $applied = self::$applied[$svg] ?? null;
        if ($applied === null) {
            return '';
        }
        $current = ColorScheme::current();
        $wanted = match (true) {
            $declared === 'normal' => $current,
            ColorScheme::usesDark($declared) => ColorScheme::DARK,
            default => ColorScheme::LIGHT,
        };
        if ($wanted !== $applied) {
            ColorScheme::set($wanted);
            try {
                self::applyTo($svg);
            } finally {
                ColorScheme::set($current);
            }
        }

        return $wanted;
    }
}
