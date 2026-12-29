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
{
  const text = 'é😀a€'.repeat(40), sticky = /😀a/y, found = [];
  for (let at = 0; at < text.length; at++) { sticky.lastIndex = at; if (sticky.test(text)) found.push(at, sticky.lastIndex); }
  check('offsets in text with wide characters', [text.length, found.length, found.slice(0, 4), found.slice(-2), text.search(/€$/), text.lastIndexOf('é'), text.indexOf('a', 150)], [200, 80, [1, 4, 6, 9], [196, 199], 199, 195, 153]);
}
check('proxy as a prototype', (() => {
  const target = {}, kept = [];
  function Wrapper() {}
  Wrapper.prototype = new Proxy(target, { set(t, name, value, receiver) { kept.push(receiver !== t); t[name] = value; return true; } });
  class Base { constructor() { this.a = 1; } }
  const made = Reflect.construct(class extends Base { constructor() { super(); this.map = { x: 1 }; this.a += 5; } }, [], Wrapper);
  const plain = Object.create(new Proxy({}, {})), refused = Object.create(new Proxy({}, { set: () => false }));
  plain.x = 1; plain.x = 2;
  const own = Object.create(Wrapper.prototype, { v: { value: 1, writable: true } });
  own.v = 2;
  return [target, Object.keys(made), kept, Object.keys(plain), plain.x, Reflect.set(refused, 'q', 1), Object.keys(refused), own.v];
})(), [{ a: 6, map: { x: 1 } }, [], [true, true, true], ['x'], 2, false, [], 2]);
check('array', [[3, 1, 2].sort(), [10, 9, 1].sort(), [3, 1, 2].sort((a, b) => b - a), [1, 2, 3, 4].splice(1, 2), [1, [2, [3, [4]]]].flat(Infinity), [1, 2, 3].reduceRight((a, b) => a + b), [1, 2, 3].at(-1), [1, 2, 3].indexOf(4), [NaN].includes(NaN), [1, 2, 3].findLast(x => x < 3), [, 1].length], [[1, 2, 3], [1, 10, 9], [3, 2, 1], [2, 3], [1, 2, 3, 4], 6, 3, -1, true, 2, 2]);
check('array 2', [Array(3).fill(0), Array.from({ length: 3 }, (_, i) => i * i), [1, 2].concat(3, [4, 5]), [1, 2, 3].join('-'), String([1, [2, 3]]), [...'héy'], [...[1, 2].entries()], [3, 1].toSorted()], [[0, 0, 0], [0, 1, 4], [1, 2, 3, 4, 5], '1-2-3', '1,2,3', ['h', 'é', 'y'], [[0, 1], [1, 2]], [1, 3]]);
check('array length', (() => { const a = [1, 2, 3]; a.length = 1; a[3] = 9; return [a, a.length]; })(), [[1, null, null, 9], 4]);
check('array-like', [Array.prototype.slice.call({ 0: 'a', 1: 'b', length: 2 }), Array.prototype.map.call('ab', x => x + x)], [['a', 'b'], ['aa', 'bb']]);
check('string', ['abc'.slice(-2), 'abc'.substring(2, 0), 'a-b-c'.split('-'), 'abc'.split(''), ' x '.trim(), 'ab'.repeat(2), '5'.padStart(3, '0'), 'aXbX'.replaceAll('X', '.'), 'ação'.toUpperCase(), 'ÉÇ'.toLowerCase(), 'abc'.at(-1), 'abc'.charCodeAt(1), 'a,b'.split(',', 1)], ['bc', 'ab', ['a', 'b', 'c'], ['a', 'b', 'c'], 'x', 'abab', '005', 'a.b.', 'AÇÃO', 'éç', 'c', 98, ['a']]);
check('unicode', ['😀'.length, 'é'.length, '😀x'.indexOf('x'), [...'a😀b'].length, '😀'.charCodeAt(0), '😀'.codePointAt(0), 'a😀b'.slice(1, 3), String.fromCharCode(55357, 56832), '\u{1F600}' === '\uD83D\uDE00'], [2, 1, 2, 3, 55357, 128512, '😀', '😀', true]);
check('regex', ['2024-01-15'.match(/(\d+)-(\d+)/).slice(1), 'aBc'.replace(/b/i, m => `[${m}]`), 'a1b22'.match(/\d+/g), 'john smith'.replace(/(\w+) (\w+)/, '$2 $1'), 'a, b;c'.split(/[,;]\s*/), /^[\w.]+@\w+\.\w+$/.test('a.b@c.de'), 'x'.match(/y/), [...'a1b2'.matchAll(/[a-z](\d)/g)].map(m => m[1]), 'ação'.search(/ã/), /(?<y>\d{4})/.exec('in 2024').groups.y], [['2024', '01'], 'a[B]c', ['1', '22'], 'smith john', ['a', 'b', 'c'], true, null, ['1', '2'], 2, '2024']);
check('regex state', (() => { const r = /a/g; const o = []; while (r.exec('aba')) o.push(r.lastIndex); return o; })(), [1, 3]);
check('regex unicode', [/[\uD800-\uDBFF][\uDC00-\uDFFF]/.test('a😀'), new RegExp('[a\uD800-\uDFFF]').test('b'), /\uD83D\uDE00/.test('😀'), /[^\]]+/.exec('ab]c')[0], /[\u00e0-\u00ff]+/.exec('xçãz')[0]], [true, false, true, 'ab', 'çã']);
check('number', [(3.14159).toFixed(2), (1.005).toFixed(2), (255).toString(16), (0.5).toString(2), parseInt('42px'), parseInt('ff', 16), parseFloat('3.5abc'), Number(''), Number('0x10'), Number('a'), (1234.5678).toPrecision(6), (25).toString(36), 0.000001, 1e300 * 10], ['3.14', '1.00', 'ff', '0.1', 42, 255, 3.5, 0, 16, null, '1234.57', 'p', 0.000001, 1e301]);
check('math', [Math.max(), Math.min(1, 2), Math.round(-0.5) === 0, Math.round(2.5), Math.trunc(-4.7), Math.sign(-3), Math.hypot(3, 4), Math.cbrt(27), Math.imul(0xffffffff, 5), Math.clz32(1), Math.floor(-1.5)], [null, 1, true, 3, -4, -1, 5, 3, -5, 31, -2]);
check('object', [Object.entries({ a: 1 }), Object.assign({}, { a: 1 }, null, { b: 2 }), Object.fromEntries([['x', 1]]), { ...{ a: 1 }, b: 2, ...[9] }, Object.getOwnPropertyNames([1])], [[['a', 1]], { a: 1, b: 2 }, { x: 1 }, { 0: 9, a: 1, b: 2 }, ['0', 'length']]);
check('defineProperty', (() => { const o = {}; Object.defineProperty(o, 'x', { value: 1 }); o.x = 2; return [o.x, Object.keys(o), Object.getOwnPropertyDescriptor(o, 'x')]; })(), [1, [], { value: 1, writable: false, enumerable: false, configurable: false }]);
check('json', [JSON.stringify({ a: [1, 'x', null, undefined, () => 1], b: undefined, c: new Date(0), d: { toJSON() { return 'j'; } } }), JSON.stringify([1, { a: 2 }], null, 2), JSON.parse('{"a":[1,2,{"b":null}],"c":1.5}'), JSON.parse('[1,2]', (k, v) => typeof v === 'number' ? v * 2 : v), JSON.stringify('é"\n</'), JSON.stringify({ a: 1, b: 2 }, ['a'])], ['{"a":[1,"x",null,null,null],"c":"1970-01-01T00:00:00.000Z","d":"j"}', '[\n  1,\n  {\n    "a": 2\n  }\n]', { a: [1, 2, { b: null }], c: 1.5 }, [2, 4], '"é\\"\\n</"', '{"a":1}']);
check('map/set', (() => { const k = {}; const m = new Map([[k, 1], ['1', 2], [1, 3]]); m.set(NaN, 4); return [m.get(k), m.get('1'), m.get(1), m.get(NaN), m.size, [...m.keys()].length, [...new Set([1, 1, 2, 1.0])], m.delete(k), m.has(k)]; })(), [1, 2, 3, 4, 4, 4, [1, 2], true, false]);
check('date', (() => { const d = new Date(2024, 0, 31, 10, 20, 30, 40); d.setMonth(1); return [d.getMonth(), d.getDate(), d.getMilliseconds(), new Date('2024-01-15').toISOString(), Date.UTC(2000, 0), new Date(NaN).getTime(), new Date('2024-01-15T10:00:00Z') - new Date('2024-01-15T09:00:00Z')]; })(), [2, 2, 40, '2024-01-15T00:00:00.000Z', 946684800000, null, 3600000]);
check('symbol', (() => { const s = Symbol('d'); const o = { [s]: 1, a: 2 }; return [o[s], Object.keys(o), s.toString(), s.description, Symbol.for('q') === Symbol.for('q')]; })(), [1, ['a'], 'Symbol(d)', 'd', true]);
check('function', [((a, b) => a + b).bind(null, 1)(2), Math.max.apply(null, [1, 5]), (function () { return this.x; }).call({ x: 3 }), new Function('a', 'b', 'return a*b')(3, 4), (function foo(a) { }).toString()], [3, 5, 3, 12, 'function foo(a) { }']);
check('uri', [encodeURIComponent('a b&ç'), encodeURI('http://x/a b?q=ç'), decodeURIComponent('%C3%A7'), btoa('oi'), atob('b2k=')], ['a%20b%26%C3%A7', 'http://x/a%20b?q=%C3%A7', 'ç', 'b2k=', 'oi']);
check('tag', [Object.prototype.toString.call([]), Object.prototype.toString.call(null), String(new Map()), `${{}}`], ['[object Array]', '[object Null]', '[object Map]', '[object Object]']);
check('sort stable', [{ k: 1, i: 0 }, { k: 0, i: 1 }, { k: 1, i: 2 }, { k: 0, i: 3 }].sort((a, b) => a.k - b.k).map(x => x.i), [1, 3, 0, 2]);
(async () => {
  await transcript('numbers and buffers', async p => {
    p(2n ** 100n, -7n / 2n, -7n % 2n, 5n & -3n, -5n | 2n, 5n ^ -1n, -9n >> 1n, 1n << 70n, 123456789012345678901234567890n * 987654321n);
    p((2n**100n) / (3n**20n), (2n**100n) % (3n**20n), BigInt("0xff"), BigInt.asIntN(8, 255n), BigInt.asUintN(64, -1n), BigInt.asIntN(64, 2n**63n), (255n).toString(16), Number(2n**70n), BigInt(1e21));
    p(1n == 1, 1n === 1n, 2n > 1, 1 < 2n, '3' == 3n, 1n < 1.5, typeof 1n, !0n, 0n ? 1 : 2, 1n + '', -(3n), ~5n);
    let b = 5n; b++; b += 2n; p(b); try { 1n + 1 } catch (e) { p(e.name) }
    p(String(new Uint8Array([1, 256, -1, 3.7])), new Uint8ClampedArray([300, -5, 1.5, 2.5]).join(), new Int16Array([40000]).join(), new Float32Array([1.1])[0], new Uint32Array([-1])[0], new BigInt64Array([5n, -1n])[1]);
    const buf = new ArrayBuffer(16), dv = new DataView(buf); dv.setInt16(0, 258); dv.setFloat64(8, Math.PI, true); p([...new Uint8Array(buf)], dv.getInt16(0, true), dv.getFloat64(8, true), dv.getUint32(0)); dv.setBigUint64(0, 2n ** 63n); p(dv.getBigInt64(0));
    const u = new Uint8Array([5, 1, 4]); u.sort(); p([...u], [...u.subarray(1)], [...u.slice(-1)], [...u.map(x => x * 100)], u.length, u.byteLength, Object.prototype.toString.call(u), u.indexOf(4), u.includes(9), [...u.entries()], Uint8Array.from('123', Number).join(), Uint8Array.of(1, 2).length, u instanceof Uint8Array, ArrayBuffer.isView(u), Object.getPrototypeOf(Uint8Array).name);
    u.set([9, 8], 1); p([...u.fill(7, 2)], u.reduce((a, b) => a + b), [...u.filter(x => x > 5)], Object.keys(u), JSON.stringify(u), 1 in u, 5 in u, u[10], u['1']);
    p([...new TextEncoder().encode('aé😀')], new TextDecoder().decode(new Uint8Array([97, 195, 169, 255, 240, 159, 152, 128])), new TextDecoder('utf-16le').decode(new Uint8Array([97, 0])));
    const td = new TextDecoder(); p(td.decode(new Uint8Array([0xc3]), { stream: true }) + td.decode(new Uint8Array([0xa9])));
  }, [
    "1267650600228229401496703205376n -3n -1n 5n -5n -6n -5n 1180591620717411303424n 121932631124828532112482853211126352690n",
    "363558641556578823726n 1957707250n 255n -1n 18446744073709551615n -9223372036854775808n ff 1.1805916207174113e+21 1000000000000000000000n",
    "true true true true true true bigint true 2 1 -3n -6n",
    "8n",
    "TypeError",
    "1,0,255,3 255,0,2,2 -25536 1.100000023841858 4294967295 -1n",
    "[1,2,0,0,0,0,0,0,24,45,68,84,251,33,9,64] 513 3.141592653589793 16908288",
    "-9223372036854775808n",
    "[1,4,5] [4,5] [5] [100,144,244] 3 3 [object Uint8Array] 1 false [[0,1],[1,4],[2,5]] 1,2,3 2 true true TypedArray",
    "[1,9,7] 17 [9,7] [\"0\",\"1\",\"2\"] {\"0\":1,\"1\":9,\"2\":7} true false undefined 9",
    "[97,195,169,240,159,152,128] aé�😀 a",
    "é",
  ]);
  await transcript('objects and proxies', async p => {
    const err = f => { try { return f(); } catch (e) { return e.name; } };
    const log = [];
    const h = new Proxy({}, { get: (_, t) => (...a) => { log.push(t + ':' + a.slice(1).filter(x => typeof x !== 'object').map(String).join()); return Reflect[t](...a); } });
    const P = new Proxy({ a: 1, get g() { return this.a; }, set s(v) { this.a = v; } }, h);
    P.a; P.g; P.s = 5; P.b = 2; 'a' in P; delete P.b; Object.keys(P); ({ ...P }); for (const k in P); Object.getOwnPropertyDescriptor(P, 'a'); Object.defineProperty(P, 'z', { value: 3, configurable: true }); Object.getPrototypeOf(P); Object.isExtensible(P); JSON.stringify(P); P[Symbol.iterator]; P.hasOwnProperty('a');
    p(P.a, P.g, P.z); p([...new Set(log.map(x => x.split(':')[0]))].sort());
    const arr = new Proxy([1, 2, 3], { set(t, k, v, r) { log.push('S' + String(k) + v); return Reflect.set(t, k, v, r); }, deleteProperty(t, k) { log.push('D' + k); return delete t[k]; } });
    log.length = 0; p(arr.push(4), arr.pop(), arr.shift(), arr.unshift(7), arr.splice(1, 1), arr, arr.length, Array.isArray(arr), [0].concat(arr), [...arr], arr.map(x => x * 2), JSON.stringify(arr), arr.reverse(), arr.sort(), Object.prototype.toString.call(arr), arr instanceof Array); p(log.length > 5);
    const F = new Proxy(function f(a) { this.v = a; }, { apply: (t, s, a) => 'called' + a, construct: (t, a) => ({ made: a[0] }) }); p(F(1, 2), new F(3), typeof F, typeof P);
    class Base { constructor(x) { this.x = x; } } const PB = new Proxy(Base, {}); class D2 extends PB { } p(new D2(4), new PB(2) instanceof Base, new D2(1) instanceof PB);
    const rv = Proxy.revocable({}, {}); rv.revoke(); p(err(() => rv.proxy.x), err(() => new Proxy(1, {})), err(() => Proxy({}, {})));
    p(Reflect.ownKeys({ b: 1, 2: 1, a: 1, [Symbol('q')]: 1 }).map(String), Reflect.has({ x: 1 }, 'x'), Reflect.construct(Base, [1], Array) instanceof Array, Reflect.apply(Math.max, null, [1, 3]), Reflect.defineProperty(Object.freeze({}), 'x', { value: 1 }), err(() => Reflect.get(1, 'x')), Reflect.set({}, 'a', 1), Reflect.getOwnPropertyDescriptor({ x: 1 }, 'x'));
    const recv = {}; Reflect.set({ set q(v) { this.w = v; } }, 'q', 3, recv); p(recv);
    const lk = Object.defineProperty({}, 'x', { value: 1 }); p(err(() => Object.defineProperty(lk, 'x', { value: 2 })), err(() => Object.defineProperty(lk, 'x', { value: 1 })) === lk, err(() => Object.defineProperty({}, 'x', { get() { }, value: 1 })), err(() => Object.create(1)), err(() => Object.defineProperty({}, 'x', 1)));
    const cyc = {}; p(err(() => Object.setPrototypeOf(Object.prototype, { a: 1 }) && 0), err(() => { const c = Object.create(cyc); Object.setPrototypeOf(cyc, c); }));
    const seal = Object.seal({ a: 1 }); seal.a = 2; delete seal.a; seal.b = 1; p(seal, Object.isSealed(seal), Object.isFrozen(seal), Object.isSealed({}), Object.isFrozen(Object.freeze({ a: 1 })), Object.getOwnPropertyDescriptor([1], 'length'), Object.getOwnPropertyDescriptor(Object.freeze([1]), 0));
    const ro = Object.create(Object.freeze({ a: 1 })); ro.a = 2; p(ro.a);
    const m = new Map([[1, 1]]); const seen = []; for (const [k] of m) { seen.push(k); if (k < 4) m.set(k + 1, 0); if (k === 2) m.delete(3); } p(seen, m.size); const s = new Set([1, 2, 3]); s.forEach(v => { seen.push(v); s.delete(v); if (v === 1) s.add(9); }); p(seen, s.size, new Map([[-0, 1]]).has(0), Object.is([...new Set([-0])][0], 0));
    const wm = new WeakMap(), key = {}; wm.set(key, 5); p(wm.get(key), wm.has({}), wm.delete(key), wm.has(key), err(() => wm.set(1, 1)), wm.get(1), new WeakRef(key).deref() === key, Object.prototype.toString.call(wm)); new FinalizationRegistry(() => { }).register({}, 1);
    class A2 extends Array { sum() { return this.reduce((a, b) => a + b, 0); } } const a2 = A2.from([1, 2, 3]); p(a2.sum(), a2.map(x => x * 2).sum(), a2.filter(x => x > 1) instanceof A2, a2.length, A2.of(1).constructor.name, a2.slice(1).sum(), Array.isArray(a2), a2.concat([4]).sum());
    function named() { return new Error('m'); } p(named().stack.split('\n')[0], named().stack.includes('named'), typeof Error.captureStackTrace); const o3 = {}; Error.captureStackTrace(o3); p(typeof o3.stack);
    const sy = Symbol('k'); p(Object.getOwnPropertySymbols(Object.assign({}, { [sy]: 1 })).length, Object.getOwnPropertySymbols({ ...{ [sy]: 1 } }).length, [1].concat({ length: 1, 0: 'x', [Symbol.isConcatSpreadable]: true }), [1, 2, 3, 4, 5].copyWithin(0, 3));
    const al = { length: 2, 0: 'a', 1: 'b' }; p([].pop.call(al), al, [].splice.call(al, 0, 0, 'z'), al, err(() => JSON.stringify(1n)), (() => { }).bind().name, new (function B() { }.bind())() instanceof Object);
    p(Object.getOwnPropertyDescriptor(class { static x = 1 }, 'x'), (5).__proto__ === Number.prototype, Object.entries(new Proxy({ q: 1 }, {})));
  }, [
    "5 5 3",
    "[\"defineProperty\",\"deleteProperty\",\"get\",\"getOwnPropertyDescriptor\",\"getPrototypeOf\",\"has\",\"isExtensible\",\"ownKeys\",\"set\"]",
    "4 4 1 3 [2] [3,7] 2 true [0,7,3] [7,3] [14,6] [7,3] [3,7] [3,7] [object Array] true",
    "true",
    "called1,2 {\"made\":3} function object",
    "{\"x\":4} true true",
    "TypeError TypeError TypeError",
    "[\"2\",\"b\",\"a\",\"Symbol(q)\"] true true 3 false TypeError true {\"value\":1,\"writable\":true,\"enumerable\":true,\"configurable\":true}",
    "{\"w\":3}",
    "TypeError true TypeError TypeError TypeError",
    "TypeError TypeError",
    "{\"a\":2} true false false true {\"value\":1,\"writable\":true,\"enumerable\":false,\"configurable\":false} {\"value\":1,\"writable\":false,\"enumerable\":true,\"configurable\":false}",
    "1",
    "[1,2] 2",
    "[1,2,1,2,3,9] 0 true true",
    "5 false true false TypeError undefined true [object WeakMap]",
    "6 12 true 3 A2 5 true 10",
    "Error: m true function",
    "string",
    "1 1 [1,\"x\"] [4,5,3,4,5]",
    "b {\"0\":\"z\",\"1\":\"a\",\"length\":2} [] {\"0\":\"z\",\"1\":\"a\",\"length\":2} TypeError bound  true",
    "{\"value\":1,\"writable\":true,\"enumerable\":true,\"configurable\":true} true [[\"q\",1]]",
  ]);
  await transcript('text and promises', async p => {
    const err = f => { try { return f(); } catch (e) { return e.name; } }; const en = err;
    const m = /(?<y>\d{4})-(?<m>\d\d)(x)?/d.exec('on 2024-05'); p(m.indices, m.indices.groups, m.groups, m.index, m.length, /a/dgimsuy.flags);
    p('aBC'.replace(/(?<=a)B/, 'x'), '$1,00 $2'.match(/(?<!\$)\d+/g), /a.b/s.test('a\nb'), /a.b/.test('a\nb'), /a.b/.test('a\rb'), /^b$/m.test('a\nb\nc'), /\u{1F600}/u.test('😀'), /^.$/u.test('😀'), 'x\u00a0y'.split(/\s/), /\s/.test('\ufeff'), /\S/.test('\u2003'));
    const y = /foo/y; y.lastIndex = 3; p(y.test('barfoo'), y.lastIndex, y.test('barfoo'), y.lastIndex, 'xfoo'.replace(y, 'k'));
    p(/[\w-.]+/.exec('a-b.c d')[0], /a{,2}/.test('a{,2}'), /\v/.test('v'), /\h/.test('h'), /[\b]/.test('\b'), /\cJ/.test('\n'), /[^\d-x]/.test('-'), /\x41/.test('A'), /\//.source, new RegExp('/').source, String(new RegExp('a/b[/]')), new RegExp('').source);
    p(en(() => new RegExp('(')), en(() => new RegExp('a', 'gg')), en(() => new RegExp('a', 'z')), RegExp(/a/g).flags, new RegExp(/a/g, 'i').flags);
    p('abc'.replace(/(b)/, (...a) => JSON.stringify(a)), 'aaa'.lastIndexOf('a', 1), 'a-b'.replace(/(?<k>b)/, '[$<k>]'), 'abc'.replace('b', "$`$'$&$$"), 'é😀x'.match(/./gu), 'é'.replace(/(?:)/g, '-'), 'aXbxc'.split(/(x)/i), 'abc'.split(/(?:)/), 'test'.search('s'), en(() => 'a'.replaceAll(/a/, 'b')), en(() => 'a'.matchAll(/a/)));
    /(\d)(\d)/.test('a12'); p(RegExp.$1, RegExp.$2, /b/[Symbol.replace]('abc', 'X'), RegExp.prototype[Symbol.split].call(/,/, 'a,b'), 'q'.replace({ [Symbol.replace]: (s, r) => s + r }, '!'), RegExp.prototype.toString.call(/a/g));
    const T = x => x; const f = () => T`a${1}b`; p(f() === f(), Object.isFrozen(f()), T`a` === T`a`, f().raw);
    const c = { d: new Date(5), r: /x/gi, m: new Map([[1, { z: 1 }]]), s: new Set([1]), u: new Uint8Array([1, 2]), n: [1, [2]], e: new RangeError('q'), b: 5n }; c.self = c; const k = structuredClone(c);
    p(k.self === k, k !== c, k.d.getTime(), String(k.r), k.m.get(1), [...k.s], [...k.u], k.n, k.e instanceof RangeError, k.e.message, k.b === 5n, en(() => structuredClone(() => { })), en(() => structuredClone(Symbol())));
    class PP extends Promise { } const pp = PP.resolve(1); p(pp instanceof PP, pp.then(() => { }) instanceof PP, Object.prototype.toString.call(pp), PP.all([]) instanceof PP, Promise.resolve(pp) === pp, Promise[Symbol.species] === Promise);
    const AF = (async () => { }).constructor, GF = (function* () { }).constructor; p(AF.name, GF.name, [...new GF('a', 'yield a; yield 2')(1)], Object.prototype.toString.call(async () => { }), new Function('...a', 'return a.length')(1, 2), (function () { }) instanceof Function, Function.prototype[Symbol.hasInstance].call(Array, []), (async () => { }) instanceof Function, Object.getPrototypeOf(function* () { }).prototype === Object.getPrototypeOf((function* () { }).prototype));
    p(eval('1+1'), (0, eval)('var ev = 3; ev * 2'), ev, eval('({a:1})').a, eval('if (true) { 5 }'), eval('for (var i=0;i<3;i++) i'), eval(7));
    p(decodeURI('%41%2F%20'), en(() => decodeURIComponent('%')), en(() => decodeURIComponent('%FF')), unescape('%u0107%E9'), escape('ć é+/ü 1'), encodeURIComponent("!'()*~-_."), encodeURI('a%[]'));
    p('ab\uD800'.isWellFormed(), 'abc'.endsWith('b', 2), 'abc'.startsWith('b', 1), 'x'.concat(1, null), 'abc'.substr(-2, 1), 'a\u0301'.normalize('NFC').length);
    await Promise.try(() => { throw new Error('t'); }).catch(e => p(e.message)); await (async () => { try { await Promise.any([Promise.reject(1)]); } catch (e) { p(e.name, e.errors); } })();
  }, [
    "[[3,10],[3,7],[8,10],null] {\"y\":[3,7],\"m\":[8,10]} {\"y\":\"2024\",\"m\":\"05\"} 3 4 dgimsuy",
    "axC [\"00\"] true false false true true true [\"x\",\"y\"] true false",
    "true 6 false 0 xfoo",
    "a-b.c true false true true true false true \\/ \\/ /a\\/b[/]/ (?:)",
    "SyntaxError SyntaxError SyntaxError g i",
    "a[\"b\",\"b\",1,\"abc\"]c 1 a-[b] aacb$c [\"é\",\"😀\",\"x\"] -é- [\"a\",\"X\",\"b\",\"x\",\"c\"] [\"a\",\"b\",\"c\"] 2 TypeError TypeError",
    "1 2 aXc [\"a\",\"b\"] q! /a/g",
    "true true false [\"a\",\"b\"]",
    "true true 5 /x/gi {\"z\":1} [1] [1,2] [1,[2]] true q true DataCloneError DataCloneError",
    "true true [object Promise] true false true",
    "AsyncFunction GeneratorFunction [1,2] [object AsyncFunction] 2 true true true true",
    "2 6 3 1 5 2 7",
    "A%2F  URIError URIError ćé %u0107%20%E9+/%FC%201 !'()*~-_. a%25%5B%5D",
    "false true true x1null b 1",
    "t",
    "AggregateError [1]",
  ]);
  await transcript('intl', async p => {
    const D = new Date(Date.UTC(2024, 2, 5, 17, 8, 9, 45)), Z = { timeZone: 'America/Sao_Paulo' };
    const dates = [{}, { dateStyle: "full" }, { dateStyle: "long" }, { dateStyle: "medium" }, { dateStyle: "short" }, { timeStyle: "full" }, { timeStyle: "long" }, { timeStyle: "medium" }, { timeStyle: "short" }, { dateStyle: "full", timeStyle: "short" }, { dateStyle: "long", timeStyle: "medium" }, { dateStyle: "medium", timeStyle: "short" }, { dateStyle: "short", timeStyle: "short" }, { year: "numeric", month: "long" }, { year: "numeric", month: "short" }, { month: "short", day: "numeric" }, { month: "long", day: "numeric" }, { weekday: "long" }, { weekday: "short", month: "short", day: "numeric" }, { weekday: "long", month: "long", day: "numeric" }, { weekday: "long", year: "numeric", month: "long", day: "numeric" }, { year: "numeric", month: "short", day: "numeric" }, { year: "numeric", month: "2-digit", day: "2-digit" }, { month: "numeric", day: "numeric" }, { year: "numeric", month: "numeric" }, { hour: "numeric", minute: "2-digit" }, { hour: "numeric" }, { hour: "2-digit", minute: "2-digit" }, { hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: false }, { hour: "numeric", minute: "numeric", hour12: true }, { hour: 'numeric', minute: 'numeric', hourCycle: 'h23' }, { year: "numeric", month: "short", day: "numeric", hour: "numeric", minute: "numeric" }, { month: "narrow" }, { weekday: "narrow" }, { year: "numeric" }, { day: "numeric" }, { month: "long" }, { month: 'numeric' }, { month: '2-digit' }, { year: '2-digit', month: 'numeric', day: 'numeric' }, { timeZoneName: "short" }, { minute: "numeric", second: "numeric" }, { minute: 'numeric' }, { weekday: "short", year: "numeric", month: "numeric", day: "numeric" }, { hour: "numeric", minute: "numeric", timeZoneName: "short" }, { hour: 'numeric', minute: 'numeric', timeZone: 'UTC', timeZoneName: 'short' }, { hour: 'numeric', timeZone: 'America/New_York', timeZoneName: 'short' }, { hour: 'numeric', timeZone: 'Europe/Paris', timeZoneName: 'short', minute: 'numeric' }, { hour: 'numeric', timeZone: 'Asia/Kolkata', timeZoneName: 'short' }, { timeZone: 'Asia/Tokyo', dateStyle: 'short' }, { hour: 'numeric', minute: 'numeric', second: 'numeric', fractionalSecondDigits: 3 }];
    const nums = [[1234567.891, {}], [0, {}], [-1234.5, {}], [1.005, { maximumFractionDigits: 2 }], [12, { minimumFractionDigits: 2 }], [5, { minimumIntegerDigits: 2 }], [1234.5, { style: 'currency', currency: 'BRL' }], [1234.5, { style: 'currency', currency: 'USD' }], [-3, { style: 'currency', currency: 'EUR' }], [99, { style: 'currency', currency: 'JPY' }], [5, { style: 'currency', currency: 'CHF' }], [5, { style: 'currency', currency: 'USD', currencyDisplay: 'code' }], [1, { style: 'currency', currency: 'USD', currencyDisplay: 'name' }], [2.5, { style: 'currency', currency: 'BRL', currencyDisplay: 'name' }], [5, { style: 'currency', currency: 'USD', minimumFractionDigits: 0 }], [0.256, { style: 'percent' }], [0.256, { style: 'percent', maximumFractionDigits: 1 }], [999, { notation: 'compact' }], [1234, { notation: 'compact' }], [15500, { notation: 'compact' }], [999999, { notation: 'compact' }], [1234567, { notation: 'compact' }], [1.5e9, { notation: 'compact' }], [2.1e12, { notation: 'compact' }], [1234567, { notation: 'compact', compactDisplay: 'long' }], [25e6, { notation: 'compact', compactDisplay: 'long' }], [1200, { notation: 'compact', compactDisplay: 'long' }], [1234, { notation: 'compact', maximumFractionDigits: 2 }], [123456, { maximumSignificantDigits: 2 }], [0.00012345, { maximumSignificantDigits: 3 }], [1.5, { minimumSignificantDigits: 4 }], [1234567, { useGrouping: false }], [5, { signDisplay: 'always' }], [0, { signDisplay: 'exceptZero' }], [-5, { signDisplay: 'never' }], [NaN, {}], [Infinity, {}], [-Infinity, {}], [1e21, {}], [16, { style: 'unit', unit: 'kilometer' }], [16, { style: 'unit', unit: 'byte', unitDisplay: 'long' }], [3, { style: 'unit', unit: 'megabyte' }], [2, { style: 'unit', unit: 'hour', unitDisplay: 'long' }], [1, { style: 'unit', unit: 'minute', unitDisplay: 'long' }], [2, { style: 'unit', unit: 'second', unitDisplay: 'narrow' }], [12345678901234567890n, {}], [2.5, { maximumFractionDigits: 0 }], [-0.4, { maximumFractionDigits: 0 }], [1234, {}], [12345, {}]];
    for (const l of ['en-US', 'pt-BR']) {
      for (const o of dates) p(l, o, new Intl.DateTimeFormat(l, { ...Z, ...o }).format(D));
      p(new Intl.DateTimeFormat(l, { ...Z, dateStyle: 'medium', timeStyle: 'short' }).formatToParts(D));
      p(D.toLocaleString(l, Z), D.toLocaleDateString(l, Z), D.toLocaleTimeString(l, Z), D.toLocaleTimeString(l, { ...Z, hour: 'numeric', minute: 'numeric' }), D.toLocaleDateString(l, { ...Z, month: 'long' }), D.toLocaleString(l, { ...Z, month: 'long' }));
      for (const [n, o] of nums) p(l, String(n), o, new Intl.NumberFormat(l, o).format(n));
      p(new Intl.NumberFormat(l, { style: 'currency', currency: 'USD' }).formatToParts(-1234.5), (1234.5).toLocaleString(l), 123n.toLocaleString(l), [1234.5, 1].toLocaleString(l));
      const pr = new Intl.PluralRules(l), po = new Intl.PluralRules(l, { type: 'ordinal' }); p([0, 1, 1.5, 2, 5, 1000000].map(n => pr.select(n)), [1, 2, 3, 4, 11, 12, 13, 21, 22, 23, 101, 111].map(n => po.select(n)), pr.resolvedOptions().locale);
      const r = new Intl.RelativeTimeFormat(l), ra = new Intl.RelativeTimeFormat(l, { numeric: 'auto' }), rs = new Intl.RelativeTimeFormat(l, { style: 'short' });
      for (const u of ['second', 'minute', 'hour', 'day', 'week', 'month', 'quarter', 'year']) p(r.format(1, u), r.format(-2, u + 's'), r.format(5, u), ra.format(-1, u), ra.format(0, u), ra.format(1, u), rs.format(-1, u), rs.format(-3, u));
      for (const a of [[], ['a'], ['a', 'b'], ['a', 'b', 'c']]) p(new Intl.ListFormat(l).format(a), new Intl.ListFormat(l, { type: 'disjunction' }).format(a));
      const w = ['zebra', 'Éa', 'ea', 'eb', 'a10', 'a2', 'A2', 'B', 'b', '_x', '1', 'ç', 'c', 'd', '-', ' z', 'é', 'e', 'E', '$', 'résumé', 'resume', 'Resume']; p([...w].sort(new Intl.Collator(l).compare), [...w].sort(new Intl.Collator(l, { numeric: true }).compare), [...w].sort((a, b) => a.localeCompare(b, l)));
      p(new Intl.Collator(l, { sensitivity: 'base' }).compare('É', 'e'), new Intl.Collator(l, { sensitivity: 'accent' }).compare('E', 'e'), 'a'.localeCompare('á', l, { sensitivity: 'base' }), 'a'.localeCompare('b'), 'a10'.localeCompare('a9', l, { numeric: true }));
    }
    p(new Intl.NumberFormat('pt-BR').resolvedOptions(), new Intl.DateTimeFormat('en-US', { ...Z, year: 'numeric', hour: 'numeric' }).resolvedOptions(), new Intl.DateTimeFormat('pt-BR', Z).resolvedOptions());
    p(Intl.getCanonicalLocales('EN-us'), Intl.NumberFormat.supportedLocalesOf(['en-US', 'pt']), Object.prototype.toString.call(Intl), new Intl.Locale('pt-BR').language, new Intl.Locale('pt-BR').region, String(new Intl.Locale('en-US')), typeof new Intl.NumberFormat().format, Intl.NumberFormat('en').format(1e3));
    for (const f of [() => new Intl.NumberFormat('en', { style: 'currency' }), () => new Intl.DateTimeFormat('en', { timeZone: 'X/Y' }), () => new Intl.NumberFormat('x_y'), () => new Intl.DateTimeFormat('en').format(NaN)]) try { f(); p('no'); } catch (e) { p(e.name); }
    p('ação'.normalize('NFD').replace(/[\u0300-\u036f]/g, ''), 'a\u0301'.normalize() === 'á', 'ế'.normalize('NFD').length, '한'.normalize('NFD').length, '한'.normalize('NFD').normalize('NFC') === '한');
  }, [
    "en-US {} 3/5/2024",
    "en-US {\"dateStyle\":\"full\"} Tuesday, March 5, 2024",
    "en-US {\"dateStyle\":\"long\"} March 5, 2024",
    "en-US {\"dateStyle\":\"medium\"} Mar 5, 2024",
    "en-US {\"dateStyle\":\"short\"} 3/5/24",
    "en-US {\"timeStyle\":\"full\"} 2:08:09 PM Brasilia Standard Time",
    "en-US {\"timeStyle\":\"long\"} 2:08:09 PM GMT-3",
    "en-US {\"timeStyle\":\"medium\"} 2:08:09 PM",
    "en-US {\"timeStyle\":\"short\"} 2:08 PM",
    "en-US {\"dateStyle\":\"full\",\"timeStyle\":\"short\"} Tuesday, March 5, 2024 at 2:08 PM",
    "en-US {\"dateStyle\":\"long\",\"timeStyle\":\"medium\"} March 5, 2024 at 2:08:09 PM",
    "en-US {\"dateStyle\":\"medium\",\"timeStyle\":\"short\"} Mar 5, 2024, 2:08 PM",
    "en-US {\"dateStyle\":\"short\",\"timeStyle\":\"short\"} 3/5/24, 2:08 PM",
    "en-US {\"year\":\"numeric\",\"month\":\"long\"} March 2024",
    "en-US {\"year\":\"numeric\",\"month\":\"short\"} Mar 2024",
    "en-US {\"month\":\"short\",\"day\":\"numeric\"} Mar 5",
    "en-US {\"month\":\"long\",\"day\":\"numeric\"} March 5",
    "en-US {\"weekday\":\"long\"} Tuesday",
    "en-US {\"weekday\":\"short\",\"month\":\"short\",\"day\":\"numeric\"} Tue, Mar 5",
    "en-US {\"weekday\":\"long\",\"month\":\"long\",\"day\":\"numeric\"} Tuesday, March 5",
    "en-US {\"weekday\":\"long\",\"year\":\"numeric\",\"month\":\"long\",\"day\":\"numeric\"} Tuesday, March 5, 2024",
    "en-US {\"year\":\"numeric\",\"month\":\"short\",\"day\":\"numeric\"} Mar 5, 2024",
    "en-US {\"year\":\"numeric\",\"month\":\"2-digit\",\"day\":\"2-digit\"} 03/05/2024",
    "en-US {\"month\":\"numeric\",\"day\":\"numeric\"} 3/5",
    "en-US {\"year\":\"numeric\",\"month\":\"numeric\"} 3/2024",
    "en-US {\"hour\":\"numeric\",\"minute\":\"2-digit\"} 2:08 PM",
    "en-US {\"hour\":\"numeric\"} 2 PM",
    "en-US {\"hour\":\"2-digit\",\"minute\":\"2-digit\"} 02:08 PM",
    "en-US {\"hour\":\"2-digit\",\"minute\":\"2-digit\",\"second\":\"2-digit\",\"hour12\":false} 14:08:09",
    "en-US {\"hour\":\"numeric\",\"minute\":\"numeric\",\"hour12\":true} 2:08 PM",
    "en-US {\"hour\":\"numeric\",\"minute\":\"numeric\",\"hourCycle\":\"h23\"} 14:08",
    "en-US {\"year\":\"numeric\",\"month\":\"short\",\"day\":\"numeric\",\"hour\":\"numeric\",\"minute\":\"numeric\"} Mar 5, 2024, 2:08 PM",
    "en-US {\"month\":\"narrow\"} M",
    "en-US {\"weekday\":\"narrow\"} T",
    "en-US {\"year\":\"numeric\"} 2024",
    "en-US {\"day\":\"numeric\"} 5",
    "en-US {\"month\":\"long\"} March",
    "en-US {\"month\":\"numeric\"} 3",
    "en-US {\"month\":\"2-digit\"} 03",
    "en-US {\"year\":\"2-digit\",\"month\":\"numeric\",\"day\":\"numeric\"} 3/5/24",
    "en-US {\"timeZoneName\":\"short\"} 3/5/2024, GMT-3",
    "en-US {\"minute\":\"numeric\",\"second\":\"numeric\"} 08:09",
    "en-US {\"minute\":\"numeric\"} 8",
    "en-US {\"weekday\":\"short\",\"year\":\"numeric\",\"month\":\"numeric\",\"day\":\"numeric\"} Tue, 3/5/2024",
    "en-US {\"hour\":\"numeric\",\"minute\":\"numeric\",\"timeZoneName\":\"short\"} 2:08 PM GMT-3",
    "en-US {\"hour\":\"numeric\",\"minute\":\"numeric\",\"timeZone\":\"UTC\",\"timeZoneName\":\"short\"} 5:08 PM UTC",
    "en-US {\"hour\":\"numeric\",\"timeZone\":\"America/New_York\",\"timeZoneName\":\"short\"} 12 PM EST",
    "en-US {\"hour\":\"numeric\",\"timeZone\":\"Europe/Paris\",\"timeZoneName\":\"short\",\"minute\":\"numeric\"} 6:08 PM GMT+1",
    "en-US {\"hour\":\"numeric\",\"timeZone\":\"Asia/Kolkata\",\"timeZoneName\":\"short\"} 10 PM GMT+5:30",
    "en-US {\"timeZone\":\"Asia/Tokyo\",\"dateStyle\":\"short\"} 3/6/24",
    "en-US {\"hour\":\"numeric\",\"minute\":\"numeric\",\"second\":\"numeric\",\"fractionalSecondDigits\":3} 2:08:09.045 PM",
    "[{\"type\":\"month\",\"value\":\"Mar\"},{\"type\":\"literal\",\"value\":\" \"},{\"type\":\"day\",\"value\":\"5\"},{\"type\":\"literal\",\"value\":\", \"},{\"type\":\"year\",\"value\":\"2024\"},{\"type\":\"literal\",\"value\":\", \"},{\"type\":\"hour\",\"value\":\"2\"},{\"type\":\"literal\",\"value\":\":\"},{\"type\":\"minute\",\"value\":\"08\"},{\"type\":\"literal\",\"value\":\"\u202f\"},{\"type\":\"dayPeriod\",\"value\":\"PM\"}]",
    "3/5/2024, 2:08:09 PM 3/5/2024 2:08:09 PM 2:08 PM March March",
    "en-US 1234567.891 {} 1,234,567.891",
    "en-US 0 {} 0",
    "en-US -1234.5 {} -1,234.5",
    "en-US 1.005 {\"maximumFractionDigits\":2} 1.01",
    "en-US 12 {\"minimumFractionDigits\":2} 12.00",
    "en-US 5 {\"minimumIntegerDigits\":2} 05",
    "en-US 1234.5 {\"style\":\"currency\",\"currency\":\"BRL\"} R$1,234.50",
    "en-US 1234.5 {\"style\":\"currency\",\"currency\":\"USD\"} $1,234.50",
    "en-US -3 {\"style\":\"currency\",\"currency\":\"EUR\"} -€3.00",
    "en-US 99 {\"style\":\"currency\",\"currency\":\"JPY\"} ¥99",
    "en-US 5 {\"style\":\"currency\",\"currency\":\"CHF\"} CHF\u00a05.00",
    "en-US 5 {\"style\":\"currency\",\"currency\":\"USD\",\"currencyDisplay\":\"code\"} USD\u00a05.00",
    "en-US 1 {\"style\":\"currency\",\"currency\":\"USD\",\"currencyDisplay\":\"name\"} 1.00 US dollars",
    "en-US 2.5 {\"style\":\"currency\",\"currency\":\"BRL\",\"currencyDisplay\":\"name\"} 2.50 Brazilian reals",
    "en-US 5 {\"style\":\"currency\",\"currency\":\"USD\",\"minimumFractionDigits\":0} $5",
    "en-US 0.256 {\"style\":\"percent\"} 26%",
    "en-US 0.256 {\"style\":\"percent\",\"maximumFractionDigits\":1} 25.6%",
    "en-US 999 {\"notation\":\"compact\"} 999",
    "en-US 1234 {\"notation\":\"compact\"} 1.2K",
    "en-US 15500 {\"notation\":\"compact\"} 16K",
    "en-US 999999 {\"notation\":\"compact\"} 1M",
    "en-US 1234567 {\"notation\":\"compact\"} 1.2M",
    "en-US 1500000000 {\"notation\":\"compact\"} 1.5B",
    "en-US 2100000000000 {\"notation\":\"compact\"} 2.1T",
    "en-US 1234567 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 1.2 million",
    "en-US 25000000 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 25 million",
    "en-US 1200 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 1.2 thousand",
    "en-US 1234 {\"notation\":\"compact\",\"maximumFractionDigits\":2} 1.23K",
    "en-US 123456 {\"maximumSignificantDigits\":2} 120,000",
    "en-US 0.00012345 {\"maximumSignificantDigits\":3} 0.000123",
    "en-US 1.5 {\"minimumSignificantDigits\":4} 1.500",
    "en-US 1234567 {\"useGrouping\":false} 1234567",
    "en-US 5 {\"signDisplay\":\"always\"} +5",
    "en-US 0 {\"signDisplay\":\"exceptZero\"} 0",
    "en-US -5 {\"signDisplay\":\"never\"} 5",
    "en-US NaN {} NaN",
    "en-US Infinity {} ∞",
    "en-US -Infinity {} -∞",
    "en-US 1e+21 {} 1,000,000,000,000,000,000,000",
    "en-US 16 {\"style\":\"unit\",\"unit\":\"kilometer\"} 16 km",
    "en-US 16 {\"style\":\"unit\",\"unit\":\"byte\",\"unitDisplay\":\"long\"} 16 bytes",
    "en-US 3 {\"style\":\"unit\",\"unit\":\"megabyte\"} 3 MB",
    "en-US 2 {\"style\":\"unit\",\"unit\":\"hour\",\"unitDisplay\":\"long\"} 2 hours",
    "en-US 1 {\"style\":\"unit\",\"unit\":\"minute\",\"unitDisplay\":\"long\"} 1 minute",
    "en-US 2 {\"style\":\"unit\",\"unit\":\"second\",\"unitDisplay\":\"narrow\"} 2s",
    "en-US 12345678901234567890 {} 12,345,678,901,234,567,890",
    "en-US 2.5 {\"maximumFractionDigits\":0} 3",
    "en-US -0.4 {\"maximumFractionDigits\":0} -0",
    "en-US 1234 {} 1,234",
    "en-US 12345 {} 12,345",
    "[{\"type\":\"minusSign\",\"value\":\"-\"},{\"type\":\"currency\",\"value\":\"$\"},{\"type\":\"integer\",\"value\":\"1\"},{\"type\":\"group\",\"value\":\",\"},{\"type\":\"integer\",\"value\":\"234\"},{\"type\":\"decimal\",\"value\":\".\"},{\"type\":\"fraction\",\"value\":\"50\"}] 1,234.5 123 1,234.5,1",
    "[\"other\",\"one\",\"other\",\"other\",\"other\",\"other\"] [\"one\",\"two\",\"few\",\"other\",\"other\",\"other\",\"other\",\"one\",\"two\",\"few\",\"one\",\"other\"] en",
    "in 1 second 2 seconds ago in 5 seconds 1 second ago now in 1 second 1 sec. ago 3 sec. ago",
    "in 1 minute 2 minutes ago in 5 minutes 1 minute ago this minute in 1 minute 1 min. ago 3 min. ago",
    "in 1 hour 2 hours ago in 5 hours 1 hour ago this hour in 1 hour 1 hr. ago 3 hr. ago",
    "in 1 day 2 days ago in 5 days yesterday today tomorrow 1 day ago 3 days ago",
    "in 1 week 2 weeks ago in 5 weeks last week this week next week 1 wk. ago 3 wk. ago",
    "in 1 month 2 months ago in 5 months last month this month next month 1 mo. ago 3 mo. ago",
    "in 1 quarter 2 quarters ago in 5 quarters last quarter this quarter next quarter 1 qtr. ago 3 qtrs. ago",
    "in 1 year 2 years ago in 5 years last year this year next year 1 yr. ago 3 yr. ago",
    " ",
    "a a",
    "a and b a or b",
    "a, b, and c a, b, or c",
    "[\" z\",\"_x\",\"-\",\"$\",\"1\",\"a10\",\"a2\",\"A2\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"] [\" z\",\"_x\",\"-\",\"$\",\"1\",\"a2\",\"A2\",\"a10\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"] [\" z\",\"_x\",\"-\",\"$\",\"1\",\"a10\",\"a2\",\"A2\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"]",
    "0 0 0 -1 1",
    "pt-BR {} 05/03/2024",
    "pt-BR {\"dateStyle\":\"full\"} terça-feira, 5 de março de 2024",
    "pt-BR {\"dateStyle\":\"long\"} 5 de março de 2024",
    "pt-BR {\"dateStyle\":\"medium\"} 5 de mar. de 2024",
    "pt-BR {\"dateStyle\":\"short\"} 05/03/2024",
    "pt-BR {\"timeStyle\":\"full\"} 14:08:09 Horário Padrão de Brasília",
    "pt-BR {\"timeStyle\":\"long\"} 14:08:09 BRT",
    "pt-BR {\"timeStyle\":\"medium\"} 14:08:09",
    "pt-BR {\"timeStyle\":\"short\"} 14:08",
    "pt-BR {\"dateStyle\":\"full\",\"timeStyle\":\"short\"} terça-feira, 5 de março de 2024 às 14:08",
    "pt-BR {\"dateStyle\":\"long\",\"timeStyle\":\"medium\"} 5 de março de 2024 às 14:08:09",
    "pt-BR {\"dateStyle\":\"medium\",\"timeStyle\":\"short\"} 5 de mar. de 2024, 14:08",
    "pt-BR {\"dateStyle\":\"short\",\"timeStyle\":\"short\"} 05/03/2024, 14:08",
    "pt-BR {\"year\":\"numeric\",\"month\":\"long\"} março de 2024",
    "pt-BR {\"year\":\"numeric\",\"month\":\"short\"} mar. de 2024",
    "pt-BR {\"month\":\"short\",\"day\":\"numeric\"} 5 de mar.",
    "pt-BR {\"month\":\"long\",\"day\":\"numeric\"} 5 de março",
    "pt-BR {\"weekday\":\"long\"} terça-feira",
    "pt-BR {\"weekday\":\"short\",\"month\":\"short\",\"day\":\"numeric\"} ter., 5 de mar.",
    "pt-BR {\"weekday\":\"long\",\"month\":\"long\",\"day\":\"numeric\"} terça-feira, 5 de março",
    "pt-BR {\"weekday\":\"long\",\"year\":\"numeric\",\"month\":\"long\",\"day\":\"numeric\"} terça-feira, 5 de março de 2024",
    "pt-BR {\"year\":\"numeric\",\"month\":\"short\",\"day\":\"numeric\"} 5 de mar. de 2024",
    "pt-BR {\"year\":\"numeric\",\"month\":\"2-digit\",\"day\":\"2-digit\"} 05/03/2024",
    "pt-BR {\"month\":\"numeric\",\"day\":\"numeric\"} 05/03",
    "pt-BR {\"year\":\"numeric\",\"month\":\"numeric\"} 03/2024",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"2-digit\"} 14:08",
    "pt-BR {\"hour\":\"numeric\"} 14",
    "pt-BR {\"hour\":\"2-digit\",\"minute\":\"2-digit\"} 14:08",
    "pt-BR {\"hour\":\"2-digit\",\"minute\":\"2-digit\",\"second\":\"2-digit\",\"hour12\":false} 14:08:09",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"numeric\",\"hour12\":true} 2:08 PM",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"numeric\",\"hourCycle\":\"h23\"} 14:08",
    "pt-BR {\"year\":\"numeric\",\"month\":\"short\",\"day\":\"numeric\",\"hour\":\"numeric\",\"minute\":\"numeric\"} 5 de mar. de 2024, 14:08",
    "pt-BR {\"month\":\"narrow\"} M",
    "pt-BR {\"weekday\":\"narrow\"} T",
    "pt-BR {\"year\":\"numeric\"} 2024",
    "pt-BR {\"day\":\"numeric\"} 5",
    "pt-BR {\"month\":\"long\"} março",
    "pt-BR {\"month\":\"numeric\"} 3",
    "pt-BR {\"month\":\"2-digit\"} 03",
    "pt-BR {\"year\":\"2-digit\",\"month\":\"numeric\",\"day\":\"numeric\"} 05/03/24",
    "pt-BR {\"timeZoneName\":\"short\"} 05/03/2024, BRT",
    "pt-BR {\"minute\":\"numeric\",\"second\":\"numeric\"} 08:09",
    "pt-BR {\"minute\":\"numeric\"} 8",
    "pt-BR {\"weekday\":\"short\",\"year\":\"numeric\",\"month\":\"numeric\",\"day\":\"numeric\"} ter., 05/03/2024",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"numeric\",\"timeZoneName\":\"short\"} 14:08 BRT",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"numeric\",\"timeZone\":\"UTC\",\"timeZoneName\":\"short\"} 17:08 UTC",
    "pt-BR {\"hour\":\"numeric\",\"timeZone\":\"America/New_York\",\"timeZoneName\":\"short\"} 12 GMT-5",
    "pt-BR {\"hour\":\"numeric\",\"timeZone\":\"Europe/Paris\",\"timeZoneName\":\"short\",\"minute\":\"numeric\"} 18:08 GMT+1",
    "pt-BR {\"hour\":\"numeric\",\"timeZone\":\"Asia/Kolkata\",\"timeZoneName\":\"short\"} 22 GMT+5:30",
    "pt-BR {\"timeZone\":\"Asia/Tokyo\",\"dateStyle\":\"short\"} 06/03/2024",
    "pt-BR {\"hour\":\"numeric\",\"minute\":\"numeric\",\"second\":\"numeric\",\"fractionalSecondDigits\":3} 14:08:09,045",
    "[{\"type\":\"day\",\"value\":\"5\"},{\"type\":\"literal\",\"value\":\" de \"},{\"type\":\"month\",\"value\":\"mar.\"},{\"type\":\"literal\",\"value\":\" de \"},{\"type\":\"year\",\"value\":\"2024\"},{\"type\":\"literal\",\"value\":\", \"},{\"type\":\"hour\",\"value\":\"14\"},{\"type\":\"literal\",\"value\":\":\"},{\"type\":\"minute\",\"value\":\"08\"}]",
    "05/03/2024, 14:08:09 05/03/2024 14:08:09 14:08 março março",
    "pt-BR 1234567.891 {} 1.234.567,891",
    "pt-BR 0 {} 0",
    "pt-BR -1234.5 {} -1.234,5",
    "pt-BR 1.005 {\"maximumFractionDigits\":2} 1,01",
    "pt-BR 12 {\"minimumFractionDigits\":2} 12,00",
    "pt-BR 5 {\"minimumIntegerDigits\":2} 05",
    "pt-BR 1234.5 {\"style\":\"currency\",\"currency\":\"BRL\"} R$\u00a01.234,50",
    "pt-BR 1234.5 {\"style\":\"currency\",\"currency\":\"USD\"} US$\u00a01.234,50",
    "pt-BR -3 {\"style\":\"currency\",\"currency\":\"EUR\"} -€\u00a03,00",
    "pt-BR 99 {\"style\":\"currency\",\"currency\":\"JPY\"} JP¥\u00a099",
    "pt-BR 5 {\"style\":\"currency\",\"currency\":\"CHF\"} CHF\u00a05,00",
    "pt-BR 5 {\"style\":\"currency\",\"currency\":\"USD\",\"currencyDisplay\":\"code\"} USD\u00a05,00",
    "pt-BR 1 {\"style\":\"currency\",\"currency\":\"USD\",\"currencyDisplay\":\"name\"} 1,00 Dólar americano",
    "pt-BR 2.5 {\"style\":\"currency\",\"currency\":\"BRL\",\"currencyDisplay\":\"name\"} 2,50 Reais brasileiros",
    "pt-BR 5 {\"style\":\"currency\",\"currency\":\"USD\",\"minimumFractionDigits\":0} US$\u00a05",
    "pt-BR 0.256 {\"style\":\"percent\"} 26%",
    "pt-BR 0.256 {\"style\":\"percent\",\"maximumFractionDigits\":1} 25,6%",
    "pt-BR 999 {\"notation\":\"compact\"} 999",
    "pt-BR 1234 {\"notation\":\"compact\"} 1,2\u00a0mil",
    "pt-BR 15500 {\"notation\":\"compact\"} 16\u00a0mil",
    "pt-BR 999999 {\"notation\":\"compact\"} 1\u00a0mi",
    "pt-BR 1234567 {\"notation\":\"compact\"} 1,2\u00a0mi",
    "pt-BR 1500000000 {\"notation\":\"compact\"} 1,5\u00a0bi",
    "pt-BR 2100000000000 {\"notation\":\"compact\"} 2,1\u00a0tri",
    "pt-BR 1234567 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 1,2 milhão",
    "pt-BR 25000000 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 25 milhões",
    "pt-BR 1200 {\"notation\":\"compact\",\"compactDisplay\":\"long\"} 1,2 mil",
    "pt-BR 1234 {\"notation\":\"compact\",\"maximumFractionDigits\":2} 1,23\u00a0mil",
    "pt-BR 123456 {\"maximumSignificantDigits\":2} 120.000",
    "pt-BR 0.00012345 {\"maximumSignificantDigits\":3} 0,000123",
    "pt-BR 1.5 {\"minimumSignificantDigits\":4} 1,500",
    "pt-BR 1234567 {\"useGrouping\":false} 1234567",
    "pt-BR 5 {\"signDisplay\":\"always\"} +5",
    "pt-BR 0 {\"signDisplay\":\"exceptZero\"} 0",
    "pt-BR -5 {\"signDisplay\":\"never\"} 5",
    "pt-BR NaN {} NaN",
    "pt-BR Infinity {} ∞",
    "pt-BR -Infinity {} -∞",
    "pt-BR 1e+21 {} 1.000.000.000.000.000.000.000",
    "pt-BR 16 {\"style\":\"unit\",\"unit\":\"kilometer\"} 16 km",
    "pt-BR 16 {\"style\":\"unit\",\"unit\":\"byte\",\"unitDisplay\":\"long\"} 16 bytes",
    "pt-BR 3 {\"style\":\"unit\",\"unit\":\"megabyte\"} 3 MB",
    "pt-BR 2 {\"style\":\"unit\",\"unit\":\"hour\",\"unitDisplay\":\"long\"} 2 horas",
    "pt-BR 1 {\"style\":\"unit\",\"unit\":\"minute\",\"unitDisplay\":\"long\"} 1 minuto",
    "pt-BR 2 {\"style\":\"unit\",\"unit\":\"second\",\"unitDisplay\":\"narrow\"} 2 s",
    "pt-BR 12345678901234567890 {} 12.345.678.901.234.567.890",
    "pt-BR 2.5 {\"maximumFractionDigits\":0} 3",
    "pt-BR -0.4 {\"maximumFractionDigits\":0} -0",
    "pt-BR 1234 {} 1.234",
    "pt-BR 12345 {} 12.345",
    "[{\"type\":\"minusSign\",\"value\":\"-\"},{\"type\":\"currency\",\"value\":\"US$\"},{\"type\":\"literal\",\"value\":\"\u00a0\"},{\"type\":\"integer\",\"value\":\"1\"},{\"type\":\"group\",\"value\":\".\"},{\"type\":\"integer\",\"value\":\"234\"},{\"type\":\"decimal\",\"value\":\",\"},{\"type\":\"fraction\",\"value\":\"50\"}] 1.234,5 123 1.234,5,1",
    "[\"one\",\"one\",\"one\",\"other\",\"other\",\"many\"] [\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\",\"other\"] pt",
    "em 1 segundo há 2 segundos em 5 segundos há 1 segundo agora em 1 segundo há 1 seg. há 3 seg.",
    "em 1 minuto há 2 minutos em 5 minutos há 1 minuto este minuto em 1 minuto há 1 min. há 3 min.",
    "em 1 hora há 2 horas em 5 horas há 1 hora esta hora em 1 hora há 1 h há 3 h",
    "em 1 dia há 2 dias em 5 dias ontem hoje amanhã há 1 dia há 3 dias",
    "em 1 semana há 2 semanas em 5 semanas semana passada esta semana próxima semana há 1 sem. há 3 sem.",
    "em 1 mês há 2 meses em 5 meses mês passado este mês próximo mês há 1 mês há 3 meses",
    "em 1 trimestre há 2 trimestres em 5 trimestres último trimestre este trimestre próximo trimestre há 1 trim. há 3 trim.",
    "em 1 ano há 2 anos em 5 anos ano passado este ano próximo ano há 1 ano há 3 anos",
    " ",
    "a a",
    "a e b a ou b",
    "a, b e c a, b ou c",
    "[\" z\",\"_x\",\"-\",\"$\",\"1\",\"a10\",\"a2\",\"A2\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"] [\" z\",\"_x\",\"-\",\"$\",\"1\",\"a2\",\"A2\",\"a10\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"] [\" z\",\"_x\",\"-\",\"$\",\"1\",\"a10\",\"a2\",\"A2\",\"b\",\"B\",\"c\",\"ç\",\"d\",\"e\",\"E\",\"é\",\"ea\",\"Éa\",\"eb\",\"resume\",\"Resume\",\"résumé\",\"zebra\"]",
    "0 0 0 -1 1",
    "{\"locale\":\"pt-BR\",\"numberingSystem\":\"latn\",\"style\":\"decimal\",\"minimumIntegerDigits\":1,\"minimumFractionDigits\":0,\"maximumFractionDigits\":3,\"useGrouping\":\"auto\",\"notation\":\"standard\",\"signDisplay\":\"auto\",\"roundingIncrement\":1,\"roundingMode\":\"halfExpand\",\"roundingPriority\":\"auto\",\"trailingZeroDisplay\":\"auto\"} {\"locale\":\"en-US\",\"calendar\":\"gregory\",\"numberingSystem\":\"latn\",\"timeZone\":\"America/Sao_Paulo\",\"hourCycle\":\"h12\",\"hour12\":true,\"year\":\"numeric\",\"hour\":\"numeric\"} {\"locale\":\"pt-BR\",\"calendar\":\"gregory\",\"numberingSystem\":\"latn\",\"timeZone\":\"America/Sao_Paulo\",\"year\":\"numeric\",\"month\":\"2-digit\",\"day\":\"2-digit\"}",
    "[\"en-US\"] [\"en-US\",\"pt\"] [object Intl] pt BR en-US function 1,000",
    "TypeError",
    "RangeError",
    "RangeError",
    "RangeError",
    "acao true 3 3 true",
  ]);
  await transcript('array holes', async p => {
    const t = (name, run) => { let value; try { value = JSON.stringify(run()); } catch (error) { value = `THROW ${error.message}`; } p(`${name}: ${value}`); };
    const s = a => { let r = a.length + '|'; for (let i = 0; i < a.length; i++) r += i in a ? String(a[i]) + ',' : '_,'; return r; };
    t('in',()=>[0 in Array(3),0 in [,1],1 in [,1]]);
    t('keys',()=>[Object.keys([,1]),Object.keys(Array(3)),Object.getOwnPropertyNames([,1])]);
    t('concat-map',()=>{const r=Array(3).concat('abc').map(s=>s.length);return [r.length,0 in r,r[3]]});
    t('visits',()=>['forEach','map','filter','some','every','find','findIndex'].map(m=>{let n=0;[,1,,2][m](()=>{n++;return m==='every'});return m+n}));
    t('reduce',()=>{let n=0;[,1,,2].reduce((a,b)=>{n++;return a+b},0);return n});
    t('delete',()=>{const a=[1,2,3];delete a[1];return [a.length,1 in a,Object.keys(a)]});
    t('length',()=>{const a=[1];a.length=3;return [1 in a,a.length]});
    t('gap',()=>{const a=[];a[3]=1;return [0 in a,a.length]});
    t('proto',()=>{Array.prototype[1]='p';const v=[1,,3][1];delete Array.prototype[1];return v});
    t('forin',()=>{const k=[];for(const i in [,5,,6])k.push(i);return k});
    t('spread',()=>[0 in [...[,1]],0 in Array.from([,1]),0 in Array(2).fill(0)]);
    t('slice',()=>[0 in [,1].slice(),0 in [,1].reverse(),[3,,1].sort().length,2 in [3,,1].sort()]);
    t('search',()=>[[,1].indexOf(undefined),[,1].includes(undefined),[,1].join('-'),[,[1,,2]].flat().length]);
    t('json',()=>[,1]);
    t('literals',()=>[s([,]),s([1,,]),s([,,1]),s([...[1,,2],,3]),s([1,,...[,2]])]);
    t('mutators',()=>{const m=(n,...x)=>{const a=[3,,1,undefined,,2];const r=a[n](...x);return [s(a),Array.isArray(r)?s(r):r]};return [m('push',1),m('pop'),m('shift'),m('unshift',0),m('splice',1,3),m('splice',0,2,'x','y','z'),m('splice',1,0,7),m('reverse'),m('sort'),m('sort',(a,b)=>b-a),m('fill',9,1,3),m('copyWithin',0,1),m('copyWithin',2,0,3)]});
    t('pop hole',()=>{const a=[1,,];return [a.pop()===undefined,s(a),[,1].shift()===undefined]});
    t('copies',()=>{const a=[3,,1,undefined];return [s(a.slice(1)),s(a.concat([,5],[6,,])),s(a.toReversed()),s(a.toSorted()),s(a.toSpliced(0,1)),s(a.with(0,1)),s(a.map(x=>x)),s(a.filter(()=>true)),s(a.flat()),s(a.flatMap(x=>[x,,x])),s([...a]),s(Array.from(a)),s(Array.from({length:2})),s(Array.of(...a)),s(structuredClone(a))]});
    t('iterate',()=>{const a=[1,,2];return [[...a.keys()],[...a.entries()],[...a.values()].length,Object.entries(a),Object.values(a),{...a},Object.assign({},a),Object.keys(a)]});
    t('like',()=>{const o={length:4,1:'x',3:undefined};const n=[];Array.prototype.forEach.call(o,(x,i)=>n.push(i));const p={length:3,0:'a',2:'c'};Array.prototype.reverse.call(p);const q={length:3,0:'a'};Array.prototype.shift.call(q);return [n,s(Array.prototype.map.call(o,x=>x)),p,q,s(Array.prototype.slice.call(o)),Array.prototype.indexOf.call(o,undefined)]});
    t('refill',()=>{const a=Array(4);a[1]=undefined;a[3]=0;const b=s(a);a[0]=1;a[2]=2;return [b,s(a),a.length]});
    t('shrink',()=>{const a=[1,,,4];a.length=2;const b=s(a);a.length=0;a.push(1);a.length=4;return [b,s(a)]});
    t('sealed',()=>{const a=[1,,3];Object.freeze(a);const r=[Object.isFrozen(a),s(a),Reflect.set(a,1,5),Reflect.deleteProperty(a,0)];const b=[1,,3];Object.preventExtensions(b);return [...r,Reflect.set(b,1,5),Reflect.set(b,0,5),s(b)]});
    t('define',()=>{const a=[1,,3];Object.defineProperty(a,1,{value:2,writable:true,enumerable:true,configurable:true});return [s(a),Object.getOwnPropertyDescriptor([,1],0)===undefined,a.hasOwnProperty(1),[,1].hasOwnProperty(0),Object.hasOwn([,1],1)]});
    t('reduceRight',()=>[[,1,,2].reduceRight((a,b,i)=>a+'-'+b+i,'z'),(()=>{try{[,,].reduce((a,b)=>a)}catch(e){return e.name}})(),[,,5].reduce((a,b)=>a)]);
    t('search',()=>[[1,,undefined].indexOf(undefined),[undefined,,].lastIndexOf(undefined),[,,].lastIndexOf(undefined),[,1,1].indexOf(1,2),[,1].findLast(x=>!x)===undefined,[1,,].findLastIndex(x=>!x),[,1].at(0)===undefined]);
    t('proto',()=>{Array.prototype[1]='p';try{const a=[1,,3];return [a[1],1 in a,a.hasOwnProperty(1),[undefined,undefined][1]===undefined,[...a],a.join()]}finally{delete Array.prototype[1]}});
    t('spreadcall',()=>[Math.max(...[1,,2]),((...a)=>s(a))(...[1,,2]),((a=5,b=6)=>[a,b])(...[,1]),(function(){return arguments.length}).apply(null,[,,1])]);
    t('args',()=>(function(){delete arguments[0];return [0 in arguments,arguments.length]})(1,2));
    t('destructure',()=>{const [a=1,b=2,...c]=[,,,4];return [a,b,s(c)]});
    t('json',()=>[JSON.stringify([,1,undefined]),JSON.stringify({a:[,]})]);
    t('class',()=>{class L extends Array{}const l=new L(3);l[1]=1;return [s(l),s(l.map(x=>x+1)),l.map(x=>x) instanceof L]});
    t('sortstable',()=>{const a=[5,,4,,undefined,3,1];return [s(a.sort((x,y)=>x-y)),Object.keys(a)]});
    t('newarr',()=>[s(Array(2)),s(new Array(3).fill().map((_, i)=>i)),s([...Array(2)]),s([...Array(2).keys()]),s(Array.apply(null,Array(2)))]);
  }, [
    "in: [false,false,true]",
    "keys: [[\"1\"],[],[\"1\",\"length\"]]",
    "concat-map: [4,false,3]",
    "visits: [\"forEach2\",\"map2\",\"filter2\",\"some2\",\"every2\",\"find4\",\"findIndex4\"]",
    "reduce: 2",
    "delete: [3,false,[\"0\",\"2\"]]",
    "length: [false,3]",
    "gap: [false,4]",
    "proto: \"p\"",
    "forin: [\"1\",\"3\"]",
    "spread: [true,true,true]",
    "slice: [false,true,3,false]",
    "search: [-1,true,\"-1\",2]",
    "json: [null,1]",
    "literals: [\"1|_,\",\"2|1,_,\",\"3|_,_,1,\",\"5|1,undefined,2,_,3,\",\"4|1,_,undefined,2,\"]",
    "mutators: [[\"7|3,_,1,undefined,_,2,1,\",7],[\"5|3,_,1,undefined,_,\",2],[\"5|_,1,undefined,_,2,\",3],[\"7|0,3,_,1,undefined,_,2,\",7],[\"3|3,_,2,\",\"3|_,1,undefined,\"],[\"7|x,y,z,1,undefined,_,2,\",\"2|3,_,\"],[\"7|3,7,_,1,undefined,_,2,\",\"0|\"],[\"6|2,_,undefined,1,_,3,\",\"6|2,_,undefined,1,_,3,\"],[\"6|1,2,3,undefined,_,_,\",\"6|1,2,3,undefined,_,_,\"],[\"6|3,2,1,undefined,_,_,\",\"6|3,2,1,undefined,_,_,\"],[\"6|3,9,9,undefined,_,2,\",\"6|3,9,9,undefined,_,2,\"],[\"6|_,1,undefined,_,2,2,\",\"6|_,1,undefined,_,2,2,\"],[\"6|3,_,3,_,1,2,\",\"6|3,_,3,_,1,2,\"]]",
    "pop hole: [true,\"1|1,\",true]",
    "copies: [\"3|_,1,undefined,\",\"8|3,_,1,undefined,_,5,6,_,\",\"4|undefined,1,undefined,3,\",\"4|1,3,undefined,undefined,\",\"3|undefined,1,undefined,\",\"4|1,undefined,1,undefined,\",\"4|3,_,1,undefined,\",\"3|3,1,undefined,\",\"3|3,1,undefined,\",\"6|3,3,1,1,undefined,undefined,\",\"4|3,undefined,1,undefined,\",\"4|3,undefined,1,undefined,\",\"2|undefined,undefined,\",\"4|3,undefined,1,undefined,\",\"4|3,_,1,undefined,\"]",
    "iterate: [[0,1,2],[[0,1],[1,null],[2,2]],3,[[\"0\",1],[\"2\",2]],[1,2],{\"0\":1,\"2\":2},{\"0\":1,\"2\":2},[\"0\",\"2\"]]",
    "like: [[1,3],\"4|_,x,_,undefined,\",{\"0\":\"c\",\"2\":\"a\",\"length\":3},{\"length\":2},\"4|_,x,_,undefined,\",3]",
    "refill: [\"4|_,undefined,_,0,\",\"4|1,undefined,2,0,\",4]",
    "shrink: [\"2|1,_,\",\"4|1,_,_,_,\"]",
    "sealed: [true,\"3|1,_,3,\",false,false,false,true,\"3|5,_,3,\"]",
    "define: [\"3|1,2,3,\",true,true,false,true]",
    "reduceRight: [\"z-23-11\",\"TypeError\",5]",
    "search: [2,0,-1,2,true,1,true]",
    "proto: [\"p\",true,false,true,[1,\"p\",3],\"1,p,3\"]",
    "spreadcall: [null,\"3|1,undefined,2,\",[5,1],3]",
    "args: [false,2]",
    "destructure: [1,2,\"2|undefined,4,\"]",
    "json: [\"[null,1,null]\",\"{\\\"a\\\":[null]}\"]",
    "class: [\"3|_,1,_,\",\"3|_,2,_,\",true]",
    "sortstable: [\"7|1,3,4,5,undefined,_,_,\",[\"0\",\"1\",\"2\",\"3\",\"4\"]]",
    "newarr: [\"2|_,_,\",\"3|0,1,2,\",\"2|undefined,undefined,\",\"2|0,1,\",\"2|undefined,undefined,\"]",
  ]);
  await transcript('array callbacks', async p => {
    const t = (name, run) => { let value; try { value = JSON.stringify(run()); } catch (error) { value = `THROW ${error.name}`; } p(`${name}: ${value}`); };
    const s = a => { let r = a.length + '|'; for (let i = 0; i < a.length; i++) r += i in a ? String(a[i]) + ',' : '_,'; return r; };
    const run=(m,change,init)=>{const a=[1,2,3,4,5],seen=[];const r=a[m](...(init?[(z,x,i)=>{seen.push([x,i]);change(a,i);return z+x}]:[(x,i)=>{seen.push([x,i]);change(a,i);return m==='every'}]));return [seen,r,a]};
    const changes={remove:(a,i)=>{if(i===1)delete a[3]},splice:(a,i)=>{if(i===0)a.splice(1,1)},grow:a=>{if(a.length<9)a.push(0)},write:(a,i)=>{a[i+1]=i*10},shrink:(a,i)=>{if(i===2)a.length=2},shift:a=>{a.shift()},unset:(a,i)=>{a[4]=undefined}};
    for(const m of ['forEach','map','filter','flatMap','some','every','find','findIndex','findLast','findLastIndex'])for(const c in changes)t(m+' '+c,()=>run(m,changes[c]));
    for(const m of ['reduce','reduceRight'])for(const c in changes)t(m+' '+c,()=>run(m,changes[c],true));
    t('receivers',()=>[Array.prototype.map.call('héy',x=>x+x),Array.prototype.filter.call({length:3,0:1,2:3},()=>true),Array.prototype.find.call({length:2},(x,i)=>i===1)===undefined,Array.prototype.reduce.call('abc',(a,b)=>b+a),Array.prototype.forEach.call('a',function(x,i,o){if(typeof o!=='object')throw 1})===undefined]);
    t('empty',()=>[].reduce((a,b)=>a)); t('nullish',()=>Array.prototype.map.call(null,x=>x));
    t('proxy',()=>{const log=[];const p=new Proxy([1,,3],{has(o,k){log.push('has '+String(k));return k in o},get(o,k){if(typeof k==='string'&&k!=='constructor')log.push('get '+k);return o[k]}});p.forEach(x=>x);return log});
  }, [
    "forEach remove: [[[1,0],[2,1],[3,2],[5,4]],null,[1,2,3,null,5]]",
    "forEach splice: [[[1,0],[3,1],[4,2],[5,3]],null,[1,3,4,5]]",
    "forEach grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],null,[1,2,3,4,5,0,0,0,0]]",
    "forEach write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],null,[1,0,10,20,30,40]]",
    "forEach shrink: [[[1,0],[2,1],[3,2]],null,[1,2]]",
    "forEach shift: [[[1,0],[3,1],[5,2]],null,[4,5]]",
    "forEach unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],null,[1,2,3,4,null]]",
    "map remove: [[[1,0],[2,1],[3,2],[5,4]],[false,false,false,null,false],[1,2,3,null,5]]",
    "map splice: [[[1,0],[3,1],[4,2],[5,3]],[false,false,false,false,null],[1,3,4,5]]",
    "map grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],[false,false,false,false,false],[1,2,3,4,5,0,0,0,0]]",
    "map write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],[false,false,false,false,false],[1,0,10,20,30,40]]",
    "map shrink: [[[1,0],[2,1],[3,2]],[false,false,false,null,null],[1,2]]",
    "map shift: [[[1,0],[3,1],[5,2]],[false,false,false,null,null],[4,5]]",
    "map unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],[false,false,false,false,false],[1,2,3,4,null]]",
    "filter remove: [[[1,0],[2,1],[3,2],[5,4]],[],[1,2,3,null,5]]",
    "filter splice: [[[1,0],[3,1],[4,2],[5,3]],[],[1,3,4,5]]",
    "filter grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],[],[1,2,3,4,5,0,0,0,0]]",
    "filter write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],[],[1,0,10,20,30,40]]",
    "filter shrink: [[[1,0],[2,1],[3,2]],[],[1,2]]",
    "filter shift: [[[1,0],[3,1],[5,2]],[],[4,5]]",
    "filter unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],[],[1,2,3,4,null]]",
    "flatMap remove: [[[1,0],[2,1],[3,2],[5,4]],[false,false,false,false],[1,2,3,null,5]]",
    "flatMap splice: [[[1,0],[3,1],[4,2],[5,3]],[false,false,false,false],[1,3,4,5]]",
    "flatMap grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],[false,false,false,false,false],[1,2,3,4,5,0,0,0,0]]",
    "flatMap write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],[false,false,false,false,false],[1,0,10,20,30,40]]",
    "flatMap shrink: [[[1,0],[2,1],[3,2]],[false,false,false],[1,2]]",
    "flatMap shift: [[[1,0],[3,1],[5,2]],[false,false,false],[4,5]]",
    "flatMap unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],[false,false,false,false,false],[1,2,3,4,null]]",
    "some remove: [[[1,0],[2,1],[3,2],[5,4]],false,[1,2,3,null,5]]",
    "some splice: [[[1,0],[3,1],[4,2],[5,3]],false,[1,3,4,5]]",
    "some grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],false,[1,2,3,4,5,0,0,0,0]]",
    "some write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],false,[1,0,10,20,30,40]]",
    "some shrink: [[[1,0],[2,1],[3,2]],false,[1,2]]",
    "some shift: [[[1,0],[3,1],[5,2]],false,[4,5]]",
    "some unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],false,[1,2,3,4,null]]",
    "every remove: [[[1,0],[2,1],[3,2],[5,4]],true,[1,2,3,null,5]]",
    "every splice: [[[1,0],[3,1],[4,2],[5,3]],true,[1,3,4,5]]",
    "every grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],true,[1,2,3,4,5,0,0,0,0]]",
    "every write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],true,[1,0,10,20,30,40]]",
    "every shrink: [[[1,0],[2,1],[3,2]],true,[1,2]]",
    "every shift: [[[1,0],[3,1],[5,2]],true,[4,5]]",
    "every unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],true,[1,2,3,4,null]]",
    "find remove: [[[1,0],[2,1],[3,2],[null,3],[5,4]],null,[1,2,3,null,5]]",
    "find splice: [[[1,0],[3,1],[4,2],[5,3],[null,4]],null,[1,3,4,5]]",
    "find grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],null,[1,2,3,4,5,0,0,0,0]]",
    "find write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],null,[1,0,10,20,30,40]]",
    "find shrink: [[[1,0],[2,1],[3,2],[null,3],[null,4]],null,[1,2]]",
    "find shift: [[[1,0],[3,1],[5,2],[null,3],[null,4]],null,[]]",
    "find unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],null,[1,2,3,4,null]]",
    "findIndex remove: [[[1,0],[2,1],[3,2],[null,3],[5,4]],-1,[1,2,3,null,5]]",
    "findIndex splice: [[[1,0],[3,1],[4,2],[5,3],[null,4]],-1,[1,3,4,5]]",
    "findIndex grow: [[[1,0],[2,1],[3,2],[4,3],[5,4]],-1,[1,2,3,4,5,0,0,0,0]]",
    "findIndex write: [[[1,0],[0,1],[10,2],[20,3],[30,4]],-1,[1,0,10,20,30,40]]",
    "findIndex shrink: [[[1,0],[2,1],[3,2],[null,3],[null,4]],-1,[1,2]]",
    "findIndex shift: [[[1,0],[3,1],[5,2],[null,3],[null,4]],-1,[]]",
    "findIndex unset: [[[1,0],[2,1],[3,2],[4,3],[null,4]],-1,[1,2,3,4,null]]",
    "findLast remove: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,2,3,null,5]]",
    "findLast splice: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,3,4,5]]",
    "findLast grow: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,2,3,4,5,0,0,0,0]]",
    "findLast write: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,0,10,20,30,40]]",
    "findLast shrink: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,2]]",
    "findLast shift: [[[5,4],[5,3],[5,2],[5,1],[5,0]],null,[]]",
    "findLast unset: [[[5,4],[4,3],[3,2],[2,1],[1,0]],null,[1,2,3,4,null]]",
    "findLastIndex remove: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,2,3,null,5]]",
    "findLastIndex splice: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,3,4,5]]",
    "findLastIndex grow: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,2,3,4,5,0,0,0,0]]",
    "findLastIndex write: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,0,10,20,30,40]]",
    "findLastIndex shrink: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,2]]",
    "findLastIndex shift: [[[5,4],[5,3],[5,2],[5,1],[5,0]],-1,[]]",
    "findLastIndex unset: [[[5,4],[4,3],[3,2],[2,1],[1,0]],-1,[1,2,3,4,null]]",
    "reduce remove: [[[2,1],[3,2],[5,4]],11,[1,2,3,null,5]]",
    "reduce splice: [[[2,1],[3,2],[4,3],[5,4]],15,[1,2,3,4,5]]",
    "reduce grow: [[[2,1],[3,2],[4,3],[5,4]],15,[1,2,3,4,5,0,0,0,0]]",
    "reduce write: [[[2,1],[10,2],[20,3],[30,4]],63,[1,2,10,20,30,40]]",
    "reduce shrink: [[[2,1],[3,2]],6,[1,2]]",
    "reduce shift: [[[2,1],[4,2]],7,[3,4,5]]",
    "reduce unset: [[[2,1],[3,2],[4,3],[null,4]],null,[1,2,3,4,null]]",
    "reduceRight remove: [[[4,3],[3,2],[2,1],[1,0]],15,[1,2,3,null,5]]",
    "reduceRight splice: [[[4,3],[3,2],[2,1],[1,0]],15,[1,3,4,5]]",
    "reduceRight grow: [[[4,3],[3,2],[2,1],[1,0]],15,[1,2,3,4,5,0,0,0,0]]",
    "reduceRight write: [[[4,3],[3,2],[2,1],[1,0]],15,[1,0,10,20,30]]",
    "reduceRight shrink: [[[4,3],[3,2],[2,1],[1,0]],15,[1,2]]",
    "reduceRight shift: [[[4,3],[4,2],[4,1],[4,0]],21,[5]]",
    "reduceRight unset: [[[4,3],[3,2],[2,1],[1,0]],15,[1,2,3,4,null]]",
    "receivers: [[\"hh\",\"éé\",\"yy\"],[1,3],true,\"cba\",true]",
    "empty: THROW TypeError",
    "nullish: THROW TypeError",
    "proxy: [\"get forEach\",\"get length\",\"has 0\",\"get 0\",\"has 1\",\"has 2\",\"get 2\"]",
  ]);
  console.log(failures ? `${failures} failures` : 'library: ok');
})();
