const encoders = [
  [URLSearchParams, body => [native.toBuffer(String(body)), 'application/x-www-form-urlencoded;charset=UTF-8']],
  [ArrayBuffer, body => [body, null]],
];
class XMLHttpRequestEventTarget extends EventTarget { }
native.defineHandlers(XMLHttpRequestEventTarget.prototype, 'loadstart', 'progress', 'abort', 'error', 'load', 'timeout', 'loadend');
class XMLHttpRequestUpload extends XMLHttpRequestEventTarget { }
class XMLHttpRequest extends XMLHttpRequestEventTarget {
  #request = null;
  #response = null;
  #state = 0;
  #upload = new XMLHttpRequestUpload();
  #cancel = null;
  #responseType = '';
  #cached;
  #overriddenType = null;
  timeout = 0;
  withCredentials = false;
  get readyState() { return this.#state; }
  get upload() { return this.#upload; }
  get status() { return this.#response?.status ?? 0; }
  get statusText() { return this.#response?.statusText ?? ''; }
  get responseURL() { return this.#response?.url ?? ''; }
  get responseType() { return this.#responseType; }
  set responseType(type) { if (['', 'arraybuffer', 'blob', 'document', 'json', 'text'].includes(type)) this.#responseType = type; }
  open(method, url, isAsync = true) {
    this.#cancel?.();
    const upper = String(method).toUpperCase();
    this.#request = { method: /^(GET|HEAD|POST|PUT|DELETE|OPTIONS)$/.test(upper) ? upper : String(method), url: new URL(String(url), document.baseURI).href, isAsync: isAsync !== false, headers: new Headers() };
    this.#response = null;
    this.#cached = undefined;
    this.#advance(1);
  }
  setRequestHeader(name, value) {
    if (this.#state !== 1) throw new DOMException("The object's state must be OPENED.", 'InvalidStateError');
    this.#request.headers.append(name, value);
  }
  overrideMimeType(type) { this.#overriddenType = String(type); }
  getResponseHeader(name) { return this.#response?.headers.get(name) ?? null; }
  getAllResponseHeaders() { return this.#response ? [...this.#response.headers].map(([name, value]) => `${name}: ${value}\r\n`).join('') : ''; }
  get responseText() {
    if (this.#responseType !== '' && this.#responseType !== 'text') throw new DOMException("The value is only accessible if the object's 'responseType' is '' or 'text'.", 'InvalidStateError');
    return this.#text();
  }
  get responseXML() { return this.#state === 4 && /xml|html/.test(this.getResponseHeader('content-type') ?? '') ? new DOMParser().parseFromString(this.#text(), 'text/xml') : null; }
  #text() {
    if (this.#state < 3 || !this.#response) return '';
    return this.#cached ??= /x-user-defined/.test(this.#overriddenType ?? '') ? native.decodeLatin1(this.#response.body) : native.decode(this.#response.body);
  }
  get response() {
    if (this.#responseType === '' || this.#responseType === 'text') return this.#text();
    if (this.#state !== 4 || !this.#response) return null;
    if (this.#cached === undefined) this.#cached = this.#convert();
    return this.#cached;
  }
  #convert() {
    const body = this.#response.body;
    switch (this.#responseType) {
      case 'arraybuffer': return body;
      case 'blob': return new Blob([body], { type: this.getResponseHeader('content-type') ?? '' });
      case 'document': return new DOMParser().parseFromString(native.decode(body), 'text/html');
      default: try { return JSON.parse(native.decode(body)); } catch { return null; }
    }
  }
  send(body = null) {
    if (this.#state !== 1 || this.#cancel) throw new DOMException("The object's state must be OPENED.", 'InvalidStateError');
    const { method, headers, isAsync } = this.#request;
    if (body === null || body === undefined || method === 'GET' || method === 'HEAD') return this.#start(null);
    const [, encode] = encoders.find(([type]) => body instanceof type) ?? [];
    if (encode || typeof body === 'string' || !isAsync) {
      const [buffer, type] = encode ? encode(body) : [native.toBuffer(body), 'text/plain;charset=UTF-8'];
      if (type && !headers.has('content-type')) headers.set('content-type', type);
      return this.#start(buffer);
    }
    const request = new Request(this.#request.url, { method: 'POST', body, headers });
    this.#cancel = () => { };
    request.clone().arrayBuffer().then(buffer => {
      if (request.headers.has('content-type')) headers.set('content-type', request.headers.get('content-type'));
      this.#start(buffer);
    });
  }
  #start(body) {
    const { method, url, headers, isAsync } = this.#request;
    const settings = { method, url, headers: [...headers], body, credentials: this.withCredentials ? 'include' : 'same-origin', mode: 'cors', timeout: this.timeout };
    if (!isAsync) {
      let failure = null;
      native.requestSync(settings, (error, result) => { failure = error; this.#finish(error, result); });
      if (failure !== null) throw new DOMException(`Failed to load '${url}': ${failure}`, 'NetworkError');
      return;
    }
    this.#progress('loadstart', 0);
    this.#cancel = native.request(settings, (error, result) => this.#finish(error, result));
    if (this.timeout > 0) {
      const cancel = this.#cancel;
      setTimeout(() => {
        if (this.#cancel !== cancel) return;
        cancel();
        this.#fail('timeout');
      }, this.timeout);
    }
  }
  #finish(error, result) {
    this.#cancel = null;
    if (error !== null) return this.#fail('error');
    this.#response = { ...result, headers: new Headers(result.headers) };
    if (this.#request.isAsync) {
      this.#advance(2);
      this.#advance(3);
    }
    const size = result.body.byteLength;
    this.#progress('progress', size);
    this.#advance(4);
    this.#progress('load', size);
    this.#progress('loadend', size);
  }
  #fail(type) {
    this.#cancel = null;
    this.#response = null;
    this.#advance(4);
    this.#progress(type, 0);
    this.#progress('loadend', 0);
  }
  abort() {
    if (this.#cancel) {
      this.#cancel();
      this.#fail('abort');
    }
    if (this.#state === 4) this.#state = 0;
  }
  #progress(type, loaded) { this.dispatchEvent(new ProgressEvent(type, { lengthComputable: loaded > 0, loaded, total: loaded })); }
  #advance(state) {
    this.#state = state;
    this.dispatchEvent(new Event('readystatechange'));
  }
  get [Symbol.toStringTag]() { return 'XMLHttpRequest'; }
}
native.defineHandlers(XMLHttpRequest.prototype, 'readystatechange');
['UNSENT', 'OPENED', 'HEADERS_RECEIVED', 'LOADING', 'DONE'].forEach((name, value) => {
  Object.defineProperty(XMLHttpRequest, name, { value, enumerable: true });
  Object.defineProperty(XMLHttpRequest.prototype, name, { value, enumerable: true });
});
return { XMLHttpRequest, XMLHttpRequestEventTarget, XMLHttpRequestUpload };
