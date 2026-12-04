/**
 * KC1-KC8: the keys are checked with Google when the settings are saved.
 * Keys that do not work are refused with a message, and nothing is saved,
 * so a mistake cannot lock everyone out of login.
 *
 * Not covered here: the server itself cannot reach Google (PHPUnit:
 * RecaptchaV3KeyCheckTest::testServerCannotReachGoogle).
 */
import { TEXT, env, testUser } from '../helpers/env.js';
import { restoreBaseline, savePluginSettings } from '../helpers/admin.js';
import { expectLoggedIn, fillLogin } from '../helpers/forms.js';
import { blockRecaptcha, capturePost } from '../helpers/network.js';
import { expect, openSettingsModal, saveSettingsInPanel, submitSettingsModal, test } from '../helpers/panel.js';

/** Google's public reCAPTCHA v2 test keys (documented in the reCAPTCHA FAQ). */
const V2_TEST_SITE_KEY = '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
const V2_TEST_SECRET = '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';

/** Changes the last character. */
function typo(value) {
	return value.slice(0, -1) + (value.endsWith('A') ? 'B' : 'A');
}

/** Wait for the modal's message; the check asks Google, so allow time. */
async function expectRefused(form, text) {
	await expect(form.getByText(text).first()).toBeVisible({ timeout: 30_000 });
	await expect(form, 'modal stays open').toBeVisible();
}

/** The saved settings are still the baseline, and logins still work. */
async function expectNothingSaved(adminPage, page) {
	const form = await openSettingsModal(adminPage);
	await expect(form.locator('[name="siteKey"]')).toHaveValue(env.siteKey);
	await fillLogin(page, testUser());
	await expectLoggedIn(page);
}

test.describe('key check', () => {
	test.afterEach(restoreBaseline);

	test('KC1 working keys are checked with Google and saved', async ({ adminPage }) => {
		const posts = capturePost(adminPage, 'manage');
		await saveSettingsInPanel(adminPage, { secretKey: env.secretKey, scoreThreshold: '0.2' });
		const save = posts.bodies.find((body) => body.has('siteKey'));
		expect(save.get('keyCheckToken'), 'token from Google posted with the form').not.toBe('');
		expect(save.get('keyCheckError')).toBe('');
		const form = await openSettingsModal(adminPage);
		await expect(form.locator('[name="scoreThreshold"]')).toHaveValue('0.2');
	});

	test('KC2 a secret key with a typo is refused', async ({ adminPage, page }) => {
		const form = await submitSettingsModal(adminPage, { secretKey: typo(env.secretKey), scoreThreshold: '0.2' });
		await expectRefused(form, TEXT.keyCheckSecret);
		await expectNothingSaved(adminPage, page);
		await expect((await openSettingsModal(adminPage)).locator('[name="scoreThreshold"]')).toHaveValue('0');
	});

	for (const [name, siteKey] of [['made-up', () => 'not-a-real-recaptcha-site-key'], ['typo', () => typo(env.siteKey)]]) {
		test(`KC3 a ${name} site key is refused`, async ({ adminPage, page }) => {
			const form = await submitSettingsModal(adminPage, { siteKey: siteKey() });
			await expectRefused(form, TEXT.keyCheckSiteKey);
			await expectNothingSaved(adminPage, page);
		});
	}

	test('KC4 v2 keys are refused', async ({ adminPage, page }) => {
		const form = await submitSettingsModal(adminPage, { siteKey: V2_TEST_SITE_KEY, secretKey: V2_TEST_SECRET });
		await expectRefused(form, TEXT.keyCheckV2);
		await expectNothingSaved(adminPage, page);
	});

	test('KC5 a site key from another key pair is refused', async ({ adminPage, page }) => {
		// The v2 test site key gives a token that the real v3 secret does not accept.
		const form = await submitSettingsModal(adminPage, { siteKey: V2_TEST_SITE_KEY });
		await expectRefused(form, TEXT.keyCheckSecret);
		await expectNothingSaved(adminPage, page);
	});

	test('KC6 when the browser cannot reach Google, nothing is saved', async ({ adminPage, page }) => {
		await blockRecaptcha(adminPage);
		const form = await submitSettingsModal(adminPage, { scoreThreshold: '0.2' });
		await expectRefused(form, TEXT.keyCheckBrowser);
		await adminPage.unrouteAll({ behavior: 'ignoreErrors' });
		await expectNothingSaved(adminPage, page);
		await expect((await openSettingsModal(adminPage)).locator('[name="scoreThreshold"]')).toHaveValue('0');
	});

	test('KC7 after a refused key, the corrected key saves from the same open modal', async ({ adminPage }) => {
		// The modal stays open, so the second check runs on the same page with another site key.
		const form = await submitSettingsModal(adminPage, { siteKey: 'not-a-real-recaptcha-site-key' });
		await expectRefused(form, TEXT.keyCheckSiteKey);
		await form.locator('[name="siteKey"]').fill(env.siteKey);
		await form.locator('[name="scoreThreshold"]').fill('0.2');
		await form.locator('button[type="submit"]').first().click();
		await expect(form, 'saved').toBeHidden({ timeout: 30_000 });
		await expect((await openSettingsModal(adminPage)).locator('[name="scoreThreshold"]')).toHaveValue('0.2');
	});

	test('KC8 a key without this site\'s domain is refused', async () => {
		// The browser step runs on 127.0.0.1, an address the test key does not list.
		const origin = new URL(env.baseUrl);
		origin.hostname = '127.0.0.1';
		const result = await savePluginSettings({ scoreThreshold: '0.2' }, { keyCheckOrigin: origin.origin });
		expect(result.ok, 'saved').toBe(false);
		expect(result.html).toContain(`address (${new URL(env.baseUrl).hostname})`);
	});
});
