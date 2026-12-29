function bench(name, run) {
  const start = performance.now();
  const result = run();
  console.log(name.padEnd(10), String(Math.round(performance.now() - start)).padStart(6), 'ms ', result);
}
function fib(n) { return n < 2 ? n : fib(n - 1) + fib(n - 2); }
function loop(n) { let s = 0; for (let i = 0; i < n; i++) s = (s + i * 3) & 0xffffff; return s; }
function sieve(n) {
  const composite = new Array(n + 1).fill(false); let count = 0;
  for (let i = 2; i <= n; i++) { if (composite[i]) continue; count++; for (let j = i * i; j <= n; j += i) composite[j] = true; }
  return count;
}
function mandelbrot(size) {
  let total = 0;
  for (let y = 0; y < size; y++) for (let x = 0; x < size; x++) {
    const cr = 2 * x / size - 1.5, ci = 2 * y / size - 1; let zr = 0, zi = 0, i = 0;
    while (i < 50 && zr * zr + zi * zi < 4) { const t = zr * zr - zi * zi + cr; zi = 2 * zr * zi + ci; zr = t; i++; }
    total += i;
  }
  return total;
}
class Vector { constructor(x, y) { this.x = x; this.y = y; } add(o) { return new Vector(this.x + o.x, this.y + o.y); } }
function objects(n) { let v = new Vector(0, 0); const d = new Vector(1, 2); for (let i = 0; i < n; i++) v = v.add(d); return v.x + v.y; }
function strings(n) { let s = ''; for (let i = 0; i < n; i++) s += String.fromCharCode(97 + i % 26); let h = 0; for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0; return h; }
function arrays(n) { return Array.from({ length: n }, (_, i) => i).map(x => x * 2).filter(x => x % 3 === 0).reduce((a, b) => a + b, 0); }
bench('fib', () => fib(24));
bench('loop', () => loop(1000000));
bench('sieve', () => sieve(200000));
bench('mandelbrot', () => mandelbrot(100));
bench('objects', () => objects(100000));
bench('strings', () => strings(100000));
bench('arrays', () => arrays(100000));
