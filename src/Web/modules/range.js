const isText = node => node.nodeType === 3 || node.nodeType === 8;
const lengthOf = node => (isText(node) ? node.data.length : node.childNodes.length);
const indexOf = node => Array.prototype.indexOf.call(node.parentNode.childNodes, node);
function compare(nodeA, offsetA, nodeB, offsetB) {
  if (nodeA === nodeB) return Math.sign(offsetA - offsetB);
  const position = nodeA.compareDocumentPosition(nodeB);
  if (position & 16) {
    let child = nodeB;
    while (child.parentNode !== nodeA) child = child.parentNode;
    return indexOf(child) < offsetA ? 1 : -1;
  }
  if (position & 8) return -compare(nodeB, offsetB, nodeA, offsetA);
  return position & 4 ? -1 : 1;
}
class AbstractRange {
  #start;
  #end;
  constructor(start, end) {
    this.#start = start;
    this.#end = end;
  }
  static setStart(range, node, offset) { range.#start = [node, offset]; }
  static setEnd(range, node, offset) { range.#end = [node, offset]; }
  get startContainer() { return this.#start[0]; }
  get startOffset() { return this.#start[1]; }
  get endContainer() { return this.#end[0]; }
  get endOffset() { return this.#end[1]; }
  get collapsed() { return this.startContainer === this.endContainer && this.startOffset === this.endOffset; }
}
const { setStart, setEnd } = AbstractRange;
delete AbstractRange.setStart;
delete AbstractRange.setEnd;
class StaticRange extends AbstractRange {
  constructor({ startContainer, startOffset, endContainer, endOffset }) { super([startContainer, startOffset], [endContainer, endOffset]); }
}
class Range extends AbstractRange {
  constructor() { super([document, 0], [document, 0]); }
  get commonAncestorContainer() {
    let node = this.startContainer;
    while (!node.contains(this.endContainer)) node = node.parentNode;
    return node;
  }
  setStart(node, offset) {
    setStart(this, node, offset);
    if (node.getRootNode() !== this.endContainer.getRootNode() || compare(node, offset, this.endContainer, this.endOffset) > 0) setEnd(this, node, offset);
  }
  setEnd(node, offset) {
    setEnd(this, node, offset);
    if (node.getRootNode() !== this.startContainer.getRootNode() || compare(node, offset, this.startContainer, this.startOffset) < 0) setStart(this, node, offset);
  }
  setStartBefore(node) { this.setStart(node.parentNode, indexOf(node)); }
  setStartAfter(node) { this.setStart(node.parentNode, indexOf(node) + 1); }
  setEndBefore(node) { this.setEnd(node.parentNode, indexOf(node)); }
  setEndAfter(node) { this.setEnd(node.parentNode, indexOf(node) + 1); }
  selectNode(node) { this.setStartBefore(node); this.setEndAfter(node); }
  selectNodeContents(node) { this.setStart(node, 0); this.setEnd(node, lengthOf(node)); }
  collapse(toStart = false) { toStart ? setEnd(this, this.startContainer, this.startOffset) : setStart(this, this.endContainer, this.endOffset); }
  cloneRange() {
    const range = new Range();
    setStart(range, this.startContainer, this.startOffset);
    setEnd(range, this.endContainer, this.endOffset);
    return range;
  }
  compareBoundaryPoints(how, other) {
    const [node, offset] = how === 0 || how === 3 ? [this.startContainer, this.startOffset] : [this.endContainer, this.endOffset];
    const [otherNode, otherOffset] = how === 0 || how === 1 ? [other.startContainer, other.startOffset] : [other.endContainer, other.endOffset];
    return compare(node, offset, otherNode, otherOffset);
  }
  comparePoint(node, offset) {
    if (compare(node, offset, this.startContainer, this.startOffset) < 0) return -1;
    return compare(node, offset, this.endContainer, this.endOffset) > 0 ? 1 : 0;
  }
  isPointInRange(node, offset) { return this.comparePoint(node, offset) === 0; }
  intersectsNode(node) {
    const parent = node.parentNode;
    if (!parent) return true;
    const index = indexOf(node);
    return compare(parent, index, this.endContainer, this.endOffset) < 0 && compare(parent, index + 1, this.startContainer, this.startOffset) > 0;
  }
  #extract(node, isRemoving) {
    const startsAt = node === this.startContainer ? this.startOffset : 0;
    const endsAt = node === this.endContainer ? this.endOffset : lengthOf(node);
    if (isText(node)) {
      const copy = node.cloneNode(false);
      copy.data = node.data.slice(startsAt, endsAt);
      if (isRemoving) node.data = node.data.slice(0, startsAt) + node.data.slice(endsAt);
      return [copy];
    }
    const result = [];
    [...node.childNodes].slice(startsAt === 0 ? 0 : startsAt, endsAt).forEach(child => {
      const hasStart = child.contains(this.startContainer);
      const hasEnd = child.contains(this.endContainer);
      if (!hasStart && child.compareDocumentPosition(this.startContainer) & 4 && !child.contains(this.startContainer)) return;
      if (!hasEnd && child.compareDocumentPosition(this.endContainer) & 2 && !this.endContainer.contains(child)) return;
      if (!hasStart && !hasEnd) return result.push(isRemoving ? child : child.cloneNode(true));
      if (isText(child)) return result.push(...this.#extract(child, isRemoving));
      const copy = child.cloneNode(false);
      copy.append(...this.#extract(child, isRemoving));
      result.push(copy);
    });
    return result;
  }
  #take(isRemoving) {
    const fragment = document.createDocumentFragment();
    if (this.collapsed) return fragment;
    const start = [this.startContainer, this.startOffset];
    fragment.append(...this.#extract(this.commonAncestorContainer, isRemoving));
    if (isRemoving) {
      setStart(this, ...start);
      setEnd(this, ...start);
    }
    return fragment;
  }
  cloneContents() { return this.#take(false); }
  extractContents() { return this.#take(true); }
  deleteContents() { this.#take(true); }
  insertNode(node) {
    const { startContainer, startOffset } = this;
    if (isText(startContainer)) startContainer.parentNode.insertBefore(node, startContainer.splitText(startOffset));
    else startContainer.insertBefore(node, startContainer.childNodes[startOffset] ?? null);
  }
  surroundContents(parent) {
    const contents = this.extractContents();
    this.insertNode(parent);
    parent.append(contents);
    this.selectNode(parent);
  }
  createContextualFragment(markup) {
    const context = this.startContainer.nodeType === 1 ? this.startContainer.localName : 'body';
    const element = document.createElement('template');
    const holder = document.createElement(context === 'html' ? 'body' : context);
    holder.innerHTML = markup;
    element.content.append(...holder.childNodes);
    return document.importNode(element.content, true);
  }
  getBoundingClientRect() {
    const node = this.commonAncestorContainer;
    return (node.nodeType === 1 ? node : node.parentElement ?? document.documentElement).getBoundingClientRect();
  }
  getClientRects() { return [this.getBoundingClientRect()]; }
  detach() { }
  toString() {
    if (isText(this.startContainer) && this.startContainer === this.endContainer) return this.startContainer.data.slice(this.startOffset, this.endOffset);
    return this.cloneContents().textContent;
  }
  get [Symbol.toStringTag]() { return 'Range'; }
}
['START_TO_START', 'START_TO_END', 'END_TO_END', 'END_TO_START'].forEach((name, value) => {
  Object.defineProperty(Range, name, { value });
  Object.defineProperty(Range.prototype, name, { value });
});
class Selection {
  #range = null;
  #changed() { setTimeout(() => document.dispatchEvent(new Event('selectionchange')), 0); }
  get rangeCount() { return this.#range ? 1 : 0; }
  get isCollapsed() { return this.#range?.collapsed ?? true; }
  get type() { return this.#range ? (this.isCollapsed ? 'Caret' : 'Range') : 'None'; }
  get anchorNode() { return this.#range?.startContainer ?? null; }
  get anchorOffset() { return this.#range?.startOffset ?? 0; }
  get focusNode() { return this.#range?.endContainer ?? null; }
  get focusOffset() { return this.#range?.endOffset ?? 0; }
  getRangeAt(index) {
    if (index !== 0 || !this.#range) throw new DOMException(`${index} is not a valid index.`, 'IndexSizeError');
    return this.#range;
  }
  addRange(range) { this.#range ??= range; this.#changed(); }
  removeRange(range) { if (this.#range === range) this.removeAllRanges(); }
  removeAllRanges() { this.#range = null; this.#changed(); }
  empty() { this.removeAllRanges(); }
  collapse(node, offset = 0) {
    this.#range = null;
    if (node) this.setBaseAndExtent(node, offset, node, offset);
  }
  setPosition(node, offset) { this.collapse(node, offset); }
  collapseToStart() { this.collapse(this.anchorNode, this.anchorOffset); }
  collapseToEnd() { this.collapse(this.focusNode, this.focusOffset); }
  selectAllChildren(node) { this.setBaseAndExtent(node, 0, node, node.childNodes.length); }
  extend(node, offset = 0) { this.setBaseAndExtent(this.anchorNode, this.anchorOffset, node, offset); }
  setBaseAndExtent(anchor, anchorOffset, focus, focusOffset) {
    this.#range = new Range();
    this.#range.setStart(anchor, anchorOffset);
    this.#range.setEnd(focus, focusOffset);
    this.#changed();
  }
  containsNode(node) { return this.#range?.intersectsNode(node) ?? false; }
  deleteFromDocument() { this.#range?.deleteContents(); }
  modify() { }
  toString() { return this.#range?.toString() ?? ''; }
  get [Symbol.toStringTag]() { return 'Selection'; }
}
const selection = new Selection();
return { AbstractRange, StaticRange, Range, Selection, getSelection: () => selection };
