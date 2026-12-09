<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Pvp\Model\IvDeduction;
use App\Domain\Pvp\Model\PokemonLevel;

final readonly class InHand
{
    public function __construct(
        public IvDeduction $deduction,
        public PokemonLevel $level,
        public LevelBand $transfer,
    ) {}
}
