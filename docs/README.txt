XOOPS 2.8.0

This is a test version of XOOPS 2.8.0. Do not use it on a live site. Try it on
a copy of your site, and tell us what does not work.

docs/changelog.280.txt names all changes. docs/lang_diff.txt lists the changed
English texts for translators.

Download:       https://github.com/XOOPS/xoops/releases
Documentation:  https://xoops.github.io/xoops-docs/

What you need
-----------------------------------
- PHP 8.4, 8.5 or 8.6.
- MySQL 8.4 or higher, or MariaDB 10.11 or higher. The installer and the upgrade
  refuse older servers. The upgrade does so before it changes anything.
- The PHP extension sodium, if you want to use two-factor authentication.

XOOPS 2.7.x stays the version for live sites and for servers with PHP 8.2 or
8.3.

What is new
-----------------------------------
- Languages: System > Languages installs language packs, switches languages on
  and off, and lets you correct texts for your site. Visitors change the
  language with the Language block; members choose theirs in the profile.
- Administration: a new Modern is the standard theme on new sites. Its start
  page shows first what needs you. One search (Ctrl+K) finds pages, settings
  and content. It has a dark mode and works on phones.
- Sign-in: XOOPS asks "Are you still here?" before the time ends, and keeps
  what you were typing.
- Support Snapshot: one page shows what needs attention on the site, and why.
  The report can go into a forum post without passwords or server paths.
- Smarty 5 replaces Smarty 4.
- New sites store all tables of the core as InnoDB.

New installation
-----------------------------------
1. Copy the contents of htdocs to your web server.
2. For more safety, move xoops_data and xoops_lib to a place outside the web
   root. The installer asks for their new location.
3. Create an empty database.
4. Open the address of your site in a browser and follow the installer.
5. Delete the folder install when the installer has finished.

Upgrading from 2.7.x
-----------------------------------
1. Make a copy of all files and of the database. Check that you can restore it.
2. Update the modules and themes to versions for XOOPS 2.8. Their templates
   must work with Smarty 5: templates that use removed features, such as
   <{php}>, need an update first. The check in step 6 names them.
3. Take the site offline.
4. Replace the folder vendor in xoops_lib as a whole. Do not mix the old and
   the new one. Your xoops_lib can be outside the web root.
5. Copy the other new files over the old ones, and the folder upgrade into the
   root of the site. Keep mainfile.php, uploads, xoops_data and your own
   changes. The new robots.txt replaces the old one: keep your own if you have
   changed it.
6. Sign in as an administrator, open /upgrade/ and follow the wizard. It first
   checks the templates, then runs the steps that your site needs.
7. Update the System module, then the other modules that the list of modules
   names. Clear the caches under System > Maintenance.
8. Delete the folders upgrade and install. Test the site, then open it again.

An update does not delete files. These are no longer part of XOOPS; delete them
on the site:

- xmlrpc.php and class/xml/rpc: XML-RPC was off by default.
- xoops_lib/libs/altsys: keep it only if an old module needs it.
- class/xoopseditor/tinymce5: choose another editor first.
- modules/system/themes/transition and modules/system/themes/dark: sites that
  used them get Modern. The theme Default stays.

A css/custom.css written for the earlier Modern theme is not loaded. Put your
own rules into css/site.css of the theme.

Upgrading from 2.5.11
-----------------------------------
Go to the newest 2.7 release first, test the site, and then go on to 2.8. This
way you see which step causes a problem. The check before the upgrade can name
two old files in modules/system/templates: system_imagemanager.html and
system_imagemanager2.html. Newer versions do not use them. Delete both and
repeat the check.

Two-factor authentication
-----------------------------------
docs/2fa-operations.md explains the setup, the backup of the key and the help
for an administrator who is locked out.

If Finish is disabled
-----------------------------------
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

For developers
-----------------------------------
- htdocs/modules/system/themes/modern/README.md: numbers of a module on the start page
- docs/multilingual-integration.md: texts and languages
- htdocs/xoops_lib/README.md: Composer and the bundled libraries
- Debugbar is a module of its own:
  https://github.com/XoopsModules27x/debugbar/releases/latest

Help us
-----------------------------------
Bug reports:    https://github.com/XOOPS/xoops/issues
Changes:        https://github.com/XOOPS/xoops/blob/2.8.x/CONTRIBUTING.md
Translations:   https://github.com/XoopsLanguages and docs/TRANSLATIONS.md
Forums:         https://xoops.org/modules/newbb/

With a bug report, please send the text of System > Support Snapshot.

Thank you to everyone who tests, translates, reports and writes code, and to
JetBrains (https://www.jetbrains.com/) for the PhpStorm licenses of the core
team.

XOOPS Development Team
