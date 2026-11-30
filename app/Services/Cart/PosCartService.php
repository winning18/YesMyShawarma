<?php

namespace App\Services\Cart;

/**
 * Identical to CartService in every respect except which session key it
 * reads/writes — a staff member's POS cart and a customer's checkout cart
 * must never share state, even in the same browser session.
 */
class PosCartService extends CartService
{
    /** Tables (2026-11-20): each table keeps its own unsent items. */
    private ?int $tableId = null;

    public function forTable(?int $tableId): static
    {
        $this->tableId = $tableId ?: null;

        return $this;
    }

    /** The till sells at the branch's shop price (2026-11-30). */
    protected function online(): bool
    {
        return false;
    }

    protected function sessionKey(): string
    {
        return $this->tableId ? 'pos_cart_table_'.$this->tableId : 'pos_cart';
    }
}
