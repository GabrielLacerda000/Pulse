<?php

namespace App\Models;

use App\Actions\BrazilianPhoneVariantsAction;
use App\Concerns\HasSendAttempt;
use App\Enums\CampaignRecipientSkipReason;
use App\Enums\CampaignRecipientStatus;
use App\Enums\PulseWppErrorCode;
use App\Models\Scopes\CampaignOwnerScope;
use Database\Factories\CampaignRecipientFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy([CampaignOwnerScope::class])]
class CampaignRecipient extends Model
{
    /** @use HasFactory<CampaignRecipientFactory> */
    use HasFactory, HasSendAttempt;

    protected $fillable = [
        'campaign_id',
        'lead_id',
        'company_name',
        'phone',
        'campaign_message_id',
        'rendered_content',
        'status',
        'error_code',
        'skip_reason',
        'message_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignRecipientStatus::class,
            'error_code' => PulseWppErrorCode::class,
            'skip_reason' => CampaignRecipientSkipReason::class,
        ];
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * The Lead this recipient was snapshotted from. Nullable: the snapshot
     * survives even if the underlying Lead is later deleted.
     *
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Checked by number: the snapshot's, and the Lead's as it is written now.
     */
    public function isOptedOut(int $userId): bool
    {
        return OptOut::covers($userId, $this->phone, $this->lead?->whatsapp_phone);
    }

    /**
     * Whether the Lead has left the snapshot's number, by a Phone correction, a
     * number change or removing it. Nothing is sent there any more.
     */
    public function isForAbandonedPhone(): bool
    {
        if ($this->lead === null) {
            return false;
        }

        $phone = $this->lead->whatsapp_phone;

        return $phone === null
            || ! in_array($this->phone, (new BrazilianPhoneVariantsAction)->execute($phone), true);
    }

    /**
     * The CampaignMessage drawn for this recipient, once a send is attempted.
     *
     * @return BelongsTo<CampaignMessage, $this>
     */
    public function campaignMessage(): BelongsTo
    {
        return $this->belongsTo(CampaignMessage::class);
    }

    /**
     * Filter recipients by free text matching the company name or phone.
     *
     * @param  Builder<CampaignRecipient>  $query
     * @return Builder<CampaignRecipient>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($search): void {
            $query->where('company_name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%');
        });
    }

    /**
     * Filter recipients by status. A "pending" filter also matches
     * "processing" recipients, since a recipient mid-dispatch is still
     * pending from the user's point of view.
     *
     * @param  Builder<CampaignRecipient>  $query
     * @return Builder<CampaignRecipient>
     */
    public function scopeFilterStatus(Builder $query, ?string $status): Builder
    {
        if (! $status) {
            return $query;
        }

        if ($status === CampaignRecipientStatus::PENDING->value) {
            return $query->whereIn('status', [
                CampaignRecipientStatus::PENDING,
                CampaignRecipientStatus::PROCESSING,
            ]);
        }

        return $query->where('status', $status);
    }
}
