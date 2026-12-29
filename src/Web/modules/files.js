const typeOf = type => { const text = String(type ?? ''); return /[^\x20-\x7e]/.test(text) ? '' : text.toLowerCase(); };
const contents = new WeakMap();
const toBuffer = part => part instanceof Blob ? contents.get(part) : native.toBuffer(part);
class Blob {
  #type;
  constructor(parts = [], options = {}) {
    contents.set(this, native.concat([...parts].map(toBuffer)));
    this.#type = typeOf(options?.type);
  }
  get size() { return contents.get(this).byteLength; }
  get type() { return this.#type; }
  slice(start = 0, end = this.size, type = '') { return new Blob([contents.get(this).slice(start, end)], { type }); }
  async text() { return native.decode(contents.get(this)); }
  async arrayBuffer() { return contents.get(this).slice(0); }
  async bytes() { return new Uint8Array(contents.get(this).slice(0)); }
  stream() { return new ReadableStream({ start: controller => { controller.enqueue(new Uint8Array(contents.get(this).slice(0))); controller.close(); } }); }
  get [Symbol.toStringTag]() { return 'Blob'; }
}
class File extends Blob {
  #name;
  #lastModified;
  constructor(parts, name, options = {}) {
    super(parts, options);
    this.#name = String(name);
    this.#lastModified = options.lastModified ?? Date.now();
  }
  get name() { return this.#name; }
  get lastModified() { return this.#lastModified; }
  get webkitRelativePath() { return ''; }
  get [Symbol.toStringTag]() { return 'File'; }
}
class FileReader extends EventTarget {
  #state = 0;
  #result = null;
  #token = 0;
  onloadstart = null;
  onprogress = null;
  onload = null;
  onabort = null;
  onerror = null;
  onloadend = null;
  get readyState() { return this.#state; }
  get result() { return this.#result; }
  get error() { return null; }
  #read(blob, convert) {
    if (this.#state === 1) throw new DOMException('The object is already busy reading Blobs.', 'InvalidStateError');
    this.#state = 1;
    this.#result = null;
    const token = ++this.#token;
    setTimeout(() => {
      if (token !== this.#token) return;
      const size = blob.size;
      const notify = type => this.dispatchEvent(new ProgressEvent(type, { lengthComputable: true, loaded: size, total: size }));
      notify('loadstart');
      this.#result = convert(contents.get(blob));
      this.#state = 2;
      notify('progress');
      notify('load');
      if (this.#state === 2) notify('loadend');
    }, 0);
  }
  readAsText(blob) { this.#read(blob, buffer => native.decode(buffer)); }
  readAsArrayBuffer(blob) { this.#read(blob, buffer => buffer.slice(0)); }
  readAsBinaryString(blob) { this.#read(blob, buffer => native.decodeLatin1(buffer)); }
  readAsDataURL(blob) { this.#read(blob, buffer => `data:${blob.type || 'application/octet-stream'};base64,${native.encodeBase64(buffer)}`); }
  abort() {
    if (this.#state !== 1) return;
    this.#token++;
    this.#state = 2;
    this.dispatchEvent(new ProgressEvent('abort'));
    this.dispatchEvent(new ProgressEvent('loadend'));
  }
  get [Symbol.toStringTag]() { return 'FileReader'; }
}
for (const [name, value] of [['EMPTY', 0], ['LOADING', 1], ['DONE', 2]]) {
  Object.defineProperty(FileReader, name, { value });
  Object.defineProperty(FileReader.prototype, name, { value });
}
const createObjectURL = blob => native.createObjectUrl(contents.get(blob) ?? native.toBuffer(''), blob.type ?? '');
return { Blob, File, FileReader, internals: { createObjectURL } };
