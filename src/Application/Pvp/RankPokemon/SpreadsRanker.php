<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pvp\Exception\IvMismatch;

/**
 * Ranks every spread typed. With several, a CP that does not settle its spread refuses
 * that spread alone: the others are still weighed, and the misread shows where it was
 * typed. A spread on its own is refused outright, with the candidates the CP leaves.
 */
final readonly class SpreadsRanker
{
    public function __construct(
        private RankPokemonHandler $handler,
    ) {}

    /**
     * @param non-empty-list<RankPokemonQuery> $queries one per spread, in the order typed
     *
     * @throws IvMismatch when the only spread typed is refused
     */
    public function __invoke(array $queries): RankedSpreads
    {
        if (1 === \count($queries)) {
            return new RankedSpreads([($this->handler)($queries[0])]);
        }

        return new RankedSpreads(array_map($this->rank(...), $queries));
    }

    private function rank(RankPokemonQuery $query): RankPokemonResult|RefusedSpread
    {
        try {
            return ($this->handler)($query);
        } catch (IvMismatch $e) {
            if (null === $query->iv || null === $query->cp) {
                throw $e;
            }

            return new RefusedSpread($query->iv, $query->cp, $e);
        }
    }
}
