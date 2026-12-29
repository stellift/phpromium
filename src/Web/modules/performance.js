const entries = [];
const observers = new Set();
class PerformanceEntry {
  #data;
  constructor(data) { this.#data = data; }
  static read(entry, name) { return entry.#data[name]; }
  toJSON() { return { ...this.#data }; }
  get [Symbol.toStringTag]() { return this.constructor.name; }
}
const read = PerformanceEntry.read;
delete PerformanceEntry.read;
const expose = (type, names) => names.forEach(name => Object.defineProperty(type.prototype, name, { get() { return read(this, name) ?? 0; }, configurable: true, enumerable: true }));
class PerformanceMark extends PerformanceEntry {
  constructor(name, options = {}) { super({ name: String(name), entryType: 'mark', startTime: options.startTime ?? performance.now(), duration: 0, detail: options.detail ?? null }); }
  get detail() { return read(this, 'detail'); }
}
class PerformanceMeasure extends PerformanceEntry {
  get detail() { return read(this, 'detail'); }
}
class PerformanceResourceTiming extends PerformanceEntry { }
class PerformanceNavigationTiming extends PerformanceResourceTiming { }
class PerformancePaintTiming extends PerformanceEntry { }
expose(PerformanceEntry, ['name', 'entryType', 'startTime', 'duration']);
const RESOURCE_TIMES = ['redirectStart', 'redirectEnd', 'fetchStart', 'domainLookupStart', 'domainLookupEnd', 'connectStart', 'secureConnectionStart', 'connectEnd', 'requestStart', 'responseStart', 'responseEnd'];
const NAVIGATION_TIMES = ['unloadEventStart', 'unloadEventEnd', 'domInteractive', 'domContentLoadedEventStart', 'domContentLoadedEventEnd', 'domComplete', 'loadEventStart', 'loadEventEnd'];
expose(PerformanceResourceTiming, ['initiatorType', 'nextHopProtocol', 'workerStart', 'transferSize', 'encodedBodySize', 'decodedBodySize', 'responseStatus', ...RESOURCE_TIMES]);
expose(PerformanceNavigationTiming, ['type', 'redirectCount', 'activationStart']);
NAVIGATION_TIMES.forEach(name => Object.defineProperty(PerformanceNavigationTiming.prototype, name, { get() { return native.milestone(name); }, configurable: true, enumerable: true }));
class PerformanceObserverEntryList {
  #list;
  constructor(list) { this.#list = list; }
  getEntries() { return [...this.#list]; }
  getEntriesByType(type) { return this.#list.filter(entry => entry.entryType === type); }
  getEntriesByName(name, type) { return this.#list.filter(entry => entry.name === name && (type === undefined || entry.entryType === type)); }
}
class PerformanceObserver {
  static get supportedEntryTypes() { return ['mark', 'measure', 'navigation', 'resource']; }
  #callback;
  #types = new Set();
  #pending = [];
  constructor(callback) {
    if (typeof callback !== 'function') throw new TypeError('parameter 1 is not of type function');
    this.#callback = callback;
  }
  observe({ entryTypes, type, buffered } = {}) {
    for (const name of entryTypes ?? [type]) {
      this.#types.add(name);
      if (buffered) performance.getEntriesByType(name).forEach(entry => this.#add(entry));
    }
    observers.add(this);
  }
  disconnect() {
    observers.delete(this);
    this.#types.clear();
    this.#pending = [];
  }
  takeRecords() { return this.#pending.splice(0); }
  #add(entry) {
    this.#pending.push(entry);
    if (this.#pending.length === 1) setTimeout(() => {
      const list = this.takeRecords();
      if (list.length > 0) this.#callback(new PerformanceObserverEntryList(list), this, { droppedEntriesCount: 0 });
    }, 0);
  }
  static offer(entry) { observers.forEach(observer => observer.#types.has(entry.entryType) && observer.#add(entry)); }
}
const offer = PerformanceObserver.offer;
delete PerformanceObserver.offer;
function add(entry) {
  entries.push(entry);
  offer(entry);
  return entry;
}
class PerformanceTiming {
  toJSON() { return Object.fromEntries(['navigationStart', ...RESOURCE_TIMES, ...NAVIGATION_TIMES].map(name => [name, this[name]])); }
}
const toEpoch = value => (value > 0 ? Math.round(native.timeOrigin + value) : 0);
Object.defineProperty(PerformanceTiming.prototype, 'navigationStart', { get: () => Math.round(native.timeOrigin), configurable: true, enumerable: true });
for (const name of [...RESOURCE_TIMES, ...NAVIGATION_TIMES, 'domLoading']) {
  Object.defineProperty(PerformanceTiming.prototype, name, { get: () => toEpoch(native.milestone(name)), configurable: true, enumerable: true });
}
class PerformanceNavigation {
  get type() { return 0; }
  get redirectCount() { return 0; }
}
const timing = new PerformanceTiming();
const navigation = new PerformanceNavigation();
const createResource = data => new PerformanceResourceTiming(data);
class Performance extends EventTarget {
  now() { return native.now(); }
  get timeOrigin() { return native.timeOrigin; }
  get timing() { return timing; }
  get navigation() { return navigation; }
  mark(name, options) { return add(new PerformanceMark(name, options)); }
  measure(name, start, end) {
    const options = typeof start === 'object' && start !== null ? start : { start, end };
    const resolve = (value, fallback) => {
      if (value === undefined) return fallback;
      if (typeof value === 'number') return value;
      const mark = entries.findLast(entry => entry.entryType === 'mark' && entry.name === value);
      if (mark) return mark.startTime;
      if (value in timing) return native.milestone(value);
      throw new DOMException(`The mark '${value}' does not exist.`, 'SyntaxError');
    };
    const finish = options.end === undefined && options.duration !== undefined ? resolve(options.start, 0) + options.duration : resolve(options.end, this.now());
    const startTime = options.start === undefined && options.duration !== undefined ? finish - options.duration : resolve(options.start, 0);
    return add(new PerformanceMeasure({ name: String(name), entryType: 'measure', startTime, duration: finish - startTime, detail: options.detail ?? null }));
  }
  clearMarks(name) { remove('mark', name); }
  clearMeasures(name) { remove('measure', name); }
  clearResourceTimings() { native.clearResources(); }
  setResourceTimingBufferSize() { }
  getEntries() { return [...native.resources().map(createResource), createNavigation(), ...entries].sort((a, b) => a.startTime - b.startTime); }
  getEntriesByType(type) { return this.getEntries().filter(entry => entry.entryType === type); }
  getEntriesByName(name, type) { return this.getEntries().filter(entry => entry.name === name && (type === undefined || entry.entryType === type)); }
  toJSON() { return { timeOrigin: this.timeOrigin, timing: timing.toJSON() }; }
  get [Symbol.toStringTag]() { return 'Performance'; }
}
function createNavigation() {
  const times = Object.fromEntries(RESOURCE_TIMES.map(name => [name, native.milestone(name)]));
  return new PerformanceNavigationTiming({ ...times, name: document.URL, entryType: 'navigation', startTime: 0, duration: native.milestone('loadEventEnd'), initiatorType: 'navigation', nextHopProtocol: 'http/1.1', type: 'navigate', responseStatus: 200 });
}
function remove(type, name) {
  for (let index = entries.length - 1; index >= 0; index--) {
    if (entries[index].entryType === type && (name === undefined || entries[index].name === name)) entries.splice(index, 1);
  }
}
const performance = new Performance();
return { performance, Performance, PerformanceEntry, PerformanceMark, PerformanceMeasure, PerformanceResourceTiming, PerformanceNavigationTiming, PerformancePaintTiming, PerformanceObserver, PerformanceObserverEntryList, PerformanceTiming, PerformanceNavigation };
