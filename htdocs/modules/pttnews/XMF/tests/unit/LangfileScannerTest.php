<?php

final class LangfileScannerTest extends \PHPUnit\Framework\TestCase {
    public function testScanReturnsKeys(): void {
        $tmp = sys_get_temp_dir().'/langtest';
        @mkdir("$tmp/mymod/language/english",0777,true);
        file_put_contents("$tmp/mymod/language/english/main.php","<?php define('_HELLO','World');");
        $s = new \Xmf\Ptt\LangfileScanner();
        $mods = $s->scan($tmp,'english');
        $this->assertArrayHasKey('mymod',$mods);
        $this->assertArrayHasKey('_HELLO', current($mods['mymod']));
    }
}
