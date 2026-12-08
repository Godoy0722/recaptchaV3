/**
 * @file plugins/generic/recaptchaV3/tests/js/recaptchaV3.test.mjs
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Unit tests for js/recaptchaV3.js. Run with: node --test plugins/generic/recaptchaV3/tests/js/
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { normalizeUrl, findProtectedAction, bindForm, init } = require('../../js/recaptchaV3.js');

const BASE = 'https://j.test/index.php/liv';
const FORMS = [
	{ action: 'login', url: `${BASE}/login/signIn` },
	{ action: 'register', url: `${BASE}/user/register` },
	{ action: 'lost_password', url: `${BASE}/login/requestResetPassword` },
];
const API_URL = 'https://www.recaptcha.net/recaptcha/api.js?render=site-key';
const CONFIG = { siteKey: 'site-key', tokenField: 'g-recaptcha-response', forms: FORMS, apiUrl: API_URL };

/** Wait for real timers. */
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Let pending promise callbacks run. */
const flush = () => new Promise((resolve) => setImmediate(resolve));

function fakeInput(attrs = {}) {
	return { type: 'text', name: '', value: '', ...attrs };
}

/** A form with just the DOM members the script uses. */
function fakeForm(action, inputs = []) {
	const listeners = {};
	return {
		inputs,
		attrs: { action },
		getAttribute(name) {
			return this.attrs[name] ?? null;
		},
		addEventListener(type, fn) {
			(listeners[type] ||= []).push(fn);
		},
		querySelector(selector) {
			const match = /^input\[name="(.+)"\]$/.exec(selector);
			return (match && this.inputs.find((i) => i.name === match[1])) || null;
		},
		appendChild(node) {
			this.inputs.push(node);
			return node;
		},
		fire(type) {
			(listeners[type] || []).forEach((fn) => fn({ type }));
		},
		/** Dispatch a submit event; returns the event so tests can check preventDefault. */
		fireSubmit() {
			const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
			(listeners.submit || []).forEach((fn) => fn(event));
			return event;
		},
	};
}

/** A document whose native HTMLFormElement.prototype.submit is a spy. */
function fakeDoc(forms = []) {
	const submitted = [];
	const listeners = {};
	const doc = {
		forms,
		baseURI: `${BASE}/login`,
		readyState: 'loading',
		submitted,
		scripts: [],
		createElement: (tag) => (tag === 'script' ? { tagName: 'SCRIPT' } : fakeInput()),
		head: {
			appendChild(node) {
				doc.scripts.push(node);
				return node;
			},
		},
		addEventListener(type, fn) {
			(listeners[type] ||= []).push(fn);
		},
		fire(type) {
			(listeners[type] || []).forEach((fn) => fn());
		},
		defaultView: {
			listeners: {},
			addEventListener(type, fn) {
				(this.listeners[type] ||= []).push(fn);
			},
			fire(type, event = {}) {
				(this.listeners[type] || []).forEach((fn) => fn({ type, ...event }));
			},
			HTMLFormElement: {
				prototype: {
					submit() {
						submitted.push(this);
					},
				},
			},
		},
	};
	return doc;
}

function fakeGrecaptcha({ token = 'tok', reject = false } = {}) {
	const calls = [];
	let release;
	const gate = new Promise((resolve) => (release = resolve));
	return {
		calls,
		release,
		ready(cb) {
			cb();
		},
		execute(siteKey, options) {
			calls.push([siteKey, options]);
			return gate.then(() => (reject ? Promise.reject(new Error('blocked')) : token));
		},
	};
}

test('normalizeUrl ignores protocol', () => {
	assert.equal(normalizeUrl('http://j.test/index.php/a/login/signIn'), normalizeUrl('https://j.test/index.php/a/login/signIn'));
});

test('normalizeUrl unescapes &amp; and drops trailing slash and fragment', () => {
	assert.equal(
		normalizeUrl('https://j.test/index.php?page=login&amp;op=signIn/#x'),
		normalizeUrl('https://j.test/index.php?page=login&op=signIn')
	);
});

test('normalizeUrl lowercases the host only', () => {
	assert.equal(normalizeUrl('https://J.TEST/Index.php/Liv'), normalizeUrl('https://j.test/Index.php/Liv'));
	assert.notEqual(normalizeUrl('https://j.test/index.php/liv'), normalizeUrl('https://j.test/index.php/LIV'));
});

test('findProtectedAction matches by action URL regardless of form id', () => {
	assert.equal(findProtectedAction(`${BASE}/login/signIn`, FORMS), 'login');
	assert.equal(findProtectedAction(`http://j.test/index.php/liv/user/register/`, FORMS), 'register');
});

for (const [app, param] of [['OJS', 'journal'], ['OMP', 'press'], ['OPS', 'server']]) {
	test(`findProtectedAction matches path-info-disabled URLs (${app})`, () => {
		const url = `https://j.test/index.php?${param}=c&page=login&op=signIn`;
		const forms = [{ action: 'login', url: url.replace(/&/g, '&amp;') }];
		assert.equal(findProtectedAction(url, forms), 'login');
	});
}

test('findProtectedAction returns null for unrelated forms', () => {
	assert.equal(findProtectedAction(`${BASE}/search/search`, FORMS), null);
	assert.equal(findProtectedAction('', FORMS), null);
});

test('findProtectedAction does not prefix-match', () => {
	assert.equal(findProtectedAction(`${BASE}/login/signInAsUser`, FORMS), null);
});

test('does not call execute before submit', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, fakeDoc());
	assert.equal(g.calls.length, 0);
	form.fireSubmit();
	assert.equal(g.calls.length, 1);
});

test('execute receives site key and action', () => {
	const form = fakeForm(`${BASE}/login/requestResetPassword`);
	const g = fakeGrecaptcha();
	bindForm(form, 'lost_password', CONFIG, g, fakeDoc());
	form.fireSubmit();
	assert.deepEqual(g.calls[0], ['site-key', { action: 'lost_password' }]);
});

test('creates hidden token input once and submits', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, doc);
	const event = form.fireSubmit();
	assert.equal(event.defaultPrevented, true);
	g.release();
	await flush();
	const tokens = form.inputs.filter((i) => i.name === 'g-recaptcha-response');
	assert.equal(tokens.length, 1);
	assert.equal(tokens[0].value, 'tok');
	assert.equal(tokens[0].type, 'hidden');
	assert.deepEqual(doc.submitted, [form]);
});

test('reuses existing token input', async () => {
	const existing = fakeInput({ type: 'hidden', name: 'g-recaptcha-response', value: 'old' });
	const form = fakeForm(`${BASE}/login/signIn`, [existing]);
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, fakeDoc());
	form.fireSubmit();
	g.release();
	await flush();
	assert.equal(form.inputs.length, 1);
	assert.equal(existing.value, 'tok');
});

test('a click while the server is still answering sends nothing more', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	g.release();
	await flush();
	assert.deepEqual(doc.submitted, [form]);

	const again = form.fireSubmit();
	await flush();
	assert.equal(again.defaultPrevented, true);
	assert.equal(g.calls.length, 1);
	assert.equal(doc.submitted.length, 1);
});

test('the form works again when the visitor comes back with the back button', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	g.release();
	await flush();

	doc.defaultView.fire('pageshow', { persisted: true });
	form.fireSubmit();
	await flush();
	assert.equal(g.calls.length, 2);
	assert.equal(doc.submitted.length, 2);
});

test('double click triggers a single execute', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	const second = form.fireSubmit();
	assert.equal(second.defaultPrevented, true);
	assert.equal(g.calls.length, 1);
	g.release();
	await flush();
	assert.equal(doc.submitted.length, 1);
});

test('submits without token at once when the reCAPTCHA script failed to load', () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	bindForm(form, 'login', CONFIG, undefined, doc, { apiFailed: () => true });
	assert.doesNotThrow(() => form.fireSubmit());
	assert.deepEqual(doc.submitted, [form]);
});

test('submits without token after the timeout when grecaptcha never appears', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	bindForm(form, 'login', CONFIG, () => undefined, doc, { timeoutMs: 30, pollMs: 5 });
	form.fireSubmit();
	assert.deepEqual(doc.submitted, []);
	await sleep(60);
	assert.deepEqual(doc.submitted, [form]);
});

test('waits for grecaptcha that appears after submit', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	let g;
	bindForm(form, 'login', CONFIG, () => g, doc, { timeoutMs: 1000, pollMs: 5 });
	form.fireSubmit();
	g = fakeGrecaptcha();
	await sleep(20);
	assert.equal(g.calls.length, 1);
	g.release();
	await flush();
	assert.equal(form.inputs[0].value, 'tok');
	assert.deepEqual(doc.submitted, [form]);
});

test('uses the ready-only loader stub until execute exists', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const queued = [];
	// What api.js?render= defines before the release script has loaded.
	const g = { ready: (cb) => queued.push(cb) };
	bindForm(form, 'login', CONFIG, g, doc, { timeoutMs: 1000, pollMs: 5 });
	form.fireSubmit();
	assert.equal(queued.length, 1);
	g.execute = () => Promise.resolve('late-tok');
	queued.forEach((cb) => cb());
	await flush();
	assert.equal(form.inputs[0].value, 'late-tok');
	assert.deepEqual(doc.submitted, [form]);
});

test('ready that never fires submits once after the timeout, a late token is ignored', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const queued = [];
	const g = { ready: (cb) => queued.push(cb), execute: () => Promise.resolve('late') };
	bindForm(form, 'login', CONFIG, g, doc, { timeoutMs: 20, pollMs: 5 });
	form.fireSubmit();
	await sleep(50);
	assert.deepEqual(doc.submitted, [form]);
	queued.forEach((cb) => cb());
	await flush();
	assert.deepEqual(doc.submitted, [form]);
	assert.equal(form.inputs.length, 0);
});

test('submit asks for the reCAPTCHA script', () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	let asked = 0;
	bindForm(form, 'login', CONFIG, fakeGrecaptcha(), fakeDoc(), { loadApi: () => asked++ });
	form.fireSubmit();
	assert.equal(asked, 1);
});

test('init loads api.js lazily, once, on focus of a protected form', () => {
	const login = fakeForm(`${BASE}/login/signIn`);
	const search = fakeForm(`${BASE}/search/search`);
	const doc = fakeDoc([login, search]);
	doc.readyState = 'complete';
	init({ pkpRecaptchaV3: CONFIG }, doc);
	assert.equal(doc.scripts.length, 0, 'not loaded on page view');
	search.fire('focusin');
	assert.equal(doc.scripts.length, 0, 'unrelated form');
	login.fire('focusin');
	login.fire('focusin');
	assert.equal(doc.scripts.length, 1);
	assert.equal(doc.scripts[0].src, API_URL);
	assert.equal(doc.scripts[0].async, true);
});

test('init does not load api.js when the page has no protected form', () => {
	const doc = fakeDoc([fakeForm(`${BASE}/search/search`)]);
	doc.readyState = 'complete';
	init({ pkpRecaptchaV3: CONFIG }, doc);
	assert.equal(doc.scripts.length, 0);
});

test('submits without token when execute rejects', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = fakeGrecaptcha({ reject: true });
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	g.release();
	await flush();
	assert.deepEqual(doc.submitted, [form]);
});

test('submits without token when execute throws', () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc();
	const g = { ready: (cb) => cb(), execute: () => { throw new Error('bad site key'); } };
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	assert.deepEqual(doc.submitted, [form]);
});

test('looks grecaptcha up at submit time when given a getter', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	let g;
	bindForm(form, 'login', CONFIG, () => g, fakeDoc());
	g = fakeGrecaptcha();
	form.fireSubmit();
	assert.equal(g.calls.length, 1);
});

test('submits when a field named submit shadows form.submit', async () => {
	const form = fakeForm(`${BASE}/login/signIn`);
	form.submit = fakeInput({ name: 'submit' });
	const doc = fakeDoc();
	const g = fakeGrecaptcha();
	bindForm(form, 'login', CONFIG, g, doc);
	form.fireSubmit();
	g.release();
	await flush();
	assert.deepEqual(doc.submitted, [form]);
});

test('init binds only protected forms after DOMContentLoaded', () => {
	const login = fakeForm(`${BASE}/login/signIn`);
	const search = fakeForm(`${BASE}/search/search`);
	const doc = fakeDoc([login, search]);
	const g = fakeGrecaptcha();
	init({ pkpRecaptchaV3: CONFIG, grecaptcha: g }, doc);
	login.fireSubmit();
	assert.equal(g.calls.length, 0, 'not bound before DOMContentLoaded');
	doc.fire('DOMContentLoaded');
	search.fireSubmit();
	assert.equal(g.calls.length, 0);
	login.fireSubmit();
	assert.equal(g.calls.length, 1);
});

test('init resolves relative form actions against the page URL', () => {
	const login = fakeForm('/index.php/liv/login/signIn');
	const doc = fakeDoc([login]);
	const g = fakeGrecaptcha();
	init({ pkpRecaptchaV3: CONFIG, grecaptcha: g }, doc);
	doc.fire('DOMContentLoaded');
	login.fireSubmit();
	assert.equal(g.calls.length, 1);
});

test('init does nothing without config', () => {
	const doc = fakeDoc([fakeForm(`${BASE}/login/signIn`)]);
	assert.doesNotThrow(() => init({}, doc));
	assert.doesNotThrow(() => doc.fire('DOMContentLoaded'));
});

test('init binds at once when the page is already parsed', () => {
	const login = fakeForm(`${BASE}/login/signIn`);
	const doc = fakeDoc([login]);
	doc.readyState = 'complete';
	const g = fakeGrecaptcha();
	init({ pkpRecaptchaV3: CONFIG, grecaptcha: g }, doc);
	login.fireSubmit();
	assert.equal(g.calls.length, 1);
});
