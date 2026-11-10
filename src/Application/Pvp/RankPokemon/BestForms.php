<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pvp\Model\League;

/**
 * The form of the family that answers for each league: the one the league ranks best,
 * as the inventory does (decision 94) — Dragonair rather than Dragonite in the Great
 * League. Where no form is ranked, the last one shown, a final form.
 */
final readonly class BestForms
{
    /**
     * By league id, in the order the leagues first appear: the standard leagues of the
     * family, then the Mega Editions of its megas.
     *
     * @return array<string, EvolutionRanking>
     */
    public static function of(RankPokemonResult $result): array
    {
        $forms = [];

        foreach ($result->evolutions as $ranking) {
            foreach ($ranking->outcomes as $outcome) {
                $forms[$outcome->league->value] ??= self::in($result, $outcome->league);
            }
        }

        return $forms;
    }

    public static function in(RankPokemonResult $result, League $league): EvolutionRanking
    {
        $best = null;
        $bestPosition = \PHP_INT_MAX;
        $last = null;

        foreach ($result->evolutions as $ranking) {
            $outcome = $ranking->outcomeFor($league);

            if (null === $outcome) {
                continue;
            }

            $last = $ranking;
            $position = $outcome->speciesRank->position ?? \PHP_INT_MAX;

            if ($position < $bestPosition) {
                $best = $ranking;
                $bestPosition = $position;
            }
        }

        return $best ?? $last ?? $result->evolutions[0];
    }
}
