/**
 * @file plugins/generic/recaptchaV3/js/recaptchaV3.js
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Adds a reCAPTCHA v3 token to the login, registration and lost password
 * forms when they are submitted. Forms are found by the URL they post to, so
 * login forms in theme headers, footers and modals are covered too.
 *
 * Google's script is loaded when a visitor starts using one of these forms,
 * and the token is requested on submit, because tokens expire after two
 * minutes. If reCAPTCHA can't run, the form is still submitted, without a
 * token, and the server shows the captcha error.
 *
 * The configuration comes from window.pkpRecaptchaV3.
 */
(function () {
	'use strict';

	var TIMEOUT_MS = 15000;
	var POLL_MS = 100;

	/**
	 * Make two URLs comparable: no protocol, "&amp;" unescaped, no fragment,
	 * no trailing slash, lowercase host.
	 *
	 * @param {string} url
	 * @return {string}
	 */
	function normalizeUrl(url) {
		var normalized = String(url || '').trim().replace(/&amp;/g, '&');
		normalized = normalized.replace(/#.*$/, '');
		normalized = normalized.replace(/^[a-z][a-z0-9+.-]*:(?=\/\/)/i, '');
		normalized = normalized.replace(/^\/\/([^/?#]*)/, function (match, host) {
			return '//' + host.toLowerCase();
		});
		return normalized.replace(/\/+$/, '');
	}

	/**
	 * @param {string} formActionUrl absolute form action URL
	 * @param {{action: string, url: string}[]} forms protected forms
	 * @return {string|null} the reCAPTCHA action, or null when not protected
	 */
	function findProtectedAction(formActionUrl, forms) {
		var target = normalizeUrl(formActionUrl);
		if (!target) {
			return null;
		}
		for (var i = 0; i < (forms || []).length; i++) {
			if (normalizeUrl(forms[i].url) === target) {
				return forms[i].action;
			}
		}
		return null;
	}

	/**
	 * Submit the form without firing another submit event. The prototype
	 * method works even when a field named "submit" hides form.submit.
	 */
	function nativeSubmit(form, doc) {
		var win = doc && doc.defaultView;
		if (win && win.HTMLFormElement) {
			win.HTMLFormElement.prototype.submit.call(form);
		} else {
			form.submit();
		}
	}

	/**
	 * Request a token when the form is submitted, then submit it.
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} action reCAPTCHA action name
	 * @param {{siteKey: string, tokenField: string}} config
	 * @param {object|function} grecaptcha the grecaptcha object, or a function returning it at submit time
	 * @param {Document} doc
	 * @param {{loadApi?: function, apiFailed?: function, timeoutMs?: number, pollMs?: number}} [options]
	 *  loadApi is called on submit; apiFailed() true means Google's script could not load.
	 */
	function bindForm(form, action, config, grecaptcha, doc, options) {
		options = options || {};
		var timeoutMs = options.timeoutMs || TIMEOUT_MS;
		var pollMs = options.pollMs || POLL_MS;
		// Stays true until the page is left, so clicks while the server answers send nothing more.
		var pending = false;
		var win = doc && doc.defaultView;
		if (win && win.addEventListener) {
			// Back button: the browser may restore this page from its cache.
			win.addEventListener('pageshow', function () {
				pending = false;
			});
		}

		function getGrecaptcha() {
			return typeof grecaptcha === 'function' ? grecaptcha() : grecaptcha;
		}

		function apiFailed() {
			return !!(options.apiFailed && options.apiFailed());
		}

		function setToken(token) {
			var input = form.querySelector('input[name="' + config.tokenField + '"]');
			if (!input) {
				input = doc.createElement('input');
				input.type = 'hidden';
				input.name = config.tokenField;
				form.appendChild(input);
			}
			input.value = token;
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (pending) {
				return;
			}
			pending = true;
			if (options.loadApi) {
				options.loadApi();
			}

			var done = false;
			var timer = null;
			var poller = null;

			// Runs once: whichever comes first of token, failure or timeout.
			function finish(token) {
				if (done) {
					return;
				}
				done = true;
				clearTimeout(timer);
				clearTimeout(poller);
				if (typeof token === 'string' && token) {
					setToken(token);
				}
				nativeSubmit(form, doc);
			}

			function submitWithoutToken() {
				finish(null);
			}

			function requestToken(grecaptchaApi) {
				// The api.js loader defines a ready() that queues callbacks;
				// execute() exists only once Google's main script has loaded.
				try {
					grecaptchaApi.ready(function () {
						if (typeof grecaptchaApi.execute !== 'function') {
							submitWithoutToken();
							return;
						}
						try {
							Promise.resolve(grecaptchaApi.execute(config.siteKey, {action: action})).then(finish, submitWithoutToken);
						} catch (e) {
							submitWithoutToken();
						}
					});
				} catch (e) {
					submitWithoutToken();
				}
			}

			function waitForGrecaptcha() {
				var grecaptchaApi = getGrecaptcha();
				if (grecaptchaApi && typeof grecaptchaApi.ready === 'function') {
					requestToken(grecaptchaApi);
				} else if (apiFailed()) {
					submitWithoutToken();
				} else {
					poller = setTimeout(waitForGrecaptcha, pollMs);
				}
			}

			timer = setTimeout(submitWithoutToken, timeoutMs);
			waitForGrecaptcha();
		});
	}

	/**
	 * Resolve a form's action attribute to an absolute URL. The attribute is
	 * read directly because a field named "action" hides form.action.
	 */
	function formActionUrl(form, doc) {
		var action = form.getAttribute('action') || '';
		try {
			return new URL(action, doc.baseURI).href;
		} catch (e) {
			return action;
		}
	}

	/**
	 * Bind every protected form once the page is parsed. Google's script is
	 * added to the page the first time a protected form gets focus or is
	 * submitted.
	 *
	 * @param {Window} win
	 * @param {Document} doc
	 */
	function init(win, doc) {
		var config = win.pkpRecaptchaV3;
		if (!config || !config.forms || !config.forms.length) {
			return;
		}

		var api = {requested: false, failed: false};
		function loadApi() {
			if (api.requested || win.grecaptcha || !config.apiUrl) {
				return;
			}
			api.requested = true;
			var script = doc.createElement('script');
			script.src = config.apiUrl;
			script.async = true;
			script.onerror = function () {
				api.failed = true;
			};
			(doc.head || doc.documentElement).appendChild(script);
		}

		function bindAll() {
			var forms = doc.forms || [];
			for (var i = 0; i < forms.length; i++) {
				var action = findProtectedAction(formActionUrl(forms[i], doc), config.forms);
				if (action) {
					forms[i].addEventListener('focusin', loadApi);
					bindForm(forms[i], action, config, function () {
						return win.grecaptcha;
					}, doc, {
						loadApi: loadApi,
						apiFailed: function () {
							return api.failed;
						},
					});
				}
			}
		}
		if (doc.readyState === 'loading') {
			doc.addEventListener('DOMContentLoaded', bindAll);
		} else {
			bindAll();
		}
	}

	var exported = {normalizeUrl: normalizeUrl, findProtectedAction: findProtectedAction, bindForm: bindForm, init: init};
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = exported;
	} else {
		init(window, document);
	}
})();
