let failures = 0;
function check(name, actual, expected) {
  const a = JSON.stringify(actual), e = JSON.stringify(expected);
  if (a !== e) { failures++; console.log(`FAIL ${name}: ${a} != ${e}`); }
}
const show = value => typeof value === 'string' ? value : typeof value === 'bigint' ? `${value}n` : typeof value === 'symbol' || value === undefined ? String(value) : JSON.stringify(value);
async function transcript(name, body, expected) {
  const lines = [];
  await body((...values) => lines.push(values.map(show).join(' ')));
  expected.forEach((line, index) => check(`${name} ${index + 1}`, lines[index], line));
  check(`${name} length`, lines.length, expected.length);
}
function thrown(f) { try { f(); return 'none'; } catch (e) { return e.name; } }

check('precedence', [1 + 2 * 3, 2 ** 3 ** 2, (1, 2), -7 % 3, 7 / 2], [7, 512, 2, -1, 3.5]);
check('numbers', [0.1 + 0.2, 1e21, 1e-7, 123456789012345680000, 5e-324, 0xff, 1_000].join(), '0.30000000000000004,1e+21,1e-7,123456789012345680000,5e-324,255,1000');
check('bits', [1 << 31, -1 >>> 0, 5 & 3, 5 | 3, 5 ^ 3, ~5, 2 ** 32 >> 0, 2 ** 53 + 1], [-2147483648, 4294967295, 1, 7, 6, -6, 0, 9007199254740992]);
check('zero', [1 / -0, 1 / (0 * -1), Object.is(-0, 0)].map(String), ['-Infinity', '-Infinity', 'false']);
check('coercion', [1 + '2', '3' * '4', [] + {}, null == undefined, null === undefined, '1' == 1, NaN == NaN, [2] * 3], ['12', 12, '[object Object]', true, false, true, false, 6]);
check('truthy', [!!'0', !!'', !!0, !!NaN, !![], !!null], [true, false, false, false, true, false]);
check('string compare', ['10' < '9', 'a' < 'b', '10' < 9], [true, true, false]);
check('typeof', [typeof 1, typeof 'a', typeof null, typeof undefined, typeof nope, typeof (() => 1), typeof Symbol()], ['number', 'string', 'object', 'undefined', 'undefined', 'function', 'symbol']);
check('evaluation order', (() => { let a = 1; return a + (a = 5) + a; })(), 11);
check('nullish', [null ?? 1, 0 ?? 1, undefined?.x, ({ a: { b: 2 } }).a?.b, null?.[0]?.x.y], [1, 0, null, 2, null]);
{
  let x = null; x ??= 4; let y = 1; y &&= 9; let z = 0; z ||= 3;
  check('logical assignment', [x, y, z], [4, 9, 3]);
}
{
  const { a, b: { c = 5, ...others }, ...rest } = { a: 1, b: { d: 2, e: 3 }, f: 4, g: 5 };
  const [p, , q = 7, ...r] = [1, 2, undefined, 4, 5];
  let m = 1, n = 2; [m, n] = [n, m];
  check('destructuring', [a, c, others, rest, p, q, r, m, n], [1, 5, { d: 2, e: 3 }, { f: 4, g: 5 }, 1, 7, [4, 5], 2, 1]);
}
{
  const fs = []; for (let i = 0; i < 3; i++) fs.push(() => i);
  const gs = []; for (const k of [1, 2]) gs.push(() => k);
  var hs = []; for (var j = 0; j < 2; j++) hs.push(() => j);
  check('loop closures', [fs.map(f => f()), gs.map(f => f()), hs.map(f => f())], [[0, 1, 2], [1, 2], [2, 2]]);
  const seen = []; for (const x of [1, 2, 3].filter(y => y > 1)) seen.push(() => x);
  check('for-of source scope', seen.map(f => f()), [2, 3]);
}
function defaults(a, b = a + 1, ...rest) { return [a, b, rest, arguments.length]; }
check('parameters', [defaults(1), defaults(1, 2, 3, 4), defaults.length], [[1, 2, [], 1], [1, 2, [3, 4], 4], 1]);
check('this in arrows', ({ v: 3, f() { return [1].map(x => x + this.v); } }).f(), [4]);
check('arguments in arrows', (function () { return (() => arguments[0])(); })(8), 8);
check('hoisting', (function () { return typeof h + typeof v; function h() { } var v = 1; })(), 'functionundefined');
check('tdz', [thrown(() => { q; let q = 1; }), thrown(() => { const c = 1; c = 2; }), thrown(() => missing), thrown(() => null.x)], ['ReferenceError', 'TypeError', 'ReferenceError', 'TypeError']);
{
  const log = [];
  const f = () => { for (const i of [1, 2, 3]) { try { if (i === 2) return 'r' + i; log.push(i); } finally { log.push('f' + i); } } };
  check('finally return', [f(), log], ['r2', [1, 'f1', 'f2']]);
  const g = () => { try { throw 1; } catch (e) { return e; } finally { log.length = 0; } };
  check('catch return', [g(), log], [1, []]);
  const h = () => { outer: for (let i = 0; i < 3; i++) { for (let j = 0; j < 3; j++) { try { if (j === 1) continue outer; if (i === 2) break outer; log.push(i + '' + j); } finally { log.push('x'); } } } return log; };
  check('labels through finally', h(), ['00', 'x', 'x', '10', 'x', 'x', 'x']);
  check('nested rethrow', (() => { try { try { throw new RangeError('a'); } finally { log.push(1); } } catch (e) { return e.message + e.name; } })(), 'aRangeError');
  check('finally override', (() => { try { return 1; } finally { return 2; } })(), 2);
}
{
  const f = x => { const o = []; switch (x) { case 1: o.push('a'); case 2: o.push('b'); break; default: o.push('d'); case 3: o.push('c'); } return o.join(''); };
  check('switch', [f(1), f(2), f(3), f(9)], ['ab', 'b', 'c', 'dc']);
}
class Animal {
  #secret = 42; name; static count = 0; static { Animal.ready = true; }
  constructor(name) { this.name = name; Animal.count++; }
  get secret() { return this.#secret; } set secret(v) { this.#secret = v; }
  speak() { return this.name + ' makes noise'; }
  static create(n) { return new this(n); }
}
class Dog extends Animal {
  tricks = ['sit']; bark = () => this.name + ' barks';
  speak() { return super.speak() + ' woof'; }
  get [`dyn${1}`]() { return 'computed'; }
}
{
  const d = Dog.create('Rex'); d.secret = 7;
  check('classes', [d.speak(), d.secret, d.tricks, d.bark(), d.dyn1, Animal.count, Animal.ready, d instanceof Animal, Object.keys(d), Dog.name], ['Rex makes noise woof', 7, ['sit'], 'Rex barks', 'computed', 1, true, true, ['name', 'tricks', 'bark'], 'Dog']);
  check('class errors', [thrown(() => Animal()), thrown(() => new (class extends Animal { constructor() { } })())], ['TypeError', 'ReferenceError']);
  class MyError extends Error { constructor(m) { super(m); this.name = 'MyError'; } }
  const e = new MyError('boom'); check('error subclass', [e instanceof MyError, e instanceof Error, String(e)], [true, true, 'MyError: boom']);
  class Stack extends Array { top() { return this[this.length - 1]; } }
  const s = new Stack(); s.push(1, 2); check('array subclass', [s.top(), s.length], [2, 2]);
}
{
  function* gen() { const x = yield 1; try { yield x * 2; } catch (e) { yield 'caught ' + e; } return 'end'; }
  const g = gen(); check('generator', [g.next(), g.next(5), g.throw('E'), g.next(), g.next()], [{ value: 1, done: false }, { value: 10, done: false }, { value: 'caught E', done: false }, { value: 'end', done: true }, { done: true }]);
  function* fib() { let [a, b] = [0, 1]; while (true) { yield a;[a, b] = [b, a + b]; } }
  const out = []; for (const n of fib()) { if (n > 50) break; out.push(n); } check('infinite generator', out, [0, 1, 1, 2, 3, 5, 8, 13, 21, 34]);
  function* outer() { const r = yield* inner(); yield r; } function* inner() { yield 'i'; return 'ret'; } check('yield*', [...outer()], ['i', 'ret']);
  const it = { from: 1, to: 3, [Symbol.iterator]() { let c = this.from, t = this.to; return { next: () => c <= t ? { value: c++, done: false } : { value: undefined, done: true } }; } };
  check('iterables', [[...it], Math.max(...it), Array.from(it, x => x * 2)], [[1, 2, 3], 3, [2, 4, 6]]);
}
check('templates', [`a${1 + 1}b${`n${3}`}`, ((s, ...v) => s.raw.join('|') + v.join())`x\n${1}y`], ['a2bn3', 'x\\n|y1']);
check('getters', (() => { const o = { _v: 1, get v() { return this._v; }, set v(x) { this._v = x * 2; } }; o.v = 5; return [o.v, Object.keys(o)]; })(), [10, ['_v', 'v']]);
check('key order', Object.keys({ b: 1, 2: 1, a: 1, 1: 1 }), ['1', '2', 'b', 'a']);
check('for-in', (() => { const k = []; for (const x in { a: 1, b: 2 }) k.push(x); for (var i in [7, 8]) k.push(i); return k; })(), ['a', 'b', '0', '1']);
check('prototype', (() => { function P(x) { this.x = x; } P.prototype.get = function () { return this.x; }; return [new P(3).get(), new P(1) instanceof P, new P(1).constructor === P]; })(), [3, true, true]);
check('delete/in', (() => { const o = { a: 1 }; delete o.a; return ['a' in o, o.a, 'toString' in o]; })(), [false, null, true]);
check('regex literal after paren', (() => { if (true) /a/.test('a'); return 4 / 2 / 1; })(), 2);
check('comma/void', [void 0 === undefined, (1, 2, 3)], [true, 3]);
check('stack overflow', thrown(function f() { f(); }), 'RangeError');
check('call error', (() => { try { const o = {}; o.a.b(); } catch (e) { return e.message; } })(), "Cannot read properties of undefined (reading 'b')");
check('not a function', (() => { try { const o = {}; o.foo(); } catch (e) { return e.message; } })(), 'o.foo is not a function');
check('frozen', (() => { const o = Object.freeze({ a: 1 }); o.a = 2; o.b = 3; return o; })(), { a: 1 });
const strictly = (() => { 'use strict'; const message = (action) => { try { action(); return 'silent'; } catch (error) { return `${error.name}: ${error.message}`; } }; const frozen = Object.freeze({ a: 1 }), list = Object.freeze([1]), key = 'a'; const run = () => [message(() => { frozen.a = 2; }), message(() => { frozen.b = 2; }), message(() => { frozen[key]++; }), message(() => { list[0] = 2; }), message(() => { list[1] = 2; }), message(() => { ({ get x() { return 1; } }).x = 2; }), message(() => { Object.create(frozen).a = 2; }), message(() => { new Proxy({}, { set: () => false }).z = 1; }), message(() => { ({ a: 1 }).a = 2; }), message(() => { [1].length = 0; })]; let last; for (let index = 0; index < 600; index++) last = run(); return last; })();
check('strict assignment errors', strictly, ["TypeError: Cannot assign to read only property 'a' of object '#<Object>'", 'TypeError: Cannot add property b, object is not extensible', "TypeError: Cannot assign to read only property 'a' of object '#<Object>'", "TypeError: Cannot assign to read only property '0' of object '[object Array]'", 'TypeError: Cannot add property 1, object is not extensible', 'TypeError: Cannot set property x of #<Object> which has only a getter', "TypeError: Cannot assign to read only property 'a' of object '#<Object>'", "TypeError: 'set' on proxy: trap returned falsish for property 'z'", 'silent', 'silent']);
var asi = 1
var asi2 = asi
  + 1
check('asi', asi2, 2);

const order = [];
setup();
async function setup() {
  order.push('a'); await null; order.push('c');
  const v = await new Promise(r => queueMicrotask(() => r(5))); order.push(v);
  try { await Promise.reject(new Error('x')); } catch (e) { order.push(e.message); }
  const all = await Promise.all([1, Promise.resolve(2), (async () => 3)()]); order.push(all);
  order.push((await Promise.allSettled([Promise.reject(1), 2])).map(x => x.status));
  order.push(await Promise.race([new Promise(() => { }), 'fast']));
  check('async', order, ['a', 'b', 'c', 5, 'x', [1, 2, 3], ['rejected', 'fulfilled'], 'fast']);
  await transcript('legacy syntax', async p => {
    with ({ x: 1, f() { return this.x; } }) { p(x, f(), typeof x, typeof zz); x = 5; var q = x; p(q, (() => x)()); }
    p([010, 0o17, 1_000], '\x41\101\0'.length, ((a) => a.raw[0])`\u{41}\n`, ((a) => a[0] === undefined)`\unicode`);
    var \u0061bc = 3; p(abc, { \u{62}: 1 }.b, Object(Symbol.iterator).description, Symbol.keyFor(Symbol.for('k')));
  }, [
    "1 1 number undefined",
    "5 5",
    "[8,15,1000] 3 \\u{41}\\n true",
    "3 1 Symbol.iterator k",
  ]);
  await transcript('iteration', async p => {
    const it = (n, tag) => ({ [Symbol.iterator]() { let i = 0; return { next: () => ({ value: i, done: i++ >= n }), return() { p(tag + ' closed'); return {}; } }; } });
    for (const x of it(3, 'a')) if (x === 1) break;
    try { for (const x of it(3, 'b')) throw new Error('t'); } catch (e) { p(e.message); }
    for (const x of it(2, 'c'));
    (() => { for (const x of it(2, 'd')) { try { return x; } finally { p('fin'); } } })();
    const [z] = it(5, 'e'); const [...r] = it(3, 'f'); p(z, r);
    function* g() { try { const a = yield 1; p('got', a); yield* h(); yield 9; } catch (e) { p('caught', e); yield 7; } finally { p('cleanup'); } }
    function* h() { const b = yield 2; p('inner', b); return 5; }
    let q = g(); p(q.next(), q.next('A'), q.next('B'), q.return('R'), q.next());
    q = g(); q.next(); p(q.throw('T'), q.next(), q.next());
    q = g(); for (const v of q) { p('v', v); break; } p(q.next());
    outer: for (const a of it(3, 'g')) { for (const b of it(3, 'h')) { if (b) continue outer; } if (a) break; }
    function delay(v) { return new Promise(r => r(v)); }
    async function* ag() { try { yield 1; yield delay(2); const x = yield 3; p('x', x); yield* [4, delay(5)]; yield* ag2(); return 'end'; } finally { p('ag cleanup'); } }
    async function* ag2() { yield 'i1'; yield 'i2'; }
    await (async () => {
      for await (const v of ag()) p('for', v);
      for await (const v of [1, delay(2), 3]) p('sync', v);
      for await (const v of ag()) { p('brk', v); break; }
      const k = ag(); p(await Promise.all([k.next(), k.next(), k.next(), k.next('X'), k.return('E'), k.next()]));
      try { for await (const v of (async function* () { yield 1; throw new Error('boom'); })()) p(v); } catch (e) { p(e.message); }
      const o = { async *m() { yield this.v; }, v: 42 }; p(await o.m().next());
      class K { static async *s() { yield 's'; } } for await (const s of K.s()) p(s);
      p(Object.prototype.toString.call(ag()), Object.prototype.toString.call(g()));
    })();
    {
      let calls = 0; const src = { [Symbol.iterator]() { return { next() { calls++; return { done: true }; }, return() { p('no'); } }; } };
      const [a, b, c] = src; p(a, b, c, calls);
      function* gg() { try { yield 1; yield 2; } finally { p('gen closed'); } }
      const [first] = gg(); p(first); const [...all] = gg(); p(all.length);
    }
  }, [
    "a closed",
    "b closed",
    "t",
    "fin",
    "d closed",
    "e closed",
    "0 [0,1,2]",
    "got A",
    "inner B",
    "cleanup",
    "{\"value\":1,\"done\":false} {\"value\":2,\"done\":false} {\"value\":9,\"done\":false} {\"value\":\"R\",\"done\":true} {\"done\":true}",
    "caught T",
    "cleanup",
    "{\"value\":7,\"done\":false} {\"done\":true} {\"done\":true}",
    "v 1",
    "cleanup",
    "{\"done\":true}",
    "h closed",
    "h closed",
    "h closed",
    "for 1",
    "for 2",
    "for 3",
    "x undefined",
    "for 4",
    "for 5",
    "for i1",
    "for i2",
    "ag cleanup",
    "sync 1",
    "sync 2",
    "sync 3",
    "brk 1",
    "ag cleanup",
    "x X",
    "ag cleanup",
    "[{\"value\":1,\"done\":false},{\"value\":2,\"done\":false},{\"value\":3,\"done\":false},{\"value\":4,\"done\":false},{\"value\":\"E\",\"done\":true},{\"done\":true}]",
    "1",
    "boom",
    "{\"value\":42,\"done\":false}",
    "s",
    "[object AsyncGenerator] [object Generator]",
    "undefined undefined undefined 1",
    "gen closed",
    "1",
    "gen closed",
    "2",
  ]);
  await transcript('calls and registers', async p => {
    function inner(x) { if (x > 2) throw new Error('deep ' + x); return x * 2; }
    function middle(x) { let kept = 'kept'; try { kept = inner(x); } finally { kept += '!'; log.push(kept); } return kept; }
    const log = [];
    function outer(x) { let value = 'before'; try { value = middle(x); } catch (error) { return [value, error.message, x]; } return value; }
    p(outer(1), outer(3), outer(2), log);
    function depth(n) { return depth(n + 1); }
    let caught = 0;
    for (let i = 0; i < 2; i++) { try { depth(0); } catch (error) { caught += error instanceof RangeError ? 1 : 0; } }
    p(caught, inner(1));
    function defaults(a, b = a + 1, ...rest) { a = 'changed'; return [a, b, rest, arguments.length]; }
    p(defaults(1), defaults(1, undefined, 3, 4), defaults(1, null));
    function swap(a, b) { const t = a; a = b; b = t; return [a, b, t]; }
    p(swap(1, 2), swap('x'));
    function choose(kind) { let result; switch (kind) { case 'a': result = 'first'; break; case 'b': result = 'second'; case 'c': result = (result || '') + 'third'; break; default: result = kind; } return result; }
    p(choose('a'), choose('b'), choose('c'), choose('d'));
    function loopedCopies(n) { let previous = 0, current = 1; for (let i = 0; i < n; i++) { const next = previous + current; previous = current; current = next; } return [previous, current]; }
    p(loopedCopies(10));
    function names() { return new Error('m').stack.split('\n').slice(1, 3).map(line => line.trim().split(' ')[1]); }
    function callsNames() { const result = names(); return result; }
    p(callsNames());
    function* steps() { let a = 1; const b = a; a = yield b; const c = a; a = yield c + b; return [a, b, c]; }
    const it = steps(); p(it.next(), it.next(5), it.next('z'));
    function postfix(x) { const old = x++; const next = ++x; return [old, x, next, x--, x]; }
    p(postfix(1), postfix(9007199254740990));
    try { (() => { p(early); const early = 1; })(); } catch (error) { p(error.name); }
  }, [
    "2! [\"before\",\"deep 3\",3] 4! [\"2!\",\"kept!\",\"4!\"]",
    "2 2",
    "[\"changed\",2,[],1] [\"changed\",2,[3,4],4] [\"changed\",null,[],2]",
    "[2,1,1] [null,\"x\",\"x\"]",
    "first secondthird third d",
    "[55,89]",
    "[\"names\",\"callsNames\"]",
    "{\"value\":1,\"done\":false} {\"value\":6,\"done\":false} {\"value\":[\"z\",1,5],\"done\":true}",
    "[1,3,3,3,2] [9007199254740990,9007199254740992,9007199254740992,9007199254740992,9007199254740991]",
    "ReferenceError",
  ]);
  await transcript('deferred parsing', async p => {
    let source = 'var total = 0;';
    for (let index = 0; index < 400; index++) source += `function f${index}(a, { b = ${index} } = {}) { const inner = () => { total += a + b; return x => x + total; }; return inner()(1); }\n`;
    source += 'for (let index = 0; index < 3; index++) f399(index); class C { #v = 1; get v() { return this.#v + total; } static s = f1.length; } [total, new C().v, C.s, f2.toString().length, typeof f3]';
    p(source.length > 20000, (0, eval)(source));
    p(eval('1+1'), eval('if (true) { 5 }'), eval('({ a: 1 })').a);
  }, [
    "true [1200,1201,1,117,\"function\"]",
    "2 5 1",
  ]);
  console.log(failures ? `${failures} failures` : 'language: ok');
}
order.push('b');
