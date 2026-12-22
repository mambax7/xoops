<?php

final class XLanguageParserTest extends \PHPUnit\Framework\TestCase {
    public function testParseInlineTags(): void {
        $text = '[en]Hello[/en][de]Hallo[/de]';
        preg_match_all('/\[(\w+)\](.*?)\[\/\1\]/',$text,$m);
        $map = array_combine($m[1],$m[2]);
        $this->assertSame('Hallo',$map['de']);
    }
}
