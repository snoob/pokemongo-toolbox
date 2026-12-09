<?php

declare(strict_types=1);

namespace App\Application\Candy\CandyInfo;

use App\Domain\Candy\Model\CpRange;
use App\Domain\Candy\Model\LevelBand;

final readonly class TransferOutcome
{
    public function __construct(
        public LevelBand $band,
        public ?CpRange $cp = null,
    ) {}
}
