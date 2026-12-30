<?php

namespace App\Models;

use App\Actions\EndCadenceAction;
use App\Actions\LinkLeadConversationsAction;
use App\Actions\NormalizePhoneAction;
use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Models\Scopes\LeadOwnerScope;
use Carbon\CarbonImmutable;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $user_id
 * @property LeadStatus $status
 * @property LostReason|null $lost_reason
 * @property CarbonImmutable|null $status_changed_at When the Lead entered its status. Orders the pipeline boards.
 * @property-read bool|null $has_active_cadence Set by loading the existence of `activeCadence`.
 * @property-read string|null $whatsapp_phone
 * @property string|null $normalized_phone Kept in step with `phone` on every save.
 */
#[ScopedBy([LeadOwnerScope::class])]
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    /**
     * The model events below write the status history, end the Cadence and link
     * Conversations, so the save and everything they write are committed together or not at all.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return $this->getConnection()->transaction(fn (): bool => parent::save($options));
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (Lead $lead): void {
            $lead->user_id ??= (int) Auth::id();
            $lead->status_changed_at ??= now();
        });

        static::saving(function (Lead $lead): void {
            if (! $lead->exists || $lead->isDirty('phone')) {
                $lead->normalized_phone = (new NormalizePhoneAction)->execute($lead->phone);
            }
        });

        // The history starts with the status the Lead was created in.
        static::created(function (Lead $lead): void {
            $lead->recordStatusChange(null);

            app(LinkLeadConversationsAction::class)->execute($lead);
        });

        // Here so that every way of moving a Lead through the pipeline counts.
        static::updating(function (Lead $lead): void {
            if (! $lead->isDirty('status')) {
                return;
            }

            $lead->status_changed_at = now();

            if ($lead->status !== LeadStatus::LOST) {
                $lead->lost_reason = null;
            }
        });

        static::updated(function (Lead $lead): void {
            if ($lead->wasChanged('phone')) {
                app(LinkLeadConversationsAction::class)->execute($lead);
            }

            if (! $lead->wasChanged('status')) {
                return;
            }

            $lead->recordStatusChange($lead->getRawOriginal('status'));

            if ($lead->status->isClosed()) {
                app(EndCadenceAction::class)->execute([$lead->id], CadenceStatus::CLOSED);
            }
        });
    }

    private function recordStatusChange(?string $from): void
    {
        $this->statusChanges()->create([
            'from_status' => $from,
            // Unset on a Lead created with the column default.
            'to_status' => $this->getAttributes()['status'] ?? LeadStatus::NEW,
            'changed_at' => now(),
        ]);
    }

    /**
     * @return HasMany<LeadStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(LeadStatusChange::class);
    }

    /**
     * The Lead's place in the Cadence while it is still in it. Winning or
     * losing the Lead ends it.
     *
     * @return HasOne<LeadCadence, $this>
     */
    public function activeCadence(): HasOne
    {
        return $this->hasOne(LeadCadence::class)->where('status', CadenceStatus::ACTIVE);
    }

    /**
     * Whether Follow-ups may be sent to this Lead.
     */
    public function canBeFollowedUp(): bool
    {
        return ! $this->status->isClosed() && $this->whatsapp_phone !== null && ! $this->isOptedOut();
    }

    public function isOptedOut(): bool
    {
        return OptOut::covers($this->user_id, $this->whatsapp_phone);
    }

    protected $appends = [
        'whatsapp_phone',
    ];

    protected $fillable = [
        'company_name',
        'category',
        'phone',
        'email',
        'website',
        'instagram',
        'facebook',
        'has_website',
        'has_instagram',
        'likely_whatsapp',
        'city',
        'state',
        'status',
        'lost_reason',
        'type',
        'responsible',
        'score',
        'rating',
        'reviews_count',
        'source',
        'google_maps_url',
        'source_created_at',
        'notes',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
            'lost_reason' => LostReason::class,
            'status_changed_at' => 'datetime',
            'has_website' => 'boolean',
            'has_instagram' => 'boolean',
            'likely_whatsapp' => 'boolean',
            'score' => 'integer',
            'rating' => 'decimal:2',
            'reviews_count' => 'integer',
            'source_created_at' => 'datetime',
        ];
    }

    /**
     * The number every send and Opt-out check uses, or null when the lead has
     * no phone or it fails normalization.
     *
     * @return Attribute<string|null, never>
     */
    protected function whatsappPhone(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => (new NormalizePhoneAction)->execute($this->phone),
        );
    }

    /**
     * Filter leads by free text matching the company name.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where('company_name', 'like', '%'.$search.'%');
    }

    /**
     * Filter leads by status.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeFilterStatus(Builder $query, ?string $status): Builder
    {
        if (! $status) {
            return $query;
        }

        return $query->where('status', $status);
    }

    /**
     * Filter leads by category.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeFilterCategory(Builder $query, ?string $category): Builder
    {
        if (! $category) {
            return $query;
        }

        return $query->where('category', $category);
    }

    /**
     * Filter leads by city.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeFilterCity(Builder $query, ?string $city): Builder
    {
        if (! $city) {
            return $query;
        }

        return $query->where('city', $city);
    }

    /**
     * Filter leads by phone, matching on digits only so the search doesn't
     * depend on the exact mask/formatting stored on the lead or typed by
     * the user (e.g. "(81) 99999-9999" matches a search for "819999999").
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeFilterPhone(Builder $query, ?string $phone): Builder
    {
        $digits = preg_replace('/\D+/', '', $phone ?? '') ?? '';

        if ($digits === '') {
            return $query;
        }

        $normalizedPhoneColumn = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";

        return $query->whereRaw("{$normalizedPhoneColumn} LIKE ?", ['%'.$digits.'%']);
    }

    /**
     * The order of a pipeline column: the most recently moved first.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeBoardOrder(Builder $query): Builder
    {
        return $query->latest('status_changed_at')->latest('id');
    }

    /**
     * Sort leads by an allowed column, defaulting to most recent first.
     *
     * @param  Builder<Lead>  $query
     * @return Builder<Lead>
     */
    public function scopeSortBy(Builder $query, ?string $sort, ?string $direction): Builder
    {
        $sortable = ['company_name', 'score', 'status'];

        if (! in_array($sort, $sortable, true)) {
            return $query->latest();
        }

        return $query->orderBy($sort, $direction === 'asc' ? 'asc' : 'desc');
    }

    /**
     * The leads eligible to be selected into a Campaign's Lead snapshot:
     * those with a phone NormalizePhoneAction can turn into a WhatsApp number
     * that has not opted out.
     *
     * @return Collection<int, Lead>
     */
    public static function selectableForCampaigns(): Collection
    {
        $optedOut = OptOut::numbersOf((int) Auth::id());

        return self::query()
            ->whereNotNull('normalized_phone')
            ->get()
            ->filter(fn (Lead $lead): bool => ! $optedOut->has($lead->normalized_phone))
            ->values();
    }

    /**
     * Which of the given raw ids correspond to Leads within the given
     * selectable set, used to validate a Campaign create page's
     * pre-filled Lead selection (e.g. from a retry-failed shortcut).
     *
     * @param  Collection<int, Lead>  $leads
     * @param  array<int, mixed>  $rawIds
     * @return Collection<int, int>
     */
    public static function preselectedIdsFrom(Collection $leads, array $rawIds): Collection
    {
        return collect($rawIds)
            ->map(fn ($id) => (int) $id)
            ->intersect($leads->pluck('id'))
            ->values();
    }

    /**
     * The distinct filter option values available across all leads.
     *
     * @return array{statuses: array<LeadStatus>, categories: Collection<int, string>, cities: Collection<int, string>}
     */
    public static function filterOptions(): array
    {
        return [
            'statuses' => LeadStatus::cases(),
            'categories' => static::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'cities' => static::query()->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
        ];
    }

    /**
     * The distinct filter option values present within a given set of leads.
     *
     * @param  Collection<int, Lead>  $leads
     * @return array{statuses: array<LeadStatus>, categories: Collection<int, string>, cities: Collection<int, string>}
     */
    public static function filterOptionsFor(Collection $leads): array
    {
        return [
            'statuses' => LeadStatus::cases(),
            'categories' => $leads->pluck('category')->filter()->unique()->sort()->values(),
            'cities' => $leads->pluck('city')->filter()->unique()->sort()->values(),
        ];
    }
}
