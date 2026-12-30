<?php

namespace App\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One page of a list that empties as the User works through it. Each dashboard
 * list has its own page name, so turning one leaves the others where they are.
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
    public function execute(Builder $query, string $pageName = 'page', int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $page = $query->clone()->paginate($perPage, pageName: $pageName);

        if ($page->isNotEmpty() || $page->currentPage() === 1) {
            return $page;
        }

        return $query->paginate($perPage, pageName: $pageName, page: $page->lastPage());
    }
}
