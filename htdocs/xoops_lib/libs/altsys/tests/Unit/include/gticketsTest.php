<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use XoopsGTicket;

/**
 * Class XoopsGTicketTest.
 *
 * @covers \XoopsGTicket
 */
final class XoopsGTicketTest extends TestCase
{
    private XoopsGTicket $xoopsGTicket;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->xoopsGTicket = new XoopsGTicket();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->xoopsGTicket);
    }

    public function testGetTicketHtml(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetTicketXoopsForm(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testAddTicketXoopsFormElement(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetTicketArray(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetTicketParamString(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testIssue(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testCheck(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testDraw_repost_form(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testExtract_post_recursive(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testClear(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testUsing(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGetErrors(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testErrorHandler4FindOutput(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
