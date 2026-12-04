/**
 * L1-L10: login.
 */
import { test, expect } from '@playwright/test';
import { TEXT, env, testUser } from '../helpers/env.js';
import { applySettings, restoreBaseline } from '../helpers/admin.js';
import { expectCaptchaError, expectLoggedIn, fillLogin, isLoggedIn, loginForm, logout, submitButton } from '../helpers/forms.js';
import { capturePost, recaptchaRequests, replaceField, stripField } from '../helpers/network.js';
import { POST_PATHS, contextUrl, siteUrl } from '../helpers/urls.js';

test.describe('login', () => {
	test.afterAll(restoreBaseline);

	test('L1 valid credentials log in with a token', async ({ page }) => {
		const scripts = recaptchaRequests(page);
		const posts = capturePost(page, POST_PATHS.login);
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
		expect(posts.bodies).toHaveLength(1);
		expect(posts.bodies[0].get('g-recaptcha-response') || '').not.toBe('');
		expect(scripts.filter((url) => url.includes('/recaptcha/api.js?render='))).toHaveLength(1);
	});

	test('L2 token removed from POST shows captcha error, then a normal retry works', async ({ page }) => {
		const stop = await stripField(page, POST_PATHS.login, 'g-recaptcha-response');
		await fillLogin(page, testUser());
		await expectCaptchaError(page);
		await expect(loginForm(page).locator('[name="username"]')).toHaveValue(testUser().username);
		await stop();
		await fillLogin(page, testUser(), { open: false });
		await expectLoggedIn(page);
	});

	test('L3 empty token shows captcha error', async ({ page }) => {
		await replaceField(page, POST_PATHS.login, 'g-recaptcha-response', '');
		await fillLogin(page, testUser());
		await expectCaptchaError(page);
	});

	test('L4 forged token shows captcha error', async ({ page }) => {
		await replaceField(page, POST_PATHS.login, 'g-recaptcha-response', 'forged-token');
		await fillLogin(page, testUser());
		await expectCaptchaError(page);
	});

	test('L5 replaying a used token shows captcha error', async ({ page }) => {
		const posts = capturePost(page, POST_PATHS.login);
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
		await logout(page);
		const response = await page.request.post(contextUrl('login', 'signIn'), {
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			data: posts.raw[0],
		});
		expect(await response.text()).toContain(TEXT.captchaError);
		expect(await isLoggedIn(page)).toBe(false);
	});

	test('L6 threshold 1 rejects correct credentials', async ({ page }) => {
		await applySettings({ scoreThreshold: '1' });
		try {
			await fillLogin(page, testUser());
			await expectCaptchaError(page);
		} finally {
			await restoreBaseline();
		}
	});

	test('L7 valid token with a wrong password shows the core login error', async ({ page }) => {
		await fillLogin(page, { ...testUser(), password: 'wrong-password' });
		await expect(page.getByText(TEXT.loginError).first()).toBeVisible();
		await expect(page.getByText(TEXT.captchaError)).toHaveCount(0);
	});

	test('L8 double click sends a single login POST', async ({ page }) => {
		const posts = capturePost(page, POST_PATHS.login);
		await page.goto(contextUrl('login'));
		const form = loginForm(page);
		await form.locator('[name="username"]').fill(testUser().username);
		await form.locator('[name="password"]').fill(testUser().password);
		const navigation = page.waitForNavigation({ waitUntil: 'load' });
		await submitButton(form).dblclick();
		await navigation;
		await expectLoggedIn(page);
		expect(posts.bodies).toHaveLength(1);
	});

	test('L9 a token made for another action is rejected', async ({ page }) => {
		await page.goto(contextUrl('login'));
		// Google's script loads when the visitor starts using the form.
		await loginForm(page).locator('[name="username"]').focus();
		await page.waitForFunction(() => typeof window.grecaptcha?.execute === 'function');
		const registerToken = await page.evaluate(
			(siteKey) => new Promise((resolve, reject) => {
				window.grecaptcha.ready(() => window.grecaptcha.execute(siteKey, { action: 'register' }).then(resolve, reject));
			}),
			env.siteKey
		);
		await replaceField(page, POST_PATHS.login, 'g-recaptcha-response', registerToken);
		await fillLogin(page, testUser(), { open: false });
		await expectCaptchaError(page);
	});

	test('L10 site-level login behaves the same', async ({ page }) => {
		const url = siteUrl('login');
		const stop = await stripField(page, POST_PATHS.login, 'g-recaptcha-response');
		await fillLogin(page, testUser(), { url });
		await expectCaptchaError(page);
		await stop();
		await fillLogin(page, testUser(), { url });
		await expectLoggedIn(page);
	});
});
