<?php

define('_AM_XMF_MODULE_NOTFOUND','Please install or reactivate %1$s module. Minimum version required: %2$s');
define('_AM_XMF_MODULE_VERSION','Minimum %1$s module version required: %2$s (your version is %3$s)');
define('_AM_XMF_MODULE_INSTALLED', 'The module \'%s\' is installed!');
define('_AM_XMF_MODULE_NOT_INSTALLED', 'The module \'%s\' is not installed!');

define('_DB_XMF_TABLE_IS_NOT_DEFINED','Table is not defined');

// Permission pages (matrix). Keep %d, %1$d and %2$d; %1$d = granted, %2$d = all
define('_AM_XMF_PERM_SAVED', '%d permission changes saved.');
define('_AM_XMF_PERM_FAILED', 'The permissions could not be saved.');
define('_AM_XMF_PERM_INCOMPLETE', 'Nothing was saved: the form has more fields than the server accepts (max_input_vars).');
define('_AM_XMF_PERM_USERS', 'Individual user permissions');
define('_AM_XMF_PERM_USERS_DESC', 'Enter a UID or username on a blank row. Grant adds a permission beyond the user\'s groups; Deny removes it even when a group grants it.');
define('_AM_XMF_PERM_USERS_ITEM', 'Users of');
define('_AM_XMF_PERM_USER', 'User');
define('_AM_XMF_PERM_INHERITED', 'This item uses inherited rights. Switch on "Own rights" in its row above to edit it here.');
define('_AM_XMF_PERM_FILTER', 'Filter items…');
define('_AM_XMF_PERM_EXPAND', 'Expand all');
define('_AM_XMF_PERM_COLLAPSE', 'Collapse all');
define('_AM_XMF_PERM_FLIP', 'Swap rows and columns');
define('_AM_XMF_PERM_COPY', 'Copy');
define('_AM_XMF_PERM_TO', 'to');
define('_AM_XMF_PERM_APPLY', 'Apply');
define('_AM_XMF_PERM_ITEM', 'Item');
define('_AM_XMF_PERM_GROUP', 'Group');
define('_AM_XMF_PERM_GRANTED', '%1$d of %2$d granted');
define('_AM_XMF_PERM_CHANGE', '%d unsaved change');
define('_AM_XMF_PERM_CHANGES', '%d unsaved changes');
define('_AM_XMF_PERM_DISCARD', 'Discard');
define('_AM_XMF_PERM_SAVE', 'Save all changes');
define('_AM_XMF_PERM_LEAVE', 'You have unsaved permission changes.');
define('_AM_XMF_PERM_LOCKED', 'Always granted');
define('_AM_XMF_PERM_EXCLUDED', 'Not available for this group');
define('_AM_XMF_PERM_NO_ITEMS', 'Nothing to set here yet.');
define('_AM_XMF_PERM_OWN', 'Own rights');
define('_AM_XMF_PERM_OWN_HINT', 'Off: uses the rights of its parent or the defaults (shown greyed).');
define('_AM_XMF_PERM_UID', 'UID');
define('_AM_XMF_PERM_UNAME', 'Username');
define('_AM_XMF_PERM_GRANT', 'Grant');
define('_AM_XMF_PERM_DENY', 'Deny');
