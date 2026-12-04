/**
 * SL1: tokens expire after 2 minutes, so the token must be requested on submit.
 */
import { test } from '@playwright/test';
import { testUser } from '../helpers/env.js';
import { expectLoggedIn, fillLogin } from '../helpers/forms.js';
import { contextUrl } from '../helpers/urls.js';

test('SL1 login still works after 130 s on the page', async ({ page }) => {
	test.setTimeout(240_000);
	await page.goto(contextUrl('login'));
	await page.waitForTimeout(130_000);
	await fillLogin(page, testUser(), { open: false });
	await expectLoggedIn(page);
});
