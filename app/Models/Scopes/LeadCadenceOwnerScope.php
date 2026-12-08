<?php

namespace App\Models\Scopes;

use App\Models\LeadCadence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolates Cadence states by their Lead's owner.
 *
 * @implements Scope<LeadCadence>
 */
class LeadCadenceOwnerScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::check()) {
            $builder->whereHas('lead', fn (Builder $query) => $query->where('user_id', Auth::id()));
        }
    }
}
