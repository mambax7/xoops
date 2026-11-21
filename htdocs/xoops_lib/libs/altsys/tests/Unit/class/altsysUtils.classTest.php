<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use altsysUtils;

/**
 * Class altsysUtilsTest.
 *
 * @covers \altsysUtils
 */
final class altsysUtilsTest extends TestCase
{
    private altsysUtils $altsysUtils;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @todo Correctly instantiate tested object to use it. */
        $this->altsysUtils = new altsysUtils();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->altsysUtils);
    }

    public function testGetDelegateCallbackClassNames(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testIsInstalledXclHtmleditor(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testHtmlSpecialChars(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
