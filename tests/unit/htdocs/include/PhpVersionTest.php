<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversNothing]
final class PhpVersionTest extends TestCase
{
    #[Test]
    public function theMessageAsksForTheVersionThatTheLibrariesNeed(): void
    {
        $needed = json_decode((string) file_get_contents(dirname(XOOPS_ROOT_PATH) . '/composer.dist.json'), true, 512, JSON_THROW_ON_ERROR)['require']['php'];
        $this->assertSame(1, preg_match('/^\^(\d+)\.(\d+)/', $needed, $version));

        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/phpversion.php');
        $this->assertStringContainsString(sprintf('PHP_VERSION_ID < %d%02d00', $version[1], $version[2]), $source);
        $this->assertStringContainsString("needs PHP {$version[1]}.{$version[2]} or later</h1>", $source);
    }

    #[Test]
    public function theCheckRunsBeforeTheLibrariesAreLoaded(): void
    {
        foreach (['/include/common.php' => '/class/xoopsload.php', '/install/include/common.inc.php' => '/vendor/autoload.php'] as $file => $later) {
            $source = (string) file_get_contents(XOOPS_ROOT_PATH . $file);
            $check  = strpos($source, "/include/phpversion.php';");
            $this->assertIsInt($check, $file);
            $this->assertLessThan(strpos($source, $later), $check, $file);
        }
    }

    /**
     * The pages that an administrator opens after copying the files, and what they load before the message
     *
     * @return iterable<string, array{string}>
     */
    public static function filesBeforeTheMessage(): iterable
    {
        $root  = dirname(__DIR__, 4);
        $files = [
            $root . '/htdocs/index.php',
            $root . '/htdocs/user.php',
            $root . '/htdocs/admin.php',
            $root . '/htdocs/install/index.php',
            $root . '/htdocs/install/page_langselect.php',
            $root . '/htdocs/include/common.php',
            $root . '/htdocs/include/phpversion.php',
            $root . '/htdocs/install/include/common.inc.php',
            $root . '/upgrade/index.php',
            $root . '/upgrade/preflight.php',
            $root . '/upgrade/checkmainfile.php',
            $root . '/upgrade/class/fatal_error_handler.php',
        ];
        foreach ($files as $file) {
            yield substr($file, strlen($root) + 1) => [$file];
        }
    }

    /** PHP reads a whole file before it runs the first line. Newer syntax anywhere in it means an error instead of the message. */
    #[Test]
    #[DataProvider('filesBeforeTheMessage')]
    public function theFilesBeforeTheMessageCanBeReadByPhp71(string $file): void
    {
        $nodes = new ParserFactory()->createForHostVersion()->parse((string) file_get_contents($file));
        $newer = new NodeFinder()->find($nodes ?? [], static fn(Node $node): bool => match (true) {
            $node instanceof Expr\ArrowFunction, $node instanceof Expr\Match_,
            $node instanceof Expr\NullsafeMethodCall, $node instanceof Expr\NullsafePropertyFetch,
            $node instanceof Expr\AssignOp\Coalesce, $node instanceof Node\AttributeGroup, $node instanceof Node\VariadicPlaceholder,
            $node instanceof Node\UnionType, $node instanceof Node\IntersectionType,
            $node instanceof Node\Stmt\Enum_ => true,
            $node instanceof Node\ArrayItem                             => $node->unpack || $node->byRef,
            $node instanceof Node\Arg                                   => $node->name !== null,
            $node instanceof Node\Stmt\Property                         => $node->type !== null,
            $node instanceof Node\Stmt\Catch_                           => $node->var === null,
            $node instanceof Expr\ClassConstFetch                       => $node->class instanceof Expr && (string) $node->name === 'class',
            default                                                    => false,
        });
        $lines = array_map(static fn(Node $node): string => $node->getStartLine() . ' ' . $node->getType(), $newer);
        // A comma after the last value of a call
        if (preg_match_all('/,\s*\)/', implode('', array_map(static fn(array|string $token): string => match (is_array($token) ? $token[0] : null) {
            null                                         => $token,
            T_COMMENT, T_DOC_COMMENT                     => ' ',
            T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML    => '""',
            default                                      => $token[1],
        }, token_get_all((string) file_get_contents($file)))), $commas) > 0) {
            $lines[] = count($commas[0]) . ' times a comma before )';
        }

        $this->assertSame([], $lines);
    }

    #[Test]
    public function nothingHappensOnThisVersion(): void
    {
        $this->expectOutputString('');
        require XOOPS_ROOT_PATH . '/include/phpversion.php';
    }
}
