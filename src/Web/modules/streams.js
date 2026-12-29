class ReadableStreamDefaultController {
  #stream;
  constructor(stream) { this.#stream = stream; }
  get desiredSize() { return 1; }
  enqueue(chunk) { this.#stream.push(chunk); }
  close() { this.#stream.finish(); }
  error(reason) { this.#stream.fail(reason); }
}
class ReadableStreamDefaultReader {
  #state;
  #stream;
  constructor(stream) {
    this.#stream = stream;
    this.#state = lock(stream, this);
  }
  get closed() { return this.#state.closed; }
  read() { return this.#state.read(); }
  cancel(reason) { return this.#state.cancel(reason); }
  releaseLock() { release(this.#stream); }
  get [Symbol.toStringTag]() { return 'ReadableStreamDefaultReader'; }
}
class StreamState {
  chunks = [];
  waiting = [];
  isFinished = false;
  hasFailed = false;
  reader = null;
  isPulling = false;
  constructor(source) {
    this.source = source ?? {};
    this.closed = new Promise((resolve, reject) => { this.settleClosed = resolve; this.rejectClosed = reject; });
    this.closed.catch(() => { });
    this.controller = new ReadableStreamDefaultController(this);
    this.started = Promise.resolve(this.source.start?.(this.controller));
    this.started.catch(reason => this.fail(reason));
  }
  push(value) {
    const waiter = this.waiting.shift();
    waiter ? waiter.resolve({ value, done: false }) : this.chunks.push(value);
  }
  finish() {
    this.isFinished = true;
    this.waiting.splice(0).forEach(waiter => waiter.resolve({ value: undefined, done: true }));
    this.settleClosed();
  }
  fail(reason) {
    this.hasFailed = true;
    this.reason = reason;
    this.waiting.splice(0).forEach(waiter => waiter.reject(reason));
    this.rejectClosed(reason);
  }
  read() {
    if (this.chunks.length > 0) return Promise.resolve({ value: this.chunks.shift(), done: false });
    if (this.hasFailed) return Promise.reject(this.reason);
    if (this.isFinished) return Promise.resolve({ value: undefined, done: true });
    return new Promise((resolve, reject) => {
      this.waiting.push({ resolve, reject });
      this.pull();
    });
  }
  pull() {
    if (!this.source.pull || this.isPulling) return;
    this.isPulling = true;
    this.started.then(() => this.source.pull(this.controller)).then(() => {
      this.isPulling = false;
      if (this.waiting.length > 0 && !this.isFinished) this.pull();
    }, reason => this.fail(reason));
  }
  async cancel(reason) {
    this.chunks = [];
    this.finish();
    await this.source.cancel?.(reason);
  }
}
const states = new WeakMap();
function lock(stream, reader) {
  const state = states.get(stream);
  if (state.reader) throw new TypeError('ReadableStream is locked to a reader');
  state.reader = reader;
  return state;
}
function release(stream) { states.get(stream).reader = null; }
class ReadableStream {
  constructor(source) { states.set(this, new StreamState(source)); }
  get locked() { return states.get(this).reader !== null; }
  getReader() { return new ReadableStreamDefaultReader(this); }
  cancel(reason) { return states.get(this).cancel(reason); }
  tee() {
    const reader = this.getReader();
    const branches = [];
    const pull = async () => {
      const { value, done } = await reader.read();
      branches.forEach(controller => done ? controller.close() : controller.enqueue(value));
    };
    return [0, 1].map(index => new ReadableStream({ start(controller) { branches[index] = controller; }, pull }));
  }
  async pipeTo(destination) {
    const writer = destination.getWriter();
    for await (const chunk of this) await writer.write(chunk);
    await writer.close();
  }
  pipeThrough({ readable, writable }) {
    this.pipeTo(writable).catch(() => { });
    return readable;
  }
  async *[Symbol.asyncIterator]() {
    const reader = this.getReader();
    try {
      for (let step = await reader.read(); !step.done; step = await reader.read()) yield step.value;
    } finally {
      reader.releaseLock();
    }
  }
  get [Symbol.toStringTag]() { return 'ReadableStream'; }
}
class WritableStream {
  #sink;
  constructor(sink = {}) { this.#sink = sink; sink.start?.({ error() { } }); }
  getWriter() {
    const sink = this.#sink;
    return {
      ready: Promise.resolve(), closed: Promise.resolve(), releaseLock() { },
      write: async chunk => sink.write?.(chunk), close: async () => sink.close?.(), abort: async reason => sink.abort?.(reason),
    };
  }
  get [Symbol.toStringTag]() { return 'WritableStream'; }
}
class TransformStream {
  constructor(transformer = {}) {
    let output;
    this.readable = new ReadableStream({ start(controller) { output = controller; } });
    const controller = { enqueue: chunk => output.enqueue(chunk), terminate: () => output.close(), error: reason => output.error(reason) };
    transformer.start?.(controller);
    this.writable = new WritableStream({
      write: chunk => transformer.transform ? transformer.transform(chunk, controller) : controller.enqueue(chunk),
      close: async () => { await transformer.flush?.(controller); output.close(); },
      abort: reason => output.error(reason),
    });
  }
}
return { ReadableStream, ReadableStreamDefaultReader, ReadableStreamDefaultController, WritableStream, TransformStream };
