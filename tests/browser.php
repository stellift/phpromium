<?php

declare(strict_types=1);

use Phpromium\Browser\Browser;
use Phpromium\Css\ColorScheme;
use Phpromium\Css\Length;
use Phpromium\Net\Request;
use Phpromium\Net\Url;

require __DIR__ . '/../src/autoload.php';

$browser = new Browser(1100, 760, true);
$call = static fn(string $method, mixed ...$arguments) => (new ReflectionMethod($browser, $method))->invoke($browser, ...$arguments);
$read = static fn(string $property) => (new ReflectionProperty($browser, $property))->getValue($browser);
$press = static fn(int $symbol, int $modifiers = 0) => $call('pressKey', new Phpromium\Browser\Key($symbol, $modifiers));
$type = static fn(string $text) => array_map(static fn(string $character) => $press(ord($character)), str_split($text));
$failures = 0;
$check = static function (string $name, bool $isOk) use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FALHA ', $name, "\n";
};
$center = static function (string $selector) use ($read): array {
    $page = $read('page');
    $test = Phpromium\Css\Selector::parseList($selector)[0];
    $node = array_find($page->document->descendants(), static fn($node) => $node->isElement() && $test->matches($node));
    [$x, $y, $width, $height] = Phpromium\Layout\HitTester::bounds($page->layout->items, $node);

    return [(int) ($x + $width / 2), (int) ($y + $height / 2 + 42 - $read('scroll'))];
};
$click = static function (string $selector) use ($call, $center): void {
    $position = $center($selector);
    $call('press', 1, ...$position);
    $call('release', 1, ...$position);
};
$node = static fn(string $id) => array_find($read('page')->document->descendants(), static fn($node) => $node->attribute('id') === $id);

$call('navigate', new Request('about:phpromium'));
$click('input[name=q]');
$type('php');
$press(0xe7);
$press(0xff08);
$check('digitar em campo', $read('page')->focused?->attribute('value') === 'php');
$value = static fn(): string => $read('page')->focused->attribute('value');
foreach ([0xff51, 0xff51] as $symbol) {
    $press($symbol);
}
$type('x');
$press(0xffff);
$press(0xff50);
$type('a');
$press(0xff57);
$type('z');
$check('arrows, home, end and delete move the caret', $value() === 'apxpz');
[$x, $y] = $center('input[name=q]');
$left = array_find($read('page')->layout->items, static fn($item) => $item instanceof Phpromium\Layout\Display\TextItem && $item->node === $read('page')->focused);
$call('press', 1, (int) $left->x + 1, $y);
$call('release', 1, (int) $left->x + 1, $y);
$type('0');
$check('a click places the caret', $value() === '0apxpz');
$control = 4;
$shift = 1;
$field = $read('page')->focused;
$press(0xff50);
$press(0xff53, $shift);
$press(0xff53, $shift);
$check('shift and arrows select', Phpromium\Dom\TextCaret::selectedText($field) === '0a');
$type('b');
$check('typing replaces the selection', $value() === 'bpxpz');
$press(ord('a'), $control);
$check('control and a selects everything', Phpromium\Dom\TextCaret::selectedText($field) === 'bpxpz');
$read('input')->paste("p\nhp");
$check('paste replaces the selection on one line', $value() === 'php');
$press(ord('a'), $control);
$press(ord('x'), $control);
$check('cut removes the selection', $value() === '');
$type('wide word');
$call('update');
$text = array_find($read('page')->layout->items, static fn($item) => $item instanceof Phpromium\Layout\Display\TextItem && $item->node === $field);
$call('press', 1, (int) $text->x + 1, $y);
$call('movePointer', (int) ($text->x + $text->font->width('wide', $text->size)), $y);
$call('release', 1, (int) $text->x + 40, $y);
$check('dragging selects text', Phpromium\Dom\TextCaret::selectedText($field) === 'wide');
$call('navigate', new Request('file://' . __DIR__ . '/web/link.html'));
$click('a[href="https://example.com"]');
$check('clique em link', str_starts_with($read('page')->url, 'https://example.com'));
$press(0xff51, 8);
$check('voltar', str_ends_with($read('page')->url, '/web/link.html'));
$press(0xff53, 8);
$check('avançar', str_starts_with($read('page')->url, 'https://example.com'));
$press(ord('l'), 4);
$type('about:phpromium');
$press(0xff0d);
$check('barra de endereço', $read('page')->url === 'about:phpromium');
$call('navigate', new Request('https://nao-existe.invalid/'));
$check('network error becomes a page', str_contains($read('page')->document->textContent(), 'Something went wrong'));

$call('navigate', new Request('file://' . __DIR__ . '/web/interaction.html'));
$click('#button');
$click('#button');
$check('clique chama o script e atualiza a tela', $node('count')->textContent() === '2');
$click('#field');
$type('oi');
$check('evento input', $node('echo')->textContent() === 'OI');
$click('#check');
$check('evento change da caixa', $node('state')->textContent() === 'true');
$click('#link');
$check('preventDefault segura o link', str_ends_with($read('page')->url, 'interaction.html'));
$click('#send');
$check('preventDefault segura o formulário', $node('state')->textContent() === 'enviado');
$click('#push');
$check('pushState muda o endereço', str_ends_with($read('page')->url, 'interaction.html#rota'));
$click('#go');
$check('location navega', $read('page')->url === 'about:phpromium');

$call('navigate', new Request('file://' . __DIR__ . '/web/names.html'));
$check('ids and names are globals', $node('result')->textContent() === 'DIV object true|IMG|undefined|own|undefined|2|undefined|DIV true false|gone');

$call('navigate', new Request('file://' . __DIR__ . '/web/modules.html'));
$read('scripts')->settle(0.1);
$expected = '1,1,1,,true|default|counter|default|scoped|scoped|true|scoped|a string name,count,default,early,increase|[object Module]|true|false|TypeError|TypeError|false|ReferenceError|function main|undefined|stringundefined|number|1'
    . '|inline 2|true|true|broken loaded|absent failed|waiting|content interactive|awaited|true|scoped|TypeError,TypeError,SyntaxError|counter|undefined';
$check('modules run in order with live bindings', $node('log')->textContent() === $expected);
$check('module errors reach the window', str_starts_with($node('failures')->textContent(), "SyntaxError: The requested module 'library' does not provide an export named 'missing'|SyntaxError: "));

$call('navigate', new Request('file://' . __DIR__ . '/web/scheme.html'));
$check('matchMedia in light', $node('log')->textContent() === 'false');
$box = $node('box');
$check('page in light', $box->style['color'] === 'red');
ColorScheme::set('dark');
$call('applyColorScheme');
$check('a new color scheme changes the page', $box->style['color'] === 'blue' && $node('box') === $box);
$call('update');
$check('matchMedia announces the new scheme', $node('log')->textContent() === 'false listener:true:true:(prefers-color-scheme: dark) property:true legacy:true');
$check('a script sees the new style', $node('style')->textContent() === 'rgb(0, 0, 255)');
$call('navigate', new Request('file://' . __DIR__ . '/web/scheme.html'));
$check('matchMedia in dark', $node('log')->textContent() === 'true' && $node('box')->style['color'] === 'blue');
ColorScheme::set('light');
$call('applyColorScheme');

$call('navigate', new Request('file://' . __DIR__ . '/web/scroller.html'));
$call('press', 5, 50, 60);
$check('wheel scrolls the inner scroller', $node('inner')->scrollY === 70.0 && $read('scroll') === 0.0);
$call('press', 5, 50, 60);
$call('press', 5, 50, 60);
$check('wheel continues in the page', $node('inner')->scrollY === 100.0 && $read('scroll') === 70.0);

foreach ([['http://a/b/c', '../d', 'http://a/d'], ['http://a/b/c', '?x', 'http://a/b/c?x'], ['http://a', 'x', 'http://a/x'], ['https://a/b/', '//c/d', 'https://c/d'], ['http://a/b/c', '.', 'http://a/b/']] as [$base, $reference, $expected]) {
    $check("resolve $reference", Url::resolve($base, $reference) === $expected);
}
$module = static fn(string $name): string => "<script type=module>const end = Date.now() + 80; while (Date.now() < end); document.body.className += '$name'</script>";
$deferring = new Phpromium\Browser\Page(new Phpromium\Net\HttpClient(), 'file:///deferring.html', "<body><p>text</p>{$module('a')}{$module('b')}", 800, true);
$host = new Phpromium\Web\ScriptHost($deferring, $read('history'));
$host->loadUntilPaintable(5.0);
$early = $deferring->root()->children[1]->attribute('class');
$host->load(5.0);
$check('the page is paintable between deferred scripts', $early === 'a' && $deferring->root()->children[1]->attribute('class') === 'ab');
$check('calc', Length::resolve('calc(100% - 2*10px)', 16, 200) === 180.0);
$check('clamp', Length::resolve('clamp(1rem, 5vw, 30px)', 16, 0) === 30.0);
$press(ord('q'), 4);
$check('ctrl+q', $read('isRunning') === false);
exit($failures === 0 ? 0 : 1);
