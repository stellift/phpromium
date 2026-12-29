<?php

declare(strict_types=1);

use Phpromium\Css\SheetParser;
use Phpromium\Css\Stylesheet;
use Phpromium\Css\Viewport;
use Phpromium\Dom\DocumentMode;
use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Html\Serializer;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\HitTester;
use Phpromium\Layout\LayoutEngine;

require __DIR__ . '/../src/autoload.php';

Viewport::$width = 1000;
Viewport::$height = 700;
$failures = 0;
$check = static function (string $name, mixed $actual, mixed $expected) use (&$failures): void {
    $isOk = $actual === $expected;
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FALHA ', $name, $isOk ? '' : ': ' . json_encode($actual) . ' instead of ' . json_encode($expected), "\n";
};
$render = static function (string $css, string $html, array $images = []): array {
    $document = Parser::parseDocument("<!DOCTYPE html><html><body>$html</body></html>", false);
    $sheet = new Stylesheet();
    $sheet->replaceSheets([SheetParser::parse("body{margin:0;font-size:10px;line-height:20px;font-family:sans-serif}$css", '')], [], '');
    $root = $document->elements()[0];
    $sheet->apply($root);
    $layout = new LayoutEngine($images, 1000);
    $layout->run($root);

    return [$layout, $document];
};
$byId = static fn(Node $document, string $id): Node => array_find($document->descendants(), static fn(Node $node) => $node->attribute('id') === $id);
$boxes = static function (string $name, string $css, string $html, array $expected, array $images = []) use ($check, $render, $byId): void {
    [$layout, $document] = $render($css, $html, $images);
    foreach ($expected as $id => $bounds) {
        $actual = array_map(static fn(float $value) => (int) round($value), $layout->bounds($byId($document, $id)));
        $check("$name #$id", $actual, $bounds);
    }
};
$paintOrder = static function (array $items): string {
    $order = [];
    foreach ($items as $item) {
        $label = match (true) {
            $item instanceof PushEffectItem => '(',
            $item instanceof PopEffectItem => ')',
            $item instanceof TextItem => trim($item->text),
            $item instanceof RectangleItem && $item->color !== null => '#' . $item->node->attribute('id'),
            $item instanceof ImageItem => 'img',
            default => '',
        };
        if ($label !== '') {
            $order[] = $label;
        }
    }

    return implode(' ', $order);
};
$order = static function (string $name, string $css, string $html, string $expected) use ($check, $render, $paintOrder): void {
    $check($name, $paintOrder($render($css, $html)[0]->items), $expected);
};
$square = 'div{background-color:red;width:50px;height:50px}';

$order('z-index order', "$square.p{position:absolute;top:0}", '<div id=a class=p style="z-index:2"></div><div id=b class=p style="z-index:-1"></div><div id=c></div><div id=d class=p></div><div id=e class=p style="z-index:1"></div>', '#b #c #d #e #a');
$order('nested contexts stay together', "$square.p{position:relative}", '<div id=a class=p style="z-index:1"><div id=b class=p style="z-index:99"></div></div><div id=c class=p style="z-index:2"></div>', '#a #b #c');
$order('auto level lets children escape', "$square.p{position:relative}", '<div id=a class=p><div id=b class=p style="z-index:99"></div></div><div id=c class=p style="z-index:2"></div>', '#a #c #b');
$order('blocks, floats, inlines', $square, '<div id=a style="width:auto;height:auto">text<div id=f style="float:left"></div></div><div id=b></div>', '#a #b #f text');
$order('opacity groups', $square, '<div id=a style="opacity:.5"><div id=b></div></div><div id=c></div>', '#c ( #a #b )');
$order('opacity escapes nothing', "$square.p{position:absolute}", '<div style="opacity:.5" id=a><div id=b class=p style="z-index:5"></div></div><div id=c class=p style="z-index:1"></div>', '( #a #b ) #c');
$order('flex item z-index', $square, '<section style="display:flex"><div id=a style="z-index:1"></div><div id=b></div></section>', '#b #a');
$order('overflow clips once per phase', $square, '<section style="overflow-x:hidden;overflow-y:hidden;height:20px"><div id=a>x</div></section><div id=b></div>', '( #a ) #b ( x )');
$order('no clip when everything fits', $square, '<section style="overflow-x:hidden;overflow-y:hidden"><div id=a>x</div></section>', '#a x');
$order('absolute escapes a static clip', $square, '<section style="overflow-x:hidden;overflow-y:hidden;height:20px"><div id=a></div><div id=b style="position:absolute"></div></section>', '( #a ) #b');
$order('fixed leaves an outer clip', $square, '<section style="overflow-x:hidden;overflow-y:hidden;height:20px;position:relative;z-index:1"><div id=a></div><div id=b style="position:fixed;top:0"></div></section>', '( #a ) ( #b )');

$boxes('insets', '#o{position:relative;width:400px;height:300px}#o div{position:absolute}', '<div id=o><div id=a style="right:10px;bottom:20px;width:50px;height:30px"></div><div id=b style="top:10%;left:25%;width:50%;height:50%"></div><div id=c style="top:10px;right:20px;bottom:30px;left:40px"></div><div id=d style="top:0;right:0;bottom:0;left:0;margin-top:auto;margin-right:auto;margin-bottom:auto;margin-left:auto;width:100px;height:100px"></div></div>', [
    'a' => [340, 250, 50, 30],
    'b' => [100, 30, 200, 150],
    'c' => [40, 10, 340, 260],
    'd' => [150, 100, 100, 100],
]);
$boxes('containing block with automatic height', '', '<div style="position:relative;width:200px"><div style="height:120px"></div><div id=a style="position:absolute;bottom:0;right:0;width:10px;height:10px"></div></div>', ['a' => [190, 110, 10, 10]]);
$boxes('containing block padding box', '', '<div style="position:relative;width:100px;height:100px;padding-left:20px;padding-top:20px;border-left-width:5px;border-left-style:solid"><div id=a style="position:absolute;left:0;top:0;width:100%;height:100%"></div></div>', ['a' => [5, 0, 120, 120]]);
$boxes('fixed bottom', '', '<div style="height:2000px"></div><div id=a style="position:fixed;bottom:0;left:0;right:0;height:40px"></div>', ['a' => [0, 660, 1000, 40]]);
$boxes('frames', '', '<iframe id=a style="display:block">text</iframe><iframe id=b frameborder=0 width="50%" height=40 style="display:block"></iframe><div style="display:flex"><iframe id=c height=20></iframe></div>', ['a' => [0, 0, 304, 154], 'b' => [0, 154, 500, 40], 'c' => [0, 194, 304, 24]]);
$boxes('canvases and videos', 'canvas,video{display:block}', '<canvas id=a>text</canvas><canvas id=b width=120 height=60 style="border:3px solid"></canvas><canvas id=c width=100 height=50 style="width:200px"></canvas><video id=d width=160 height=90><p>text</p></video><video id=e style="width:320px;aspect-ratio:16/9"></video>', ['a' => [0, 0, 300, 150], 'b' => [0, 150, 126, 66], 'c' => [0, 216, 200, 100], 'd' => [0, 316, 160, 90], 'e' => [0, 406, 320, 180]]);
$boxes('static position', '', '<div style="height:30px"></div><div id=a style="position:absolute;width:10px;height:10px"></div><div id=b>x</div>', ['a' => [0, 30, 10, 10], 'b' => [0, 30, 1000, 20]]);
$boxes('relative offset', '', '<div style="height:100px"><div id=a style="position:relative;top:10%;left:5px;height:20px"></div></div>', ['a' => [5, 10, 1000, 20]]);
$boxes('transform bounds', '', '<div id=a style="width:100px;height:50px;transform:translate(-50%,10px) scale(2)"></div><div id=b style="width:100px;height:50px;transform:rotate(90deg)"></div>', ['a' => [-100, -15, 200, 100], 'b' => [25, 25, 50, 100]]);

$boxes('percentage chain', 'html,body{height:100%}', '<div id=a style="height:50%"><div id=b style="height:50%"></div></div><div id=c style="height:10vh"></div><div><div id=d style="height:50%">x</div></div>', ['a' => [0, 0, 1000, 350], 'b' => [0, 0, 1000, 175], 'c' => [0, 350, 1000, 70], 'd' => [0, 420, 1000, 20]]);
$boxes('limits and box-sizing', '', '<div id=a style="height:100px;max-height:50px"></div><div id=b style="min-height:30px"></div><div id=c style="box-sizing:border-box;width:100px;height:40px;padding-left:10px;padding-top:10px"><div id=d style="height:100%"></div></div>', ['a' => [0, 0, 1000, 50], 'b' => [0, 50, 1000, 30], 'c' => [0, 80, 100, 40], 'd' => [10, 90, 90, 30]]);
$boxes('aspect-ratio', '', '<div id=a style="width:320px;aspect-ratio:16/9"><div id=b style="height:100%"></div></div><div id=c style="width:320px;padding-top:56.25%;height:0"></div>', ['a' => [0, 0, 320, 180], 'b' => [0, 0, 320, 180], 'c' => [0, 180, 320, 563]]);
$boxes('margin collapsing', '', '<div id=a style="margin-top:20px"><div id=b style="margin-top:30px;margin-bottom:10px;height:10px"></div></div><div id=c style="margin-top:15px;height:5px"></div><div style="margin-top:50px"></div><div id=d style="margin-top:-10px;height:5px"></div>', ['a' => [0, 30, 1000, 10], 'b' => [0, 30, 1000, 10], 'c' => [0, 55, 1000, 5], 'd' => [0, 100, 1000, 5]]);
$boxes('floats', '', '<div style="width:200px"><div id=a style="float:left;width:50px;height:30px"></div><div id=b style="float:right;width:50px;height:50px"></div><div id=c style="overflow-x:hidden;overflow-y:hidden;height:10px"></div><div id=d style="clear:both;height:10px"></div></div>', ['a' => [0, 0, 50, 30], 'b' => [150, 0, 50, 50], 'c' => [50, 0, 100, 10], 'd' => [0, 50, 200, 10]]);

$flex = '.f{display:flex}.f>*{height:20px}';
$boxes('flex grow', $flex, '<div class=f style="width:400px;column-gap:10px"><div id=a style="width:90px"></div><div id=b style="flex-grow:1;flex-basis:0px"></div><div id=c style="flex-grow:2;flex-basis:0px"></div></div>', ['a' => [0, 0, 90, 20], 'b' => [100, 0, 97, 20], 'c' => [207, 0, 193, 20]]);
$boxes('flex shrink', $flex, '<div class=f style="width:300px"><div id=a style="width:300px"></div><div id=b style="width:300px;flex-shrink:2"></div><div id=c style="width:50px;flex-shrink:0"></div></div>', ['a' => [0, 0, 183, 20], 'b' => [183, 0, 67, 20], 'c' => [250, 0, 50, 20]]);
$boxes('flex max freezes', $flex, '<div class=f style="width:300px"><div id=a style="flex-grow:1;max-width:50px"></div><div id=b style="flex-grow:1"></div></div>', ['a' => [0, 0, 50, 20], 'b' => [50, 0, 250, 20]]);
$boxes('flex content minimum', $flex, '<div class=f style="width:100px"><div id=a style="flex-grow:1;flex-basis:0px"><div style="width:80px"></div></div><div id=b style="flex-grow:1;flex-basis:0px"></div></div><div class=f style="width:100px"><div id=c style="flex-grow:1;flex-basis:0px;min-width:0"><div style="width:80px"></div></div><div id=d style="flex-grow:1;flex-basis:0px"></div></div>', ['a' => [0, 0, 80, 20], 'b' => [80, 0, 20, 20], 'c' => [0, 20, 50, 20], 'd' => [50, 20, 50, 20]]);
$boxes('flex alignment', $flex, '<div class=f style="width:300px;height:100px;justify-content:space-between;align-items:center"><div id=a style="width:50px"></div><div id=b style="width:50px;align-self:flex-end"></div><div id=c style="width:50px;height:auto;align-self:stretch"></div></div>', ['a' => [0, 40, 50, 20], 'b' => [125, 80, 50, 20], 'c' => [250, 0, 50, 100]]);
$boxes('flex automatic margins', $flex, '<div class=f style="width:300px;height:100px"><div id=a style="width:50px"></div><div id=b style="width:50px;margin-left:auto;margin-top:auto"></div></div>', ['a' => [0, 0, 50, 20], 'b' => [250, 80, 50, 20]]);
$boxes('flex order and reverse', $flex, '<div class=f style="width:300px;flex-direction:row-reverse"><div id=a style="width:50px"></div><div id=b style="width:60px;order:-1"></div></div>', ['a' => [190, 0, 50, 20], 'b' => [240, 0, 60, 20]]);
$boxes('flex wrap', $flex, '<div id=w class=f style="width:200px;flex-wrap:wrap;row-gap:5px;column-gap:10px"><div id=a style="width:100px"></div><div id=b style="width:90px"></div><div id=c style="width:80px"></div></div><div class=f style="width:100px;height:100px;flex-wrap:wrap;align-content:center"><div id=d style="width:80px"></div><div id=e style="width:80px"></div></div>', ['w' => [0, 0, 200, 45], 'a' => [0, 0, 100, 20], 'b' => [110, 0, 90, 20], 'c' => [0, 25, 80, 20], 'd' => [0, 75, 80, 20], 'e' => [0, 95, 80, 20]]);
$boxes('flex column', '', '<div style="display:flex;flex-direction:column;height:300px;width:200px"><div id=a style="height:50px"></div><div id=b style="flex-grow:1"><div id=c style="height:100%"></div></div><div id=d style="height:30px;align-self:center;width:40px"></div></div>', ['a' => [0, 0, 200, 50], 'b' => [0, 50, 200, 220], 'c' => [0, 50, 200, 220], 'd' => [80, 270, 40, 30]]);
$boxes('flex column shrink and scroll', '', '<div style="display:flex;flex-direction:column;height:100px"><div id=a style="height:40px;flex-shrink:0"></div><div id=b style="flex-grow:1;flex-basis:0px;overflow-y:auto"><div style="height:500px"></div></div></div><div style="display:flex;flex-direction:column;min-height:200px"><div id=c style="margin-top:auto;height:10px"></div></div>', ['a' => [0, 0, 1000, 40], 'b' => [0, 40, 1000, 60], 'c' => [0, 290, 1000, 10]]);
$boxes('nested flex stretch', '', '<div style="display:flex"><div style="height:90px;width:10px"></div><div style="display:flex;width:100px"><div style="display:flex;flex-direction:column;width:50px"><div id=a style="flex-grow:1"></div><div id=b style="height:20px"></div></div></div></div>', ['a' => [10, 0, 50, 70], 'b' => [10, 70, 50, 20]]);
$boxes('flex baseline', '', '<div style="display:flex;align-items:baseline"><div id=a style="line-height:40px">x</div><div id=b style="line-height:20px">x</div></div>', ['b' => [5, 10, 5, 20]]);
$boxes('flex absolute child', '', '<div style="display:flex;width:200px;height:100px;justify-content:center;align-items:center;position:relative"><div id=a style="position:absolute;width:20px;height:20px"></div></div>', ['a' => [90, 40, 20, 20]]);

$grid = '.g{display:grid;width:400px}.i{height:20px}';
$boxes('grid tracks', $grid, '<div class=g style="grid-template-columns:100px 1fr 2fr;column-gap:10px;row-gap:5px"><div class=i id=a></div><div class=i id=b></div><div class=i id=c></div><div class=i id=d></div></div>', ['a' => [0, 0, 100, 20], 'b' => [110, 0, 93, 20], 'c' => [213, 0, 187, 20], 'd' => [0, 25, 100, 20]]);
$boxes('grid auto-fill and auto-fit', $grid, '<div class=g style="grid-template-columns:repeat(auto-fill,minmax(90px,1fr))"><div class=i id=a></div></div><div class=g style="grid-template-columns:repeat(auto-fit,minmax(90px,1fr))"><div class=i id=b></div><div class=i id=c></div></div>', ['a' => [0, 0, 100, 20], 'b' => [0, 20, 200, 20], 'c' => [200, 20, 200, 20]]);
$boxes('grid automatic and minmax', $grid, '<div class=g style="grid-template-columns:auto minmax(50px,100px) max-content"><div class=i id=a></div><div class=i id=b></div><div class=i id=c><div style="width:70px"></div></div></div>', ['a' => [0, 0, 230, 20], 'b' => [230, 0, 100, 20], 'c' => [330, 0, 70, 20]]);
$boxes('grid lines', $grid, '<div class=g style="grid-template-columns:[start] 100px [mid] 100px [end] 200px;grid-template-rows:30px 40px"><div id=a style="grid-column-start:mid;grid-column-end:-1;grid-row-start:2"></div><div id=b style="grid-column-start:1;grid-column-end:span 2"></div><div id=c style="grid-column-start:start;grid-column-end:end;grid-row-start:3" class=i></div></div>', ['a' => [100, 30, 300, 40], 'b' => [0, 0, 200, 30], 'c' => [0, 70, 200, 20]]);
$boxes('grid areas', $grid, '<div class=g style="height:200px;grid-template-areas:\'h h\' \'s m\';grid-template-columns:100px 1fr;grid-template-rows:50px 1fr"><div id=m style="grid-row-start:m;grid-row-end:m;grid-column-start:m;grid-column-end:m"></div><div id=h style="grid-row-start:h;grid-row-end:h;grid-column-start:h;grid-column-end:h"></div></div>', ['m' => [100, 50, 300, 150], 'h' => [0, 0, 400, 50]]);
$dense = '<div class=i id=a style="grid-column-end:span 2"></div><div class=i id=b style="grid-column-end:span 2"></div><div class=i id=c></div></div>';
$boxes('grid sparse', $grid, "<div class=g style=\"grid-template-columns:repeat(3,100px)\">$dense", ['b' => [0, 20, 200, 20], 'c' => [200, 20, 100, 20]]);
$boxes('grid dense', $grid, "<div class=g style=\"grid-template-columns:repeat(3,100px);grid-auto-flow:dense\">$dense", ['b' => [0, 20, 200, 20], 'c' => [200, 0, 100, 20]]);
$boxes('grid alignment', $grid, '<div class=g style="height:100px;grid-template-columns:100px;justify-content:center;align-content:center;justify-items:end;grid-auto-rows:40px;align-items:center"><div class=i id=a style="width:30px"></div></div>', ['a' => [220, 40, 30, 20]]);

$boxes('inline-block and vertical-align', '.b{display:inline-block;width:20px}', '<div id=l><span class=b id=a style="height:60px;vertical-align:top"></span><span class=b id=b style="height:20px;vertical-align:bottom"></span><span class=b id=c style="height:20px;vertical-align:top"></span></div>', ['l' => [0, 0, 1000, 60], 'a' => [0, 0, 20, 60], 'b' => [20, 40, 20, 20], 'c' => [40, 0, 20, 20]]);
$boxes('display contents', '', '<div style="display:flex"><div style="display:contents"><div id=a style="width:50px;height:10px"></div><div id=b style="width:50px;height:10px"></div></div></div>', ['a' => [0, 0, 50, 10], 'b' => [50, 0, 50, 10]]);
$boxes('block inside inline', '', '<span id=s><div id=a style="height:30px"></div></span>', ['s' => [0, 0, 1000, 30], 'a' => [0, 0, 1000, 30]]);
$boxes('table centering', '', '<div style="display:table;width:200px;height:100px"><div style="display:table-cell;vertical-align:middle"><div id=a style="height:20px"></div></div></div>', ['a' => [0, 40, 200, 20]]);
$boxes('image sizes', 'img{width:100%;height:auto}', '<div style="width:80px"><img id=a src=x></div><img id=b src=x style="width:auto;height:20px"><img id=c src=x style="width:auto;max-height:10px">', ['a' => [0, 0, 80, 40], 'b' => [0, 47, 40, 20], 'c' => [40, 57, 20, 10]], ['x' => ['w' => 200, 'h' => 100]]);

$texts = static fn(LayoutEngine $layout): array => array_values(array_map(static fn(TextItem $item) => trim($item->text), array_filter($layout->items, static fn($item) => $item instanceof TextItem)));
$lines = static function (string $name, string $css, string $html, array $expected) use ($check, $render, $texts): void {
    $check($name, $texts($render($css, $html)[0]), $expected);
};
$lines('wrapping keeps words together', '', '<div style="width:60px">aaaa bbbb cc<b>cc</b></div>', ['aaaa bbbb', 'cc', 'cc']);
$lines('nowrap', '', '<div style="width:20px;white-space:nowrap">aaaa bbbb</div>', ['aaaa bbbb']);
$lines('pre-line', '', "<div style=\"white-space:pre-line\">a  b\nc</div>", ['a b', 'c']);
$lines('pre-wrap', '', "<div style=\"white-space:pre-wrap\">a  b\nc</div>", ['a  b', 'c']);
$lines('break-word', '', '<div style="width:30px;overflow-wrap:break-word">0000000000</div>', ['00000', '00000']);
$length = static fn(string $text): int => count(preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY));
$ellipsis = $texts($render('', '<div style="width:60px;overflow-x:hidden;overflow-y:hidden;text-overflow:ellipsis;white-space:nowrap">000000000000000000</div>')[0]);
$check('ellipsis', str_ends_with($ellipsis[0], '…') && $length($ellipsis[0]) < 12, true);
[$layout, $document] = $render('', '<div id=a style="width:60px;overflow-x:hidden;overflow-y:hidden;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2">aaaa bbbb cccc dddd eeee ffff gggg</div>');
$check('line-clamp height', $layout->bounds($byId($document, 'a'))[3], 40.0);
$check('line-clamp text', [count($texts($layout)), str_ends_with($texts($layout)[1], '…')], [2, true]);

[$layout, $document] = $render('', '<div id=s style="height:100px;overflow-y:auto"><div id=h style="position:sticky;top:0;height:10px"></div><div style="height:290px"></div><a id=l style="display:block;height:50px"></a></div><div id=o style="height:1000px"></div><div id=f style="position:fixed;top:0;right:0;width:50px;height:50px;z-index:3"></div><div id=n style="position:fixed;top:0;left:0;width:50px;height:50px;z-index:4;pointer-events:none"></div>');
$scroller = $byId($document, 's');
$find = static fn(float $x, float $y, float $scroll = 0.0): ?string => HitTester::find($layout->items, $x, $y + $scroll, $scroll)?->attribute('id');
$check('scroll size', $layout->scrollSize($scroller), [1000.0, 350.0]);
$check('hit clipped content', $find(200, 320), 'o');
$check('hit fixed after scrolling', $find(980, 20, 300), 'f');
$check('pointer-events none', $find(10, 5), 'h');
$check('wheel picks the inner scroller', $layout->scrollInnermost($byId($document, 'h'), 0, 1000)?->attribute('id'), 's');
$check('inner scroll is limited', $scroller->scrollY, 250.0);
$check('hit scrolled content', $find(200, 70), 'l');
$check('bounds follow the inner scroll', $layout->bounds($byId($document, 'l')), [0.0, 50.0, 1000.0, 50.0]);
$check('sticky inside a scroller', $layout->bounds($byId($document, 'h'))[1], 0.0);
$check('wheel leaves a finished scroller', $layout->scrollInnermost($byId($document, 'h'), 0, 10), null);
$check('fixed bounds follow the page', $layout->bounds($byId($document, 'f'), 300)[1], 300.0);
[$layout, $document] = $render('', '<div style="height:100px"></div><div style="height:500px"><div id=t style="position:sticky;top:10px;height:50px;background-color:red"></div></div>');
$push = array_find($layout->items, static fn($item) => $item instanceof PushEffectItem);
$check('sticky effect', $push->sticky, ['limit' => 550.0, 'top' => 10.0]);
$check('sticky bounds', [$layout->bounds($byId($document, 't'), 300)[1], $layout->bounds($byId($document, 't'), 5000)[1]], [310.0, 550.0]);

$boxes('inline content clears a float at a fractional height', '', '<div style="padding-top:.7px"><div style="float:left;width:900px;height:33.3px"></div><div style="padding-top:1.1px"><span id=a style="display:inline-block;width:300px;height:10px"></span></div></div>', ['a' => [0, 37, 300, 10]]);
$boxes('absolute child in its grid area', '', '<div id=a style="display:grid;position:relative;width:600px;height:100px;grid-template-columns:100px 200px 300px"><div id=b style="position:absolute;grid-column:2/3;left:0;right:0;height:20px"></div><div id=c style="position:absolute;grid-column:2;grid-row:1;width:100%;height:50%"></div></div>', ['a' => [0, 0, 600, 100], 'b' => [100, 0, 200, 20], 'c' => [100, 0, 500, 50]]);
$boxes('absolute child with auto lines uses the padding edge', '', '<div id=a style="display:grid;position:relative;width:600px;padding:10px 20px;border:5px solid;grid-template-columns:100px 200px;grid-template-rows:40px 60px;gap:10px"><div id=b style="position:absolute;grid-column:auto/2;grid-row:2;inset:0"></div><div id=c style="position:absolute;grid-column:2/auto;top:0;right:0;width:30px;height:9px"></div><div id=d style="position:absolute;grid-column:9/12;inset:0"></div></div>', ['a' => [0, 0, 650, 140], 'b' => [5, 65, 120, 70], 'c' => [615, 5, 30, 9], 'd' => [5, 5, 640, 130]]);
$boxes('absolute child aligned in its grid area', '', '<div id=a style="display:grid;position:relative;width:600px;grid-template-columns:100px 200px;grid-template-rows:90px;align-items:center;justify-items:end"><div id=b style="position:absolute;grid-area:1/2/2/3;width:50px;height:30px"></div><div id=c style="position:absolute;grid-area:1/1/2/2;width:40px;height:10px;place-self:end center"></div></div>', ['a' => [0, 0, 600, 90], 'b' => [250, 30, 50, 30], 'c' => [30, 80, 40, 10]]);
$boxes('subgrid columns', '', '<div id=a style="display:grid;width:600px;grid-template-columns:100px 200px 300px"><div id=b style="grid-column:1/4;display:grid;grid-template-columns:subgrid"><div id=c style="height:20px"></div><div id=d style="height:20px"></div><div id=e style="height:20px"></div></div></div>', ['a' => [0, 0, 600, 20], 'b' => [0, 0, 600, 20], 'c' => [0, 0, 100, 20], 'd' => [100, 0, 200, 20], 'e' => [300, 0, 300, 20]]);
$boxes('subgrid contributes to parent columns', '', '<div id=a style="display:grid;width:600px;grid-template-columns:auto auto 1fr;column-gap:10px"><div id=b style="grid-column:1/-1;display:grid;grid-template-columns:subgrid"><div id=c style="width:70px;height:20px"></div><div id=d style="width:120px;height:20px"></div><div id=e style="height:20px"></div></div><div id=f style="height:10px"></div><div id=g style="height:10px"></div></div>', ['a' => [0, 0, 600, 30], 'b' => [0, 0, 600, 20], 'c' => [0, 0, 70, 20], 'd' => [80, 0, 120, 20], 'e' => [210, 0, 390, 20], 'f' => [0, 20, 70, 10], 'g' => [80, 20, 120, 10]]);
$boxes('subgrid with edges and a wider gap', '', '<div id=a style="display:grid;width:600px;grid-template-columns:auto auto auto;column-gap:10px;justify-content:start"><div id=b style="grid-column:1/-1;display:grid;grid-template-columns:subgrid;column-gap:30px;padding:0 8px;border:2px solid"><div id=c style="width:70px;height:20px"></div><div id=d style="width:50px;height:20px"></div><div id=e style="width:60px;height:20px"></div></div></div>', ['a' => [0, 0, 600, 24], 'b' => [0, 0, 260, 24], 'c' => [10, 2, 70, 20], 'd' => [110, 2, 50, 20], 'e' => [190, 2, 60, 20]]);
$boxes('subgrid rows', '', '<div id=a style="display:grid;width:600px;grid-template-columns:1fr 1fr;grid-template-rows:auto auto auto;gap:10px"><div id=b style="grid-row:1/4;display:grid;grid-template-rows:subgrid"><div id=c style="height:30px"></div><div id=d style="height:50px"></div><div id=e style="height:20px"></div></div><div id=f style="grid-row:1/4;display:grid;grid-template-rows:subgrid;row-gap:4px"><div id=g style="height:40px"></div><div id=h style="height:10px"></div><div id=i style="height:60px"></div></div></div>', ['a' => [0, 0, 600, 164], 'b' => [0, 0, 295, 164], 'c' => [0, 0, 295, 30], 'd' => [0, 47, 295, 50], 'e' => [0, 107, 295, 20], 'f' => [305, 0, 295, 164], 'g' => [305, 0, 295, 40], 'h' => [305, 44, 295, 10], 'i' => [305, 104, 295, 60]]);
$boxes('subgrid on both axes', '', '<div id=a style="display:grid;width:600px;grid-template-columns:100px auto 1fr;grid-template-rows:auto 40px;gap:5px"><div id=b style="grid-area:1/2/3/4;display:grid;grid-template-columns:subgrid;grid-template-rows:subgrid"><div id=c style="width:90px;height:25px"></div><div id=d></div><div id=e style="grid-area:2/2;justify-self:end;width:30px"></div></div></div>', ['a' => [0, 0, 600, 70], 'b' => [105, 0, 495, 70], 'c' => [105, 0, 90, 25], 'd' => [200, 0, 400, 25], 'e' => [570, 30, 30, 40]]);
$boxes('nested subgrid', '', '<div id=a style="display:grid;width:600px;grid-template-columns:auto auto auto;justify-content:start"><div id=b style="grid-column:1/4;display:grid;grid-template-columns:subgrid;padding-left:6px"><div id=c style="grid-column:2/4;display:grid;grid-template-columns:subgrid"><div id=d style="width:80px;height:10px"></div><div id=e style="width:44px;height:10px"></div></div><div id=f style="width:33px;height:12px"></div></div></div>', ['a' => [0, 0, 600, 22], 'b' => [0, 0, 163, 22], 'c' => [39, 0, 124, 10], 'd' => [39, 0, 80, 10], 'e' => [119, 0, 44, 10], 'f' => [6, 10, 33, 12]]);
$boxes('wrap-reverse alignment', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;width:200px;height:200px"><div id=b style="width:120px;height:30px;align-self:flex-start"></div><div id=c style="width:60px;height:50px;align-self:flex-end"></div><div id=d style="width:120px;height:20px;align-self:center"></div><div id=e style="width:40px"></div><div id=f style="width:20px;height:60px"></div></div>', ['a' => [0, 0, 200, 200], 'b' => [0, 170, 120, 30], 'c' => [120, 105, 60, 50], 'd' => [0, 43, 120, 20], 'e' => [120, 0, 40, 105], 'f' => [160, 45, 20, 60]]);
$boxes('wrap-reverse align-content', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;align-content:flex-start;gap:6px;width:200px;height:200px"><div id=b style="width:120px;height:30px"></div><div id=c style="width:120px;height:40px"></div><div id=d style="width:120px;height:20px"></div></div>', ['a' => [0, 0, 200, 200], 'b' => [0, 170, 120, 30], 'c' => [0, 124, 120, 40], 'd' => [0, 98, 120, 20]]);
$boxes('wrap-reverse space-between', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;align-content:space-between;align-items:flex-end;width:200px;height:200px"><div id=b style="width:120px;height:30px"></div><div id=c style="width:50px;height:60px"></div><div id=d style="width:120px;height:20px"></div></div>', ['a' => [0, 0, 200, 200], 'b' => [0, 140, 120, 30], 'c' => [120, 140, 50, 60], 'd' => [0, 0, 120, 20]]);
$boxes('wrap-reverse physical keywords', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;align-content:start;align-items:end;width:200px;height:200px"><div id=b style="width:120px;height:30px"></div><div id=c style="width:50px;height:60px"></div><div id=d style="width:120px;height:20px"></div></div>', ['a' => [0, 0, 200, 200], 'b' => [0, 50, 120, 30], 'c' => [120, 20, 50, 60], 'd' => [0, 0, 120, 20]]);
$boxes('wrap-reverse on one line', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;align-items:flex-start;width:200px;height:90px;align-content:center"><div id=b style="width:20px;height:30px"></div><div id=c style="width:20px;height:50px"></div><div id=d style="width:20px;height:10px;margin:auto 0 0"></div></div>', ['a' => [0, 0, 200, 90], 'b' => [0, 40, 20, 30], 'c' => [20, 20, 20, 50], 'd' => [40, 60, 20, 10]]);
$boxes('wrap-reverse column', '', '<div id=a style="display:flex;flex-flow:column wrap-reverse;align-content:flex-start;width:200px;height:100px"><div id=b style="width:30px;height:60px"></div><div id=c style="width:50px;height:60px"></div><div id=d style="width:20px;height:30px;align-self:flex-start"></div></div>', ['a' => [0, 0, 200, 100], 'b' => [170, 0, 30, 60], 'c' => [120, 0, 50, 60], 'd' => [150, 60, 20, 30]]);
$boxes('wrap-reverse static position', '', '<div id=a style="display:flex;flex-wrap:wrap-reverse;position:relative;width:200px;height:90px"><div id=b style="position:absolute;width:20px;height:30px"></div><div id=c style="position:absolute;width:20px;height:30px;align-self:flex-end"></div></div>', ['a' => [0, 0, 200, 90], 'b' => [0, 60, 20, 30], 'c' => [0, 0, 20, 30]]);
$boxes('column wrap intrinsic width', '', '<div id=a style="display:flex;width:600px"><div id=b style="display:flex;flex-flow:column wrap;column-gap:8px;height:100px"><div id=c style="width:40px;height:60px"></div><div id=d style="width:70px;height:60px"></div><div id=e style="width:20px;height:30px"></div></div><div id=f style="width:10px"></div></div>', ['a' => [0, 0, 600, 100], 'b' => [0, 0, 118, 100], 'c' => [0, 0, 40, 60], 'd' => [48, 0, 70, 60], 'e' => [48, 60, 20, 30], 'f' => [118, 0, 10, 100]]);
$boxes('leading implicit tracks', '', '<div id=a style="display:grid;width:600px;grid-template-columns:100px 100px;grid-template-rows:20px;grid-auto-columns:30px;grid-auto-rows:15px"><div id=b style="grid-column:-5/-3;grid-row:1"></div><div id=c style="grid-row:-4"></div><div id=d></div></div>', ['a' => [0, 0, 600, 50], 'b' => [0, 30, 60, 20], 'c' => [0, 0, 30, 15], 'd' => [30, 0, 30, 15]]);
$boxes('span past the first line', '', '<div id=a style="display:grid;width:600px;gap:10px"><div id=b style="grid-row:span 3/-2;width:80px"></div></div>', ['a' => [0, 0, 600, 20], 'b' => [0, 0, 80, 20]]);
$boxes('auto-fill rows with a minimum height', '', '<div id=a style="display:grid;width:300px;min-height:200px;grid-template-rows:repeat(auto-fill,50px);grid-auto-flow:column;grid-auto-columns:40px;gap:10px"><div id=b></div><div id=c></div><div id=d></div><div id=e></div><div id=f></div></div>', ['a' => [0, 0, 300, 230], 'b' => [0, 0, 40, 50], 'c' => [0, 60, 40, 50], 'd' => [0, 120, 40, 50], 'e' => [0, 180, 40, 50], 'f' => [50, 0, 40, 50]]);
$boxes('auto-fit collapses gaps', '', '<div id=a style="display:grid;width:600px;grid-template-columns:repeat(auto-fit,100px);gap:10px;justify-content:center"><div id=b style="height:20px"></div><div id=c style="height:20px"></div></div>', ['a' => [0, 0, 600, 20], 'b' => [195, 0, 100, 20], 'c' => [305, 0, 100, 20]]);
$boxes('fr rows with a maximum height', '', '<div id=a style="display:grid;width:300px;max-height:120px;grid-template-rows:1fr 2fr"><div id=b style="min-height:0"><div id=c style="height:90px"></div></div><div id=d style="min-height:0"><div id=e style="height:90px"></div></div></div>', ['a' => [0, 0, 300, 120], 'b' => [0, 0, 300, 40], 'c' => [0, 0, 300, 90], 'd' => [0, 40, 300, 80], 'e' => [0, 40, 300, 90]]);
$boxes('fr rows with a minimum height', '', '<div id=a style="display:grid;width:300px;min-height:180px;grid-template-rows:1fr 2fr auto"><div id=b></div><div id=c></div><div id=d style="height:30px"></div></div>', ['a' => [0, 0, 300, 180], 'b' => [0, 0, 300, 50], 'c' => [0, 50, 300, 100], 'd' => [0, 150, 300, 30]]);
$boxes('fr sum below one', '', '<div id=a style="display:grid;width:500px;grid-template-columns:.2fr .3fr"><div id=b style="height:20px"></div><div id=c style="height:20px"></div></div>', ['a' => [0, 0, 500, 20], 'b' => [0, 0, 100, 20], 'c' => [100, 0, 150, 20]]);
$boxes('spanning items grow intrinsic tracks', '', '<div id=a style="display:grid;width:600px;justify-content:start;grid-template-columns:min-content max-content auto"><div id=b style="grid-column:span 2;width:200px;height:10px"></div><div id=c style="height:10px;width:50px"></div><div id=d style="height:10px;width:40px"></div><div id=e style="grid-column:span 2;width:300px;height:10px"></div></div>', ['a' => [0, 0, 600, 20], 'b' => [0, 0, 200, 10], 'c' => [290, 0, 50, 10], 'd' => [0, 10, 40, 10], 'e' => [40, 10, 300, 10]]);
$boxes('fit-content and minmax tracks', '', '<div id=a style="display:grid;width:600px;grid-template-columns:fit-content(80px) minmax(50px,1fr) minmax(auto,120px) minmax(min-content,2fr)"><div id=b><div id=c style="width:140px;height:10px"></div></div><div id=d style="height:10px"></div><div id=e style="height:10px"></div><div id=f style="height:10px"></div></div>', ['a' => [0, 0, 600, 10], 'b' => [0, 0, 140, 10], 'c' => [0, 0, 140, 10], 'd' => [140, 0, 113, 10], 'e' => [253, 0, 120, 10], 'f' => [373, 0, 227, 10]]);
$boxes('percent rows and gaps in an auto height', '', '<div id=a style="display:grid;width:300px;grid-template-rows:50% 20px;row-gap:10%"><div id=b style="height:60px"></div><div id=c></div></div>', ['a' => [0, 0, 300, 80], 'b' => [0, 0, 300, 60], 'c' => [0, 48, 300, 20]]);
$boxes('dense placement with spans', '', '<div id=a style="display:grid;width:400px;grid-template-columns:repeat(4,1fr);grid-auto-rows:20px;grid-auto-flow:dense"><div id=b style="grid-column:span 3"></div><div id=c style="grid-column:span 2"></div><div id=d></div><div id=e style="grid-row:span 2"></div><div id=f style="grid-column:2/span 2"></div></div>', ['a' => [0, 0, 400, 80], 'b' => [0, 0, 300, 20], 'c' => [0, 20, 200, 20], 'd' => [300, 0, 100, 20], 'e' => [200, 20, 100, 40], 'f' => [100, 60, 200, 20]]);
$boxes('order and auto margins in a grid', '', '<div id=a style="display:grid;width:300px;grid-template-columns:1fr 1fr;grid-auto-rows:50px"><div id=b style="order:2;width:40px;height:20px;margin:auto"></div><div id=c style="order:1;width:40px;height:20px;margin-left:auto"></div><div id=d style="order:-1;margin:5px"></div></div>', ['a' => [0, 0, 300, 100], 'b' => [55, 65, 40, 20], 'c' => [260, 0, 40, 20], 'd' => [5, 5, 140, 40]]);
$boxes('grid content distribution', '', '<div id=a style="display:grid;width:300px;height:200px;grid-template-columns:50px 50px;grid-template-rows:30px 30px;gap:10px;justify-content:space-evenly;align-content:space-between"><div id=b></div><div id=c></div><div id=d></div><div id=e style="place-self:end;width:10px;height:10px"></div></div>', ['a' => [0, 0, 300, 200], 'b' => [63, 0, 50, 30], 'c' => [187, 0, 50, 30], 'd' => [63, 170, 50, 30], 'e' => [227, 190, 10, 10]]);
$boxes('minimum size with a zero flex basis', '', '<div id=a style="display:flex;width:max-content"><div id=b style="width:75px;height:10px"></div><div id=c style="flex-basis:0;width:130px;min-width:5px"><div id=d style="width:75px;height:10px"></div></div></div>', ['a' => [0, 0, 80, 10], 'b' => [0, 0, 75, 10], 'c' => [75, 0, 5, 10], 'd' => [75, 0, 75, 10]]);
$boxes('percent minimum with a zero flex basis', '', '<div id=a style="display:flex;width:max-content"><div id=b style="width:75px;flex-shrink:0;height:10px"></div><div id=c style="flex-basis:0;width:130px;min-width:30%"><div id=d style="width:75px;height:10px"></div></div></div>', ['a' => [0, 0, 75, 10], 'b' => [0, 0, 75, 10], 'c' => [75, 0, 23, 10], 'd' => [75, 0, 75, 10]]);
$boxes('shrinking by inner base size', '', '<div id=a style="display:flex;width:200px"><div id=b style="width:200px;box-sizing:border-box;padding:0 40px;height:10px"></div><div id=c style="width:100px;height:10px;flex-shrink:2"></div><div id=d style="width:60px;height:10px;min-width:55px"></div></div>', ['a' => [0, 0, 200, 10], 'b' => [0, 0, 142, 10], 'c' => [142, 0, 3, 10], 'd' => [145, 0, 55, 10]]);
$boxes('growing with a maximum', '', '<div id=a style="display:flex;width:600px;gap:10px"><div id=b style="flex:1;max-width:80px;height:10px"></div><div id=c style="flex:2;height:10px"></div><div id=d style="flex:.5 0 30px;height:10px"></div></div>', ['a' => [0, 0, 600, 10], 'b' => [0, 0, 80, 10], 'c' => [90, 0, 376, 10], 'd' => [476, 0, 124, 10]]);
$boxes('flex column with auto margins', '', '<div id=a style="display:flex;flex-direction:column;width:200px;height:200px"><div id=b style="height:20px;margin:auto 0 0 auto;width:30px"></div><div id=c style="height:20px"></div><div id=d style="order:-1;height:30px;align-self:center;width:50%"></div></div>', ['a' => [0, 0, 200, 200], 'b' => [170, 160, 30, 20], 'c' => [0, 180, 200, 20], 'd' => [50, 0, 100, 30]]);
$boxes('percent height in a stretched item', '', '<div id=a style="display:flex;width:300px"><div id=b style="width:50px;height:80px"></div><div id=c style="flex:1"><div id=d style="height:50%"></div></div></div>', ['a' => [0, 0, 300, 80], 'b' => [0, 0, 50, 80], 'c' => [50, 0, 250, 80], 'd' => [50, 0, 250, 40]]);
$boxes('percent gap in a stretched nested column', '', '<div id=a style="display:flex;width:300px;height:200px"><div id=b style="display:flex;flex-direction:column;flex:1"><div id=c style="display:flex;flex-direction:column;flex-grow:1;gap:5%"><div id=d style="height:20px"></div><div id=e style="height:20px"></div></div></div></div>', ['a' => [0, 0, 300, 200], 'b' => [0, 0, 300, 200], 'c' => [0, 0, 300, 200], 'd' => [0, 0, 300, 20], 'e' => [0, 30, 300, 20]]);
$boxes('aligned between both insets', '', '<div id=a style="position:relative;display:flex;width:300px;height:100px"><div id=b style="position:absolute;inset:10px;width:40px;height:20px;align-self:center;justify-self:end"></div><div id=c style="position:absolute;inset:0;width:40px;height:20px;margin:auto"></div></div>', ['a' => [0, 0, 300, 100], 'b' => [250, 40, 40, 20], 'c' => [130, 40, 40, 20]]);
$boxes('nested grid in a wrapping flex', '', '<div id=a style="display:flex;flex-wrap:wrap;width:300px;gap:10px"><div id=b style="display:grid;grid-template-columns:auto auto;gap:4px"><div id=c style="width:60px;height:10px"></div><div id=d style="width:70px;height:10px"></div></div><div id=e style="flex-grow:1;width:100px;height:20px"></div><div id=f style="flex:1 1 100px;height:20px"></div></div>', ['a' => [0, 0, 300, 50], 'b' => [0, 0, 134, 20], 'c' => [0, 0, 60, 10], 'd' => [64, 0, 70, 10], 'e' => [144, 0, 156, 20], 'f' => [0, 30, 300, 20]]);
$boxes('rounded normal line height', '', '<div id=a style="font-size:15px;line-height:normal">x</div><div id=b style="font-size:22px;line-height:normal">x</div><div id=c style="font-size:13px;line-height:normal">x</div>', ['a' => [0, 0, 1000, 17], 'b' => [0, 17, 1000, 26], 'c' => [0, 43, 1000, 15]]);
$boxes('superscript and subscript shifts', '', '<div id=a style="font-size:16px;line-height:18px">x<sup id=b style="display:inline-block;width:10px;height:10px;font-size:16px"></sup><sub id=c style="display:inline-block;width:10px;height:10px;font-size:16px"></sub></div>', ['a' => [0, 0, 1000, 21], 'b' => [8, 0, 10, 10], 'c' => [18, 11, 10, 10]]);
$boxes('buttons drop the whitespace around their content', '', '<button id=a style="border:0;padding:0;font-size:10px"> <i id=b style="display:block;width:24px;height:24px"></i> </button>', ['a' => [0, 0, 24, 24], 'b' => [0, 0, 24, 24]]);
$boxes('buttons and submit inputs include their padding', '', '<input id=a type=submit value="" style="width:80px;height:30px;display:block"><input id=b style="width:80px;height:30px;display:block"><textarea id=c style="width:80px;height:30px;display:block"></textarea><select id=d style="width:80px;height:30px;display:block"></select>', ['a' => [0, 0, 80, 30], 'b' => [0, 30, 88, 36], 'c' => [0, 66, 86, 36], 'd' => [0, 102, 80, 30]]);
$boxes('checkbox sizes', '', '<div id=a><input id=b type=checkbox><input id=c type=radio></div><div id=d><input id=e type=checkbox style="width:32px;height:30px;margin:0"></div>', ['a' => [0, 0, 1000, 23], 'b' => [4, 3, 13, 13], 'c' => [25, 3, 13, 13], 'd' => [0, 23, 1000, 37], 'e' => [0, 23, 32, 30]]);
$boxes('an empty button sits on its middle', '', '<div id=a><button id=b style="width:20px;height:40px;padding:0;border:0"></button></div>', ['a' => [0, 0, 1000, 47], 'b' => [0, 0, 20, 40]]);
$boxes('scroll containers give their bottom edge as baseline', '', '<div id=a><div id=b style="display:inline-block;width:50px"><div id=c style="overflow:hidden;height:30px">x</div></div></div>', ['a' => [0, 0, 1000, 37], 'b' => [0, 0, 50, 30], 'c' => [0, 0, 50, 30]]);
$boxes('flex containers without text use their first item', '', '<div id=a><div id=b style="display:inline-block;width:50px"><div id=c style="display:flex;height:40px;align-items:center"><b id=d style="width:9px;height:20px"></b></div></div></div>', ['a' => [0, 0, 1000, 40], 'b' => [0, 0, 50, 40], 'c' => [0, 0, 50, 40], 'd' => [0, 10, 9, 20]]);
$boxes('percent offsets need a definite height', '', '<div id=a style="position:relative"><div id=b style="position:relative;top:50%;height:10px"></div></div><div id=c style="height:40px"><div id=d style="position:relative;top:50%;height:10px"></div></div>', ['a' => [0, 0, 1000, 10], 'b' => [0, 0, 1000, 10], 'c' => [0, 10, 1000, 40], 'd' => [0, 30, 1000, 10]]);
$boxes('percent images keep their natural maximum', '', '<div id=a style="display:flex;width:500px"><p id=b style="margin:0"><svg id=c viewBox="0 0 10 10" width=24 height=24 style="max-width:100%;display:block"></svg></p></div>', ['a' => [0, 0, 500, 24], 'b' => [0, 0, 24, 24], 'c' => [0, 0, 24, 24]]);
$boxes('word spacing', '', '<div style="display:flex"><p id=a style="margin:0;font-size:0"><b style="font-size:20px;word-spacing:30px">x x</b></p><p id=b style="margin:0;font-size:0"><b style="font-size:20px">x x</b></p></div>', ['a' => [0, 0, 58, 27], 'b' => [58, 0, 28, 27]]);
$boxes('a trailing unbreakable space hangs', '', '<div style="display:flex"><p id=a style="white-space:nowrap;margin:0"><b id=b style="display:inline-block;width:30px;height:10px"></b> </p><i id=c style="width:5px"></i></div>', ['a' => [0, 0, 30, 20], 'b' => [0, 3, 30, 10], 'c' => [30, 0, 5, 20]]);
$boxes('breaks between unbreakable words', 'b{display:inline-block;width:20px;height:10px}', '<div id=a style="width:60px"><span style="white-space:nowrap"><b></b> </span> <span style="white-space:nowrap"><b></b> </span> <span style="white-space:nowrap"><b id=c></b></span></div>', ['a' => [0, 0, 60, 40], 'c' => [0, 23, 20, 10]]);
$boxes('preserved spaces limit the narrowest width', '', '<div style="display:flex;flex-direction:column;align-items:center;width:60px"><div id=a style="white-space:pre-wrap">aaaa bbbb cccc dddd</div></div>', ['a' => [0, 0, 60, 40]]);
$boxes('a centred nested column wraps preserved text', '', '<div style="display:flex;justify-content:center;width:300px"><div style="display:flex;flex-direction:column;width:100%;max-width:100px"><div style="padding:0 6%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center"><div id=a style="display:flex;flex-direction:column;align-items:center"><div id=b style="text-align:center"><span style="white-space:pre-wrap">aaaa bbbb cccc dddd eeee ffff</span></div></div></div></div></div>', ['a' => [106, 0, 88, 40], 'b' => [106, 0, 88, 40]]);
$boxes('a fixed column does not grow with its cell', 'table{border-spacing:0}td{padding:0}', '<table width=400><tr><td id=a style="width:18px;padding-right:4px">a</td><td id=b>abc</td></tr></table>', ['a' => [0, 0, 22, 20], 'b' => [22, 0, 378, 20]]);
$boxes('percentage columns take their share', 'table{border-spacing:0}td{padding:0}', '<table width=400><tr><td id=a>a</td><td id=b style="width:20%">abc</td><td id=c style="width:20%">x</td></tr></table>', ['a' => [0, 0, 240, 20], 'b' => [240, 0, 80, 20], 'c' => [320, 0, 80, 20]]);
$boxes('the first row decides a fixed table', 'table{border-spacing:0}td{padding:0}', '<table width=400 style="table-layout:fixed"><tr><td id=a>a</td><td id=b style="width:20%">abc</td><td id=c style="width:20px">x</td></tr><tr><td>aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa</td><td>b</td><td>x</td></tr></table>', ['a' => [0, 0, 300, 20], 'b' => [300, 0, 80, 20], 'c' => [380, 0, 20, 20]]);
$boxes('columns boxes give widths', 'table{border-spacing:0}td{padding:0}', '<table width=300><col width=30><col width=50%><tr><td id=a>a</td><td id=b>b</td><td id=c>c</td></tr></table>', ['a' => [0, 0, 30, 20], 'b' => [30, 0, 150, 20], 'c' => [180, 0, 120, 20]]);
$boxes('an empty cleared block contains floats', '.a:after{content:"";display:block;clear:both}', '<div id=a class=a><div style="float:left;width:50%;height:40px"></div></div><div id=b>x</div>', ['a' => [0, 0, 1000, 40], 'b' => [0, 40, 1000, 20]]);
$boxes('tabs stop at multiples of the tab size', 'pre{margin:0;tab-size:30px}', "<pre><b id=a>x</b>\t<b id=b>x</b></pre>", ['a' => [0, 3, 6, 14], 'b' => [30, 3, 6, 14]]);
$boxes('middle and text edges use the line box', '', '<div id=a style="font-size:40px;line-height:60px"><b id=b style="font-size:20px;line-height:80px;vertical-align:text-top">x</b></div><div id=c><b id=d style="font-size:16px;line-height:40px;vertical-align:middle">x</b></div>', ['a' => [0, 0, 1000, 88], 'b' => [0, 37, 11, 22], 'c' => [0, 88, 1000, 40], 'd' => [0, 99, 9, 17]]);
$boxes('an element without a box has no size', '', '<div id=a style="display:contents"><div id=b>x</div></div>', ['a' => [0, 0, 0, 0], 'b' => [0, 0, 1000, 20]]);
$boxes('a marker gives an empty item one line', 'ul{margin:0}', '<ul><li id=a></li><li id=b><div style="height:5px"></div></li><li id=c style="list-style:none"></li></ul>', ['a' => [40, 0, 960, 20], 'b' => [40, 20, 960, 20], 'c' => [40, 40, 960, 0]]);
$boxes('nested lists have no margins', '', '<dl style="margin:0"><dt>a</dt><dd><dl id=a><dt>x</dt></dl></dd></dl><ul style="margin:0"><li>a<menu id=b><li id=c>x</li></menu></li></ul>', ['a' => [40, 20, 960, 20], 'b' => [40, 60, 960, 20], 'c' => [80, 60, 920, 20]]);
$boxes('many lines add up exactly', '', '<div id=a style="font-size:12.6px;line-height:1.65">x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br></div><div id=b style="font-size:14.4px;line-height:1.65">x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br>x<br></div>', ['a' => [0, 0, 1000, 4153], 'b' => [0, 4153, 1000, 4753]]);
$boxes('positioned siblings share the first line', '', '<div style="position:relative;height:30px"><i id=a style="position:absolute"></i> <span></span><div id=b style="position:absolute">x</div></div>', ['a' => [0, 0, 0, 0], 'b' => [0, 0, 5, 20]]);
$boxes('contained widths ignore the content', '', '<div style="float:left;container-type:inline-size;padding:2px" id=a>text</div><div style="float:left;contain:size" id=b>text</div>', ['a' => [0, 0, 4, 24], 'b' => [4, 0, 0, 0]]);
$boxes('columns share the height', '', '<div style="columns:2;column-gap:20px;width:300px"><p style="margin:0" id=a>x</p><p style="margin:0" id=b>x</p><p style="margin:0" id=c>x</p></div>', ['a' => [0, 0, 140, 20], 'b' => [0, 20, 140, 20], 'c' => [160, 0, 140, 20]]);
$boxes('the column width decides the count', '', '<div style="columns:4 100px;width:350px;column-gap:10px" id=a><p style="margin:0" id=b>x</p><p style="margin:0" id=c>x</p><p style="margin:0" id=d>x</p></div>', ['a' => [0, 0, 350, 20], 'b' => [0, 0, 110, 20], 'c' => [120, 0, 110, 20], 'd' => [240, 0, 110, 20]]);
$boxes('a spanner splits the columns', '', '<div style="columns:2;width:400px" id=a><p id=b>one</p><p id=c>two</p><h2 style="column-span:all" id=d>head</h2><p id=e>three</p><p id=f>four</p><p id=g>five</p></div>', ['a' => [0, 0, 400, 130], 'b' => [0, 10, 195, 20], 'c' => [205, 0, 195, 20], 'd' => [0, 47, 400, 20], 'e' => [0, 90, 195, 20], 'f' => [205, 80, 195, 20], 'g' => [205, 110, 195, 20]]);
$boxes('unbreakable boxes stay whole', '', '<div style="columns:2;width:300px" id=a><div id=b style="break-inside:avoid"><p>a</p><p>b</p></div><div id=c style="break-inside:avoid;margin-bottom:10px">x</div><div id=d>x</div></div>', ['a' => [0, 0, 300, 60], 'b' => [0, 10, 145, 50], 'c' => [155, 0, 145, 20], 'd' => [155, 30, 145, 20]]);
$boxes('forced breaks start a column', '', '<div style="columns:3;width:300px" id=a><p style="margin:0" id=b>x</p><p id=c style="break-before:column">x</p><p id=d style="break-after:column">x</p><p id=e>x</p></div>', ['a' => [0, 0, 300, 70], 'b' => [0, 0, 93, 20], 'c' => [103, 10, 93, 20], 'd' => [103, 40, 93, 20], 'e' => [207, 10, 93, 20]]);
$boxes('columns fill a fixed height in order', '', '<div style="columns:3;width:300px;height:50px;column-fill:auto"><div id=a style="height:30px"></div><div id=b style="height:30px"></div><div id=c style="height:60px"></div></div>', ['a' => [0, 0, 93, 30], 'b' => [0, 0, 197, 50], 'c' => [103, 0, 197, 50]]);
$boxes('a padded box is cut between lines', '', '<div style="columns:2;width:300px" id=a><section id=b style="padding:7px;border:1px solid"><p id=c>one</p><p id=d>two</p><p id=e>three</p></section></div>', ['a' => [0, 0, 300, 68], 'b' => [0, 0, 300, 68], 'c' => [8, 18, 129, 20], 'd' => [8, 48, 129, 20], 'e' => [163, 0, 129, 20]]);
$boxes('orphans and widows keep lines together', '', '<div style="columns:2;width:300px" id=a><p id=b style="margin:0">a<br>b<br>c</p><p id=c style="margin:0">a<br>b</p></div>', ['a' => [0, 0, 300, 60], 'b' => [0, 0, 145, 60], 'c' => [155, 0, 145, 40]]);
$boxes('columns widen a shrunken box', '', '<div style="float:left;columns:2" id=a>hello world</div><div style="float:left;columns:100px 3" id=b>hello</div>', ['a' => [0, 0, 106, 20], 'b' => [106, 0, 320, 20]]);
$boxes('a legend sits on the border', '', '<fieldset id=a style="margin:0;border:1px solid;padding:5px"><legend id=b style="padding:4px;margin:3px 10px 7px 20px">Title</legend><i id=c style="display:block;height:10px"></i></fieldset>', ['a' => [0, 0, 1000, 56], 'b' => [26, 0, 27, 28], 'c' => [6, 40, 988, 10]]);
$boxes('a small legend is centered in the border', '', '<fieldset id=a style="margin:0;border:10px solid;padding:0"><legend id=b style="padding:0;font-size:5px;line-height:4px">Tiny</legend><i id=c style="display:block;height:10px"></i></fieldset>', ['a' => [0, 0, 1000, 30], 'b' => [10, 3, 9, 4], 'c' => [10, 10, 980, 10]]);
$boxes('a fieldset with a height keeps it below the legend', '', '<fieldset id=a style="margin:0;height:80px;position:relative"><legend id=b>T</legend><i id=c style="display:block;height:100%"></i><b id=d style="position:absolute;top:0;left:0">a</b></fieldset>', ['a' => [0, 0, 1000, 94], 'b' => [10, 0, 10, 20], 'c' => [10, 24, 981, 62], 'd' => [2, 20, 6, 20]]);
$boxes('a fieldset is as wide as its legend', '', '<div style="float:left"><fieldset id=a style="margin:0"><legend id=b>A much longer title</legend>x</fieldset></div>', ['a' => [0, 0, 105, 52], 'b' => [10, 0, 86, 20]]);
$boxes('only the first legend in the flow is rendered', '', '<fieldset id=a style="display:flex"><legend id=b style="float:left">f</legend><legend id=c style="margin:auto">c</legend><i id=d>a</i></fieldset>', ['a' => [2, 0, 996, 52], 'b' => [12, 24, 7, 20], 'c' => [496, 0, 9, 20], 'd' => [18, 24, 6, 20]]);
$boxes('fieldsets hold their content and margins', '', '<div style="width:50px"><fieldset id=a style="margin:0;border:0;padding:0"><p id=b style="margin:9px 0;width:90px">x</p></fieldset></div>', ['a' => [0, 0, 90, 38], 'b' => [0, 9, 90, 20]]);
$boxes('inside symbols push the text', '', '<ul style="list-style-position:inside;margin:0;padding:0"><li><i id=a>x</i><li><p style="margin:0" id=b>block</p><li style="font-size:32px"><i id=c>x</i></ul>', ['a' => [14, 4, 5, 11], 'b' => [0, 40, 1000, 20], 'c' => [43, 52, 16, 36]]);
$boxes('inside numbers count from the value', '', '<ol style="list-style-position:inside;margin:0;padding:0" start=9><li><i id=a>x</i><li value=100><i id=b>x</i><li><i id=c>x</i></ol>', ['a' => [11, 4, 5, 11], 'b' => [22, 24, 5, 11], 'c' => [22, 44, 5, 11]]);
$boxes('a summary leaves room for its triangle', '', '<details><summary id=a><i id=b>closed</i></summary>hidden</details><details open id=c><summary><i id=d>open</i></summary>shown</details>', ['a' => [0, 0, 1000, 20], 'b' => [11, 4, 29, 11], 'c' => [0, 20, 1000, 40], 'd' => [11, 24, 22, 11]]);
$boxes('a closed details keeps the margin of its summary apart', '', '<details id=a style="margin-top:16px"><summary style="margin:20px 0">x</summary><p>y</p></details><p id=b style="margin:16px 0">z</p>', ['a' => [0, 20, 1000, 40], 'b' => [0, 76, 1000, 20]]);
$boxes('align moves a legend', '', '<fieldset style="margin:0"><legend id=a align=center style="width:100px"></legend></fieldset><fieldset style="margin:0"><legend id=b align=right style="width:100px"></legend></fieldset>', ['a' => [448, 1, 104, 0], 'b' => [887, 15, 104, 0]]);
$boxes('ex and ch follow the font', '', '<div id=a style="width:20ch;height:3ex;margin-left:5ex"></div><div id=b style="font-size:4ex;width:calc(9ch + 1px);height:1em"></div>', ['a' => [26, 0, 111, 16], 'b' => [0, 16, 107, 21]]);
$boxes('center and align move blocks', '', '<center><div id=a style="width:100px">x</div></center><div align=right><div id=b style="width:100px">x</div></div><div style="text-align:center"><div id=c style="width:100px">x</div></div>', ['a' => [450, 0, 100, 20], 'b' => [900, 20, 100, 20], 'c' => [0, 40, 100, 20]]);
$boxes('selects ignore the line height', '', '<select id=a style="font-size:16px;line-height:40px;vertical-align:top"><option>one</select><select id=b style="font-size:16px;vertical-align:top;appearance:none;line-height:40px"><option>one</select><select id=c style="font-size:20px;vertical-align:top" multiple><option>one<option>two</select><select id=d style="vertical-align:top"></select>', ['a' => [0, 0, 49, 21], 'b' => [49, 0, 29, 42], 'c' => [78, 0, 39, 102], 'd' => [117, 0, 22, 19]]);
$boxes('range, file and color have own sizes', '', '<input type=range id=a style="vertical-align:top"><input type=color id=b style="vertical-align:top"><input type=file id=c style="vertical-align:top"><input type=color id=d style="width:20px;height:30px;padding:0;vertical-align:top">', ['a' => [2, 2, 129, 16], 'b' => [133, 0, 50, 27], 'c' => [183, 0, 278, 21], 'd' => [461, 0, 20, 30]]);
$boxes('native ticks ignore author boxes', '', '<input type=radio id=a style="border:5px solid;padding:5px;vertical-align:top"><input type=checkbox id=b style="appearance:none;border:2px solid;padding:3px;vertical-align:top">', ['a' => [5, 3, 13, 13], 'b' => [25, 3, 10, 10]]);
$boxes('progress and meter have own sizes', '', '<progress id=a style="vertical-align:top">x</progress><meter id=b style="font-size:20px;vertical-align:top">x</meter><progress id=c style="width:50px;height:30px;border:1px solid;vertical-align:top"></progress>', ['a' => [0, 0, 100, 10], 'b' => [100, 0, 100, 20], 'c' => [200, 0, 50, 30]]);
$boxes('a minimum height lets margins escape', '', '<div id=a style="min-height:10px"><p style="margin:0 0 16px">a</p></div><div id=b style="min-height:50px"><p style="margin:0 0 16px">a</p></div><div id=c style="max-height:10px"><p style="margin:0 0 16px">a</p></div><i id=d>x</i>', ['a' => [0, 0, 1000, 20], 'b' => [0, 36, 1000, 50], 'c' => [0, 86, 1000, 10], 'd' => [0, 100, 5, 11]]);
$boxes('a rule has two borders', '', '<hr id=a><hr id=b size=6 width=50 align=right><hr id=c size=1 noshade>', ['a' => [0, 5, 1000, 2], 'b' => [948, 12, 52, 6], 'c' => [0, 23, 1000, 1]]);
$boxes('relative controls keep their padding', '', '<div style="width:min-content"><input id=a style="width:100%;padding:8px;box-sizing:border-box;border:0"></div><div id=b style="width:min-content"><img width=30 height=9 style="max-width:100%;padding:5px"></div>', ['a' => [0, 0, 16, 31], 'b' => [0, 31, 10, 26]]);
$boxes('a closed box ends before a forced break', '', "<pre style=\"margin:0\"><b id=a>x\n</b><b id=b>y\n</b></pre>", ['a' => [0, 3, 6, 14], 'b' => [0, 23, 6, 14]]);
$long = implode(' ', array_fill(0, 40, 'aa bbb'));
$boxes('long text wraps in runs', '', "<div id=a style=\"width:100px\">$long</div>", ['a' => [0, 0, 100, 280]]);
$boxes('breaks before opening brackets and after hyphens', '', '<div id=a style="width:1px">aa.(bb</div><div id=b style="width:1px">aa-bb</div><div id=c style="width:1px">aa/bb</div><div id=d style="width:1px"><s>[1]</s><s>[2]</s></div><div id=e style="width:1px">aa(bb</div>', ['a' => [0, 0, 1, 40], 'b' => [0, 40, 1, 40], 'c' => [0, 80, 1, 20], 'd' => [0, 100, 1, 40], 'e' => [0, 140, 1, 20]]);
$boxes('collapsed borders are shared', 'td{border:4px solid;padding:0}', '<table id=a style="border-collapse:collapse;line-height:10px"><tr id=b><td id=c style="width:20px;height:10px"></td><td id=d style="width:30px;border-left-width:8px"></td></tr><tr><td id=e style="height:10px"></td><td id=f></td></tr></table>', ['a' => [0, 0, 66, 32], 'b' => [2, 2, 62, 14], 'c' => [2, 2, 26, 14], 'd' => [28, 2, 36, 14], 'e' => [2, 16, 26, 14], 'f' => [28, 16, 36, 14]]);
$boxes('hidden wins over a collapsed border', 'td{border:4px solid;padding:0;width:20px;height:10px}', '<table id=a style="border-collapse:collapse"><tr><td id=b style="border-right-style:hidden"></td><td id=c></td></tr></table>', ['a' => [0, 0, 48, 18], 'b' => [2, 2, 22, 14], 'c' => [24, 2, 22, 14]]);
$boxes('collapsed borders with spans and a table border', 'td{padding:0;width:20px;height:10px}', '<table id=a style="border-collapse:collapse;border:6px solid;padding:9px"><tr><td id=b colspan=2></td></tr><tr><td id=c style="border:2px solid"></td><td id=d></td></tr></table>', ['a' => [0, 0, 54, 34], 'b' => [3, 3, 48, 14], 'c' => [3, 17, 24, 14], 'd' => [27, 17, 24, 14]]);
$boxes('captions stay outside the table borders', '', '<table id=a style="border:5px solid;padding:10px;border-spacing:0"><caption id=b style="height:30px"></caption><caption id=c style="height:20px;caption-side:bottom"></caption><tr><td id=d style="padding:0;width:60px;height:10px"></td></tr></table>', ['a' => [0, 0, 90, 90], 'b' => [0, 0, 90, 30], 'c' => [0, 70, 90, 20], 'd' => [15, 45, 60, 10]]);
$boxes('the caption widens the table', '', '<table id=a style="border-spacing:0"><caption id=b><i id=c style="display:inline-block;width:90px;height:10px"></i></caption><tr><td id=d style="padding:0;width:60px;height:10px"></td></tr></table>', ['a' => [0, 0, 90, 30], 'b' => [0, 0, 90, 20], 'c' => [0, 3, 90, 10], 'd' => [0, 20, 90, 10]]);
$boxes('anonymous cells take the table border', '', '<div id=a style="display:table;border-collapse:collapse;border:2px solid"><div id=b style="width:30px;height:10px"></div><div id=c style="width:20px;height:10px"></div></div>', ['a' => [0, 0, 34, 24], 'b' => [2, 2, 30, 10], 'c' => [2, 12, 20, 10]]);
$boxes('spanning cells widen columns in proportion', 'td{padding:0;height:10px}i{display:block;height:5px}', '<table style="border-spacing:0"><tr><td id=a><i style="width:20px"></i></td><td id=b><i style="width:60px"></i></td></tr><tr><td id=c colspan=2><i style="width:160px"></i></td></tr></table>', ['a' => [0, 0, 40, 10], 'b' => [40, 0, 120, 10], 'c' => [0, 10, 160, 10]]);
$boxes('new formatting contexts shrink beside floats', '', '<div style="width:300px"><p style="float:right;width:200px;height:60px;margin:0"></p><div id=a style="display:flow-root"><i style="display:block;width:150px;height:10px"></i></div><div id=b style="display:flow-root;width:150px;height:10px"></div></div>', ['a' => [0, 0, 100, 10], 'b' => [0, 60, 150, 10]]);
$boxes('tables shrink beside floats', 'td{padding:0}b{display:inline-block;width:40px;height:20px;vertical-align:top}', '<div style="width:300px"><p style="float:right;width:200px;height:60px;margin:0"></p><table id=a style="border-spacing:0"><tr><td><b></b> <b></b> <b></b></td></tr></table></div>', ['a' => [0, 0, 100, 40]]);
$boxes('fractional border widths round down', '', '<div id=a style="border:2.7px solid;width:20px;height:10px"></div><div id=b style="border:.4px solid;width:20px;height:10px"></div>', ['a' => [0, 0, 24, 14], 'b' => [0, 14, 22, 12]]);
$boxes('an empty inline adds no height', '', '<div id=a> <span id=b></span> </div><div id=c style="height:5px"></div>', ['a' => [0, 0, 1000, 0], 'b' => [0, 0, 0, 0], 'c' => [0, 0, 1000, 5]]);
$boxes('the border attribute of a table', '', '<table id=a border=3 cellspacing=2 cellpadding=0><tr><td id=b style="width:20px;height:10px"></td></tr></table><table id=c border=0 cellspacing=2 cellpadding=0><tr><td id=d style="width:20px;height:10px"></td></tr></table>', ['a' => [0, 0, 32, 22], 'b' => [5, 5, 22, 12], 'c' => [0, 22, 24, 14], 'd' => [2, 24, 20, 10]]);

$quirky = Parser::parseDocument('<html><body style="margin:0;font:20px/40px sans-serif"><div id=a><img width=10 height=10></div><div id=b><span style="line-height:12px">x</span></div>'
    . '<div id=c><b style="line-height:9px">x</b><br></div><div id=d><br></div><table id=e cellpadding=0 cellspacing=0><tr><td>x</table><div><p id=f style="height:50%;margin:0"></p></div></body></html>', false);
$sheet = new Stylesheet();
$sheet->replaceSheets([], [], '');
$sheet->apply($quirky->elements()[0]);
$layout = new LayoutEngine([], 1000);
$layout->run($quirky->elements()[0]);
$heights = array_map(static fn(string $id) => $layout->bounds($byId($quirky, $id))[3], ['a', 'b', 'c', 'd', 'f']);
$check('quirks mode ignores empty struts and passes heights', $heights, [10.0, 12.0, 9.0, 40.0, Viewport::$height / 2]);
$check('quirks mode resets table fonts', $byId($quirky, 'e')->style['font-size'], 16.0);
foreach ([
    ['', 'quirks'], ['<!DOCTYPE html>', 'standards'], ['<!doctype HTML SYSTEM "about:legacy-compat">', 'standards'], ['<!DOCTYPE foo>', 'quirks'], ['<!DOCTYPE html bogus>', 'quirks'],
    ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">', 'standards'], ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 3.2 Final//EN">', 'quirks'],
    ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN">', 'quirks'], ['<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01 Transitional//EN" "http://www.w3.org/TR/html4/loose.dtd">', 'limited'],
    ["<!DOCTYPE html PUBLIC '-//W3C//DTD XHTML 1.0 Transitional//EN' 'http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd'>", 'limited'],
    ['<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">', 'standards'],
] as [$doctype, $expected]) {
    $root = Parser::parseDocument("$doctype<html><body></body></html>", false)->elements()[0];
    $check("mode of $doctype", DocumentMode::isQuirky($root) ? 'quirks' : (DocumentMode::hasQuirkyLines($root) ? 'limited' : 'standards'), $expected);
}
$quirky = Parser::parseDocument('<html><body id=a style="margin:10px"><p id=b>x<table id=c cellpadding=0 cellspacing=0><tr><td><div><p id=d>y</p></div></table></body></html>', false);
$sheet->apply($quirky->elements()[0]);
$layout->run($quirky->elements()[0]);
$check('quirks mode stretches the body', $layout->bounds($byId($quirky, 'a'))[3], Viewport::$height - 26);
$check('quirks mode drops default margins in body and cells', [$layout->bounds($byId($quirky, 'b'))[1], $layout->bounds($byId($quirky, 'd'))[1]], [10.0, $layout->bounds($byId($quirky, 'c'))[1]]);
$check('quirks mode keeps tables in paragraphs', $byId($quirky, 'c')->parent, $byId($quirky, 'b'));

$drawnTexts = static function (string $html) use ($render): array {
    [$layout] = $render('', $html);

    return array_map(static fn(TextItem $item) => $item->text, array_values(array_filter($layout->items, static fn(object $item) => $item instanceof TextItem)));
};
$check('controls draw their own texts', $drawnTexts('<select><option>a<option selected>b</select><input type=date value=2024-03-09><input type=date value=x><input type=time value=10:20><input type=range value=3><select multiple><option>c<option>d</select>'), ['b', '09/03/2024', 'dd/mm/aaaa', '10:20', 'c', 'd']);
$check('list markers count and hide', $drawnTexts('<ol reversed style="list-style-type:upper-roman"><li>a<li>b</ol><ol start=3><li>c</ol><details>hidden<summary>d</summary></details>'), ['II. ', 'I. ', '3. ', 'a', 'b', 'c', 'd']);

$drawnShapes = static function (string $css, string $html) use ($render): string {
    [$layout] = $render($css, $html);
    $svg = new ReflectionProperty(SvgItem::class, 'svg');

    return implode(array_map(static fn(SvgItem $item) => Serializer::outer($svg->getValue($item)), array_filter($layout->items, static fn(object $item) => $item instanceof SvgItem)));
};
foreach ([
    ['light checkbox', '', '<input type=checkbox checked>', '#0075ff'], ['dark checkbox', 'html{color-scheme:dark}', '<input type=checkbox checked>', '#99c8ff'],
    ['disabled radio', '', '<input type=radio checked disabled>', '#cbcbcb'], ['accent color', '', '<input type=range style="accent-color:red">', 'rgba(255,0,0,1)'],
    ['bright accent on dark field', '', '<input type=checkbox checked style="accent-color:yellow">', '#3b3b3b'], ['half progress', '', '<progress value=1 max=2>', 'H50V'],
    ['poor meter', '', '<meter value=.1 low=.3 high=.7 optimum=.9></meter>', '#d83b01'], ['no native look', '', '<input type=checkbox checked style="appearance:none">', ''],
] as [$name, $css, $html, $expected]) {
    $shapes = $drawnShapes($css, $html);
    $check("draws $name", $expected === '' ? $shapes : str_contains($shapes, $expected), $expected === '' ? '' : true);
}

$cards = str_repeat('<div class=c><div class=t><img src=x></div><div class=m><div class=v></div><div class=d><h3>Some long video title here</h3><span>Channel name</span> <span>12 views</span></div></div></div>', 500);
[$layout, $document] = $render('.g{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}.c{display:flex;flex-direction:column}.t{position:relative}.m{display:flex}.v{width:36px;height:36px;flex-shrink:0}.d{flex-grow:1;min-width:0}', "<div class=g>$cards</div>");
$start = hrtime(true);
$layout->run($document->elements()[0]);
$elapsed = (hrtime(true) - $start) / 1e6;
echo sprintf("info  layout of %d nodes: %d ms\n", count($document->descendants()), $elapsed);
$check('cards lay out fast', $elapsed < 1500, true);
gc_collect_cycles();
gc_disable();
$layout->run($document->elements()[0]);
$layout->run($document->elements()[0]);
$check('a finished layout leaves no cycles', gc_collect_cycles(), 0);
gc_enable();
$nested = str_repeat('<div style="display:flex"><div style="display:flex;flex-direction:column;flex-grow:1">', 40) . 'x' . str_repeat('</div></div>', 40);
$start = hrtime(true);
$render('', $nested);
$check('deep flex nesting is not exponential', (hrtime(true) - $start) / 1e9 < 2, true);
exit($failures === 0 ? 0 : 1);
