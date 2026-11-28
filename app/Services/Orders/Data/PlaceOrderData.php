<?php

namespace App\Services\Orders\Data;

use DateTimeInterface;

final class PlaceOrderData
{
    /**
     * @param  ?string  $customerPhone  Required at web checkout; optional at the POS
     *                                  (CustomerService::findOrCreateByPhone() never
     *                                  deduplicates a null phone — each walk-in with
     *                                  none gets its own anonymous Customer row).
     * @param  string  $fulfilmentType  'delivery' | 'pickup' | 'dine_in' or 'counter' (POS only)
     * @param  string  $paymentMethod  'paystack' | 'cash' | 'momo'
     * @param  PlaceOrderItemData[]  $items
     * @param  string  $channel  'web' | 'pos'
     * @param  ?string  $actorType  who placed it, for order_events — defaults to
     *                              'customer' in OrderCreationService when null.
     *                              A POS-entered order passes the staff member's
     *                              role (see BranchContext::primaryRoleFor()).
     * @param  ?int  $actorId  paired with $actorType — defaults to the resolved
     *                         Customer's id when null.
     * @param  ?string  $paymentReference  MoMo only — the transaction ID staff read
     *                                     off the customer's MoMo payment, entered at
     *                                     the POS terminal. Optional: staff may skip it
     *                                     during a rush and enter it later (see
     *                                     PaymentConfirmationService::confirmMomo()),
     *                                     in which case the order stays payment_status
     *                                     'pending' until then. Never set for cash or
     *                                     paystack — see payments.md.
     * @param  ?string  $deliveryFeePaidBy  POS MoMo delivery orders only — 'momo' or
     *                                      'rider_cash' (Order::DELIVERY_FEE_PAID_BY).
     *                                      Ignored for every other order.
     * @param  ?string  $source  Order::SOURCE_WHATSAPP for a WhatsApp group order
     *                           (GH₵10 off the food), null otherwise.
     * @param  ?ComplimentaryData  $complimentary  required when $paymentMethod is
     *                                             Order::COMPLIMENTARY (a freebie).
     */
    public function __construct(
        public readonly ?string $customerPhone,
        public readonly ?string $customerName,
        public readonly int $branchId,
        public readonly string $fulfilmentType,
        public readonly string $paymentMethod,
        public readonly array $items,
        public readonly ?DeliveryAddressData $deliveryAddress = null,
        public readonly ?DateTimeInterface $scheduledFor = null,
        public readonly ?string $instructions = null,
        public readonly ?string $promoCode = null,
        public readonly string $channel = 'web',
        public readonly ?string $actorType = null,
        public readonly ?int $actorId = null,
        public readonly ?string $paymentReference = null,
        public readonly ?string $deliveryFeePaidBy = null,
        public readonly ?string $source = null,
        public readonly ?ComplimentaryData $complimentary = null,
        // A round on a table's bill (Tables module): paid when the bill is settled.
        public readonly ?int $tableTabId = null,
        // A pharmacy sale billed to NHIS or an insurer (R6).
        public readonly ?PayerData $payer = null,
        // A sale on a customer's credit account (R10), and the manager who approved going over its limit.
        public readonly ?int $creditAccountId = null,
        public readonly ?int $creditApprovedBy = null,
    ) {}
}
