log.push('waiting');
export const value = await new Promise(resolve => setTimeout(() => resolve('awaited'), 5));
