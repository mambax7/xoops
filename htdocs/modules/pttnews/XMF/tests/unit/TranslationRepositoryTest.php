<?php

final class TranslationRepositoryTest extends \PHPUnit\Framework\TestCase {
    public function testFindAllStructure(): void {
        $r = new \XoopsModules\Pttnews\Repository\ItemRepository();
        $data = $r->findAll('english');
        $this->assertIsArray($data);
    }
}
