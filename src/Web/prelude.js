class Headers {
  #map = new Map();
  constructor(init) {
    if (init instanceof Headers) init.forEach((value, name) => this.set(name, value));
    else if (Array.isArray(init)) init.forEach(([name, value]) => this.append(name, value));
    else for (const name of Object.keys(init ?? {})) this.set(name, init[name]);
  }
  get(name) { return this.#map.get(String(name).toLowerCase()) ?? null; }
  set(name, value) { this.#map.set(String(name).toLowerCase(), String(value)); }
  has(name) { return this.#map.has(String(name).toLowerCase()); }
  delete(name) { this.#map.delete(String(name).toLowerCase()); }
  append(name, value) { this.set(name, this.has(name) ? `${this.get(name)}, ${value}` : value); }
  forEach(callback) { this.#map.forEach((value, name) => callback(value, name, this)); }
  entries() { return this.#map.entries(); }
  [Symbol.iterator]() { return this.entries(); }
}

class URLSearchParams {
  #pairs = [];
  #onChange = null;
  constructor(init = '', onChange = null) {
    const decode = text => decodeURIComponent(text.replace(/\+/g, ' '));
    if (typeof init === 'string') {
      for (const part of init.replace(/^\?/, '').split('&').filter(Boolean)) {
        const index = part.indexOf('=');
        this.#pairs.push(index < 0 ? [decode(part), ''] : [decode(part.slice(0, index)), decode(part.slice(index + 1))]);
      }
    } else {
      const entries = init?.[Symbol.iterator] ? [...init] : Object.entries(init ?? {});
      this.#pairs = entries.map(([name, value]) => [String(name), String(value)]);
    }
    this.#onChange = onChange;
  }
  #changed() { this.#onChange?.(this.toString()); }
  get(name) { return this.#pairs.find(pair => pair[0] === name)?.[1] ?? null; }
  getAll(name) { return this.#pairs.filter(pair => pair[0] === name).map(pair => pair[1]); }
  has(name) { return this.#pairs.some(pair => pair[0] === name); }
  append(name, value) { this.#pairs.push([String(name), String(value)]); this.#changed(); }
  delete(name) { this.#pairs = this.#pairs.filter(pair => pair[0] !== name); this.#changed(); }
  set(name, value) {
    const pair = this.#pairs.find(candidate => candidate[0] === name);
    if (!pair) return this.append(name, value);
    pair[1] = String(value);
    this.#pairs = this.#pairs.filter(candidate => candidate === pair || candidate[0] !== name);
    this.#changed();
  }
  forEach(callback) { this.#pairs.forEach(([name, value]) => callback(value, name, this)); }
  keys() { return this.#pairs.map(pair => pair[0]).values(); }
  values() { return this.#pairs.map(pair => pair[1]).values(); }
  entries() { return this.#pairs.map(pair => [...pair]).values(); }
  [Symbol.iterator]() { return this.entries(); }
  toString() {
    const encode = text => encodeURIComponent(text).replace(/%20/g, '+');
    return this.#pairs.map(([name, value]) => `${encode(name)}=${encode(value)}`).join('&');
  }
}

class URL {
  constructor(url, base) {
    const href = native.resolveUrl(String(url), base === undefined ? 'about:blank' : String(base));
    const match = /^([a-z][a-z0-9+.-]*:)(?:\/\/(?:[^@\/?#]*@)?([^:\/?#]*)(?::(\d+))?)?([^?#]*)(\?[^#]*)?(#.*)?$/i.exec(href);
    if (!match) throw new TypeError(`Invalid URL: ${url}`);
    const defaults = { 'http:': '80', 'https:': '443' };
    this.protocol = match[1].toLowerCase();
    this.hostname = (match[2] ?? '').toLowerCase();
    this.port = match[3] === defaults[this.protocol] ? '' : match[3] ?? '';
    this.pathname = match[4] || (match[2] ? '/' : '');
    this.search = match[5] && match[5] !== '?' ? match[5] : '';
    this.hash = match[6] ?? '';
    this.searchParams = new URLSearchParams(this.search, text => { this.search = text && `?${text}`; });
  }
  get host() { return this.port ? `${this.hostname}:${this.port}` : this.hostname; }
  get origin() { return /^https?:$/.test(this.protocol) ? `${this.protocol}//${this.host}` : 'null'; }
  get href() { return `${this.protocol}${this.hostname ? `//${this.host}` : ''}${this.pathname}${this.search}${this.hash}`; }
  toString() { return this.href; }
  toJSON() { return this.href; }
}

class Response {
  #body;
  constructor(body = '', { status = 200, statusText = '', headers = {}, url = '' } = {}) {
    this.#body = body === null ? '' : String(body);
    Object.assign(this, { status, statusText, url, ok: status >= 200 && status < 300, headers: new Headers(headers), bodyUsed: false });
  }
  async text() { this.bodyUsed = true; return this.#body; }
  async json() { return JSON.parse(await this.text()); }
  clone() { return new Response(this.#body, this); }
}

function encodeBody(body) {
  if (body === undefined || body === null) return ['', {}];
  if (body instanceof URLSearchParams) return [body.toString(), { 'content-type': 'application/x-www-form-urlencoded;charset=UTF-8' }];
  return [String(body), { 'content-type': 'text/plain;charset=UTF-8' }];
}

function send(url, method, headers, body) {
  const [text, defaults] = encodeBody(body);
  const all = { ...defaults };
  headers.forEach((value, name) => { all[name] = value; });
  return native.request(String(url), method, all, text);
}

function fetch(resource, options = {}) {
  return new Promise((resolve, reject) => {
    options.signal?.throwIfAborted?.();
    setTimeout(() => {
      if (options.signal?.aborted) return reject(options.signal.reason);
      const result = send(resource, options.method ?? 'GET', new Headers(options.headers), options.body);
      result.error ? reject(new TypeError(`Failed to fetch: ${result.error}`)) : resolve(new Response(result.body, result));
    }, 0);
  });
}

class XMLHttpRequest extends EventTarget {
  #request = {};
  #headers = {};
  readyState = 0;
  status = 0;
  statusText = '';
  responseText = '';
  responseType = '';
  open(method, url, isAsync = true) { this.#request = { method, url, isAsync, headers: new Headers() }; this.#advance(1); }
  setRequestHeader(name, value) { this.#request.headers.append(name, value); }
  getResponseHeader(name) { return this.#headers[name.toLowerCase()] ?? null; }
  getAllResponseHeaders() { return Object.entries(this.#headers).map(([name, value]) => `${name}: ${value}\r\n`).join(''); }
  get response() { return this.responseType === 'json' ? JSON.parse(this.responseText || 'null') : this.responseText; }
  abort() { this.#request.isAborted = true; }
  send(body) { this.#request.isAsync ? setTimeout(() => this.#perform(body), 0) : this.#perform(body); }
  #perform(body) {
    const { method, url, headers, isAborted } = this.#request;
    if (isAborted) return;
    const result = send(url, method, headers, body);
    if (!result.error) {
      this.status = result.status;
      this.statusText = result.statusText;
      this.responseText = result.body;
      this.responseURL = result.url;
      this.#headers = result.headers;
    }
    this.#advance(4);
    this.dispatchEvent(new Event(result.error ? 'error' : 'load'));
    this.dispatchEvent(new Event('loadend'));
  }
  #advance(state) { this.readyState = state; this.dispatchEvent(new Event('readystatechange')); }
}

class AbortSignal extends EventTarget {
  aborted = false;
  reason = undefined;
  throwIfAborted() { if (this.aborted) throw this.reason; }
}

class AbortController {
  signal = new AbortSignal();
  abort(reason = Object.assign(new Error('The operation was aborted'), { name: 'AbortError' })) {
    if (this.signal.aborted) return;
    Object.assign(this.signal, { aborted: true, reason });
    this.signal.dispatchEvent(new Event('abort'));
  }
}

class Storage {
  #items = new Map();
  get length() { return this.#items.size; }
  key(index) { return [...this.#items.keys()][index] ?? null; }
  getItem(key) { return this.#items.get(String(key)) ?? null; }
  setItem(key, value) { this.#items.set(String(key), String(value)); }
  removeItem(key) { this.#items.delete(String(key)); }
  clear() { this.#items.clear(); }
}

class Observer {
  observe() { }
  unobserve() { }
  disconnect() { }
  takeRecords() { return []; }
}

class IntersectionObserver extends Observer {
  #callback;
  constructor(callback) { super(); this.#callback = callback; }
  observe(target) {
    setTimeout(() => this.#callback([{ target, isIntersecting: true, intersectionRatio: 1, boundingClientRect: target.getBoundingClientRect() }], this), 0);
  }
}

class History {
  #state = null;
  scrollRestoration = 'auto';
  get state() { return this.#state; }
  pushState(state, title, url) { this.#state = state; native.pushState(url ?? '', false); }
  replaceState(state, title, url) { this.#state = state; native.pushState(url ?? '', true); }
  back() { native.travel(-1); }
  forward() { native.travel(1); }
  go(steps = 0) { native.travel(steps); }
}

function matchMedia(media) {
  return Object.assign(new EventTarget(), { media, matches: native.matchesMedia(media), addListener() { }, removeListener() { } });
}

function Image() { return document.createElement('img'); }

Object.assign(window, {
  Headers, URLSearchParams, URL, Response, fetch, XMLHttpRequest, AbortController, AbortSignal, Storage, IntersectionObserver, matchMedia, Image,
  MutationObserver: class extends Observer { },
  ResizeObserver: class extends Observer { },
  PerformanceObserver: class extends Observer { },
  localStorage: new Storage(),
  sessionStorage: new Storage(),
  history: new History(),
  screen: { width: window.innerWidth, height: window.innerHeight, availWidth: window.innerWidth, availHeight: window.innerHeight, colorDepth: 24 },
  navigator: {
    userAgent: 'Mozilla/5.0 (X11; Linux) phpromium/0.2', language: 'pt-BR', languages: ['pt-BR', 'pt', 'en'],
    platform: 'Linux', onLine: true, cookieEnabled: false, vendor: '', maxTouchPoints: 0, hardwareConcurrency: 1,
    sendBeacon: () => false,
  },
});
