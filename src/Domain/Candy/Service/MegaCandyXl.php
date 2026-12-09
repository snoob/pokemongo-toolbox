<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Pvp\Model\MegaLevel;
use App\Domain\Pvp\Port\MegaLevelTable;

final readonly class MegaCandyXl
{
    public function __construct(
        private MegaLevelTable $levels,
    ) {}

    /**
     * @return non-empty-list<MegaBonus>
     */
    public function bonuses(): array
    {
        $bonuses = [];

        foreach (range(MegaLevel::MIN, MegaLevel::MAX) as $value) {
            $level = new MegaLevel($value);
            $bonuses[] = new MegaBonus($level, (int) round($this->levels->effectsAt($level)->extraCandyXlChance * 100));
        }

        return $bonuses;
    }
}
