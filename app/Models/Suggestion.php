<?php

namespace App\Models;

use App\Models\Scopes\SuggestionOwnerScope;
use Database\Factories\SuggestionFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reply the Agent drafted, waiting for the User's approval. A Conversation has
 * at most one.
 *
 * @property int $conversation_id
 * @property string $content
 * @property int|null $previous_handled_message_id
 * @property bool $is_opt_out_confirmation
 */
#[ScopedBy([SuggestionOwnerScope::class])]
class Suggestion extends Model
{
    /** @use HasFactory<SuggestionFactory> */
    use HasFactory;

    protected $fillable = [
        'conversation_id',
        'content',
        'previous_handled_message_id',
        'is_opt_out_confirmation',
    ];

    protected $hidden = [
        'previous_handled_message_id',
        'is_opt_out_confirmation',
    ];

    protected function casts(): array
    {
        return [
            'is_opt_out_confirmation' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
