<?php

namespace Tests\Unit;

use D3NotificationHandler;
use PHPUnit\Framework\TestCase;

/**
 * Class D3NotificationHandlerTest.
 *
 * @covers \D3NotificationHandler
 */
final class D3NotificationHandlerTest extends TestCase
{
    private D3NotificationHandler $d3NotificationHandler;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @todo Correctly instantiate tested object to use it. */
        $this->d3NotificationHandler = new D3NotificationHandler();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->d3NotificationHandler);
    }

    public function testGetInstance(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetMailTemplateDir(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testTriggerEvent(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
