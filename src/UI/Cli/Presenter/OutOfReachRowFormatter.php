<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\LeagueOutcome;

/**
 * A league the CP says the Pokémon is powered up too far for, in one grey line: only the
 * species rank, enough to tell whether it would have been better there. Every other
 * cell is a dash — IVs, spread to hunt, CP to stop at: none of it can be acted on any
 * more.
 */
final readonly class OutOfReachRowFormatter
{
    /**
     * @param int<2, max> $width the number of columns of the table, padded with dashes
     *
     * @return list<string>
     */
    public function row(LeagueOutcome $outcome, int $width): array
    {
        $rank = $outcome->speciesRank;

        $row = [
            $outcome->league->label(),
            null === $rank
                ? 'unranked'
                : \sprintf('#%d / %d  (score %.1f)', $rank->position, $rank->total, $rank->score),
        ];

        return array_map(
            static fn(string $cell): string => \sprintf('<fg=gray>%s</>', $cell),
            array_pad($row, $width, '—'),
        );
    }
}
