<?php

namespace Tests\Unit;


use Mockery;
use Mockery\Mock;
use PHPUnit\Framework\TestCase;
use d3utilities;

/**
 * Class d3utilitiesTest.
 *
 * @covers \d3utilities
 */
final class d3utilitiesTest extends TestCase
{
    private d3utilities $d3utilities;

    private |Mock $mydirname;

    private |Mock $table_body;

    private |Mock $primary_key;

    private |Mock $cols;

    private |Mock $page_name;

    private |Mock $action_base_hiddens;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->mydirname = Mockery::mock(::class);
        $this->table_body = Mockery::mock(::class);
        $this->primary_key = Mockery::mock(::class);
        $this->cols = Mockery::mock(::class);
        $this->page_name = Mockery::mock(::class);
        $this->action_base_hiddens = Mockery::mock(::class);
        $this->d3utilities = new d3utilities($this->mydirname, $this->table_body, $this->primary_key, $this->cols, $this->page_name, $this->action_base_hiddens);
    }

    /**
     * {@inheritdoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->d3utilities);
        unset($this->mydirname);
        unset($this->table_body);
        unset($this->primary_key);
        unset($this->cols);
        unset($this->page_name);
        unset($this->action_base_hiddens);
    }

    public function testGet_language_constant(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGet_set4sql(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testInsert(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testUpdate(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testDelete(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testInit_default_values(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGet_view_edit(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGet_control_form(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }

    public function testGet_select(): void
    {
        /** @todo This test is incomplete. */
        $this->markTestIncomplete();
    }
}
