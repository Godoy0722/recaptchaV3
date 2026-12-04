/**
 * Reads the test settings from tests/e2e/.env (when present) and the process environment.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const E2E_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
export const STATE_DIR = path.join(E2E_DIR, '.state');
export const ADMIN_STATE = path.join(STATE_DIR, 'admin.json');
export const USER_STATE = path.join(STATE_DIR, 'user.json');
/**
 * One user agent for every browser context and API client. PKP drops a
 * session used with another user agent, and headed and headless Chromium
 * report different ones.
 */
export const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 recaptchaV3-e2e';

const envFile = path.join(E2E_DIR, '.env');
if (fs.existsSync(envFile)) {
	process.loadEnvFile(envFile);
}

const e = process.env;

export const env = {
	baseUrl: (e.BASE_URL || '').replace(/\/+$/, ''),
	contextPath: e.CONTEXT_PATH || '',
	urlLocale: e.URL_LOCALE || 'en',
	app: (e.APP || 'ojs').toLowerCase(),
	adminUser: e.ADMIN_USER || '',
	adminPass: e.ADMIN_PASS || '',
	siteKey: e.RECAPTCHA_SITE_KEY || '',
	secretKey: e.RECAPTCHA_SECRET_KEY || '',
	managerUser: e.MANAGER_USER || '',
	managerPass: e.MANAGER_PASS || '',
	phpErrorLog: e.PHP_ERROR_LOG || '',
	themes: (e.THEMES || '').split(',').map((t) => t.trim()).filter(Boolean),
	// Core captchas a person turned on in config.inc.php before the run: recaptcha, altcha.
	coreCaptchas: (e.CORE_CAPTCHAS || '').split(',').map((c) => c.trim()).filter(Boolean),
};

/** Fail fast with a clear message when a required variable is missing. */
export function requireEnv() {
	const required = {
		BASE_URL: env.baseUrl,
		CONTEXT_PATH: env.contextPath,
		ADMIN_USER: env.adminUser,
		ADMIN_PASS: env.adminPass,
		RECAPTCHA_SITE_KEY: env.siteKey,
		RECAPTCHA_SECRET_KEY: env.secretKey,
	};
	const missing = Object.keys(required).filter((name) => !required[name]);
	if (missing.length) {
		throw new Error(`Missing e2e settings: ${missing.join(', ')}. Copy .env.example to .env and fill it in.`);
	}
}

/** Messages the tests look for (English UI). */
export const TEXT = {
	captchaError: 'You must complete the validation check used to prevent spam submissions.',
	loginError: 'Invalid username/email or password.',
	lostPasswordSent: 'A confirmation has been sent to your email address',
	registered: 'Registration complete',
	passwordsDoNotMatch: 'The passwords do not match.',
	emailExists: 'The selected email address is already in use by another user.',
	usernameExists: 'The selected username is already in use by another user.',
	siteKeyRequired: 'The site key is required.',
	thresholdInvalid: 'The minimum score must be a number between 0 and 1.',
	secretSaved: 'A secret key is saved. Leave this field empty to keep it.',
	keyCheckSecret: 'Google rejected the secret key for this site key.',
	keyCheckSiteKey: 'Google refused the site key.',
	keyCheckV2: 'These are reCAPTCHA v2 keys.',
	keyCheckDomain: "Google refused this site's address",
	keyCheckBrowser: 'Your browser could not reach Google, so the keys could not be checked.',
	coreCaptchaRequirement: 'To use this plugin, the built-in captchas must be turned off',
	coreCaptchaSaveBlocked: 'The settings cannot be saved while a built-in captcha is turned on in config.inc.php',
	coreCaptchaWarning: {
		recaptcha: 'The built-in reCAPTCHA v2 is turned on in config.inc.php',
		altcha: 'The built-in ALTCHA is turned on in config.inc.php',
	},
};

/**
 * The user registered by global setup.
 *
 * @return {{username: string, password: string, email: string}}
 */
export function testUser() {
	if (!fs.existsSync(USER_STATE)) {
		throw new Error('No test user; global setup did not register one.');
	}
	return JSON.parse(fs.readFileSync(USER_STATE, 'utf8'));
}
