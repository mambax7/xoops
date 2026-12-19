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
use Xoops\ModuleTools\Testdata\FakerAvailability;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\GenerationRequest;

/** @internal Admin form for a single installed module. */
final readonly class GenerationForm
{
    public function __construct(private FieldMap $map, private object $security, private int $uid)
    {
    }

    private function scope(): string
    {
        return 'MTOOLS_GENERATE_' . $this->map->module() . '_' . $this->uid;
    }

    private function form(string $scope): string
    {
        $token = $this->security->createToken(0, $scope);

        return SampleButtons::style() . '<form class="xo-sd-generate" method="post" action="?op=generate">'
            . '<input type="hidden" name="XOOPS_TOKEN_REQUEST" value="' . HtmlBuilder::escape($token) . '">';
    }

    private function label(string $key): string
    {
        return HtmlBuilder::escape(PackageLanguage::label('', 'GENERATE_' . $key));
    }

    public function render(): string
    {
        $options = '';
        $available = false;
        foreach ($this->map->locales() as $language => $locale) {
            $enabled = FakerAvailability::supportsTextLocale($locale);
            $available = $available || $enabled;
            $name = HtmlBuilder::escape($language);
            $options .= '<option value="' . $name . '"' . ($enabled ? '' : ' disabled style="color:GrayText"')
                . '>' . $name . ($enabled ? '' : ' (' . $this->label('NO_TEXT') . ')') . '</option>';
        }

        return $this->form($this->scope())
            . '<fieldset><legend>' . $this->label('DATA') . '</legend>'
            . '<p><label>' . $this->label('COUNT') . ' <input type="text" inputmode="numeric" pattern="[0-9]+" required name="count" value="10"> ('
            . GenerationRequest::MIN_COUNT . '–' . GenerationRequest::MAX_COUNT . ')</label></p>'
            . '<p><label>' . $this->label('LANGUAGE') . ' <select required name="language">' . $options . '</select></label></p>'
            . '<p><label>' . $this->label('SEED') . ' <input type="text" inputmode="numeric" pattern="[0-9]+" name="seed"> (0–'
            . GenerationRequest::MAX_SEED . ')</label></p>'
            . '<p><label><input type="radio" name="mode" value="add" checked> ' . $this->label('ADD') . '</label> '
            . '<label><input type="radio" name="mode" value="replace"> ' . $this->label('REPLACE') . '</label></p>'
            . '<button type="submit"' . ($available ? '' : ' disabled') . '>' . $this->label('DATA') . '</button></fieldset></form>';
    }

    /** @param array<string, mixed> $post */
    public function request(array $post): GenerationRequest
    {
        $language = $post['language'] ?? null;
        if (!is_string($language) || !FakerAvailability::supportsTextLocale($this->map->localeFor($language) ?? '')) {
            throw new \InvalidArgumentException(PackageLanguage::label('', 'GENERATE_NO_TEXT'));
        }

        $mode = is_string($post['mode'] ?? null) ? GenerationMode::tryFrom($post['mode']) : null;
        $count = $post['count'] ?? null;
        $seed = $post['seed'] ?? '';
        if (
            null === $mode || !is_string($count) || !ctype_digit($count)
            || !is_string($seed) || ('' !== $seed && !ctype_digit($seed))
        ) {
            throw new \InvalidArgumentException(PackageLanguage::label('', 'GENERATE_INVALID'));
        }

        return new GenerationRequest(
            $this->map->module(),
            (int) $count,
            $language,
            $mode,
            '' === $seed ? null : (int) $seed,
            $this->uid,
        );
    }

    /** @param array<string, mixed> $post */
    public function checkToken(array $post, ?string $confirmation = null): void
    {
        $token = $post['XOOPS_TOKEN_REQUEST'] ?? null;
        if (!is_string($token) || '' === $token || !$this->security->check(true, $token, $confirmation ?? $this->scope())) {
            throw new \RuntimeException(PackageLanguage::label('', 'GENERATE_EXPIRED'));
        }
    }

    /**
     * Bind the second, one-use token to the exact replacement the administrator reviewed.
     *
     * @param list<string> $tables
     * @param array<string, ?string> $engines
     * @param array<string, mixed> $post
     */
    public function confirm(GenerationRequest $request, array $tables, array $engines, array $post): ?string
    {
        $fields = [
            'language' => $request->language,
            'count' => (string) $request->count,
            'mode' => $request->mode->value,
            'seed' => (string) $request->seed,
            'confirm' => '1',
        ];
        $scope = $this->scope() . '_' . hash('sha256', serialize([$fields, $tables, $engines]));
        if (isset($post['confirm'])) {
            $this->checkToken($post, $scope);
            return null;
        }

        $html = $this->form($scope);
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . $name . '" value="' . HtmlBuilder::escape($value) . '">';
        }
        $html .= '<p>' . $this->label('DELETE') . ' ' . HtmlBuilder::escape(implode(', ', $tables)) . '</p>';
        if ([] !== $engines) {
            $html .= '<p role="alert"><strong>' . $this->label('NO_ROLLBACK') . '</strong> '
                . HtmlBuilder::escape(SampleDataStore::engineList($engines)) . '</p>';
        }

        return $html . '<button type="submit">' . $this->label('CONFIRM') . '</button></form>';
    }
}
