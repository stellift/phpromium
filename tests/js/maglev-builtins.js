let failures = 0;
function check(name, actual, expected) { if (!Object.is(actual, expected)) { failures++; console.log(`FAIL ${name}: ${String(actual)} != ${String(expected)}`); } }
function repeat(run, ...values) { let result; for (let i = 0; i < 1500; i++) result = run(...values); return result; }

function aliased(n) { let text = 'a', copies = []; for (let i = 0; i < n; i++) { const before = text; text += 'b' + i; if (i % 3 === 0) copies.push(before); } return copies.join() + '|' + text; }
check('copies keep their text', repeat(aliased, 7), 'a,ab0b1b2,ab0b1b2b3b4b5|ab0b1b2b3b4b5b6');
function twoAccumulators(n) { let a = '', b = ''; for (let i = 0; i < n; i++) { a += i; b = a; a += '-'; b += '+'; } return a + b; }
check('two accumulators', repeat(twoAccumulators, 4), '0-1-2-3-0-1-2-3+');
function appendAll(text, n) { for (let i = 0; i < n; i++) text += '.'; return text; }
function callerKeepsText() { let text = ''; for (let i = 0; i < 5; i++) { text += i; if (appendAll(text, 3) !== text + '...') return 'changed'; } return text; }
check('callee does not change the text of the caller', repeat(callerKeepsText), '01234');
function selfAppend(n) { let text = 'ab'; for (let i = 0; i < n; i++) text += text; return text; }
check('text appended to itself', repeat(selfAppend, 3), 'abababababababab');
function longText(n) { let text = ''; for (let i = 0; i < n; i++) text += 'xy'; return text.length + text.charAt(n) + text.charCodeAt(n + 1); }
check('long text', longText(50000), '100000x121');
function mixed(value) { return 'n' + value + value + 1; }
check('text and numbers', repeat(mixed, -7), 'n-7-71'); check('text and fractions', repeat(mixed, 0.5), 'n0.50.51'); check('text and null', repeat(mixed, null), 'nnullnull1');
check('text and empty text', repeat((a, b) => a + b + a, '', 'x'), 'x');

const number = (a, b) => [a + b, a - b, a * b, a / b, a % b, a & b, a | b, a ^ b, a << b, a >> b, a >>> b, -a, ~a, a < b, a <= b, a > b, a >= b].join();
number('a', 'b'); number({}, null);
check('integers', repeat(number, 7, 3), '10,4,21,2.3333333333333335,1,3,7,4,56,0,0,-7,-8,false,false,true,true');
check('large numbers', repeat(number, 2147483647, 2), '2147483649,2147483645,4294967294,1073741823.5,1,2,2147483647,2147483645,-4,536870911,536870911,-2147483647,-2147483648,false,false,true,true');
check('not a number', repeat(number, NaN, 1), 'NaN,NaN,NaN,NaN,NaN,0,1,1,0,0,0,NaN,-1,false,false,false,false');
check('negative numbers', repeat(number, -5, 2.5), '-2.5,-7.5,-12.5,-2,0,2,-5,-7,-20,-2,1073741822,5,4,true,true,false,false');
const negate = value => -value, times = (a, b) => a * b; negate('1'); times('1', 2);
check('negated zero', repeat(negate, 0), -0); check('product zero', repeat(times, -3, 0), -0);

function Point(x) { this.x = x; this.y = undefined; this.name = 'point'; }
Point.prototype.sum = function () { return this.x + 1; };
Object.defineProperty(Point.prototype, 'fixed', { value: 1, writable: false }); Object.defineProperty(Point.prototype, 'twice', { get() { return this.x * 2; }, set(value) { this.x = value / 2; } });
function usePoint(x) { const point = new Point(x); point.fixed = 5; point.twice = 20; point.extra = x; return [point.sum(), point.fixed, point.twice, point.name, 'y' in point, 'z' in point, point.hasOwnProperty('y'), point.hasOwnProperty('fixed'), Object.keys(point)].join(); }
check('objects', repeat(usePoint, 4), '11,1,20,point,true,false,true,false,x,y,name,extra');
const frozen = Object.freeze({ a: 1 }), sealed = Object.preventExtensions({ a: 1 }), list = Object.freeze([1]);
function writeProtected() { frozen.a = 2; frozen.b = 2; sealed.a = 3; sealed.b = 3; list[0] = 9; list[1] = 9; try { list.push(4); } catch (error) { return JSON.stringify([frozen, sealed, list]) + error.name; } }
check('protected objects', repeat(writeProtected), '[{"a":1},{"a":3},[1]]TypeError');
function Returning(value) { this.own = 1; return value; }
check('constructor returns object', repeat(value => new Returning(value).other, { other: 7 }), 7); check('constructor returns text', repeat(value => new Returning(value).own, 'text'), 1);
check('constructor returns symbol', repeat(value => new Returning(value).own, Symbol('s')), 1);
function Replaced() {} repeat(() => new Replaced()); Replaced.prototype = { replaced: true }; check('replaced prototype', repeat(() => new Replaced().replaced), true);
const Arrow = () => 1; check('arrow is not a constructor', repeat(() => { try { return new Arrow(); } catch (error) { return error.name; } }), 'TypeError');
class Counter { constructor() { this.count = 0; } } check('class needs new', repeat(() => { try { return Counter(); } catch (error) { return error.name; } }), 'TypeError');
class Field { value = 3; constructor(x) { this.sum = this.value + x; } } check('field initializers', repeat(x => new Field(x).sum, 4), 7);
function Failing(x) { this.x = x; if (x > 1400) throw new Error('late'); } let caught = 0; for (let i = 0; i < 1500; i++) { try { new Failing(i); } catch (error) { caught++; } } check('constructor throws', caught, 99);

function literals(a, b) { const object = { a, b, c: { d: [a, b, [a]] } }, copy = { ...object, a: 9, ['k' + b]: b }; object.a = 0; copy.c.d.push(1); return JSON.stringify([object, copy, [], [undefined, null], { x: 1 }, [1, 2]]); }
check('literals', repeat(literals, 1, 'b'), '[{"a":0,"b":"b","c":{"d":[1,"b",[1],1]}},{"a":9,"b":"b","c":{"d":[1,"b",[1],1]},"kb":"b"},[],[null,null],{"x":1},[1,2]]');
function template() { const object = { a: 1, b: 'x' }, list = [1, 2, 3]; object.a++; list[0]++; list[3] = 4; list.push(5); return object.a + list.join(''); } check('literals are copied', repeat(template), '222345');
function arrays(n) { const list = []; for (let i = 0; i < n; i++) list[i] = i; list.length = 2; list[2] = 'c'; list[5] = 'f'; list.pop(); list.push('p'); return JSON.stringify(list) + list.length + (list[99] === undefined) + (3 in list); }
check('arrays', repeat(arrays, 4), '[0,1,"c",null,null,"p"]6truefalse');
function indices(text) { return [text[0], text[9], text.charAt(1), text.charAt(-1), text.charAt(9), text.charCodeAt(2), text.charCodeAt(9), text.length].join('/'); }
check('ascii text', repeat(indices, 'abc'), 'a//b///99/NaN/3'); check('other text', repeat(indices, 'aé\u{1F600}'), 'a//é///55357/NaN/4'); check('long other text', repeat(indices, 'aéz'.padEnd(80, '-')), 'a/-/é//-/122/45/80');
const math = (a, b) => [Math.floor(a), Math.ceil(a), Math.abs(a), Math.max(a, b), Math.min(a, b), Math.sqrt(b), Math.imul(a, b)].join();
check('math on integers', repeat(math, -3, 4), '-3,-3,3,4,-3,2,-12'); check('math on fractions', repeat(math, -2.5, 2.25), '-3,-2,2.5,2.25,-2.5,1.5,-4'); check('math on NaN', repeat(math, NaN, 1), 'NaN,NaN,NaN,NaN,NaN,1,0');
check('floor of a fraction', repeat(x => Math.floor(x), 0.5), 0); check('floor of negative zero', repeat(x => Math.floor(x), -0), -0); check('ceil of a small number', repeat(x => Math.ceil(x), -0.5), -0); check('largest zero', repeat((a, b) => Math.max(a, b), -0, 0), 0); check('huge floor', repeat(x => Math.floor(x), 1e300), 1e300);
let lowest = 1, highest = 0; for (let i = 0; i < 20000; i++) { const value = Math.random(); lowest = Math.min(lowest, value); highest = Math.max(highest, value); } check('random numbers', lowest >= 0 && lowest < 0.01 && highest > 0.99 && highest < 1, true);
function receiver(a, b) { 'use strict'; return this + ':' + a + b + arguments.length; } check('call', repeat(() => receiver.call('s', 1, 2, 3) + receiver.call(null) + receiver.call()), 's:123null:undefinedundefined0undefined:undefinedundefined0');
check('call of a builtin', repeat(() => Array.prototype.join.call({ length: 2, 0: 'a', 1: 'b' }, '+')), 'a+b'); check('failing call', repeat(() => { try { return receiver.call.call(3); } catch (error) { return error.name; } }), 'TypeError');
check('types', repeat((...values) => values.map(value => typeof value).join(), 1, 0.5, 's', true, undefined, null, {}, () => 1, Symbol(), 1n), 'number,number,string,boolean,undefined,object,object,function,symbol,bigint');
function closures() { const list = []; for (let i = 0; i < 3; i++) { let step = i; list.push(() => step += i); } return list.map(run => run() + run()).join(); } check('closures', repeat(closures), '0,5,10');
function iterate(values) { let text = ''; for (const value of values) { text += value; if (text.length < 4) values.push('z'); } for (const key in { a: 1, b: 2 }) text += key; for (const index in [7, 8]) text += index; return text; }
check('iteration', repeat(() => iterate([1, undefined, 'x'])), '1undefinedxzab01'); check('growing iteration', repeat(() => iterate([1])), '1zzzab01');
const dictionary = {}; for (let i = 0; i < 9000; i++) { const key = 'k' + i % 90; dictionary[key] = (dictionary[key] || 0) + 1; } check('dictionary', Object.keys(dictionary).length + dictionary.k7, 190);
console.log(failures === 0 ? 'maglev-builtins: ok' : `${failures} failures`);
if (failures > 0) throw new Error('maglev-builtins failed');
