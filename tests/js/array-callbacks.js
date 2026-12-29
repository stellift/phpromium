const out = []; const log = v => out.push(JSON.stringify(v));
function run(n) {
  const list = []; for (let i = 0; i < n; i++) list[i] = (i * 7919) % 101 - 50;
  log(list.map((x, i, a) => x + i + a.length)); log(list.filter(x => x > 0)); log(list.reduce((a, x) => a + x)); log(list.reduce((a, x) => a + x, 'z'));
  log([list.some(x => x > 49), list.every(x => x > -51), list.find(x => x < 0), list.findIndex(x => x === 1e9), list.find(x => x === 1e9)]);
  log(list.slice().sort((a, b) => a - b)); log(list.map(x => ({ k: x % 5, x })).sort((a, b) => a.k - b.k)); let sum = 0; list.forEach((x, i) => { sum += x * i; }); log(sum);
  const holey = [3, , 1, undefined, , 2]; const seen = []; holey.forEach((x, i) => seen.push([x, i])); log(seen); const mapped = holey.map(x => x); log([mapped.length, 1 in mapped, 3 in mapped, 4 in mapped, Object.keys(mapped)]);
  log(holey.filter(() => true)); const sorted = holey.slice().sort((a, b) => b - a); log([sorted, sorted.length, 3 in sorted, 4 in sorted]); log([, , 1, , ,].map(x => 2).length); log(holey.find((x, i) => i === 1) === undefined); log(holey.findIndex(x => x === undefined));
  const grow = [1, 2, 3, 4, 5]; let visits = 0; grow.forEach(x => { visits++; if (x < 4) grow.push(9); }); log([visits, grow]); const shrink = [1, 2, 3, 4, 5, 6]; visits = 0; shrink.forEach(() => { visits++; shrink.pop(); }); log([visits, shrink]);
  for (const bad of [() => [].reduce((a, b) => a), () => list.map(3), () => list.map(() => { throw new RangeError('x'); }), () => Object.freeze([3, 1, 2, 5, 4]).sort((a, b) => a - b), () => list.map(null), () => list.reduce(x => x.y.z)]) { try { log(bad()); } catch (e) { log(e.constructor.name); } }
  log(list.map(function () { return this === undefined || this === globalThis; })[0]); log([1, 2, 3, 4].map(function () { 'use strict'; return this; }, 5)); log([4, 5, 6, 7].map(parseInt)); log(['10', '10', '10', '10'].map((x, i) => parseInt(x, i + 2)));
  class Sub extends Array {} const sub = Sub.from([1, 2, 3, 4, 5]); log([sub.map(x => x * 2) instanceof Sub, sub.filter(x => x > 1).length]); log(Array.prototype.map.call({ length: 2, 0: 'a', 1: 'b' }, x => x + x)); log(Array.prototype.map.call('abcde', x => x + x));
  log([5, 1, 4, 2, 3].sort((a, b) => a < b ? 1 : -1)); log([5, 1, 4, 2, 3].sort(() => 0)); log(['b', undefined, 'a', undefined].sort((a, b) => a < b ? -1 : 1)); log([3, 1, 2, 9].sort((a, b) => NaN));
  let nested = 0; [1, 2, 3, 4].forEach(a => [1, 2, 3, 4].forEach(b => [1, 2, 3, 4, 5].forEach(c => { nested += a * b + c; }))); log(nested);
  log([1, 2, 3, 4, 5].map(x => { if (n > 12 && x === 3) return 0.5 + x + 'q'; return x + 1; })); log([[1, 2, 3, 4].forEach(x => x), Array.prototype.map.name, Array.prototype.map.length, Array.prototype.reduce.length, String(Array.prototype.map).slice(0, 14)]);
}
const expected = {
  12: ["[-38,4,46,-13,29,-30,12,54,-5,37,-22,20]","[32,13,35,16]","-116","\"z-50-932-2813-47-635-2516-44-3\"","[false,true,-50,-1,null]","[-50,-47,-44,-28,-25,-9,-6,-3,13,16,32,35]","[{\"k\":-4,\"x\":-9},{\"k\":-4,\"x\":-44},{\"k\":-3,\"x\":-28},{\"k\":-3,\"x\":-3},{\"k\":-2,\"x\":-47},{\"k\":-1,\"x\":-6},{\"k\":0,\"x\":-50},{\"k\":0,\"x\":35},{\"k\":0,\"x\":-25},{\"k\":1,\"x\":16},{\"k\":2,\"x\":32},{\"k\":3,\"x\":13}]","-532","[[3,0],[1,2],[null,3],[2,5]]","[6,false,true,false,[\"0\",\"2\",\"3\",\"5\"]]","[3,1,null,2]","[[3,2,1,null,null,null],6,true,false]","5","true","1","[5,[1,2,3,4,5,9,9,9]]","[3,[1,2,3]]","\"TypeError\"","\"TypeError\"","\"RangeError\"","\"TypeError\"","\"TypeError\"","\"TypeError\"","true","[5,5,5,5]","[4,null,null,null]","[2,3,4,5]","[true,4]","[\"aa\",\"bb\"]","[\"aa\",\"bb\",\"cc\",\"dd\",\"ee\"]","[5,4,3,2,1]","[5,1,4,2,3]","[\"a\",\"b\",null,null]","[3,1,2,9]","740","[2,3,4,5,6]","[null,\"map\",1,1,\"function map()\"]"],
  13: ["[-37,5,47,-12,30,-29,13,55,-4,38,-21,21,63]","[32,13,35,16,38]","-78","\"z-50-932-2813-47-635-2516-44-338\"","[false,true,-50,-1,null]","[-50,-47,-44,-28,-25,-9,-6,-3,13,16,32,35,38]","[{\"k\":-4,\"x\":-9},{\"k\":-4,\"x\":-44},{\"k\":-3,\"x\":-28},{\"k\":-3,\"x\":-3},{\"k\":-2,\"x\":-47},{\"k\":-1,\"x\":-6},{\"k\":0,\"x\":-50},{\"k\":0,\"x\":35},{\"k\":0,\"x\":-25},{\"k\":1,\"x\":16},{\"k\":2,\"x\":32},{\"k\":3,\"x\":13},{\"k\":3,\"x\":38}]","-76","[[3,0],[1,2],[null,3],[2,5]]","[6,false,true,false,[\"0\",\"2\",\"3\",\"5\"]]","[3,1,null,2]","[[3,2,1,null,null,null],6,true,false]","5","true","1","[5,[1,2,3,4,5,9,9,9]]","[3,[1,2,3]]","\"TypeError\"","\"TypeError\"","\"RangeError\"","\"TypeError\"","\"TypeError\"","\"TypeError\"","true","[5,5,5,5]","[4,null,null,null]","[2,3,4,5]","[true,4]","[\"aa\",\"bb\"]","[\"aa\",\"bb\",\"cc\",\"dd\",\"ee\"]","[5,4,3,2,1]","[5,1,4,2,3]","[\"a\",\"b\",null,null]","[3,1,2,9]","740","[2,3,\"3.5q\",5,6]","[null,\"map\",1,1,\"function map()\"]"],
};
let failures = 0;
for (let i = 0; i < 400; i++) {
  const n = i < 390 ? 12 : 13;
  out.length = 0;
  run(n);
  expected[n].forEach((text, index) => { if (out[index] !== text) { failures++; if (failures < 9) console.log('FAIL round ' + i + ': ' + out[index] + ' != ' + text); } });
}
const large = Array.from({ length: 1000 }, (_, i) => i * 7919 % 1009);
if (large.slice().sort((a, b) => a - b).some((x, i, all) => i > 0 && all[i - 1] > x)) { failures++; console.log('FAIL large sort'); }
if (large.map((x, i) => [x % 7, i]).sort((a, b) => a[0] - b[0]).some((x, i, all) => i > 0 && all[i - 1][0] === x[0] && all[i - 1][1] > x[1])) { failures++; console.log('FAIL stable sort'); }
console.log(failures === 0 ? 'array-callbacks: ok' : failures + ' failures');
if (failures > 0) throw new Error('array-callbacks failed');
