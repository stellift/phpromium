<?php

declare(strict_types=1);

use Phpromium\Browser\Page;
use Phpromium\Css\Color;
use Phpromium\Css\ColorScheme;
use Phpromium\Css\InteractionState;
use Phpromium\Css\Length;
use Phpromium\Css\MediaQuery;
use Phpromium\Css\Selector;
use Phpromium\Css\SheetParser;
use Phpromium\Css\StyleImpact;
use Phpromium\Css\Stylesheet;
use Phpromium\Css\SupportsQuery;
use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Html\Parser;
use Phpromium\Layout\Display\BorderItem;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\ImageSource;
use Phpromium\Net\HttpClient;

require __DIR__ . '/../src/autoload.php';

Viewport::$width = 1280;
Viewport::$height = 800;
$failures = 0;
$check = static function (string $name, mixed $actual, mixed $expected = true) use (&$failures): void {
    $isOk = $actual === $expected;
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL  ', $name, $isOk ? '' : ': got ' . var_export($actual, true) . ', expected ' . var_export($expected, true), "\n";
};
$render = static function (string $css, string $body, string $base = 'https://example.com/css/'): Node {
    $document = Parser::parseDocument("<html><body>$body</body></html>", true);
    $stylesheet = new Stylesheet();
    $stylesheet->replaceSheets([SheetParser::parse($css, $base)], [], $base);
    $stylesheet->apply($document->elements()[0]);

    return $document;
};
$byId = static fn(Node $document, string $id): Node => array_find($document->descendants(), static fn(Node $node) => $node->attribute('id') === $id);
$style = static fn(string $css, string $property, string $body = '<div id=x class="a b"></div>'): mixed => $byId($render($css, $body), 'x')->style[$property] ?? null;
$matches = static function (string $selector, string $body) use ($render): string {
    $found = [];
    foreach ($render("$selector{order:7}", $body)->descendants() as $node) {
        if (($node->style['order'] ?? null) === '7') {
            $found[] = $node->attribute('id') ?? $node->tag;
        }
    }

    return implode(' ', $found);
};

$generated = $render(
    '#x::before{content:"\201C a" attr(data-n) "\"";color:red}#x:after{content:"";display:block}#y::before{content:none}#z::after{content:"b";display:none}
    ol{counter-reset:i}li{counter-increment:i}li::before{content:counters(i,".") ") "}',
    '<div id=x data-n=5><i>t</i></div><p id=y><p id=z><ol><li id=l1><li id=l2><ol><li id=l3></ol></ol><q id=q>k</q>',
);
$check('before: strings, escapes and attr()', $byId($generated, 'x')->before->children[0]->text, "\u{201c}a5\"");
$check('before: own style', $byId($generated, 'x')->before->style['color'], 'red');
$check('before: text inherits', $byId($generated, 'x')->before->children[0]->style['color'], 'red');
$check('after: legacy syntax and empty content', [$byId($generated, 'x')->after->children[0]->text, $byId($generated, 'x')->after->style['display']], ['', 'block']);
$check('before: parent is the origin', $byId($generated, 'x')->before->parent, $byId($generated, 'x'));
$check('before: not among the children', count($byId($generated, 'x')->children), 1);
$check('content none', $byId($generated, 'y')->before, null);
$check('display none', $byId($generated, 'z')->after, null);
$check('counters', $byId($generated, 'l3')->before->children[0]->text, '2.1) ');
$check('quotes', $byId($generated, 'q')->before->children[0]->text, "\u{201c}");

$list = '<ul id=u><li id=a class=k>1<li id=b>2<li id=c class=k>3<li id=d>4</ul>';
$mixed = '<div id=m><p id=p1></p><b id=b1></b><p id=p2>x</p><b id=b2></b></div>';
foreach ([
    ['li:nth-child(2n+1)', $list, 'a c'], ['li:nth-last-child(-n+2)', $list, 'c d'], ['li:nth-child(2 of .k)', $list, 'c'],
    ['li:nth-child(even)', $list, 'b d'], ['li:not(:first-child, .k)', $list, 'b d'], ['li.k + li', $list, 'b d'], ['li.k ~ li.k', $list, 'c'],
    ['#m p:nth-of-type(2)', $mixed, 'p2'], ['#m :first-of-type', $mixed, 'p1 b1'], ['#m :last-of-type', $mixed, 'p2 b2'], ['#m :only-of-type', '<div id=m><p id=p></p><b></b><b></b></div>', 'p'],
    ['#m :nth-last-of-type(2)', $mixed, 'p1 b1'], ['#m p:empty', $mixed, 'p1'], ['div:has(> p:empty)', $mixed, 'm'], ['ul:has(b)', $list, ''],
    ['li:has(+ .k)', $list, 'b'], ['p:has(~ b)', $mixed, 'p1 p2'], ['ul:has(.k:last-child, #d)', $list, 'u'],
    [':is(ul, ol) > :where(.k)', $list, 'a c'], ['p:lang(pt)', '<div lang=pt-BR><p id=p></div><p lang=en id=e>', 'p'],
    ['input:placeholder-shown', '<input id=i placeholder=q><input id=j placeholder=q value=v>', 'i'],
    ['[data-a="X" i]', '<i id=1 data-a=x></i><i id=2 data-a=y></i>', '1'], ['[data-a=X]', '<i id=1 data-a=x></i>', ''], ['[data-a$="b"]', '<i id=1 data-a=ab></i>', '1'],
    ['[class*=\ k-]', '<i id=1 class="a k-1"></i><i id=2 class="k-1"></i>', '1'],
    ['input:disabled', '<input id=i disabled><input id=j>', 'i'], ['.sm\:x', '<i id=1 class="sm:x"></i>', '1'], ['.\31 0', '<i id=1 class="10"></i>', '1'],
    ['a:link', '<a id=1 href=x></a><a id=2></a>', '1'], ['p:hover', $mixed, ''], ['#nope, p#p1', $mixed, 'p1'], ['*|p#p1', $mixed, 'p1'],
] as [$selector, $body, $expected]) {
    $check("selector $selector", $matches($selector, $body), $expected);
}
$check('monospace shrinks the default size', $style('', 'font-size', '<div><code id=x></code></div>'), 13.0);
$check('monospace shrinks relative sizes', $style('div{font-size:2em}code{font-size:1em}', 'font-size', '<div><code id=x></code></div>'), 26.0);
$check('monospace keeps pixel sizes', $style('div{font-size:20px}', 'font-size', '<div><code id=x></code></div>'), 20.0);
$check('a second family turns monospace scaling off', $style('code{font-family:monospace,monospace}', 'font-size', '<div><code id=x></code></div>'), 16.0);
$check('leaving monospace restores the size', $style('b{font-family:serif}', 'font-size', '<code><b id=x></b></code>'), 16.0);
$check('root relative sizes ignore monospace', $style('code{font-family:X,monospace;font-size:.875rem}', 'font-size', '<pre><code id=x></code></pre>'), 14.0);
$check('calculated sizes ignore monospace', $style('code{font-size:calc(1em + 2px)}', 'font-size', '<div><code id=x></code></div>'), 18.0);
$check('percentages scale back outside monospace', $style('code{font-family:X;font-size:87.5%}', 'font-size', '<pre><code id=x></code></pre>'), 14.0);
$check('invalid selector drops only its rule', $style('.a{order:1}.a:bogus,.a{order:2}.a >{order:3}.b::{order:4}', 'order'), '1');
$check('unknown pseudo-class is invalid', Selector::parseList('a:nope'), null);
$check('forgiving :is()', $style('.a:is(:bogus,.b){order:5}', 'order'), '5');
$check('specificity: id over classes', $style('#x{order:1}.a.b{order:2}', 'order'), '1');
$check('specificity: :where() adds nothing', $style('.a{order:1}:where(#x){order:2}', 'order'), '1');
$check('specificity: :is() takes the highest', $style(':is(#x,p){order:1}.a.b{order:2}', 'order'), '1');

$hover = $render('div:hover p{order:1}input:focus{order:2}div:focus-within{order:3}p:active{order:4}', '<div id=d><p id=p>t</p><input id=i></div>');
$sheet = new Stylesheet();
$sheet->replaceSheets([SheetParser::parse('div:hover p{order:1}input:focus{order:2}div:focus-within{order:3}p:active{order:4}')], [], '');
$order = static function (string $id) use ($sheet, $hover, $byId): ?string {
    $sheet->apply($hover->elements()[0]);

    return $byId($hover, $id)->style['order'] ?? null;
};
$check('hover reports a change', InteractionState::hover($byId($hover, 'p')));
$check('hover reports no change', InteractionState::hover($byId($hover, 'p')), false);
$check('hover', $order('p'), '1');
InteractionState::hover(null);
$check('hover ends', $order('p'), null);
InteractionState::focus($byId($hover, 'i'));
$check('focus', $order('i'), '2');
$check('focus-within', $order('d'), '3');
InteractionState::focus(null);
InteractionState::activate($byId($hover, 'p'));
$check('active', $order('p'), '4');
InteractionState::activate(null);

$host = $byId($render('', '<div id=h class=on><span id=s class=t></span></div>'), 'h');
$shadow = new Node('#shadow-root');
$host->shadowRoot = $shadow;
$shadow->host = $host;
$inner = $shadow->append(new Node('p', ['class' => 't']));
$document = $host->parent->parent->parent;
$shadowSheet = SheetParser::parse(':host{order:1;color:red}:host(.on){flex-grow:2}:host(.off){flex-grow:3}:host-context(body) p{z-index:4}:host(.on) .t{opacity:.5}.t{order:6}::slotted(.t){order:9}');
$scoped = new Stylesheet();
$scoped->replaceSheets([SheetParser::parse('.t{z-index:1}#h{order:8}')], [spl_object_id($shadow) => [$shadowSheet]], '');
$scoped->apply($document->elements()[0]);
$check('document wins over :host', $host->style['order'], '8');
$check(':host applies', $host->style['color'], 'red');
$check(':host()', $host->style['flex-grow'], '2');
$check(':host-context()', $inner->style['z-index'], '4');
$check(':host() as an ancestor', $inner->style['opacity'], '.5');
$check('document styles stay out of the shadow tree', $inner->style['order'], '6');
$check('shadow tree inherits from the host', $inner->style['color'], 'red');
$host->shadowRoot = null;
$scoped->apply($document->elements()[0]);
$check('shadow styles stay out of the document', $byId($document, 's')->style['order'] ?? null, null);

foreach ([
    ['background:url(i.png) no-repeat center / cover, linear-gradient(red, blue) #123', 'background-image', 'url("https://example.com/css/i.png"), linear-gradient(red, blue)'],
    ['background:url(i.png) no-repeat center / cover, linear-gradient(red, blue) #123', 'background-size', 'cover, auto'],
    ['background:url(i.png) no-repeat center / cover, linear-gradient(red, blue) #123', 'background-position', 'center, 0% 0%'],
    ['background:url(i.png) no-repeat center / cover, linear-gradient(red, blue) #123', 'background-color', '#123'],
    ['background:red;background:none', 'background-color', 'transparent'], ['background:#fff url(data:image/png;base64,AA==)', 'background-image', 'url("data:image/png;base64,AA==")'],
    ['border-radius:1px 2px 3px/4px', 'border-bottom-left-radius', '2px 4px'], ['border-radius:50%', 'border-top-left-radius', '50%'],
    ['border:1px solid', 'border-left-color', 'currentcolor'], ['border:thin dashed red', 'border-top-width', '1px'], ['border:none', 'border-top-style', 'none'],
    ['border-inline-start:2px solid red', 'border-left-width', '2px'], ['inset:1px 2px', 'left', '2px'], ['inset-inline:3px', 'right', '3px'],
    ['margin-inline:auto 4px', 'margin-right', '4px'], ['margin-inline-start:4px', 'margin-left', '4px'], ['padding-block:1px 2px', 'padding-bottom', '2px'],
    ['inline-size:9px', 'width', '9px'], ['box-shadow:0 1px 2px currentcolor;color:red', 'box-shadow', '0 1px 2px red'],
    ['flex:1', 'flex-basis', '0%'], ['flex:none', 'flex-shrink', '0'], ['flex:2 3 10px', 'flex-shrink', '3'], ['flex-flow:column wrap', 'flex-wrap', 'wrap'],
    ['place-items:center start', 'justify-items', 'start'], ['gap:1px 2px', 'column-gap', '2px'],
    ['overflow:hidden', 'overflow-y', 'hidden'], ['overflow-x:auto', 'overflow-y', 'auto'], ['overflow:hidden scroll', 'overflow', 'hidden scroll'],
    ['grid-area:1 / 2 / span 3 / 4', 'grid-row-end', 'span 3'], ['grid-area:main', 'grid-column-end', 'main'], ['grid-column:2 / -1', 'grid-column-end', '-1'],
    ['grid-template:"a b" 40px "c d" / 1fr 2fr', 'grid-template-rows', '40px auto'], ['grid-template:"a b" 40px "c d" / 1fr 2fr', 'grid-template-areas', '"a b" "c d"'],
    ['grid:auto-flow dense 10px / 1fr 1fr', 'grid-auto-flow', 'row dense'], ['grid-template-columns:repeat(2, [x] minmax(0, 1fr))', 'grid-template-columns', 'repeat(2, [x] minmax(0, 1fr))'],
    ['translate:1px 2px;scale:2;transform:rotate(3deg)', 'transform', 'translate(1px, 2px) scale(2) rotate(3deg)'],
    ['-webkit-transform:scale(2)', 'transform', 'scale(2)'], ['width:10px;width:-moz-available', 'width', '10px'], ['width:100%;width:round(up,100%,1px)', 'width', 'round(up,100%,1px)'],
    ['display:block;display:-ms-grid', 'display', 'block'], ['display:-webkit-box;-webkit-line-clamp:2', 'display', 'block'], ['display:-webkit-flex', 'display', 'flex'],
    ['font-weight:clamp(400, 700, 900)', 'font-weight', '700'], ['font-weight:calc(2 * 800)', 'font-weight', '1000'],
    ['letter-spacing:.5em;font-size:20px', 'letter-spacing', '10px'], ['font:italic bold 12px/2 "My Font", serif', 'font-weight', '700'], ['font:italic bold 12px/2 "My Font", serif', 'line-height', '2'],
    ['font:italic bold 12px/2 "My Font", serif', 'font-families', '"My Font", serif'], ['font-size:2em;line-height:1.5em', 'line-height', '48px'], ['z-index:calc(1 + 2)', 'z-index', '3'], ['opacity:50%', 'opacity', '0.5'], ['white-space:nowrap;white-space:wrap', 'white-space', 'normal'],
    ['text-decoration:underline dotted red', 'text-decoration-color', 'red'], ['text-decoration:underline dotted red', 'text-decoration', 'underline'],
    ['color:rgb(0 0 0/env(nope,.5))', 'color', 'rgb(0 0 0/.5)'], ['padding-bottom:env(safe-area-inset-bottom)', 'padding-bottom', '0px'],
    ['mask:url(m.svg) center/contain no-repeat', 'mask-size', 'contain'], ['aspect-ratio:16/9', 'aspect-ratio', '16/9'], ['content:"a;b}"', 'content', '"a;b}"'],
] as [$declarations, $property, $expected]) {
    $check("$declarations > $property", $style(".a{{$declarations}}", $property), $expected);
}

$child = '<div class=p><div id=x class=a></div></div>';
$check('inherit', $style('.p{width:5px}.a{width:inherit}', 'width', $child), '5px');
$check('initial', $style('.p{color:red}.a{color:initial}', 'color', $child), '#000');
$check('unset inherits', $style('.p{color:red}.a{color:blue;color:unset}', 'color', $child), 'red');
$check('revert', $style('.a{display:flex}#x{display:revert}', 'display', $child), 'block');
$check('all: unset', $style('.a{width:5px;color:red}#x{all:unset;height:2px}', 'width', $child), null);
$check('all keeps what follows', $style('.a{width:5px}#x{all:unset;height:2px}', 'height', $child), '2px');
$check('important', $style('.a{order:1!important}#x{order:2}', 'order'), '1');
$check('currentcolor inherits as computed', $style('.p{color:red}.a{color:currentcolor}', 'color', $child), 'red');

$check('var with fallback', $style('.a{--w:var(--none, 3px);width:var(--w)}', 'width'), '3px');
$check('var inherits and overrides', $style('.p{--c:red;--d:var(--c)}.a{--c:blue;color:var(--d);background:var(--c)}', 'color', $child), 'red');
$check('var in shorthand', $style('.a{--m:1px 2px;margin:var(--m)}', 'margin-left'), '2px');
$check('var cycle is invalid', $style('.a{--a:var(--b);--b:var(--a);width:4px;width:var(--a)}', 'width'), null);
$check('var missing resets', $style('.p{color:red}.a{color:var(--none)}', 'color', $child), 'red');
$check('var case-sensitive names', $style('.a{--Aa:1px;--aa:2px;width:var(--Aa)}', 'width'), '1px');
$check('@property initial value', $style('@property --z{syntax:"<length>";inherits:false;initial-value:7px}.p{--z:1px}.a{width:var(--z)}', 'width', $child), '7px');

foreach ([
    ['oklch(62.8% 0.2577 29.23)', [255, 0, 0, 1.0]], ['oklab(100% 0 0)', [255, 255, 255, 1.0]], ['hsl(120deg 100% 25% / 50%)', [0, 128, 0, .5]], ['hsla(240,100%,50%,.25)', [0, 0, 255, .25]],
    ['rgb(10 20 30 / .5)', [10, 20, 30, .5]], ['rgb(100%, 0%, 0%)', [255, 0, 0, 1.0]], ['color-mix(in srgb, red, blue)', [128, 0, 128, 1.0]],
    ['color-mix(in srgb, #fff 20%, transparent)', [255, 255, 255, .2]], ['color-mix(in oklab, white, black)', [99, 99, 99, 1.0]], ['hwb(0 0% 0%)', [255, 0, 0, 1.0]],
    ['lab(100% 0 0)', [255, 255, 255, 1.0]], ['lch(0% 0 0)', [0, 0, 0, 1.0]], ['color(srgb 1 0.5 0)', [255, 128, 0, 1.0]], ['color(display-p3 1 1 1)', [255, 255, 255, 1.0]],
    ['rgb(from #102030 r g b / 50%)', [16, 32, 48, .5]], ['papayawhip', [255, 239, 213, 1.0]], ['#abcd', [170, 187, 204, 221 / 255]], ['nope', null], ['#12', null],
] as [$source, $expected]) {
    $check("color $source", Color::parse($source), $expected);
}

foreach ([
    ['(width >= 600px)', true], ['(400px <= width <= 700px)', false], ['(min-width:600px) and (max-width:1300px)', true], ['not all and (min-width:600px)', false], ['print', false],
    ['screen and (orientation:landscape)', true], ['(prefers-color-scheme:dark)', false], ['not (prefers-color-scheme:dark)', true], ['(min-aspect-ratio:13/9)', true],
    ['(hover:none), (pointer:fine)', true], ['((min-width:600px) and (max-width:839.9px))', false], ['(min-width:9999px) or (hover)', true], ['(-webkit-min-device-pixel-ratio:2)', false],
    ['(min-resolution:1dppx)', true], ['(unknown:1)', false], ['not (unknown:1)', false], ['(forced-colors:active)', false], ['', true], ['only screen and (max-width:80em)', true],
] as [$query, $expected]) {
    $check("media $query", MediaQuery::matches($query), $expected);
}
foreach ([
    ['(display:grid)', true], ['not (display:grid)', false], ['(display:grid) and (not (display:inline-grid))', false], ['(display:nope)', false], ['(nope:1px)', false], ['selector(:has(a))', true],
    ['selector(:bogus)', false], ['(-webkit-line-clamp:1)', true], ['(color:oklch(0 0 0)) or (nope:1)', true], ['(--x:1)', true], ['(aspect-ratio:1/1)', true], ['not ((-webkit-mask-image:none) or (mask-image:none))', false],
    ['(backdrop-filter:blur(1px)) and (filter:none) and (-webkit-clip-path:none)', true], ['(mix-blend-mode:multiply)', false],
] as [$query, $expected]) {
    $check("supports $query", SupportsQuery::matches($query), $expected);
}
$check('@media, @supports and nesting', $style('@media (width>1px){@supports (display:grid){.a{order:1}}}', 'order'), '1');
$check('@container', $style('@container side (max-width:300px){.a{order:1}}@container(max-width:_max($b)){.a{order:2}}@container (min-width:300px){.a{flex-grow:3}}', 'order'), null);
$containerPage = new Page(new HttpClient(), 'https://example.com/', '<style>.w{container-type:inline-size;padding:10px}.n{container:side / inline-size}.i{color:red}@container (min-width:400px){.i{color:blue}.i::before{content:"x"}}@container side (width < 300px){.i{order:1}}@container (height > 1px){.i{order:2}}</style><div class=w style="width:376px"><p class=i>a</p></div><div class=w style="width:500px"><p class=i>b</p></div><div class=n style="width:200px"><p class=i>c</p></div><p class=i>d</p>', 1280, false);
$check('container queries', array_map(static fn(Node $node) => [$node->style['color'], $node->style['order'] ?? null, $node->before !== null], array_values(array_filter($containerPage->document->descendants(), static fn(Node $node) => $node->tag === 'p'))), [['red', null, false], ['blue', null, true], ['red', '1', false], ['red', null, false]]);
$check('nesting with &', $style('.a{order:1;&.b{order:2}}', 'order'), '2');
$check('nesting without &', $style('.p{order:9;.a{order:3}}', 'order', $child), '3');
$check('nesting with a parent list', $style('.q,.p{> .a{order:4}}', 'order', $child), '4');
$check('nesting with & at the end', $style('.a{.p &{order:5}}', 'order', $child), '5');
$check('nested @media', $style('.a{@media (width>1px){order:6;&:not(.q){flex-grow:1}}}', 'order'), '6');
$check('layers lose to unlayered', $style('.a{order:1}@layer u{#x{order:2}}', 'order'), '1');
$check('layer order', $style('@layer one,two;@layer two{.a{order:2}}@layer one{#x{order:1}}', 'order'), '2');
$check('important inverts layers', $style('@layer one,two;@layer two{.a{order:2!important}}@layer one{.a{order:1!important}}', 'order'), '1');
$check('comments and strings', $style('/*}*/.a{/*;*/order:1;content:"/";}.b{flex-grow:2}', 'flex-grow'), '2');
$check('finished animation', $style('@keyframes in{from{opacity:0}to{opacity:1}}.a{opacity:0;animation:in .2s ease forwards}', 'opacity'), '1');
$check('root font size', [$style('html{font-size:10px}.a{font-size:1.4rem}', 'font-size'), Length::resolve('2rem', 16, 0)], [14.0, 20.0]);
$check('root font size returns', [$style('.a{font-size:1.5rem}', 'font-size'), Length::resolve('2rem', 16, 0)], [24.0, 32.0]);
$check('viewport units', Length::resolve('10vmin', 16, 0), 80.0);
$check('round()', Length::resolve('round(up, 11px, 5px)', 16, 0), 15.0);

$declared = $render('', '<p id=d><template shadowrootmode=open><b id=i>in</b><slot></slot></template>out</p><p id=n><template>x</template></p>');
$check('declarative shadow root', [array_column($byId($declared, 'd')->shadowRoot->children, 'tag'), $byId($declared, 'd')->textContent(), $byId($declared, 'n')->shadowRoot], [['b', 'slot'], 'out', null]);

$marked = $render('', '<p id=q><?lit$1$>a<!b></p>');
$check('processing instructions become comments', array_column($byId($marked, 'q')->children, 'text'), ['?lit$1$', 'a', 'b']);
$parted = $render('x-a::part(label){order:1}#k::part(label icon):not(.z){order:2}[part=label]{order:3}x-a::part(label)::after{content:"x"}', '<x-a id=k><template shadowrootmode=open><style>.l{order:9;flex-grow:4}</style><b part="icon label" class=l></b><i part=label></i><u></u></template></x-a><p part=label id=o></p>');
$parts = array_filter($byId($parted, 'k')->shadowRoot->children, static fn($node) => $node->tag !== 'style');
$check('::part', [array_map(static fn($node) => $node->style['order'] ?? null, array_values($parts)), array_values($parts)[0]->after !== null, $byId($parted, 'o')->style['order']], [['2', '1', null], true, '3']);

$quoted = '.a{background-image:url("data:image/svg+xml;utf8,<svg width=\\"2\\"></svg>")}';
$check('escapes in url()', Phpromium\Paint\Style\BackgroundLayer::fromStyle(['color' => '#000', 'background-image' => $style($quoted, 'background-image')], 'background')[0]->url, 'data:image/svg+xml;utf8,<svg width="2"></svg>');

$faces = SheetParser::parse('@font-face{font-family:"My Font";src:local("X"),url(f.woff2) format("woff2"),url("f.ttf");font-weight:100 900;font-style:italic;size-adjust:95%}', 'https://example.com/css/a.css')->fontFaces;
$check('@font-face', [$faces[0]->family, $faces[0]->weight, $faces[0]->style, $faces[0]->sizeAdjustment, $faces[0]->sources], ['My Font', '100 900', 'italic', 0.95, [
    ['url' => 'https://example.com/css/f.woff2', 'format' => 'woff2'], ['url' => 'https://example.com/css/f.ttf', 'format' => ''],
]]);

$contained = '<style>.n{container:n/inline-size;width:250px}.w{container-type:inline-size}@container (min-width:500px){p{order:1}}@container n (width<300px){p{order:2}}@container other (width>0px){p{order:3}}@container (height>0px){p{order:4}}@container n (width<300px){@container (width>200px){p{flex-grow:5}}}</style>'
    . '<div class=w><p id=wide></p></div><div class=n><p id=narrow></p></div><p id=free></p>';
$page = new Page(new HttpClient(), 'file:///contained.html', $contained, 1280, false);
$orders = static fn() => array_map(static fn(string $id) => $byId($page->document, $id)->style['order'] ?? null, ['wide', 'narrow', 'free']);
$check('container queries', [$orders(), $byId($page->document, 'narrow')->style['flex-grow'] ?? null], [['1', '2', null], '5']);
$page->resize(400);
$check('container queries after a resize', $orders(), [null, '2', null]);

$unitStyles = '<style>.c{container-type:inline-size}.t{width:50cqw;font-size:calc(5cqw + 2px)}#deep{--k:20cqb;width:10cqw;height:var(--k)}</style>';
$units = $unitStyles . '<div class=c style="width:300px"><p class=t id=small></p></div><div class=c style="width:500px"><p class=t id=large></p></div><p class=t id=loose></p>'
    . '<div style="container-type:size;width:400px;height:200px"><div class=c style="width:100px"><p id=deep></p></div></div>';
$page = new Page(new HttpClient(), 'file:///units.html', $units, 1280, false);
$sizes = static fn(string $id) => array_slice($page->layout->bounds($byId($page->document, $id)), 2);
$check('container units', [$sizes('small')[0], $sizes('large')[0], $sizes('loose')[0], $sizes('deep')], [150.0, 250.0, 640.0, [10.0, 40.0]]);
$check('container units in fonts', $byId($page->document, 'large')->style['font-size'], 27.0);

$folder = __DIR__ . '/web/css';
$page = new Page(new HttpClient(), "file://$folder/index.html", file_get_contents("$folder/index.html"), 1280, false);
$check('@import and <link>', [$byId($page->document, 'x')->style['order'], $byId($page->document, 'x')->style['flex-grow'], $byId($page->document, 'x')->style['z-index']], ['3', '2', '1']);
$check('@import with a false condition', $byId($page->document, 'x')->style['opacity'] ?? null, null);
$page->document->find('style')->styleText = '#x{order:12}';
$page->refresh();
$check('stylesheet changed by a script', $byId($page->document, 'x')->style['order'], '12');

$openInScheme = static function (string $scheme, string $markup): Page {
    ColorScheme::set($scheme);

    return new Page(new HttpClient(), 'https://example.com/', $markup, 1280, false);
};
$switchTo = static function (Page $page, string $scheme): StyleImpact {
    ColorScheme::set($scheme);

    return $page->applyColorScheme();
};
$values = static fn(Page $page, string $id, string ...$properties) => array_map(static fn(string $property) => $byId($page->document, $id)->style[$property] ?? null, $properties);

$schemePage = $openInScheme('light', '<style>#a{color:red}@media (prefers-color-scheme:dark){#a{color:blue}.p>span{background-color:teal}#b::before{color:lime}}@media (prefers-color-scheme:light){#a{order:1}}@media (min-width:1px){@media not (prefers-color-scheme:dark){#c{opacity:.5}}}.p{@media (prefers-color-scheme:dark){fill:red}}@media print and (prefers-color-scheme:dark){#a{order:7}}#b::before{content:"x"}</style><p id=a>a</p><p id=b>b</p><div id=c class=p><span id=d>d</span></div>');
$read = static fn() => [...$values($schemePage, 'a', 'color', 'order'), ...$values($schemePage, 'c', 'opacity', 'fill'), ...$values($schemePage, 'd', 'background-color', 'fill'), $byId($schemePage->document, 'b')->before->style['color']];
$inLight = ['red', '1', '.5', null, null, null, '#000'];
$check('scheme queries in light', $read(), $inLight);
$check('a changed order needs layout', $switchTo($schemePage, 'dark'), StyleImpact::Layout);
$check('scheme queries in dark', $read(), ['blue', null, null, 'red', 'teal', 'red', 'lime']);
$check('the same scheme changes nothing', $switchTo($schemePage, 'dark'), StyleImpact::None);
$switchTo($schemePage, 'light');
$check('scheme queries back in light', $read(), $inLight);

foreach ([
    'a page without scheme rules' => ['#a{order:1}', StyleImpact::None],
    'colors and variables' => ['@media (prefers-color-scheme:dark){:root{--x:1px}#a{color:red;background:blue;border-color:lime}}', StyleImpact::Paint],
    'a size' => ['@media (prefers-color-scheme:dark){#a{width:5px}}', StyleImpact::Layout],
    'a size before an element' => ['@media (prefers-color-scheme:dark){#a::before{width:5px}}', StyleImpact::Layout],
    'a size of other elements' => ['@media (prefers-color-scheme:dark){#a{color:red}#a[title$=x]{width:5px}}', StyleImpact::Paint],
    'only the color-scheme property' => [':root{color-scheme:light dark}', StyleImpact::Paint],
] as $name => [$css, $expected]) {
    $check("expected impact of $name", $openInScheme('light', "<style>$css</style><p id=a title=y>a</p>")->stylesheet->expectSchemeImpact(), $expected);
}

$paintPage = $openInScheme('light', '<style>#a{color:red}@media (prefers-color-scheme:dark){#a{color:blue}table{border-color:lime}i{background:navy}i::after{color:lime}}i::after{content:"x"}table{border-collapse:collapse}td{border:1px solid;border-color:inherit}</style><p id=a>text<table><tr><td>c</table><i>f</i>');
$colors = static fn() => array_values(array_filter(array_map(static fn(DisplayItem $item) => $item instanceof TextItem || $item instanceof RectangleItem ? $item->color : ($item instanceof BorderItem ? $item->borders : null), $paintPage->layout->items)));
$lightColors = $colors();
$layout = $paintPage->layout;
$height = $layout->height;
$check('changed colors only need paint', $switchTo($paintPage, 'dark'), StyleImpact::Paint);
$repainted = $colors();
$paintPage->refresh();
$check('repainted colors equal a new layout', [$repainted == $colors(), $repainted == $lightColors, $paintPage->layout->height], [true, false, $height]);
$switchTo($paintPage, 'light');
$check('repainted colors return', $colors() == $lightColors, true);

$plain = $openInScheme('dark', '<p id=t>x<a id=a href=x>l</a><input id=i>');
$check('dark needs permission of the page', [$values($plain, 't', 'color'), Color::parse($values($plain, 'a', 'color')[0]), $values($plain, 'i', 'background-color', 'used-color-scheme')], [['#000'], [0, 0, 238, 1.0], ['field', null]]);
$darkControls = ['#fff', '#fff', '#3b3b3b', '#858585'];
$lightControls = ['#000', 'fieldtext', 'field', '#767676'];
foreach ([
    'color-scheme:light dark' => [':root{color-scheme:light dark}', '', $darkControls, $lightControls],
    'color-scheme:dark' => [':root{color-scheme:dark}', '', $darkControls, $darkControls],
    'color-scheme:only light' => [':root{color-scheme:only light}', '', $lightControls, $lightControls],
    'color-scheme with unknown names' => [':root{color-scheme:sepia dark}', '', $darkControls, $darkControls],
    'color-scheme:sepia' => [':root{color-scheme:sepia}', '', $lightControls, $lightControls],
    'meta color-scheme' => ['', '<meta name="Color-Scheme" content="dark light">', $darkControls, $lightControls],
    'normal uses the meta' => [':root{color-scheme:normal}', '<meta name=color-scheme content=dark>', $darkControls, $darkControls],
    'the property wins over the meta' => [':root{color-scheme:light}', '<meta name=color-scheme content=dark>', $lightControls, $lightControls],
    'the first valid meta wins' => ['', '<meta name=color-scheme content="a!"><meta name=color-scheme content=light><meta name=color-scheme content=dark>', $lightControls, $lightControls],
] as $name => [$css, $head, $inDark, $inLight]) {
    $schemed = $openInScheme('dark', "$head<style>$css</style><p id=t>x<input id=i>");
    $controls = static fn() => [...$values($schemed, 't', 'color'), ...$values($schemed, 'i', 'color', 'background-color', 'border-top-color')];
    $check("$name in dark", $controls(), $inDark);
    $switchTo($schemed, 'light');
    $check("$name in light", $controls(), $inLight);
}
$nested = $openInScheme('dark', '<style>:root{--x:light-dark(red,blue)}</style><div style="color-scheme:dark"><span id=s>x</span><a id=a href=x>l</a><b id=b style="color:initial">z</b><i id=v style="color:var(--x)">v</i></div><i id=w style="color:var(--x)">w</i>');
$check('a nested scheme keeps the inherited color', [...$values($nested, 's', 'color'), ...$values($nested, 'a', 'color'), ...$values($nested, 'b', 'color'), ...$values($nested, 'v', 'color'), ...$values($nested, 'w', 'color')], ['#000', '#9e9eff', '#fff', 'blue', 'red']);
$functions = '<style>:root{color-scheme:light dark}#t{background:light-dark(rgb(1,2,3), rgb(4,5,6));border:1px solid light-dark(lime,teal);box-shadow:0 0 1px canvastext;animation-name:canvas}</style><p id=t>x';
$check('light-dark() and system colors in dark', $values($openInScheme('dark', $functions), 't', 'background-color', 'border-top-color', 'box-shadow', 'animation-name'), ['rgb(4,5,6)', 'teal', '0 0 1px #fff', 'canvas']);
$check('light-dark() and system colors in light', $values($openInScheme('light', $functions), 't', 'background-color', 'border-top-color', 'box-shadow'), ['rgb(1,2,3)', 'lime', '0 0 1px canvastext']);
$descriptors = $openInScheme('light', '<style>@media (prefers-color-scheme:dark){@keyframes k{to{opacity:.2}}}@media (prefers-color-scheme:light){@keyframes k{to{opacity:.7}}}#a{animation:k 1s forwards}</style><p id=a>');
$opacity = $values($descriptors, 'a', 'opacity');
$switchTo($descriptors, 'dark');
$check('keyframes in scheme queries', [...$opacity, ...$values($descriptors, 'a', 'opacity')], ['.7', '.2']);
$picture = $openInScheme('light', '<picture><source media="(prefers-color-scheme:dark)" srcset="dark.png"><img id=i src="light.png"></picture>');
$sources = [ImageSource::of($byId($picture->document, 'i'))->reference, $switchTo($picture, 'dark'), ImageSource::of($byId($picture->document, 'i'))->reference];
$check('picture sources follow the scheme', $sources, ['light.png', StyleImpact::Layout, 'dark.png']);
ColorScheme::set('light');
foreach ([
    'imports' => ['<link rel=stylesheet href="scheme.css">', ['1', '5']],
    'links' => ['<style>#x{order:1}</style><link rel=stylesheet href="scheme-dark.css" media="(prefers-color-scheme:dark)">', ['4', '5']],
] as $name => [$head, $inDark]) {
    ColorScheme::set('light');
    $linkedPage = new Page(new HttpClient(), "file://$folder/index.html", "$head<p id=x>", 1280, false);
    $orders = [$values($linkedPage, 'x', 'order', 'flex-grow')];
    foreach (['dark', 'light'] as $scheme) {
        $switchTo($linkedPage, $scheme);
        $orders[] = $values($linkedPage, 'x', 'order', 'flex-grow');
    }
    $check("$name follow the scheme", $orders, [['1', null], $inDark, ['1', null]]);
}

echo $failures === 0 ? "css: ok\n" : "css: $failures failed\n";
exit($failures === 0 ? 0 : 1);
