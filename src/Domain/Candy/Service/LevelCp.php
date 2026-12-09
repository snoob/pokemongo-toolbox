<?php

declare(strict_types=1);

namespace App\Domain\Candy\Service;

use App\Domain\Candy\Model\CpRange;
use App\Domain\Candy\Model\CpSwitch;
use App\Domain\Candy\Model\LevelBand;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Service\CpCalculator;

final readonly class LevelCp
{
    public function __construct(
        private CpCalculator $calculator,
    ) {}

    public function range(BaseStats $stats, LevelBand $band): CpRange
    {
        return new CpRange($this->lowest($stats, $band->from), $this->highest($stats, $band->to));
    }

    public function switchAt(BaseStats $stats, PokemonLevel $level): CpSwitch
    {
        $tradeAtMost = $this->lowest($stats, $level) - 1;

        return new CpSwitch(
            $tradeAtMost < Cp::FLOOR ? null : $tradeAtMost,
            $this->highest($stats, new PokemonLevel($level->value - 0.5)) + 1,
        );
    }

    private function lowest(BaseStats $stats, PokemonLevel $level): int
    {
        return $this->calculator->cpAt(
            $stats,
            new IvSpread(IvSpread::MIN, IvSpread::MIN, IvSpread::MIN),
            $level,
        )->value;
    }

    private function highest(BaseStats $stats, PokemonLevel $level): int
    {
        return $this->calculator->cpAt(
            $stats,
            new IvSpread(IvSpread::MAX, IvSpread::MAX, IvSpread::MAX),
            $level,
        )->value;
    }
}
