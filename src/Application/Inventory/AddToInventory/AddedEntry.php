<?php

declare(strict_types=1);

namespace App\Application\Inventory\AddToInventory;

use App\Application\Inventory\RelatedEntry;
use App\Application\Inventory\Standing;
use App\Domain\Inventory\Model\InventoryEntry;

/**
 * An entry just added and what it is worth in its league; the entries `--upgrade`
 * replaced with it, and those of its line kept beside it — forms it can become.
 */
final readonly class AddedEntry
{
    /**
     * @param list<RelatedEntry> $replaced
     * @param list<RelatedEntry> $beside
     */
    public function __construct(
        public InventoryEntry $entry,
        public Standing $standing,
        /** @var list<RelatedEntry> */
        public array $replaced = [],
        /** @var list<RelatedEntry> */
        public array $beside = [],
    ) {}
}
