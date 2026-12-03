<?php

declare(strict_types=1);

namespace App\Application\Inventory\FindUnbeaten;

use App\Domain\Inventory\Model\Account;
use App\Domain\Pokemon\Model\IvFloor;
use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\League;

final readonly class FindUnbeatenQuery
{
    /**
     * @param Species      $species the form being weighed: its whole line is looked for
     * @param list<League> $leagues the leagues to look in
     * @param IvFloor      $floor   what can still be hunted; at 0, only a rank 1 is unbeaten
     */
    public function __construct(
        public Species $species,
        public array $leagues,
        public IvFloor $floor,
        public Account $account = new Account(Account::DEFAULT),
    ) {}
}
