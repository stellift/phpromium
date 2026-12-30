<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Phpromium\Browser\Browser;
use Phpromium\Dom\Node;
use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Net\HttpClient;
use Phpromium\Net\NetworkProcess;
use Phpromium\Net\Request;
use Phpromium\Net\Response;
use Phpromium\Net\Transfer;
use Phpromium\Web\Scripts\ScriptCompilation;

$cache = sys_get_temp_dir() . '/phpromium-network-' . bin2hex(random_bytes(6));
mkdir($cache, 0700);
putenv("XDG_CACHE_HOME=$cache");
$failures = 0;
$check = static function (string $name, bool $isOk, string $details = '') use (&$failures): void {
    echo $isOk ? "ok    $name\n" : "FAIL  $name $details\n";
    $failures += $isOk ? 0 : 1;
};
$remove = static function (string $path) use (&$remove): void {
    foreach (is_dir($path) ? array_diff(scandir($path), ['.', '..']) : [] as $name) {
        is_dir("$path/$name") ? $remove("$path/$name") : unlink("$path/$name");
    }
    is_dir($path) && rmdir($path);
};

$port = 20000 + getmypid() % 20000;
$server = proc_open([PHP_BINARY, '-n', '-S', "127.0.0.1:$port", __DIR__ . '/web/scripts-server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PHP_CLI_SERVER_WORKERS' => '4']);
for ($attempt = 0; $attempt < 100 && !@fsockopen('127.0.0.1', $port); $attempt++) {
    usleep(20000);
}
$origin = "http://127.0.0.1:$port";

BackgroundCompiler::start();
$compiler = BackgroundCompiler::shared();
$directory = $compiler->directory;
NetworkProcess::start($directory, static function (Request $request, Response $response) use ($compiler): ?string {
    $compiler->nameTasks('network-');

    return ScriptCompilation::prepare($request, $response);
});
$client = new HttpClient();
$start = static fn(string $path): Transfer => $client->start(new Request("$origin$path", scriptKind: ScriptCompilation::SCRIPT));
$fetch = static function (string $path) use ($client, $start): Transfer {
    $transfer = $start($path);
    $client->finish($transfer);

    return $transfer;
};

$client->cookies->store("$origin/", 'known=2; Path=/');
$client->cookies->store("$origin/", 'gone=3; Path=/');
$check('cookies are sent', $fetch('/cookies')->response?->body === 'known=2; gone=3');
$check('cookies come back', $client->cookies->header("$origin/") === 'known=2; added=1', $client->cookies->header("$origin/"));
$check('new cookies are sent', $fetch('/cookies')->response?->body === 'known=2; added=1');
$moved = $fetch('/redirect');
$check('redirects are followed', $moved->response?->body === 'moved' && $moved->response->url === "$origin/moved?x=1" && $moved->request->url === "$origin/moved?x=1");
$check('missing scripts keep their status', $fetch('/missing')->response?->status === 404);
$unreachable = $client->start(new Request('http://127.0.0.1:1/', scriptKind: ScriptCompilation::SCRIPT));
$client->finish($unreachable);
$check('errors are reported', $unreachable->error !== null && $unreachable->response === null);
$check('nothing is active afterwards', !$client->isActive());
$large = $fetch('/large');
$check('a large script arrives whole', str_ends_with($large->response?->body ?? '', "console.log(large());\n") && strlen($large->response->body) > 260000);
$check('its compilation has started', str_starts_with($large->preparation ?? '', 'network-'), (string) $large->preparation);
$check('its file is gone', glob("$directory/*.body") === []);
$forgotten = $start('/late-large');
$client->cancel($forgotten);
$check('a canceled transfer is not active', !$client->isActive());
$fetch('/moved');
usleep(600000);
$fetch('/moved');
$check('it never finishes and leaves no file', !$forgotten->isDone() && glob("$directory/*.body") === []);

$many = array_map(static fn(int $index): Transfer => $client->start(new Request("$origin/half?$index", headers: ['X-Padding' => str_repeat('x', 3000)])), range(1, 400));
array_walk($many, $client->finish(...));
$check('many transfers at once do not block each other', array_all($many, static fn(Transfer $transfer) => strlen($transfer->response?->body ?? '') === 60000));

$browser = new Browser(800, 600, true);
(new ReflectionMethod($browser, 'navigate'))->invoke($browser, new Request("$origin/page"));
(new ReflectionProperty($browser, 'scripts'))->getValue($browser)->settle(1.0);
$result = (new ReflectionProperty($browser, 'page'))->getValue($browser)->document->findDescendant(static fn(Node $node) => $node->attribute('id') === 'out')->textContent();
$check('scripts do not wait for style sheets that they add', $result === 'function,200,true,50', $result);

$interrupted = $start('/late-large');
$channel = (new ReflectionProperty(NetworkProcess::class, 'channel'))->getValue(NetworkProcess::shared());
stream_socket_shutdown($channel->stream, STREAM_SHUT_RDWR);
$client->finish($interrupted);
$check('transfers survive the end of the process', $interrupted->hasSucceeded() && NetworkProcess::shared() === null);
$check('later transfers do without it', $fetch('/moved')->response?->body === 'moved');

(new ReflectionProperty(BackgroundCompiler::class, 'shared'))->setValue(null, null);
unset($compiler, $browser);
gc_collect_cycles();
for ($wait = 0; is_dir($directory) && $wait < 400; $wait++) {
    usleep(5000);
    clearstatcache();
}
$check('nothing is left behind', !is_dir($directory));
proc_terminate($server);
$remove($cache);
exit($failures === 0 ? 0 : 1);
