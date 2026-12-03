<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\BestForms;
use App\Application\Pvp\RankPokemon\LeagueOutcome;
use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pvp\Model\League;

/**
 * One league of the side-by-side grid: a cell per spread, each the rank of the form the
 * league ranks best, without the "/ 4096" every species has. ★ marks the best of the
 * spreads given; green says no trade under the floor beats it; gray, that the CP put the
 * Pokémon past where it had to stop for the league.
 */
final readonly class GridColumn
{
    public const string BEST_MARK = '★';

    public const string PAST = 'powered up past';

    /**
     * @param non-empty-list<RankPokemonResult> $results one per spread, in the order typed
     *
     * @return non-empty-list<string> one cell per spread, in the same order
     */
    public static function cells(array $results, League $league): array
    {
        $outcomes = array_map(static fn(RankPokemonResult $result): ?LeagueOutcome => BestForms::in(
            $result,
            $league,
        )->outcomeFor($league), $results);
        $positions = [];

        foreach ($results as $index => $result) {
            $outcome = $outcomes[$index] ?? null;
            $position = $outcome?->spread?->position;

            if (null !== $position && !PastLeagues::isPast($result, $outcome)) {
                $positions[] = $position;
            }
        }

        $best = [] === $positions ? null : min($positions);

        return array_map(
            static fn(RankPokemonResult $result, ?LeagueOutcome $outcome): string => PastLeagues::isPast(
                $result,
                $outcome,
            )
                    ? \sprintf('<fg=gray>%s</>', self::PAST)
                    : self::cell($outcome, $best, $result->floor),
            $results,
            $outcomes,
        );
    }

    private static function cell(?LeagueOutcome $outcome, ?int $bestPosition, IvFloor $floor): string
    {
        $spread = $outcome?->spread;

        if (null === $outcome || $outcome->ineligible || null === $spread) {
            return '<fg=gray>ineligible</>';
        }

        $mark = $bestPosition === $spread->position ? self::BEST_MARK : ' ';
        $odds = $outcome->tradeOdds;
        $cell = $floor->restricts() && null !== $odds?->position
            ? \sprintf('%s #%d · #%d / %d', $mark, $spread->position, $odds->position, $odds->total)
            : \sprintf('%s #%d', $mark, $spread->position);

        return $floor->restricts() && false === $outcome->tradeOdds?->canBeBeaten()
            ? \sprintf('<fg=green>%s</>', $cell)
            : $cell;
    }
}
