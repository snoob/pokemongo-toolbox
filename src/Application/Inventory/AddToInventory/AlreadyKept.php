<?php

declare(strict_types=1);

namespace App\Application\Inventory\AddToInventory;

use App\Application\Inventory\RelatedEntry;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\League;

/**
 * The league already keeps that Pokémon's line: the same form, or one that can become it.
 * `upgradable` when `--upgrade` would replace every entry named, as when the newcomer is
 * better or the same Pokémon evolved; otherwise the entries it does not beat.
 */
final class AlreadyKept extends \DomainException
{
    /**
     * @param non-empty-list<RelatedEntry> $entries
     */
    public function __construct(
        public readonly Species $species,
        public readonly League $league,
        /** @var non-empty-list<RelatedEntry> */
        public readonly array $entries,
        public readonly bool $upgradable,
    ) {
        parent::__construct(\sprintf('%s is already kept for the %s.', $species->id, $league->label()));
    }
}
