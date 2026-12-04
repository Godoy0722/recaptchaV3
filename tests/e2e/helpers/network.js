/**
 * Network helpers: tamper with form posts, watch and block reCAPTCHA traffic.
 */

const RECAPTCHA_HOSTS = /(recaptcha\.net|google\.com\/recaptcha|gstatic\.com\/recaptcha)/;

function matchesPost(request, urlPart) {
	return request.method() === 'POST' && request.url().includes(urlPart);
}

/**
 * Rewrite one field of every POST to urlPart. value null removes the field.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} urlPart
 * @param {string} field
 * @param {string|null|(() => string)} value a value, null, or a function returning the value
 * @return {Promise<() => Promise<void>>} call it to stop rewriting
 */
export async function replaceField(page, urlPart, field, value) {
	const matcher = (url) => url.href.includes(urlPart);
	const handler = async (route) => {
		const request = route.request();
		if (!matchesPost(request, urlPart)) {
			return route.continue();
		}
		const body = new URLSearchParams(request.postData() || '');
		const newValue = typeof value === 'function' ? value() : value;
		if (newValue === null) {
			body.delete(field);
		} else {
			body.set(field, newValue);
		}
		return route.continue({ postData: body.toString() });
	};
	await page.route(matcher, handler);
	return () => page.unroute(matcher, handler);
}

/** Remove a field from every POST to urlPart. */
export function stripField(page, urlPart, field) {
	return replaceField(page, urlPart, field, null);
}

/**
 * Record the body of every POST to urlPart.
 *
 * @return {{bodies: URLSearchParams[], raw: string[]}}
 */
export function capturePost(page, urlPart) {
	const captured = { bodies: [], raw: [] };
	page.on('request', (request) => {
		if (matchesPost(request, urlPart)) {
			captured.raw.push(request.postData() || '');
			captured.bodies.push(new URLSearchParams(request.postData() || ''));
		}
	});
	return captured;
}

/** Make every reCAPTCHA request fail, as an ad blocker or firewall would. */
export async function blockRecaptcha(page) {
	await page.route(RECAPTCHA_HOSTS, (route) => route.abort());
}

/**
 * Record the URL of every reCAPTCHA request the page makes.
 *
 * @return {string[]}
 */
export function recaptchaRequests(page) {
	const urls = [];
	page.on('request', (request) => {
		if (RECAPTCHA_HOSTS.test(request.url())) {
			urls.push(request.url());
		}
	});
	return urls;
}

/** Collect uncaught page errors. */
export function pageErrors(page) {
	const errors = [];
	page.on('pageerror', (error) => errors.push(error));
	return errors;
}

/**
 * Serve the site's pages with another site key in the plugin's config, as
 * if the saved key had stopped working (for example deleted in Google's
 * console). The server keeps verifying with the real secret.
 */
export async function useSiteKeyInBrowser(page, realKey, wrongKey) {
	await page.route((url) => url.pathname.includes('/index.php/'), async (route) => {
		if (route.request().resourceType() !== 'document') {
			return route.continue();
		}
		const response = await route.fetch();
		const body = (await response.text()).split(realKey).join(wrongKey);
		await route.fulfill({ response, body });
	});
}
