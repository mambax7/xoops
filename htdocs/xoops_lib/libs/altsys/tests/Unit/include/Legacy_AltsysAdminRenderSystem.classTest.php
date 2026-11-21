<?php

namespace Tests\Unit;

use Legacy_AltsysAdminRenderSystem;
use PHPUnit\Framework\TestCase;

/**
 * Class Legacy_AltsysAdminRenderSystemTest.
 *
 * @covers \Legacy_AltsysAdminRenderSystem
 */
final class Legacy_AltsysAdminRenderSystemTest extends TestCase
{
    private Legacy_AltsysAdminRenderSystem $legacy_AltsysAdminRenderSystem;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @todo Correctly instantiate tested object to use it. */
        $this->legacy_AltsysAdminRenderSystem = new Legacy_AltsysAdminRenderSystem();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->legacy_AltsysAdminRenderSystem);
    }

    public function testRenderTheme(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
