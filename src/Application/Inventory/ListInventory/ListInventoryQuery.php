<?php

declare(strict_types=1);

namespace App\Application\Inventory\ListInventory;

use App\Domain\Inventory\Model\Account;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pvp\Model\League;

/**
 * What to list, each filter narrowing the one before: the leagues, the Pokémon — its
 * regular and shadow forms, or the shadow alone — and its IVs, or their rank, which only
 * a Pokémon and a single league give a meaning; last, with `upgradable`, only what a
 * trade at the floor can still beat.
 */
final readonly class ListInventoryQuery
{
    /**
     * @param list<League> $leagues empty lists every league
     * @param ?string $pokemon a name or a Pokédex number, resolved like `inventory:add`'s
     * @param IvSpread|positive-int|null $ivs a spread, or its rank as `inventory:add` reads it
     * @param ?IvFloor $floor the floor of the trade each entry is weighed against; null
     *                        or 0 weighs none
     * @param bool $upgradable only what a trade at that floor can still beat; needs a floor
     */
    public function __construct(
        public array $leagues = [],
        public Account $account = new Account(Account::DEFAULT),
        public ?string $pokemon = null,
        public bool $shadow = false,
        public IvSpread|int|null $ivs = null,
        public ?IvFloor $floor = null,
        public bool $upgradable = false,
    ) {}

    public function covers(League $league): bool
    {
        return [] === $this->leagues || \in_array($league, $this->leagues, true);
    }

    /**
     * The floor to weigh each entry at; null when there is none to weigh.
     *
     * @throws \InvalidArgumentException when `upgradable` comes without a floor above 0
     */
    public function tradeFloor(): ?IvFloor
    {
        if (true === $this->floor?->restricts()) {
            return $this->floor;
        }

        return $this->upgradable
            ? throw new \InvalidArgumentException(
                'What a trade can improve needs its floor, above 0: --floor=best for a Best Friend one.',
            )
            : null;
    }
}
