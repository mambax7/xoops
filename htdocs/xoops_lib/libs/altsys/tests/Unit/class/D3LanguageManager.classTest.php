<?php

namespace Tests\Unit;

use D3LanguageManager;
use PHPUnit\Framework\TestCase;

/**
 * Class D3LanguageManagerTest.
 *
 * @covers \D3LanguageManager
 */
final class D3LanguageManagerTest extends TestCase
{
    private D3LanguageManager $d3LanguageManager;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->d3LanguageManager = new D3LanguageManager();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->d3LanguageManager);
    }

    public function testGetInstance(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testRead(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetCacheFileName(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
