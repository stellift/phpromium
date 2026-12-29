const results = {};
const measure = (name, body) => { const start = performance.now(); const value = body(); results[name] = performance.now() - start; return value; };

class Shape { constructor(name) { this.name = name; this.count = 0; } area() { return 0; } touch() { this.count++; return this; } }
class Rect extends Shape { constructor(w, h) { super('rect'); this.w = w; this.h = h; } area() { return this.w * this.h; } }
class Square extends Rect { constructor(s) { super(s, s); } get side() { return this.w; } }
const checks = [];
checks.push(measure('classes', () => { let sum = 0; for (let i = 0; i < 20000; i++) { const s = i & 1 ? new Square(i % 10) : new Rect(i % 7, 2); s.touch().touch(); sum += s.area() + s.count; } return sum; }));
checks.push(measure('prototype chain', () => { const s = new Square(3); let sum = 0; for (let i = 0; i < 100000; i++) { sum += s.touch === Shape.prototype.touch ? s.side : 0; } return sum; }));
function Emitter() { this.listeners = {}; }
Emitter.prototype.on = function (type, listener) { (this.listeners[type] || (this.listeners[type] = [])).push(listener); return this; };
Emitter.prototype.emit = function (type, value) { const list = this.listeners[type]; if (list) for (let i = 0; i < list.length; i++) list[i].call(this, value); };
checks.push(measure('closures', () => { let total = 0; const e = new Emitter(); for (let i = 0; i < 10; i++) e.on('x', v => { total += v + i; }); for (let i = 0; i < 6000; i++) e.emit('x', i); return total; }));
checks.push(measure('collections', () => { const rows = Array.from({ length: 5000 }, (_, id) => ({ id, group: id % 17, tags: ['a' + id % 5] })); let sum = 0; for (let n = 0; n < 4; n++) { sum += rows.filter(r => r.group > 3).map(({ id, ...rest }) => ({ ...rest, key: id })).reduce((a, r) => a + r.key, 0); sum += [...new Map(rows.map(r => [r.group, r]))].length; } return sum; }));
function h(type, props, ...children) { return { type, props: props || {}, children, key: props && props.key }; }
function diff(previous, next, patches) {
  if (previous === next) return;
  if (!previous || typeof previous !== typeof next || previous.type !== next.type) { patches.push(['replace', next]); return; }
  if (typeof next !== 'object') { if (previous !== next) patches.push(['text', next]); return; }
  for (const name in next.props) if (previous.props[name] !== next.props[name]) patches.push(['prop', name, next.props[name]]);
  for (const name in previous.props) if (!(name in next.props)) patches.push(['remove', name]);
  const length = Math.max(previous.children.length, next.children.length);
  for (let i = 0; i < length; i++) diff(previous.children[i], next.children[i], patches);
}
checks.push(measure('virtual tree', () => { const render = n => h('ul', { class: 'list' }, ...Array.from({ length: 200 }, (_, i) => h('li', { key: i, class: i === n ? 'on' : 'off' }, h('span', null, 'item ' + i), h('b', { title: n }, i * n)))); let tree = render(0); let count = 0; for (let n = 1; n < 25; n++) { const next = render(n), patches = []; diff(tree, next, patches); count += patches.length; tree = next; } return count; }));
checks.push(measure('tokenizer', () => { const source = 'let value = (alpha + 42) * beta[7]; '.repeat(120); let count = 0, i = 0; const isWord = c => c >= 97 && c <= 122; while (i < source.length) { const c = source.charCodeAt(i); if (isWord(c)) { while (isWord(source.charCodeAt(i))) i++; count++; } else { switch (c) { case 40: case 41: case 91: case 93: count += 2; break; case 32: break; default: count++; } i++; } } return count; }));
checks.push(measure('dictionary', () => { const seen = {}; let n = 0; for (let i = 0; i < 40000; i++) { const key = 'k' + i % 997; if (seen[key] === undefined) { seen[key] = 0; n++; } seen[key]++; } return n + Object.keys(seen).length; }));
console.log(checks.join());
console.log(Object.entries(results).map(([name, time]) => `${name}: ${time.toFixed(0)} ms`).join('\n'));
