<?php

declare(strict_types=1);

namespace App\Application\Inventory\FindEvolvable;

use App\Application\Inventory\InventoryRanker;
use App\Application\Inventory\ListInventory\InventoryLine;
use App\Application\Inventory\ListInventory\ListInventoryResult;
use App\Domain\Inventory\Port\InventoryRepository;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Port\SpeciesCatalog;
use App\Domain\Pokemon\Service\SpeciesResolver;

final readonly class FindEvolvableHandler
{
    public function __construct(
        private InventoryRepository $repository,
        private SpeciesCatalog $catalog,
        private InventoryRanker $ranker,
        private SpeciesResolver $resolver,
    ) {}

    /**
     * Every entry of a form below the one named that can become it, in the order of
     * `inventory:list`; the named form itself is not one.
     *
     * @throws SpeciesNotFound
     * @throws AmbiguousSpecies
     */
    public function __invoke(FindEvolvableQuery $query): ListInventoryResult
    {
        $match = $query->shadow
            ? $this->resolver->resolveShadow($query->pokemon)
            : $this->resolver->resolve($query->pokemon);
        $target = $match->species;
        $lines = [];

        foreach ($this->repository->load($query->account)->entries($query->league) as $entry) {
            $kept = $this->catalog->find($entry->species);

            if (null === $kept || $kept->id->equals($target->id) || !$this->ranker->canBecome($kept, $target)) {
                continue;
            }

            $lines[] = new InventoryLine($entry, $kept, $this->ranker->standing($kept, $entry->iv, $entry->league));
        }

        usort($lines, static fn(InventoryLine $a, InventoryLine $b): int => $a->rankOrder() <=> $b->rankOrder());

        return new ListInventoryResult($lines, $query->account, $target, $match->guessed ? $query->pokemon : null);
    }
}
