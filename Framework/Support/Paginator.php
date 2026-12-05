<?php

namespace Framework\Support;

/**
 * Class Paginator
 *
 * Calculates the pages of a long list (pagination). It does not load any data, it only tells which records belong to
 * the current page (LIMIT and OFFSET) and how many pages there are:
 *
 *     $paginator = new Paginator(Post::getCount(), perPage: 10, page: $request->getInt('page', 1, min: 1));
 *     $posts = Post::getAll(orderBy: '`id` DESC', limit: $paginator->limit(), offset: $paginator->offset());
 *     return $this->html(['posts' => $posts, 'paginator' => $paginator]);
 *
 * In the view: <?php foreach ($paginator->pages() as $page) : ?>
 *     <a href="<?= $link->url('post.index', ['page' => $page]) ?>"><?= $page ?></a> <?php endforeach ?>
 *
 * Always sort the records (orderBy), without ORDER BY the database does not guarantee the order, so the same record
 * could appear on two pages.
 *
 * @package Framework\Support
 */
class Paginator
{
    /** @var int The current page (from 1), limited to the existing pages. */
    private int $page;

    /** @var int The number of pages (at least 1, also for an empty list). */
    private int $pageCount;

    /**
     * @param int $total The number of all records (e.g. Post::getCount() with the same condition as the list).
     * @param int $perPage The number of records on one page.
     * @param int|null $page The requested page (from 1); a page out of the range is changed to the nearest one.
     */
    public function __construct(private readonly int $total, private readonly int $perPage, ?int $page = 1)
    {
        if ($perPage < 1) {
            throw new \InvalidArgumentException('The number of records per page must be at least 1.');
        }
        $this->pageCount = max(1, (int)ceil(max(0, $total) / $perPage));
        $this->page = min(max(1, $page ?? 1), $this->pageCount);
    }

    /** The current page (from 1). */
    public function page(): int
    {
        return $this->page;
    }

    /** The number of pages (at least 1). */
    public function pageCount(): int
    {
        return $this->pageCount;
    }

    /** The number of all records. */
    public function total(): int
    {
        return $this->total;
    }

    /** The value for LIMIT (the number of records on a page). */
    public function limit(): int
    {
        return $this->perPage;
    }

    /** The value for OFFSET (the number of records before the current page). */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /** Whether there is a previous page. */
    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    /** Whether there is a next page. */
    public function hasNext(): bool
    {
        return $this->page < $this->pageCount;
    }

    /**
     * The numbers of the pages to show in the navigation: the current page and up to $around pages on each side.
     *
     * @param int $around The number of pages shown before and after the current page.
     * @return int[] The numbers of the pages, e.g. [3, 4, 5, 6, 7].
     */
    public function pages(int $around = 2): array
    {
        return range(max(1, $this->page - $around), min($this->pageCount, $this->page + $around));
    }
}
