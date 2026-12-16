<?php

namespace App\Actions;

use App\Enums\LeadImportRowStatus;
use App\Enums\LeadStatus;
use App\Models\Lead;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ImportLeadsAction
{
    /**
     * Source-derived fields updated on a lead that already exists (matched
     * by phone). The existing commercial status and notes are never
     * overwritten by an import (PRD §18). The update skips model events, which
     * is safe for Lead::$normalized_phone: a row is only a duplicate when its
     * phone normalizes to the Lead's own, so the column cannot change here.
     *
     * @var list<string>
     */
    private const array UPDATABLE_FIELDS = [
        'type', 'score', 'rating', 'reviews_count', 'source',
        'google_maps_url', 'has_website', 'has_instagram', 'likely_whatsapp', 'source_created_at',
    ];

    /**
     * Persist a set of rows previously classified by ParseLeadImportAction.
     *
     * A row may be a duplicate of a lead already in the database
     * (`lead_id`) or of an earlier "new" row within this same spreadsheet
     * (`duplicate_of_row`, resolved once that row has been created).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{total: int, created: int, duplicated: int, invalid: int}
     */
    public function execute(array $rows): array
    {
        $created = 0;
        $duplicated = 0;
        $invalid = 0;

        DB::transaction(function () use ($rows, &$created, &$duplicated, &$invalid): void {
            $createdLeadIdsByRow = [];
            $leadIdsByPhone = $this->leadIdsByNormalizedPhone($rows);

            foreach ($rows as $index => $row) {
                $status = $this->statusOf($row);

                if ($status === LeadImportRowStatus::INVALID) {
                    $invalid++;

                    continue;
                }

                if ($status === LeadImportRowStatus::NEW) {
                    $leadIdAddedSincePreview = $leadIdsByPhone[$row['normalized_phone'] ?? null] ?? null;

                    if ($leadIdAddedSincePreview !== null) {
                        $createdLeadIdsByRow[$index] = $leadIdAddedSincePreview;
                        $this->updateLead($leadIdAddedSincePreview, $row['attributes']);
                        $duplicated++;

                        continue;
                    }

                    $createdLeadIdsByRow[$index] = $this->createLead($row['attributes']);
                    $created++;

                    continue;
                }

                $leadId = $row['lead_id'] ?? $createdLeadIdsByRow[$row['duplicate_of_row']];
                $this->updateLead($leadId, $row['attributes']);
                $duplicated++;
            }
        });

        return [
            'total' => count($rows),
            'created' => $created,
            'duplicated' => $duplicated,
            'invalid' => $invalid,
        ];
    }

    /**
     * The status may be the enum or, for rows that went through JSON, its
     * scalar value.
     *
     * @param  array<string, mixed>  $row
     */
    private function statusOf(array $row): LeadImportRowStatus
    {
        return $row['status'] instanceof LeadImportRowStatus
            ? $row['status']
            : LeadImportRowStatus::from($row['status']);
    }

    /**
     * The User's Leads that now hold the phone of a row classified as new at
     * preview time: another upload or a manually created Lead may have added
     * it since. Phones are looked up again here, inside the transaction, so
     * those rows are treated as duplicates instead of creating a second Lead.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int> normalized phone => lead id
     */
    private function leadIdsByNormalizedPhone(array $rows): array
    {
        $phones = [];

        foreach ($rows as $row) {
            if ($this->statusOf($row) === LeadImportRowStatus::NEW && ($row['normalized_phone'] ?? null) !== null) {
                $phones[$row['normalized_phone']] = $row['normalized_phone'];
            }
        }

        $leadIds = [];

        foreach (array_chunk(array_values($phones), ParseLeadImportAction::PHONE_LOOKUP_CHUNK_SIZE) as $chunk) {
            $found = Lead::query()
                ->whereIn('normalized_phone', $chunk)
                ->pluck('id', 'normalized_phone')
                ->all();

            $leadIds += $found;
        }

        return $leadIds;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createLead(array $attributes): int
    {
        return Lead::create([
            ...$attributes,
            'status' => LeadStatus::NEW,
        ])->id;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function updateLead(int $leadId, array $attributes): void
    {
        Lead::whereKey($leadId)->update(Arr::only($attributes, self::UPDATABLE_FIELDS));
    }
}
