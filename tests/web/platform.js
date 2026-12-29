const settle = (time = 0) => new Promise(resolve => setTimeout(resolve, time));
const outcome = action => { try { return action(); } catch (error) { return error.name; } };
const make = (markup, parent = document.body) => { const holder = document.createElement('div'); holder.innerHTML = markup; parent.append(holder); return holder; };

function checkEvents(check) {
  const legacy = document.createEvent('MouseEvents'); legacy.initMouseEvent('click', true, true, window, 1, 5, 6, 7, 8, true, false, false, false, 0, null);
  check('createEvent', [legacy instanceof MouseEvent, legacy instanceof UIEvent, legacy.clientX, legacy.ctrlKey, legacy.bubbles, outcome(() => document.createEvent('Nope'))], [true, true, 7, true, true, 'NotSupportedError']);
  const custom = document.createEvent('CustomEvent'); custom.initCustomEvent('x', false, true, 9); check('initCustomEvent', [custom.type, custom.detail, custom.cancelable], ['x', 9, true]);
  const outer = make('<p><b></b></p>'), inner = outer.querySelector('b'), log = [];
  outer.addEventListener('ping', event => log.push('capture' + event.eventPhase), { capture: true });
  outer.addEventListener('ping', event => log.push('bubble' + event.eventPhase));
  inner.addEventListener('ping', event => { event.preventDefault(); log.push('passive ' + event.defaultPrevented); }, { passive: true });
  const controller = new AbortController(); inner.addEventListener('ping', () => log.push('signal'), { signal: controller.signal });
  inner.addEventListener('ping', { handleEvent(event) { log.push('object ' + (event.composedPath()[1] === outer.firstChild)); } });
  inner.dispatchEvent(new Event('ping', { bubbles: true, cancelable: true })); controller.abort(); inner.dispatchEvent(new Event('ping'));
  check('phases and options', log, ['capture1', 'passive false', 'signal', 'object true', 'bubble3', 'capture1', 'passive false', 'object true']);
  const event = new KeyboardEvent('keydown', { key: 'a', code: 'KeyA', shiftKey: true }); check('event classes', [event.key, event.code, event.getModifierState('Shift'), event instanceof Event, new PointerEvent('p', { pointerId: 3 }) instanceof MouseEvent, Object.prototype.toString.call(event)], ['a', 'KeyA', true, true, true, '[object KeyboardEvent]']);
  const target = new EventTarget(); let count = 0; target.addEventListener('z', () => count++, { once: true }); target.dispatchEvent(new Event('z')); target.dispatchEvent(new Event('z')); check('EventTarget', count, 1);
  outer.remove();
}

function checkPrototypes(check) {
  const own = (constructor, name) => Object.getOwnPropertyDescriptor(constructor.prototype, name);
  check('accessors on prototypes', [typeof own(Node, 'firstChild').get, typeof own(Element, 'innerHTML').set, typeof own(HTMLElement, 'offsetWidth').get, typeof own(Node, 'appendChild').value, typeof own(HTMLInputElement, 'value').set, document.body.hasOwnProperty('firstChild')], ['function', 'function', 'function', 'function', 'function', false]);
  const original = Node.prototype.appendChild; let calls = 0; Node.prototype.appendChild = function (child) { calls++; return original.call(this, child); };
  document.createElement('p').appendChild(document.createElement('i')); Node.prototype.appendChild = original; check('patched method', calls, 1);
  const chain = []; for (let level = Object.getPrototypeOf(document.createElement('video')); level; level = Object.getPrototypeOf(level)) chain.push(level.constructor.name);
  check('chain', chain, ['HTMLVideoElement', 'HTMLMediaElement', 'HTMLElement', 'Element', 'Node', 'EventTarget', 'Object']);
  check('document.all', [typeof document.all, !document.all, document.all == null, document.all === undefined, document.all.length === document.querySelectorAll('*').length, document.all.title === $('title')], ['undefined', true, true, false, true, true]);
  check('illegal constructor', outcome(() => new HTMLDivElement()), 'TypeError');
}

async function checkComponents(check) {
  const log = [];
  class Card extends HTMLElement {
    static observedAttributes = ['label'];
    constructor() { super(); this.attachShadow({ mode: 'open' }).innerHTML = '<style>::slotted(b){width:33px;display:block} :host{display:block}</style><h2><slot name="head">none</slot></h2><slot></slot>'; }
    connectedCallback() { log.push('connected'); }
    disconnectedCallback() { log.push('disconnected'); }
    attributeChangedCallback(name, old, value) { log.push([name, old, value]); }
  }
  const holder = make('<x-card label="one"><i slot="head">T</i><b>body</b></x-card>'), card = holder.firstChild;
  customElements.define('x-card', Card);
  card.setAttribute('label', 'two'); check('upgrade', [log, card instanceof Card, card.matches(':defined')], [[['label', null, 'one'], 'connected', ['label', 'one', 'two']], true, true]);
  const [head, rest] = card.shadowRoot.querySelectorAll('slot'); check('slots', [head.assignedNodes().map(node => node.textContent), rest.assignedElements().length, card.querySelector('i').assignedSlot === head], [['T'], 1, true]);
  const order = [];
  const query = matchMedia('(min-width: 1px)');
  query.addEventListener('change', () => order.push('first'));
  query.onchange = () => order.push('replaced');
  query.addEventListener('change', () => order.push('last'));
  query.onchange = () => order.push('property');
  query.dispatchEvent(new Event('change'));
  query.onchange = 5;
  check('handlers keep their registration order', [order.join(), query.onchange, Object.keys(query).length], ['first,property,last', null, 0]);
  const tinted = document.createElement('div');
  tinted.style.cssText = 'color: #12345678; background-color: hsl(210 50% 40%); border-color: red currentcolor';
  document.body.append(tinted);
  const tints = getComputedStyle(tinted);
  check('computed colors', [tints.color, tints.backgroundColor, tints.borderColor, tints.outlineColor], ['rgba(18, 52, 86, 0.47)', 'rgb(51, 102, 153)', 'rgb(255, 0, 0) rgba(18, 52, 86, 0.47)', 'rgba(18, 52, 86, 0.47)']);
  tinted.removeAttribute('style');
  check('initial computed colors', [tints.color, tints.backgroundColor], ['rgb(0, 0, 0)', 'rgba(0, 0, 0, 0)']);
  tinted.remove();
  check('::slotted', [getComputedStyle(card.querySelector('b')).width, card.querySelector('b').offsetWidth], ['33px', 33]);
  let changes = 0; rest.addEventListener('slotchange', () => changes++); card.append(document.createElement('u')); await settle(); check('slotchange', changes, 1);
  const button = document.createElement('button'); card.shadowRoot.append(button); let seen; card.addEventListener('tap', event => { seen = [event.target === card, event.composedPath()[0] === button]; });
  button.dispatchEvent(new Event('tap', { bubbles: true, composed: true })); check('retargeting', seen, [true, true]);
  check('encapsulation', [document.querySelector('h2') === null || !document.querySelector('h2').querySelector('slot'), button.getRootNode() === card.shadowRoot, button.getRootNode({ composed: true }) === document, button.isConnected], [true, true, true, true]);
  holder.remove(); check('disconnected', log.at(-1), 'disconnected');
  check('define errors', [outcome(() => customElements.define('x-card', class extends HTMLElement { })), outcome(() => customElements.define('nodash', class extends HTMLElement { })), customElements.get('x-card') === Card], ['NotSupportedError', 'SyntaxError', true]);
  check('created element', [new Card().localName, document.createElement('x-card').shadowRoot !== null, (await customElements.whenDefined('x-card')) === Card], ['x-card', true, true]);
  class Built extends HTMLElement { constructor() { super(); this.parts = this.attachInternals(); } } customElements.define('x-built', Built); check('internals', new Built().parts.validity.valid, true);
}

function checkMarkup(check) {
  const template = make('<template><p>a</p><tr></tr></template>').firstChild; check('template', [template.childNodes.length, template.content.childNodes.length, template.content instanceof DocumentFragment, document.importNode(template.content, true).firstChild.textContent, template.cloneNode(true).content.childNodes.length], [0, 2, true, 'a', 2]);
  const parsed = new DOMParser().parseFromString('<title>T</title><p id=p>x', 'text/html'); check('DOMParser', [parsed.title, parsed.getElementById('p').textContent, parsed.adoptNode(parsed.body.firstChild).ownerDocument === parsed, parsed.defaultView], ['T', 'x', true, null]);
  const made = document.implementation.createHTMLDocument('new'); check('createHTMLDocument', [made.title, made.body.childNodes.length, made instanceof Document], ['new', 0, true]);
  const box = make('<p>a</p>'); box.firstChild.insertAdjacentHTML('beforebegin', '<i>1</i>'); box.lastChild.insertAdjacentHTML('beforeend', '<b>2</b>'); box.lastChild.outerHTML = '<u>3</u>'; check('markup edits', box.innerHTML, '<i>1</i><u>3</u>');
  const parse = markup => { const holder = document.createElement('div'); holder.innerHTML = markup; return holder.innerHTML; };
  check('parser', [parse('<p>a<p>b'), parse('<b>1<i>2</b>3</i>'), parse('<table><tr><td>x</table>'), parse('<table>a<tr></table>'), parse('<ul><li>a<li>b</ul>'), parse('a&nbsp;&copy;&lt;'), parse('<textarea>\n<b></textarea>'), parse('<svg viewbox="0 0 1 1"><foreignobject/></svg>')],
    ['<p>a</p><p>b</p>', '<b>1<i>2</i></b><i>3</i>', '<table><tbody><tr><td>x</td></tr></tbody></table>', 'a<table><tbody><tr></tr></tbody></table>', '<ul><li>a</li><li>b</li></ul>', 'a&nbsp;©&lt;', '<textarea>&lt;b&gt;</textarea>', '<svg viewBox="0 0 1 1"><foreignObject></foreignObject></svg>']);
  const tree = make('<p>a<!--c--><b>d</b></p>'), walker = document.createTreeWalker(tree, NodeFilter.SHOW_TEXT), texts = []; while (walker.nextNode()) texts.push(walker.currentNode.data);
  const iterator = document.createNodeIterator(tree, NodeFilter.SHOW_ELEMENT, node => node.localName === 'b' ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP); check('traversal', [texts, iterator.nextNode().localName, iterator.nextNode()], [['a', 'd'], 'b', null]);
  check('position', [tree.compareDocumentPosition(tree.firstChild), tree.firstChild.firstChild.compareDocumentPosition(tree.querySelector('b')), tree.compareDocumentPosition(tree)], [20, 4, 0]);
  const table = make('<table><thead><tr><th>h</table>').firstChild; table.insertRow().insertCell().textContent = 'c'; table.createCaption();
  check('table', [table.rows.length, table.tBodies.length, table.rows[1].cells[0].textContent, table.rows[1].rowIndex, table.rows[1].sectionRowIndex, table.firstChild.localName, table.rows[0].cells[0].cellIndex], [2, 0, 'c', 1, 1, 'caption', 0]);
  const range = document.createRange(); range.setStart(tree.querySelector('p').firstChild, 0); range.setEnd(tree.querySelector('b').firstChild, 1); const extracted = range.extractContents(); check('range', [extracted.textContent, tree.textContent, range.collapsed, range.createContextualFragment('<i>z</i>').firstChild.localName], ['ad', '', true, 'i']);
  getSelection().selectAllChildren($('title')); check('selection', [getSelection().toString() === $('title').textContent, getSelection().rangeCount, document.getSelection() === getSelection()], [true, 1, true]); getSelection().removeAllRanges();
  const dialog = make('<dialog><button></button></dialog>').firstChild; dialog.showModal(); const opened = dialog.open; dialog.close('r'); check('dialog', [opened, dialog.open, dialog.returnValue], [true, false, 'r']);
  const popover = make('<p popover>x</p>').firstChild, displays = [getComputedStyle(popover).display]; popover.showPopover(); displays.push(getComputedStyle(popover).display, popover.matches(':popover-open')); popover.hidePopover(); check('popover', [displays, getComputedStyle(popover).display], [['none', 'block', true], 'none']); popover.parentNode.remove();
  const link = make('<u><b>a</b><b style="position:absolute">b</b><b style="float:left">c</b><b style="display:inline-block">d</b><b style="display:inline-block;text-decoration:inherit">e</b></u>');
  check('text decoration propagation', [...link.querySelectorAll('b')].map((node) => getComputedStyle(node).textDecorationLine), ['underline', 'none', 'none', 'none', 'underline']); link.remove();
  const range = make('<input value="héllo">').firstChild; range.setSelectionRange(1, 3); const ends = [range.selectionStart, range.selectionEnd, range.selectionDirection]; range.selectionStart = 4; ends.push(range.selectionStart, range.selectionEnd); range.select(); check('text selection', [...ends, range.selectionStart, range.selectionEnd], [1, 3, 'forward', 4, 4, 0, 5]); range.parentNode.remove();
  const boxes = make('<div style="display:flex"><span>a</span><b style="display:contents"><span>b</span></b><i style="display:inline-grid"><span style="display:inline-flex">c</span></i><span hidden>d</span></div><p><span style="float:left">e</span><span style="position:absolute">f</span><span style="display:table-cell">g</span><span>h</span></p>'); check('blockified display', [...boxes.querySelectorAll('span, i, b')].map((node) => getComputedStyle(node).display), ['block', 'contents', 'block', 'grid', 'flex', 'none', 'block', 'block', 'table-cell', 'inline']); boxes.remove();
  const field = make('<input value="héllo">').firstChild; field.setSelectionRange(2, 2); const placed = [field.selectionStart, field.selectionEnd]; field.value = 'new text';
  check('caret position', [placed, field.selectionStart], [[2, 2], 8]); field.parentNode.remove(); clearTimeout(NaN);
  for (const node of [box, tree, table.parentNode, dialog.parentNode, template.parentNode]) node.remove();
}

async function checkObservers(check) {
  const records = [], target = make('<p>a</p>'); const observer = new MutationObserver(list => records.push(...list.map(record => [record.type, record.attributeName, record.oldValue, record.addedNodes.length])));
  observer.observe(target, { childList: true, attributes: true, attributeOldValue: true, characterData: true, subtree: true });
  target.title = 'a'; target.firstChild.firstChild.data = 'b'; target.append('c'); await Promise.resolve(); check('MutationObserver', records, [['attributes', 'title', null, 0], ['characterData', null, null, 0], ['childList', null, null, 1]]); observer.disconnect();
  const tall = make('<div style="height:20px;width:50px"></div><div style="height:5000px"></div><div style="height:10px"></div>'), seen = [];
  const intersections = new IntersectionObserver(entries => seen.push(...entries.map(entry => [entry.target === tall.lastChild, entry.isIntersecting, entry.intersectionRatio]))); intersections.observe(tall.lastChild); await settle(80);
  tall.children[1].style.height = '1px'; tall.scrollIntoView(); await settle(80); check('IntersectionObserver', seen, [[true, false, 0], [true, true, 1]]); intersections.disconnect();
  const sizes = []; const resizes = new ResizeObserver(entries => sizes.push(entries[0].contentRect.width)); resizes.observe(tall.firstChild); await settle(80); tall.firstChild.style.width = '70px'; await settle(80); check('ResizeObserver', sizes, [50, 70]); resizes.disconnect(); tall.remove(); target.remove();
  const scroller = make('<div style="width:100px;height:50px;overflow:auto"><div style="width:300px;height:400px"></div><p id="deep">x</p></div>').firstChild; let scrolls = 0; scroller.onscroll = () => scrolls++;
  scroller.scrollTop = 9999; const bottom = scroller.scrollTop; scroller.scrollTo({ left: 20, top: 30 }); scroller.scrollBy(5, 5); await settle(80);
  check('inner scrolling', [scroller.scrollHeight > 400, scroller.scrollWidth, bottom === scroller.scrollHeight - scroller.clientHeight, scroller.scrollLeft, scroller.scrollTop, scrolls > 0], [true, 300, true, 25, 35, true]);
  $('deep').scrollIntoView(); check('scrollIntoView', scroller.scrollTop > 35, true); scroller.parentNode.remove();
  const frame = make('<div style="position:relative;width:100px;height:100px;overflow:auto;border:5px solid"><div style="height:300px"></div><p style="height:20px;margin:0">x</p><div style="height:300px"></div></div>').firstChild, row = frame.children[1];
  const aligned = option => { frame.scrollTop = 0; row.scrollIntoView(option); return frame.scrollTop; };
  check('scroll alignment', [aligned(), aligned(false), aligned({ block: 'center' }), aligned({ block: 'nearest' }), aligned({ block: 'end' }), row.offsetTop, frame.clientTop], [300, 220, 260, 220, 220, 300, 5]);
  frame.style.fontFamily = '"Some Font", monospace'; check('computed font family', getComputedStyle(frame).fontFamily, '"Some Font", monospace'); frame.parentNode.remove(); window.scrollTo(0, 0);
}

async function checkStreamsAndMessages(check) {
  const channel = new MessageChannel(), received = new Promise(resolve => { channel.port2.onmessage = event => resolve(event.data); }); channel.port1.postMessage({ a: [1] }); check('MessageChannel', await received, { a: [1] });
  const order = []; setTimeout(() => order.push('timer')); queueMicrotask(() => order.push('microtask')); Promise.resolve().then(() => order.push('promise')); order.push('sync'); await settle(5); check('task order', order, ['sync', 'microtask', 'promise', 'timer']);
  const controller = new AbortController(); let reason; controller.signal.addEventListener('abort', () => { reason = controller.signal.reason.name; }); controller.abort(); check('AbortController', [controller.signal.aborted, reason, await fetch('data:,x', { signal: controller.signal }).catch(error => error.name)], [true, 'AbortError', 'AbortError']);
  const blob = new Blob(['olá ', new Uint8Array([33])], { type: 'text/plain' }), reader = new FileReader(), loaded = new Promise(resolve => { reader.onload = () => resolve(reader.result); }); reader.readAsDataURL(blob); check('Blob', [blob.size, await blob.text(), await blob.slice(0, 2).text(), await loaded], [6, 'olá !', 'ol', 'data:text/plain;base64,b2zDoSAh']);
  const address = URL.createObjectURL(blob); check('object URL', [address.startsWith('blob:'), await (await fetch(address)).text()], [true, 'olá !']);
  const response = new Response(new ReadableStream({ start(stream) { stream.enqueue(new TextEncoder().encode('a')); stream.enqueue(new TextEncoder().encode('b')); stream.close(); } }), { headers: { 'X-A': '1' } }); check('stream body', [response.headers.get('x-a'), await response.text(), response.bodyUsed], ['1', 'ab', true]);
  const form = new FormData(); form.append('a', '1'); form.append('a', '2'); const request = new Request('/x', { method: 'post', body: new URLSearchParams(form) }); check('Request', [request.method, request.headers.get('content-type').split(';')[0], await request.text(), form.getAll('a')], ['POST', 'application/x-www-form-urlencoded', 'a=1&a=2', ['1', '2']]);
  const xhr = new XMLHttpRequest(), states = []; xhr.onreadystatechange = () => states.push(xhr.readyState); xhr.responseType = 'json'; const done = new Promise(resolve => { xhr.onloadend = resolve; }); xhr.open('GET', 'data:application/json,[1]'); xhr.send(); await done; check('XMLHttpRequest', [states, xhr.status, xhr.response], [[1, 2, 3, 4], 200, [1]]);
}

async function checkPlatform(check) {
  checkEvents(check); checkPrototypes(check); checkMarkup(check); await checkComponents(check); await checkObservers(check); await checkStreamsAndMessages(check);
  const query = new URLSearchParams('?a=1&b=2&a=3'); query.delete('b'); query.append('c', 'x y'); query.sort(); check('URLSearchParams', [query.toString(), query.getAll('a'), query.size, [...query.keys()]], ['a=1&a=3&c=x+y', ['1', '3'], 3, ['a', 'a', 'c']]);
  check('URL', [outcome(() => new URL('x')), URL.canParse('http://a'), new URL('HTTP://User:p@EX.com:80/a/../b?q#h').href], ['TypeError', true, 'http://User:p@ex.com/b?q#h']);
  const before = performance.now(); performance.mark('m1'); await settle(2); performance.mark('m2'); const measure = performance.measure('m', 'm1', 'm2'); check('performance', [measure.duration > 0, performance.getEntriesByType('mark').length, performance.now() > before, performance.timing.navigationStart > 0, performance.getEntriesByType('navigation').length, Math.abs(performance.timeOrigin + performance.now() - Date.now()) < 1000], [true, 2, true, true, 1, true]);
  const observed = new Promise(resolve => new PerformanceObserver(list => resolve(list.getEntries()[0].name)).observe({ entryTypes: ['mark'] })); performance.mark('m3'); check('PerformanceObserver', await observed, 'm3');
  check('crypto', [crypto.randomUUID().length, crypto.getRandomValues(new Uint8Array(4)).length], [36, 4]);
  check('canvas', [document.createElement('canvas').getContext('webgl'), typeof document.createElement('canvas').getContext('2d').measureText('a').width], [null, 'number']);
  check('css', [CSS.supports('display', 'grid'), CSS.supports('display: nope'), CSS.escape('1a')], [true, false, '\\31 a']);
  const sheet = new CSSStyleSheet(); sheet.replaceSync('#box { width: 77px !important }'); document.adoptedStyleSheets = [sheet]; const adopted = $('box').offsetWidth; document.adoptedStyleSheets = []; check('adopted sheet', [adopted, $('box').offsetWidth], [77, 200]);
  const address = location.href; history.pushState({ n: 1 }, '', '?q=1'); check('pushState', [history.state, location.search], [{ n: 1 }, '?q=1']); history.replaceState(null, '', address); check('replaceState', [history.state, location.href === address], [null, true]);
  localStorage.a = 'b'; check('storage object', [localStorage.a, 'a' in localStorage, Object.keys(localStorage).includes('a'), localStorage.length], ['b', true, true, 2]); localStorage.clear();
  const animation = $('box').animate([{ opacity: 0 }, { opacity: 1 }], 5); check('animate', [(await animation.finished) === animation, animation.playState], [true, 'finished']);
  check('visibility', [$('box').checkVisibility(), document.createElement('p').checkVisibility(), typeof window.Worker], [true, false, 'undefined']);
  let uncaught; window.addEventListener('error', event => { uncaught = event.message; event.preventDefault(); }, { once: true }); setTimeout(() => { throw new Error('later'); }); await settle(5); check('error event', uncaught, 'Uncaught Error: later');
  let rejected; window.addEventListener('unhandledrejection', event => { rejected = event.reason; event.preventDefault(); }, { once: true }); Promise.reject(5); await settle(5); check('unhandledrejection', rejected, 5);
  const image = new Image(), loaded = new Promise(resolve => { image.onload = () => resolve('load'); image.onerror = () => resolve('error'); }); image.src = '../images/plain.gif'; const early = image.complete; check('image', [early, await loaded, image.complete, image.naturalWidth > 0], [false, 'load', true, true]);
  const broken = new Image(), failed = new Promise(resolve => { broken.onerror = () => resolve('error'); }); broken.src = 'missing.png'; check('broken image', [await failed, broken.naturalWidth], ['error', 0]);
}
