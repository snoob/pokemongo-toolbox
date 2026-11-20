<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Exception\SpeciesIneligibleForLeague;
use App\Domain\Pvp\Model\IvRanking;
use App\Domain\Pvp\Model\League;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Service\IvRankCalculator;

/**
 * Ranking 4096 spreads is the costly part of a PvP ranking, and it depends on neither
 * the IVs nor the floor: each form's ranking is computed once per league and level cap,
 * and reused when several IVs of the same species are weighed in one run.
 */
final class IvRankingCache
{
    /** @var array<string, IvRanking|false> false when the form busts the CP cap */
    private array $rankings = [];

    public function __construct(
        private readonly IvRankCalculator $calculator,
    ) {}

    /**
     * @throws SpeciesIneligibleForLeague when no spread fits under the CP cap
     */
    public function rank(Species $species, League $league, PokemonLevel $levelCap): IvRanking
    {
        $key = \sprintf('%s|%s|%s', $species->id->value, $league->value, $levelCap);

        if (!\array_key_exists($key, $this->rankings)) {
            $this->rankings[$key] = $this->rankOrFalse($species, $league, $levelCap);
        }

        $ranking = $this->rankings[$key];

        return false === $ranking ? throw new SpeciesIneligibleForLeague($league) : $ranking;
    }

    /**
     * The highest level at which that spread of the form fits under the cap; null when
     * the form fits at no level.
     */
    public function levelUnderCap(Species $species, IvSpread $iv, League $league, PokemonLevel $levelCap): ?PokemonLevel
    {
        try {
            return $this->rank($species, $league, $levelCap)->for($iv)->level;
        } catch (SpeciesIneligibleForLeague) {
            return null;
        }
    }

    private function rankOrFalse(Species $species, League $league, PokemonLevel $levelCap): IvRanking|false
    {
        try {
            return $this->calculator->rank($species->baseStats, $league, $levelCap);
        } catch (SpeciesIneligibleForLeague) {
            return false;
        }
    }
}
