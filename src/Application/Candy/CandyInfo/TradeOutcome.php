<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\Better;
use App\Domain\Candy\Model\CpSwitch;
use App\Domain\Candy\Model\TradeDistance;
use App\Domain\Pvp\Model\PokemonLevel;

final readonly class TradeOutcome
{
    public function __construct(
        public TradeDistance $distance,
        public ?PokemonLevel $transferFrom,
        public ?CpSwitch $cp = null,
        public ?Better $forYours = null,
    ) {}
}
