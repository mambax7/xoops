# Multilingual sites with XOOPS 2.8

XOOPS 2.8 can show its pages in the language of each visitor. This guide is for site owners first, then for module developers.

XOOPS translates its own texts: menus, buttons, messages and notification mails. It does not translate your articles or other content. That is up to the module that stores them.

## Set up your site

1. Back up the files and the database.
2. After an upgrade, update the System module and the Profile module. This adds the settings, the Language block and the language field of the user profile.
3. Open **System > Languages** and install the languages you need. The packs come from the official [XoopsLanguages](https://github.com/XoopsLanguages) releases. This needs the PHP extensions cURL and Zip.
4. Enable the new languages. Installing a language neither enables it nor changes the default language.
5. Choose the default language.
6. Show the **Language** block, so visitors can switch.

If a pack was made for an older version of XOOPS, you are asked to accept it. Texts that it lacks appear in English.

XOOPS checks the checksum and the signature of a pack if they are published, and refuses the pack if they do not match. To verify signatures, the site needs the PHP extension Sodium and the trusted key in the constant `XOOPS_LANGUAGE_PACK_PUBLIC_KEY`.

### Change single texts

**System > Languages** also has a list of replacements for single texts. They are plain text without HTML and survive an update of the language pack.

A replacement affects texts from language constants, on the pages of the core and of modules, and texts that a module translates with the functions of XMF (`trans()` in PHP and `<{xoTrans}>` in templates). Enter the module (empty for the core), the name of the language file without `.php` as the domain (for example `global`, `user`, or `admin/users` in the module `system`), and the key. The page then shows the original text.

Some signs in a replacement of a constant change, because many pages print these texts inside HTML attributes and scripts: straight quotes appear as typographic quotes, a line break as a space, and a backslash or an equals sign as a similar sign. Web addresses keep their equals signs.

If the original text contains placeholders such as `%s`, the replacement must fit them. XOOPS checks this when you save, and again when it uses the replacement: if an update of the language pack changes the placeholders, the original text appears. `_CHARSET` and `_LANGCODE` cannot be replaced. Texts of a module that includes its language files itself, and texts of themes, do not change.

### Translate stored names

Older sites store names of blocks and settings as finished text in one language. The upgrade converts values that were never edited. For the rest, **System > Languages** lists names that XOOPS recognizes. Select them, check the suggested language key and apply. Texts you wrote yourself are not changed, unless one is identical to a text that XOOPS ships.

XOOPS saves the old values first, so you can reverse the change. The files are in `language_manager` in your `xoops_data` folder. If you let XOOPS change the files of a module as well, it saves the old ones in the temporary folder of the server, which may be emptied at any time. The page shows the name of that folder: copy the files somewhere safe. Keep both until you have checked the result.

## Which language does a visitor see?

XOOPS uses the first of these that names an enabled language:

1. the language chosen on this page, with the Language block or `?lang=` in the address
2. the language in the profile of the signed-in user
3. the language chosen earlier, which is remembered in a cookie
4. the default language of the site

New visitors have not chosen anything yet, so they see the default language. You can let them start in the language of their browser instead: switch this on under **System > Languages**. XOOPS then checks the browser between steps 3 and 4, and uses its language if it is enabled on your site.

A signed-in user who chooses a language also changes it in the profile. The administration area has its own cookie and uses only the profile, that cookie and the default language.

Notification mails use the language of the recipient, then the default language of the site, then English.

## For module developers

- **Texts in PHP and templates:** use `trans()` of the XMF module helper and the template tag `<{xoTrans}>`. Existing language constants keep working. See [Translating a Module](https://github.com/XoopsDocs/xmf-cookbook/blob/master/recipes/translating-a-module.md) in the XMF Cookbook.
- **Names in `xoops_version.php`:** write the name of the constant as a string, such as `'_MI_MYMODULE_NAME'`. XOOPS then stores the name and translates it for each visitor.
- **Content in several languages:** keep the language of the content apart from the language of the page. Use the parameter `locale` for content, because `lang` switches the language of the page.
- **A theme for your module:** add a preference with the name `theme` and the form type `theme` to `xoops_version.php`. XOOPS then shows the public pages of the module in the theme that the site owner chooses. An empty value keeps the theme of the site, and so does a theme that does not exist. The home page always keeps the theme of the site.
- **Caches:** add the language of the page to the key of everything you cache, as the RSS feed of the core does. For content with a language of its own, add the language of the content as well.
- **Your own rule for the language:** the preload event `core.i18n.resolvers` receives the negotiator, to which you can add a resolver.
- **Language menus:** see [Shared language dropdown](language-select.md).
