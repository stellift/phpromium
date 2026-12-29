import { value } from './waiting.js';
const { renamed, default: tools } = await import('lib/tools.js');
const errors = [];
for (const specifier of ['bare', './absent.js', './broken.js']) {
  await import(specifier).catch(error => errors.push(error.name));
}
const viaFunction = await new Function('specifier', 'return import(specifier)')(new URL('library.js', import.meta.url).href);
log.push(value, renamed, tools(), errors.join(), viaFunction.default.kind, String(window.legacy));
document.getElementById('log').textContent = log.join('|');
document.getElementById('failures').textContent = failures.join('|');
