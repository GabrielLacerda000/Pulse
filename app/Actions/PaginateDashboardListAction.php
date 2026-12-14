<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One page of a dashboard list. Each list has its own page name, so turning one
 * leaves the others where they are.
 */
final class PaginateDashboardListAction
{
    public const int PER_PAGE = 10;

    /**
     * The User stays on the page asked for. Once resolving its items has emptied
     * it, they get the last page that still has some.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public function execute(Builder $query, string $pageName): LengthAwarePaginator
    {
        $page = $query->clone()->paginate(self::PER_PAGE, pageName: $pageName);

        if ($page->isNotEmpty() || $page->currentPage() === 1) {
            return $page;
        }

        return $query->paginate(self::PER_PAGE, pageName: $pageName, page: $page->lastPage());
    }
}
