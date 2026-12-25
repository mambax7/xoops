<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Registry\LocaleRow;

require_once XOOPS_ROOT_PATH . '/modules/system/class/translators.php';

/**
 * Which languages a user may translate, and how they are assigned to a group.
 *
 * @category  Test
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(\SystemTranslators::class)]
final class SystemTranslatorsTest extends TestCase
{
    /** @return list<LocaleRow> */
    private function rows(): array
    {
        return array_map(static fn (array $row): LocaleRow => LocaleRow::fromArray([
            'locale_id' => $row[0], 'tag' => $row[1], 'legacy_folder' => $row[2], 'native_name' => $row[2], 'english_name' => $row[2],
            'direction' => 'ltr', 'charset' => 'UTF-8', 'fallback_tag' => '', 'is_enabled' => 1, 'is_default' => 0, 'weight' => 0,
            'flag_image' => '', 'pack_version' => '', 'coverage' => 0,
        ]), [[1, 'en_US', 'english'], [2, 'de', 'german'], [3, 'fr', 'french']]);
    }

    /**
     * @param list<int>    $groups   groups of the user
     * @param bool         $section  right to System > Languages
     * @param list<int>    $assigned languages of these groups
     * @param list<string> $expected tags
     */
    #[Test]
    #[DataProvider('usersWithLanguages')]
    public function onlyAssignedLanguagesAreAllowed(array $groups, bool $section, array $assigned, array $expected): void
    {
        $user = $this->createStub(\XoopsUser::class);
        $user->method('getGroups')->willReturn($groups);
        $rights = $this->createStub(\XoopsGroupPermHandler::class);
        // Any other question gets the answer that would change the result.
        $rights->method('checkRight')->willReturnCallback(static fn (string $name, int $item, array $of): bool => 'system_admin' === $name
            && XOOPS_SYSTEM_LANGUAGES === $item && $groups === $of ? $section : !$section);
        $rights->method('getItemIds')->willReturnCallback(static fn (string $name, array $of): array => 'system_translate' === $name
            && $groups === $of ? $assigned : [2, 3]);

        self::assertSame($expected, array_column((new \SystemTranslators($rights))->allowed($user, $this->rows()), 'tag'));
    }

    /** @return array<string, array{list<int>, bool, list<int>, list<string>}> */
    public static function usersWithLanguages(): array
    {
        return [
            'webmaster'                         => [[1, 2], false, [], ['de', 'fr']],
            'group with the Languages section'  => [[2, 5], true, [], ['de', 'fr']],
            'translator'                        => [[2, 5], false, [3], ['fr']],
            'member'                            => [[2], false, [], []],
            'English is never translated'       => [[2, 5], false, [1], []],
            'a language that no longer exists'  => [[2, 5], false, [9], []],
        ];
    }

    /**
     * @param int       $group    group
     * @param list<int> $expected ids that are stored
     */
    #[Test]
    #[DataProvider('groupsWithLanguages')]
    public function assignReplacesTheLanguagesOfAGroup(int $group, array $expected): void
    {
        $stored = [];
        $rights = $this->createMock(\XoopsGroupPermHandler::class);
        $rights->expects(self::once())->method('deleteAll')->with(self::callback(static function (\CriteriaCompo $criteria) use ($group): bool {
            $conditions = [];
            foreach ($criteria->criteriaElements as $element) {
                $conditions[$element->column] = $element->operator . $element->value;
            }

            return ['gperm_groupid' => '=' . $group, 'gperm_modid' => '=1', 'gperm_name' => '=system_translate'] === $conditions;
        }))->willReturn(true);
        $rights->method('addRight')->willReturnCallback(static function (string $name, int $item, int $to) use (&$stored, $group): bool {
            self::assertSame(\SystemTranslators::PERMISSION, $name);
            self::assertSame($group, $to);
            $stored[] = $item;

            return true;
        });

        self::assertTrue((new \SystemTranslators($rights))->assign($group, ['3', '1', '99', ['2'], '3'], $this->rows()));

        self::assertSame($expected, $stored);
    }

    /** @return array<string, array{int, list<int>}> */
    public static function groupsWithLanguages(): array
    {
        return [
            'translators' => [5, [3]],
            'webmasters'  => [(int) XOOPS_GROUP_ADMIN, []],
            'visitors'    => [(int) XOOPS_GROUP_ANONYMOUS, []],
        ];
    }

    #[Test]
    public function aRefusedChangeIsReported(): void
    {
        foreach ([[false, true], [true, false]] as [$deleted, $added]) {
            $rights = $this->createStub(\XoopsGroupPermHandler::class);
            $rights->method('deleteAll')->willReturn($deleted);
            $rights->method('addRight')->willReturn($added);

            self::assertFalse((new \SystemTranslators($rights))->assign(5, [2, 3], $this->rows()));
        }
    }

    #[Test]
    public function theRightsLeaveWithTheLanguage(): void
    {
        $rights = $this->createMock(\XoopsGroupPermHandler::class);
        $rights->expects(self::once())->method('deleteByModule')->with(1, \SystemTranslators::PERMISSION, 3);

        $translators = new \SystemTranslators($rights);
        $translators->forget(3);
        $translators->forget(0); // without an id, all rights would go
    }
}
