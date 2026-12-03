<?php

declare(strict_types=1);

namespace App\Application\Inventory;

use App\Domain\Inventory\Model\InventoryEntry;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\RankedSpread;

/**
 * An entry kept for the same league on the line of the one being added, and the two
 * compared as `form`: the form the league ranks best from the more evolved of the two,
 * the only one both can reach. A spread is null when that form busts the cap with it,
 * and `added` when the newcomer's IVs are not known.
 */
final readonly class RelatedEntry
{
    public function __construct(
        public InventoryEntry $entry,
        public Species $species,
        public Standing $standing,
        public Kinship $kinship,
        public Species $form,
        public ?RankedSpread $kept,
        public ?RankedSpread $added,
    ) {}

    /**
     * Strictly better as the compared form: a tie is no improvement.
     */
    public function isBeaten(): bool
    {
        return self::position($this->added) < self::position($this->kept);
    }

    /**
     * What `--upgrade` may replace: a worse Pokémon, or the same one evolved — its form
     * below, its IVs unchanged.
     */
    public function isUpgradedBy(IvSpread $iv): bool
    {
        return $this->isBeaten() || Kinship::Below === $this->kinship && $this->entry->iv->equals($iv);
    }

    private static function position(?RankedSpread $spread): int
    {
        return $spread->position ?? \PHP_INT_MAX;
    }
}
