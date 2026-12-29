let failures = 0;
function check(name, actual, expected) { if (!Object.is(actual, expected)) { failures++; console.log(`FAIL ${name}: ${String(actual)} != ${String(expected)}`); } }
const items = n => Array.from({ length: n }, (_, i) => ({ rank: i * 7919 % n, name: 'k' + i * 31 % n }));

function lengths(list) { let total = 0; for (let i = 0; i < list.length; i++) { const word = list[i]; total += word.length; } return total; }
const words = Array.from({ length: 2000 }, (_, i) => 'n' + i);
check('string lengths', lengths(words), 8890);
check('sorted array', lengths(words.slice().sort()), 8890); check('reversed array', lengths(words.slice().reverse()), 8890);
check('shifted array', (() => { const copy = words.slice(); copy.shift(); copy.unshift('n0'); return lengths(copy); })(), 8890);

for (let i = 0; i < 3; i++) {
  check('comparator of numbers', items(300).sort((a, b) => a.rank - b.rank)[7].rank, 7);
  check('comparator of strings', items(300).sort((a, b) => a.name < b.name ? -1 : a.name > b.name ? 1 : 0)[299].name, 'k99');
}

const own = Object.prototype.hasOwnProperty;
function omit(source, names) { const result = {}; for (const key in source) { if (own.call(source, key)) { if (names.indexOf(key) !== -1) continue; result[key] = source[key]; } } return result; }
let kept = ''; for (let i = 0; i < 1500; i++) kept = Object.keys(omit({ a: 1, b: 2, c: 3, d: 4 }, ['b', 'd'])).join();
check('continue in for-in', kept, 'a,c');

function risky(i) { if (i % 7 === 3) throw new Error('e' + i); return i; }
function relay(i) { return risky(i) + 1; }
let caught = 0; for (let i = 0; i < 5000; i++) try { relay(i); } catch (error) { caught += error.message === 'e' + i; }
check('exceptions leave native frames', caught, 714);
function endless(value) { return endless({ value }) + 1; }
for (let i = 0; i < 3; i++) { let kind; try { endless(1); } catch (error) { kind = error.name; } check('stack overflow', kind, 'RangeError'); }

class Shape { constructor(size) { this.size = size; } get area() { return this.size * 2; } set area(value) { this.size = value; } scale(by) { return this.area + by; } }
class Square extends Shape { scale(by) { return super.scale(by) + 1; } }
const square = new Square(4); let scaled = 0; for (let i = 0; i < 5000; i++) { square.area = i % 5; scaled += square.scale(i); }
check('accessors and super', scaled, 12522500);
function read(object) { return object.value; }
for (let i = 0; i < 1500; i++) read({ value: i });
check('inherited value', read(Object.create({ value: 5 })), 5); check('getter value', read({ get value() { return 6; } }), 6);
check('missing value', read({}), undefined); check('null value', read({ value: null }), null); check('proxy value', read(new Proxy({}, { get: () => 7 })), 7);
let message = ''; try { read(undefined); } catch (error) { message = error.message; } check('value of undefined', message.includes("reading 'value'"), true);
function write(object, value) { 'use strict'; object.value = value; return object.value; }
for (let i = 0; i < 1500; i++) write({ value: 0 }, i);
let refused = false; try { write(Object.freeze({ value: 1 }), 2); } catch { refused = true; } check('frozen object', refused, true);
check('write through setter', write({ set value(v) { this.seen = v; }, get value() { return this.seen * 2; } }, 4), 8);
function put(list, index, value) { list[index] = value; return list.length; }
const list = [1, 2, 3], alias = list; for (let i = 0; i < 1500; i++) put(list, i % 3, i);
check('elements written', list.join(), '1497,1498,1499'); check('append', put(alias, 3, 'x'), 4); check('typed array element', (() => { const bytes = new Uint8Array(2); put(bytes, 0, 300); return bytes[0]; })(), 44);

function compare(a, b) { return [a == b, a === b, a < b].join(); }
const values = [1, '1', null, undefined, NaN, true, 0, '', 10n]; for (let i = 0; i < 3000; i++) compare(values[i % 9], values[(i * 5 + 1) % 9]);
check('loose equality', compare(1, '1'), 'true,false,false'); check('nullish equality', compare(null, undefined), 'true,false,false'); check('NaN equality', compare(NaN, NaN), 'false,false,false'); check('bigint equality', compare(10n, 10n), 'true,true,false');
function receiver() { return this; } for (let i = 0; i < 1500; i++) receiver();
check('sloppy receiver', receiver(), globalThis); check('object receiver', receiver.call(list), list);
function defaults(a, b) { return b === undefined ? a : b; } function relayDefaults(a) { return defaults(a); }
for (let i = 0; i < 3000; i++) relayDefaults(i); check('missing argument', relayDefaults('only'), 'only');
function garbage(n) { let last; for (let i = 0; i < n; i++) last = { index: i, previous: last && last.index, text: 'x' + i }; return last; }
check('values survive releases', JSON.stringify(garbage(300000)), '{"index":299999,"previous":299998,"text":"x299999"}');

function guarded(i) { let state = 0, seen = 'p'; try { state = 1; seen = unreliable(i); state = 2; } catch (error) { return seen + state + error.message; } finally { state += 10; } return seen + state; }
function unreliable(i) { if (i % 3 === 0) throw new Error('m' + i); return 'r'; }
let trail = ''; for (let i = 0; i < 3000; i++) trail = (trail + guarded(i)).slice(-20);
check('registers seen by catch', trail, '4r12r12p1m2997r12r12');
function find(list, value) { for (const item of list) if (item === value) return item + '!'; return 'none'; }
let found; for (let i = 0; i < 3000; i++) found = find([1, 2, 3], i % 5); check('missing in for-of', found, 'none'); check('return inside for-of', find(new Set([4, 5]), 5), '5!');
let closed = 0; function* endlessly() { try { while (true) yield 1; } finally { closed++; } }
for (let i = 0; i < 1300; i++) find(endlessly(), 1); check('iterators closed', closed, 1300);
function outer(i) { let total = 0; for (let j = 0; j < 5; j++) { try { total += middle(i, j); } catch (error) { total += error; } } return total; }
function middle(i, j) { if ((i + j) % 4 === 0) throw 100; return innermost(j); }
function innermost(j) { if (j === 3) throw 1000; return 1; }
let total = 0; for (let i = 0; i < 4000; i++) total += outer(i); check('exceptions through native frames', total, 3512000);
function nested(n) { try { try { if (n % 2) throw 'a'; return 'ok'; } finally { closed++; } } catch (error) { return error + n; } }
let last; for (let i = 0; i < 2500; i++) last = nested(i); check('nested handlers', last, 'a2499'); check('finally count', closed, 3800);
function counted(a, b) { return arguments.length + ':' + a + b; } for (let i = 0; i < 3000; i++) last = counted(i);
check('fewer arguments', last, '1:2999undefined'); check('more arguments', counted(1, 2, 3), '3:12'); check('spread arguments', counted(...[7, 8]), '2:78');
function rest(first, ...others) { return first + others.length + (others[1] || ''); } for (let i = 0; i < 3000; i++) last = rest('a', i, 'z');
check('rest', last, 'a2z'); check('empty rest', rest('q'), 'q0');
class Base { constructor(x) { this.x = x; } } class Derived extends Base { constructor(x) { super(x); this.y = [x]; } }
for (let i = 0; i < 3000; i++) last = new Derived(i); check('constructors', JSON.stringify(last), '{"x":2999,"y":[2999]}');

console.log(failures ? `${failures} failures` : 'maglev-heap: ok');
