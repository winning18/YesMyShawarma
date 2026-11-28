<?php

namespace App\Services\Orders\Data;

/** A pharmacy sale billed to NHIS or an insurer (R6): the scheme and the member. */
final class PayerData
{
    public function __construct(
        public readonly int $payerId,
        public readonly string $memberName,
        public readonly string $memberNumber,
        public readonly ?string $cccCode = null,
    ) {}
}
