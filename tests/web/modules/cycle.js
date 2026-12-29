import { main, later } from './main.js';
export function describe() { return typeof main + ' ' + main(); }
export const before = (() => { try { return later; } catch (error) { return error.name; } })();
