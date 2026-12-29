<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Phpromium\Browser\Browser;
use Phpromium\Browser\Page;
use Phpromium\Dom\Node;
use Phpromium\Layout\HitTester;
use Phpromium\Net\HttpClient;
use Phpromium\Net\Request;
use Phpromium\Platform\TimingDisplay;

$failures = 0;
$check = static function (string $name, bool $isOk, string $details = '') use (&$failures): void {
    echo $isOk ? "ok    $name\n" : "FAIL  $name $details\n";
    $failures += $isOk ? 0 : 1;
};

$port = 20000 + getmypid() % 20000;
$server = proc_open([PHP_BINARY, '-n', '-S', "127.0.0.1:$port", __DIR__ . '/web/server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PHP_CLI_SERVER_WORKERS' => '8']);
for ($attempt = 0; $attempt < 100 && !@fsockopen('127.0.0.1', $port); $attempt++) {
    usleep(20000);
}

$browser = new Browser(800, 600, true);
$call = static fn(string $method, mixed ...$arguments): mixed => (new ReflectionMethod($browser, $method))->invoke($browser, ...$arguments);
$read = static fn(string $property): mixed => (new ReflectionProperty($browser, $property))->getValue($browser);
$page = static fn(): Page => $read('page');
$node = static fn(string $id): Node => $page()->document->findDescendant(static fn(Node $node) => $node->attribute('id') === $id);
$text = static fn(string $id): string => $node($id)->textContent();
$settle = static function (float $time = 0.3) use ($read, $call): void {
    $read('scripts')->settle($time);
    $call('followScriptNavigation');
    $call('update');
};
$point = static function (string $id) use ($page, $node, $read): array {
    [$x, $y, $width, $height] = $page()->layout->bounds($node($id), $read('scroll'));

    return [(int) ($x + $width / 2), (int) ($y + $height / 2) + 42];
};
$click = static function (string $id) use ($call, $point): void {
    [$x, $y] = $point($id);
    $call('press', 1, $x, $y);
    $call('release', 1, $x, $y);
    $call('update');
};

$client = new HttpClient();
$transfer = $client->start(new Request("http://127.0.0.1:$port/delay", timeout: 0.4));
$client->poll(0);
usleep(600000);
$client->finish($transfer);
$check('time spent in scripts is not a network timeout', $transfer->hasSucceeded(), $transfer->error?->getMessage() ?? '');

ob_start();
(new Browser(800, 600, true))->run("http://127.0.0.1:$port/busy", new TimingDisplay(800, 600));
$timeline = ob_get_clean();
preg_match_all('/^ *(\d+) ms  (?:first )?paint/m', $timeline, $paints);
$check('paints before and during a long script', count($paints[1]) >= 3 && $paints[1][0] < 1000 && $paints[1][1] < 2500, $timeline);

$start = microtime(true);
$call('navigate', new Request("http://127.0.0.1:$port/"));
$read('scripts')->settle(8.0);
foreach (explode("\n", trim($text('results'))) as $line) {
    [$status, $name, $details] = explode('|', $line, 3) + ['', '', ''];
    $check($name, $status === 'ok', $details);
}
$check('all network checks ran', $text('done') === 'done', $text('results'));
$check('scripts run in document order', $text('order') === 'head,slow,inline,deferred,ready,load', $text('order'));
$check('downloads run in parallel', (float) $text('parallel') < 700, $text('parallel') . ' ms');

$click('name');
$call('pressKey', new Phpromium\Browser\Key(ord('z'), 0));
$check('beforeinput, input and hover', $text('typed') === 'beforeinput z,input z', $text('typed'));
$call('movePointer', ...$point('target'));
$call('update');
$check('pointer events and :hover', str_contains($text('pointer'), 'mouseover') && $node('target')->style['color'] === '#ff0000', $text('pointer'));
$click('elsewhere');
$check('change fires when the field loses focus', str_ends_with($text('typed'), 'change z'), $text('typed'));

$click('route');
$check('pushState', str_ends_with($page()->url, '/route?x=1'));
$call('travel', -1);
$check('popstate restores the state', $text('state') === 'null' && str_ends_with($page()->url, "$port/"), $text('state') . ' ' . $page()->url);
$call('travel', 1);
$check('popstate delivers the state', $text('state') === '{"route":1}', $text('state'));

$click('send');
$settle();
$check('form is sent with POST', $text('request') === 'POST name=z&choice=b&go=1', $page()->document->textContent());
$check('referrer is sent', str_contains($text('referrer'), "127.0.0.1:$port"));

$call('navigate', new Request("http://127.0.0.1:$port/redirecting"));
$settle();
$check('script redirects are followed', str_ends_with($page()->url, '/form') && $text('request') === 'GET ', $page()->url);

$call('navigate', new Request("http://127.0.0.1:$port/late"));
$settle();
$check('a long task does not count as quiet time', $read('page')->title === 'late', $read('page')->title);

proc_terminate($server);
exit($failures === 0 ? 0 : 1);
