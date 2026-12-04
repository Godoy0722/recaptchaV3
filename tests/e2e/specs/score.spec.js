/**
 * SC1-SC3: the minimum score, set in the admin panel, against the score
 * Google really gives this browser.
 *
 * Google's score for a test browser is not fixed, so each check first
 * measures it: the test asks Google for a token on the same page and
 * verifies it with the secret key (the same call the plugin makes). The
 * expected outcome is then "score >= minimum passes, lower is rejected",
 * the rule the plugin applies. Every measured score is attached to the
 * report as an annotation.
 */
import { TEXT, USER_AGENT, env, testUser } from '../helpers/env.js';
import { restoreBaseline } from '../helpers/admin.js';
import { expectCaptchaError, expectLoggedIn, fillLogin } from '../helpers/forms.js';
import { FORMS } from '../helpers/public-forms.js';
import { expect, saveSettingsInPanel, test } from '../helpers/panel.js';

const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

/**
 * Open the form's page, load Google's script and return the score Google
 * gives a token for the form's action. The page stays on the form.
 */
async function measureScore(page, form) {
	await page.goto(form.url());
	await form.form(page).locator('input:visible').first().focus();
	await page.waitForFunction(() => typeof window.grecaptcha?.execute === 'function', null, { timeout: 15_000 });
	const token = await page.evaluate((action) => new Promise((resolve, reject) => {
		window.grecaptcha.ready(() => window.grecaptcha.execute(window.pkpRecaptchaV3.siteKey, { action }).then(resolve, reject));
	}), form.action);
	const response = await page.request.post(VERIFY_URL, { form: { secret: env.secretKey, response: token } });
	const body = await response.json();
	expect(body.success, `siteverify: ${JSON.stringify(body)}`).toBe(true);
	expect(typeof body.score, 'score returned').toBe('number');
	test.info().annotations.push({ type: 'score', description: `${form.action}: ${body.score}` });
	return body.score;
}

/** A fresh visitor window, logged out. */
async function visitor(browser) {
	const context = await browser.newContext({ userAgent: USER_AGENT });
	return { context, page: await context.newPage() };
}

test.describe('score', () => {
	test.afterEach(restoreBaseline);

	for (const threshold of ['0.1', '0.3', '0.5', '0.7', '0.9']) {
		test(`SC1 minimum score ${threshold}: login passes only with a score at or above it`, async ({ adminPage, browser }) => {
			await saveSettingsInPanel(adminPage, { scoreThreshold: threshold });
			const { context, page } = await visitor(browser);
			const score = await measureScore(page, FORMS.login);
			await fillLogin(page, testUser(), { open: false });
			if (score >= Number(threshold)) {
				await expectLoggedIn(page);
			} else {
				await expectCaptchaError(page);
			}
			await context.close();
		});
	}

	test('SC2 a minimum equal to the score passes, one just above it is rejected', async ({ adminPage, browser }) => {
		let { context, page } = await visitor(browser);
		const score = await measureScore(page, FORMS.login);
		await context.close();

		await saveSettingsInPanel(adminPage, { scoreThreshold: String(score) });
		({ context, page } = await visitor(browser));
		const equalScore = await measureScore(page, FORMS.login);
		await fillLogin(page, testUser(), { open: false });
		if (equalScore >= score) {
			await expectLoggedIn(page);
		} else {
			await expectCaptchaError(page);
		}
		await context.close();

		const above = Math.min(1, Math.round((score + 0.05) * 100) / 100);
		await saveSettingsInPanel(adminPage, { scoreThreshold: String(above) });
		({ context, page } = await visitor(browser));
		const aboveScore = await measureScore(page, FORMS.login);
		await fillLogin(page, testUser(), { open: false });
		if (aboveScore >= above) {
			await expectLoggedIn(page);
		} else {
			await expectCaptchaError(page);
		}
		await context.close();
	});

	test('SC3 minimum score 1 rejects registration and lost password too', async ({ adminPage, browser }) => {
		await saveSettingsInPanel(adminPage, { scoreThreshold: '1' });
		for (const name of ['register', 'lostPassword']) {
			const form = FORMS[name];
			const { context, page } = await visitor(browser);
			const score = await measureScore(page, form);
			expect(score, 'Google never gives a test browser a score of 1').toBeLessThan(1);
			await form.submit(page);
			await expect(page.getByText(TEXT.captchaError).first(), name).toBeVisible();
			await expect(page.getByText(TEXT.lostPasswordSent), name).toHaveCount(0);
			await context.close();
		}
	});
});
