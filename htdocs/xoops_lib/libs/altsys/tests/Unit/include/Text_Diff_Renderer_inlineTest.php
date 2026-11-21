<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Text_Diff_Renderer_inline;

/**
 * Class Text_Diff_Renderer_inlineTest.
 *
 * @author Ciprian Popovici
 *
 * @covers \Text_Diff_Renderer_inline
 */
final class Text_Diff_Renderer_inlineTest extends TestCase
{
    private Text_Diff_Renderer_inline $text_Diff_Renderer_inline;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @todo Correctly instantiate tested object to use it. */
        $this->text_Diff_Renderer_inline = new Text_Diff_Renderer_inline();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->text_Diff_Renderer_inline);
    }

    public function test_blockHeader(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_startBlock(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_lines(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_added(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_deleted(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_changed(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_splitOnWords(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_encode(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
