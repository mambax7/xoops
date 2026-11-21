<?php

/**
 * Language panel inside the wizard form; no separate form or admin bootstrap.
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later
 */
defined('XOOPS_INSTALL') || exit('Restricted access');
$packToken = InstallerLanguagePacks::token($_SESSION);
$packEscape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section id="installer-language-packs" class="mt-3" data-token="<?= $packEscape($packToken) ?>"
         data-labels="<?= $packEscape(json_encode($packLabels, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <p><?= $packEscape($packLabels['local']) ?></p>
    <button type="button" id="pack-open" class="btn btn-outline-primary" aria-controls="pack-choices" aria-expanded="false"><?= $packEscape($packLabels['add']) ?></button>
    <div id="pack-choices" class="mt-3" hidden>
        <h3><?= $packEscape($packLabels['heading']) ?></h3>
        <p><?= $packEscape($packLabels['policy']) ?></p>
        <p><label for="pack-filter"><?= $packEscape($packLabels['filter']) ?></label>
            <input type="search" id="pack-filter">
            <?= $packEscape($packLabels['selected']) ?> <output id="pack-selected" aria-live="polite">0</output></p>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead><tr>
                    <th scope="col"><label><input type="checkbox" id="pack-all"> <?= $packEscape($packLabels['all']) ?></label></th>
                    <th scope="col"><?= $packEscape($packLabels['language']) ?></th>
                    <th scope="col"><?= $packEscape($packLabels['native']) ?></th>
                    <th scope="col"><?= $packEscape($packLabels['version']) ?></th>
                </tr></thead>
                <tbody id="pack-rows"></tbody>
            </table>
        </div>
        <p><label><input type="checkbox" id="pack-accept"> <?= $packEscape($packLabels['accept']) ?></label></p>
        <p><label><input type="checkbox" id="pack-confirm"> <?= $packEscape($packLabels['confirm']) ?></label></p>
        <button type="button" id="pack-install" class="btn btn-primary" disabled><?= $packEscape($packLabels['install']) ?></button>
        <button type="button" id="pack-close" class="btn btn-secondary"><?= $packEscape($packLabels['close']) ?></button>
    </div>
    <p id="pack-progress" role="status" aria-live="polite"></p>
    <div id="pack-results" role="status" aria-live="polite" tabindex="-1" hidden></div>
</section>
<script src="../include/language-pack-results.js" defer></script>
<script src="assets/js/language-packs.js" defer></script>
