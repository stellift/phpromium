const peers = new WeakMap();
class MessagePort extends EventTarget {
  #isStarted = false;
  #isClosed = false;
  #queue = [];
  postMessage(message, options) {
    const target = peers.get(this);
    if (!target || this.#isClosed) return;
    const ports = Array.isArray(options) ? options : options?.transfer ?? [];
    target.#receive(structuredClone(message, { transfer: ports }), ports.filter(item => item instanceof MessagePort));
  }
  #receive(data, ports) {
    this.#queue.push({ data, ports });
    if (this.#isStarted) setTimeout(() => this.#deliver(), 0);
  }
  #deliver() {
    const message = this.#queue.shift();
    if (message && !this.#isClosed) this.dispatchEvent(new MessageEvent('message', message));
  }
  start() {
    if (this.#isStarted) return;
    this.#isStarted = true;
    this.#queue.forEach(() => setTimeout(() => this.#deliver(), 0));
  }
  close() { this.#isClosed = true; }
  get [Symbol.toStringTag]() { return 'MessagePort'; }
}
native.defineHandlers(MessagePort.prototype, 'message', 'messageerror');
const { get, set } = Object.getOwnPropertyDescriptor(MessagePort.prototype, 'onmessage');
Object.defineProperty(MessagePort.prototype, 'onmessage', { get, set(handler) { set.call(this, handler); this.start(); }, configurable: true, enumerable: true });
class MessageChannel {
  constructor() {
    this.port1 = new MessagePort();
    this.port2 = new MessagePort();
    peers.set(this.port1, this.port2);
    peers.set(this.port2, this.port1);
  }
  get [Symbol.toStringTag]() { return 'MessageChannel'; }
}
const channels = new Map();
class BroadcastChannel extends EventTarget {
  #name;
  constructor(name) {
    super();
    this.#name = String(name);
    channels.set(this.#name, [...channels.get(this.#name) ?? [], this]);
  }
  get name() { return this.#name; }
  postMessage(data) {
    for (const channel of channels.get(this.#name) ?? []) {
      if (channel !== this) setTimeout(() => channel.dispatchEvent(new MessageEvent('message', { data: structuredClone(data) })), 0);
    }
  }
  close() { channels.set(this.#name, (channels.get(this.#name) ?? []).filter(channel => channel !== this)); }
}
native.defineHandlers(BroadcastChannel.prototype, 'message', 'messageerror');
function copy(value, seen) {
  if (typeof value === 'function' || typeof value === 'symbol') throw new DOMException(`${String(value)} could not be cloned.`, 'DataCloneError');
  if (value === null || typeof value !== 'object') return value;
  if (seen.has(value)) return seen.get(value);
  const keep = result => { seen.set(value, result); return result; };
  if (value instanceof Date) return keep(new Date(value.getTime()));
  if (value instanceof RegExp) return keep(new RegExp(value.source, value.flags));
  if (value instanceof ArrayBuffer) return keep(value.slice(0));
  if (ArrayBuffer.isView(value)) return keep(new value.constructor(copy(value.buffer, seen), value.byteOffset, value.length));
  if (value instanceof Blob) return keep(value);
  if (value instanceof Map) {
    const result = keep(new Map());
    value.forEach((item, key) => result.set(copy(key, seen), copy(item, seen)));
    return result;
  }
  if (value instanceof Set) {
    const result = keep(new Set());
    value.forEach(item => result.add(copy(item, seen)));
    return result;
  }
  if (value instanceof Error) return keep(Object.assign(Object.create(Object.getPrototypeOf(value)), { message: value.message, stack: value.stack }));
  if (value instanceof Node) throw new DOMException(`${value.constructor.name} object could not be cloned.`, 'DataCloneError');
  const result = keep(Array.isArray(value) ? [] : {});
  for (const key of Object.keys(value)) result[key] = copy(value[key], seen);
  return result;
}
function structuredClone(value, options) { return copy(value, new Map((options?.transfer ?? []).map(item => [item, item]))); }
function postMessage(message, target, transfer) {
  const origin = typeof target === 'object' && target !== null ? target.targetOrigin ?? '/' : target ?? '/';
  const ports = (Array.isArray(transfer) ? transfer : target?.transfer ?? []).filter(item => item instanceof MessagePort);
  const data = structuredClone(message, { transfer: ports });
  if (origin !== '*' && origin !== '/' && new URL(origin).origin !== location.origin) return;
  setTimeout(() => window.dispatchEvent(new MessageEvent('message', { data, origin: location.origin, source: window, ports })), 0);
}
return { MessageChannel, MessagePort, BroadcastChannel, structuredClone, postMessage };
