class FontFace {
  status = 'loaded';
  constructor(family, source, descriptors = {}) { Object.assign(this, { style: 'normal', weight: 'normal', stretch: 'normal', unicodeRange: 'U+0-10FFFF', display: 'auto' }, descriptors, { family }); }
  get loaded() { return Promise.resolve(this); }
  load() { return this.loaded; }
}
class FontFaceSet extends EventTarget {
  #faces = new Set();
  get status() { return 'loaded'; }
  get ready() { return Promise.resolve(this); }
  get size() { return this.#faces.size; }
  add(face) { this.#faces.add(face); return this; }
  delete(face) { return this.#faces.delete(face); }
  clear() { this.#faces.clear(); }
  has(face) { return this.#faces.has(face); }
  check() { return true; }
  async load() { return []; }
  forEach(callback, self) { this.#faces.forEach(face => callback.call(self, face, face, this)); }
  [Symbol.iterator]() { return this.#faces.values(); }
}
native.defineHandlers(FontFaceSet.prototype, 'loading', 'loadingdone', 'loadingerror');
const mediaQueries = new Set();
const updateMediaQueries = () => mediaQueries.forEach(update => update());
native.observeMedia(updateMediaQueries);
window.addEventListener('resize', updateMediaQueries);
class MediaQueryList extends EventTarget {
  #media;
  #matches;
  constructor(media) {
    super();
    this.#media = String(media);
    this.#matches = native.matchesMedia(this.#media);
    mediaQueries.add(() => this.#update());
  }
  get media() { return this.#media; }
  get matches() { return this.#matches; }
  #update() {
    const matches = native.matchesMedia(this.#media);
    if (matches === this.#matches) return;
    this.#matches = matches;
    this.dispatchEvent(new MediaQueryListEvent('change', { media: this.#media, matches }));
  }
  addListener(listener) { this.addEventListener('change', listener); }
  removeListener(listener) { this.removeEventListener('change', listener); }
}
native.defineHandlers(MediaQueryList.prototype, 'change');
class PermissionStatus extends EventTarget { }
native.defineHandlers(PermissionStatus.prototype, 'change');
class Permissions { async query({ name }) { return Object.assign(new PermissionStatus(), { name, state: 'denied' }); } }
class Clipboard extends EventTarget {
  async writeText() { throw new DOMException('Write permission denied.', 'NotAllowedError'); }
  async readText() { throw new DOMException('Read permission denied.', 'NotAllowedError'); }
}
const languages = Object.freeze(['pt-BR', 'pt', 'en']);
const plugins = Object.assign([], { item: () => null, namedItem: () => null, refresh() { } });
const permissions = new Permissions();
const clipboard = new Clipboard();
class Navigator {
  get userAgent() { return `Mozilla/${native.browserVersion()}`; }
  get appVersion() { return native.browserVersion(); }
  get appName() { return 'Netscape'; }
  get appCodeName() { return 'Mozilla'; }
  get product() { return 'Gecko'; }
  get productSub() { return '20030107'; }
  get vendor() { return ''; }
  get vendorSub() { return ''; }
  get platform() { return 'Linux'; }
  get language() { return 'pt-BR'; }
  get languages() { return languages; }
  get onLine() { return true; }
  get cookieEnabled() { return true; }
  get doNotTrack() { return null; }
  get maxTouchPoints() { return 0; }
  get hardwareConcurrency() { return 1; }
  get pdfViewerEnabled() { return false; }
  get plugins() { return plugins; }
  get mimeTypes() { return plugins; }
  get permissions() { return permissions; }
  get clipboard() { return clipboard; }
  get mediaSession() { return native.mediaSession(); }
  get userActivation() { return { hasBeenActive: false, isActive: false }; }
  javaEnabled() { return false; }
  vibrate() { return false; }
  sendBeacon(url, data) {
    fetch(url, { method: 'POST', body: data, keepalive: true, credentials: 'include', mode: 'no-cors' }).catch(() => { });
    return true;
  }
  get [Symbol.toStringTag]() { return 'Navigator'; }
}
class ScreenOrientation extends EventTarget { }
native.defineHandlers(ScreenOrientation.prototype, 'change');
const orientation = Object.assign(new ScreenOrientation(), { type: 'landscape-primary', angle: 0 });
class Screen {
  get width() { return window.innerWidth; }
  get height() { return window.innerHeight; }
  get availWidth() { return window.innerWidth; }
  get availHeight() { return window.innerHeight; }
  get availLeft() { return 0; }
  get availTop() { return 0; }
  get colorDepth() { return 24; }
  get pixelDepth() { return 24; }
  get orientation() { return orientation; }
}
class VisualViewport extends EventTarget {
  get width() { return window.innerWidth; }
  get height() { return window.innerHeight; }
  get offsetLeft() { return 0; }
  get offsetTop() { return 0; }
  get pageLeft() { return window.scrollX; }
  get pageTop() { return window.scrollY; }
  get scale() { return 1; }
}
native.defineHandlers(VisualViewport.prototype, 'resize', 'scroll');
return {
  FontFace, FontFaceSet, MediaQueryList, Navigator, Screen, VisualViewport, matchMedia: media => new MediaQueryList(media),
  navigator: new Navigator(), screen: new Screen(), visualViewport: new VisualViewport(), internals: { fonts: new FontFaceSet() },
};
