<?php

namespace App\Models;

use App\Models\Scopes\CadenceStepOwnerScope;
use Database\Factories\CadenceStepFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * One position in a User's Cadence. The steps are read through
 * LoadCadenceStepsAction, which provides the defaults.
 *
 * @property int $user_id
 * @property int $day Counted from the first message, which is day 1.
 * @property string $content
 */
#[ScopedBy([CadenceStepOwnerScope::class])]
class CadenceStep extends Model
{
    /** @use HasFactory<CadenceStepFactory> */
    use HasFactory;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (CadenceStep $step): void {
            $step->user_id ??= (int) Auth::id();
        });
    }

    protected $fillable = [
        'user_id',
        'day',
        'content',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'integer',
        ];
    }
}
