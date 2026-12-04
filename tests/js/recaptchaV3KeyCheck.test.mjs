/**
 * @file plugins/generic/recaptchaV3/tests/js/recaptchaV3KeyCheck.test.mjs
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Unit tests for js/recaptchaV3KeyCheck.js (the key check in the settings form).
 * Run with: node --test 'plugins/generic/recaptchaV3/tests/js/*.test.mjs'
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { attach, getToken } = require('../../js/recaptchaV3KeyCheck.js');

const CONFIG = {
	frameUrl: '/plugins/generic/recaptchaV3/js/keyCheckFrame.html',
	apiUrl: 'https://www.recaptcha.net/recaptcha/api.js',
	action: 'admin_settings',
	tokenField: 'keyCheckToken',
	errorField: 'keyCheckError',
};

const flush = () => new Promise((resolve) => setImmediate(resolve));
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** The settings form: site key and the two hidden fields; requestSubmit re-dispatches submit. */
function fakeForm(siteKey = 'site-key') {
	const listeners = [];
	const fields = {
		siteKey: { value: siteKey },
		keyCheckToken: { value: 'stale' },
		keyCheckError: { value: 'stale' },
	};
	const form = {
		fields,
		events: [],
		addEventListener(type, fn, capture) {
			assert.equal(type, 'submit');
			assert.equal(capture, true, 'registered for the capture phase, before the form handler');
			listeners.push(fn);
		},
		querySelector(selector) {
			const match = /^\[name="(.+)"\]$/.exec(selector);
			return (match && fields[match[1]]) || null;
		},
		fireSubmit() {
			const event = {
				defaultPrevented: false,
				stopped: false,
				preventDefault() {
					this.defaultPrevented = true;
				},
				stopImmediatePropagation() {
					this.stopped = true;
				},
			};
			form.events.push(event);
			listeners.forEach((fn) => fn(event));
			return event;
		},
		requestSubmit() {
			form.fireSubmit();
		},
	};
	return form;
}

/** A fetchToken stub; call release(result) to answer. */
function fakeFetch() {
	const calls = [];
	const fetch = (win, config, siteKey, done) => calls.push({ siteKey, done });
	return { calls, fetch, release: (result, i = 0) => calls[i].done(result) };
}

test('submit is held until Google answers, then sent with the token', () => {
	const form = fakeForm();
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	const first = form.fireSubmit();
	assert.equal(first.defaultPrevented, true);
	assert.equal(first.stopped, true, 'the form handler does not see the held submit');
	assert.equal(fetchStub.calls.length, 1);
	assert.equal(fetchStub.calls[0].siteKey, 'site-key');
	assert.equal(form.fields.keyCheckToken.value, '', 'stale token cleared');

	fetchStub.release({ token: 'tok' });
	const resent = form.events[1];
	assert.equal(resent.defaultPrevented, false);
	assert.equal(resent.stopped, false);
	assert.equal(form.fields.keyCheckToken.value, 'tok');
	assert.equal(form.fields.keyCheckError.value, '');
});

test('a problem in the browser is posted instead of a token', () => {
	const form = fakeForm();
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	form.fireSubmit();
	fetchStub.release({ error: 'invalid-site-key' });
	assert.equal(form.fields.keyCheckToken.value, '');
	assert.equal(form.fields.keyCheckError.value, 'invalid-site-key');
	assert.equal(form.events.length, 2);
});

test('the typed site key is trimmed', () => {
	const form = fakeForm('  key-2  ');
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	form.fireSubmit();
	assert.equal(fetchStub.calls[0].siteKey, 'key-2');
});

test('every save is checked again, also after a rejected save', () => {
	const form = fakeForm();
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	form.fireSubmit();
	fetchStub.release({ token: 'tok' });
	form.fields.siteKey.value = 'other-key';
	const again = form.fireSubmit();
	assert.equal(again.defaultPrevented, true);
	assert.equal(fetchStub.calls.length, 2);
	assert.equal(fetchStub.calls[1].siteKey, 'other-key');
});

test('clicks while checking do not start a second check', () => {
	const form = fakeForm();
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	form.fireSubmit();
	const second = form.fireSubmit();
	assert.equal(second.defaultPrevented, true);
	assert.equal(fetchStub.calls.length, 1);
});

test('an empty site key is left to the form checks', () => {
	const form = fakeForm('   ');
	const fetchStub = fakeFetch();
	attach(form, CONFIG, {}, fetchStub.fetch);
	const event = form.fireSubmit();
	assert.equal(event.defaultPrevented, false);
	assert.equal(fetchStub.calls.length, 0);
});

//
// getToken: a fresh hidden frame per check
//
/** A window whose document creates a frame; the frame's window gets grecaptcha when its script is added. */
function fakeWindow({ grecaptcha = null, scriptFails = false } = {}) {
	const frameWindow = {};
	const frameDocument = {
		createElement: () => ({}),
		head: {
			appendChild(script) {
				frameDocument.script = script;
				if (scriptFails) {
					setImmediate(() => script.onerror());
				} else if (grecaptcha) {
					frameWindow.grecaptcha = grecaptcha;
				}
			},
		},
	};
	const win = {
		frames: [],
		setTimeout,
		clearTimeout,
		document: {
			createElement(tag) {
				assert.equal(tag, 'iframe');
				const frame = {
					style: {},
					setAttribute() {},
					contentWindow: frameWindow,
					contentDocument: frameDocument,
					parentNode: null,
				};
				win.frames.push(frame);
				return frame;
			},
			body: {
				appendChild(frame) {
					frame.parentNode = win.document.body;
					assert.equal(frame.src, CONFIG.frameUrl);
					setImmediate(() => frame.onload());
				},
				removeChild(frame) {
					frame.parentNode = null;
				},
			},
		},
	};
	return { win, frameDocument };
}

function grecaptchaStub(execute) {
	return { ready: (cb) => cb(), execute };
}

const tokenFor = (win, siteKey, timeoutMs) => new Promise((resolve) => getToken(win, CONFIG, siteKey, resolve, timeoutMs));

test('getToken loads Google with the typed key in a frame and returns the token', async () => {
	const calls = [];
	const { win, frameDocument } = fakeWindow({ grecaptcha: grecaptchaStub((key, options) => {
		calls.push([key, options]);
		return Promise.resolve('tok');
	}) });
	const result = await tokenFor(win, 'k/1');
	assert.deepEqual(result, { token: 'tok' });
	assert.equal(frameDocument.script.src, `${CONFIG.apiUrl}?render=k%2F1`);
	assert.deepEqual(calls, [['k/1', { action: 'admin_settings' }]]);
	assert.equal(win.frames[0].parentNode, null, 'frame removed');
});

test('getToken reports a site key Google refuses', async () => {
	const { win } = fakeWindow({ grecaptcha: grecaptchaStub(() => {
		throw new Error('Invalid site key or not loaded in api.js');
	}) });
	assert.deepEqual(await tokenFor(win, 'bad'), { error: 'invalid-site-key' });
});

test('getToken reports Google unreachable when the script cannot load', async () => {
	const { win } = fakeWindow({ scriptFails: true });
	assert.deepEqual(await tokenFor(win, 'k'), { error: 'unreachable' });
	assert.equal(win.frames[0].parentNode, null);
});

test('getToken gives up after the timeout', async () => {
	const { win } = fakeWindow();
	const started = Date.now();
	assert.deepEqual(await tokenFor(win, 'k', 50), { error: 'unreachable' });
	assert.ok(Date.now() - started < 1000);
	await sleep(20);
	await flush();
});
