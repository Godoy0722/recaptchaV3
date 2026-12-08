# reCAPTCHA v3 plugin

Protects three public forms with invisible, score-based [Google reCAPTCHA v3](https://developers.google.com/recaptcha/docs/v3):

- **Login** (`login/signIn`)
- **Registration** (`user/register`)
- **Lost password** (`login/requestResetPassword`)

It replaces built-in legacy reCAPTCHA v2 support in OJS/OMP/OPS 3.3, 3.4, and 3.5. Users see no checkbox: when they submit a form, the browser asks Google for a token, and the server checks it **before** any password check, account lookup or email. On registration, a request without a valid token gets only the captcha error, so it cannot find out whether an email address or username is already registered.

## Supported versions

One plugin branch per PKP version. Each branch works unchanged in OJS, OMP and OPS, because it uses only shared PKP library code.

| Branch | Applications | Minimum PHP |
|---|---|---|
| `stable-3_3_0` | OJS, OMP, OPS 3.3 | 7.3 |
| `stable-3_4_0` | OJS, OMP, OPS 3.4 | 8.1 |
| `stable-3_5_0` | OJS, OMP, OPS 3.5 | 8.2 |

## Installation

1. Disable built-in reCAPTCHA v2 and ALTCHA in `config.inc.php` (see [The one requirement outside the plugin](#the-one-requirement-outside-the-plugin)).
2. Copy this folder to `plugins/generic/recaptchaV3` in your installation.
3. Log in as **site administrator** and open the plugin list:
   - site with several contexts: **Administration → Site Settings → Plugins**;
   - site with one context: the context's **Settings → Website → Plugins** (the application hides the Administration Plugins tab on a single-context site).
4. Enable **reCAPTCHA v3**, then open its **Settings**.

This is a **site plugin**: one set of settings covers the whole site, including every context. Only site administrators can see and change it: the application hides site plugins from context managers, and refuses their requests to turn it off. The plugin is listed in only one plugin list, the one shown above for your site, so it is not repeated in every context's list.

## Create a reCAPTCHA v3 key

1. Open the [reCAPTCHA admin console](https://www.google.com/recaptcha/admin) and create a new site.
2. Choose **Score based (v3)**. Keys made for v2 do **not** work with this plugin; v2 and v3 keys are different key types.
3. Add the domain of every context to the key's domain list. Add `localhost` only to a separate key used for testing.
4. Copy the **site key** and the **secret key** into the plugin settings.

## The one requirement outside the plugin

The built-in captchas, reCAPTCHA v2 and ALTCHA, must be **off** in `config.inc.php`:

```ini
[captcha]
recaptcha = Off
altcha = Off
```

Both are off by default. The settings form always explains this at the top. If either is on, this plugin stays inactive, the settings form shows a warning for each one that is on and its **Save** button is disabled (a save sent anyway is refused), and the PHP error log gets the line `reCAPTCHA v3: plugin inactive because a built-in captcha is on ([captcha] recaptcha in config.inc.php)` (or `altcha`, or both). Neither can run together with this plugin: one key pair cannot be both v2 and v3, and ALTCHA is not meant to run alongside it.

**The plugin never reads or writes any other `config.inc.php` setting**, and it never changes that file.

## Settings

| Setting | Default | Meaning |
|---|---|---|
| Site key | (empty) | The reCAPTCHA **v3** site key. Required. |
| Secret key | (empty) | The reCAPTCHA **v3** secret key. Required the first time. It is never shown again; leave the field empty to keep the saved secret. |
| Minimum score | `0.5` | Requests with a lower score are rejected. A number from `0` to `1`. |
| Protected forms | all checked | Login, Registration and Lost password can be turned on or off separately. |
| Reject tokens created on a different hostname | unchecked | When checked, the hostname Google reports must match this site's hostname (the port is ignored). Leave it unchecked if you turned off "Verify the origin of reCAPTCHA solutions" in the reCAPTCHA console. Behind a reverse proxy, make sure the proxy sets `X-Forwarded-Host`, because the site's hostname is read from it. |

The plugin works only when it is enabled, both keys are set, and the built-in reCAPTCHA v2 and ALTCHA are off.

### The keys are checked when you save

When you press **Save**, your browser asks Google for a token with the site key you typed, and the server checks that token with the secret key you typed (or the saved secret, if you left the field empty). Keys that do not work are **not saved**, and the settings window says why:

| Mistake | Message |
|---|---|
| Wrong secret key, or a site key and secret key from different key pairs | Google rejected the secret key for this site key. |
| Made-up or mistyped site key | Google refused the site key. |
| reCAPTCHA v2 keys | These are reCAPTCHA v2 keys. |
| This site's domain is not in the key's domain list | Google refused this site's address (…). |
| Your browser cannot reach Google | Your browser could not reach Google, so the keys could not be checked. |
| The server cannot reach Google | This server could not reach Google, so the keys could not be checked. |

The check runs on every save, so Google must be reachable to change any setting. It loads Google's script in a hidden frame that shows a blank page of this plugin (`js/keyCheckFrame.html`); that file must be reachable on the web like the plugin's other files.

## Tuning the minimum score

Start with `0.5`, Google's recommendation. During the first week, watch the score distribution in the reCAPTCHA admin console. If real users are rejected (for example people behind VPNs, Tor or a shared institutional network), lower the score. Every rejected user sees the standard message "You must complete the validation check used to prevent spam submissions." and can try again.

## What happens when something goes wrong

- **Google can't be reached, or answers with an error:** the request is rejected (fail closed), the same as the built-in v2. Problems an admin can fix are written to the PHP error log with the prefix `reCAPTCHA v3:`, for example `reCAPTCHA v3: not-success [invalid-input-secret]`. Low scores are not logged.
- **The reCAPTCHA script is blocked in the browser:** the form is still submitted, and the server shows the validation message.
- **Free quota exceeded:** Google may keep accepting tokens with a fixed score of 0.9 and the message "Over free quota.". The plugin lets these requests through and logs the message. Google emails site owners and gives them at least 90 days to move to reCAPTCHA Enterprise. Keys moved to a Google Cloud project keep working with this plugin without changes.

### PHP unit tests

```sh
php lib/pkp/lib/vendor/bin/phpunit --stderr -c lib/pkp/tests/phpunit.xml plugins/generic/recaptchaV3/tests
```

`--stderr` is needed: the tests start sessions, and PHP refuses to configure a session after PHPUnit has printed to standard output. Use a PHP version the application supports (8.0.2+ for 3.4).

### JavaScript unit tests

```sh
node --test 'plugins/generic/recaptchaV3/tests/js/*.test.mjs'
```

Node.js 20 or newer; no npm packages are needed.

### End-to-end tests (Playwright)

The suite in `tests/e2e/` drives a real browser against a running installation and the real Google service.

```sh
cd plugins/generic/recaptchaV3/tests/e2e
npm install
npx playwright install chromium
cp .env.example .env   # then fill it in
npx playwright test --project=default
```

The tests change the plugin settings through the settings form and restore a baseline at the end. They never change `config.inc.php`. Run them on a test installation only: they create users and log in many times.

| Variable | Required | Example | Used for |
|---|---|---|---|
| `BASE_URL` | yes | `http://localhost:8000` | installation under test |
| `CONTEXT_PATH` | yes | `publicknowledge` | path of the context to test |
| `URL_LOCALE` | no | `en` | locale segment of page URLs (default `en`; the specs read English text) |
| `APP` | yes | `ojs` / `omp` / `ops` | report labels |
| `ADMIN_USER`, `ADMIN_PASS` | yes | | site administrator |
| `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY` | yes | | a **v3** key with `localhost` in its domains |
| `MANAGER_USER`, `MANAGER_PASS` | for `manager` | | a context manager who is not site administrator |
| `PHP_ERROR_LOG` | no | `/var/log/php_errors.log` | lets X2 check the log line too |
| `THEMES` | for `themes` | `bootstrap3,healthSciences` | theme plugin names to test |
| `CORE_CAPTCHAS` | for `coreCaptcha` | `recaptcha,altcha` | the core captchas you turned on yourself in `[captcha]` (`recaptcha = On`, `altcha = On`, or both). Run another project first: the test setup reuses its saved admin session. Without a valid one, also turn off their login switch (`captcha_on_login`, `altcha_on_login`) so the setup can log in. Undo the changes afterwards |

The `default` project includes groups that drive the real admin panel (the plugin list described in Installation, the plugin's checkbox and its Settings modal) and then check the public pages. The tests read the number of contexts and open the matching plugin list:

- `visibility.spec.js` (V1–V2): on a multi-context site the plugin is listed in Administration and not in the context's plugin list (V1); on a single-context site the Administration Plugins tab is absent and the plugin is listed in the context (V2). Each runs only on its kind of site, so run the suite on one of each to cover both.

- `panel.spec.js` (P1–P6): turning the plugin off and on, each form toggle, minimum score, secret key, hostname check, and invalid values refused by the modal.
- `score.spec.js` (SC1–SC3): minimum scores from 0.1 to 1. Google's score for a test browser is not fixed, so each test first asks Google for a token and checks its score with the secret key, then expects "score at or above the minimum passes, lower is rejected". The measured scores are shown in the HTML report. Google usually gives a test browser 0.9, so rejections are seen at minimums above 0.9.
- `site-key.spec.js` (K1): the visitor's browser gets a made-up site key or the real key with a typo (as if the saved key had stopped working). Every form must still submit within 30 seconds and show the captcha error.
- `key-check.spec.js` (KC1–KC8): the check of the keys when saving: working keys save; a mistyped secret, a made-up or mistyped site key, v2 keys, a site key from another key pair, a blocked Google and a missing domain are each refused with their message, and nothing is saved.

Projects: `default` (always), and the opt-in projects `slow` (waits more than 2 minutes), `coreCaptcha`, `themes` and `manager`. Run one with `npx playwright test --project=<name>`. Each test title starts with a scenario ID (for example `L2`), so `npx playwright test --grep L2` runs a single scenario. The HTML report is written to `playwright-report/index.html`.

To watch a run in a visible browser, slowed down: `SLOWMO=800 npx playwright test --project=default --headed --grep L1`. For step-by-step control with a timeline, use `npx playwright test --ui`.
