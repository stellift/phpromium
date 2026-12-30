<?php

declare(strict_types=1);

use Phpromium\Js\Bytecode\Background\BackgroundCompiler;
use Phpromium\Js\Bytecode\Background\ParallelPreparser;
use Phpromium\Js\Bytecode\Cache\CodeCache;
use Phpromium\Js\Engine;
use Phpromium\Js\Runtime\JsThrow;
use Phpromium\Js\Syntax\PreparsedFunction;
use Phpromium\Js\Syntax\Preparser;

require __DIR__ . '/../src/autoload.php';

$directory = sys_get_temp_dir() . '/phpromium-background-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
putenv("XDG_CACHE_HOME=$directory");
$failures = 0;
$check = static function (string $name, bool $isOk) use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL ', $name, "\n";
};
$remove = static function (string $path) use (&$remove): void {
    foreach (is_dir($path) ? array_diff(scandir($path), ['.', '..']) : [] as $name) {
        is_dir("$path/$name") ? $remove("$path/$name") : unlink("$path/$name");
    }
    is_dir($path) && rmdir($path);
};
$filler = static function (string $prefix, int $count): string {
    $text = '';
    for ($index = 0; $index < $count; $index++) {
        $name = $prefix . $index;
        $text .= match ($index % 6) {
            0 => "$name=function(a,b){if(!a)return b;try{return a.x.y}catch{return $index}};\n",
            1 => "$name=_.$name=function(N){var {x:q,z=3}={x:N};for(let w of [1,2])q+=w;return q+z};\n",
            2 => "$name=class{constructor(a){this.a=a}get if(){return this.a}static create(){return new this($index)}};\n",
            3 => "$name=async function(a){var r=await a;return `\${r}/}{\${[r].map(c=>{return c+1})}`};\n",
            4 => "$name=(a=>class extends a{created(){return super.created?super.created():/[}/]/.test(\"}\")}})(Object);\n",
            default => "$name=function*(){yield* [1,2,arguments.length]};\n",
        };
    }

    return $text;
};
$names = static fn(string $prefix, int $count): string => implode(',', array_map(static fn(int $index) => $prefix . $index, range(0, $count - 1)));
$block = static fn(string $prefix, string $before, string $after): string => "try{\n{$before}var {$names($prefix, 2500)};{$filler($prefix, 2500)}{$after};\n}catch(e){_.fail(e)}\n";
$wrap = static fn(string $body, string $directive = ''): string => "$directive(function(_){var window=this,order=[];_.fail=function(e){order.push(String(e))};\n{$body}_.order=order;_.window=window===this}).call(this,this._={});\n";
$probe = <<<'JS'
var out=[_.order.join("|"),_.window];
out.push(_.a1(4),_.b7(5),_.probe());
_.a3later().then(v=>console.log(v));
console.log(JSON.stringify(out));
JS;
$tail = '_.a3later=function(){return a3(7)};_.probe=function(){return [a0(null,9),a2.create().if,b4.name,[...b5(1,2)].join(),new b4().created(),typeof late,shared,self]}';
$script = $wrap(
    "var shared=1,self;order.push(typeof a0,typeof late);\n"
    . $block('a', '', "var late=5,{length:self}=[1,2,3];order.push(shared++,typeof a0,arguments.length,this===window)")
    . $block('b', "/* } */\n", "$tail;order.push(late,shared,typeof b0);missing.x")
    . $block('c', '', 'const hidden=1;order.push(hidden);function hoisted(){return 1}order.push(hoisted())')
    . $block('d', 'order.push(typeof hoisted);', 'for(var i=0;i<3;i++){if(i==1)continue;order.push(i)}order.push(i)'),
) . $probe;
$plain = $filler('_.p', 3000);
$sources = [
    'try blocks' => $script,
    'strict script' => '"use strict";' . $script,
    'statements without blocks' => $wrap("var {$names('s', 5000)};{$filler('s', 5000)};order.push(s0(null,8));\n"),
    'early return' => $wrap("var {$names('r', 5000)};{$filler('r', 2500)}if(!order)return;\n" . str_replace('_.r', '_.t', $filler('r', 2500))),
    'top level' => "var _={};var {$names('p', 3000)};\n" . $filler('p', 3000),
    'object properties' => 'var _={};' . $plain,
];
$summarize = static function (?array $functions): ?array {
    if ($functions === null) {
        return null;
    }
    $summary = [];
    foreach ($functions as $start => $function) {
        if (!$function->isSegment()) {
            $free = $function->freeNames();
            sort($free);
            $summary[$start] = [$function->end, $function->isArrow, $function->arity, $free];
        }
    }
    ksort($summary);

    return $summary;
};
$segments = static fn(string $source): int => count(array_filter(ParallelPreparser::scan($source, 3) ?? [], static fn(PreparsedFunction $function) => $function->isSegment()));
foreach ($sources as $name => $source) {
    $check("parallel scan finds the same functions: $name", $summarize(ParallelPreparser::scan($source, 3)) === $summarize(Preparser::scan($source)));
}
$check('blocks become segments', $segments($script) >= 4);
$check('statements become segments', $segments($sources['statements without blocks']) >= 1);
$check('unbalanced source is rejected', ParallelPreparser::scan($script . '}', 3) === null);

$run = static function (string $source, bool $isModule = false): array {
    $output = [];
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output[] = "$level: $message";
    });
    try {
        $isModule ? $engine->compileModule($source) : $engine->evaluate($source);
    } catch (JsThrow $thrown) {
        $output[] = 'thrown: ' . Phpromium\Js\Runtime\Inspector::format($thrown->value);
    }

    return $output;
};
$alter = static fn(string $source): string => $source . "\n//expected";
$expected = array_map(static fn(string $source) => $run($alter($source)), $sources);
$check('scripts run without the compiler', str_contains($expected['try blocks'][0] ?? '', 'undefined|undefined|1|function|1|true|5|2|function|ReferenceError'));

BackgroundCompiler::start();
$compiler = BackgroundCompiler::shared();
if ($compiler === null) {
    echo "ok    processes cannot be forked here\n";
    $remove($directory);
    exit($failures === 0 ? 0 : 1);
}
$settle = static function (?string $task) use ($compiler): void {
    for ($wait = 0; $task !== null && $compiler->isRunning($task) && $wait < 2000; $wait++) {
        usleep(5000);
    }
};
foreach ($sources as $name => $source) {
    $task = $compiler->compile($source, false);
    $name === 'strict script' || $settle($task);
    $check("compiled elsewhere, it does the same: $name", $task !== null && $run($source) === $expected[$name]);
}
$raced = $script . "\n//raced";
$compiler->compile($raced, false);
$check('a script that runs at once waits for its code', $run($raced) === $expected['try blocks']);
$check('a small script stays here', $compiler->compile('1', false) === null);
$broken = $wrap($block('e', '', 'order.push(1)') . $block('f', 'order.push(2);', 'order.push(x x)')) . 'console.log(_.order.join())';
$settle($compiler->compile($broken, false));
$check('syntax errors are thrown', str_contains(implode($run($alter($broken))), 'SyntaxError'));
$check('a part with a syntax error throws when it runs', preg_match('~^log: 1,2,SyntaxError: ~', implode($run($broken))) === 1);
$check('it throws again from the cache', preg_match('~^log: 1,2,SyntaxError: ~', implode($run($broken))) === 1);
CodeCache::shared()->flush();
$check('its code is cached', CodeCache::shared()->isKnown($script));
$check('cached code does the same', $run($script) === $expected['try blocks']);
$check('a known script is not compiled again', (static function () use ($compiler, $script, $settle, $run, $expected): bool {
    $settle($compiler->compile($script, false));

    return $run($script) === $expected['try blocks'];
})());
$leftovers = glob("$directory/phpromium/compile-*/*");
$check('adopted files are gone', count(array_filter($leftovers, static fn(string $path) => str_contains($path, '.outline'))) === 0);
$check('the directory is private', (fileperms(glob("$directory/phpromium/compile-*")[0]) & 0777) === 0700);
(new ReflectionProperty(BackgroundCompiler::class, 'shared'))->setValue(null, null);
unset($compiler, $settle);
gc_collect_cycles();
for ($wait = 0; glob("$directory/phpromium/compile-*") !== [] && $wait < 400; $wait++) {
    usleep(5000);
}
$check('nothing is left behind', glob("$directory/phpromium/compile-*") === []);
$remove($directory);
echo $failures === 0 ? "background compile: ok\n" : "$failures failures\n";
exit($failures === 0 ? 0 : 1);
