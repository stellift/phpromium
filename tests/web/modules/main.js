import Counter, { count, increase, early, 'a string name' as named } from 'library';
import * as library from 'library';
import tool, { count as same, everything, renamed, library as scoped } from 'lib/tools.js';
import { before, describe } from './cycle.js';

export function main() { return 'main'; }
export const later = 1;
let writes = '';
const attempt = action => { try { action(); return 'ok'; } catch (error) { return error.name; } };
increase();
writes += [count, library.count, same, early, named === increase].join();
log.push(
  writes, Counter.name, Counter.kind, tool.name, tool(), everything.default, renamed, scoped,
  Object.keys(library).join(), Object.prototype.toString.call(library), 'count' in library, 'x' in library,
  attempt(() => { library.count = 5; }), attempt(() => { count = 5; }), Reflect.deleteProperty(library, 'count'),
  before, describe(), typeof this, typeof writes + typeof window.writes, typeof count, ({ count }).count,
);
