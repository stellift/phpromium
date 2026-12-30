<?php

declare(strict_types=1);

use Phpromium\Js\Bytecode\Cache\CodeCache;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Engine;
use Phpromium\Js\Interpreter;
use Phpromium\Js\Jit\Maglev\MaglevTier;
use Phpromium\Js\Jit\TierManager;
use Phpromium\Js\Modules\Module;
use Phpromium\Js\Modules\ModuleGraph;
use Phpromium\Js\Runtime\ScriptAborted;

require __DIR__ . '/../src/autoload.php';

$directory = sys_get_temp_dir() . '/phpromium-code-cache-' . bin2hex(random_bytes(6));
putenv("XDG_CACHE_HOME=$directory");
$failures = 0;
$check = static function (string $name, bool $isOk) use (&$failures): void {
    $failures += $isOk ? 0 : 1;
    echo $isOk ? 'ok    ' : 'FAIL  ', $name, "\n";
};
$functions = '';
for ($index = 0; $index < 400; $index++) {
    $functions .= "function f$index(a, { b = $index } = {}) { const inner = () => { total += a + b; return x => x + total; }; return inner()(1); }\n";
}
$source = <<<JS
    (function () { let total = 0;
    $functions
    class Base { #secret = 7; static made = 0; constructor() { Base.made++; } get secret() { return this.#secret + total; } }
    class Derived extends Base { label = 'd'; *steps() { yield* [1, 2, this.secret]; } }
    const all = [f0, f1, f2, f3, f4, f5, f6, f7, f8, f9, f10, f11, f12, f13, f14, f15, f16, f17, f18, f19, f20, f21, f22, f23, f24, f25, f26, f27, f28, f29];
    const table = [1, -2, 0.5, 'x', null, undefined, !0, [1, [2]], { a: 1, b: { c: [] } }];
    table[7][1].push(3); table[8].b.c.push(1);
    let sum = 0; for (let i = 0; i < globalThis.used; i++) sum += all[i](i);
    const tag = (strings, ...values) => strings.raw.join('|') + values.join();
    let caught = ''; try { null.x; } catch (error) { caught = error.constructor.name; }
    console.log(JSON.stringify([sum, [...new Derived().steps()], Base.made, table, tag`a\${1}b`, caught, f3.length, f3.toString().length, typeof f399, f399(1)]));
    })();
    JS;
$run = static function (int $used) use ($source): string {
    $output = '';
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output .= $message;
    });
    $engine->evaluate("globalThis.used = $used");
    $engine->evaluate($source);
    CodeCache::shared()->flush();

    return $output;
};
$files = static fn(): array => glob("$directory/phpromium/code/*");

$evaluate = static function (string $body): string {
    $output = '';
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output .= $message;
    });
    $engine->evaluate('function body() {' . $body . "\n} console.log(JSON.stringify(body()));" . str_repeat(' ', 20_000));

    return $output;
};
$check('scans called and parenthesized superclasses', $evaluate(<<<'JS'
    const mixin = Base => class extends (Base || Array) { size() { return this.length; } };
    const pass = (Base, options) => Base;
    class A extends (globalThis.Missing || Array) { constructor() { super(3); } size() { return this.length; } }
    class B extends mixin(Array) { twice() { return this.size() * 2; } }
    class C extends pass(class extends pass(B) { thrice() { return this.size() * 3; } }, { a() { return 1; } }) { constructor() { super(1, 2); } }
    return [new A().size(), new B(1, 2, 3).twice(), new C().thrice(), new C().twice()];
    JS) === '[3,6,6,4]');
$check('scans variables named "of"', $evaluate(<<<'JS'
    const [a, b] = [() => 3, 0], c = () => 8, d = () => 2, e = () => 5;
    const size = () => { var of = a(), ready = !!of; of = 12 / of / 2; return [of, ready]; };
    const other = () => { var first = 1, of = c(), last = d(); return first + of + last; };
    const loop = () => { let sum = 0; for (var of of [e()]) sum += of; return sum; };
    return [size(), other(), loop()];
    JS) === '[[2,true],11,5]');

foreach ([true, false] as $hasPhpTier) {
    TierManager::$isPhpEnabled = $hasPhpTier;
    $output = '';
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output .= $message;
    });
    $engine->evaluate('const step = value => { let sum = 0; for (let i = 0; i < 3; i++) sum += value; return sum; }; const first = count => { let sum = 0; for (let i = 0; i < count; i++) sum += step(i); return sum; }; const second = count => { let sum = 0; for (let i = 0; i < count; i++) sum += step(i) + first(2); return sum; }; first(5000);' . str_repeat(' ', 20_000));
    for ($round = 0; $round < 3; $round++) {
        CodeCache::shared()->releaseUnusedInstructions();
        $engine->evaluate('console.log([step(0.5), second(3000), first(3000), step("a")].join());');
    }
    $check('compiles functions whose bytecode was released' . ($hasPhpTier ? ' with the PHP tier' : ''), $output === str_repeat('1.5,13504500,13495500,0aaa', 3));
}
TierManager::$isPhpEnabled = false;

$engine = new Engine(static fn() => null);
try {
    $engine->runTask(static fn() => $engine->evaluate('function retry() { try { retry(); } catch { retry(); } } retry();'));
    $abortion = '';
} catch (ScriptAborted $aborted) {
    $abortion = $aborted->getMessage();
}
$check('stops scripts that keep overflowing the stack', str_contains($abortion, 'too many stack overflows'));
$check('interpreter numbers opcodes like the compiler', (new ReflectionClass(Interpreter::class))->getConstants() == (new ReflectionClass(Op::class))->getConstants());
CodeCache::shared()->flush();
$check('stores small scripts', count($files()) > 0);
array_map(unlink(...), $files());
$first = $run(20);
$check('runs without a stored copy', str_contains($first, '"TypeError"'));
$check('stores one file', count($files()) === 1);
$check('gives the same result from the stored copy', $run(20) === $first);
$grown = $run(30);
$check('compiles functions missing in the stored copy', $grown !== $first);
$check('gives the same result after growing', $run(30) === $grown && $run(20) === $first);
$check('stored copy matches a fresh run', (static function () use ($run, $files, $grown): bool {
    array_map(unlink(...), $files());

    return $run(30) === $grown;
})());
[$file] = $files();
$content = file_get_contents($file);
foreach (['truncated' => substr($content, 0, 1000), 'empty' => '', 'altered' => substr_replace($content, '~', intdiv(strlen($content), 2), 1), 'foreign' => str_repeat('x', 5000)] as $name => $damaged) {
    file_put_contents($file, $damaged);
    $check("recovers from a file that is $name", $run(30) === $grown && file_get_contents($file) !== $damaged);
}
$check('leaves no partial files', count($files()) === 1);

array_map(unlink(...), $files());
$runModule = static function (): mixed {
    $engine = new Engine(static fn() => null);
    $padding = implode("\n", array_map(static fn(int $index) => "const f$index = () => { return $index; };", range(0, 800)));
    $calls = implode(' + ', array_map(static fn(int $index) => "f$index()", range(0, 40)));
    $code = $engine->compileModule("export let total = 0; export { f3 as third }; export const add = value => { total += value + f3(); };\n$padding\nadd($calls);");
    $module = new Module($engine, $code, $engine->nativeFunction('import', 1, static fn() => null), $engine->newObject());
    $engine->runTask(static fn() => ModuleGraph::evaluate($engine, $module));
    CodeCache::shared()->flush();

    return $module->namespace->get('total');
};
$check('runs a module from the stored copy', $runModule() === 823 && count($files()) === 1 && $runModule() === 823);

array_map(unlink(...), $files());
$padding = implode("\n", array_map(static fn(int $index) => "function p$index() { return $index; }", range(0, 2500)));
$variantSource = static fn(string $flags, string $names, string $extra = ''): string => <<<JS
    (function () {
    var table = {}; var index = 5; var letters = ['x', 'y', 'z', 'u', 'v', 'w', 't'];
    $padding
    function lists() { table.flags=[0x0, $flags, 7]; table.names=[["a", '$names'],["b"]]; table.text="$names and more".split(' ');$extra
    return table; }
    function unused() { return [98765]; }
    console.log(JSON.stringify(lists()), lists.toString().split('\\n')[0], p7() + p2500());
    })();
    JS;
$runVariant = static function (string $flags, string $names, string $extra = '') use ($variantSource): string {
    $output = '';
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output .= $message;
    });
    $engine->evaluate($variantSource($flags, $names, $extra));
    CodeCache::shared()->flush();

    return $output;
};
$expect = static fn(string $flags, int $number, string $names, string $extra = ''): string => sprintf(
    '{"flags":[0,%1$d,7],"names":[["a","%2$s"],["b"]],"text":["%2$s","and","more"]} function lists() { table.flags=[0x0, %3$s, 7]; table.names=[["a", \'%2$s\'],["b"]]; table.text="%2$s and more".split(\' \');%4$s 2507', $number, $names, $flags, $extra);
$check('runs a large script', $runVariant('0x2000', 'one') === $expect('0x2000', 8192, 'one') && count($files()) === 2);
$modified = $files();
$check('reuses the code of a script with other lists', $runVariant('0x20000', 'another') === $expect('0x20000', 131072, 'another') && $files() === $modified);
$describeAll = static function (CodeObject $code) use (&$describeAll): array {
    $code->ensureBytecode();

    return [serialize([$code->instructions, $code->literals, $code->constants, $code->initialRegisters]), ...array_merge(...array_map($describeAll, $code->children))];
};
$changedCode = CodeCache::shared()->find($variantSource('0x20000', 'another'));
$described = $describeAll($changedCode);
$changedCode->storage->releaseUnusedInstructions();
$changedCode->storage->releaseUnusedInstructions();
$check('keeps the other lists after releasing bytecode', $changedCode->instructions === null && str_contains(implode($described), 'another') && $describeAll($changedCode) === $described);
CodeCache::shared()->flush();
$runCopies = static fn(string $second): string => $runVariant('0x2000', 'one', "\ntable.first=[3, 'copy'];\ntable.second=$second;\nfor (const copy of [[4, 'loop']]) table.third=copy;");
$copies = $runCopies("[3, 'copy']");
$modified = $files();
$check('changes the right one of equal lists', str_contains($copies, '"first":[3,"copy"],"second":[3,"copy"]') && str_contains($runCopies("[8, 'other']"), '"first":[3,"copy"],"second":[8,"other"]') && $files() === $modified);
$check('keeps the stored script unchanged', $runVariant('0x2000', 'one') === $expect('0x2000', 8192, 'one') && $files() === $modified);
$check('compiles a script with other code', $runVariant('0x2000', 'one', ' p1();') === $expect('0x2000', 8192, 'one', ' p1();') && count($files()) > count($modified));
$check('compiles a script with another index', $runVariant('0x2000', 'one', ' letters[3];') === $expect('0x2000', 8192, 'one', ' letters[3];')
    && $runVariant('0x2000', 'one', ' letters[4];') === $expect('0x2000', 8192, 'one', ' letters[4];'));

array_map(unlink(...), $files());
$hotSource = <<<'JS'
    (function () {
    const letters = ['x', 'y']; let calls = 0;
    function literal(a) { return { a, list: [a, 1], fixed: { deep: 'd' }, half: 0.5, none: null }; }
    function template() { const list = [1, , 'three', null, -0]; list.push(calls); return list.length + 'é'; }
    function closure(step) { let total = 0; for (let i = 0; i < 3; i++) { const add = () => { total += step + i; return total; }; add(); } return total; }
    function rest(first, ...others) { return arguments.length + others.length + first; }
    function text(value) { let result = ''; for (const letter of letters) result += letter + value; return result.replace(/x/g, '_'); }
    function guarded(value) { try { return value.name.length; } catch (error) { return error.constructor.name; } finally { calls++; } }
    function classes(value) { class Pair { constructor(x) { this.x = x; } get twice() { return this.x * 2; } } return new Pair(value).twice; }
    function receiver() { return this === globalThis; }
    function add(a, b) { return a + b; }
    function copy(object) { return { ...object, [object.a + 'k']: 1 }; }
    function first(value) { return literal(value).list[0]; }
    let result;
    for (let i = 0; i < globalThis.rounds; i++) result = [literal(i % 5), template(), closure(i % 7), rest(i % 3, 1, 2), text(i % 4), guarded(i % 2 ? null : { name: 'n' }), classes(i % 9), receiver(), add(i, 0.5), copy({ a: i % 2 }), first('f')];
    console.log(JSON.stringify([result, add('a', { toString: () => 'b' }), add(2 ** 31, 1), first(null), text(undefined), guarded(undefined), calls]));
    })();
    JS . str_repeat(' ', 20_000);
$runHot = static function (int $rounds, string $source): string {
    $output = '';
    $engine = new Engine(static function (string $level, string $message) use (&$output): void {
        $output .= $message;
    });
    $engine->evaluate("globalThis.rounds = $rounds");
    $engine->evaluate($source);
    CodeCache::shared()->flush();

    return $output;
};
TierManager::$isNativeEnabled = false;
$variant = str_replace("['x', 'y']", "['x', 'z']", $hotSource);
$expected = ['variant' => $runHot(1200, $variant), 1 => $runHot(1, $hotSource), 1200 => $runHot(1200, $hotSource)];
TierManager::$isNativeEnabled = true;
array_map(unlink(...), $files());
$check('runs hot functions in native code', $runHot(1200, $hotSource) === $expected[1200]);
$countNatives = static function (CodeObject $code) use (&$countNatives): int {
    return count($code->storedNatives) + array_sum(array_map($countNatives, $code->children));
};
$check('stores native code', !MaglevTier::isSupported() || $countNatives(CodeCache::shared()->find($hotSource)) >= 11);
$check('runs stored native code', $runHot(1200, $hotSource) === $expected[1200] && $runHot(1, $hotSource) === $expected[1]);
$check('runs stored native code of a similar script', $runHot(1200, $variant) === $expected['variant'] && $runHot(1200, $hotSource) === $expected[1200]);
TierManager::$isNativeEnabled = false;
$check('ignores stored native code without the native tier', $runHot(1200, $hotSource) === $expected[1200]);
TierManager::$isNativeEnabled = true;

array_map(unlink(...), $files());
rmdir("$directory/phpromium/code");
rmdir("$directory/phpromium");
rmdir($directory);
echo $failures === 0 ? "code cache: ok\n" : "code cache: $failures failures\n";
exit($failures === 0 ? 0 : 1);
