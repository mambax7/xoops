<div id="help-template" class="outer">
    <h2 id="overview">Overview</h2>
    <p>Protector checks every request before XOOPS works with it. It stops many common attacks, slows down attempts to guess passwords, limits requests that come too fast, and keeps a log of what it found.</p>

    <h2 id="installation">Installation</h2>
    <p>Protector comes with XOOPS and has two parts: <code>modules/protector</code> and <code>xoops_lib/modules/protector</code>. Both must have the same version.</p>
    <ol>
        <li>For an update of XOOPS, back up the database first and copy both parts.</li>
        <li>Open <strong>System</strong>, <strong>Modules</strong>. Install the module, or update it if it is installed already.</li>
        <li>The folder <code>protector</code> in the data folder of XOOPS (<code>xoops_data</code>) must be writable.</li>
        <li>Open <strong>Security Advisory</strong> and work through the points that are not OK.</li>
    </ol>

    <h2 id="usage">Usage</h2>
    <h3>First steps for administrators</h3>
    <ol>
        <li>Open <strong>Protector Center</strong>. The upper part holds the blocked IP addresses and the addresses from which administrators can sign in. The lower part is the log.</li>
        <li>To block an address from the log, mark the entry and choose <strong>IP Ban!</strong>.</li>
        <li>Open <strong>Overview</strong> to compare how often each kind of event happened in the last hour, day, week and month.</li>
        <li>Open the <strong>Preferences</strong> to change what Protector does when it finds something. The default values are suitable for most sites.</li>
    </ol>
    <h3>Prefix Manager</h3>
    <p>It copies all tables of the site under another prefix, saves the tables of a prefix into a file, and deletes the tables of a prefix that the site does not use. Back up the database before you delete tables.</p>
    <h3>Filters</h3>
    <p>Filters are small additions. To use one, copy its file from <code>xoops_lib/modules/protector/filters_disabled</code> to <code>filters_enabled</code>.</p>
    <ul>
        <li><code>postcommon_post_deny_by_rbl.php</code> refuses posts from addresses on public block lists. Posting can become slower.</li>
        <li><code>postcommon_post_deny_by_httpbl.php</code> does the same with the list of Project Honey Pot. It needs a key, which you enter in the file.</li>
        <li><code>postcommon_post_need_multibyte.php</code> refuses posts without multibyte characters. It is only for sites in languages such as Japanese, Chinese or Korean.</li>
        <li><code>postcommon_post_htmlpurify4guest.php</code> cleans everything that guests send. Use it when guests can post HTML.</li>
        <li><code>postcommon_register_insert_js_check.php</code> asks for JavaScript at the registration.</li>
        <li>Files that end in <code>_message.php</code> set the message for refused visitors; files that end in <code>_errorlog.php</code> write to the error log of the server.</li>
    </ul>

    <h2 id="troubleshooting">Troubleshooting</h2>
    <h3>You are locked out of your own site</h3>
    <p><strong>Why:</strong> Protector blocked your IP address, or your address is not in the list for administrators.</p>
    <p><strong>What to do:</strong> In the data folder of XOOPS, open <code>protector</code>. Delete the file whose name starts with <code>badips</code>; if you still cannot sign in, also the one that starts with <code>group1ips</code>. This removes all blocked addresses or the list for administrators.</p>
    <h3>Protector refuses a harmless post</h3>
    <p><strong>Why:</strong> The text looks like an attack, for example an article about SQL.</p>
    <p><strong>What to do:</strong> Look at the entry in the log of the <strong>Protector Center</strong>. Then choose a milder action for this kind of event in the preferences.</p>
    <h3>Visitors with many fast requests are refused</h3>
    <p><strong>Why:</strong> They exceed the limit for reloading, for example in a chat module.</p>
    <p><strong>What to do:</strong> Enter the folder name of the module under <strong>Modules out of DoS/Crawler checker</strong>, or raise the limit.</p>
</div>
