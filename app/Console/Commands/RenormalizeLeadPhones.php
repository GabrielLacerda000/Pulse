<?php

namespace App\Console\Commands;

use App\Actions\RenormalizeLeadPhonesAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Safe to repeat: it only writes the Leads whose normalized phone is out of date.
 *
 * It does not run as an owner: it reaches every User's Leads through the query
 * builder (see .ai/rules/jobs-console.md).
 */
#[Signature('leads:renormalize-phones')]
#[Description('Recompute the normalized phone of every Lead; run it after NormalizePhoneAction changes')]
class RenormalizeLeadPhones extends Command
{
    public function handle(RenormalizeLeadPhonesAction $renormalizeLeadPhones): int
    {
        $changed = $renormalizeLeadPhones->execute();

        $this->info($changed === 1 ? '1 lead updated' : "{$changed} leads updated");

        return self::SUCCESS;
    }
}
