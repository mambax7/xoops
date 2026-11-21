<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Text_Diff_Renderer_unified;

/**
 * Class Text_Diff_Renderer_unifiedTest.
 *
 * @covers \Text_Diff_Renderer_unified
 */
final class Text_Diff_Renderer_unifiedTest extends TestCase
{
    private Text_Diff_Renderer_unified $text_Diff_Renderer_unified;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @todo Correctly instantiate tested object to use it. */
        $this->text_Diff_Renderer_unified = new Text_Diff_Renderer_unified();
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->text_Diff_Renderer_unified);
    }

    public function test_blockHeader(): void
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
}
