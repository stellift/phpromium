import library from 'library';
export * from '../library.js';
export * as everything from './scoped.js';
export { scoped as renamed } from './scoped.js';
export { library };
export default function () { return library; }
