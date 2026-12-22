<?php

declare(strict_types=1);

namespace Tests\Unit\System;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SourceFileTestTrait.php';

final class SystemBlockTitleFormTest extends TestCase
{
    use SourceFileTestTrait;

    protected function setUp(): void
    {
        $this->loadSourceFile('htdocs/modules/system/class/block.php');
    }

    public function testTitleFieldUsesTheLocalizedDisplayValue(): void
    {
        self::assertStringContainsString(
            "'title', 50, 255, \$this->title('s')",
            $this->sourceContent,
            'The block-title form field must display a translated stored language key.',
        );
    }
}
