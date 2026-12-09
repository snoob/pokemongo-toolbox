<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

final readonly class TradeDistance
{
    public function __construct(
        public int $fromKm,
        public ?int $toKm,
        public Odds $odds,
    ) {}
}
