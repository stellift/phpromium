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
$page = new Phpromium\Browser\Page(new Phpromium\Net\HttpClient(), 'https://example.com/', '<style>p::before{content:"a" counter(n)}.wide{width:300px}.hint::placeholder{color:red}</style><p id=text>text</p><x-card id=card></x-card><div id=hidden style="display:none"><b>b</b></div><select id=choice><option id=option>one</option></select><input id=field value=one placeholder=hint><div id=box style="width:90px;height:20px;overflow:auto"><div style="height:90px"></div></div><svg id=drawing width=10 height=10><rect class=a width=5 height=5 /></svg>', 1280, false);
$part = static fn(string $id) => $page->document->findDescendant(static fn($node) => $node->attribute('id') === $id);
$keepsLayout = static function (Closure $change) use ($page): bool {
    $page->refresh();
    $layout = $page->layout;
    $change();
    $page->refresh();

    return $page->layout === $layout;
};
$before = $part('text')->before;
$check('unchanged pages keep their layout', $keepsLayout(static fn() => null) && $part('text')->before === $before);
$check('changes without effect keep the layout', $keepsLayout(static function () use ($part): void {
    $part('text')->setAttribute('class', 'unknown');
    $part('text')->setAttribute('data-state', 'open');
    $part('text')->setAttribute('aria-label', 'text');
    $part('card')->setAttribute('state', 'ready');
}));
$check('hidden changes keep the layout', $keepsLayout(static function () use ($part): void {
    $part('hidden')->append(new Phpromium\Dom\Node('p'))->append(Phpromium\Dom\Node::text('more'));
    $part('text')->append(Phpromium\Dom\Node::comment('note'));
}));
foreach ([
    'style' => static fn() => $part('text')->setAttribute('class', 'wide'),
    'text' => static fn() => $part('text')->children[0]->text = 'other',
    'child' => static fn() => $part('text')->append(Phpromium\Dom\Node::text('more')),
    'parent' => static fn() => $part('text')->parent->insertBefore($part('text')->children[count($part('text')->children) - 1], $part('text')->sibling(1)),
    'value' => static fn() => $part('field')->setAttribute('value', 'two'),
    'focus' => static fn() => $page->focus($part('field')),
    'caret' => static fn() => Phpromium\Dom\TextCaret::place($part('field'), 0, 1),
    'scroll' => static fn() => $part('box')->scrollY = 12.0,
    'inline style' => static fn() => $part('text')->setAttribute('style', 'padding:3px'),
    'drawing' => static fn() => $part('drawing')->children[0]->setAttribute('width', '7'),
    'option' => static fn() => $part('option')->children[0]->text = 'longer',
    'hidden drawing' => static fn() => $part('hidden')->append(new Phpromium\Dom\Node('linearGradient', ['id' => 'paint'], '', Phpromium\Dom\Node::SVG_NAMESPACE)),
    'visible element' => static fn() => $part('hidden')->setAttribute('style', ''),
    'viewport' => static fn() => Phpromium\Css\Viewport::$height += 10,
    'image' => static fn() => $page->imageLoader->images['https://example.com/a.png'] = [],
] as $name => $change) {
    $check("a new $name changes the layout", !$keepsLayout($change));
}
$page = new Phpromium\Browser\Page(new Phpromium\Net\HttpClient(), 'https://example.com/', <<<'HTML'
    <style>
    li:first-child { color: red } li:last-child { color: blue } li:nth-child(2) { margin-top: 5px } li:only-child { padding: 1px }
    .open li { font-size: 20px } [data-mode=wide] b { width: 9px } [data-mode] > ul { margin-left: 3px } li + .next { color: lime } li ~ .late { color: teal }
    .card:hover b { color: gold } b:focus { color: pink } .card:focus-within { padding: 7px } ul:has(.mark) { border-top: 1px solid } i:empty { height: 4px }
    li::before { content: counter(item) } li { counter-increment: item } b::after { content: attr(title) "!" } input:disabled { opacity: .5 } fieldset b { color: navy }
    @media (prefers-color-scheme: dark) { .card b { background-color: black } } p { width: 50% } p b:not(.open b) { color: silver }
    </style>
    <div id=card class=card><ul id=list><li id=one>1</li><li id=two>2</li><li id=three>3</li></ul><p id=text><b id=bold title=t>b</b><i id=icon></i></p></div>
    <fieldset id=set><input id=field placeholder=x><b id=other>o</b></fieldset>
    HTML, 1280, false);
$part = static fn(string $id) => $page->document->findDescendant(static fn($node) => $node->attribute('id') === $id);
$describe = static fn(?Phpromium\Dom\Node $node) => $node === null ? null : [$node->style, $node->placeholderStyle, $node->text, $node->before === null ? null : [$node->before->style, $node->before->children[0]->text], $node->after === null ? null : [$node->after->style, $node->after->children[0]->text]];
$styles = static fn(): array => array_map($describe, $page->document->composedDescendants());
$bold = $part('bold');
foreach ([
    'nothing' => static fn() => null,
    'class of an ancestor' => static fn() => $part('card')->setAttribute('class', 'card open'),
    'attribute of an ancestor' => static fn() => $part('card')->setAttribute('data-mode', 'wide'),
    'attribute value' => static fn() => $part('card')->setAttribute('data-mode', 'narrow'),
    'new last child' => static fn() => $part('list')->append(new Phpromium\Dom\Node('li', ['id' => 'four', 'class' => 'next late mark'])),
    'removed first child' => static fn() => $part('one')->detach(),
    'class of a sibling' => static fn() => $part('two')->setAttribute('class', 'late'),
    'hover' => static fn() => Phpromium\Css\InteractionState::hover($bold),
    'focus' => static fn() => $page->focus($bold),
    'hover elsewhere' => static fn() => Phpromium\Css\InteractionState::hover($part('field')),
    'child of an empty element' => static fn() => $part('icon')->append(Phpromium\Dom\Node::text('x')),
    'generated text' => static fn() => $bold->setAttribute('title', 'other'),
    'moved element' => static fn() => $part('set')->append($bold),
    'inline style' => static fn() => $part('set')->setAttribute('style', 'font-size:30px'),
    'disabled ancestor' => static fn() => $part('set')->setAttribute('disabled', ''),
    'color scheme' => static fn() => ColorScheme::set(ColorScheme::current() === ColorScheme::DARK ? ColorScheme::LIGHT : ColorScheme::DARK),
] as $name => $change) {
    $page->refresh();
    $change();
    $name === 'color scheme' ? $page->applyColorScheme() : $page->refresh();
    $reused = $styles();
    foreach ($page->document->composedDescendants() as $element) {
        $element->styled = $element->lineage = null;
    }
    $page->refresh();
    $check("reused styles follow a change of $name", $reused == $styles());
}
Phpromium\Css\InteractionState::hover(null);
$page->focus(null);
$page = new Phpromium\Browser\Page(new Phpromium\Net\HttpClient(), 'https://example.com/', <<<'HTML'
    <!DOCTYPE html><style>
    .flex { display: flex; gap: 4px } .grid { display: grid; grid-template-columns: auto 1fr } .left { float: left; width: 80px } .right { float: right; margin: 9px }
    .pin { position: absolute; right: 3px; bottom: 2px } .near { position: relative; min-height: 30px } .columns { column-count: 2 } .big { font-size: 24px } .gap { margin: 17px 0 }
    .none { display: none } .inline { display: inline-block } .inside { list-style-position: inside } .tall { height: 50% } .clear { clear: both } .fixed { position: fixed; top: 5px }
    table { border-collapse: collapse } td { border: 2px solid; padding: 3px }
    </style>
    <div class=near><p class=gap>alpha beta gamma</p><div class=left>float</div><p class=gap>delta <b>epsilon</b> zeta</p><div class=pin>pinned</div></div>
    <div class=flex><div>one</div><div class=near>two<span class=pin>x</span></div><div>three four five</div></div>
    <div class=grid><div>cell</div><div><p>wide cell</p></div><div class=right>r</div><div>last</div></div>
    <ol><li>first</li><li class=inside>second</li><li><p>third</p></li></ol>
    <table><tr><td>a</td><td>b c</td></tr><tr><td colspan=2><div>d</div></td></tr></table>
    <div class=columns><p>column text that is long enough to break into lines</p><p>more text here</p><div>end</div></div>
    <div style="height:90px"><div class=tall><i>half</i></div></div>
    HTML, 1000, false);
$describeItem = static function (object $item): array {
    $values = [$item::class];
    foreach (get_object_vars($item) as $name => $value) {
        $values[$name] = $value instanceof Phpromium\Dom\Node ? (in_array($value, $value->parent->children ?? [], true) ? spl_object_id($value) : $value->tag . $value->text) : (is_scalar($value) || $value === null ? $value : null);
    }

    return $values;
};
$classes = ['', 'flex', 'grid', 'left', 'right', 'pin', 'near', 'columns', 'big', 'gap', 'none', 'inline', 'inside', 'tall', 'clear', 'fixed'];
$random = new Random\Randomizer(new Random\Engine\Mt19937(7));
$mismatches = $keptCount = 0;
for ($round = 0; $round < 400; $round++) {
    $elements = array_values(array_filter($page->document->findDescendant(static fn($node) => $node->tag === 'body')->descendants(), static fn($node) => $node->isElement() && $node->tag !== 'body'));
    $target = $elements[$random->getInt(0, count($elements) - 1)];
    $other = $elements[$random->getInt(0, count($elements) - 1)];
    match ($random->getInt(0, 5)) {
        0, 1 => $target->setAttribute('class', $classes[$random->getInt(0, count($classes) - 1)]),
        2 => $target->append(Phpromium\Dom\Node::text(' word' . $round)),
        3 => $target->append(new Phpromium\Dom\Node(['div', 'p', 'span', 'li', 'td'][$random->getInt(0, 4)]))->append(Phpromium\Dom\Node::text("new $round")),
        4 => $target->contains($other) || $other->contains($target) ? null : $target->append($other),
        5 => count($elements) > 40 && count($target->descendants()) < 20 ? $target->detach() : null,
    };
    $page->refresh();
    $fresh = new Phpromium\Layout\LayoutEngine($page->images, 1000);
    $fresh->run($page->root());
    $keptCount += count(array_filter($elements, static fn($node) => $node->box !== null));
    $mismatches += $fresh->height === $page->layout->height && array_map($describeItem, $fresh->items) === array_map($describeItem, $page->layout->items) ? 0 : 1;
}
$check('kept boxes give the layout of fresh ones', $mismatches === 0 && $keptCount > 0);
$mismatches === 0 || print("mismatches: $mismatches\n");
$press(ord('q'), 4);
$check('ctrl+q', $read('isRunning') === false);
exit($failures === 0 ? 0 : 1);
