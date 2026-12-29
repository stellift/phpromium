<?php

declare(strict_types=1);

use Phpromium\Browser\Page;
use Phpromium\Browser\Painter;
use Phpromium\Compression\Brotli;
use Phpromium\Css\UnicodeRanges;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Emoji\ColorGlyphPainter;
use Phpromium\Graphics\Emoji\ColorSurface;
use Phpromium\Graphics\Emoji\ColorTable;
use Phpromium\Graphics\Emoji\EmojiFont;
use Phpromium\Graphics\FaceTraits;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\FontTables;
use Phpromium\Graphics\OpenTypeFile;
use Phpromium\Graphics\WebFace;
use Phpromium\Graphics\WebFontRegistry;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\BoxPainter;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\HitTester;
use Phpromium\Layout\TextStyle;
use Phpromium\Net\HttpClient;
use Phpromium\Paint\DisplayListPainter;
use Phpromium\Paint\ScrollView;
use Phpromium\Paint\Style\GroupEffects;

require __DIR__ . '/../src/autoload.php';

const RED = [255, 0, 0, 1.0];
const BLUE = [0, 0, 255, 1.0];
const INITIAL_STYLE = ['visibility' => 'visible', 'color' => '#000', 'font-size' => 16.0];

$failures = 0;
$check = static function (string $name, bool $isOk) use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL  ', $name, "\n";
};
$pixel = static function (Canvas $canvas, int $x, int $y): array {
    $row = $canvas->rows[$y];

    return [ord($row[$x * 4 + 2]), ord($row[$x * 4 + 1]), ord($row[$x * 4])];
};
$isNear = static fn(array $actual, array $expected, int $tolerance = 2): bool => array_all($actual, static fn(int $value, int $channel) => abs($value - $expected[$channel]) <= $tolerance);
$expect = static function (string $name, Canvas $canvas, int $x, int $y, array $expected, int $tolerance = 2) use ($check, $pixel, $isNear): void {
    $actual = $pixel($canvas, $x, $y);
    $check($name . ($isNear($actual, $expected, $tolerance) ? '' : ' got ' . implode(',', $actual)), $isNear($actual, $expected, $tolerance));
};
$node = static function (array $style = [], string $tag = 'div'): Node {
    $node = new Node($tag);
    $node->style = $style + INITIAL_STYLE;

    return $node;
};
$paint = static function (array $items, float $scroll = 0.0, array $images = [], int $width = 200, int $height = 200): Canvas {
    $canvas = new Canvas($width, $height);
    (new DisplayListPainter($canvas, $images, '', new ScrollView(0, $scroll, $height)))->paint($items, 0, count($items));

    return $canvas;
};
$box = static function (array $style, float $x, float $y, float $width, float $height, float $border = 0.0) use ($node): array {
    $display = new DisplayList();
    $painter = new BoxPainter($display);
    $geometry = new BoxGeometry($x, $y, $width, $width, $x, $y, $width, 0, $border, $border, $border, $border);
    $element = $node($style);
    $painter->addBackground($element, $geometry)->height = $height;
    $painter->addBorders($element, $geometry, $height);
    $effects = GroupEffects::fromStyle($element->style, $geometry, $height);

    return $effects === null ? $display->items : [
        new PushEffectItem($x, $y, $width, $height, $element, effects: $effects),
        ...$display->items,
        new PopEffectItem($x, $y, $width, $height, $element),
    ];
};
$rectangle = static fn(float $x, float $y, float $width, float $height, array $color = RED): DisplayItem => new RectangleItem($x, $y, $width, $height, $color, $node());
$push = static fn(float $x, float $y, float $width, float $height, mixed ...$effect): DisplayItem => new PushEffectItem($x, $y, $width, $height, $node(), ...$effect);
$pop = static fn(): DisplayItem => new PopEffectItem(0, 0, 0, 0, $node());
$corners = static fn(string $radius): array => array_fill_keys(['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'], $radius);
$white = [255, 255, 255];

$canvas = new Canvas(50, 50);
$square = [[10.0, 10.0], [40.0, 10.0], [40.0, 40.0], [10.5, 40.0], [10.5, 10.0]];
$hole = [[20.0, 20.0], [30.0, 20.0], [30.0, 30.0], [20.0, 30.0]];
$canvas->fillPath([$square, $hole], RED, true);
$expect('path interior', $canvas, 15, 15, [255, 0, 0]);
$expect('path half covered edge', $canvas, 10, 20, [255, 128, 128]);
$expect('even-odd hole', $canvas, 25, 25, $white);
$canvas->fillPath([$hole, $hole], BLUE);
$expect('nonzero keeps overlap', $canvas, 25, 25, [0, 0, 255]);

$canvas = $paint($box(['background-color' => 'red'] + $corners('20px'), 10, 10, 100, 100));
$expect('radius cuts the corner', $canvas, 11, 11, $white);
$expect('radius keeps the center', $canvas, 60, 60, [255, 0, 0]);
$expect('radius keeps the edge', $canvas, 60, 10, [255, 0, 0]);
$canvas = $paint($box(['background-color' => 'red'] + $corners('50%'), 0, 0, 100, 100));
$expect('percentage radius makes a circle', $canvas, 12, 12, $white);
$expect('circle interior', $canvas, 17, 17, [255, 0, 0]);

$canvas = $paint($box(['border-top-color' => 'red', 'border-right-color' => 'lime', 'border-bottom-color' => 'blue', 'border-left-color' => 'black'], 0, 0, 100, 100, 20));
$expect('top border', $canvas, 50, 5, [255, 0, 0]);
$expect('right border', $canvas, 95, 50, [0, 255, 0]);
$expect('miter above the diagonal', $canvas, 12, 5, [255, 0, 0]);
$expect('miter below the diagonal', $canvas, 5, 12, [0, 0, 0]);
$expect('border leaves the inside', $canvas, 50, 50, $white);
$uniform = static function (string $property, string $value): array {
    return array_combine(array_map(static fn(string $side) => "border-$side-$property", ['top', 'right', 'bottom', 'left']), array_fill(0, 4, $value));
};
$canvas = $paint($box($uniform('style', 'double') + $uniform('color', 'red'), 0, 0, 100, 100, 9));
$expect('double border outer line', $canvas, 50, 1, [255, 0, 0]);
$expect('double border gap', $canvas, 50, 4, $white);
$expect('double border inner line', $canvas, 50, 7, [255, 0, 0]);
$canvas = $paint($box($uniform('style', 'dashed') + $uniform('color', 'red'), 0, 0, 100, 100, 4));
$expect('dash starts at the corner', $canvas, 2, 2, [255, 0, 0]);
$expect('dash gap', $canvas, 10, 2, $white);

$canvas = $paint($box(['box-shadow' => '10px 10px 0 blue', 'background-color' => 'red'], 10, 10, 50, 50));
$expect('hard shadow', $canvas, 65, 65, [0, 0, 255]);
$expect('box above the shadow', $canvas, 55, 55, [255, 0, 0]);
$canvas = $paint($box(['box-shadow' => '0 0 20px black'], 50, 50, 100, 100));
$expect('shadow is half at the edge', $canvas, 49, 100, [133, 133, 133], 6);
$expect('shadow fades out', $canvas, 20, 100, $white);
$expect('shadow is cut under the box', $canvas, 100, 100, $white);
$inset = array_fill_keys(['border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style'], 'inset');
$canvas = $paint($box($inset + ['color' => 'red'], 0, 0, 100, 100, 10));
$expect('inset border without a color, dark side', $canvas, 50, 5, [154, 154, 154]);
$expect('inset border without a color, light side', $canvas, 50, 95, [238, 238, 238]);
$canvas = $paint($box($inset + ['border-top-color' => 'black', 'border-bottom-color' => '#36c'], 0, 0, 100, 100, 10));
$expect('black inset border', $canvas, 50, 5, [84, 84, 84]);
$expect('blue inset border', $canvas, 50, 95, [63, 127, 255]);
$canvas = $paint($box(['box-shadow' => 'inset 0 0 0 5px red'], 50, 50, 100, 100));
$expect('inset spread', $canvas, 52, 100, [255, 0, 0]);
$expect('inset leaves the middle', $canvas, 60, 100, $white);

$canvas = $paint($box(['background-image' => 'linear-gradient(to right, red, blue)'], 0, 0, 100, 20));
$expect('linear gradient start', $canvas, 0, 10, [254, 0, 1], 3);
$expect('linear gradient middle', $canvas, 50, 10, [127, 0, 128], 3);
$canvas = $paint($box(['background-image' => 'linear-gradient(rgba(255,0,0,0), rgba(255,0,0,1))'], 0, 0, 100, 100));
$expect('transparent gradient middle', $canvas, 50, 50, [255, 127, 127], 3);
$canvas = $paint($box(['background-image' => 'repeating-linear-gradient(to right, red 0 10px, blue 10px 20px)'], 0, 0, 100, 20));
$expect('repeating gradient', $canvas, 45, 10, [255, 0, 0]);
$expect('repeating gradient second stripe', $canvas, 55, 10, [0, 0, 255]);
$canvas = $paint($box(['background-image' => 'radial-gradient(circle closest-side, red 50%, blue 50%)'], 0, 0, 100, 100));
$expect('radial gradient center', $canvas, 60, 50, [255, 0, 0]);
$expect('radial gradient outside', $canvas, 90, 50, [0, 0, 255]);
$canvas = $paint($box(['background-image' => 'conic-gradient(red 25%, blue 25%)'], 0, 0, 100, 100));
$expect('conic gradient first quarter', $canvas, 75, 25, [255, 0, 0]);
$expect('conic gradient rest', $canvas, 25, 25, [0, 0, 255]);

$image = static fn(array $pixels, int $width): array => [
    'w' => $width,
    'h' => intdiv(count($pixels), $width),
    'rows' => str_split(implode('', array_map(static fn(array $color) => pack('C4', ...$color), $pixels)), $width * 4),
    'alpha' => true,
];
$pair = $image([[255, 0, 0, 255], [0, 0, 255, 0]], 2);
$layer = ['background-image' => 'url(pair)', 'background-size' => '20px 10px'];
$canvas = $paint($box($layer, 0, 0, 100, 100), 0, ['pair' => $pair]);
$expect('background image repeats', $canvas, 42, 55, [255, 0, 0]);
$expect('background image alpha', $canvas, 57, 55, $white);
$canvas = $paint($box($layer + ['background-repeat' => 'no-repeat', 'background-position' => 'right bottom'], 0, 0, 100, 100), 0, ['pair' => $pair]);
$expect('background position', $canvas, 82, 95, [255, 0, 0]);
$expect('background without repetition', $canvas, 42, 55, $white);
$masked = ['background-color' => 'red', 'mask-image' => 'url(pair)', 'mask-size' => '20px 10px', 'mask-repeat' => 'no-repeat', 'mask-position' => '10px 0'];
$canvas = $paint($box($masked, 0, 0, 100, 100), 0, ['pair' => $pair]);
$expect('mask keeps its opaque part', $canvas, 13, 5, [255, 0, 0]);
$expect('mask hides its transparent part', $canvas, 27, 5, $white);
$expect('mask hides what it does not cover', $canvas, 60, 60, $white);
$expect('missing mask paints nothing', $paint($box($masked, 0, 0, 100, 100)), 13, 5, $white);
$canvas = $paint($box(['background-color' => 'red', 'mask-image' => 'linear-gradient(to right, black, transparent)'], 0, 0, 100, 20));
$expect('gradient mask', $canvas, 50, 10, [255, 127, 127], 4);
$checker = $image([[0, 0, 0, 255], [255, 255, 255, 255], [255, 255, 255, 255], [0, 0, 0, 255]], 2);
$canvas = $paint($box(['background-image' => 'url(checker)', 'background-size' => '1px 1px'], 0, 0, 10, 10), 0, ['checker' => $checker]);
$expect('downscaling averages', $canvas, 5, 5, [127, 127, 127], 3);
$picture = new ImageItem(0, 0, 40, 40, $node($corners('50%'), 'img'), 'solid');
$canvas = $paint([$push(0, 0, 40, 40, [20.0, 20.0, 20.0, 20.0]), $picture, $pop()], 0, ['solid' => $image([[255, 0, 0, 255]], 1)]);
$expect('rounded image corner', $canvas, 1, 1, $white);
$expect('rounded image center', $canvas, 20, 20, [255, 0, 0]);

$none = [0.0, 0.0, 0.0, 0.0];
$canvas = $paint([$push(10, 10, 50, 50, $none), $push(40, 40, 50, 50, $none), $rectangle(0, 0, 200, 200), $pop(), $pop(), $rectangle(100, 100, 10, 10)]);
$expect('nested clips intersect', $canvas, 50, 50, [255, 0, 0]);
$expect('nested clips cut outside', $canvas, 30, 30, $white);
$expect('clip ends at the pop', $canvas, 105, 105, [255, 0, 0]);
$canvas = $paint([$push(0, 0, 100, 100, [30.0, 30.0, 30.0, 30.0]), $rectangle(0, 0, 200, 200), $pop()]);
$expect('rounded clip corner', $canvas, 3, 3, $white);
$expect('rounded clip interior', $canvas, 50, 50, [255, 0, 0]);
$canvas = $paint([$push(0, 0, 100, 100, opacity: 0.5), $rectangle(0, 0, 100, 100), $rectangle(20, 20, 50, 50, BLUE), $pop()]);
$expect('group opacity', $canvas, 5, 5, [255, 128, 128]);
$expect('group opacity hides what is covered', $canvas, 40, 40, [128, 128, 255]);
$canvas = $paint([$push(0, 0, 10, 10, transform: [1, 0, 0, 1, 50, 20]), $rectangle(0, 0, 10, 10), $pop()]);
$expect('translation', $canvas, 55, 25, [255, 0, 0]);
$expect('translation leaves the origin', $canvas, 5, 5, $white);
$canvas = $paint([$push(0, 0, 10, 10, transform: [3, 0, 0, 3, 0, 0]), $rectangle(10, 10, 10, 10), $pop()]);
$expect('scale', $canvas, 55, 55, [255, 0, 0]);
$expect('scale start', $canvas, 25, 25, $white);
$half = M_SQRT1_2;
$canvas = $paint([$push(50, 50, 100, 100, transform: [$half, $half, -$half, $half, 100, 100 - 100 * M_SQRT2]), $rectangle(50, 50, 100, 100), $pop()]);
$expect('rotation covers the axis', $canvas, 100, 35, [255, 0, 0]);
$expect('rotation empties the corner', $canvas, 55, 55, $white);
$canvas = $paint([$push(0, 0, 40, 40, transform: [-1, 0, 0, 1, 40, 0], opacity: 0.5), $rectangle(0, 0, 10, 40), $pop()]);
$expect('mirroring with opacity', $canvas, 35, 20, [255, 128, 128], 3);
$expect('mirroring empties the source', $canvas, 5, 20, $white);

$canvas = $paint([$push(0, 0, 50, 20, isFixed: true), $rectangle(0, 0, 50, 20), $pop(), $rectangle(100, 0, 50, 20)], 100);
$expect('fixed ignores the scroll', $canvas, 10, 10, [255, 0, 0]);
$expect('normal content scrolls away', $canvas, 110, 10, $white);
$header = [$push(0, 50, 50, 20, sticky: ['top' => 10.0, 'limit' => 280.0]), $rectangle(0, 50, 50, 20), $pop()];
$expect('sticky before its threshold', $paint($header, 20), 10, 35, [255, 0, 0]);
$expect('sticky sticks', $paint($header, 100), 10, 15, [255, 0, 0]);
$expect('sticky stops at the limit', $paint($header, 295), 10, 2, [255, 0, 0]);
$expect('sticky leaves with the limit', $paint($header, 295), 10, 12, $white);
$canvas = $paint([$push(0, 0, 100, 100, $none, scrollY: 50.0), $rectangle(0, 60, 50, 20), $rectangle(0, 160, 50, 20), $pop()]);
$expect('inner scroll', $canvas, 10, 15, [255, 0, 0]);
$expect('inner scroll clips', $canvas, 10, 115, $white);

$font = Font::get('sans');
$text = static fn(string $content, array $color, array $style = [], float $spacing = 0.0): TextItem => new TextItem(10, 10, 100, 40, $node($style), $content, $font, 40, $color, 50, letterSpacing: $spacing);
$darkest = static function (Canvas $canvas) use ($pixel): int {
    $lowest = 255;
    for ($y = 0; $y < 100; $y++) {
        for ($x = 0; $x < 150; $x++) {
            $lowest = min($lowest, $pixel($canvas, $x, $y)[0]);
        }
    }

    return $lowest;
};
$check('opaque text', $darkest($paint([$text('HI', [0, 0, 0, 1.0])])) <= 2);
$check('translucent text', abs($darkest($paint([$text('HI', [0, 0, 0, 0.5])])) - 128) <= 3);
$canvas = $paint([$text('I', [0, 0, 0, 1.0], ['text-shadow' => '60px 0 red'])]);
$column = array_filter(range(60, 90), static fn(int $x) => $isNear($pixel($canvas, $x, 35), [255, 0, 0]));
$check('text shadow', count($column) >= 3);
$last = static fn(Canvas $canvas): int => max(array_filter(range(0, 199), static fn(int $x) => $pixel($canvas, $x, 35)[0] < 200) ?: [0]);
$check('letter spacing', $last($paint([$text('III', [0, 0, 0, 1.0], [], 10.0)])) - $last($paint([$text('III', [0, 0, 0, 1.0])])) === 20);

$fontData = static fn(string $name): string => file_get_contents(__DIR__ . "/web/fonts/$name");
$red = ['background-color' => 'red'];
$clipped = static fn(string $clipPath, float $border = 0.0): Canvas => $paint($box($red + ['clip-path' => $clipPath], 10, 10, 100, 100, $border));
$canvas = $clipped('inset(10px 20px 30% 5px)');
$expect('inset clip cuts the left', $canvas, 14, 50, $white);
$expect('inset clip keeps the inside', $canvas, 16, 21, [255, 0, 0]);
$expect('inset clip cuts the bottom', $canvas, 50, 81, $white);
$canvas = $clipped('inset(0 round 40px)');
$expect('rounded inset cuts the corner', $canvas, 14, 14, $white);
$expect('rounded inset keeps the edge', $canvas, 60, 10, [255, 0, 0]);
$canvas = $clipped('circle(25% at 30px 40%)');
$expect('circle clip center', $canvas, 40, 50, [255, 0, 0]);
$expect('circle clip outside', $canvas, 40, 78, $white);
$canvas = $clipped('ellipse(50% 20%)');
$expect('ellipse clip is wide', $canvas, 14, 60, [255, 0, 0]);
$expect('ellipse clip is low', $canvas, 60, 38, $white);
$canvas = $clipped('polygon(evenodd, 0 0, 100% 0, 100% 100%, 0 100%, 0 0, 25% 25%, 75% 25%, 75% 75%, 25% 75%, 25% 25%)');
$expect('polygon clip ring', $canvas, 20, 60, [255, 0, 0]);
$expect('polygon clip hole', $canvas, 60, 60, $white);
$canvas = $clipped('path("M0 0 H50 V50 H0 Z")');
$expect('path clip inside', $canvas, 58, 58, [255, 0, 0]);
$expect('path clip outside', $canvas, 62, 58, $white);
$expect('padding box clip', $clipped('padding-box', 20), 25, 60, $white);
$expect('invalid clip is ignored', $clipped('circle(10px at left 5px top)'), 100, 100, [255, 0, 0]);
$expect('fractional clip edge', $clipped('inset(0 0 0 10.5px)'), 20, 50, [255, 128, 128]);

$filtered = static fn(string $filter, string $color = '#f80'): Canvas => $paint($box(['background-color' => $color, 'filter' => $filter], 50, 50, 100, 100));
foreach ([
    'brightness(.5)' => [128, 68, 0],
    'brightness(150%)' => [255, 204, 0],
    'contrast(.5)' => [191, 132, 64],
    'invert(1)' => [0, 119, 255],
    'grayscale(1)' => [152, 152, 152],
    'saturate(0)' => [152, 152, 152],
    'sepia(1)' => [205, 182, 142],
    'hue-rotate(180deg)' => [48, 167, 255],
    'opacity(50%)' => [255, 196, 128],
    'invert(1) brightness(.5)' => [0, 60, 128],
    'unknown(3)' => [255, 136, 0],
] as $filter => $expected) {
    $expect($filter, $filtered($filter), 100, 100, $expected, 3);
}
foreach ([2, 12] as $deviation) {
    $canvas = $filtered("blur({$deviation}px)", '#000');
    $expect("blur $deviation center", $canvas, 100, 100, [0, 0, 0], 3);
    $expect("blur $deviation outer edge", $canvas, 49, 100, [128, 128, 128], 28);
    $expect("blur $deviation is symmetric", $canvas, 49, 100, $pixel($canvas, 150, 100), 4);
}
$scroller = $push(0, 0, 50, 50, clipRadii: [0.0, 0.0, 0.0, 0.0]);
$items = [$box(['filter' => 'invert(1)'], 0, 0, 50, 50)[0], $scroller, $rectangle(0, 0, 50, 100), $pop(), $pop()];
$paint($items);
$scroller->scrollY = 80.0;
$canvas = $paint($items);
$expect('filter follows inner scroll', $canvas, 20, 10, [0, 255, 255]);
$expect('filter forgets the old scroll', $canvas, 20, 30, $white);
$canvas = $filtered('drop-shadow(20px 10px 0 blue)', 'red');
$expect('drop shadow stays below', $canvas, 145, 100, [255, 0, 0]);
$expect('drop shadow offset', $canvas, 165, 155, [0, 0, 255]);
$expect('drop shadow leaves the rest', $canvas, 165, 55, $white);
$canvas = $paint([...$box(['background-color' => 'black'], 0, 0, 50, 100), ...$box(['backdrop-filter' => 'invert(1)'], 25, 0, 50, 100)]);
$expect('backdrop filter inverts below', $canvas, 40, 50, $white);
$expect('backdrop filter covers its box', $canvas, 60, 50, [0, 0, 0]);
$expect('backdrop filter stays inside', $canvas, 10, 50, [0, 0, 0]);
$canvas = $paint([...$box(['background-color' => 'black'], 0, 0, 50, 100), ...$box(['backdrop-filter' => 'blur(6px)'], 0, 0, 100, 100)]);
$expect('backdrop blur mixes', $canvas, 50, 50, [128, 128, 128], 20);
$expect('backdrop blur extends its edge', $canvas, 0, 0, [0, 0, 0]);

$glyph = static fn(Node $parent): TextItem => new TextItem(10, 0, 100, 40, $parent, 'MMM', Font::get('sans', true), 40, [0, 0, 0, 0.0], 35);
$items = $box(['background-color' => 'blue', 'background-clip' => 'text'], 0, 0, 200, 50);
$canvas = $paint([...$items, $glyph($items[0]->node)]);
$inked = array_filter(range(0, 199), static fn(int $x) => $isNear($pixel($canvas, $x, 20), [0, 0, 255]));
$expect('text clip hides the background', $canvas, 3, 20, $white);
$check('text clip shows the background', count($inked) > 15 && count($inked) < 80);
$expect('text clip needs own text', $paint([...$items, $glyph($node())]), array_key_first($inked), 20, $white);
$canvas = $paint($box(['mask-image' => 'linear-gradient(to right, black 50%, transparent 50%)'] + array_fill_keys(['border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color'], 'red'), 0, 0, 100, 100, 10));
$expect('mask keeps the border', $canvas, 5, 50, [255, 0, 0]);
$expect('mask hides the border', $canvas, 95, 50, $white);

$outlines = static function (string $name) use ($fontData): array {
    $file = new OpenTypeFile($fontData($name));

    return array_map(static fn(int $codepoint) => [$file->advance($codepoint), $file->contours($codepoint)], [...range(33, 126), 0xe1, 0xe3, 0xe7]);
};
$check('woff matches ttf', $outlines('serif.woff') === $outlines('serif.ttf'));
$check('woff2 matches ttf', $outlines('serif.woff2') === $outlines('serif.ttf'));
$check('cff woff2 matches otf', $outlines('bold.woff2') === $outlines('bold.otf') && count($outlines('bold.otf')[0][1]) === 2);
$check('brotli dictionary', Brotli::decode(base64_decode('oXADQGukdPEm1VRmaG8axKUMDzjkwOGLKJJ20sAhhxQ+CdteCgAFHd/ktUKsnf0jGQ8=')) === 'The quick brown fox. According to the information about the government and because the United States of America');
WebFontRegistry::add('Wide', new WebFace(new OpenTypeFile($fontData('bold.otf')), FaceTraits::fromDescriptors('700', 'normal')));
$widths = static fn(string $name, string $text): float => array_sum(array_map((new OpenTypeFile($fontData($name)))->advance(...), Font::chars($text)));
$wide = Font::pick(['font-family' => 'sans', 'font-families' => 'Missing, "wide"', 'font-weight' => '700', 'font-style' => 'normal', 'font-kerning' => 'none']);
$check('web font is picked', $wide !== Font::get('sans', true) && $wide->width('Subscribe', 100) === $widths('bold.otf', 'Subscribe') * 100);
$adjusted = new OpenTypeFile($fontData('variable.ttf'), 0.5);
$check('size-adjust scales the font', [$adjusted->advance(65), $adjusted->ascent] === [0.2, (new OpenTypeFile($fontData('variable.ttf')))->ascent / 2]);
$check('unicode range', UnicodeRanges::includeAny('U+0000-00FF, U+4??', [0x410 => true]) && !UnicodeRanges::includeAny('U+0-FF', [0x410 => true]));

$isClose = static fn(float $actual, float $expected, float $tolerance = 0.01): bool => abs($actual - $expected) <= $tolerance;
$variable = new OpenTypeFile($fontData('variable.ttf'));
$rightEdge = static fn(array $settings): float => (float) max(array_column($variable->instance($settings)->contours(65)[0], 0));
$check('default instance', $rightEdge([]) === 300.0 && $variable->instance(['wght' => 400.0]) === $variable);
$check('gvar outline', $rightEdge(['wght' => 900.0]) === 500.0 && $isClose($rightEdge(['wght' => 900.0, 'wdth' => 50.0]), 400));
$check('avar bends the axis', $isClose($rightEdge(['wght' => 650.0]), 460));
$check('gvar infers untouched points', $isClose($variable->instance(['wght' => 900.0])->contours(65)[0][2][0], 300));
$check('HVAR advance', $isClose($variable->instance(['wght' => 650.0, 'wdth' => 100.0])->advance(65), 0.56, 0.0001) && $isClose($variable->instance(['wdth' => 75.0])->advance(65), 0.35));
$check('axis is clamped', $rightEdge(['wght' => 2000.0]) === 500.0);
$check('GPOS kerning', $isClose($variable->kerning(65, 86), -0.05, 1e-6) && $variable->kerning(86, 65) === 0.0);
$check('GPOS kerning varies', $isClose($variable->instance(['wght' => 900.0])->kerning(65, 86), -0.15, 1e-6));

WebFontRegistry::add('Flexible', new WebFace($variable, FaceTraits::fromDescriptors('400 900', 'normal', '50% 100%')));
$flexible = static fn(array $style = []): Font => Font::pick($style + ['font-family' => 'sans', 'font-families' => 'Flexible', 'font-weight' => '400', 'font-style' => 'normal', 'font-size' => 10.0]);
$check('font-weight picks the instance', $isClose($flexible(['font-weight' => '900'])->width('A', 10), 6));
$check('font-stretch picks the instance', $isClose($flexible(['font-stretch' => 'condensed'])->width('A', 10), 3.5));
$check('font-variation-settings wins', $isClose($flexible(['font-weight' => '900', 'font-variation-settings' => '"wght" 400'])->width('A', 10), 4));
$check('width is kerned', $isClose($flexible()->width('AV', 10), 6.5) && $isClose($flexible(['font-kerning' => 'none'])->width('AV', 10), 7));
$check('space kerning', $isClose($flexible()->spaceKerning()[0]['A'] ?? 0.0, -0.02) && $flexible()->spaceKerning()[1] === []);
foreach (['condensed' => 'bold.otf', 'normal' => 'serif.ttf', 'expanded' => 'variable.ttf'] as $stretch => $name) {
    WebFontRegistry::add('Widths', new WebFace(new OpenTypeFile($fontData($name)), FaceTraits::fromDescriptors('400', 'normal', $stretch)));
}
$widthOf = static fn(string $stretch): float => $flexible(['font-families' => 'Widths', 'font-stretch' => $stretch])->width('A', 100);
$check('font-stretch picks the face', $isClose($widthOf('expanded'), 40) && $isClose($widthOf('normal'), $widths('serif.ttf', 'A') * 100) && $isClose($widthOf('60%'), $widths('bold.otf', 'A') * 100));

$static = static function (float $width, float $stretch) use ($fontData, $variable): OpenTypeFile {
    $tables = array_diff_key(FontTables::read($fontData('variable.ttf')), ['fvar' => 1, 'gvar' => 1, 'avar' => 1, 'HVAR' => 1]);
    $tables['hmtx'] = pack('n*', 400, 0, 250, 0, (int) ($width * $variable->unitsPerEm), 100, 300, 50, 1000, 0, 1000, 0, 1000, 500);
    $tables['STAT'] = pack('NnnNnNn', 0x10001, 8, 1, 20, 1, 28, 2) . 'wdth' . pack('nn', 256, 0) . pack('nnnnnN', 2, 1, 0, 0, 256, (int) ($stretch * 0x10000));
    $offset = 12 + 16 * count($tables);
    $directory = $body = '';
    foreach ($tables as $tag => $table) {
        $directory .= $tag . pack('N3', 0, $offset + strlen($body), strlen($table));
        $body .= $table . str_repeat("\0", -strlen($table) & 3);
    }

    return new OpenTypeFile(pack('Nn4', 0x10000, count($tables), 0, 0, 0) . $directory . $body);
};
$check('static design position', $static(0.3, 62.5)->designPosition() === ['wdth' => 62.5] && $variable->designPosition() === []);
foreach ([[0.31, 50, 'ultra-condensed'], [0.3, 25, 'ultra-condensed'], [0.35, 75, 'condensed'], [0.4, 100, 'normal'], [0.5, 125, 'expanded']] as [$width, $stretch, $keyword]) {
    WebFontRegistry::add('Statics', new WebFace($static($width, $stretch), FaceTraits::fromDescriptors('400', 'normal', $keyword)));
}
$staticWidth = static fn(array $style): float => round($flexible(['font-families' => 'Statics'] + $style)->width('A', 100), 3);
$check('stretch picks among static faces', $staticWidth([]) === 40.0 && $staticWidth(['font-stretch' => 'condensed']) === 35.0 && $staticWidth(['font-stretch' => '150%']) === 50.0);
$check('wdth setting picks among static faces', $staticWidth(['font-variation-settings' => '"ROND" 0, "wdth" 75']) === 35.0);
$check('equal descriptors are told apart by the file', $staticWidth(['font-variation-settings' => '"wdth" 25']) === 30.0 && $staticWidth(['font-variation-settings' => '"wdth" 50']) === 31.0);
WebFontRegistry::add('Mixed', new WebFace($variable, FaceTraits::fromDescriptors('400 900', 'normal', '50% 100%')));
WebFontRegistry::add('Mixed', new WebFace($static(0.9, 125), FaceTraits::fromDescriptors('400', 'normal', 'expanded')));
$check('variable face keeps its own axis', $isClose($flexible(['font-families' => 'Mixed', 'font-variation-settings' => '"wdth" 125'])->width('A', 100), 40));

$canvas = new Canvas(40, 30);
$canvas->drawText(2, 20, 'A', $flexible(), 10, [0, 0, 0, 1.0]);
$expect('stem on whole pixels', $canvas, 3, 16, [0, 0, 0]);
$expect('left of the stem', $canvas, 2, 16, $white);
$expect('stem height is fitted', $canvas, 3, 13, [0, 0, 0]);
$canvas->drawText(20.25, 20, 'A', $flexible(), 10, [0, 0, 0, 1.0]);
$quarter = $pixel($canvas, 21, 16)[0];
$check("quarter pixel position got $quarter", $quarter > 40 && $quarter < 80 && $pixel($canvas, 23, 16)[0] > 170);

$hinted = (new OpenTypeFile($fontData('serif.ttf')))->hintedContours(ord('x'), 14.0);
$height = max(array_map(static fn(array $contour) => max(array_column($contour, 1)), $hinted)) * 14 / 2048;
$check("x height is a whole pixel got $height", $isClose($height, 6, 0.02) || $isClose($height, 7, 0.02));

$painter = new ColorGlyphPainter(new ColorTable($variable->table('COLR'), $variable->table('CPAL')), $variable->glyphContours(...));
$picture = $painter->paint($variable->glyphIndex(0xe000), new AffineTransform(0.01, 0.0, 0.0, -0.01, 0.0, 10.0), 10, 10)->pixels;
$check('color glyph solid layer', $picture[52] === [1.0, 0.0, 0.0, 1.0]);
$check('color glyph gradient layer', $isClose($picture[7][1], 0.95) && $isClose($picture[97][1], 0.05));
$above = new ColorSurface(2, 1);
$above->add(0, [1.0, 1.0, 1.0, 1.0], 1.0);
$below = new ColorSurface(2, 1);
$below->add(0, [0.0, 0.0, 0.0, 1.0], 0.5);
$below->composite($above, ColorSurface::SOURCE_IN);
$check('source in keeps the backdrop alpha', $below->pixels === [[0.5, 0.5, 0.5, 0.5]]);
if (EmojiFont::installed() !== null) {
    $check('emoji sequences are one glyph', array_map(static fn(string $text) => count(Font::chars($text)), ["\u{1f600}", "\u{1f468}\u{200d}\u{1f469}\u{200d}\u{1f467}", "\u{1f1e7}\u{1f1f7}", "1\u{fe0f}\u{20e3}", "\u{2764}\u{fe0f}", "a\u{1f44d}\u{1f3fd}b"]) === [1, 1, 1, 1, 1, 3]);
    $canvas = new Canvas(60, 40);
    $canvas->drawText(5, 30, "\u{1f600}", Font::get('sans'), 24, [0, 0, 0, 1.0]);
    [$red, $green, $blue] = $pixel($canvas, 20, 14);
    $check("emoji has color got $red,$green,$blue", $red > 200 && $green > 150 && $blue < 120);
}
$check('text symbols stay text', Font::chars("\u{2764}") === [0x2764] && Font::chars("\u{a9}") === [0xa9]);

$familyWidth = static fn(string $families): float => Font::pick(['font-family' => 'sans', 'font-families' => $families, 'font-weight' => '400', 'font-style' => 'normal'])->width('iW', 100);
$check('metric aliases', $familyWidth('Arial') === $familyWidth('Helvetica') && $familyWidth('Arial') === $familyWidth('Unknown One, sans-serif'));
$check('unknown family is the standard font', $familyWidth('Unknown One') === $familyWidth('serif'));
$check('normal line height rounds both sides', TextStyle::lineHeight(['line-height' => 'normal', 'font-size' => 14.0], $flexible()) === 14.0);
$check('baseline is a whole pixel', TextStyle::ascent(['font-size' => 14.0], $flexible(), 20.5) === 14.0);

Viewport::$width = 1000;
Viewport::$height = 558;
$page = new Page(new HttpClient(), 'file://' . __DIR__ . '/web/effects.html', file_get_contents(__DIR__ . '/web/effects.html'), 1000, false);
$scroller = array_find($page->document->descendants(), static fn(Node $node) => $node->attribute('id') === 'scroller');
$canvas = new Canvas(1000, 600);
$painter = new Painter($canvas, 42);
$painter->paint($page, 0);
$expect('page: rounded overflow corner', $canvas, 21, 103, $white);
$expect('page: nested overflow', $canvas, 130, 130, [255, 102, 102]);
$expect('page: nested overflow cuts the inner box', $canvas, 160, 150, [238, 238, 238]);
$expect('page: opacity group', $canvas, 300, 170, [128, 128, 255]);
$expect('page: rotation', $canvas, 480, 170, [102, 204, 102]);
$expect('page: rotation leaves the box corner', $canvas, 402, 124, $white);
$expect('page: scale with opacity', $canvas, 45, 290, [148, 219, 148], 3);
$expect('page: scroller start', $canvas, 280, 300, [255, 221, 221]);
$expect('page: scrollbar thumb', $canvas, 353, 280, [174, 160, 171], 3);
$expect('page: sticky before scrolling', $canvas, 780, 180, [255, 204, 0]);
$page->layout->scrollTo($scroller, 0, 50);
$page->relayout();
$painter->paint($page, 150);
$expect('page: fixed header stays', $canvas, 800, 60, [38, 89, 173], 3);
$expect('page: sticky after scrolling', $canvas, 780, 120, [255, 204, 0]);
$expect('page: inner scroll moved', $canvas, 280, 205, [221, 221, 255]);

$page = new Page(new HttpClient(), 'file://' . __DIR__ . '/web/filters.html', file_get_contents(__DIR__ . '/web/filters.html'), 1000, false);
$painter->paint($page, 0);
$hit = static fn(float $x, float $y): ?string => HitTester::find($page->layout->items, $x, $y)?->attribute('id');
$expect('page: clipped circle', $canvas, 60, 102, [255, 0, 0]);
$check('page: hit inside the clip', $hit(60, 60) === 'circle');
$check('page: hit outside the clip', $hit(15, 15) !== 'circle');
$check('page: hit follows a transform', $hit(260, 60) === 'turned' && $hit(260, 15) !== 'turned');
$expect('page: filter in a turned box', $canvas, 260, 102, [0, 255, 255]);
$expect('page: mask covers children', $canvas, 390, 102, $white);
$expect('page: blur stays in overflow', $canvas, 508, 102, $white);
$expect('page: blur inside overflow', $canvas, 560, 102, [0, 0, 255]);
$expect('page: transparent text', $canvas, 625, 52, $white);

$wrapped = '<body style="margin:0;font:20px/20px sans-serif"><p style="margin:0;width:60px"><b id=wrapped style="color:transparent;background:linear-gradient(90deg,#f00 50%,#00f 50%)">mmmm mmmm</b></p>';
$page = new Page(new HttpClient(), 'file:///wrapped.html', $wrapped, 200, false);
$canvas = new Canvas(200, 60);
(new Painter($canvas, 0))->paint($page, 0);
$expect('inline background starts on the first line', $canvas, 40, 10, [255, 0, 0]);
$expect('inline background continues on the next line', $canvas, 5, 30, [0, 0, 255]);

exit($failures === 0 ? 0 : 1);
