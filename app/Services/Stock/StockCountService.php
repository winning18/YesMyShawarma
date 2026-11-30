<?php

namespace App\Services\Stock;

use App\Models\MenuItem;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock counts at a pharmacy or shop (owner-approved 2026-11-27; plan step
 * R4). Starting one lists every active product (or one category's) with what
 * the system has; staff enter what's on the shelf, saving as they go;
 * finishing corrects each counted product by (counted - expected), so sales
 * made while counting still count. A product left blank isn't changed. One
 * open count per branch. Extra units of a product with an expiry date need
 * that date (owner, 2026-11-30), so they never sit in stock unwatched.
 */
class StockCountService
{
    public function __construct(
        private readonly ProductStockService $stock,
        private readonly StockService $movements,
    ) {}

    public function start(int $branchId, User $by, ?int $categoryId = null, ?string $note = null): StockCount
    {
        if (StockCount::withoutGlobalScopes()->where('branch_id', $branchId)->where('status', StockCount::OPEN)->exists()) {
            throw ValidationException::withMessages(['count' => __('A count is already open at this branch. Finish or cancel it first.')]);
        }

        return DB::transaction(function () use ($branchId, $by, $categoryId, $note) {
            $count = StockCount::create(['branch_id' => $branchId, 'status' => StockCount::OPEN, 'started_by' => $by->id, 'note' => $note]);

            MenuItem::where('is_active', true)->whereDoesntHave('variants')->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))->orderBy('name')
                ->each(function (MenuItem $product) use ($count, $branchId, $by) {
                    $item = $this->stock->itemFor($product, $branchId, $by);
                    $count->items()->create(['stock_item_id' => $item->id, 'expected' => $item->quantity]);
                });

            if ($count->items()->doesntExist()) {
                throw ValidationException::withMessages(['count' => __('There are no active products to count.')]);
            }

            return $count;
        });
    }

    /**
     * @param  array<int, string|int|float|null>  $counted  stock_count_item_id => counted ('' or null = not counted yet)
     * @param  array<int, string|null>  $expiries  stock_count_item_id => expiry of the extra units (Y-m-d)
     */
    public function save(StockCount $count, array $counted, array $expiries = []): void
    {
        $this->assertOpen($count);

        foreach ($count->items()->whereIn('id', array_keys($counted + $expiries))->get() as $line) {
            $value = array_key_exists($line->id, $counted) ? $counted[$line->id] : $line->counted;
            if ($value !== null && $value !== '' && (! is_numeric($value) || $value < 0)) {
                throw ValidationException::withMessages(["counted.{$line->id}" => __(':name: enter the number on the shelf, 0 or more.', ['name' => $line->stockItem->name])]);
            }
            $expiry = array_key_exists($line->id, $expiries) ? $this->date($expiries[$line->id], $line->id, $line->stockItem->name) : $line->expiry_date;
            $line->update(['counted' => ($value === null || $value === '') ? null : $value, 'expiry_date' => $expiry]);
        }
    }

    /** @return int how many products were corrected */
    public function finish(StockCount $count, User $by): int
    {
        $this->assertOpen($count);

        $batches = app(BatchService::class);
        $lines = $count->items()->whereNotNull('counted')->with('stockItem.menuItem')->get();

        // Extra units of a product with an expiry date: every one needs its date first.
        $missing = $lines->filter(fn ($line) => $line->expiry_date === null && $this->extra($line) > 0 && $batches->tracks($line->stockItem->menuItem));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages($missing->mapWithKeys(fn ($line) => ["expiry.{$line->id}" => __(':name: you found :n more than the system had. Enter their expiry date from the pack.', ['name' => $line->stockItem->name, 'n' => rtrim(rtrim(number_format($this->extra($line), 2, '.', ''), '0'), '.')])])->all());
        }

        return DB::transaction(function () use ($count, $by, $lines, $batches) {
            $corrected = 0;
            foreach ($lines as $line) {
                $change = $this->extra($line);
                if (abs($change) >= 0.005) {
                    $this->movements->record($line->stockItem, $by, StockMovement::TYPE_COUNT, $change, [StockMovement::SOURCE_STOCK_COUNT, $count->id], __('Stock count'));
                    // A product with an expiry date: its batches follow (R5).
                    if ($batches->tracks($line->stockItem->menuItem)) {
                        $batches->adjust($line->stockItem, $change, $change > 0 ? $line->expiry_date : null);
                    }
                    $corrected++;
                }
            }
            $count->update(['status' => StockCount::FINISHED, 'finished_by' => $by->id, 'finished_at' => now()]);

            return $corrected;
        });
    }

    public function cancel(StockCount $count): void
    {
        $this->assertOpen($count);
        $count->update(['status' => StockCount::CANCELLED]);
    }

    /** Counted less what the system had: + found more, - missing. */
    private function extra(StockCountItem $line): float
    {
        return (float) $line->counted - (float) $line->expected;
    }

    private function date(?string $value, int $lineId, string $name): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', trim($value), 'Africa/Accra');
        } catch (\Throwable) {
            throw ValidationException::withMessages(["expiry.{$lineId}" => __(':name: the expiry date isn\'t a date. Pick it from the calendar.', ['name' => $name])]);
        }
    }

    private function assertOpen(StockCount $count): void
    {
        if ($count->status !== StockCount::OPEN) {
            throw ValidationException::withMessages(['count' => __('This count is already finished or cancelled.')]);
        }
    }
}
