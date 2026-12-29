const NAME = /^[!#$%&'*+\-.^_`|~0-9A-Za-z]+$/;
class Headers {
  #map = new Map();
  constructor(init) {
    if (init === undefined || init === null) return;
    if (init instanceof Headers) init.forEach((value, name) => this.append(name, value));
    else if (typeof init[Symbol.iterator] === 'function') for (const [name, value] of init) this.append(name, value);
    else for (const name of Object.keys(init)) this.append(name, init[name]);
  }
  static #key(name) {
    const text = String(name);
    if (!NAME.test(text)) throw new TypeError(`Invalid header name: ${text}`);
    return text.toLowerCase();
  }
  get(name) { return this.#map.get(Headers.#key(name)) ?? null; }
  set(name, value) { this.#map.set(Headers.#key(name), String(value).trim()); }
  has(name) { return this.#map.has(Headers.#key(name)); }
  delete(name) { this.#map.delete(Headers.#key(name)); }
  append(name, value) {
    const key = Headers.#key(name);
    const text = String(value).trim();
    this.#map.set(key, this.#map.has(key) ? `${this.#map.get(key)}, ${text}` : text);
  }
  getSetCookie() { return []; }
  forEach(callback, self) { for (const [name, value] of this) callback.call(self, value, name, this); }
  entries() { return [...this.#map].sort(([a], [b]) => (a < b ? -1 : 1)).values(); }
  keys() { return [...this.entries()].map(([name]) => name).values(); }
  values() { return [...this.entries()].map(([, value]) => value).values(); }
  [Symbol.iterator]() { return this.entries(); }
  get [Symbol.toStringTag]() { return 'Headers'; }
}
class FormData {
  #entries = [];
  constructor(form, submitter) {
    if (form !== undefined) this.#entries = native.formEntries(form, submitter ?? null);
  }
  static #value(value, name) {
    if (!(value instanceof Blob)) return String(value);
    return value instanceof File && name === undefined ? value : new File([value], name ?? 'blob', { type: value.type });
  }
  append(name, value, file) { this.#entries.push([String(name), FormData.#value(value, file)]); }
  delete(name) { this.#entries = this.#entries.filter(entry => entry[0] !== name); }
  get(name) { return this.#entries.find(entry => entry[0] === name)?.[1] ?? null; }
  getAll(name) { return this.#entries.filter(entry => entry[0] === name).map(entry => entry[1]); }
  has(name) { return this.#entries.some(entry => entry[0] === name); }
  set(name, value, file) {
    const index = this.#entries.findIndex(entry => entry[0] === name);
    this.#entries = this.#entries.filter((entry, position) => entry[0] !== name || position === index);
    if (index < 0) this.append(name, value, file);
    else this.#entries[index] = [String(name), FormData.#value(value, file)];
  }
  forEach(callback, self) { this.#entries.forEach(([name, value]) => callback.call(self, value, name, this)); }
  entries() { return this.#entries.map(entry => [...entry]).values(); }
  keys() { return this.#entries.map(entry => entry[0]).values(); }
  values() { return this.#entries.map(entry => entry[1]).values(); }
  [Symbol.iterator]() { return this.entries(); }
  get [Symbol.toStringTag]() { return 'FormData'; }
}
async function encodeForm(form) {
  const boundary = `----FormBoundary${native.randomToken()}`;
  const escape = text => text.replace(/"/g, '%22').replace(/\r/g, '%0D').replace(/\n/g, '%0A');
  const parts = [];
  for (const [name, value] of form) {
    const isFile = value instanceof Blob;
    const file = isFile ? `; filename="${escape(value.name)}"\r\nContent-Type: ${value.type || 'application/octet-stream'}` : '';
    parts.push(`--${boundary}\r\nContent-Disposition: form-data; name="${escape(name)}"${file}\r\n\r\n`, isFile ? await value.arrayBuffer() : value, '\r\n');
  }
  parts.push(`--${boundary}--\r\n`);
  return [native.concat(parts.map(native.toBuffer)), `multipart/form-data; boundary=${boundary}`];
}
async function readStream(stream) {
  const chunks = [];
  for await (const chunk of stream) chunks.push(native.toBuffer(chunk));
  return native.concat(chunks);
}
function encodeBody(body) {
  if (body instanceof URLSearchParams) return [native.toBuffer(String(body)), 'application/x-www-form-urlencoded;charset=UTF-8'];
  if (body instanceof Blob) return [body.arrayBuffer(), body.type || null];
  if (body instanceof ArrayBuffer || ArrayBuffer.isView(body)) return [native.toBuffer(body), null];
  if (body instanceof FormData) {
    const encoded = encodeForm(body);
    return [encoded.then(([buffer]) => buffer), encoded.then(([, type]) => type)];
  }
  if (body instanceof ReadableStream) return [readStream(body), null];
  return [native.toBuffer(String(body)), 'text/plain;charset=UTF-8'];
}
class Body {
  #buffer = null;
  #type = null;
  #stream = null;
  #used = false;
  static fill(target, body) {
    if (body === undefined || body === null) return;
    if (body instanceof ReadableStream) target.#stream = body;
    [target.#buffer, target.#type] = encodeBody(body);
    if (typeof target.#type === 'string' && !target.headers.has('content-type')) target.headers.set('content-type', target.#type);
  }
  static async take(target) {
    const buffer = await target.#buffer;
    const type = await target.#type;
    if (type && !target.headers.has('content-type')) target.headers.set('content-type', type);
    return buffer;
  }
  static share(source, target) {
    if (source.bodyUsed) throw new TypeError('Body has already been consumed');
    target.#buffer = source.#buffer;
    target.#type = source.#type;
  }
  get bodyUsed() { return this.#used; }
  get body() {
    if (this.#buffer === null) return null;
    this.#stream ??= new ReadableStream({
      pull: async controller => {
        this.#used = true;
        controller.enqueue(new Uint8Array((await this.#buffer).slice(0)));
        controller.close();
      },
    });
    return this.#stream;
  }
  async arrayBuffer() {
    if (this.#used) throw new TypeError('body stream already read');
    this.#used = this.#buffer !== null;
    return ((await this.#buffer) ?? new ArrayBuffer(0)).slice(0);
  }
  async bytes() { return new Uint8Array(await this.arrayBuffer()); }
  async text() { return native.decode(await this.arrayBuffer()); }
  async json() { return JSON.parse(await this.text()); }
  async blob() { return new Blob([await this.arrayBuffer()], { type: this.headers.get('content-type') ?? '' }); }
  async formData() {
    const form = new FormData();
    for (const [name, value] of new URLSearchParams(await this.text())) form.append(name, value);
    return form;
  }
}
class Request extends Body {
  #state;
  constructor(input, init = {}) {
    super();
    const source = input instanceof Request ? input : {};
    const url = input instanceof Request ? input.url : new URL(String(input), document.baseURI).href;
    const method = String(init.method ?? source.method ?? 'GET');
    this.#state = {
      url,
      method: /^(get|head|post|put|delete|options)$/i.test(method) ? method.toUpperCase() : method,
      headers: new Headers(init.headers ?? source.headers),
      signal: init.signal ?? source.signal ?? new AbortController().signal,
      ...Object.fromEntries(Object.entries({ mode: 'cors', credentials: 'same-origin', cache: 'default', redirect: 'follow', referrer: 'about:client', referrerPolicy: '', integrity: '', keepalive: false }).map(([name, value]) => [name, init[name] ?? source[name] ?? value])),
    };
    const hasBody = init.body !== undefined && init.body !== null;
    if (hasBody && /^(GET|HEAD)$/.test(this.method)) throw new TypeError('Request with GET/HEAD method cannot have body.');
    if (hasBody) Body.fill(this, init.body);
    else if (input instanceof Request) Body.share(input, this);
  }
  clone() { return new Request(this); }
  static state(request) { return request.#state; }
  get [Symbol.toStringTag]() { return 'Request'; }
}
const requestState = Request.state;
delete Request.state;
for (const name of ['url', 'method', 'headers', 'signal', 'mode', 'credentials', 'cache', 'redirect', 'referrer', 'referrerPolicy', 'integrity', 'keepalive']) {
  Object.defineProperty(Request.prototype, name, { get() { return requestState(this)[name]; }, configurable: true, enumerable: true });
}
Object.defineProperty(Request.prototype, 'destination', { get() { return ''; }, configurable: true });
class Response extends Body {
  #state;
  constructor(body = null, init = {}) {
    super();
    const status = init.status ?? 200;
    if (status !== 0 && (status < 200 || status > 599)) throw new RangeError(`The status provided (${status}) is outside the range [200, 599].`);
    this.#state = { status, statusText: String(init.statusText ?? ''), headers: new Headers(init.headers), url: '', type: 'default', redirected: false };
    Body.fill(this, body);
  }
  static error() { return Response.configure(new Response(), { status: 0, type: 'error' }); }
  static json(data, init = {}) {
    const response = new Response(JSON.stringify(data), init);
    response.headers.set('content-type', 'application/json');
    return response;
  }
  static redirect(url, status = 302) { return new Response(null, { status, headers: { location: new URL(url, document.baseURI).href } }); }
  static configure(response, values) {
    Object.assign(response.#state, values);
    return response;
  }
  get status() { return this.#state.status; }
  get statusText() { return this.#state.statusText; }
  get headers() { return this.#state.headers; }
  get url() { return this.#state.url; }
  get type() { return this.#state.type; }
  get redirected() { return this.#state.redirected; }
  get ok() { return this.status >= 200 && this.status < 300; }
  clone() {
    const copy = configure(new Response(null), { ...this.#state, headers: new Headers(this.headers) });
    Body.share(this, copy);
    return copy;
  }
  get [Symbol.toStringTag]() { return 'Response'; }
}
const configure = Response.configure;
Response.error = () => configure(new Response(), { status: 0, type: 'error' });
delete Response.configure;
async function fetch(input, init) {
  const request = new Request(input, init);
  request.signal.throwIfAborted();
  const body = await Body.take(request);
  return new Promise((resolve, reject) => {
    const settings = { url: request.url, method: request.method, headers: [...request.headers], body, credentials: request.credentials, mode: request.mode };
    const cancel = native.request(settings, (error, result) => {
      if (error !== null) return reject(new TypeError(`Failed to fetch: ${error}`));
      const isOpaque = result.isOpaque;
      const response = new Response(isOpaque || /^(204|205|304)$/.test(result.status) ? null : result.body, { status: isOpaque ? 200 : result.status, statusText: result.statusText, headers: isOpaque ? [] : result.headers });
      resolve(configure(response, isOpaque ? { status: 0, type: 'opaque' } : { url: result.url, type: 'basic', redirected: result.isRedirected }));
    });
    request.signal.addEventListener('abort', () => { cancel(); reject(request.signal.reason); }, { once: true });
  });
}
return { Headers, FormData, Request, Response, fetch };
