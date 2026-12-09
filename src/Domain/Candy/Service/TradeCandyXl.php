<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\Odds;
use App\Domain\Candy\Model\TradeDistance;

final readonly class TradeCandyXl
{
    /**
     * @return non-empty-list<TradeDistance>
     */
    public function distances(): array
    {
        return [
            new TradeDistance(0, 10, new Odds(1, 10)),
            new TradeDistance(10, 100, new Odds(1, 4)),
            new TradeDistance(100, null, Odds::certain()),
        ];
    }
}
