<?php

namespace App\Concerns;

use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For what a Campaign or Follow-up batch sends, linked to the message of its
 * attempt. Its status enum uses the values of MessageStatus for the outcomes.
 */
trait HasSendAttempt
{
    /**
     * The message of the send attempt. Null when none was made.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * The unconfirmed ones whose message has since been reported sent.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function reportedSent(Builder $query): void
    {
        $query->where('status', MessageStatus::UNCONFIRMED->value)
            ->whereHas('message', fn (Builder $query) => $query->where('status', MessageStatus::SENT));
    }
}
