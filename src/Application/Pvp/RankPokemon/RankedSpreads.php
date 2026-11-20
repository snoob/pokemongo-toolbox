<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

/**
 * Every spread typed, in that order: ranked, or refused by the CP typed with it.
 */
final readonly class RankedSpreads
{
    /**
     * @param non-empty-list<RankPokemonResult|RefusedSpread> $rows
     */
    public function __construct(
        public array $rows,
    ) {}

    /**
     * @return list<RankPokemonResult>
     */
    public function results(): array
    {
        return array_values(array_filter(
            $this->rows,
            static fn(RankPokemonResult|RefusedSpread $row): bool => $row instanceof RankPokemonResult,
        ));
    }

    /**
     * @return list<RefusedSpread>
     */
    public function refused(): array
    {
        return array_values(array_filter(
            $this->rows,
            static fn(RankPokemonResult|RefusedSpread $row): bool => $row instanceof RefusedSpread,
        ));
    }
}
