/**
 * X1-X6: failures, toggles and pages that must not load reCAPTCHA.
 */
import { test, expect } from '@playwright/test';
import { TEXT, USER_AGENT, testUser } from '../helpers/env.js';
import { applySettings, restoreBaseline, savePluginSettings, setPluginEnabled } from '../helpers/admin.js';
import {
	expectCaptchaError, expectLoggedIn, fillLogin, fillLostPassword, fillRegistration,
	loginForm, lostPasswordForm, newUserData, registerForm, submitButton,
} from '../helpers/forms.js';
import { blockRecaptcha, capturePost, pageErrors, recaptchaRequests, stripField } from '../helpers/network.js';
import { contentIndexUrl, contextUrl } from '../helpers/urls.js';
import { FORMS } from '../helpers/public-forms.js';

test.describe('resilience', () => {
	test.afterEach(restoreBaseline);

	for (const [name, form] of Object.entries(FORMS)) {
		test(`X1 ${name}: reCAPTCHA blocked still submits and shows the captcha error`, async ({ page }) => {
			const errors = pageErrors(page);
			const posts = capturePost(page, form.path);
			await blockRecaptcha(page);
			await form.submit(page);
			await expect(page.getByText(TEXT.captchaError).first()).toBeVisible();
			expect(posts.bodies.length, 'first submit sent').toBe(1);

			// Not stuck: the visitor can submit again from the error page.
			await expect(submitButton(form.form(page))).toBeEnabled();
			await form.submit(page, { open: false });
			await expect(page.getByText(TEXT.captchaError).first()).toBeVisible();
			expect(posts.bodies.length, 'second submit sent').toBe(2);
			expect(errors.map(String)).toEqual([]);
		});
	}

	test('X2 a wrong secret is refused when saved; the saved keys keep working', async ({ page }) => {
		const result = await savePluginSettings({ secretKey: 'wrong-secret' });
		expect(result.ok, 'wrong secret saved').toBe(false);
		expect(result.html).toContain(TEXT.keyCheckSecret);
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
	});

	test('X3 hostname check passes on a URL with a port', async ({ page }) => {
		await applySettings({ enforceHostname: true });
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
	});

	for (const [name, form] of Object.entries(FORMS)) {
		test(`X4 ${name} off: no reCAPTCHA there, the other forms still need a token`, async ({ page }) => {
			await applySettings({ [form.setting]: false });
			const scripts = recaptchaRequests(page);
			await stripField(page, form.path, 'g-recaptcha-response');
			await form.submit(page);
			await form.expectSuccess(page);
			expect(scripts, `reCAPTCHA requests on ${name}`).toEqual([]);

			for (const [otherName, other] of Object.entries(FORMS)) {
				if (otherName === name) {
					continue;
				}
				const context = await page.context().browser().newContext({ userAgent: USER_AGENT });
				const otherPage = await context.newPage();
				await stripField(otherPage, other.path, 'g-recaptcha-response');
				await other.submit(otherPage);
				await expect(otherPage.getByText(TEXT.captchaError).first(), otherName).toBeVisible();
				await context.close();
			}
		});
	}

	test('X5 plugin disabled: no reCAPTCHA and login works', async ({ page }) => {
		await setPluginEnabled(false);
		try {
			const scripts = recaptchaRequests(page);
			for (const form of Object.values(FORMS)) {
				await page.goto(form.url());
			}
			expect(scripts).toEqual([]);
			await fillLogin(page, testUser());
			await expectLoggedIn(page);
		} finally {
			await setPluginEnabled(true);
		}
	});

	test('X6 other pages do not load reCAPTCHA', async ({ page }) => {
		const scripts = recaptchaRequests(page);
		await page.goto(contextUrl());
		await page.goto(contentIndexUrl());
		expect(scripts).toEqual([]);
	});
});
