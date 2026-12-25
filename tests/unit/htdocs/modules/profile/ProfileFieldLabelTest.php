<?php
/**
 * Tests for the language labels ProfileField resolves from field titles and options
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */

declare(strict_types=1);

namespace Tests\Unit\Modules\Profile;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A field title or option label that names a language constant (`_UPPER_CASE`) is shown
 * translated; any other text, including the name of another constant, is shown as typed.
 * The constants are defined by this test only.
 */
final class ProfileFieldLabelTest extends TestCase
{
    /** Stands in for any constant that is not a language label (deployment settings). */
    private const OTHER = 'XOOPS_PROFILE_LABEL_TEST_OTHER';

    public static function setUpBeforeClass(): void
    {
        if (!isset($GLOBALS['xoopsLogger'])) {
            $GLOBALS['xoopsLogger'] = \XoopsLogger::getInstance();
        }
        require_once XOOPS_ROOT_PATH . '/modules/profile/class/field.php';
        foreach ([
            self::OTHER                         => 'value that is not a label',
            '_PROFILE_LABEL_TEST_CAPTION'       => 'Translated caption',
            '_PROFILE_LABEL_TEST_OPTION'        => 'Translated option',
            '_PROFILE_LABEL_TEST_KEY'           => 'translated-key',
            '_PROFILE_LABEL_TEST_INT'           => 123,
            '_PROFILE_LABEL_TEST_MARKUP'        => 'Read <a href="x">this</a> & that',
        ] as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }
    }

    private function field(string $type, string $title, array $options = []): \ProfileField
    {
        $field = new class extends \ProfileField {
            public function getUserVars()
            {
                return [];
            }
        };
        $field->setVar('field_name', 'label_fixture');
        $field->setVar('field_type', $type);
        $field->setVar('field_title', $title);
        $field->setVar('field_options', $options);

        return $field;
    }

    /** A user or profile object that returns $value for every variable. */
    private function holder(mixed $value): object
    {
        return new class ($value) {
            public function __construct(private mixed $value)
            {
            }

            public function getVar($key, $format = 's')
            {
                return $this->value;
            }
        };
    }

    #[Test]
    public function aTitleIsEscapedOnceForHtml(): void
    {
        require_once XOOPS_ROOT_PATH . '/modules/profile/include/functions.php';

        self::assertSame('Translated caption', profile_titleForHtml('_PROFILE_LABEL_TEST_CAPTION'));
        self::assertSame('Read &lt;a href=&quot;x&quot;&gt;this&lt;/a&gt; & that', profile_titleForHtml('_PROFILE_LABEL_TEST_MARKUP'));
        self::assertSame('My &lt;b&gt;title&lt;/b&gt;', profile_titleForHtml('My <b>title</b>'));
        // XoopsPersistableObjectHandler::getList() returns titles that are escaped already.
        self::assertSame('My &lt;b&gt;title&lt;/b&gt;', profile_titleForHtml('My &lt;b&gt;title&lt;/b&gt;'));
    }

    #[Test]
    public function aLanguageConstantCaptionIsTranslated(): void
    {
        $element = $this->field('textbox', '_PROFILE_LABEL_TEST_CAPTION')->getEditElement($this->holder(''), $this->holder(''));
        self::assertSame('Translated caption', $element->getCaption());
    }

    #[Test]
    public function anotherConstantNameAsCaptionStaysLiteral(): void
    {
        $element = $this->field('textbox', self::OTHER)->getEditElement($this->holder(''), $this->holder(''));
        self::assertSame(self::OTHER, $element->getCaption());
    }

    #[Test]
    public function plainTextAndNonStringConstantsStayLiteral(): void
    {
        $holder = $this->holder('');
        self::assertSame('Favorite color', $this->field('textbox', 'Favorite color')->getEditElement($holder, $holder)->getCaption());
        self::assertSame('_PROFILE_LABEL_TEST_INT', $this->field('textbox', '_PROFILE_LABEL_TEST_INT')->getEditElement($holder, $holder)->getCaption());
        self::assertSame('_PROFILE_LABEL_TEST_UNDEFINED', $this->field('textbox', '_PROFILE_LABEL_TEST_UNDEFINED')->getEditElement($holder, $holder)->getCaption());
    }

    #[Test]
    public function selectOptionsResolveOnlyLanguageConstants(): void
    {
        $options = [
            self::OTHER                => self::OTHER,
            '_PROFILE_LABEL_TEST_KEY'  => '_PROFILE_LABEL_TEST_OPTION',
            7                          => 'plain',
        ];
        $element = $this->field('select', 'Pick', $options)->getEditElement($this->holder(''), $this->holder(''));
        $shown   = $element->getOptions();

        self::assertArrayHasKey(self::OTHER, $shown);
        self::assertSame(self::OTHER, $shown[self::OTHER]);
        self::assertSame('Translated option', $shown['translated-key'] ?? null);
        self::assertSame('plain', $shown[7] ?? null);
        self::assertNotContains('value that is not a label', array_map('strval', array_merge(array_keys($shown), array_values($shown))));
    }

    #[Test]
    public function aSelectedOptionIsShownTranslatedOrLiteral(): void
    {
        $options = [
            'a' => self::OTHER,
            'b' => '_PROFILE_LABEL_TEST_OPTION',
        ];
        self::assertSame(self::OTHER, $this->field('select', 'Pick', $options)->getOutputValue($this->holder(''), $this->holder('a')));
        self::assertSame('Translated option', $this->field('radio', 'Pick', $options)->getOutputValue($this->holder(''), $this->holder('b')));
    }

    #[Test]
    public function checkedOptionsAreShownTranslatedOrLiteral(): void
    {
        $options = [
            'a' => self::OTHER,
            'b' => '_PROFILE_LABEL_TEST_OPTION',
            'c' => 'plain',
        ];
        $shown = $this->field('checkbox', 'Pick', $options)->getOutputValue($this->holder(''), $this->holder(['a', 'b']));
        self::assertSame(['a' => self::OTHER, 'b' => 'Translated option'], $shown);
    }
}
