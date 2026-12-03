<?php

declare(strict_types=1);

namespace App\Application\Inventory\AddToInventory;

use App\Domain\Pokemon\Model\Species;
use App\Domain\Pvp\Model\League;

/**
 * `--upgrade` found nothing of that line kept for the league.
 */
final class NothingToUpgrade extends \DomainException
{
    public function __construct(
        public readonly Species $species,
        public readonly League $league,
    ) {
        parent::__construct(\sprintf('Nothing of the %s line is kept for the %s.', $species->id, $league->label()));
    }
}
