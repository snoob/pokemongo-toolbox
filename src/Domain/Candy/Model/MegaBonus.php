<?php

declare(strict_types=1);

namespace App\Domain\Candy\Model;

use App\Domain\Pvp\Model\MegaLevel;

final readonly class MegaBonus
{
    public function __construct(
        public MegaLevel $level,
        public int $percent,
    ) {}
}
