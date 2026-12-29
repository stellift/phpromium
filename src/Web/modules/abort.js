class AbortSignal extends EventTarget {
  #aborted = false;
  #reason = undefined;
  static #allowed = false;
  constructor() {
    if (!AbortSignal.#allowed) throw new TypeError('Illegal constructor');
    super();
  }
  static create() {
    AbortSignal.#allowed = true;
    try { return new AbortSignal(); } finally { AbortSignal.#allowed = false; }
  }
  static signalAbort(signal, reason) {
    if (signal.#aborted) return;
    signal.#aborted = true;
    signal.#reason = reason === undefined ? new DOMException('signal is aborted without reason', 'AbortError') : reason;
    signal.dispatchEvent(new Event('abort'));
  }
  static abort(reason) {
    const signal = createSignal();
    signalAbort(signal, reason);
    return signal;
  }
  static timeout(delay) {
    const signal = createSignal();
    setTimeout(() => signalAbort(signal, new DOMException('signal timed out', 'TimeoutError')), delay);
    return signal;
  }
  static any(signals) {
    const result = createSignal();
    for (const signal of signals) {
      if (signal.aborted) {
        signalAbort(result, signal.reason);
        break;
      }
      signal.addEventListener('abort', () => signalAbort(result, signal.reason), { once: true });
    }
    return result;
  }
  get aborted() { return this.#aborted; }
  get reason() { return this.#reason; }
  throwIfAborted() { if (this.#aborted) throw this.#reason; }
  get [Symbol.toStringTag]() { return 'AbortSignal'; }
}
native.defineHandlers(AbortSignal.prototype, 'abort');
const createSignal = AbortSignal.create;
const signalAbort = AbortSignal.signalAbort;
delete AbortSignal.create;
delete AbortSignal.signalAbort;
class AbortController {
  #signal = createSignal();
  get signal() { return this.#signal; }
  abort(reason) { signalAbort(this.#signal, reason); }
  get [Symbol.toStringTag]() { return 'AbortController'; }
}
return { AbortController, AbortSignal };
