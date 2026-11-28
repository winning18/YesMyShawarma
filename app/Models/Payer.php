<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * NHIS or a private insurer a pharmacy bills (R6, 2026-11-28). NHIS has no
 * co-pay (owner: the NHIS price only); an insurer may have one.
 */
#[Fillable(['name', 'kind', 'copay_percent', 'notes', 'is_active'])]
class Payer extends Model
{
    public const NHIS = 'nhis';

    public const PRIVATE = 'private';

    protected function casts(): array
    {
        return ['copay_percent' => 'integer', 'is_active' => 'boolean'];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PayerPrice::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    /** The patient's share of a covered item, in percent. */
    public function copay(): int
    {
        return $this->kind === self::NHIS ? 0 : max(0, min(100, $this->copay_percent));
    }
}
