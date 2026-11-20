<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pvp\Model\IvDeduction;
use App\Domain\Pvp\Model\PokemonLevel;

/**
 * What the CP read in the game says: how it settled the IVs, and — since it also gives
 * the level — which leagues the Pokémon is already powered up too far for.
 */
final readonly class CpReading
{
    public function __construct(
        public IvDeduction $deduction,
    ) {}

    /**
     * The level the Pokémon sits at. When the CP fits several, the lowest: a league is
     * only out of reach when the Pokémon is surely past it.
     */
    public function level(): PokemonLevel
    {
        return $this->deduction->levels[0];
    }

    /**
     * Whether the form must stop below that level in this league: evolving keeps the
     * level, so the Pokémon in hand can no longer fight there.
     */
    public function isOutOfReach(LeagueOutcome $outcome): bool
    {
        return $outcome->isPastAt($this->level());
    }
}
