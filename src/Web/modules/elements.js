class ElementInternals {
  #host;
  #flags = {};
  #message = '';
  states = new Set();
  constructor(host) { this.#host = host; }
  get shadowRoot() { return this.#host.shadowRoot; }
  get form() { return this.#host.closest('form'); }
  get labels() { return document.querySelectorAll(this.#host.id === '' ? 'label[for=""]' : `label[for="${CSS.escape(this.#host.id)}"]`); }
  get willValidate() { return true; }
  get validationMessage() { return this.#message; }
  get validity() { return { ...this.#flags, valid: !Object.values(this.#flags).some(Boolean) }; }
  setFormValue(value) { this.formValue = value; }
  setValidity(flags = {}, message = '') { this.#flags = { ...flags }; this.#message = message; }
  checkValidity() {
    const { valid } = this.validity;
    if (!valid) this.#host.dispatchEvent(new Event('invalid', { cancelable: true }));
    return valid;
  }
  reportValidity() { return this.checkValidity(); }
}
const timeline = { get currentTime() { return performance.now(); } };
function lastKeyframe(keyframes) {
  if (Array.isArray(keyframes)) return keyframes.at(-1) ?? {};
  return Object.fromEntries(Object.entries(keyframes ?? {}).map(([name, value]) => [name, Array.isArray(value) ? value.at(-1) : value]));
}
const descriptors = new Set(['offset', 'easing', 'composite']);
class KeyframeEffect {
  constructor(target, keyframes, options = {}) {
    this.target = target;
    this.keyframes = keyframes;
    this.timing = typeof options === 'number' ? { duration: options } : { ...options };
  }
  getKeyframes() { return Array.isArray(this.keyframes) ? this.keyframes : [this.keyframes]; }
  getTiming() { return { delay: 0, endDelay: 0, duration: 0, iterations: 1, fill: 'auto', easing: 'linear', direction: 'normal', ...this.timing }; }
  getComputedTiming() {
    const timing = this.getTiming();
    const activeDuration = (Number(timing.duration) || 0) * timing.iterations;
    return { ...timing, activeDuration, endTime: timing.delay + activeDuration + timing.endDelay };
  }
  updateTiming(timing) { Object.assign(this.timing, timing); }
  applyFinalStyles() {
    const { fill } = this.getTiming();
    if (fill !== 'forwards' && fill !== 'both') return;
    for (const [name, value] of Object.entries(lastKeyframe(this.keyframes))) {
      if (!descriptors.has(name)) this.target.style[name] = value;
    }
  }
}
class Animation extends EventTarget {
  #timer = null;
  #resolve;
  #reject;
  playState = 'idle';
  playbackRate = 1;
  currentTime = 0;
  onfinish = null;
  oncancel = null;
  onremove = null;
  constructor(effect = null) {
    super();
    this.effect = effect;
    this.#renewFinished();
  }
  #renewFinished() {
    this.finished = new Promise((resolve, reject) => { this.#resolve = resolve; this.#reject = reject; });
    this.finished.catch(() => { });
  }
  get ready() { return Promise.resolve(this); }
  get timeline() { return timeline; }
  get startTime() { return this.playState === 'idle' ? null : 0; }
  get pending() { return false; }
  play() {
    if (this.playState === 'finished') this.#renewFinished();
    clearTimeout(this.#timer);
    this.playState = 'running';
    const { endTime } = this.effect?.getComputedTiming() ?? { endTime: 0 };
    if (Number.isFinite(endTime)) this.#timer = setTimeout(() => this.finish(), endTime / (Math.abs(this.playbackRate) || 1));
  }
  pause() { clearTimeout(this.#timer); this.playState = 'paused'; }
  reverse() { this.play(); }
  persist() { }
  commitStyles() { this.effect?.applyFinalStyles(); }
  updatePlaybackRate(rate) { this.playbackRate = rate; }
  finish() {
    if (this.playState === 'finished') return;
    clearTimeout(this.#timer);
    this.playState = 'finished';
    this.currentTime = this.effect?.getComputedTiming().endTime ?? 0;
    this.effect?.applyFinalStyles();
    this.#resolve(this);
    queueMicrotask(() => this.#notify('finish'));
  }
  cancel() {
    clearTimeout(this.#timer);
    if (this.playState === 'idle') return;
    if (this.playState !== 'finished') this.#reject(new DOMException('The user aborted a request.', 'AbortError'));
    this.#renewFinished();
    this.playState = 'idle';
    this.currentTime = null;
    this.#notify('cancel');
  }
  #notify(type) {
    const event = new Event(type);
    this[`on${type}`]?.(event);
    this.dispatchEvent(event);
  }
}
class TextTrackList extends EventTarget {
  length = 0;
  onaddtrack = null;
  onremovetrack = null;
  onchange = null;
  getTrackById(id) { return Array.from(this).find(track => track.id === id) ?? null; }
  [Symbol.iterator]() { return Array.prototype.values.call(this); }
}
class TextTrack extends EventTarget {
  mode = 'hidden';
  cues = [];
  activeCues = [];
  oncuechange = null;
  constructor(kind, label, language) { super(); Object.assign(this, { id: '', kind, label, language }); }
  addCue(cue) { this.cues.push(cue); }
  removeCue(cue) { this.cues = this.cues.filter(other => other !== cue); }
}
class MediaMetadata {
  constructor({ title = '', artist = '', album = '', artwork = [] } = {}) { Object.assign(this, { title, artist, album, artwork }); }
}
class MediaSession {
  metadata = null;
  playbackState = 'none';
  setActionHandler() { }
  setPositionState() { }
}
class DOMPointReadOnly {
  constructor(x = 0, y = 0, z = 0, w = 1) { Object.assign(this, { x, y, z, w }); }
  static fromPoint({ x, y, z, w } = {}) { return new this(x, y, z, w); }
  toJSON() { return { x: this.x, y: this.y, z: this.z, w: this.w }; }
}
class DOMPoint extends DOMPointReadOnly { }
const internalsOwners = new WeakSet();
const refuseFullscreen = () => Promise.reject(new TypeError('Fullscreen is not available.'));
return {
  Animation, KeyframeEffect, ElementInternals, TextTrack, TextTrackList, MediaMetadata, MediaSession, DOMPoint, DOMPointReadOnly,
  internals: {
    timeline,
    mediaSession: new MediaSession(),
    createTrackList: () => new TextTrackList(),
    attachInternals() {
      if (internalsOwners.has(this)) throw new DOMException('ElementInternals for the specified element was already attached.', 'NotSupportedError');
      internalsOwners.add(this);
      return new ElementInternals(this);
    },
    animate(keyframes, options) {
      const animation = new Animation(new KeyframeEffect(this, keyframes, options));
      animation.id = options?.id ?? '';
      animation.play();
      return animation;
    },
    getAnimations: () => [],
    requestFullscreen: refuseFullscreen,
    exitFullscreen: refuseFullscreen,
    show() { this.open = true; },
    showModal() {
      if (this.open) throw new DOMException('The element already has an open attribute.', 'InvalidStateError');
      if (!this.isConnected) throw new DOMException('The element is not in a Document.', 'InvalidStateError');
      this.open = true;
      (this.querySelector('[autofocus]') ?? this.querySelector('button, input, select, textarea, a[href], [tabindex]'))?.focus();
    },
    close(value) {
      if (!this.open) return;
      this.open = false;
      if (value !== undefined) this.returnValue = value;
      setTimeout(() => this.dispatchEvent(new Event('close')));
    },
    addTextTrack(kind, label = '', language = '') {
      const track = new TextTrack(kind, label, language);
      this.textTracks[this.textTracks.length++] = track;
      return track;
    },
    getVideoPlaybackQuality: () => ({ creationTime: performance.now(), totalVideoFrames: 0, droppedVideoFrames: 0, corruptedVideoFrames: 0 }),
    requestVideoFrameCallback: () => 0,
    cancelVideoFrameCallback() { },
  },
};
