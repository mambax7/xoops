<?php

final class SluggerTest extends \PHPUnit\Framework\TestCase {
    public function testSlugifyBasic(): void {
        $slug = preg_replace('/[^a-z0-9]+/','-', strtolower('Hello World!'));
        $this->assertSame('hello-world', trim($slug,'-'));
    }
}
