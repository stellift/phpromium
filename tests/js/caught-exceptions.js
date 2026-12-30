const boom = i => { if (i % 3 === 0) throw i; return i; };
const loop = n => { let sum = 0, caught = 0; for (let i = 0; i < n; i++) { try { sum += boom(i); } catch (e) { caught += e; if (e === 99999) break; } } return [sum, caught]; };
class Base { constructor(n) { this.n = n; } }
class Kept extends Base { constructor(n) { let t = 0; for (let i = 0; i < n; i++) { try { t += boom(i); } catch (e) { t -= e; } } super(t); this.target = new.target === Kept; } }
const outer = n => { let r = 0; for (let k = 0; k < 3; k++) { try { for (let i = 1; i < n; i++) { try { if (i % 5 === 0) boom(3 * i); r += i; } finally { r++; } if (i === n - 2) throw 'end'; } } catch (e) { r += e === 'end' ? 7 : e % 11; } } return r; };
function depth(n) { let c = 0; for (let i = 0; i < 400; i++) { try { boom(i); c++; } catch (e) { c += e & 1; } } return n === 0 ? c : c + depth(n - 1); }
const expected = '[[3333266667,1666683333],{"n":600030000,"target":true},57,10323]';
const actual = JSON.stringify([loop(150000), new Kept(60000), outer(3000), depth(30)]);
console.log(actual === expected ? 'caught-exceptions: ok' : `caught-exceptions: ${actual} instead of ${expected}`);
