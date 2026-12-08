<?php

namespace App\Models\Scopes;

use App\Models\FollowUp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolates Follow-ups by their batch's owner.
 *
 * @implements Scope<FollowUp>
 */
class FollowUpOwnerScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::check()) {
            $builder->whereHas('batch', fn (Builder $query) => $query->where('user_id', Auth::id()));
        }
    }
}
