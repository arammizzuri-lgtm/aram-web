<?php

namespace App\Services\Deals;

use App\Support\Money;

/** One item as the client sees it. */
final readonly class PaperLine
{
    public function __construct(
        public int $lineId,
        public string $name,
        public ?string $nameKu,
        public ?string $specification,
        public ?string $photo,
        public string $quantity,
        public string $unit,
        public Money $price,
        public Money $total,
    ) {}
}
