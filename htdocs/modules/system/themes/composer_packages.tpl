<{assign var='composerCurrentLabel' value=$smarty.const._AM_SYSTEM_COMPOSER_CURRENT|default:'No newer stable releases found on the installed release lines.'}>
<{assign var='composerIncompleteLabel' value=$smarty.const._AM_SYSTEM_COMPOSER_INCOMPLETE|default:'Some release checks could not be completed.'}>
<div id="composer-packages" class="composer-packages">
    <form method="post" action="<{$smarty.const.XOOPS_URL|escape:'html'}>/admin.php" data-composer-check>
        <input type="hidden" name="composer_updates" value="1">
        <{securityToken name='XOOPS_COMPOSER_UPDATES'}>
        <button type="submit"><{$smarty.const._AM_SYSTEM_COMPOSER_CHECK|default:'Check for newer versions'|escape:'html'}></button>
    </form>
    <p role="status" data-composer-status
       data-checking="<{$smarty.const._AM_SYSTEM_COMPOSER_CHECKING|default:'Checking Packagist…'|escape:'html'}>"
       data-checked="<{$smarty.const._AM_SYSTEM_COMPOSER_CHECKED|default:'Release check complete.'|escape:'html'}>"
       data-current="<{$composerCurrentLabel|escape:'html'}>"
       data-incomplete="<{$composerIncompleteLabel|escape:'html'}>"
       data-unavailable="<{$smarty.const._AM_SYSTEM_COMPOSER_UNAVAILABLE|default:'Release check unavailable.'|escape:'html'}>"><{if !empty($composerReleaseCheck)}>
        <{if !$composerReleaseCheck.complete}><{$composerIncompleteLabel|escape:'html'}>
        <{elseif empty($composerReleaseCheck.updates)}><{$composerCurrentLabel|escape:'html'}><{/if}>
    <{/if}></p>
    <table class="<{$tableClass|default:''|escape:'html'}>">
        <thead>
            <tr>
                <th scope="col"><{$smarty.const._AM_SYSTEM_COMPOSER_PACKAGE|default:'Package'|escape:'html'}></th>
                <th scope="col"><{$smarty.const._AM_SYSTEM_COMPOSER_INSTALLED|default:'Installed'|escape:'html'}></th>
                <th scope="col"><{$smarty.const._AM_SYSTEM_COMPOSER_NEWER|default:'Newer version'|escape:'html'}></th>
            </tr>
        </thead>
        <tbody>
            <{foreach from=$composerPackages item=package}>
            <tr data-composer-package="<{$package.name|escape:'html'}>"<{if !empty($package.newer)}> class="has-update"<{/if}>>
                <td class="composer-package-name"><{$package.name|escape:'html'}></td>
                <td><{$package.version|escape:'html'}></td>
                <td data-newer-version><{$package.newer|default:''|escape:'html'}></td>
            </tr>
            <{if !empty($package.advisories)}>
            <tr class="composer-package-advisories">
                <td colspan="3">
                    <ul role="list">
                        <{foreach from=$package.advisories item=advisory}>
                        <li><strong>&#9888; <{if $advisory.link}><a rel="external noopener noreferrer" target="_blank" href="<{$advisory.link|escape:'html'}>" title="<{$advisory.title|escape:'html'}>"><{$advisory.cve|default:$advisory.title|escape:'html'}></a><{else}><span title="<{$advisory.title|escape:'html'}>"><{$advisory.cve|default:$advisory.title|escape:'html'}></span><{/if}></strong></li>
                        <{/foreach}>
                    </ul>
                </td>
            </tr>
            <{/if}>
            <{/foreach}>
        </tbody>
    </table>
    <{if !$composerAdvisoriesAvailable}>
        <p><{$advisoriesUnavailable|escape:'html'}></p>
    <{elseif $composerAdvisoriesAffected == 0}>
        <p><{$advisoriesNone|escape:'html'}></p>
    <{/if}>
</div>
<script src="<{$smarty.const.XOOPS_URL|escape:'html'}>/modules/system/js/composer-updates.js?v=2" defer></script>
