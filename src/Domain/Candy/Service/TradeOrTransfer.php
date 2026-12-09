<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\Better;
use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Model\TradeDistance;
use App\Domain\Pvp\Model\PokemonLevel;

final readonly class TradeOrTransfer
{
    public function __construct(
        private TransferCandyXl $transfers,
    ) {}

    public function transferFrom(TradeDistance $trade): ?PokemonLevel
    {
        foreach ($this->transfers->bands() as $band) {
            if ($band->odds->beats($trade->odds)) {
                return $band->from;
            }
        }

        return null;
    }

    public function better(TradeDistance $trade, LevelBand $transfer): Better
    {
        return match (true) {
            $trade->odds->beats($transfer->odds) => Better::Trade,
            $transfer->odds->beats($trade->odds) => Better::Transfer,
            default => Better::Either,
        };
    }
}
