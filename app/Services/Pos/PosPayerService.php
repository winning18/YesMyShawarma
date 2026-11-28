<?php

namespace App\Services\Pos;

use App\Models\Payer;
use App\Services\Insurance\PayerPricingService;
use App\Services\Orders\Data\PayerData;
use App\Services\Settings\BusinessType;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

/**
 * The scheme the sale on a pharmacy's till is billed to (R6, 2026-11-28):
 * chosen with the member's details by any cashier (owner), kept with the
 * POS cart until the sale is placed or held.
 */
class PosPayerService
{
    private const SESSION_KEY = 'pos_payer';

    public function __construct(private readonly PayerPricingService $pricing) {}

    public function applies(): bool
    {
        return app(BusinessType::class)->current() === BusinessType::PHARMACY;
    }

    /** @param  array{member_name: string, member_number: string, ccc_code?: ?string}  $member */
    public function set(Payer $payer, array $member): void
    {
        if (! $payer->is_active) {
            throw ValidationException::withMessages(['payer_id' => __('That scheme isn\'t taken any more.')]);
        }
        Session::put(self::SESSION_KEY, [
            'payer_id' => $payer->id,
            'member_name' => trim($member['member_name']),
            'member_number' => trim($member['member_number']),
            'ccc_code' => trim((string) ($member['ccc_code'] ?? '')) ?: null,
        ]);
    }

    public function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    public function data(): ?PayerData
    {
        $s = $this->applies() ? Session::get(self::SESSION_KEY) : null;

        return $s ? new PayerData($s['payer_id'], $s['member_name'], $s['member_number'], $s['ccc_code']) : null;
    }

    /**
     * The cart's lines at the scheme's prices, for the till.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{lines: list<array<string, mixed>>, subtotal: int, payer: ?array<string, mixed>}
     */
    public function price(array $lines, int $subtotal): array
    {
        $data = $this->data();
        $payer = $data ? Payer::find($data->payerId) : null;
        if (! $payer) {
            return ['lines' => $lines, 'subtotal' => $subtotal, 'payer' => null];
        }

        [$lines, $subtotal, $owes] = $this->pricing->apply($lines, $payer);

        return ['lines' => $lines, 'subtotal' => $subtotal, 'payer' => [
            'id' => $payer->id, 'name' => $payer->name, 'kind' => $payer->kind, 'copay' => $payer->copay(),
            'member_name' => $data->memberName, 'member_number' => $data->memberNumber, 'ccc_code' => $data->cccCode,
            'owes' => $owes,
        ]];
    }
}
