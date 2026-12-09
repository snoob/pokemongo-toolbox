<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

use App\Domain\Pvp\Model\PokemonLevel;

final readonly class LevelBand
{
    public function __construct(
        public PokemonLevel $from,
        public PokemonLevel $to,
        public Odds $odds,
    ) {}
}
