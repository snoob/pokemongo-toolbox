<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PowerUpTarget;
use App\Domain\Pvp\Model\RankedSpread;
use App\Domain\Pvp\Model\SpeciesRank;
use App\Domain\Pvp\Model\TradeOdds;

/**
 * `best` is the best spread the IV floor leaves possible, and `tradeOdds` where the
 * given spread stands among those and how many of them beat it; both rankings agree when there is no floor. A league
 * is `ineligible` when no spread above the floor fits under its CP cap.
 *
 * `wildBest` is the best of all 4096, kept beside `best` when the floor leaves it out:
 * what a wild catch could have given. Null without a floor, where it is `best` itself.
 */
final readonly class LeagueOutcome
{
    public function __construct(
        public League $league,
        public ?SpeciesRank $speciesRank,
        public ?RankedSpread $spread,
        public ?RankedSpread $best = null,
        public ?PowerUpTarget $powerUpTo = null,
        public ?PowerUpTarget $bestPowerUpTo = null,
        public bool $ineligible = false,
        public ?RankedSpread $wildBest = null,
        public ?TradeOdds $tradeOdds = null,
    ) {}
}
