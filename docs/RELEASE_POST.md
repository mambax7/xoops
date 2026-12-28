# XOOPS 2.8.0 Beta 1

**This is a test release. Do not use it on a live site.** For live sites, use [XOOPS 2.7.7](https://github.com/XOOPS/xoops/releases/tag/v2.7.7).

Beta 1 brings the new Modern administration, sign-ins that do not lose your work, and an upgrade that checks your templates for Smarty 5.

## What's new since Alpha 4

- **New admin theme:** the new Modern is the standard on new sites. Its start page shows first what needs attention, then real numbers and what happened lately. One search (Ctrl+K) finds pages, settings and content. Each kind of content has its own color, and every administrator chooses the appearance: light or dark, six colors, larger text, and which parts the start page shows. It works on phones and in right-to-left languages. The Default theme stays; Transition is no longer included, and the upgrade selects Modern on sites that used it.
- **Longer sign-ins:** administrators stay signed in for 4 hours after their last click (**Preferences → General Settings**, 1 to 12 hours). Before the time ends, XOOPS asks "Are you still here?". Afterwards, only the password is needed, and an open form is kept. This also works for members.
- **Template check in the upgrade:** it names each theme and module, says what stops now and what can wait, and repairs much of it with one button. It keeps a copy of every file it changes.
- **InnoDB for all core tables on new sites.** A crash of the server no longer damages them. Existing sites keep their tables for now; the upgrade to 2.8.0 final will convert them.
- **Warning before a module is installed or updated** when it asks for a newer PHP or XOOPS than the site has. You can still continue at your own risk.
- **One look for the core modules:** Private Messaging, User Profile and Protector use the same tabs, start page and search as the other new modules.
- **A module that cannot be loaded no longer stops the whole site.** XOOPS leaves it out and names it on the first page of the administration.

## What's fixed

- Templates can use common PHP functions again, such as `<{$name|ucwords}>`.
- Forms can be sent when another tab opens pages of the site at the same time. Before, "No valid token found" appeared.
- The length of a text is counted in characters, so names with umlauts or in Greek, Russian, Arabic or Chinese fit into their fields.
- Small copies of PNG images keep their background.
- The installer shows the error of a step that fails and can repeat it.
- Protector can be translated under **System → Languages**, and Support Snapshot is in the menu from the start. These were the known issues of Alpha 4.
- Some weaker areas are improved.

## Before you test

- **PHP 8.4 or higher** is required.
- **MySQL 8.4 or MariaDB 10.11 or higher** is required, new in Beta 1. Check the version first: with an older server, the upgrade stops before it changes the database, but the new files are already in place by then.
- **Smarty 5 replaces Smarty 4.** Templates that use removed Smarty features need an update; the upgrade shows which.
- **`altsys` and XML-RPC are removed.** Delete `xmlrpc.php` and `class/xml/rpc` in any case. Delete `xoops_lib/libs/altsys` too, unless an old module still needs it.
- **`robots.txt` is new** and lets search engines load images and styles. If you have changed yours, keep it and add the new rules.
- **Own rules for Modern** belong in `css/site.css`. An earlier `css/custom.css` is not loaded any more.
- **New texts are in English** until the language packs contain them.

## Downloads

- **New site:** `xoops-2.8.0-beta1.zip`
- **Upgrade:** `xoops-2.8.0-beta1-upgrade.zip`, without the folders `install`, `uploads` and `xoops_data`

Do not use GitHub's "Source code" archives: they don't contain the PHP libraries. `SHA256SUMS` lists the checksums and `PACKAGES.txt` the included libraries.

## Upgrading a copy of a 2.7.7 site or an Alpha

1. Back up the files and the database, and work on a copy of the site.
2. Look for versions of your modules and themes that run on XOOPS 2.8, and have them ready.
3. Unpack the upgrade package and copy the new files over the old ones. Keep your own `mainfile.php`, uploads and data.
   - Copy the folder `upgrade` into the main folder of the site.
   - If you have moved `xoops_lib` out of the web folder, copy the new `xoops_lib` files only to that place (`XOOPS_PATH` in `mainfile.php`), not into the web folder.
   - Replace the folder `vendor` in `xoops_lib` with the new one; do not merge the two.
   - Only if you have added libraries with your own `xoops_lib/composer.json`: a file from 2.7 would bring Smarty 4 back. Start again from the new `composer.dist.json` and `composer.dist.lock`, add your libraries, and run Composer.
4. Copy the new versions of your modules and themes.
5. Open `/upgrade/` and follow the wizard.
6. Update the System module, then your other modules, and clear the caches.

The [Install & Upgrade Guide](https://xoops.gitbook.io/xoops-install-upgrade/) covers 2.7 and 2.8.

See the [full changelog](https://github.com/XOOPS/xoops/blob/v2.8.0-beta1/docs/changelog.280.txt). Please [report what breaks](https://github.com/XOOPS/xoops/issues).
