XOOPS 2.7.6

XOOPS 2.7.6 runs on PHP 8.2 through 8.6. It is a small maintenance release for
XOOPS 2.7.5. It repairs the upload of avatars, several administration pages and
forms in long sessions, and closes a gap in the RSS feed.

Changes in 2.7.6 (since 2.7.5)
-----------------------------------
- Uploaded avatars are saved again, both in the account of a user and under
  System > Avatars. Upload an avatar again if its image is missing.
- The RSS feed (backend.php) no longer shows guests the News articles that only
  members may read. It skips a News module that is switched off.
- Forms keep working in long sessions. The session record no longer fills up
  with form tokens.
- Profile: saving the order of the fields, the Required buttons and the Edit
  button for users work again.
- Protector: the SQL backup of the prefix manager no longer contains debug
  output, and tables whose names contain a hyphen can be copied.
- xswatch5: the Close link of the admin toolbar and the "Toolbar" entry of the
  site menu work again.
- Deleting a member no longer shows a database warning in debug mode.
- jQuery Form 4.6.1 and Alpine.js 3.17.6 contain security fixes of their
  authors. The Modern admin theme has Chart.js 4.6.3.
- The TinyMCE 7 editor speaks ten more languages: Bulgarian, French, Hebrew,
  Hungarian, Korean, Norwegian, Portuguese, Slovenian, Swedish and Thai.
- The installer no longer shows the database password on the page
  "Save Configuration".

Known limitations
-----------------------------------
Do not use the prefix manager of Protector as your only backup. The faults below
are also in 2.7.5.

- A backup made on MySQL 8 stops with an error when you import it.
- A backup cannot be imported over an existing site, because its tables refer to
  each other. Import it into an empty database.
- Copying the tables to a new prefix leaves out the table "menusitems".
- Deleting the tables of a prefix also deletes those of longer prefixes that start
  with it: "old" also deletes "old_test". The tables your site runs on are safe.

Back up your database with mysqldump, phpMyAdmin or the tool of your host.

Upgrading from 2.7.5
-----------------------------------
The database did not change, and the upgrade wizard is not needed.

1. Back up your files and your database (see "Known limitations").
2. Copy the files of htdocs over your site, without the install folder. Keep
   your mainfile.php, uploads and xoops_data.
3. Update the Profile module under System > Modules, if you use it.
4. Clear the caches under System > Maintenance.

Leave out the folder xoops_lib/vendor, above all if you updated ModuleTools or
XMF yourself: the copy in this package is the one of XOOPS 2.7.5. If your
xoops_lib is outside the web root, copy its other files to that place.

Coming from an older version, follow the section "Upgrading from 2.7.4.x".

About XOOPS 2.7.5
-----------------------------------
XOOPS 2.7.5 brought updates to the upgrade wizard, group permissions and support
for sites that display text in more than one language. See
docs/changelog.270.txt for all changes.

The bundle includes Smarty 4.6.5, ModuleTools 1.10.0, PHPMailer 7.5.0,
and TCPDF 7.0.34 with the fourteen standard PDF fonts and DejaVu Sans.
It also includes Composer Semver 3.6.2, PHP-JWT 7.3.1, Monolog 3.14.0,
Symfony Polyfill Mbstring 1.44.1, and Webmozart Assert 2.6.0.

Admin themes: Default and Transition have a light/dark toggle that remembers
your choice. Default adds dark styling for module panels, permission grids and
SCEditor. The standalone Dark theme is removed; a site that had selected it
loads Transition, where the header toggle switches dark mode on.

Download XOOPS 2.7.6 from https://github.com/XOOPS/xoops/releases/tag/v2.7.6

For full documentation on installing or upgrading XOOPS please see:
https://xoops.github.io/xoops-docs/

Changes in Beta 2 (since Beta 1)
-----------------------------------
- Control panel: the Composer Packages panel marks every bundled library whose
  installed version is covered by a published security advisory, with a link
  to the advisory. It asks Packagist at most once a day and sends the package
  names only.
- Error pages: the fatal-error page shows the message and backtrace only to a
  webmaster while debugging is enabled, and is sent with HTTP 500 instead of
  200. The debug panel and the Smarty debug console follow the debugLevel
  setting on every page, including one that a preload ends early.
- Sign-in accepts the password exactly as it was set: a password with a
  leading or trailing space, or with angle brackets, could be set but not used
  to sign in.
- xoops_data/.htaccess works on Apache 2.4 without mod_access_compat, where
  the old file caused HTTP 500 instead of 403. The shipped directories that
  had no index file get one, so Apache no longer lists their contents.
- Every page sends X-Content-Type-Options: nosniff, and the search form no
  longer puts security tokens into the search URL.
- Upgrade wizard: it asks you to confirm a current backup before the first
  patch and clears the caches again after the last one. The Smarty 4 template
  repair keeps the original template until the repaired version is complete.
  The older patches (2.0.18 to 2.5.11) no longer stop with PHP 8 errors, and
  the character set conversion keeps empty-string column defaults.
- Clearing the caches keeps the .htaccess, .user.ini, php.ini and web.config
  files a site has placed in the cache folders.
- The TinyMCE 5 and 7 image manager can delete images and categories again,
  and removes an image's file only when it lies inside the uploads folder.
- Comments: links keep a module's extra parameters intact, and a new comment
  whose thread cannot be saved shows a message instead of a PHP error.
- The file cache's garbage collection removes an entry once its own expiry has
  passed, and the cache 'lock' setting no longer stops reads with a TypeError.
- The FineUploader endpoint reports I/O failures with an HTTP error status
  instead of success, and keeps the chunks for a retry.
- The installer's path page checks again that mainfile.php, uploads and the
  xoops_data folders are writable, and no longer widens permissions to 0777.
- Text: a sanitizer extension that cannot be loaded (such as flash, removed in
  2.7.0) is skipped instead of stopping every page that shows BBCode, and an
  [img] tag works with a language pack that lacks the image texts.
- Control panel: pages that choose another template after the header raise no
  warning, the user search popup keeps every selected group across pages, and
  a failed Profile registration step shows its errors.
- XML-RPC (off by default): /xmlrpc.php parses requests again, including
  indented ones, and accepts a name or password holding a quote or backslash.
- PHP 8.6 is supported: a NUL byte in request input no longer stops a page
  with a ValueError there, and the unit and integration tests run on PHP 8.2
  through 8.6. The XML parsers raise no deprecation notices on PHP 8.4 and
  later.
- Bundled libraries: XMF 1.3.4 RC3, xoops/helpers 1.1.3,
  xoops/smartyextensions 2.0.0 Beta1, Smarty 4.6.0 (PHP 8.5 and 8.6 support),
  Monolog 3.13.0 and php-debugbar 3.8.1 are updated; composer/semver 3.6.0 and
  xoops/moduletools 1.7.2 are new. See docs/changelog.270.txt for the full
  list.

Changes in Beta 1 (since 2.7.4)
-----------------------------------
- The media uploader accepts .webp images again, and reports only the current
  file's errors when a request names several upload fields.
- The theme selector block works again after a theme was chosen through a URL,
  and the admin redirect page renders in the theme it was built for.
- Editor forms stay within the content column across themes; SCEditor toolbars
  wrap, restored drafts open visually and image previews fit.
- The upgrade wizard no longer re-applies the 2.3.3-to-2.4.0 patch after 2.7.3,
  and its Smarty 4 template repair no longer quotes across two adjacent tags;
  it also restores templates damaged by earlier runs.
- Protector writes its sanitised request values back again, matches reliable
  IPs exactly or by subnet, counts every password login against the submitted
  user name, and never drops tables of the working prefix.
- Sign-in and sessions: an expired session is refused on every lookup, a
  remember-me login starts a fresh session ID, and LDAP and Active Directory
  sign-in refuses an empty password.
- Administrator permissions are tightened in the System and Profile user
  admin, the block admin and the module list; registration and profile edits
  can no longer write rank, post-count or credential columns.
- Text handling: automatic linking works only on text between tags, BBCode
  arguments cannot rewrite an earlier tag's attribute, and Markdown rendering
  bounds its work on untrusted text.
- image.php serves a picture with the type its content decodes as, limits the
  filters applied to an edited image and sends nosniff on every response.
- Uploads strip every inner executable extension, and the file cache refuses
  keys that contain a path.
- Bundled libraries: XMF 1.3.4 (RC1 in Beta 1, RC3 in Beta 2), which tightens input
  filtering, safe serialization, search highlighting and database identifier
  quoting, and symfony/yaml 7.4.23.

Deprecated in 2.7.5
-----------------------------------
XML-RPC is deprecated and will be removed in XOOPS 2.8.0: the /xmlrpc.php
endpoint, its xmlrpc_enabled setting, and the Blogger, MetaWeblog, MovableType
and XOOPS API classes in class/xml/rpc. The endpoint is off by default. A site
that has enabled it keeps a working endpoint throughout 2.7.x and should plan
for another way to publish before upgrading to 2.8.0.

Upgrading from 2.7.4.x or a 2.7.5 beta or release candidate
---------------------------------------------------------
Back up the files and database and take the site offline. Preserve your
configuration, uploads, data and local changes. Update the active xoops_lib
even if it is outside the web root. Replace its vendor directory with a
clean copy from the release. Do not merge the two vendor directories.

Copy the remaining htdocs files and the full upgrade folder to the site root.
From 2.7.4.2, sign in again as an administrator on the first request.
Open /upgrade/ even after RC1 or RC2. Apply any pending steps. The wizard
checks the tokens table index, the stock xoops_data/.htaccess file and
retired vendor files. Review the theme asset choices and select Finish.

Follow the wizard's instructions to remove the upgrade folder. Remove the
install directory if present. Update System and any other modules indicated,
then clear the caches under System > Maintenance. Check the site before
reopening it.

- Theme and module templates: the xoops/smartyextensions 2.0.0 plugins
  sanitize_url, linkify, pretty_print_json, format_phone_number, format_date,
  relative_time, format_currency, number_format, mask_email and datetime_diff,
  the direct output of xo_get_config and get_session_data, and <{asset_url}>
  of xoops/helpers now HTML-escape their own output. Remove any |escape after
  them, or the output is double-encoded. linkify takes plain text and shows
  HTML passed to it as text.
- A module script that outputs CSS or JavaScript through the XOOPS bootstrap
  must send the matching Content-Type header, because every page now carries
  X-Content-Type-Options: nosniff. Static files are served by the web server:
  add the header there too (Apache: Header always set X-Content-Type-Options
  "nosniff").
- XOOPS 2.7.5 bundles xoops/moduletools 1.10.0. ModuleTools provides
  reusable services under Xoops\ModuleTools\ without requiring an installed or
  active module.
- If xoopsconfig.php sets 'xmlrpc_enabled' => true, /xmlrpc.php now answers
  calls; until this release it rejected every request. Leave the setting off
  if you do not use XML-RPC.

- Module developers: XMF 1.3.4 rejects some input that 1.3.3 accepted.
  Xmf\Module\Helper\Session no longer stores or returns objects and enums, so
  store scalars and arrays. Xmf\Security\Serializer rejects a stored object or
  enum unless its class is passed as allowed. HTML accepted through
  Xmf\Request with MASK_ALLOW_HTML keeps link and image addresses only when
  they are relative or use http, https or mailto, so data:, tel: and ftp:
  addresses are removed. Xmf\Database\Tables::executeQueue() needs
  executeQueue(true) to write from a GET request. Release notes:
  https://github.com/XOOPS/xmf/releases/tag/v1.3.4-RC3

- If your site used the Dark admin theme, it now loads Transition; switch dark
  mode on with the toggle in the header. The leftover
  modules/system/themes/dark folder is no longer offered in the theme selector
  and can be deleted.
- If you copied extras/login.php (the SSL popup login) somewhere on your site,
  replace that copy: updating the core does not patch it.
- A site running a custom template set should re-import it, as for any core
  template change.

Upgrading from 2.7.3 or earlier
-----------------------------------
Copy the new files over the web root and run the upgrade wizard. From 2.7.3 it
creates the user_2fa table and the two-factor preference, registers the
SCEditor emoticons as smileys, and adds the Editors preferences. No
mainfile.php changes are needed. Follow the 2.7.4.x instructions above as well.
Replace any copy of extras/login.php because an older copy skips the
two-factor step.

- Two-factor authentication needs the PHP sodium extension; the wizard reports
  whether it is available. Operations notes, including key backup and the
  locked-out administrator procedure, are in docs/2fa-operations.md.
- Every remembered device logs in once more after the upgrade: remember-me
  tokens now carry a fingerprint of the password, and older tokens have none.
- An upgraded site keeps its current editor settings; SCEditor becomes the
  default editor only on a fresh install. To get SCEditor's MP3 button, set
  'mp3' => 1 in xoops_data/configs/textsanitizer/config.php.

If Finish is disabled
---------------------
If the wizard lists patch folders it could not load, compare each one with
the upgrade folder in the release package. Move leftover folders from older
releases outside the web root. For a folder in the current package, restore
the complete folder, including index.php, and check that PHP can read it.
Reload the wizard, run any remaining patches and choose Finish. Keep the
upgrade folder in place until the wizard verifies all required patches.

Locked out by Protector
-----------------------------------
For a temporary ban, wait for it to expire. If another administrator can
sign in, ask them to correct the affected list in Protector > Protect Center.
Adding a reliable IP does not clear an existing ban.

For server-side recovery, first restrict access to the site at the web
server. Look in XOOPS_VAR_PATH/protector/ (usually xoops_data/protector/).
Protect Center shows the exact paths. Both names end in the same six
hexadecimal characters for your installation.

- badipsXXXXXX holds blocked addresses. Check it if Protector reports BAD_IP.
- group1ipsXXXXXX limits Group 1 administrator access. Check it if Protector
  says the account is disabled for your IP.

Back up the affected file outside the web root. Restore a known good copy
for this site if available. Otherwise, temporarily rename only that file.
This lifts the entire restriction for that list. With web access still
restricted, sign in and rebuild the list in Protect Center using the backup
as a reference. Preserve unrelated entries and include your current IP in
any nonempty Group 1 list. Check both lists and verify administrator access
before reopening the site.

Debugbar module
-----------------------------------
The Debugbar module is not included in the XOOPS Core download. The
php-debugbar/php-debugbar library remains bundled in xoops_lib so the standalone
module works without a separate Composer installation.

Download the current Debugbar module release from:
https://github.com/XoopsModules27x/debugbar/releases/latest

Copy the included debugbar directory to htdocs/modules/debugbar, then install or
update it from System Admin -> Modules. Existing Debugbar users should replace
the module files and run Update; uninstalling first is not required.

Languages
-----------------------------------
XOOPS is available in 37 community translations, maintained at:
https://github.com/XoopsLanguages

See docs/TRANSLATIONS.md for the full list of languages and the current release
page for each language pack. Language packs are published independently, so
check each release page for its declared XOOPS compatibility.

See docs/lang_diff.txt for the English language changes in 2.7.5.
Changing the site language leaves existing block titles in the installation
language. Edit those titles in Blocks administration.

Help wanted: please help us find and fix translation errors, and help us add
and review more languages. Every correction makes XOOPS better worldwide.

How to contribute
-----------------------------------
Bug reports and feature requests: https://github.com/XOOPS/xoops/issues
Patch and enhancement: https://github.com/XOOPS/xoops/blob/2.7.x/CONTRIBUTING.md
Documentation: https://xoops.github.io/xoops-docs/
Support Forums: https://xoops.org/modules/newbb/

Thank you
-----------------------------------
Thank you to everyone who submitted pull requests, reported issues, tested the
release packages, translated strings, reviewed security findings, and kept the
conversation going on the forums and on GitHub throughout the 2.7.5 cycle.

* And a standing THANK-YOU to **[JetBrains](https://www.jetbrains.com/)** for the complimentary [PhpStorm](https://www.jetbrains.com/phpstorm/) licenses that power the core team's development.


XOOPS Development Team
2026-12-21
