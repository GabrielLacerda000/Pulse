<?php

namespace App\Models\Scopes;

use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolates Suggestions by their parent Conversation's owner.
 *
 * @implements Scope<Suggestion>
 */
class SuggestionOwnerScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::check()) {
            $builder->whereHas('conversation', fn (Builder $query) => $query->where('user_id', Auth::id()));
        }
    }
}
