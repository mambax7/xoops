<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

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

use Xoops\Helpers\Utility\HtmlBuilder;

/** @internal POST actions and confirmations for one module's data sets. */
final readonly class SampleSetForm
{
    public function __construct(private string $module, private object $security)
    {
    }

    private function scope(): string
    {
        return 'MTOOLS_SETS_' . $this->module;
    }

    private function label(string $key): string
    {
        return HtmlBuilder::escape(PackageLanguage::label('', 'DATASET_' . $key));
    }

    private function hidden(string $name, string $value): string
    {
        return '<input type="hidden" name="' . $name . '" value="' . HtmlBuilder::escape($value) . '">';
    }

    private function imageAction(string $url, string $op): string
    {
        $key = '_AM_' . strtoupper($this->module) . '_SAMPLE_IMAGES_' . strtoupper($op);
        if (!defined($key) || !defined($key . '_DESC')) {
            return '';
        }
        $description = HtmlBuilder::escape((string) constant($key . '_DESC'));
        // The standard load and save handlers refuse a request without the one-time token.
        $href = HtmlBuilder::escape(
            str_replace('op=datasets', 'op=' . $op, $url)
            . '&XOOPS_TOKEN_REQUEST=' . rawurlencode($this->security->createToken(0, 'XOOPS_TOKEN'))
        );

        return '<a class="xo-sd-btn" href="' . $href . '" title="' . $description . '" aria-description="'
            . $description . '">' . HtmlBuilder::escape((string) constant($key)) . '</a>';
    }

    public function render(
        SampleSets $catalog,
        string $language,
        string $url,
        string $actions = '',
        string $clear = '',
    ): string {
        $delete = '';
        $sets = $catalog->scan();
        $selected = isset($sets[$language]) ? $language : (isset($sets['english']) ? 'english' : array_key_first($sets));
        $html = SampleButtons::style() . '<form class="xo-sampledata" method="post" action="' . HtmlBuilder::escape($url) . '">'
            . $this->hidden('XOOPS_TOKEN_REQUEST', $this->security->createToken(0, $this->scope()));
        if (null !== $selected) {
            $set = $sets[$selected];
            $title = implode(' · ', [$set['label'], $set['language'], $set['created'], (string) $set['count']]);
            $html .= '<label>' . $this->label('SET') . ' <select name="dataset" title="' . HtmlBuilder::escape($title) . ' ' . $this->label('ROWS') . '"'
                . ' onchange="this.title=this.selectedOptions[0].text;this.form.elements.deleteSet.disabled=this.selectedOptions[0].dataset.local!==\'1\'">';
            $group = '';
            foreach ($sets as $id => $set) {
                if ($group !== $set['language']) {
                    $html .= ('' !== $group ? '</optgroup>' : '') . '<optgroup label="' . HtmlBuilder::escape($set['language']) . '">';
                    $group = $set['language'];
                }
                $title = implode(' · ', [$set['label'], $group, $set['created'], (string) $set['count']]);
                $html .= '<option value="' . HtmlBuilder::escape($id) . '" data-local="' . (int) $set['local'] . '"'
                    . ($selected === $id ? ' selected' : '') . '>' . HtmlBuilder::escape($title) . ' ' . $this->label('ROWS') . '</option>';
            }
            $html .= '</optgroup></select></label> '
                . '<button type="submit" name="task" value="import">' . $this->label('IMPORT') . '</button> '
                . $this->imageAction($url, 'load');
            $delete = '<button type="submit" name="task" id="deleteSet" value="delete"'
                . ($sets[$selected]['local'] ? '' : ' disabled') . '>' . $this->label('DELETE') . '</button> ';
        }

        $retry = '';
        foreach ($catalog->pendingDeletions() as $id => $hash) {
            $scope = '_retry_' . hash('sha256', $id . $hash);
            $retry .= '<form class="xo-sampledata" method="post" action="' . HtmlBuilder::escape($url) . '">'
                . $this->hidden('XOOPS_TOKEN_REQUEST', $this->security->createToken(0, $this->scope() . $scope))
                . $this->hidden('task', 'retry') . $this->hidden('dataset', $id)
                . '<button type="submit">' . $this->label('RETRY') . ' ' . HtmlBuilder::escape($id) . '</button></form>';
        }

        return $html . '<span class="xo-sd-export"><label>' . $this->label('LABEL') . ' <input name="label" maxlength="100"></label> '
            . '<button type="submit" name="task" value="export">' . $this->label('EXPORT') . '</button></span>'
            . $this->imageAction($url, 'save') . $actions
            . '<span class="xo-sd-danger">' . $delete . $clear . '</span>'
            . '<p>' . $this->label('EXPORT_NOTE') . '</p></form>' . $retry;
    }

    /** @param array<string, mixed> $post */
    public function authorize(array $post, string $scope = ''): void
    {
        $token = $post['XOOPS_TOKEN_REQUEST'] ?? null;
        if (
            !is_string($token) || '' === $token
            || !$this->security->check(true, $token, $this->scope() . $scope)
        ) {
            throw new \RuntimeException(PackageLanguage::label('', 'DATASET_EXPIRED'));
        }
    }

    /** @param array<string, mixed> $post */
    public function confirm(SampleSets $catalog, string $id, string $task, string $version, array $post): ?string
    {
        if ('retry' === $task) {
            $hash = $catalog->pendingDeletions()[$id] ?? throw new \RuntimeException(PackageLanguage::label('', 'DATASET_PROTECTED'));
            $this->authorize($post, '_retry_' . hash('sha256', $id . $hash));
            return null;
        }
        $set = $catalog->resolve($id);
        if (!in_array($task, ['import', 'delete'], true) || ('delete' === $task && !$set['local'])) {
            throw new \RuntimeException(PackageLanguage::label('', 'DATASET_PROTECTED'));
        }
        $fingerprint = 'import' === $task ? $catalog->importFingerprint($set) : $set['fingerprint'];
        $scope = '_' . hash('sha256', serialize([$task, $id, $version, $fingerprint]));
        if (isset($post['confirm'])) {
            $this->authorize($post, $scope);
            return null;
        }
        $this->authorize($post);
        $name = HtmlBuilder::escape($set['label'] . ' (' . $id . ')');
        $message = sprintf($this->label('delete' === $task ? 'REMOVE' : 'REPLACE'), $name);
        if ('import' === $task) {
            $normalize = static fn (string $v): string => strtolower(str_replace([' ', '-'], '', $v));
            if ('' !== $set['version'] && $normalize($version) !== $normalize($set['version'])) {
                $message .= ' ' . sprintf($this->label('MISMATCH'), HtmlBuilder::escape($set['version']), HtmlBuilder::escape($version));
            }
            if ($id !== $set['language'] && !is_dir($set['path'] . '/uploads')) {
                $message .= ' ' . $this->label('NO_FILES');
            }
        }

        return SampleButtons::style() . '<form class="xo-sampledata" method="post" action="?op=datasets"><p role="alert">' . $message . '</p>'
            . $this->hidden('task', $task) . $this->hidden('dataset', $id) . $this->hidden('confirm', '1')
            . $this->hidden('XOOPS_TOKEN_REQUEST', $this->security->createToken(0, $this->scope() . $scope))
            . '<button type="submit" class="' . ('delete' === $task ? 'xo-sd-btn--danger' : '') . '">' . $this->label('CONFIRM') . '</button></form>';
    }
}
