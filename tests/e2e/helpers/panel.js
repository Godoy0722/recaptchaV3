/**
 * Drive the plugin through the real admin panel, the way a site
 * administrator does: Administration → Site Settings → Plugins, the
 * plugin's enable checkbox and its Settings modal.
 *
 * Specs that use these helpers get an `adminPage` fixture: a browser
 * window logged in as site admin, separate from the visitor `page`.
 */
import { test as base, expect } from '@playwright/test';
import { ADMIN_STATE, USER_AGENT } from './env.js';
import { siteUrl } from './urls.js';

const ROW = 'tr[id$="-category-generic-row-recaptchav3plugin"]';
const TOGGLES = ['captchaOnLogin', 'captchaOnRegister', 'captchaOnLostPassword', 'enforceHostname'];
const TEXT_FIELDS = ['siteKey', 'secretKey', 'scoreThreshold'];

export const test = base.extend({
	adminPage: async ({ browser }, use) => {
		const context = await browser.newContext({ storageState: ADMIN_STATE, userAgent: USER_AGENT, locale: 'en-US' });
		await use(await context.newPage());
		await context.close();
	},
});
export { expect };

/**
 * Open the Plugins tab from the Administration page and return the plugin's row.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function openPluginRow(page) {
	// Start from a blank page: a hash-only change would not reload an open admin page.
	await page.goto('about:blank');
	await page.goto(siteUrl('admin'));
	await page.getByRole('link', { name: 'Site Settings' }).first().click();
	await page.getByRole('tab', { name: 'Plugins' }).click();
	const row = page.locator(ROW);
	await expect(row).toBeVisible({ timeout: 15_000 });
	return row;
}

/**
 * Turn the plugin on or off with its checkbox in the plugin list.
 * Turning it off asks for confirmation, as in the real panel.
 */
export async function setPluginEnabledInPanel(page, enabled) {
	const row = await openPluginRow(page);
	const checkbox = row.locator('input[id^="select-cell-recaptchav3plugin-enabled"]');
	if ((await checkbox.isChecked()) === enabled) {
		return;
	}
	await checkbox.click();
	if (!enabled) {
		// 3.5 asks in a dialog; its confirm button has no stable class.
		await page.getByRole('dialog').getByRole('button', { name: 'OK' }).click();
	}
	await expect(page.locator(ROW).locator('input[id^="select-cell-recaptchav3plugin-enabled"]')).toBeChecked({ checked: enabled, timeout: 15_000 });
}

/** Open the plugin's Settings modal from its row; returns the form. */
export async function openSettingsModal(page) {
	const row = await openPluginRow(page);
	await row.locator('a.show_extras').click();
	await page.locator('[id^="component-grid-admin-plugins-adminplugingrid-category-generic-row-recaptchav3plugin-settings-button"]').click();
	const form = page.locator('form#recaptchaV3SettingsForm');
	await expect(form).toBeVisible({ timeout: 15_000 });
	return form;
}

/**
 * Fill the given fields in the Settings modal and press Save.
 * Fields not given keep what the modal shows.
 *
 * @param {object} values setting name => value (toggles as booleans)
 * @return {Promise<import('@playwright/test').Locator>} the form, still open if the save was rejected
 */
export async function submitSettingsModal(page, values) {
	const form = await openSettingsModal(page);
	for (const [name, value] of Object.entries(values)) {
		const field = form.locator(`[name="${name}"]`);
		if (TOGGLES.includes(name)) {
			await field.setChecked(Boolean(value));
		} else if (TEXT_FIELDS.includes(name)) {
			await field.fill(String(value));
		} else {
			throw new Error(`Unknown setting ${name}`);
		}
	}
	await form.locator('button[type="submit"]').first().click();
	return form;
}

/** Save settings through the modal and wait until it closes (saved). */
export async function saveSettingsInPanel(page, values) {
	const form = await submitSettingsModal(page, values);
	await expect(form, 'settings modal closes after a successful save').toBeHidden({ timeout: 15_000 });
}
