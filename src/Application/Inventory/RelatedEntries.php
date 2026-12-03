<?php

declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Inventory\Model\Inventory;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pokemon\Port\SpeciesCatalog;
use App\Domain\Pvp\Model\League;

/**
 * The entries a league keeps on the line of a Pokémon being added, or weighed by `pvp`: the same form, a form
 * that can become it, or one it can become. Two branches — Vaporeon and Umbreon — or a
 * shadow and its regular form are not on the same line.
 */
final readonly class RelatedEntries
{
    public function __construct(
        private SpeciesCatalog $catalog,
        private InventoryRanker $ranker,
    ) {}

    /**
     * Each compared with the newcomer as the form the league ranks best from the more
     * evolved of the two — the only one both can reach. A Dratini kept for the Great
     * League counts as the Dragonair it becomes; against a Dragonite added there, both
     * count as Dragonite.
     *
     * @param ?IvSpread $iv the newcomer's; null when only its line matters, and then
     *                      `RelatedEntry::$added` is null too
     *
     * @return list<RelatedEntry>
     */
    public function of(Species $added, ?IvSpread $iv, League $league, Inventory $inventory): array
    {
        $related = [];
        [$addedForm] = $this->ranker->bestFormIn($added, $league);

        foreach ($inventory->entries($league) as $entry) {
            $kept = $this->catalog->find($entry->species);
            $kinship = null === $kept ? null : $this->kinship($kept, $added);

            if (null === $kept || null === $kinship) {
                continue;
            }

            $form = Kinship::Above === $kinship ? $this->ranker->bestFormIn($kept, $league)[0] : $addedForm;
            $related[] = new RelatedEntry(
                $entry,
                $kept,
                $this->ranker->standing($kept, $entry->iv, $league),
                $kinship,
                $form,
                $this->ranker->spreadAs($form, $entry->iv, $league),
                null === $iv ? null : $this->ranker->spreadAs($form, $iv, $league),
            );
        }

        return $related;
    }

    private function kinship(Species $kept, Species $added): ?Kinship
    {
        if ($kept->id->equals($added->id)) {
            return Kinship::Same;
        }

        if ($this->ranker->canBecome($kept, $added)) {
            return Kinship::Below;
        }

        return $this->ranker->canBecome($added, $kept) ? Kinship::Above : null;
    }
}
