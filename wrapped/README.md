# Yen Wrapped for RCpedia

A Stanford SSO-protected portal for personalized Yen research computing reports. Users sign in with Stanford, pass a workgroup membership check, and receive the private HTML report associated with their verified SUNet ID.

The portal uses PHP and the OneLogin PHP SAML toolkit on Stanford Domains / Reclaim Hosting. It does not require the Apache Shibboleth module, Docker, or a database.

## Environments

Deployed the same way as RCpedia itself: push to a branch, and the host picks it up within about 5 minutes.

| | QA | Production |
| --- | --- | --- |
| RCpedia branch | `QA` | `main` (once production SSO is registered) |
| URL | https://rcpedia-dev.stanford.edu/wrapped/ | https://rcpedia.stanford.edu/wrapped/ |
| Public directory | `~/rcpedia-dev.stanford.edu/wrapped/` | `~/rcpedia.stanford.edu/wrapped/` |
| Private directory | `~/wrapped-qa/` | `~/wrapped-prod/` |
| SAML entity ID | `https://rcpedia-dev.stanford.edu/wrapped` | `https://rcpedia.stanford.edu/wrapped` |

Both live on the `rcpediaq` cPanel account on `stanford01.reclaimhosting.com`, and both require `gsb-rc:linux`. The original test site, https://rcpedia-qa.su.domains/saml-test/ with private directory `~/wrapped/`, is not deployed by this pipeline. Retire it once QA works.

## Layout

This folder is part of the RCpedia repo, but MkDocs never reads it: it only builds `docs/`.

```text
wrapped/
  public/                Served at /wrapped/ (copied into the site at build time)
    index.php            Sign-in / signed-in landing page entry point
    login.php            Starts a SAML login after a CSRF-checked POST
    acs.php              Receives and validates Stanford's SAML response
    protected.php        Serves the signed-in user's authorized report
    logout.php           Ends this application's session via POST
    metadata.php         Publishes SAML service-provider metadata
    bootstrap.php        Loads the private application; the build sets its path
    wrapped-shell.css    Shared header, navigation, and page-panel styles
    wrapped-footer.css   Isolated footer styles adapted from RCpedia
    gsb-logo-color.webp, gsb-footer-logo.png, footer-assets/svg/
  private/               Installed outside the docroot (~/wrapped-qa, ~/wrapped-prod)
    app.php              Routing, SAML, sessions, authorization, and logging
    policy.php           Shared validation and authorization helpers
    layout.php           Shared page layout and report rendering
    season.php           This round: period, cutoffs, end date, public totals (yen-wrapped docs/runbook.md)
    footer.php           RCpedia / Stanford footer markup
    preflight.php        PHP, dependency, configuration, and file checks
    config.example.php   Configuration template; no credentials
    composer.json, composer.lock
```

## Authentication and report access

1. The visitor opens the application and submits **Sign in with Stanford**.
2. PHP creates a SAML authentication request and redirects the browser to Stanford's identity provider.
3. Stanford sends a response to `acs.php`. The application validates it against its trusted IdP certificate and pending authentication request.
4. The application creates a session containing the verified SUNet ID and released workgroup attributes.
5. The protected route checks session validity and exact membership in the configured workgroup.
6. It selects `<sunetid>.html` from the private reports directory and renders it with the shared site layout.

The SUNet ID comes from the validated SAML response, not a URL parameter. Report paths are validated and must resolve to a readable file directly inside the configured private reports directory.

For example, a verified `awn` session selects:

```text
/home/rcpediaq/wrapped-prod/reports/awn.html
```

Creating a report does not grant access. The user must also pass the workgroup check. The one exception is `allowed_uids` in `config.php`: SUNet IDs listed there are let in without the workgroup, still only to their own report. Use it for people given a page who have no Yen account (yen-wrapped `[portal] extra_pages`). Being a workgroup administrator does not by itself establish membership.

The configured session lifetime is 900 seconds, further limited by the IdP session expiration when provided. Session cookies are Secure, HttpOnly, and SameSite=None to support the cross-site SAML POST. Signing out ends the application session; it does not necessarily end the user's Stanford SSO session.

## Stanford registration (SPDB)

Each environment needs its own registration in [SPDB](https://spdb.stanford.edu), Stanford's self-service list of the sites allowed to use Stanford login. The entity ID must match `entity_id` in that environment's `config.php` exactly.

| | QA | Production |
| --- | --- | --- |
| Entity ID | `https://rcpedia-dev.stanford.edu/wrapped` | `https://rcpedia.stanford.edu/wrapped` |
| Metadata | https://rcpedia-dev.stanford.edu/wrapped/metadata.php | https://rcpedia.stanford.edu/wrapped/metadata.php |
| ACS (in the metadata) | `…/wrapped/acs.php` | `…/wrapped/acs.php` |

Register only after the environment is deployed and its one-time server setup is done, since SPDB needs the live metadata.

1. **Copy the metadata.** Open the environment's metadata URL in a browser and copy everything except the first line, `<?xml version="1.0"?>`. SPDB rejects the XML declaration.
2. **Open the form.** Go to https://spdb.stanford.edu and choose **New Service Provider Configuration**. That one form covers both the registration and the workgroup release.
3. **Fill it in:**
   - **Entity ID:** from the table above, with no trailing slash
   - **Metadata:** what you copied in step 1
   - **Contact Email:** `gsb_darcresearch@stanford.edu`. It has to accept mail from `saml-announce@lists.stanford.edu`, which sends notices about the registration.
   - **Owner and Owning Workgroup(s):** a non-personal DARC staff workgroup. Its members are who can edit the registration. SPDB rejects personal `~sunetid` workgroups. Don't use `gsb-rc:linux` here, or every Yen user could edit the registration.
   - **Send these workgroup(s) / Add Entitlement:** `gsb-rc:linux`. Stanford releases it as `eduPersonEntitlement`, and the app checks it against `required_workgroup`. Only non-private, non-personal workgroups can be released.
   - **LoginURL** (optional): the environment's URL, which helps the IdP team troubleshoot.

   UID (the SUNet ID) is in Stanford's default attribute release, so nothing needs requesting.
4. **Submit and wait.** SPDB says the SP "should be available within 15 minutes". Until then, Stanford's login page shows "The application you have accessed is not registered for use with this service". That's expected; wait and retry.
5. **Test:** open the environment's URL and choose **Sign in with Stanford**.
   - A valid login without `gsb-rc:linux` gets the access-denied page.
   - To see what was released, add your SUNet ID to `debug_uids` in `config.php`.
   - SPDB's **show your attributes** also works.

**Renewing.** The app's metadata carries a `validUntil` about a year out, and the IdP stops trusting the registration once that passes. Pasted metadata doesn't update itself, so check the date in SPDB and re-paste fresh metadata before it expires. SPDB wants at least three months left on it.

Stanford's guides: [Onboard a Service Provider](https://uit.stanford.edu/service/saml/onboard-service-provider), [SPDB FAQ](https://uit.stanford.edu/service/saml/spdb-FAQ), [Attribute Release Policy](https://uit.stanford.edu/service/saml/arp).

The configuration template contains paths to certificate files, not certificate or key contents. The real `config.php` lives on the server and is excluded from Git.

## Server-only files

The following belong outside the public document root and are excluded from Git:

```text
/home/rcpediaq/wrapped-prod/
  config.php
  certs/
    sp.key
    sp.crt
    stanford-idp.crt
  reports/
    <sunetid>.html
  sessions/
  logs/
    report-access.jsonl
  vendor/
```

Keep private keys, live configuration, user reports, sessions, logs, and backups out of the repository. `vendor/` is generated from Composer's lock file. Commit `composer.json` and `composer.lock` together when updating dependencies.

**Only the PHP routes that check authentication are protected.** Placing an HTML report under a docroot (such as `~/rcpedia.stanford.edu/wrapped/`) would make it directly accessible. Always store reports under `/home/rcpediaq/wrapped-prod/reports/` and serve them through `protected.php`.

## PHP setup and checks

The application requires PHP 8.2 or later and the DOM, OpenSSL, session, and zlib extensions. The existing host has been checked with PHP 8.2.

The deploy workflow lints the PHP and installs Composer dependencies, so neither happens on the server. After the one-time setup, check the configuration from the private directory:

```bash
cd ~/wrapped-qa    # or ~/wrapped-prod
php preflight.php
```

This doesn't replace an end-to-end browser login test.

The CLI PHP version and web PHP version can differ; check the domain's cPanel PHP configuration as well as `php -v`.

The legacy test site's parent `.htaccess`, on `rcpedia-qa.su.domains`, redirects other paths to `rcpedia.stanford.edu`, with a `/saml-test/` exception. The QA and production docroots have no such redirect.

## Adding reports

Generate a trusted, self-contained HTML report named for the user's SUNet ID, such as `awn.html`, and upload it to the private `reports/` directory. Everyone accesses the same protected URL; the application chooses their report after authorization.

Reports are treated as HTML, not executed as PHP. The shared renderer extracts the document body and retains its style blocks. It is intended for administrator-generated reports, not untrusted user uploads; it is not an HTML sanitizer.

Use the existing report template so its inline CSS matches the hash permitted by the Content Security Policy. Changing names or statistics does not change that hash; changing the stylesheet does. Reports relying on additional scripts, images, or external assets need separate review and configuration.

## Page states

The application includes:

- A sign-in landing page and a signed-in version with **View my Wrapped report**.
- An authorized personal-report view.
- A workgroup-denied page for a valid Stanford login that lacks the required entitlement.
- A missing-report page for an eligible user without a readable report.
- Generic error handling through `failPage()`.

The styled error handler distinguishes expired forms/login attempts, SAML validation failures, missing account identifiers, and service/report unavailability. Errors keep their HTTP status codes and provide a route back to Yen Wrapped. Unexpected exceptions may include a reference number for support.

The announcement-style gray-and-red panels are defined in `wrapped-shell.css`. SAML metadata remains XML rather than a styled visitor page.

## Layout, footer, and CSP

`layout.php` supplies the shared header and navigation for the landing page and reports. Navigation links lead to the main RCpedia site. The personal report documents do not need their own copies of the site navigation.

The footer uses the main site's supplied footer templates and Decanter stylesheet. Declarative shadow DOM isolates footer CSS without enabling JavaScript. The Slack control is an ordinary link. Use a current browser that supports declarative shadow DOM.

Google Fonts and Stanford-hosted font files supply the site's typography. The CSP in `app.php` permits the required stylesheet/font origins, same-origin images, the report stylesheet hash, and the relevant form destinations. It blocks iframe embedding and does not enable scripts.

When editing CSS, increment its query-string version in the PHP template so browsers request the new file:

- `wrapped-shell.css?v=...` in `layout.php` and the error handler's fallback link in `app.php`.
- `wrapped-footer.css?v=...` in `footer.php`.

The header/footer source in this repository is not automatically synchronized with the main RCpedia repository.

## Access logging

The private log file is:

```text
/home/rcpediaq/wrapped-prod/logs/report-access.jsonl
```

Each line is a JSON record with a UTC timestamp, event, reason, SUNet ID when known, and report filename when applicable. Events include `report_served`, `access_denied`, `login_failed`, `login_started` (a direct link to `protected.php` without a session, such as RCpedia's home card, which goes straight to Stanford sign-in), `request_rejected`, and `application_error`.

Example:

```json
{"time_utc":"2026-12-03T18:00:00Z","event":"report_served","reason":"authorized","sunetid":"exampleuser","report":"exampleuser.html"}
```

A served-report entry records server-side delivery, not proof that the visitor read the page. Refreshes produce additional entries. The app cannot see password failures or canceled authentication that never returns from Stanford. Do not log raw SAML assertions, session cookies, or private keys.

To inspect recent events on the server:

```bash
tail -n 50 /home/rcpediaq/wrapped-prod/logs/report-access.jsonl
```

## Editing

Changes go through PRs into `QA` like the rest of RCpedia (see "Deployment"). Don't copy files to the server by hand.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Changes don't appear | Check `<url>/build-info.json`, the DeployStanford workflow run, and `~/deploy/deploy.log` on the host. |
| Setup incomplete | Confirm the private path in `bootstrap.php`, `config.php`, and Composer dependencies. |
| Signed in, but access denied | Compare required group, actual membership, and the entitlement released for the correct SPDB entity. |
| Old workgroup attributes | Sign out and start a fresh login. Check SPDB's **Show your attributes** and clear its cache when investigating. |
| No report available | Check the exact SUNet-ID filename, permissions, and private reports directory. |
| Unstyled report | Check the CSP report-style hash and browser console. |
| Old CSS appears | Increment the stylesheet version and reload. |
| Missing footer icons | Check the three SVGs in `public/footer-assets/svg/`. |
| Error reference displayed | Inspect the server PHP error log using that reference. |

Remove temporary diagnostics after troubleshooting.

## Deployment

Same flow as the rest of RCpedia: branch off `QA`, open a PR into `QA`, check it on rcpedia-dev, then merge `QA` into `main`. Never edit these files on the server: the next deploy overwrites them.

1. **Build.** `.github/workflows/pipeline.yml` runs these steps after the MkDocs build:
   - lints the PHP with `php -l`
   - runs `composer install --no-dev`, so `vendor/` ships with the code
   - copies `public/` into the site as `/wrapped/`, and `private/` into it as `.wrapped-private/`
   - points `bootstrap.php` at the environment's private directory

   They run on `QA` only for now. To launch on production, drop their `if:` lines.
2. **Deploy.** The cPanel cron (`deploy/pull-deploy.sh`) does its usual every-5-minutes site deploy. Before syncing the docroot, it also syncs `.wrapped-private/` into the private directory, which is never in the docroot.
   - It backs up the previous app code to `~/deploy/prev-wrapped-<branch>/`.
   - It never touches `config.php`, `certs/`, `reports/`, `sessions/` or `logs/`.
3. **Monitor.** The site's `build-info.json` covers the portal too, since both deploy as one version.

**Rollback:** revert the commit and push. For an immediate fix, copy `~/deploy/prev-wrapped-<branch>/` back over the private directory.

### One-time server setup, per environment

As `rcpediaq`, in the cPanel Terminal (`ENV` is `qa` or `prod`):

```bash
ENV=qa
mkdir -p ~/wrapped-$ENV/{certs,reports,sessions,logs}
chmod 700 ~/wrapped-$ENV ~/wrapped-$ENV/{certs,sessions}
cp ~/wrapped/certs/{sp.key,sp.crt,stanford-idp.crt} ~/wrapped-$ENV/certs/   # same SP keys as the test site
```

Then write `~/wrapped-$ENV/config.php` from `private/config.example.php`, setting `base_url` and `entity_id` to the environment's URL without the trailing slash. Until that file exists, the deploy skips the portal's app code, and `/wrapped/` answers "Setup incomplete". The skipped deploy still counts as done, so after creating the config, force one:

```bash
rm ~/deploy/.deployed-deploy-qa && bash ~/deploy/pull-deploy.sh    # deploy-main for prod
cd ~/wrapped-$ENV && php preflight.php
```

Finally, register the environment in SPDB (see "Stanford registration (SPDB)"). The SP metadata is at `<url>/metadata.php`.

### Reports

The per-user pages are uploaded by `yen-wrapped publish --env qa|prod` ([gsbdarc/yen-wrapped](https://github.com/gsbdarc/yen-wrapped)) from the Yens over SSH, into `~/wrapped-<env>/reports/`. They contain real usage data and never pass through GitHub.

## References

- [RCpedia](https://rcpedia.stanford.edu/)
- [Stanford SPDB](https://spdb.stanford.edu/)
- [Stanford Workgroup Manager](https://workgroup.stanford.edu/)
- [Stanford SAML onboarding](https://uit.stanford.edu/service/saml/onboard-service-provider)
- [OneLogin PHP SAML toolkit](https://github.com/SAML-Toolkits/php-saml)

Application support: [GSB DARC](mailto:gsb_darcresearch@stanford.edu).
