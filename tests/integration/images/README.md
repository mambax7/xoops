# image.php category permissions over HTTP

Run from the repository root with the same requirements and disposable
database settings as `tests/integration/auth/run.php` (see
`tests/integration/auth/README.md`, which also describes the installed site
both use), plus the GD extension with PNG support, which creates the test
images and serves resized copies:

```sh
XOOPS_2FA_TEST_DATABASE=xoops_twofactor_test \
XOOPS_2FA_TEST_HOST=127.0.0.1 \
XOOPS_2FA_TEST_USER=test_runner \
XOOPS_2FA_TEST_PASSWORD=test_password \
php tests/integration/images/run.php
```

It prints SKIP and exits successfully when no database is configured, and
passes only when every `PASS:` line is printed and the exit code is 0. Each
step fails when the site logged a PHP error, warning, notice or deprecation.

## What runs

The run adds three image categories stored in the database, each holding one
image: one every group may read, one only registered users and webmasters may
read, and one no group has a read right on. It also adds one registered user.

- A visitor gets the image of the first category, sent with
  `Cache-Control: private` and without the session's `Pragma: no-cache`, and
  the blank image for the other two, resized or not.
- The registered user, signed in, gets the members-only image and the blank
  image for the third category.
- The webmaster gets the third image, byte for byte, also with debug mode on
  and with compression on (a page is first checked to be compressed, so the
  setting is known to be in effect).
- A plain file (`image.php?src=`) is served without starting a session.
