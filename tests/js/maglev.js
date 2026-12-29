let failures = 0;
function check(name, actual, expected) { if (!Object.is(actual, expected)) { failures++; console.log(`FAIL ${name}: ${actual} != ${expected}`); } }

function sum(n) { let s = 0; for (let i = 0; i < n; i++) s += i; return s; }
check('int loop', sum(5000), 12497500); check('int32 overflow becomes double', sum(100000), 4999950000);
function harmonic(n) { let s = 0; for (let i = 1; i <= n; i++) s += 1 / i; return s; }
check('float loop', harmonic(5000), 9.094508852984404); check('float loop again', harmonic(10), 2.9289682539682538);
function power(n) { let x = 1; for (let i = 0; i < n; i++) x = x * 3; return x; }
check('overflow to infinity', power(3000), Infinity); check('double precision', power(40), 12157665459056929000);
function lcg(n) { let s = 1; for (let i = 0; i < n; i++) s = (s * 1103515245 + 12345) & 0x7fffffff; return s; }
check('lossy product then mask', lcg(5000), 1341408512);

function mod(a, b, n) { let r = 0; for (let i = 0; i < n; i++) r = a % b; return r; }
mod(7, 3, 3000);
check('int modulus', mod(7, 3, 1), 1); check('negative dividend', mod(-7, 3, 1), -1); check('minus zero modulus', mod(-6, 3, 1), -0);
check('modulus by zero', mod(5, 0, 1), NaN); check('int min % -1', mod(-2147483648, -1, 1), -0); check('positive % -1', mod(6, -1, 1), 0);
check('float modulus', mod(5.5, 2, 3000), 1.5); check('float modulus infinity', mod(5.5, Infinity, 1), 5.5); check('large quotient', mod(1e300, 7, 1), 1e300 % 7);

function product(a, b, n) { let r = 0; for (let i = 0; i < n; i++) r = a * b; return r; }
product(3, 4, 3000); check('minus zero product', product(0, -5, 1), -0); check('product overflow', product(65536, 65536, 1), 4294967296);
function negate(a, n) { let r = 0; for (let i = 0; i < n; i++) r = -a; return r; }
negate(3, 3000); check('negate zero', negate(0, 1), -0); check('negate int min', negate(-2147483648, 1), 2147483648); check('negate float', negate(1.5, 3000), -1.5);

function shifts(n) { let a = 1, b = -1, c = 0; for (let i = 0; i < n; i++) { a = (a << (i & 7)) ^ i; b = (b >>> (i & 15)) + i; c = (c + (a >> 3)) | 0; } return [a, b, c].join(); }
const shiftsCold = shifts(300); shifts(5000); check('shifts', shifts(300), shiftsCold);
function unsigned(x, n) { let r = 0; for (let i = 0; i < n; i++) r = x >>> 0; return r; }
unsigned(1, 3000); check('unsigned', unsigned(-1, 1), 4294967295);
function truncate(x, n) { let r = 0; for (let i = 0; i < n; i++) r = x | 0; return r; }
truncate(1.5, 3000);
for (const [x, expected] of [[4294967297.9, 1], [-4294967297.9, -1], [1e20, 1661992960], [-1e20, -1661992960], [NaN, 0], [Infinity, 0], [2147483648, -2147483648], [2 ** 84, 0], [1e19, -1981284352], [0.9, 0], [-0.9, 0]]) check(`truncate ${x}`, truncate(x, 1), expected);
function not(x, n) { let r = 0; for (let i = 0; i < n; i++) r = ~x; return r; }
not(1, 3000); check('bitwise not', not(2147483647, 1), -2147483648); check('bitwise not float', not(1.5, 3000), -2);

function compare(a, b, n) { let r = 0; for (let i = 0; i < n; i++) { r = 0; if (a < b) r += 1; if (a <= b) r += 2; if (a > b) r += 4; if (a >= b) r += 8; if (a === b) r += 16; if (a !== b) r += 32; if (a == b) r += 64; if (a != b) r += 128; if (!(a < b)) r += 256; } return r; }
compare(1, 2, 3000); check('less', compare(1, 2, 1), 163); check('equal', compare(2, 2, 1), 346); check('greater', compare(3, 2, 1), 428);
compare(1.5, 2, 3000); check('float less', compare(1.5, 2, 1), 163); check('NaN', compare(NaN, 2, 1), 416); check('NaN both', compare(NaN, NaN, 1), 416); check('zeros', compare(0, -0, 1), 346);
function flags(a, b, n) { let r = 0; for (let i = 0; i < n; i++) { const x = a < b, y = a === b; r = (x ? 1 : 0) + (!y ? 2 : 0) + (x || y ? 4 : 0) + (x && !y ? 8 : 0); } return r; }
flags(1, 2, 3000); check('boolean values', flags(1, 2, 1), 15); check('boolean values 2', flags(2, 2, 1), 4); check('boolean values 3', flags(NaN, 2.5, 3000), 2);
function truthy(x, n) { let r = 0; for (let i = 0; i < n; i++) r = (x ? 1 : 0) + (!x ? 2 : 0); return r; }
truthy(1, 3000);
for (const [x, expected] of [[0, 2], [-0, 2], [NaN, 2], [0.5, 1], [-1, 1], [null, 2], [undefined, 2], [true, 1], [false, 2], [Infinity, 1]]) check(`truthy ${x}`, truthy(x, 1), expected);
function nullish(x, n) { let r = 0; for (let i = 0; i < n; i++) r = x ?? 7; return r; }
nullish(1, 3000); check('nullish null', nullish(null, 1), 7); check('nullish zero', nullish(0, 1), 0); check('nullish undefined', nullish(undefined, 1), 7); check('nullish false', nullish(false, 1), false);

function nested(n) { let c = 0; for (let i = 0; i < n; i++) { let j = 0; while (j < i) { if ((i ^ j) & 1) c += j; else c -= 1; j++; if (j > 50) break; } if (i % 7 === 3) continue; c = c + (i & 3); } return c; }
const nestedCold = nested(20); nested(400); check('nested loops', nested(20), nestedCold); check('nested hot', nested(400), 224214);
function doWhile(n) { let i = 0, s = 0; do { s += i * 2; i++; } while (i < n); return s; }
check('do while', doWhile(5000), 24995000);
function osrInner(n) { let t = 0.5; for (let i = 0; i < 3; i++) for (let j = 0; j < n; j++) t += j * 0.25; return t; }
check('osr in inner loop', osrInner(3000), 3374100.0 - 224.5 + 0);
function parameters(a, b) { let c = 0; while (a > 0) { a = a - 1; b = b + a; c = b; } return c; }
check('assigned parameters', parameters(5000, 1), 12497501); check('assigned float parameters', parameters(4.5, 0.5), 8);
function pressure(n) { let a = 1, b = 2, c = 3, d = 4, e = 5, f = 6, g = 7, h = 8, i = 9, j = 10, k = 11, l = 12, m = 13, o = 14, p = 15, q = 16; for (let x = 0; x < n; x++) { a = b + 1; b = c ^ d; c = d + e & 1023; d = e ^ f; e = f + g & 1023; f = g ^ h; g = h + i & 1023; h = i ^ j; i = j + k & 1023; j = k ^ l; k = l + m & 1023; l = m ^ o; m = o + p & 1023; o = p ^ q; p = q + a & 1023; q = a ^ x; } return a + b * 3 + c * 5 + d * 7 + e * 11 + f * 13 + g * 17 + h * 19 + i * 23 + j * 29 + k * 31 + l * 37 + m * 41 + o * 43 + p * 47 + q * 53; }
const pressureCold = pressure(37); pressure(3000); check('register pressure', pressure(37), pressureCold);
function floats(n) { let a = .1, b = .2, c = .3, d = .4, e = .5, f = .6, g = .7, h = .8, i = .9, j = 1.1, k = 1.2, l = 1.3, m = 1.4, o = 1.5, p = 1.6, q = 1.7, r = 1.8; for (let x = 0; x < n; x++) { a = b * .5 + c; b = c - d; c = d * .5 + e; d = e - f; e = f * .5 + g; f = g - h; g = h * .5 + i; h = i - j; i = j * .5 + k; j = k - l; k = l * .5 + m; l = m - o; m = o * .5 + p; o = p - q; p = q * .5 + r; q = r - a; r = a * .25 + .1; } return a + b + c + d + e + f + g + h + i + j + k + l + m + o + p + q + r; }
const floatsCold = floats(37); floats(3000); check('double register pressure', floats(37), floatsCold);
function swap(n) { let a = 1, b = 2, c = 3.5, d = 4.5; for (let i = 0; i < n; i++) { let t = a; a = b; b = t; t = c; c = d; d = t; } return a * 1000 + b * 100 + c * 10 + d; }
check('parallel moves', swap(3001), 2 * 1000 + 100 + 45 + 3.5);

function fib(n) { return n < 2 ? n : fib(n - 1) + fib(n - 2); }
check('recursion', fib(20), 6765); check('float recursion', fib(10.5), fib(10.5)); check('string argument', fib('7'), 13);
function isEven(n) { return n === 0 ? true : isOdd(n - 1); }
function isOdd(n) { return n === 0 ? false : isEven(n - 1); }
for (let i = 0; i < 200; i++) isEven(20); check('mutual recursion', isEven(301), false);
function scale(x) { return x * 3; }
function apply(n, k) { let s = 0; for (let i = 0; i < n; i++) s += scale(i + k); return s; }
check('native calls', apply(3000, 0), 13495500); check('callee deopts under caller', apply(3000, 0.5), 13500000); check('callee overflow', apply(3, 1e9), 9000000009);
check('string through native calls', apply(2, 'a'), '0NaNNaN'.length ? 0 + NaN + NaN : 0);
let factor = 2; function scaled(n) { let s = 0; for (let i = 0; i < n; i++) s += i * factor; return s; }
check('captured value', scaled(3000), 8997000); factor = 3; check('captured value changed', scaled(3000), 13495500);
function helper(x) { return x + 1; }
function useHelper(n) { let s = 0; for (let i = 0; i < n; i++) s = helper(s); return s; }
check('known function', useHelper(3000), 3000); helper = function (x) { return x + 2; }; check('replaced function', useHelper(3000), 6000);
function missing(a, b) { return b === undefined ? a : a + b; }
function arity(n) { let s = 0; for (let i = 0; i < n; i++) s += twoOrOne(i) + twoOrOne(i, 1) + twoOrOne(i, 1, 2); return s; }
function twoOrOne(a, b) { return b ? a + b : a; }
check('arity mismatch', arity(3000), 13501500);
function mixed(n) { let s = 0; for (let i = 0; i < n; i++) { s += i; if (i === 2500) s += 0.5; if (i === 2900) s += 'x'; } return s; }
check('late type change', mixed(2902), '4206450.5x2901');
function depth(n) { return n === 0 ? 0 : 1 + depth(n - 1); }
for (let i = 0; i < 300; i++) depth(5);
let error = ''; try { depth(1e6); } catch (e) { error = e.name; } check('native stack overflow', error, 'RangeError'); check('recovers after overflow', depth(100), 100);
function calls(n) { let x = 0.5, y = 3, z = 7; for (let i = 0; i < n; i++) { x = x + scale(y); z = z ^ scale(z & 15); y = i & 7; } return x + y + z; }
const callsCold = calls(50); calls(3000); check('values live across calls', calls(50), callsCold);
function unusedLoop(n) { let s = 0; for (let i = 0; i < n; i++) { if (i > 1e9) { for (let j = 0; j < 3; j++) s += j; } s += 2; } return s; }
check('unreached inner loop', unusedLoop(3000), 6000);
async function awaiting(n) { let s = 0; for (let i = 0; i < 3; i++) s += await fib(n); return s; }
awaiting(12).then(value => { check('native code inside a fiber', value, 432); function foldConstants(n) { let r = 0; for (let i = 0; i < n; i++) { const a = 6, b = 7; r = a * b + (a << 3) - (b % 4) + (~a) + (a < b ? 1 : 0) + (-b >>> 28); } return r; }
check('constant folding', foldConstants(3000), 96);
function minusZeroIdentity(x, n) { let r = 0; for (let i = 0; i < n; i++) r = x + 0; return r; }
minusZeroIdentity(1.5, 3000); check('x + 0 is not an identity for -0', minusZeroIdentity(-0, 1), 0);
function common(a, b, n) { let r = 0; for (let i = 0; i < n; i++) { r = a * b + a * b; if (a < b) r += b * a; r -= a * b; } return r; }
check('common subexpressions', common(3, 5, 3000), 30); check('common subexpressions after overflow', common(65536, 65537, 3000), 8590065664);
function firstIteration(n) { let a = 0, b = 0; for (let i = 0; i < n; i++) { if (i === 0) { a = 5; continue; } b += a; if (b > 1e6) break; } return b; }
check('peeled loop', firstIteration(3000), 14995); check('peeled loop with one iteration', firstIteration(1), 0); check('peeled loop with none', firstIteration(0), 0); check('peeled loop with break', firstIteration(1e9), 1000005);

function square(x) { return x * x; }
function squares(a, b) { return square(a) + square(b); }
function sumSquares(n) { let s = 0; for (let i = 0; i < n; i++) s = (s + squares(i & 255, 3)) | 0; return s; }
square(2); squares(1, 2); check('nested inlining', sumSquares(5000), 106508180);
function pick(a, b) { if (a > b) return a; for (let i = 0; i < 3; i++) b++; return b; }
function pickAll(n) { let s = 0; for (let i = 0; i < n; i++) s += pick(i & 7, 3); return s; }
pick(1, 2); pick(2, 1); check('inlined loop and returns', pickAll(4000), 23000);
function inner(x, k) { return x * k + 1; }
function middle(x, k) { const before = x + 1; return before + inner(x, k) + before; }
function outer(k, n) { let s = 0, last = 0; for (let i = 0; i < n; i++) { last = middle(i, k); s += last; } return s + last / 2; }
inner(1, 2); middle(1, 2); outer(2, 4000);
check('deopt inside two inlined frames', outer(0.5, 100), 12800.25); check('deopt with a string', outer('3', 3), 30.5); check('deopt with overflow', outer(1e9, 6), 17500000054.5);
function noReturn(x) { x + 1; }
function useNoReturn(n) { let r = 0; for (let i = 0; i < n; i++) r = noReturn(i, 2); return r; }
noReturn(1); check('inlined undefined result', useNoReturn(3000), undefined);
function isSmall(x) { return x < 10; }
function countSmall(n) { let c = 0; for (let i = 0; i < n; i++) if (!isSmall(i)) c++; else if (isSmall(i + 5)) c += 2; return c; }
isSmall(1); check('inlined predicate', countSmall(3000), 3000);
let redefined = x => x + 1;
function callRedefined(n) { let s = 0; for (let i = 0; i < n; i++) s += redefined(i); return s; }
redefined(1); check('before redefinition', callRedefined(3000), 4501500); redefined = x => x - 1; check('after redefinition', callRedefined(3000), 4495500);

function hash(n) { let h = 7; for (let i = 0; i < n; i++) h = (h * 31 + i) | 0; return h; }
check('truncated hash', hash(5000), 930192075);
function wrap(a, b, n) { let r = 0; for (let i = 0; i < n; i++) r = (a + b - 1) | 0; return r; }
wrap(1, 2, 3000); check('truncated sum', wrap(2147483647, 2147483647, 3000), -3);
function wrapAndUse(a, b, n) { let r = 0, s = 0; for (let i = 0; i < n; i++) { s = a + b; r = s | 0; } return s + r; }
wrapAndUse(1, 2, 3000); check('sum also used exactly', wrapAndUse(2147483647, 2, 3000), 2);
function lossy(a, n) { let r = 0; for (let i = 0; i < n; i++) r = (a * a + 1) | 0; return r; }
lossy(3, 3000); check('product beyond 2^53 is not truncated', lossy(2147483647, 3000), 0);
function divide(a, b, n) { let r = 0; for (let i = 0; i < n; i++) r = (a / b) | 0; return r; }
divide(7, 2, 3000); check('truncated division', divide(-7, 2, 3000), -3); check('truncated division by zero', divide(5, 0, 1), 0); check('int min / -1', divide(-2147483648, -1, 1), -2147483648);
function fraction(a, n) { let r = 0; for (let i = 0; i < n; i++) r = (a / 2 + a / 2) | 0; return r; }
check('division inside a sum keeps the fraction', fraction(3, 3000), 3);
function unsignedSum(a, n) { let r = 0; for (let i = 0; i < n; i++) r = ((a >>> 0) + (a >>> 0)) | 0; return r; }
unsignedSum(1, 3000); check('truncated unsigned sum', unsignedSum(-1, 3000), -2);

(() => {
  const count = a => { let n = 0; for (let i = 0; i < a.length; i++) if (i in a) n++; return n; };
  const total = a => { let s = 0; for (let i = 0; i < a.length; i++) { const v = a[i]; s += v === undefined ? 1000 : v; } return s; };
  const add = a => { let s = 0; for (let i = 0; i < a.length; i++) s += a[i]; return s; };
  const store = (a, n) => { for (let i = 0; i < n; i += 2) a[i] = i; return a; };
  const packed = Array.from({ length: 3000 }, (_, i) => i);
  check('packed total', total(packed), 4498500); check('packed count', count(packed), 3000); check('packed add', add(packed), 4498500);
  delete packed[10]; delete packed[2999];
  check('holey total after optimisation', total(packed), 4497491); check('holey count after optimisation', count(packed), 2998); check('holey add after optimisation', add(packed), NaN);
  packed[10] = 10; packed[2999] = 2999;
  check('refilled add', add(packed), 4498500); check('refilled count', count(packed), 3000);
  packed.length = 3002; check('grown count', count(packed), 3000); check('grown total', total(packed), 4500500);
  const sparse = store(Array(4000), 4000);
  check('sparse count', count(sparse), 2000); check('sparse total', total(sparse), 5998000);
  const gaps = store([], 4000); check('gap count', count(gaps), 2000); check('gap length', gaps.length, 3999);
  Array.prototype[1] = 7;
  try { check('inherited element in hot loop', total(sparse), 5997007); } finally { delete Array.prototype[1]; }
  const literal = n => { let s = 0; for (let i = 0; i < n; i++) { const a = [i, , 1]; s += (1 in a) ? 1000 : a.length; } return s; };
  check('holey literal in hot loop', literal(4000), 12000);
  let visited = 0; for (let i = 0; i < 2000; i++) [, i, , i].forEach(() => visited++); check('callbacks skip holes', visited, 4000);
})();

console.log(failures ? `${failures} failures` : 'maglev: ok'); });
