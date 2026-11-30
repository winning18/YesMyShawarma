<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Services\Notifications\StockAlertNotifier;
use App\Services\Settings\BusinessType;
use App\Services\Stock\BatchService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * A pharmacy's or shop's weekly expiry alert (R5, 2026-11-27; shops and the
 * push to managers 2026-11-30; how often and how far ahead to confirm with
 * the pilot pharmacist): per branch, how many batches have expired and how
 * many expire within the warning days. An SMS to owners, a push to owners
 * and the branch's managers (StockAlertNotifier); the dashboard's Stock
 * alerts panel shows the same any day.
 */
#[Signature('expresspos:expiry-alerts')]
#[Description('Alert a pharmacy or shop about expired and soon-to-expire batches')]
class ExpiryAlertsCommand extends Command
{
    public function handle(BusinessType $type, BatchService $batches, StockAlertNotifier $alerts): int
    {
        if ($type->isRestaurant()) {
            return self::SUCCESS;
        }

        $today = now('Africa/Accra')->startOfDay();
        foreach (Branch::where('is_active', true)->get() as $branch) {
            $due = $batches->expiring($branch->id);
            if ($due->isEmpty()) {
                continue;
            }
            $expired = $due->filter(fn ($b) => $b->expiry_date->lt($today))->count();
            $this->line($alerts->expiry($branch, $due->count() - $expired, $expired, $batches->warningDays()));
        }

        return self::SUCCESS;
    }
}
