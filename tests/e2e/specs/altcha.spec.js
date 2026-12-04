/**
 * A1-A4 (3.5 only): ALTCHA and reCAPTCHA v3 together. A person turns ALTCHA
 * on in config.inc.php before the run and sets ALTCHA_ENABLED=1.
 */
import { test, expect } from '@playwright/test';
import { TEXT, env, testUser } from '../helpers/env.js';
import { expectLoggedIn, fillLogin, fillLostPassword, loginForm } from '../helpers/forms.js';
import { stripField } from '../helpers/network.js';
import { POST_PATHS, contextUrl } from '../helpers/urls.js';

/** Solve the ALTCHA proof of work by ticking its checkbox, and wait for the solution. */
async function solveAltcha(page) {
	const widget = page.locator('altcha-widget').first();
	await expect(widget).toBeVisible();
	await widget.locator('input[type="checkbox"]').check();
	await expect(page.locator('input[name="altcha"]').first()).toHaveValue(/.+/, { timeout: 30_000 });
}

test.describe('altcha', () => {
	test.skip(!env.altchaEnabled, 'PKP 3.5 only: turn ALTCHA on in config.inc.php yourself, then run with ALTCHA_ENABLED=1.');

	test('A1 valid ALTCHA and token log in', async ({ page }) => {
		await page.goto(contextUrl('login'));
		await solveAltcha(page);
		await fillLogin(page, testUser(), { open: false });
		await expectLoggedIn(page);
	});

	test('A2 token removed shows captcha error with the ALTCHA widget again', async ({ page }) => {
		await page.goto(contextUrl('login'));
		await solveAltcha(page);
		const stop = await stripField(page, POST_PATHS.login, 'g-recaptcha-response');
		await fillLogin(page, testUser(), { open: false });
		await expect(page.getByText(TEXT.captchaError).first()).toBeVisible();
		await expect(loginForm(page).locator('altcha-widget')).toBeVisible();
		await stop();
		await solveAltcha(page);
		await fillLogin(page, testUser(), { open: false });
		await expectLoggedIn(page);
	});

	test('A3 lost password: token removed shows captcha error with the ALTCHA widget again', async ({ page }) => {
		await page.goto(contextUrl('login', 'lostPassword'));
		await solveAltcha(page);
		const stop = await stripField(page, POST_PATHS.lostPassword, 'g-recaptcha-response');
		await fillLostPassword(page, testUser().email, { open: false });
		await expect(page.getByText(TEXT.captchaError).first()).toBeVisible();
		await expect(page.locator('altcha-widget').first()).toBeVisible();
		await stop();
		await solveAltcha(page);
		await fillLostPassword(page, testUser().email, { open: false });
		await expect(page.getByText(TEXT.lostPasswordSent).first()).toBeVisible();
	});

	test('A4 ALTCHA removed with a valid token shows the core ALTCHA error', async ({ page }) => {
		await page.goto(contextUrl('login'));
		await solveAltcha(page);
		await stripField(page, POST_PATHS.login, 'altcha');
		await fillLogin(page, testUser(), { open: false });
		await expect(page.getByText(TEXT.captchaError)).toHaveCount(0);
		await expect(page.locator('.pkp_form_error, .cmp_notification').first()).toBeVisible();
	});
});
