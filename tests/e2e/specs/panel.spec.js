/**
 * P1-P6: every setting changed through the real admin panel (plugin list
 * checkbox and Settings modal), then checked on the public pages.
 * Cleanup uses the fast path (restoreBaseline).
 */
import { TEXT, USER_AGENT, env, testUser } from '../helpers/env.js';
import { restoreBaseline, setPluginEnabled } from '../helpers/admin.js';
import { expectCaptchaError, expectLoggedIn, fillLogin } from '../helpers/forms.js';
import { recaptchaRequests, stripField } from '../helpers/network.js';
import { FORMS } from '../helpers/public-forms.js';
import { expect, openSettingsModal, saveSettingsInPanel, setPluginEnabledInPanel, submitSettingsModal, test } from '../helpers/panel.js';

test.describe('panel', () => {
	test.afterEach(restoreBaseline);

	test('P1 plugin turned off and on with its checkbox in the plugin list', async ({ page, adminPage, browser }) => {
		try {
			await setPluginEnabledInPanel(adminPage, false);
			const scripts = recaptchaRequests(page);
			for (const form of Object.values(FORMS)) {
				await page.goto(form.url());
				await form.form(page).locator('input:visible').first().focus();
			}
			expect(scripts, 'reCAPTCHA requests while the plugin is off').toEqual([]);
			await stripField(page, FORMS.login.path, 'g-recaptcha-response');
			await fillLogin(page, testUser());
			await expectLoggedIn(page);

			await setPluginEnabledInPanel(adminPage, true);
			const context = await browser.newContext({ userAgent: USER_AGENT });
			const visitor = await context.newPage();
			await stripField(visitor, FORMS.login.path, 'g-recaptcha-response');
			await fillLogin(visitor, testUser());
			await expectCaptchaError(visitor);
			await context.close();
		} finally {
			await setPluginEnabled(true);
		}
	});

	for (const [name, form] of Object.entries(FORMS)) {
		test(`P2 ${name} unchecked in the modal: no reCAPTCHA there, the other forms still need a token`, async ({ page, adminPage, browser }) => {
			await saveSettingsInPanel(adminPage, { [form.setting]: false });

			const scripts = recaptchaRequests(page);
			await stripField(page, form.path, 'g-recaptcha-response');
			await form.submit(page);
			await form.expectSuccess(page);
			expect(scripts, `reCAPTCHA requests on ${name}`).toEqual([]);

			for (const [otherName, other] of Object.entries(FORMS)) {
				if (otherName === name) {
					continue;
				}
				const context = await browser.newContext({ userAgent: USER_AGENT });
				const otherPage = await context.newPage();
				await stripField(otherPage, other.path, 'g-recaptcha-response');
				await other.submit(otherPage);
				await expect(otherPage.getByText(TEXT.captchaError).first(), otherName).toBeVisible();
				await context.close();
			}

			// Checked again: the form needs a token again.
			await saveSettingsInPanel(adminPage, { [form.setting]: true });
			const context = await browser.newContext({ userAgent: USER_AGENT });
			const again = await context.newPage();
			await stripField(again, form.path, 'g-recaptcha-response');
			await form.submit(again);
			await expect(again.getByText(TEXT.captchaError).first()).toBeVisible();
			await context.close();
		});
	}

	test('P3 minimum score saved in the modal: 1 rejects correct credentials, 0 lets them in', async ({ page, adminPage }) => {
		await saveSettingsInPanel(adminPage, { scoreThreshold: '1' });
		await fillLogin(page, testUser());
		await expectCaptchaError(page);

		await saveSettingsInPanel(adminPage, { scoreThreshold: '0' });
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
	});

	test('P4 a wrong secret typed in the modal is refused there and logins keep working', async ({ page, adminPage }) => {
		const form = await submitSettingsModal(adminPage, { secretKey: 'wrong-secret-key' });
		await expect(form.getByText(TEXT.keyCheckSecret).first()).toBeVisible({ timeout: 30_000 });
		await expect(form).toBeVisible();

		await fillLogin(page, testUser());
		await expectLoggedIn(page);
	});

	test('P5 hostname check turned on in the modal still lets logins through', async ({ page, adminPage }) => {
		await saveSettingsInPanel(adminPage, { enforceHostname: true });
		const form = await openSettingsModal(adminPage);
		await expect(form.locator('[name="enforceHostname"]')).toBeChecked();
		await fillLogin(page, testUser());
		await expectLoggedIn(page);
	});

	test('P6 invalid values are refused by the modal and nothing changes', async ({ adminPage }) => {
		// A minimum score outside 0-1: the server refuses it and the modal shows why.
		let form = await submitSettingsModal(adminPage, { scoreThreshold: '1.5' });
		await expect(form.getByText(TEXT.thresholdInvalid).first()).toBeVisible();
		await expect(form).toBeVisible();

		// An empty site key: the browser's required check stops the save.
		form = await submitSettingsModal(adminPage, { siteKey: '' });
		expect(await form.locator('[name="siteKey"]').evaluate((el) => el.validity.valueMissing), 'site key flagged as missing').toBe(true);
		await expect(form).toBeVisible();

		form = await openSettingsModal(adminPage);
		await expect(form.locator('[name="siteKey"]')).toHaveValue(env.siteKey);
		await expect(form.locator('[name="scoreThreshold"]')).toHaveValue('0');
	});
});
