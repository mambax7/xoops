<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\Helpers\Utility\Pagination;

/**
 * Pure pagination math extracted from {@see Paginator}.
 *
 * Given a total row count, a page size, the requested page and a band size, it computes
 * the page count, the clamped current page, the row offset/range and the page band — with
 * NO `$_GET`/`$_SERVER` reads and NO HTML. Since 1.8.0 the arithmetic is xoops/helpers'
 * `Utility\Pagination` (moved there from this class); this class keeps its interface and
 * the SQL `limitClause()`, which belongs to the database side.
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 * @since 1.2.0
 */
final readonly class PaginationState implements PaginationStateInterface
{
    private Pagination $pagination;

    /**
     * @param int $total       total rows in the unpaginated result
     * @param int $limit       rows per page (coerced to >= 1)
     * @param int $currentPage requested page, 1-based (clamped to [1, pageCount])
     * @param int $pageLimit   page links per band (coerced to >= 1)
     */
    public function __construct(int $total, int $limit = 20, int $currentPage = 1, int $pageLimit = 10)
    {
        $this->pagination = new Pagination($total, $limit, $currentPage, $pageLimit);
    }

    public function total(): int
    {
        return $this->pagination->total();
    }

    public function limit(): int
    {
        return $this->pagination->limit();
    }

    public function pageCount(): int
    {
        return $this->pagination->pageCount();
    }

    public function currentPage(): int
    {
        return $this->pagination->currentPage();
    }

    public function offset(): int
    {
        return $this->pagination->offset();
    }

    public function rangeStart(): int
    {
        return $this->pagination->rangeStart();
    }

    public function rangeEnd(): int
    {
        return $this->pagination->rangeEnd();
    }

    public function hasPrevious(): bool
    {
        return $this->pagination->hasPrevious();
    }

    public function hasNext(): bool
    {
        return $this->pagination->hasNext();
    }

    public function isFirst(): bool
    {
        return $this->pagination->isFirst();
    }

    public function isLast(): bool
    {
        return $this->pagination->isLast();
    }

    public function band(): int
    {
        return $this->pagination->band();
    }

    public function bandStart(): int
    {
        return $this->pagination->bandStart();
    }

    public function bandEnd(): int
    {
        return $this->pagination->bandEnd();
    }

    public function pages(): array
    {
        return $this->pagination->pages();
    }

    public function limitClause(): string
    {
        return \sprintf(' LIMIT %d, %d', $this->pagination->offset(), $this->pagination->limit());
    }
}
