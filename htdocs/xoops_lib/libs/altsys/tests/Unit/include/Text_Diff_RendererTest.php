<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Text_Diff_Renderer;

/**
 * Class Text_Diff_RendererTest.
 *
 * @covers \Text_Diff_Renderer
 */
final class Text_Diff_RendererTest extends TestCase
{
    private Text_Diff_Renderer $text_Diff_Renderer;

    private array $params;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->params = [];
        $this->text_Diff_Renderer = new Text_Diff_Renderer($this->params);
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->text_Diff_Renderer);
        unset($this->params);
    }

    public function testGetParams(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testRender(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_block(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_startDiff(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_endDiff(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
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

    public function test_endBlock(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_lines(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function test_context(): void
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
