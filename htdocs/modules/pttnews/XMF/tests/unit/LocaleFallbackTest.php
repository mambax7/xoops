<?php

final class LocaleFallbackTest extends \PHPUnit\Framework\TestCase {
    public function testChainVariants(): void {
        $f = new \Xmf\Ptt\LocaleFallback();
        $this->assertSame(['de_AT','de','en'], $f->chain('de_AT','en'));
        $this->assertSame(['en','fr'], $f->chain('en','fr'));
    }
}
