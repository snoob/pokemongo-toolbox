<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pvp\Model\League;

/**
 * The grid's leagues a spread's CP says it went past: evolving keeps the level, so the
 * Pokémon in hand can no longer fight there.
 */
final readonly class PastLeagues
{
    /**
     * Whether the CP says the Pokémon in hand has already gone past this league.
     */
    public static function isPast(RankPokemonResult $result, ?LeagueOutcome $outcome): bool
    {
        return null !== $outcome && true === $result->cpReading?->isOutOfReach($outcome);
    }

    /**
     * Whether the CP put any spread past one of these leagues: the gray then needs a word.
     *
     * @param list<RankPokemonResult> $results
     * @param list<string>            $leagues league ids
     */
    public static function any(array $results, array $leagues): bool
    {
        foreach ($leagues as $id) {
            $league = League::from($id);

            foreach ($results as $result) {
                if (self::isPast($result, BestForms::in($result, $league)->outcomeFor($league))) {
                    return true;
                }
            }
        }

        return false;
    }
}
