'use strict';
// Browser behavior fixtures, using only Node's standard library and no network.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/assets/js/csrf-cache.js'), 'utf8');
let checks = 0;
function check(ok, label) { assert.ok(ok, label); checks++; }
const tick = () => new Promise(resolve => setImmediate(resolve));

function browser({ ajax = false, fallback = false } = {}) {
  const forms = [], metas = [], listeners = [], requests = [], delivered = [], native = [];
  class Element {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.children = []; this.attributes = {}; this.name = ''; this.value = ''; }
    setAttribute(name, value) { this.attributes[name] = value; if (name === 'name') this.name = value; }
    appendChild(child) { child.parent = this; this.children.push(child); return child; }
    remove() { if (this.parent) this.parent.children = this.parent.children.filter(child => child !== this); }
    querySelectorAll(selector) {
      const names = [...selector.matchAll(/name="([^"]+)"/g)].map(match => match[1]);
      return this.children.filter(child => child.tagName === 'INPUT' && names.includes(child.name));
    }
    querySelector(selector) {
      if (selector === '[data-md-csrf-error]') return this.children.find(child => Object.hasOwn(child.attributes, 'data-md-csrf-error')) || null;
      return this.querySelectorAll(selector)[0] || null;
    }
  }
  class Event {
    constructor(type, options = {}) { this.type = type; Object.assign(this, options); this.defaultPrevented = false; this.stopped = false; }
    preventDefault() { this.defaultPrevented = true; }
    stopImmediatePropagation() { this.stopped = true; }
  }
  function values(form) { return Object.fromEntries(form.children.filter(child => child.tagName === 'INPUT').map(child => [child.name, child.value])); }
  function fire(form, submitter, supplied = null, dispatchOnly = false) {
    const event = supplied || new Event('submit', { bubbles: true, cancelable: true });
    event.target = form;
    if (!supplied) event.submitter = submitter;
    for (const listener of listeners) { if (!event.stopped) listener(event); }
    if (!event.stopped) {
      delivered.push({ form, submitter: event.submitter, data: values(form) });
      if (ajax) event.preventDefault();
    }
    if (!dispatchOnly && !event.defaultPrevented) native.push({ form, data: values(form), submitter: event.submitter });
    return event;
  }
  class Form extends Element {
    constructor(names, method = 'post') {
      super('form'); this.method = method;
      for (const name of names) { const input = new Element('input'); input.name = name; this.appendChild(input); }
      forms.push(this);
    }
    requestSubmit(submitter) { fire(this, submitter); }
    dispatchEvent(event) { return !fire(this, null, event, true).defaultPrevented; }
    submit() { native.push({ form: this, data: values(this) }); }
  }
  if (fallback) delete Form.prototype.requestSubmit;
  const document = {
    head: { appendChild(meta) { metas.push(meta); return meta; } },
    createElement(tag) { return new Element(tag); },
    querySelector(selector) { return selector === 'meta[name="csrf-token"]' ? (metas[0] || null) : null; },
    querySelectorAll(selector) { return forms.flatMap(form => form.querySelectorAll(selector)); },
    addEventListener(type, callback, capture) { assert.equal(type, 'submit'); assert.equal(capture, true); listeners.push(callback); }
  };
  const context = vm.createContext({ document, window: {}, HTMLFormElement: Form, Event, WeakSet, Promise, Object, String, Error,
    fetch(url, options) { return new Promise((resolve, reject) => requests.push({ url, options, resolve, reject })); }
  });
  return { Form, forms, metas, requests, delivered, native, fire,
    run() { vm.runInContext(source, context); },
    succeed(index, token = 'fresh-token', ft = 'signed-time') { requests[index].resolve({ ok: true, json: async () => ({ token, ft }) }); }
  };
}

(async () => {
  const b = browser();
  const form = new b.Form(['_csrf', '_token', '_csrf_token', '_ft', 'name']);
  form.querySelector('input[name="name"]').value = 'Ana';
  const button = { name: 'operation', value: 'save', form };
  b.run();
  check(b.requests.length === 1 && b.requests[0].url === '/csrf-token', 'refresh starts immediately');
  check(b.requests[0].options.credentials === 'same-origin' && b.requests[0].options.cache === 'no-store', 'refresh uses same-origin credentials and no-store');
  b.fire(form, button); b.fire(form, button);
  check(b.delivered.length === 0 && b.native.length === 0, 'early submissions stop before AJAX/native handlers');
  check(b.requests.length === 1, 'rapid submits share one refresh');
  b.succeed(0); await tick();
  check(b.delivered.length === 1 && b.native.length === 1, 'pending form is submitted exactly once');
  check(b.delivered[0].submitter === button, 'original submitter preserved');
  check(['_csrf', '_token', '_csrf_token'].every(name => b.delivered[0].data[name] === 'fresh-token'), 'all three token field names refreshed');
  check(b.delivered[0].data._ft === 'signed-time', 'form time token refreshed');
  check(b.delivered[0].data.name === 'Ana', 'user data preserved');
  check(b.metas[0].attributes.content === 'fresh-token', 'CSRF meta created and populated');
  b.fire(form, button);
  check(b.delivered.length === 2 && b.requests.length === 1, 'ready form proceeds without replay or duplicate fetch');
  const dynamic = new b.Form(['_token']); b.fire(dynamic, null);
  check(b.delivered[2].data._token === 'fresh-token', 'forms added later receive token at submission');

  const a = browser({ ajax: true }); const ajaxForm = new a.Form(['_token']); a.run(); a.fire(ajaxForm, button); a.succeed(0); await tick();
  check(a.delivered.length === 1 && a.native.length === 0, 'AJAX sees one complete event and retains cancellation');

  const f = browser(); const failureForm = new f.Form(['_csrf']); f.run();
  f.requests[0].reject(new Error('offline')); await tick();
  check(!failureForm.querySelector('[data-md-csrf-error]'), 'background failure does not show premature form error');
  f.fire(failureForm, null);
  check(f.requests.length === 2, 'submit retries failed background request');
  f.requests[1].reject(new Error('offline')); await tick();
  const message = failureForm.querySelector('[data-md-csrf-error]');
  check(message && message.attributes.role === 'alert' && message.textContent.includes('Inténtalo'), 'failure displays concise accessible retry message');
  check(f.delivered.length === 0 && f.native.length === 0, 'failed refresh never submits incomplete form');
  f.fire(failureForm, null); f.succeed(2, 'retry-token'); await tick();
  check(f.delivered.length === 1 && f.delivered[0].data._csrf === 'retry-token', 'next submit succeeds after network recovery');
  check(!failureForm.querySelector('[data-md-csrf-error]'), 'successful retry removes error');

  const g = browser(); const getForm = new g.Form(['_csrf'], 'get'); g.run(); g.fire(getForm, null);
  check(g.delivered.length === 1 && g.native.length === 1, 'GET forms are not delayed');
  g.succeed(0); await tick();

  const legacy = browser({ fallback: true }); const oldForm = new legacy.Form(['_token', 'email']);
  oldForm.querySelector('input[name="email"]').value = 'person@example.com';
  legacy.run(); legacy.fire(oldForm, button); legacy.succeed(0); await tick();
  check(legacy.delivered.length === 1 && legacy.native.length === 1, 'fallback delivers one event and native submission');
  check(legacy.native[0].data.operation === 'save' && legacy.native[0].data.email === 'person@example.com', 'fallback preserves submitter name/value and user data');
  check(!oldForm.querySelector('input[name="operation"]'), 'fallback removes temporary button field');
  const legacyAjax = browser({ fallback: true, ajax: true }); const legacyAjaxForm = new legacyAjax.Form(['_csrf']);
  legacyAjax.run(); legacyAjax.fire(legacyAjaxForm, button); legacyAjax.succeed(0); await tick();
  check(legacyAjax.delivered.length === 1 && legacyAjax.native.length === 0, 'fallback respects AJAX preventDefault');

  const festival = fs.readFileSync(require('node:path').join(__dirname, '../../themes/default/views/festivals/single.blade.php'), 'utf8');
  check(festival.includes('_token: csrf.token') && !festival.includes("_token: '{{ csrf_token() }}'"), 'festival claim no longer embeds a session token literal');
  const start = festival.indexOf("return fetch('/csrf-token'");
  const finish = festival.indexOf('.then(res => res.json())', start);
  const claim = new Function('fetch', 'URLSearchParams', 'name', 'email', 'role', 'details', festival.slice(start, finish));
  const claimRequests = []; let resolveClaimToken;
  const claimPromise = claim((url, options) => {
    claimRequests.push({ url, options });
    if (url === '/csrf-token') return new Promise(resolve => { resolveClaimToken = resolve; });
    return Promise.resolve({ ok: true });
  }, URLSearchParams, 'Ana', 'ana@example.com', 'Director', 'Representante');
  check(claimRequests.length === 1 && claimRequests[0].url === '/csrf-token', 'festival claim waits for token before POST');
  resolveClaimToken({ ok: true, json: async () => ({ token: 'festival-current-session' }) });
  await claimPromise;
  check(claimRequests.length === 2 && claimRequests[1].options.body.get('_token') === 'festival-current-session', 'festival POST uses fetched visitor token');
  check(claimRequests[1].options.body.get('user_email') === 'ana@example.com', 'festival POST preserves submitted claim fields');
  console.log(`PASS ${checks} cached CSRF browser checks`);
})().catch(error => { console.error(error); process.exitCode = 1; });
