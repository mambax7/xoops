# Two-factor authentication in XOOPS 2.7.4

The site preference supports `off` (challenges paused) and `optional`.
Required enrolment and trusted-device cookies are not part of this release.

## Install or upgrade

Enable PHP sodium in the web server's PHP configuration. The installer and
upgrade preflight report whether it is available. A CLI PHP installation
may load different extensions from the web server, so check the web page.
You can finish installation or upgrade with 2FA off while fixing sodium.
Composer lists sodium as a feature suggestion, so dependency installation
also remains available on these PHP builds.

Complete the upgrade wizard **including its final System-module update**.
That step registers the challenge and management templates. Then select
`optional` in System Preferences when ready to accept authenticator logins.

## Enrol and manage

Open Edit Account → Two-factor authentication, or `user.php?op=2fa_manage`.
The core page also works when the Profile module is disabled.

Enter your current password and choose a method.

Authenticator app: scan the locally generated QR code (or enter the manual
key), and confirm a six-digit authenticator code. Setup expires after five
minutes; five incorrect confirmation codes require setup to start again.
Two browser tabs share one setup secret; only one confirmation can enrol
the account.

E-mail codes: a six-digit code is mailed to the account address, and the
token table keeps only a MAC of it under the site key, so a reader of the
database cannot recover a code by hashing all million of them; confirm
it within ten minutes. Each code works once, one is issued per minute, and
a fresh one can be requested from the page. At login the challenge page
mails a code when it opens and offers "Send a new code". This method is
weaker than an app: whoever reads the mailbox passes the step, and the
mailbox usually also resets the password. It authenticates its codes with
the site key, which sodium provisions, so a site that never had the
extension cannot offer either method; a site that has a key keeps mailing
and checking codes even if the extension is later disabled, because the
authentication is a keyed hash and only sealing needs sodium. Both methods
share recovery codes, the lockout and the administrator reset.

Plain HTTP displays a warning; use HTTPS in production.

Save the ten recovery codes immediately. They appear only in the successful
POST response, grouped for reading, and each works once. If you lose that
display, use the management page with your password and an authenticator
code or a mailed code to generate a replacement set. Existing recovery
codes are revoked.
Do not share the key or the recovery codes with support staff.

Disabling or replacing recovery codes requires your current password and
an authenticator code, a mailed code, or a recovery code. Recovery codes work while the factor is
locked and when the encryption key or sodium is unavailable. Five incorrect
codes, from an app or from e-mail, lock the factor for fifteen minutes; the
lock is not extended by retries.

Enrolment keeps the current browser signed in and invalidates other
pre-enrolment sessions and remember-me cookies. Enrolled accounts never get
remember-me cookies, even when policy is off. Disabling/resetting a factor
revokes its recovery codes and cookies and invalidates pending challenges,
but **does not end established sessions**. An administrator resetting a
factor is not performing a general sign-out-all-devices action.

## Administrator reset

In Users Admin, edit the user and follow “Reset this user’s two-factor
authentication.” Confirm with **your own administrator password**. The
action is logged and the affected user receives a best-effort email. Mail
failure does not undo the reset.
Resetting an account with no active factor simply reports that 2FA is
disabled; it does not create a row or send a reset notification.

## Back up the site key

Include the `twofactor` key file stored by XMF FileStorage under
`xoops_data/data` in the same protected backup as the database. Its filename
uses the installation's database-prefix namespace. Keep the directory out
of the public web root and preserve its access restrictions. Restoring the
database without its matching key makes authenticator secrets unreadable.

Never replace a lost key while encrypted factor rows still exist. Recovery
codes continue to work; reset affected factors and enrol again. The code
refuses to provision a replacement key while any row retains a secret.

## Emergency recovery and the upgrade wizard

The wizard cannot run the authenticator challenge in this release. Sign in
through the normal site first, or use the operator reset below when needed.
Policy `off` pauses alternate-path challenges too.

After identifying the account UID through trusted administration records:

1. Put a regular file named `2fa-reset-<uid>.txt` in `xoops_data/data`.
   Its contents must be the word `reset` (surrounding whitespace is allowed).
   Do not use PHP code or a symlink.
2. Authenticate with that account's password. Submit the challenge form,
   or authenticate through the upgrade wizard. The reset is bound to the
   password-authenticated UID, never to a request-supplied UID.
3. The file is renamed to `2fa-reset-<uid>.used` **before** the database
   reset. A pre-existing `.used` marker or a failed rename refuses the reset.
4. Check the outcome, remove the `.used` marker after resolving the incident,
   and enrol again. If the database reset fails after consumption, the file
   is renamed back to `.txt` so the same sentinel can be retried once the
   failure is repaired. Should that rename fail too, a warning is logged and
   the `.used` marker stays; remove it by hand before the next attempt.

Markers accumulate until an administrator removes them. A `.php` file
returning `true`, described in an earlier proposal, is not recognised.

## Legacy SSL popup and API access

Replace or remove any older copy of the repository-root `extras/login.php`
that an operator previously installed in a separate SSL directory. Updating
the core does not update that copy; it remains a password-only bypass.
The current popup rotates the session ID on successful password login and
directs factor-protected users to core login. If the configured core URL is
HTTP, it shows a transport warning and a link instead of redirecting silently;
the separate SSL popup URL does not prove the core site supports HTTPS.

## Verification

See `tests/integration/twofactor/README.md` for the MySQL concurrency and
request-flow suite. On the actual deployed site, confirm setup and login,
recovery, reset, Profile routing, a closed-site login and template rendering
before enabling the feature for members.
