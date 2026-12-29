export let count = 0;
export var early;
export const increase = () => { count++; return count; };
export default class { static kind = 'counter'; }
export { increase as 'a string name' };
