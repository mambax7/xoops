# Sign-in and sign-out HTTP flows

Run from the repository root with PHP 8.2–8.6, `mysqli`, `sodium` and `dom`,
and the normal `htdocs/xoops_lib/vendor` dependencies installed:

```sh
XOOPS_2FA_TEST_DATABASE=xoops_twofactor_test \
XOOPS_2FA_TEST_HOST=127.0.0.1 \
XOOPS_2FA_TEST_USER=test_runner \
XOOPS_2FA_TEST_PASSWORD=test_password \
php tests/integration/auth/run.php
```

It uses the same disposable database settings as the two-factor tests
(`tests/integration/twofactor/README.md`), prints SKIP and exits successfully
when none is configured, and passes only when every `PASS:` line is printed
and the exit code is 0. CI runs it after the two-factor site smoke.

## The installed site

`tests/integration/site/InstalledSite.php` builds the site both HTTP runs
use. It installs the shipped schema and seed data (`site/seed.php`) under a
random table prefix, copies the core into a private temporary docroot that
reuses the installed vendor directory read-only, and starts PHP's built-in
server on a free local port. The real mainfile, common bootstrap, native
authentication, controllers and Smarty templates run; sessions are stored in
MySQL. `stop()` removes only the generated tables and the temporary
directory, also after a failure.

A cookie jar is a plain array per client, so a run keeps independent
browsers side by side. A cookie the server deletes leaves the jar. The PHP
session behind a jar is read straight from the session table.

This run records errors through `xoops_data/data/debug.php` (file log only,
nothing displayed) and fails a step that logged a PHP error, warning, notice
or deprecation. Without that file XOOPS sets `error_reporting(0)` for a site
with debugging off, so only fatal errors would reach a log.

## What runs

- Sign-in without "remember me" signs in and stores no remember-me cookie;
  with it, one HttpOnly cookie is stored.
- A second client holding only that cookie gets a signed-in session of its
  own, and the session holds on its next request. The restore neither renews
  nor removes the cookie.
- Sign-out through `user.php` with the Profile module inactive ends the
  session and removes the cookie.
- A restore into an anonymous session moves it to a new session ID and keeps
  none of its data.
- A tampered cookie is refused and removed.
- With the remember-me key file unreadable (a folder in its place) the
  visitor stays anonymous and keeps the cookie, and one warning is logged;
  once the key is back, the same cookie restores.
- An empty (damaged) key file is replaced once and one notice is logged: the
  cookie signed with the old key is refused and removed, and the cookie of a
  new sign-in restores.
- With Profile active: sign-in through Profile's route; Profile's sign-out
  asks for confirmation, refuses a confirmation without its security token
  and signs out with it; the `user.php` sign-out link, which Profile
  redirects, signs out as well.
- With remember-me disabled (no cookie name), sign-in issues no cookie, an
  old cookie is neither read nor removed, and sign-out works.

The sign-out helper follows a route as a browser does: it follows same-site
redirects and submits a confirmation form when one is shown.

This is an HTTP test without JavaScript. Mail is unavailable, and Profile's
custom-field tables are not installed.
