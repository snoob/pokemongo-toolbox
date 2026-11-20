<?php

declare(strict_types=1);

namespace App\UI\Cli\Presenter;

use App\Application\Pvp\RankPokemon\RankPokemonResult;
use App\Domain\Pvp\Model\PokemonLevel;

/**
 * The first cell of a grid row.
 */
final readonly class GridRowLabel
{
    /**
     * The first cell of a row: the IVs, and when a CP came with them, that CP and the
     * level it gives — what to hold against the game to catch a misread.
     */
    public static function of(RankPokemonResult $result): string
    {
        $deduction = $result->cpReading?->deduction;

        if (null === $deduction) {
            return (string) $result->iv;
        }

        return \sprintf(
            '%s%s  CP %d lvl %s',
            $deduction->iv,
            $deduction->guessed ? '*' : '',
            $deduction->cp->value,
            implode('/', array_map(static fn(PokemonLevel $level): string => (string) $level, $deduction->levels)),
        );
    }
}
