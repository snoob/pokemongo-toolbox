<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\CpRange;
use App\Domain\Candy\Model\LevelBand;

final readonly class CatchOutcome
{
    /**
     * @param list<float> $withMega the percent of each roll per Mega bonus, in the order of the result's megaBonuses
     */
    public function __construct(
        public LevelBand $band,
        public float $withoutMega,
        public array $withMega,
        public ?CpRange $cp = null,
    ) {}
}
