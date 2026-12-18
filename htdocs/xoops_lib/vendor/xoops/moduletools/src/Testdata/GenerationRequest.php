<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Validated request input for synthetic testdata generation.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class GenerationRequest
{
    public const MIN_COUNT = 1;
    public const MAX_COUNT = 1000;
    public const MIN_SEED  = 0;
    public const MAX_SEED  = 2147483647;

    public string $module;
    public int $count;
    public string $language;
    public GenerationMode $mode;
    public ?int $seed;
    public int $actorUid;
    public \DateTimeImmutable $referenceTime;

    public function __construct(
        string $module,
        int $count,
        string $language,
        GenerationMode $mode = GenerationMode::Add,
        ?int $seed = null,
        int $actorUid = 0,
        ?\DateTimeImmutable $referenceTime = null,
    ) {
        if (1 !== \preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $module)) {
            throw new GeneratorException('Module name is invalid.');
        }
        if ($count < self::MIN_COUNT || $count > self::MAX_COUNT) {
            throw new GeneratorException(
                \sprintf('Row count must be between %d and %d.', self::MIN_COUNT, self::MAX_COUNT)
            );
        }
        if (1 !== \preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $language)) {
            throw new GeneratorException('Language name is invalid.');
        }
        if (null !== $seed && ($seed < self::MIN_SEED || $seed > self::MAX_SEED)) {
            throw new GeneratorException(
                \sprintf('Seed must be between %d and %d.', self::MIN_SEED, self::MAX_SEED)
            );
        }
        if ($actorUid < 0) {
            throw new GeneratorException('Actor user ID must not be negative.');
        }

        $this->module        = $module;
        $this->count         = $count;
        $this->language      = $language;
        $this->mode          = $mode;
        $this->seed          = $seed;
        $this->actorUid      = $actorUid;
        $this->referenceTime = ($referenceTime ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'));
    }
}
