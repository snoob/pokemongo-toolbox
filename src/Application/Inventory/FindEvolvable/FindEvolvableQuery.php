<?php

declare(strict_types=1);

namespace App\Application\Inventory\FindEvolvable;

use App\Domain\Inventory\Model\Account;
use App\Domain\Pvp\Model\League;

/**
 * The kept Pokémon that can evolve into the one named: what `inventory:add <pokemon> -u`
 * offers to evolve when no IVs are typed.
 */
final readonly class FindEvolvableQuery
{
    /**
     * @param string $pokemon a name or a Pokédex number, resolved like `inventory:add`'s
     * @param ?League $league null looks in every league
     */
    public function __construct(
        public string $pokemon,
        public ?League $league = null,
        public bool $shadow = false,
        public Account $account = new Account(Account::DEFAULT),
    ) {}
}
