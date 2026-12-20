<?php declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

$define = static function (string $name, mixed $value): void {
    if (!\defined($name)) {
        \define($name, $value);
    }
};

$define('_CO_MTOOLS_GDLIBSTATUS', 'GD library support: ');
$define('_CO_MTOOLS_GDLIBVERSION', 'GD Library version: ');
$define('_CO_MTOOLS_GDOFF', "<span style='font-weight: bold;'>Disabled</span> (No thumbnails available)");
$define('_CO_MTOOLS_GDON', "<span style='font-weight: bold;'>Enabled</span> (Thumbsnails available)");
$define('_CO_MTOOLS_IMAGEINFO', 'Server status');
$define('_CO_MTOOLS_MAXPOSTSIZE', 'Max post size permitted (post_max_size directive in php.ini): ');
$define('_CO_MTOOLS_MAXUPLOADSIZE', 'Max upload size permitted (upload_max_filesize directive in php.ini): ');
$define('_CO_MTOOLS_MEMORYLIMIT', 'Memory limit (memory_limit directive in php.ini): ');
$define('_CO_MTOOLS_METAVERSION', "<span style='font-weight: bold;'>Downloads meta version:</span> ");
$define('_CO_MTOOLS_OFF', "<span style='font-weight: bold;'>OFF</span>");
$define('_CO_MTOOLS_ON', "<span style='font-weight: bold;'>ON</span>");
$define('_CO_MTOOLS_SERVERPATH', 'Server path to XOOPS root: ');
$define('_CO_MTOOLS_SERVERUPLOADSTATUS', 'Server uploads status: ');
$define('_CO_MTOOLS_SPHPINI', "<span style='font-weight: bold;'>Information taken from PHP ini file:</span>");
$define('_CO_MTOOLS_UPLOADPATHDSC', 'Note. Upload path *MUST* contain the full server path of your upload folder.');

$define('_CO_MTOOLS_PRINT', "<span style='font-weight: bold;'>Print</span>");
$define('_CO_MTOOLS_PDF', "<span style='font-weight: bold;'>Create PDF</span>");

$define('_CO_MTOOLS_UPGRADEFAILED0', "Update failed - couldn't rename field '%s'");
$define('_CO_MTOOLS_UPGRADEFAILED1', "Update failed - couldn't add new fields");
$define('_CO_MTOOLS_UPGRADEFAILED2', "Update failed - couldn't rename table '%s'");
$define('_CO_MTOOLS_ERROR_COLUMN', 'Could not create column in database : %s');
$define('_CO_MTOOLS_ERROR_BAD_XOOPS', 'This module requires XOOPS %s+ (%s installed)');
$define('_CO_MTOOLS_ERROR_BAD_PHP', 'This module requires PHP version %s+ (%s installed)');
$define('_CO_MTOOLS_ERROR_TAG_REMOVAL', 'Could not remove tags from Tag Module');

$define('_CO_MTOOLS_' . 'FOLDERS_DELETED_OK', 'Upload Folders have been deleted');

// Error Msgs
$define('_CO_MTOOLS_' . 'ERROR_BAD_DEL_PATH', 'Could not delete %s directory');
$define('_CO_MTOOLS_' . 'ERROR_BAD_REMOVE', 'Could not delete %s');
$define('_CO_MTOOLS_' . 'ERROR_NO_PLUGIN', 'Could not load plugin');

//Help
$define('_CO_MTOOLS_' . 'DIRNAME', 'mtools');
$define('_CO_MTOOLS_' . 'HELP_HEADER', __DIR__ . '/help/helpheader.tpl');
$define('_CO_MTOOLS_' . 'BACK_2_ADMIN', 'Back to Administration of ');
$define('_CO_MTOOLS_' . 'OVERVIEW', 'Overview');

//\define('_CO_MTOOLS_HELP_DIR', __DIR__);

//help multipage
$define('_CO_MTOOLS_' . 'DISCLAIMER', 'Disclaimer');
$define('_CO_MTOOLS_' . 'LICENSE', 'License');
$define('_CO_MTOOLS_' . 'SUPPORT', 'Support');

//Sample Data
$define('_CO_MTOOLS_' . 'GENERATE_DATA', 'Generate test data');
$define('_CO_MTOOLS_' . 'GENERATE_COUNT', 'Number of records');
$define('_CO_MTOOLS_' . 'GENERATE_LANGUAGE', 'Language');
$define('_CO_MTOOLS_' . 'GENERATE_SEED', 'Seed (optional)');
$define('_CO_MTOOLS_' . 'GENERATE_ADD', 'Add');
$define('_CO_MTOOLS_' . 'GENERATE_REPLACE', 'Replace');
$define('_CO_MTOOLS_' . 'GENERATE_NO_TEXT', 'no text generator for this language');
$define('_CO_MTOOLS_' . 'GENERATE_INVALID', 'Invalid generation options.');
$define('_CO_MTOOLS_' . 'GENERATE_EXPIRED', 'Invalid or expired form. Open the form again.');
$define('_CO_MTOOLS_' . 'GENERATE_DELETE', 'Replace deletes all existing rows in these tables.');
$define('_CO_MTOOLS_' . 'GENERATE_NO_ROLLBACK', 'These writes cannot be rolled back.');
$define('_CO_MTOOLS_' . 'GENERATE_CONFIRM', 'Confirm replacement');
$define('_CO_MTOOLS_' . 'GENERATE_SUCCESS', 'Generated %d rows with seed %d.');
$define('_CO_MTOOLS_IMPORT_UPLOAD_FAILED', 'No rows were changed. Could not copy sample uploads to %s.');
$define('_CO_MTOOLS_IMPORT_FILE_RECOVERY', 'Check these completed file writes against your pre-import backup and restore them if needed: %s');
$define('_CO_MTOOLS_' . 'DATASET_SET', 'Data set');
$define('_CO_MTOOLS_' . 'DATASET_ROWS', 'rows');
$define('_CO_MTOOLS_' . 'DATASET_IMPORT', 'Import Sample Data');
$define('_CO_MTOOLS_' . 'DATASET_EXPORT', 'Export Tables to YAML');
$define('_CO_MTOOLS_' . 'DATASET_EXPORT_NOTE', 'Exports are stored in a public folder of the module and should contain sample data only.');
$define('_CO_MTOOLS_' . 'DATASET_LABEL', 'Export label (optional)');
$define('_CO_MTOOLS_' . 'DATASET_DELETE', 'Delete this data set');
$define('_CO_MTOOLS_' . 'DATASET_EXPIRED', 'Invalid or expired form. Open the form again.');
$define('_CO_MTOOLS_' . 'DATASET_PROTECTED', 'Only a local export can be deleted.');
$define('_CO_MTOOLS_' . 'DATASET_REMOVE', 'Delete %s and its own uploads?');
$define('_CO_MTOOLS_' . 'DATASET_REPLACE', 'Import %s? This deletes ALL current module data. MyISAM changes cannot be rolled back.');
$define('_CO_MTOOLS_' . 'DATASET_MISMATCH', 'The sample uses module version %s. The installed version is %s.');
$define('_CO_MTOOLS_' . 'DATASET_NO_FILES', 'This set has no uploads. Referenced files may be missing.');
$define('_CO_MTOOLS_' . 'DATASET_CONFIRM', 'Confirm');
$define('_CO_MTOOLS_' . 'DATASET_DELETED', 'Data set removed.');
$define('_CO_MTOOLS_' . 'DATASET_RETRY', 'Retry deletion of');
$define('_CO_MTOOLS_' . 'LOAD_SAMPLEDATA', 'Import Sample Data (will delete ALL current data)');
$define('_CO_MTOOLS_' . 'LOAD_SAMPLEDATA_CONFIRM', 'Are you sure to Import Sample Data? (It will delete ALL current data)');
$define('_CO_MTOOLS_' . 'LOAD_SAMPLEDATA_SUCCESS', 'Sample Date imported  successfully');
$define('_CO_MTOOLS_' . 'LOAD_SAMPLEDATA_COPYFAIL', 'Sample data rows were imported, but these folders could not be copied (copying files requires a webmaster): %s');
$define('_CO_MTOOLS_' . 'SAVE_SAMPLEDATA', 'Export Tables to YAML');
$define('_CO_MTOOLS_' . 'SAVE_SAMPLEDATA_SUCCESS', 'Export Tables to YAML successfully');
$define('_CO_MTOOLS_' . 'CLEAR_SAMPLEDATA', 'Clear Sample Data');
$define('_CO_MTOOLS_' . 'CLEAR_SAMPLEDATA_OK', 'The Sample Data has been cleared');
$define('_CO_MTOOLS_' . 'CLEAR_SAMPLEDATA_CONFIRM', 'Are you sure to Clear Sample Data? (It will delete ALL current data)');
$define('_CO_MTOOLS_' . 'EXPORT_SCHEMA', 'Export DB Schema to YAML');
$define('_CO_MTOOLS_' . 'EXPORT_SCHEMA_SUCCESS', 'Export DB Schema to YAML was a success');
$define('_CO_MTOOLS_' . 'EXPORT_SCHEMA_ERROR', 'ERROR: Export of DB Schema to YAML failed');
$define('_CO_MTOOLS_' . 'SHOW_SAMPLE_BUTTON', 'Show Sample Button?');
$define('_CO_MTOOLS_' . 'SHOW_SAMPLE_BUTTON_DESC', 'If yes, the "Add Sample Data" button will be visible to the Admin. It is Yes as a default for first installation.');
$define('_CO_MTOOLS_' . 'HIDE_SAMPLEDATA_BUTTONS', 'Hide the Import buttons');
$define('_CO_MTOOLS_' . 'SHOW_SAMPLEDATA_BUTTONS', 'Show the Import buttons');

$define('_CO_MTOOLS_' . 'LOAD_SAMPLEDATA_FAILURE', 'Sample Date import failed');

$define('_CO_MTOOLS_' . 'CONFIRM', 'Confirm');

//letter choice
$define('_CO_MTOOLS_' . 'BROWSETOTOPIC', "<span style='font-weight: bold;'>Browse items alphabetically</span>");
$define('_CO_MTOOLS_' . 'OTHER', 'Other');
$define('_CO_MTOOLS_' . 'ALL', 'All');

// block defines
$define('_CO_MTOOLS_' . 'ACCESSRIGHTS', 'Access Rights');
$define('_CO_MTOOLS_' . 'ACTION', 'Action');
$define('_CO_MTOOLS_' . 'ACTIVERIGHTS', 'Active Rights');
$define('_CO_MTOOLS_' . 'BADMIN', 'Block Administration');
$define('_CO_MTOOLS_' . 'BLKDESC', 'Description');
$define('_CO_MTOOLS_' . 'CBCENTER', 'Center Middle');
$define('_CO_MTOOLS_' . 'CBLEFT', 'Center Left');
$define('_CO_MTOOLS_' . 'CBRIGHT', 'Center Right');
$define('_CO_MTOOLS_' . 'SBLEFT', 'Left');
$define('_CO_MTOOLS_' . 'SBRIGHT', 'Right');
$define('_CO_MTOOLS_' . 'SIDE', 'Alignment');
$define('_CO_MTOOLS_' . 'TITLE', 'Title');
$define('_CO_MTOOLS_' . 'VISIBLE', 'Visible');
$define('_CO_MTOOLS_' . 'VISIBLEIN', 'Visible In');
$define('_CO_MTOOLS_' . 'WEIGHT', 'Weight');

$define('_CO_MTOOLS_' . 'PERMISSIONS', 'Permissions');
$define('_CO_MTOOLS_' . 'BLOCKS', 'Blocks Admin');
$define('_CO_MTOOLS_' . 'BLOCKS_DESC', 'Blocks/Group Admin');

$define('_CO_MTOOLS_' . 'BLOCKS_MANAGMENT', 'Manage');
$define('_CO_MTOOLS_' . 'BLOCKS_ADDBLOCK', 'Add a new block');
$define('_CO_MTOOLS_' . 'BLOCKS_EDITBLOCK', 'Edit a block');
$define('_CO_MTOOLS_' . 'BLOCKS_CLONEBLOCK', 'Clone a block');

//myblocksadmin
$define('_CO_MTOOLS_' . 'AGDS', 'Admin Groups');
$define('_CO_MTOOLS_' . 'BCACHETIME', 'Cache Time');
$define('_CO_MTOOLS_' . 'BLOCKS_ADMIN', 'Blocks Admin');
$define('_CO_MTOOLS_' . 'UPDATE_SUCCESS', 'Update successful');

//Template Admin
$define('_CO_MTOOLS_' . 'TPLSETS', 'Template Management');
$define('_CO_MTOOLS_' . 'GENERATE', 'Generate');
$define('_CO_MTOOLS_' . 'FILENAME', 'File Name');

//Menu
$define('_CO_MTOOLS_' . 'ADMENU_MIGRATE', 'Migrate');
$define('_CO_MTOOLS_' . 'FOLDER_YES', 'Folder "%s" exist');
$define('_CO_MTOOLS_' . 'FOLDER_NO', 'Folder "%s" does not exist. Create the specified folder with CHMOD 777.');
$define('_CO_MTOOLS_' . 'SHOW_DEV_TOOLS', 'Show Development Tools Button?');
$define('_CO_MTOOLS_' . 'SHOW_DEV_TOOLS_DESC', 'If yes, the "Migrate" Tab and other Development tools will be visible to the Admin.');
$define('_CO_MTOOLS_' . 'ADMENU_FEEDBACK', 'Feedback');
$define('_CO_MTOOLS_' . 'MIGRATE_OK', 'Database migrated to current schema.');
$define('_CO_MTOOLS_' . 'MIGRATE_WARNING', 'Warning! This is intended for developers only. Confirm write schema file from current database.');
$define('_CO_MTOOLS_' . 'MIGRATE_SCHEMA_OK', 'Current schema file written');

//Latest Version Check
$define('_CO_MTOOLS_' . 'NEW_VERSION', 'New Version: ');

//DirectoryChecker
$define('_CO_MTOOLS_' . 'AVAILABLE', "<span style='color: green;'>Available</span>");
$define('_CO_MTOOLS_' . 'NOTAVAILABLE', "<span style='color: red;'>Not available</span>");
$define('_CO_MTOOLS_' . 'NOTWRITABLE', "<span style='color: red;'>Should have permission ( %d ), but it has ( %d )</span>");
$define('_CO_MTOOLS_' . 'CREATETHEDIR', 'Create it');
$define('_CO_MTOOLS_' . 'SETMPERM', 'Set the permission');
$define('_CO_MTOOLS_' . 'DIRCREATED', 'The directory has been created');
$define('_CO_MTOOLS_' . 'DIRNOTCREATED', 'The directory cannot be created');
$define('_CO_MTOOLS_' . 'PERMSET', 'The permission has been set');
$define('_CO_MTOOLS_' . 'PERMNOTSET', 'The permission cannot be set');

//FileChecker
//\define('_CO_MTOOLS_AVAILABLE', "<span style='color: green;'>Available</span>");
//\define('_CO_MTOOLS_NOTAVAILABLE', "<span style='color: red;'>Not available</span>");
//\define('_CO_MTOOLS_NOTWRITABLE', "<span style='color: red;'>Should have permission ( %d ), but it has ( %d )</span>");
//\define('_CO_MTOOLS_COPYTHEFILE', 'Copy it');
//\define('_CO_MTOOLS_CREATETHEFILE', 'Create it');
//\define('_CO_MTOOLS_SETMPERM', 'Set the permission');

$define('_CO_MTOOLS_FILECOPIED', 'The file has been copied');
$define('_CO_MTOOLS_FILENOTCOPIED', 'The file cannot be copied');

//\define('_CO_MTOOLS_PERMSET', 'The permission has been set');
//\define('_CO_MTOOLS_PERMNOTSET', 'The permission cannot be set');

//image config
$define('_CO_MTOOLS_CONFIG_EXT_IMAGE', 'EXTERNAL Image configuration');

$define('_CO_MTOOLS_CONFIG_STYLING_START', '<span style="color: #FF0000; font-size: Small;  font-weight: bold;">:: ');
$define('_CO_MTOOLS_CONFIG_STYLING_END', ' ::</span> ');
$define('_CO_MTOOLS_CONFIG_STYLING_DESC_START', '<span style="color: #FF0000; font-size: Small;">');
$define('_CO_MTOOLS_CONFIG_STYLING_DESC_END', '</span> ');

$define('_CO_MTOOLS_PREFERENCE_BREAK_CONFIG_IMAGE', constant('_CO_MTOOLS_CONFIG_STYLING_START') . constant('_CO_MTOOLS_CONFIG_EXT_IMAGE') . constant('_CO_MTOOLS_CONFIG_STYLING_END'));
$define('_CO_MTOOLS_IMAGE_WIDTH', 'Image Display Width');
$define('_CO_MTOOLS_IMAGE_WIDTH_DSC', 'Display width for image');
$define('_CO_MTOOLS_IMAGE_HEIGHT', 'Image Display Height');
$define('_CO_MTOOLS_IMAGE_HEIGHT_DSC', 'Display height for image');
$define('_CO_MTOOLS_IMAGE_CONFIG', '<span style="color: #FF0000; font-size: Small;  font-weight: bold;">--- EXTERNAL Image configuration ---</span> ');
$define('_CO_MTOOLS_IMAGE_CONFIG_DSC', '');
$define('_CO_MTOOLS_IMAGE_UPLOAD_PATH', 'Image Upload path');
$define('_CO_MTOOLS_IMAGE_UPLOAD_PATH_DSC', 'Path for uploading images');

$define('_CO_MTOOLS_IMAGE_FILE_SIZE', 'Image File Size (in Bytes)');
$define('_CO_MTOOLS_IMAGE_FILE_SIZE_DSC','The maximum file size of the image file (in Bytes)');

//Module Stats
$define('_CO_MTOOLS_STATS_SUMMARY', 'Module Statistics');
$define('_CO_MTOOLS_TOTAL_CATEGORIES', 'Categories:');
$define('_CO_MTOOLS_TOTAL_ITEMS', 'Items');
$define('_CO_MTOOLS_TOTAL_OFFLINE', 'Offline');
$define('_CO_MTOOLS_TOTAL_PUBLISHED', 'Published');
$define('_CO_MTOOLS_TOTAL_REJECTED', 'Rejected');
$define('_CO_MTOOLS_TOTAL_SUBMITTED', 'Submitted');

$define('_CO_MTOOLS_ERROR403', 'You are not allowed to view this page!');

//Preferences
$define('_CO_MTOOLS_TRUNCATE_LENGTH', 'Number of Characters to truncate to the long text field');
$define('_CO_MTOOLS_TRUNCATE_LENGTH_DESC', 'Set the maximum number of characters to truncate the long text fields');

$define('_CO_MTOOLS_DELETE_BLOCK_CONFIRM', 'Are you sure to delete this Block?');

//Cloning
$define('_CO_MTOOLS_CLONE', 'Clone');
$define('_CO_MTOOLS_CLONE_DSC', 'Cloning a module has never been this easy! Just type in the name you want for it and hit submit button!');
$define('_CO_MTOOLS_CLONE_TITLE', 'Clone %s');
$define('_CO_MTOOLS_CLONE_NAME', 'Choose a name for the new module');
$define('_CO_MTOOLS_CLONE_NAME_DSC', 'Do not use special characters! <br>Do not choose an existing module dirname or database table name!');
$define('_CO_MTOOLS_CLONE_INVALIDNAME', 'ERROR: Invalid module name, please try another one!');
$define('_CO_MTOOLS_CLONE_EXISTS', 'ERROR: Module name already taken, please try another one!');
$define('_CO_MTOOLS_CLONE_CONGRAT', 'Congratulations! %s was sucessfully created!<br>You may want to make changes in language files.');
$define('_CO_MTOOLS_CLONE_IMAGEFAIL', 'Attention, we failed creating the new module logo. Please consider modifying assets/images/logo_module.png manually!');
$define('_CO_MTOOLS_CLONE_FAIL', "Sorry, we failed in creating the new clone. Maybe you need to temporally set write permissions (CHMOD 777) to 'modules' folder and try again.");

//JSON-LD generation of www.schema.org
$define('_CO_MTOOLS_GENERATE_JSONLD', 'Generate Schema Markup through JSON LD');
$define('_CO_MTOOLS_GENERATE_JSONLD_DESC', 'Mark up your module with structured data to help search engines better understand the content of your web page');

//Repository not found
$define('_CO_MTOOLS_REPO_NOT_FOUND', 'Repository Not Found: ');
//Release not found
$define('_CO_MTOOLS_NO_REL_FOUND', 'Released Version Not Found: ');
//rename upload folder on uninstall
$define('_CO_MTOOLS_ERROR_FOLDER_RENAME_FAILED', 'Could not rename upload folder, please rename manually');

//TCPDF
$define('_CO_MTOOLS_ERROR_NO_PDF', 'TCPDF for XOOPS is not installed in /class/libraries/vendor/tecnickcom/tcpdf/ <br> Please read the /docs/readme.txt or click on the Help tab to learn how to get it!');

// 1.8.0
$define('_CO_MTOOLS_SAVE_SAMPLEDATA_FAILURE', 'The export failed, and nothing was exported: %s');
$define('_CO_MTOOLS_EXPORT_SCHEMA_UNAVAILABLE', 'Exporting the database schema is not available.');
$define('_CO_MTOOLS_PERMISSION_RESTORE_FAILED', 'The block permissions could not be saved, and the previous permissions could not be restored. Check the block permissions.');
$define('_CO_MTOOLS_PERMISSION_SAVE_FAILED', 'The block permissions could not be saved; the previous permissions were kept.');
$define('_CO_MTOOLS_LOAD_SAMPLEDATA_RECOVERY', 'Committed tables: %s. Completed file writes: %s. Retry copying the failed folders, or restore the listed data and files from your pre-import backup. Remove files that were newly created.');
$define('_CO_MTOOLS_LOAD_SAMPLEDATA_NO_PERMISSIONS', 'The module has no permission sample file; its permissions were left unchanged.');
$define('_CO_MTOOLS_LOAD_SAMPLEDATA_SKIPPED_PERMISSIONS', 'Invalid permission rows skipped: %d.');
$define('_CO_MTOOLS_SAMPLEDATA_NO_TRANSACTION', 'The tables were changed without a transaction, because %s: a failure could not have been rolled back.');
$define('_CO_MTOOLS_LOAD_SAMPLEDATA_MIXED_PERMISSIONS', 'The permission sample file holds grants of more than one module, so it was skipped; the permissions of the module were left unchanged.');
$define('_CO_MTOOLS_SAMPLEDATA_FOREIGN_KEYS_UNVERIFIED', 'The foreign keys referencing %s could not be read in full. Check whether deleting rows affected other tables.');
$define('_CO_MTOOLS_LOAD_SAMPLEDATA_EMPTY_PERMISSIONS', 'The permission sample file holds no valid grant, so it was skipped; the permissions of the module were left unchanged.');
$define('_CO_MTOOLS_PERMISSION_SAVE_PARTIAL', 'Some block permissions were saved and others could not be; those blocks kept their previous permissions. Check the block permissions.');
$define('_CO_MTOOLS_PERMISSION_DELETE_FAILED', 'The block was deleted, but its permissions could not be removed. Check the block permissions.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_WEBMASTER', 'A webmaster must export the referenced file %s.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_INVALID', 'The file name or extension in %s is not allowed. Correct the reference before exporting.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_MISSING', 'File missing at %s. Put the file there or delete the record that refers to it, then export again.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_OUTSIDE', 'The file %s resolves outside the module upload folder. Put it inside that folder.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_LINK', 'The file or upload folder for %s is a link. Use a regular file and folder.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_TARGET', 'The export destination for %s is unsafe. Check the sample directory and its links.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_FOLDER', 'Cannot create the export folder for %s. Check directory permissions and available space.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_COPY', 'Cannot read or copy %s. Check file permissions and available space.');
$define('_CO_MTOOLS_EXPORT_UPLOAD_CHANGED', 'The checksum for %s changed during export. Wait for file updates to finish and try again.');
