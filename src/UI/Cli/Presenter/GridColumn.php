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
 * spreads given; green says no trade under the floor beats it.
 */
final readonly class GridColumn
{
    public const string BEST_MARK = '★';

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
        $positions = array_filter(array_map(
            static fn(?LeagueOutcome $outcome): ?int => $outcome?->spread?->position,
            $outcomes,
        ));
        $best = [] === $positions ? null : min($positions);

        return array_map(static fn(?LeagueOutcome $outcome): string => self::cell(
            $outcome,
            $best,
            $results[0]->floor,
        ), $outcomes);
    }

    private static function cell(?LeagueOutcome $outcome, ?int $bestPosition, IvFloor $floor): string
    {
        $spread = $outcome?->spread;

        if (null === $outcome || $outcome->ineligible || null === $spread) {
            return '<fg=gray>ineligible</>';
        }

        $mark = $bestPosition === $spread->position ? self::BEST_MARK : ' ';
        $cell = \sprintf('%s #%d  %.2f %%', $mark, $spread->position, $spread->percentOfBest);

        return $floor->restricts() && false === $outcome->tradeOdds?->canBeBeaten()
            ? \sprintf('<fg=green>%s</>', $cell)
            : $cell;
    }
}
