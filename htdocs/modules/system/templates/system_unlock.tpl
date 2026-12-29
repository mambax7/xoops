<{* The password page for a locked session, see include/unlocksession.php. Loaded as a file, not from the database. *}>
<!DOCTYPE html>
<html lang="<{$lang|escape}>" dir="<{$direction|escape}>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><{$smarty.const._US_UNLOCK_TITLE|escape}> - <{$sitename|escape}></title>
<style>
:root { color-scheme: light dark; --page: #f4f6fa; --card: #fff; --text: #1a2233; --muted: #55607a; --line: #c9d1e0; --main: #1d54a8; --on: #fff; --bad: #a3241c; }
@media (prefers-color-scheme: dark) { :root { --page: #0f1522; --card: #182233; --text: #e8edf7; --muted: #a4b0c8; --line: #3a475f; --main: #8ab6f9; --on: #0f1522; --bad: #ff9d94; } }
* { box-sizing: border-box; }
body { display: grid; min-height: 100vh; margin: 0; padding: 16px; place-items: center; background: var(--page); color: var(--text); font: 16px/1.5 system-ui, sans-serif; }
main { width: 100%; max-width: 420px; padding: 28px; border: 1px solid var(--line); border-radius: 12px; background: var(--card); }
h1 { margin: 0 0 8px; font-size: 22px; line-height: 1.3; }
p { margin: 0 0 14px; }
.site { margin: 0 0 4px; color: var(--muted); font-size: 14px; }
.note { color: var(--muted); font-size: 14px; }
.error { color: var(--bad); font-weight: 600; }
label { display: block; margin: 0 0 4px; font-weight: 600; }
input[type="password"] { width: 100%; margin: 0 0 16px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: var(--page); color: var(--text); font: inherit; }
.user { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.buttons { display: flex; flex-wrap: wrap; gap: 10px; }
button { padding: 10px 18px; border: 1px solid var(--main); border-radius: 8px; background: var(--main); color: var(--on); font: inherit; font-weight: 600; cursor: pointer; }
button[name] { background: none; color: var(--main); }
:is(input, button):focus-visible { outline: 3px solid var(--main); outline-offset: 2px; }
</style>
</head>
<body>
<main>
<p class="site"><{$sitename|escape}></p>
<h1><{$smarty.const._US_UNLOCK_HELLO|sprintf:$name|escape}></h1>
<p id="why"><{if $form}><{$smarty.const._US_UNLOCK_FORM|escape}><{else}><{$smarty.const._US_UNLOCK_PAGE|escape}><{/if}></p>
<{if $files}><p class="note"><{$smarty.const._US_UNLOCK_FILES|escape}></p><{/if}>
<{if $error}><p class="error" role="alert"><{$error|escape}></p><{/if}>
<form method="post" action="<{$action|escape}>">
<input type="hidden" name="xoops_unlock" value="1">
<input class="user" type="text" name="xoops_unlock_user" value="<{$uname|escape}>" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
<label for="pass"><{$smarty.const._US_PASSWORD|escape}></label>
<input id="pass" type="password" name="xoops_unlock_pass" autocomplete="current-password" aria-describedby="why" autofocus><{xoPasswordToggle}>
<div class="buttons">
<button type="submit"><{$smarty.const._US_UNLOCK_CONTINUE|escape}></button>
<button type="submit" name="xoops_unlock_leave" value="1"><{$smarty.const._US_UNLOCK_LEAVE|escape}></button>
</div>
<{if $form}><input type="hidden" name="xoops_unlock_form" value="1"><{/if}>
<{if $files}><input type="hidden" name="xoops_unlock_files" value="1"><{/if}>
<{foreach item=field from=$fields}>
<input type="hidden" name="<{$field.name|escape}>" value="<{$field.value|escape}>">
<{/foreach}>
</form>
</main>
<script defer src="<{xoAppUrl 'include/password-toggle.js'}>"></script>
</body>
</html>
