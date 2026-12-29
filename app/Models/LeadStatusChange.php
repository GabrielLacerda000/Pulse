<?php

namespace App\Models;

use App\Enums\LeadStatus;
use Carbon\CarbonImmutable;
use Database\Factories\LeadStatusChangeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Lead entering a pipeline status. Written by the Lead model itself; the
 * dashboard reads it to tell where Leads stood in the past. It has no owner of
 * its own, so read it through the Lead.
 *
 * @property int $lead_id
 * @property LeadStatus|null $from_status Null when the Lead was created.
 * @property LeadStatus $to_status
 * @property CarbonImmutable $changed_at
 */
class LeadStatusChange extends Model
{
    /** @use HasFactory<LeadStatusChangeFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'lead_id',
        'from_status',
        'to_status',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => LeadStatus::class,
            'to_status' => LeadStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
