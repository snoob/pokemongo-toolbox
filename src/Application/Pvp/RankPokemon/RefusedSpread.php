<?php

declare(strict_types=1);

namespace App\Application\Pvp\RankPokemon;

use App\Domain\Pokemon\Model\IvPattern;
use App\Domain\Pvp\Exception\IvMismatch;
use App\Domain\Pvp\Model\Cp;

/**
 * A spread of the grid its CP did not settle. It keeps its row, so a misread shows
 * where it was typed while the other spreads are still weighed.
 */
final readonly class RefusedSpread
{
    public function __construct(
        public IvPattern $iv,
        public Cp $cp,
        public IvMismatch $reason,
    ) {}

    public function typed(): string
    {
        return \sprintf('%s@%d', $this->iv, $this->cp->value);
    }
}
