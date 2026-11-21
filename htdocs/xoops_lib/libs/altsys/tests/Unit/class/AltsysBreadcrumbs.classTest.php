<?php

namespace Tests\Unit;

use AltsysBreadcrumbs;
use PHPUnit\Framework\TestCase;

/**
 * Class AltsysBreadcrumbsTest.
 *
 * @covers \AltsysBreadcrumbs
 */
final class AltsysBreadcrumbsTest extends TestCase
{
    private AltsysBreadcrumbs $altsysBreadcrumbs;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->altsysBreadcrumbs = new AltsysBreadcrumbs();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->altsysBreadcrumbs);
    }

    public function testGetInstance(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetXoopsBreadcrumbs(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testAppendPath(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testHasPaths(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
