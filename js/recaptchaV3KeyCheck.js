/**
 * @file plugins/generic/recaptchaV3/js/recaptchaV3KeyCheck.js
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Key check in the settings form. Before each save, the browser asks Google
 * for a token with the site key typed in the form, and posts it with the
 * form. The server verifies the token with the typed secret key and refuses
 * to save keys that do not work.
 *
 * Google's script works only with the site key it was loaded for, and the
 * settings form can be opened and saved many times on one page. So each
 * check loads the script in a new hidden frame: a blank page of this site
 * (same origin, so Google sees this site's domain).
 */
(function () {
	'use strict';

	var TIMEOUT_MS = 15000;
	var POLL_MS = 100;
	var INVALID_SITE_KEY = 'invalid-site-key';
	var UNREACHABLE = 'unreachable';

	/**
	 * Get a token for siteKey in a fresh hidden frame.
	 *
	 * @param {Window} win
	 * @param {{frameUrl: string, apiUrl: string, action: string}} config
	 * @param {string} siteKey
	 * @param {function({token?: string, error?: string})} done called once
	 * @param {number} [timeoutMs]
	 */
	function getToken(win, config, siteKey, done, timeoutMs) {
		var doc = win.document;
		var finished = false;
		var frame = doc.createElement('iframe');
		frame.style.display = 'none';
		frame.setAttribute('aria-hidden', 'true');
		frame.setAttribute('tabindex', '-1');

		var timer = win.setTimeout(function () {
			finish({error: UNREACHABLE});
		}, timeoutMs || TIMEOUT_MS);

		function finish(result) {
			if (finished) {
				return;
			}
			finished = true;
			win.clearTimeout(timer);
			if (frame.parentNode) {
				frame.parentNode.removeChild(frame);
			}
			done(result);
		}

		function execute(grecaptchaApi) {
			grecaptchaApi.ready(function () {
				try {
					Promise.resolve(grecaptchaApi.execute(siteKey, {action: config.action})).then(function (token) {
						finish(typeof token === 'string' && token ? {token: token} : {error: INVALID_SITE_KEY});
					}, function () {
						finish({error: INVALID_SITE_KEY});
					});
				} catch (e) {
					// Google throws "Invalid site key or not loaded in api.js".
					finish({error: INVALID_SITE_KEY});
				}
			});
		}

		frame.onload = function () {
			var frameWindow = frame.contentWindow;
			var frameDocument = frame.contentDocument;
			var script = frameDocument.createElement('script');
			script.src = config.apiUrl + '?render=' + encodeURIComponent(siteKey);
			script.onerror = function () {
				finish({error: UNREACHABLE});
			};
			frameDocument.head.appendChild(script);

			(function poll() {
				if (finished) {
					return;
				}
				var grecaptchaApi = frameWindow.grecaptcha;
				if (grecaptchaApi && typeof grecaptchaApi.ready === 'function') {
					execute(grecaptchaApi);
				} else {
					win.setTimeout(poll, POLL_MS);
				}
			})();
		};
		frame.src = config.frameUrl;
		(doc.body || doc.documentElement).appendChild(frame);
	}

	/**
	 * Hold each submit of the settings form until the key check is done.
	 * Registered for the capture phase, so it runs before the form handler.
	 *
	 * @param {HTMLFormElement} form
	 * @param {{tokenField: string, errorField: string}} config
	 * @param {Window} win
	 * @param {function} [fetchToken] getToken, replaceable in tests
	 */
	function attach(form, config, win, fetchToken) {
		fetchToken = fetchToken || getToken;
		var checked = false;
		var checking = false;

		function field(name) {
			return form.querySelector('[name="' + name + '"]');
		}

		function resubmit() {
			// requestSubmit dispatches the submit event at once, so the flag covers only that event.
			checked = true;
			try {
				form.requestSubmit();
			} finally {
				checked = false;
			}
		}

		form.addEventListener('submit', function (event) {
			if (checked) {
				return;
			}
			var siteKey = String((field('siteKey') || {}).value || '').trim();
			if (!siteKey) {
				// The form's own check reports the empty site key.
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			if (checking) {
				return;
			}
			checking = true;
			field(config.tokenField).value = '';
			field(config.errorField).value = '';
			fetchToken(win, config, siteKey, function (result) {
				checking = false;
				field(config.tokenField).value = result.token || '';
				field(config.errorField).value = result.token ? '' : (result.error || UNREACHABLE);
				resubmit();
			});
		}, true);
	}

	var exported = {attach: attach, getToken: getToken};
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = exported;
	} else {
		window.pkpRecaptchaV3KeyCheck = exported;
	}
})();
