const STATE = {
  fillStyle: '#000000', strokeStyle: '#000000', lineWidth: 1, lineCap: 'butt', lineJoin: 'miter', miterLimit: 10, lineDashOffset: 0, font: '10px sans-serif',
  textAlign: 'start', textBaseline: 'alphabetic', direction: 'ltr', globalAlpha: 1, globalCompositeOperation: 'source-over', shadowBlur: 0,
  shadowColor: 'rgba(0, 0, 0, 0)', shadowOffsetX: 0, shadowOffsetY: 0, imageSmoothingEnabled: true, imageSmoothingQuality: 'low', filter: 'none',
};
const ACTIONS = [
  'arc', 'arcTo', 'beginPath', 'bezierCurveTo', 'clearRect', 'clip', 'closePath', 'drawImage', 'ellipse', 'fill', 'fillRect', 'fillText', 'lineTo',
  'moveTo', 'putImageData', 'quadraticCurveTo', 'rect', 'resetTransform', 'rotate', 'roundRect', 'scale', 'setTransform', 'stroke', 'strokeRect',
  'strokeText', 'transform', 'translate',
];
const PATH_ACTIONS = ['addPath', 'arc', 'arcTo', 'bezierCurveTo', 'closePath', 'ellipse', 'lineTo', 'moveTo', 'quadraticCurveTo', 'rect', 'roundRect'];
const contexts = new WeakMap();
class ImageData {
  constructor(first, second, third) {
    const isBuffer = typeof first === 'object';
    this.width = isBuffer ? second : first;
    this.height = isBuffer ? third ?? first.length / 4 / second : second;
    this.data = isBuffer ? first : new Uint8ClampedArray(this.width * this.height * 4);
  }
}
class CanvasGradient { addColorStop() { } }
class CanvasPattern { setTransform() { } }
class TextMetrics {
  constructor(width, size) {
    Object.assign(this, {
      width, actualBoundingBoxLeft: 0, actualBoundingBoxRight: width, actualBoundingBoxAscent: size * 0.8, actualBoundingBoxDescent: size * 0.2,
      fontBoundingBoxAscent: size * 0.9, fontBoundingBoxDescent: size * 0.25,
    });
  }
}
class Path2D { }
class CanvasRenderingContext2D {
  #canvas;
  #stack = [];
  #dash = [];
  constructor(canvas) {
    this.#canvas = canvas;
    Object.assign(this, STATE);
  }
  get canvas() { return this.#canvas; }
  save() { this.#stack.push(Object.fromEntries(Object.keys(STATE).map(name => [name, this[name]]))); }
  restore() { Object.assign(this, this.#stack.pop()); }
  reset() { this.#stack = []; Object.assign(this, STATE); }
  setLineDash(segments) { this.#dash = [...segments]; }
  getLineDash() { return [...this.#dash]; }
  createLinearGradient() { return new CanvasGradient(); }
  createRadialGradient() { return new CanvasGradient(); }
  createConicGradient() { return new CanvasGradient(); }
  createPattern() { return new CanvasPattern(); }
  createImageData(width, height) { return typeof width === 'object' ? new ImageData(width.width, width.height) : new ImageData(width, height); }
  getImageData(x, y, width, height) { return new ImageData(width, height); }
  measureText(text) {
    const size = parseFloat(/([\d.]+)px/.exec(this.font)?.[1] ?? 10);
    return new TextMetrics(native.textWidth(String(text), this.font, size), size);
  }
  isPointInPath() { return false; }
  isPointInStroke() { return false; }
  getContextAttributes() { return { alpha: true, colorSpace: 'srgb', desynchronized: false, willReadFrequently: false }; }
  isContextLost() { return false; }
}
const addActions = (type, names) => names.forEach(name => Object.defineProperty(type.prototype, name, { value: { [name]() { } }[name], writable: true, configurable: true }));
addActions(CanvasRenderingContext2D, ACTIONS);
addActions(Path2D, PATH_ACTIONS);
function getContext(canvas, type) {
  if (type !== '2d') return null;
  if (!contexts.has(canvas)) contexts.set(canvas, new CanvasRenderingContext2D(canvas));
  return contexts.get(canvas);
}
return { CanvasRenderingContext2D, CanvasGradient, CanvasPattern, TextMetrics, Path2D, ImageData, internals: { getContext } };
