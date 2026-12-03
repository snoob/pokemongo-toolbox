<?php

declare(strict_types=1);

namespace App\Application\Inventory\FindUnbeaten;

use App\Application\Inventory\InventoryRanker;
use App\Application\Inventory\RelatedEntries;
use App\Domain\Inventory\Port\InventoryRepository;

/**
 * What the inventory already keeps on a Pokémon's line that nothing the floor leaves
 * possible beats: no point hunting or trading for that league. At floor 0, a rank 1 or a
 * spread tied with it.
 */
final readonly class FindUnbeatenHandler
{
    public function __construct(
        private InventoryRepository $repository,
        private InventoryRanker $ranker,
        private RelatedEntries $related,
    ) {}

    /**
     * @throws \RuntimeException when the inventory cannot be read
     *
     * @return list<UnbeatenEntry> in the order of the leagues asked
     */
    public function __invoke(FindUnbeatenQuery $query): array
    {
        $inventory = $this->repository->load($query->account);
        $unbeaten = [];

        foreach ($query->leagues as $league) {
            foreach ($this->related->of($query->species, null, $league, $inventory) as $related) {
                $odds = null === $related->kept
                    ? null
                    : $this->ranker->rankingAs($related->form, $league)?->tradeOdds($related->entry->iv, $query->floor);

                if (null !== $related->kept && null !== $odds && !$odds->canBeBeaten()) {
                    $unbeaten[] = new UnbeatenEntry($related, $related->kept, $odds);
                }
            }
        }

        return $unbeaten;
    }
}
