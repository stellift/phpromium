let failures = 0;
function check(name, actual, expected) { if (!Object.is(actual, expected)) { failures++; console.log(`FAIL ${name}: ${actual} != ${expected}`); } }
function add(a, b) { return a + b; }
for (let i = 0; i < 500; i++) add(i, 1);
check('integer add', add(2, 3), 5);
check('deopt to string', add('a', 1), 'a1');
check('deopt to float', add(0.5, 1), 1.5);
for (let i = 0; i < 500; i++) add('x', 'y');
check('object add', add({}, 1), '[object Object]1');
function overflow(n) { let x = 1; for (let i = 0; i < n; i++) x = x * 3; return x; }
check('integer overflow', overflow(3000), Infinity);
check('precision', overflow(40), 12157665459056929000);
function lcg(n) { let s = 1; for (let i = 0; i < n; i++) s = (s * 1103515245 + 12345) & 0x7fffffff; return s; }
let expected = 1; for (let i = 0; i < 5; i++) expected = (expected * 1103515245 + 12345) & 0x7fffffff;
lcg(3000); check('lcg', lcg(5), expected);
function bits(n) { let h = 5381; for (let i = 0; i < n; i++) h = ((h << 5) + h + i) | 0; return h >>> 0; }
const cold = bits(100); bits(5000); check('hash', bits(100), cold);
function osr() { let s = 0; for (let i = 0; i < 20000; i++) { s += i; if (i === 15000) s = s + 0.5; if (i === 19999) s = 'v' + s; } return s; }
check('osr with deopt', osr(), 'v' + (199990000 + 0.5));
function handler(n) { let caught = 0; for (let i = 0; i < n; i++) { try { if (i % 3 === 0) throw i; } catch (e) { caught += e; } finally { caught++; } } return caught; }
check('try inside hot loop', handler(6000), 5997000 + 6000);
function closures(n) { const f = []; for (let i = 0; i < n; i++) { if (i % 1000 === 0) f.push(() => i); } return f.map(g => g()).join(); }
check('closures in hot loop', closures(4000), '0,1000,2000,3000');
function negativeZero(a, b) { return a * b; }
for (let i = 0; i < 500; i++) negativeZero(i, 2);
check('negative zero', negativeZero(0, -5), -0);
function* counter(n) { for (let i = 0; i < n; i++) yield i; }
let total = 0; for (const v of counter(5000)) total += v; check('hot generator', total, 12497500);
function fib(n) { return n < 2 ? n : fib(n - 1) + fib(n - 2); }
check('recursion', fib(20), 6765);
function sieve(n) { const s = new Array(n + 1).fill(true); let c = 0; for (let i = 2; i <= n; i++) { if (s[i]) { c++; for (let j = i * i; j <= n; j += i) s[j] = false; } } return c; }
check('sieve', sieve(20000), 2262);
function concat(n) { let s = ''; for (let i = 0; i < n; i++) s += 'ab'; return s.length; }
check('concat', concat(5000), 10000);
function inject(o) { return o["a'];system('x');//"]; }
for (let i = 0; i < 500; i++) inject({});
check('hostile property names', inject({ "a'];system('x');//": 7 }), 7);
class Point { constructor(x) { this.x = x; } plus(o) { return new Point(this.x + o.x); } }
let p = new Point(0); for (let i = 0; i < 3000; i++) p = p.plus(new Point(1)); check('hot constructor', p.x, 3000);
function depth(n) { return n === 0 ? 0 : 1 + depth(n - 1); }
for (let i = 0; i < 200; i++) depth(1);
let error = ''; try { depth(1e6); } catch (e) { error = e.name; } check('overflow in compiled code', error, 'RangeError'); check('recovers', depth(100), 100);
console.log(failures ? `${failures} failures` : 'jit: ok');
