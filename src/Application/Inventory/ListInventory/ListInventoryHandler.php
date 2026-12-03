<?php

declare(strict_types=1);

namespace App\Application\Inventory\ListInventory;

use App\Application\Inventory\InventoryRanker;
use App\Domain\Inventory\Model\InventoryEntry;
use App\Domain\Inventory\Port\InventoryRepository;
use App\Domain\Pokemon\Exception\AmbiguousSpecies;
use App\Domain\Pokemon\Exception\SpeciesNotFound;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\SpeciesId;
use App\Domain\Pokemon\Port\SpeciesCatalog;
use App\Domain\Pokemon\Service\SpeciesResolver;
use App\Domain\Pvp\Exception\RankOutOfRange;

final readonly class ListInventoryHandler
{
    public function __construct(
        private InventoryRepository $repository,
        private SpeciesCatalog $catalog,
        private InventoryRanker $ranker,
        private SpeciesResolver $resolver,
    ) {}

    /**
     * @throws SpeciesNotFound
     * @throws AmbiguousSpecies
     * @throws RankOutOfRange
     * @throws \InvalidArgumentException for a rank without one Pokémon and one league, or
     *                                   `upgradable` without a floor
     */
    public function __invoke(ListInventoryQuery $query): ListInventoryResult
    {
        $floor = $query->tradeFloor();
        $entries = array_filter(
            $this->repository->load($query->account)->entries(),
            static fn(InventoryEntry $e): bool => $query->covers($e->league),
        );
        $species = null;
        $guessedFrom = null;

        if (null !== $query->pokemon) {
            $match = $this->resolver->resolve($query->pokemon);
            $species = $match->species;
            $guessedFrom = $match->guessed ? $query->pokemon : null;
            $forms = $query->shadow ? [$species->id->shadow()] : [$species->id, $species->id->shadow()];
            $entries = array_filter($entries, static fn(InventoryEntry $e): bool => self::isOneOf($e->species, $forms));
        }

        $iv = $query->ivs;

        if (\is_int($iv)) {
            if (null === $species || 1 !== \count($query->leagues)) {
                throw new \InvalidArgumentException('A rank only means something for a Pokémon and a league.');
            }

            $iv = $this->ranker->spreadRanked($species, $query->leagues[0], $iv);
        }

        if ($iv instanceof IvSpread) {
            $entries = array_filter($entries, static fn(InventoryEntry $e): bool => $e->iv->equals($iv));
        }

        $lines = array_map(fn(InventoryEntry $e): InventoryLine => $this->line($e, $floor), array_values($entries));

        if ($query->upgradable) {
            $lines = array_values(array_filter($lines, static fn(InventoryLine $l): bool => $l->isUpgradable()));
        }

        // A stable sort: equal ranks keep the order they were added in. The display breaks
        // those ties by name, which only it knows in the language shown.
        usort($lines, static fn(InventoryLine $a, InventoryLine $b): int => $a->rankOrder() <=> $b->rankOrder());

        return new ListInventoryResult($lines, $query->account, $species, $guessedFrom, $floor, $query->upgradable);
    }

    private function line(InventoryEntry $entry, ?IvFloor $floor): InventoryLine
    {
        $species = $this->catalog->find($entry->species);
        $standing = null === $species ? null : $this->ranker->standing($species, $entry->iv, $entry->league);
        $odds =
            null === $floor || null === $standing?->spread
                ? null
                : $this->ranker->rankingAs($standing->form, $entry->league)?->tradeOdds($entry->iv, $floor);

        return new InventoryLine($entry, $species, $standing, $odds);
    }

    /**
     * @param list<SpeciesId> $forms
     */
    private static function isOneOf(SpeciesId $id, array $forms): bool
    {
        foreach ($forms as $form) {
            if ($form->equals($id)) {
                return true;
            }
        }

        return false;
    }
}
