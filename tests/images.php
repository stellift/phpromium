<?php

declare(strict_types=1);

use Phpromium\Browser\ImageLoader;
use Phpromium\Browser\Page;
use Phpromium\Browser\ResourceLoader;
use Phpromium\Css\ColorScheme;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\ImageDecoder;
use Phpromium\Html\Parser;
use Phpromium\Layout\Display\BoxItem;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\HitTester;
use Phpromium\Layout\ImageSource;
use Phpromium\Layout\LayoutEngine;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Request;
use Phpromium\Paint\BoxDecorationPainter;
use Phpromium\Svg\Document;
use Phpromium\Svg\Drawing;

require __DIR__ . '/../src/autoload.php';

$failures = 0;
$check = static function (string $name, bool $isOk, string $detail = '') use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL  ', $name, $isOk || $detail === '' ? '' : " ($detail)", "\n";
};

$difference = static function (array $image, array $reference): array {
    if ([$image['w'], $image['h']] !== [$reference['w'], $reference['h']]) {
        return [INF, INF];
    }
    $sum = $maximum = 0;
    foreach ($image['rows'] as $y => $row) {
        $expected = $reference['rows'][$y];
        for ($x = 0; $x < strlen($row); $x += 4) {
            $alpha = ord($row[$x + 3]);
            $expectedAlpha = ord($expected[$x + 3]);
            $distance = abs($alpha - $expectedAlpha);
            for ($channel = 0; $channel < 3; $channel++) {
                $distance = max($distance, abs(ord($row[$x + $channel]) * $alpha - ord($expected[$x + $channel]) * $expectedAlpha) / 255);
            }
            $sum += $distance;
            $maximum = max($maximum, $distance);
        }
    }

    return [$sum / ($image['w'] * $image['h']), $maximum];
};

$fixtures = array_filter(glob(__DIR__ . '/images/*'), static fn(string $file) => is_file("$file.png"));
$tolerances = ['png' => [0.0, 0], 'jpg' => [1.0, 5], 'webp' => [1.0, 5], 'gif' => [0.0, 0]];
$animated = ['animated.webp' => [0.5, 2]];
foreach ($fixtures as $file) {
    $name = basename($file);
    [$mean, $maximum] = $difference(ImageDecoder::decode(file_get_contents($file)), ImageDecoder::decode(file_get_contents("$file.png")));
    [$meanLimit, $maximumLimit] = $animated[$name] ?? $tolerances[pathinfo($file, PATHINFO_EXTENSION)];
    $check("decode $name", $mean <= $meanLimit && $maximum <= $maximumLimit, sprintf('mean %.2f, maximum %.1f', $mean, $maximum));
}

$photo = file_get_contents(__DIR__ . '/images/baseline-420.jpg');
foreach ([[56, 40, 56], [28, 20, 28], [14, 10, 14], [7, 5, 7]] as [$width, $height, $expectedWidth]) {
    $reduced = ImageDecoder::decode($photo, $width, $height);
    $check("reduced JPEG for {$width}x$height", $reduced['w'] === $expectedWidth && $reduced['naturalWidth'] === 56, "width {$reduced['w']}");
}
$full = ImageDecoder::decode($photo);
$half = ImageDecoder::decode($photo, 28, 20);
$distance = 0;
foreach ($half['rows'] as $y => $row) {
    for ($x = 0; $x < $half['w']; $x++) {
        $average = (ord($full['rows'][2 * $y][8 * $x + 1]) + ord($full['rows'][2 * $y][8 * $x + 5]) + ord($full['rows'][2 * $y + 1][8 * $x + 1]) + ord($full['rows'][2 * $y + 1][8 * $x + 5])) / 4;
        $distance += abs($average - ord($row[4 * $x + 1]));
    }
}
$mean = $distance / $half['w'] / $half['h'];
$check('reduced JPEG looks like the averaged one', $mean < 6, sprintf('mean %.2f', $mean));

foreach ($fixtures as $file) {
    $data = file_get_contents($file);
    $isSafe = true;
    foreach ([0.05, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 0.97] as $share) {
        $damaged = substr_replace($data, "\x5a\xa5\x00\xff", (int) (strlen($data) * $share), 4);
        foreach ([substr($data, 0, (int) (strlen($data) * $share)), $damaged] as $broken) {
            set_error_handler(static function (int $level, string $message) use (&$isSafe): bool {
                if ((error_reporting() & $level) !== 0) {
                    $isSafe = false;
                    echo "      $message\n";
                }

                return true;
            });
            try {
                ImageDecoder::decode($broken);
            } catch (RuntimeException) {
            } catch (Error $error) {
                $isSafe = false;
                echo '      ', $error->getMessage(), ' at ', basename($error->getFile()), ':', $error->getLine(), "\n";
            }
            restore_error_handler();
        }
    }
    $check('damaged ' . basename($file), $isSafe);
}

$draw = static function (string $svg, int $width = 20, int $height = 20): array {
    $canvas = new Canvas($width, $height);
    Drawing::compile(Document::parse($svg)->root, $width, $height)->paint($canvas, 0, 0);

    return array_map(static fn(string $row) => str_split($row, 4), $canvas->rows);
};
$pixel = static fn(array $rows, int $x, int $y): array => [ord($rows[$y][$x][2]), ord($rows[$y][$x][1]), ord($rows[$y][$x][0])];
$isNear = static fn(array $color, array $expected, int $tolerance = 3): bool => max(array_map(static fn(int $a, int $b) => abs($a - $b), $color, $expected)) <= $tolerance;
$darkness = static fn(array $rows): float => array_sum(array_map(static fn(array $row) => array_sum(array_map(static fn(string $color) => 1 - ord($color[1]) / 255, $row)), $rows));

$area = $darkness($draw('<svg viewBox="0 0 20 20"><circle cx="10" cy="10" r="8"/></svg>'));
$check('circle area', abs($area - M_PI * 64) < 2, (string) $area);
$area = $darkness($draw('<svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 1010 10A10 10 0 0012 2z"/></svg>', 24, 24));
$check('arcs with compact flags', abs($area - M_PI * 100) < 2, (string) $area);
$area = $darkness($draw('<svg viewBox="0 0 20 20"><path fill-rule="evenodd" d="M0 0h20v20H0zM5 5h10v10H5z"/></svg>'));
$check('evenodd hole', abs($area - 300) < 1, (string) $area);
$area = $darkness($draw('<svg viewBox="0 0 20 20"><path fill="none" stroke="#000" stroke-width="2" d="M4 4h12v12h-12z"/></svg>'));
$check('mitered stroke', abs($area - 96) < 1, (string) $area);
$area = $darkness($draw('<svg viewBox="0 0 20 20"><path stroke="#000" stroke-width="4" stroke-linecap="square" d="M6 10h8"/></svg>'));
$check('square caps', abs($area - 48) < 1, (string) $area);
$area = $darkness($draw('<svg viewBox="0 0 20 20"><path stroke="#000" stroke-width="2" stroke-dasharray="3 2" d="M0 10h20"/></svg>'));
$check('dashes', abs($area - 24) < 1, (string) $area);
$rows = $draw('<svg viewBox="0 0 10 10" preserveAspectRatio="xMaxYMid meet"><rect width="10" height="10" fill="red"/></svg>', 40, 20);
$check('preserveAspectRatio', $isNear($pixel($rows, 5, 10), [255, 255, 255]) && $isNear($pixel($rows, 30, 10), [255, 0, 0]));
$rows = $draw('<svg viewBox="0 0 20 20"><style>.a rect{fill:#00f}</style><g class="a" fill="red"><rect width="10" height="20" fill="green"/></g><g fill="red"><rect x="10" width="10" height="20" style="opacity:.5"/></g></svg>');
$check('CSS over presentation attributes', $isNear($pixel($rows, 5, 10), [0, 0, 255]));
$check('inherited fill with opacity', $isNear($pixel($rows, 15, 10), [255, 128, 128]));
$rows = $draw('<svg viewBox="0 0 20 20"><defs><symbol id="s" viewBox="0 0 1 1"><rect width="1" height="1"/></symbol></defs><use xlink:href="#s" x="10" y="10" width="10" height="10" fill="lime"/></svg>');
$check('use of a symbol', $isNear($pixel($rows, 15, 15), [0, 255, 0]) && $isNear($pixel($rows, 5, 5), [255, 255, 255]));
$rows = $draw('<svg viewBox="0 0 20 20"><linearGradient id="g"><stop offset="0" stop-color="#000"/><stop offset="1" stop-color="#fff"/></linearGradient><rect width="20" height="20" fill="url(#g)"/></svg>');
$check('linear gradient', $isNear($pixel($rows, 0, 9), [6, 6, 6]) && $isNear($pixel($rows, 10, 9), [134, 134, 134]) && $isNear($pixel($rows, 19, 9), [249, 249, 249]));
$rows = $draw('<svg viewBox="0 0 20 20"><clipPath id="c"><circle cx="10" cy="10" r="5"/></clipPath><mask id="m"><rect width="10" height="20" fill="#fff"/></mask><g mask="url(#m)"><rect clip-path="url(#c)" width="20" height="20" fill="red"/></g></svg>');
$check('clip and mask', $isNear($pixel($rows, 8, 10), [255, 0, 0]) && $isNear($pixel($rows, 12, 10), [255, 255, 255]) && $isNear($pixel($rows, 1, 1), [255, 255, 255]));
$inkBox = static function (array $rows): array {
    $columns = $lines = [];
    foreach ($rows as $y => $row) {
        foreach ($row as $x => $color) {
            if (ord($color[1]) < 200) {
                $columns[] = $x;
                $lines[] = $y;
            }
        }
    }

    return $columns === [] ? [0, 0, 0, 0] : [min($columns), min($lines), max($columns), max($lines)];
};
$drawText = static fn(string $content, string $attributes = ''): array => $draw("<svg viewBox=\"0 0 100 60\" font-family=\"sans-serif\" font-size=\"20\" $attributes>$content</svg>", 100, 60);
$textBox = static fn(string $content, string $attributes = ''): array => $inkBox($drawText($content, $attributes));
[$left, $top, $right, $bottom] = $textBox('<text x="50" y="40">HH</text>');
$width = $right - $left;
$check('SVG text sits on its baseline', $left >= 50 && $left <= 54 && $bottom === 39 && $top >= 23 && $top <= 27, "$left $top $right $bottom");
$middle = $textBox('<text x="50" y="40" text-anchor="middle">HH</text>');
$end = $textBox('<g text-anchor="end"><text x="50" y="40">HH</text></g>');
$check('SVG text anchors', abs($middle[0] + $middle[2] - 99) <= 2 && $end[2] < 50 && abs($end[2] - $end[0] - $width) <= 1, json_encode([$middle, $end]));
$check('SVG text baselines', $textBox('<text x="9" y="30" dominant-baseline="hanging">HH</text>')[1] >= 29 && $textBox('<text y="30">H<tspan baseline-shift="10">H</tspan></text>')[1] < $textBox('<text y="30">HH</text>')[1] - 8);
$check('SVG text positions per character', $textBox('<text x="0 60" y="40">HH</text>')[2] === $textBox('<text x="60" y="40">H</text>')[2] && $textBox('<text x="0 60" y="40 20">HH</text>')[1] < 10 && $textBox('<text y="40" dx="0 30">HH</text>')[2] > $right - 50 + 28);
$check('SVG text length', abs($textBox('<text y="40" textLength="90">HHH</text>')[2] - 88) <= 2 && abs($textBox('<text y="40" textLength="90" lengthAdjust="spacingAndGlyphs">HHH</text>')[2] - 87) <= 3);
$rotated = $textBox('<text transform="translate(50 55) rotate(-90)">HH</text>');
$check('SVG text rotates', abs($rotated[3] - $rotated[1] - $width) <= 1 && $rotated[2] <= 50, json_encode($rotated));
$check('SVG text collapses spaces', $textBox("<text y=\"40\">\n  H   <tspan> H</tspan>\n</text>") === $textBox('<text y="40">H H</text>') && $textBox('<text y="40" xml:space="preserve">  H</text>')[0] > 8);
$rows = $drawText('<text y="40" fill="red" font-size="40" font-weight="bold">H<tspan fill="#00f">H</tspan></text>');
$check('SVG text spans have their own fill', $isNear($pixel($rows, 7, 30), [255, 0, 0]) && $isNear($pixel($rows, 36, 30), [0, 0, 255]), json_encode([$pixel($rows, 7, 30), $pixel($rows, 36, 30)]));
$rows = $drawText('<linearGradient id="g"><stop stop-color="red"/><stop offset="1" stop-color="blue"/></linearGradient><text y="40" font-size="40" fill="url(#g)">HHH</text>');
$check('SVG text with a gradient', $pixel($rows, 5, 30)[0] > 200 && $pixel($rows, 80, 30)[2] > 180, json_encode([$pixel($rows, 5, 30), $pixel($rows, 80, 30)]));
$onPath = $textBox('<path id="p" d="M70 5V60" fill="none"/><text><textPath href="#p">HH</textPath></text>');
$check('SVG text follows a path', $onPath[0] >= 69 && abs($onPath[3] - $onPath[1] - $width) <= 1, json_encode($onPath));
$rows = $drawText('<clipPath id="c"><text y="40" font-size="40" font-weight="bold">H</text></clipPath><rect width="100" height="60" fill="lime" clip-path="url(#c)"/>');
$check('SVG text clips', $isNear($pixel($rows, 7, 30), [0, 255, 0]) && $isNear($pixel($rows, 60, 30), [255, 255, 255]));

$check('SVG text with broken bytes', $textBox("<text y=\"40\">\xff\xfeH</text>")[2] > 0);

$adaptive = Document::parse('<svg viewBox="0 0 9 9"><style>rect{fill:#f00}@media (prefers-color-scheme: dark){rect{fill:#0f0}}</style><rect width="9" height="9"/></svg>')->root;
$svgColor = static function (string $declared) use ($adaptive): string {
    $canvas = new Canvas(9, 9);
    $host = new Node('img');
    $host->style = ['color-scheme' => $declared];
    (new SvgItem(0, 0, 9, 9, $host, $adaptive))->paint($canvas, 0);

    return bin2hex(substr($canvas->rows[4], 16, 3));
};
$onLight = [$svgColor('normal'), $svgColor('dark'), $svgColor('light dark')];
ColorScheme::set(ColorScheme::DARK);
$onDark = [$svgColor('normal'), $svgColor('light'), $svgColor('light dark')];
ColorScheme::set(ColorScheme::LIGHT);
$check('SVG image follows the color scheme', $onLight === ['0000ff', '00ff00', '0000ff'] && $onDark === ['00ff00', '0000ff', '00ff00'], json_encode([$onLight, $onDark]));
$image = ImageDecoder::decode('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="8" height="4"><rect width="4" height="4" fill="#f00" fill-opacity=".5"/></svg>');
$check('SVG file as pixels', [$image['w'], $image['h']] === [8, 4] && $isNear(array_map(ord(...), str_split(substr($image['rows'][2], 4, 4))), [255, 0, 0, 128]) && $image['rows'][2][31] === "\0");

$source = static fn(string $markup): string => ImageSource::of(array_find(Parser::parseFragment($markup)->descendants(), static fn(Node $node) => $node->tag === 'img'))->reference;
Viewport::$width = 1000;
$check('srcset by width', $source('<img src="a" srcset="s.jpg 400w, m.jpg 800w, l.jpg 1600w" sizes="(max-width: 600px) 100vw, 50vw">') === 'm.jpg');
$check('srcset by density', $source('<img src="a" srcset="b 2x">') === 'a');
$check('srcset without src', $source('<img srcset="a.jpg 1x, b.jpg 2x">') === 'a.jpg');
$check('picture', $source('<picture><source type="image/avif" srcset="a"><source media="(max-width: 10px)" srcset="b"><source srcset="c 100w"><img src="d"></picture>') === 'c');

$client = new HttpClient();
$path = 'file://' . __DIR__ . '/web/images.html';
$page = new Page($client, $path, $client->fetch(new Request($path))->body, 1000, false);
$node = static fn(string $id): Node => array_find($page->document->descendants(), static fn(Node $node) => $node->attribute('id') === $id);
$size = static function (string $id) use (&$page, $node): array {
    return array_map(static fn(float $length) => (int) round($length), array_slice(HitTester::bounds($page->layout->items, $node($id)), 2));
};
$check('aspect ratio before loading', $size('reserved') === [200, 100], json_encode($size('reserved')));
$events = [];
$page->imageLoader->onSettled = static function (Node $image, bool $isLoaded) use (&$events): void {
    $events[$image->attribute('id')] = $isLoaded;
};
$page->loadImages(microtime(true) + 10);
$check('load and error events', ($events['sized'] ?? null) === true && ($events['missing'] ?? null) === false);
$check('lazy image waits', !isset($events['lazy']));
$page->loadImages(microtime(true) + 10, 5000);
$check('lazy image loads near the viewport', ($events['lazy'] ?? null) === true);
$check('natural size', $page->imageLoader->naturalSize($node('sized')) === [56, 40]);
$check('fitted to the box', $page->images['../images/baseline-420.jpg']['w'] === 106);
$check('background image', isset($page->images['file://' . __DIR__ . '/images/plain.gif']));
$check('picture source', isset($page->images['../images/lossless-palette.webp']) && !isset($page->images['never.png']));
$item = array_find($page->layout->items, static fn($item) => $item instanceof ImageItem && $item->node === $node('cover'));
$clip = array_find($page->layout->items, static fn($item) => $item instanceof PushEffectItem && $item->node === $node('cover'));
$check('object-fit cover', round($item->height) === 100.0 && round($item->width) === 140.0 && $item->x < $clip->x);
$check('rounded clip', $clip->clipRadii === [10.0, 10.0, 10.0, 10.0] && $clip->width === 100.0);
$check('height excludes the frame', $size('framed') === [104, 80]);
$box = array_find($page->layout->items, static fn($item) => $item instanceof BoxItem && $item->node === $node('masked'));
$canvas = new Canvas(1000, 60);
(new BoxDecorationPainter($canvas, $page->images, ''))->paintBox($box, -$box->y);
$pixel = static fn(int $x, int $y): string => substr($canvas->rows[$y], ((int) $box->x + $x) * 4, 3);
$check('SVG background fills the box', $pixel(24, 40) === "\0\0\0" && $pixel(1, 1) === "\xff\xff\xff");
$icon = array_find($page->layout->items, static fn($item) => $item instanceof SvgItem);
$canvas = new Canvas(1000, 1000);
$icon->paint($canvas, 0);
$color = substr($canvas->rows[(int) $icon->y + 12], ((int) $icon->x + 12) * 4, 3);
$check('inline SVG with currentcolor', $size('icon') === [24, 24] && $color === "\0\0\xc0", bin2hex($color));

$port = 20000 + getmypid() % 20000;
$router = tempnam(sys_get_temp_dir(), 'images');
file_put_contents($router, '<?php usleep(200000); header("Content-Type: image/gif"); readfile("' . __DIR__ . '/images/plain.gif");');
$server = proc_open([PHP_BINARY, '-n', '-S', "127.0.0.1:$port", $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PHP_CLI_SERVER_WORKERS' => '8']);
for ($attempt = 0; $attempt < 100 && !@fsockopen('127.0.0.1', $port); $attempt++) {
    usleep(20000);
}
$shadowed = Parser::parseDocument('<section><img src="/slotted.gif"></section>', false);
$shadow = new Node(Node::FRAGMENT);
$shadow->append(new Node('i'));
$shadow->append(new Node('slot'));
$inner = $shadow->append(new Node('img'));
$inner->setAttribute('src', '/inner.gif');
$host = $shadowed->find('section');
$host->shadowRoot = $shadow;
$shadow->host = $host;
$icon = $shadow->children[0];
$icon->style = ['display' => 'block', 'color' => '#000000', 'background-image' => 'url(/background.gif)'];
$loader = new ImageLoader(new ResourceLoader($client, "http://127.0.0.1:$port/"));
$drain = static function () use (&$loader, $shadowed, $port): void {
    for ($layout = new LayoutEngine([], 100), $limit = microtime(true) + 5; $loader->advance($shadowed, $layout, "http://127.0.0.1:$port/", 0) && microtime(true) < $limit;);
};
$drain();
$loaded = array_keys($loader->images);
sort($loaded);
$check('images inside shadow trees', $loaded === ['/background.gif', '/inner.gif', '/slotted.gif'], json_encode($loaded));
$inner->setAttribute('src', '/later.gif');
$drain();
$check('source changed later', isset($loader->images['/later.gif']));

$document = Parser::parseFragment(implode('', array_map(static fn(int $index) => "<img src=\"/$index.gif\">", range(1, 8))));
$loader = new ImageLoader(new ResourceLoader($client, "http://127.0.0.1:$port/"));
$start = microtime(true);
while ($loader->advance($document, $layout ??= new LayoutEngine([], 100), "http://127.0.0.1:$port/", 0) && microtime(true) - $start < 10);
$elapsed = microtime(true) - $start;
proc_terminate($server);
unlink($router);
$check('parallel downloads', count($loader->images) === 8 && $elapsed < 1.0, sprintf('%d images in %.2f s', count($loader->images), $elapsed));

$plain = base64_encode(file_get_contents(__DIR__ . '/images/plain.gif'));
$page = new Page($client, "http://127.0.0.1:$port/", implode('', array_map(static fn(int $index) => "<img src=\"data:image/gif;name=$index;base64,$plain\">", range(1, 6))), 400, false);
$page->loadArrivedImages(0, 5);
$check('arrived images load together', count($page->images) === 6, count($page->images) . ' images');

$unknown = 'data:image/avif;base64,' . base64_encode("\0\0\0\x18ftypavif" . str_repeat("\0", 8) . 'ispe' . pack('N3', 0, 28, 20) . 'ispe' . pack('N3', 0, 112, 80));
$page = new Page($client, "http://127.0.0.1:$port/", "<img id=a src=\"data:image/gif;base64,$plain\" srcset=\"$unknown 1x\"><img id=b src=\"data:image/avif,none\">", 400, false);
$settled = [];
$page->imageLoader->onSettled = static function (Node $image, bool $isLoaded) use (&$settled): void {
    $settled[$image->attribute('id')] = $isLoaded;
};
$image = array_find($page->document->descendants(), static fn(Node $node) => $node->attribute('id') === 'a');
$page->loadImages(microtime(true) + 5);
$check('another candidate replaces an undecodable one', $settled == ['a' => true, 'b' => false], json_encode($settled));
$check('the undecodable candidate gives the size', $page->imageLoader->naturalSize($image) === [112, 80], json_encode($page->imageLoader->naturalSize($image)));

exit($failures === 0 ? 0 : 1);
