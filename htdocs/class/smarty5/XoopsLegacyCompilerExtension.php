<?php
/**
 * Smarty 5 adapter for released XOOPS compiler plugins.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace Xoops\Core\Smarty;

use Smarty\Compile\Base;
use Smarty\Compile\CompilerInterface;
use Smarty\Compiler\Template;
use Smarty\Extension\Base as ExtensionBase;

/**
 * Resolves case-normalized Smarty 5 tags to released XOOPS compiler callbacks.
 */
final class XoopsLegacyCompilerExtension extends ExtensionBase
{
    /**
     * @param array<string, callable> $callbacks
     */
    public function __construct(private readonly array $callbacks)
    {
    }

    public function getTagCompiler(string $tag): ?CompilerInterface
    {
        $callback = $this->callbacks[strtolower($tag)] ?? null;

        return null === $callback ? null : new XoopsLegacyCompilerAdapter($callback);
    }
}

/**
 * Accepts the single positional argument used by released XOOPS compiler tags.
 */
final class XoopsLegacyCompilerAdapter extends Base
{
    /** @var list<string> */
    protected $optional_attributes = ['_any'];

    /** @var list<string> */
    protected $shorttag_order = ['value'];

    /** @var callable */
    private $callback;

    public function __construct(callable $callback)
    {
        $this->callback = $callback;
    }

    public function compile(
        $args,
        Template $compiler,
        $parameter = [],
        $tag = null,
        $function = null,
    ): string {
        $attributes = $this->getAttributes($compiler, $args);

        return (string) ($this->callback)(array_values($attributes), $compiler->getSmarty());
    }
}
