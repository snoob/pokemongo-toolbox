<?php

declare(strict_types=1);

namespace App\Application\Inventory\FindUnbeaten;

use App\Application\Inventory\RelatedEntry;
use App\Domain\Pvp\Model\RankedSpread;
use App\Domain\Pvp\Model\TradeOdds;

/**
 * A kept Pokémon on the weighed one's line that no spread above the floor beats, weighed
 * as `related->form`; `spread` is where its IVs place as that form.
 */
final readonly class UnbeatenEntry
{
    public function __construct(
        public RelatedEntry $related,
        public RankedSpread $spread,
        public TradeOdds $odds,
    ) {}
}
