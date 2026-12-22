# Banner client area HTTP flows

Run from the repository root with the same requirements and disposable
database settings as `tests/integration/auth/run.php` (see
`tests/integration/auth/README.md`, which also describes the installed site
both use):

```sh
XOOPS_2FA_TEST_DATABASE=xoops_twofactor_test \
XOOPS_2FA_TEST_HOST=127.0.0.1 \
XOOPS_2FA_TEST_USER=test_runner \
XOOPS_2FA_TEST_PASSWORD=test_password \
php tests/integration/banners/run.php
```

It prints SKIP and exits successfully when no database is configured, and
passes only when every `PASS:` line is printed and the exit code is 0. CI runs
it after the sign-in and sign-out flows. Each step fails when the site logged a
PHP error, warning, notice or deprecation.

## What runs

The run adds one banner client, without an email address, and one banner.

- A site account signs in, then the banner client signs in on the same
  session; the statistics page shows a sign-out button.
- Opening `banners.php?op=logout` asks for confirmation. A token in the
  address (on a GET, or on a POST whose body has none), a POST without a
  token, with a wrong one or with a list in its place leave the client
  signed in.
- The sign-out button ends the banner client session and leaves the site
  account signed in. Afterwards the statistics page, changing a banner URL
  (with an edit token that is still valid, so the client check is what
  refuses it) and the statistics mail are refused. A visitor without a banner
  session is redirected instead of asked.
- The statistics mail link asks for confirmation, carrying the client and
  banner, and only the confirmation with its token reaches the mail step. The
  client has no email address, so that step ends in the "no email" message
  and no mail is sent; delivery itself is not exercised.
- The sign-out confirmation page, submitted, signs the client out.

Every form the run submits must post to `banners.php`.
