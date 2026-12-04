/**
 * Runs once after the suite: puts the baseline settings back.
 * The plugin is left enabled.
 */
import fs from 'node:fs';
import { ADMIN_STATE, env } from './helpers/env.js';
import { restoreBaseline } from './helpers/admin.js';

export default async function globalTeardown() {
	// While a core captcha is on, the settings cannot be saved; the run did not change them.
	if (fs.existsSync(ADMIN_STATE) && !env.coreCaptchas.length) {
		await restoreBaseline();
	}
}
