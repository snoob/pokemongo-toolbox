<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\Domain\Pokemon\Model\DexNumber;
use App\Domain\Pvp\Model\MegaLevel;
use App\Domain\Pvp\Model\MegaLevelEffects;
use App\Domain\Pvp\Port\MegaLevelTable;

/**
 * The real shape of the game's table, cooldowns, candy and move power by Mega Level.
 */
final readonly class FixedMegaLevelTable implements MegaLevelTable
{
    public function __construct(
        private ?int $maxLevel = 4,
    ) {}

    #[\Override]
    public function effectsAt(MegaLevel $level): MegaLevelEffects
    {
        return new MegaLevelEffects(
            cooldownDays: [1 => 7, 2 => 5, 3 => 3, 4 => 1][$level->value] ?? 0,
            extraCandy: [1 => 1, 2 => 1, 3 => 2, 4 => 3][$level->value] ?? 0,
            movePowerMultiplier: [1 => 1.0, 2 => 1.1, 3 => 1.2, 4 => 1.3][$level->value] ?? 1.0,
            extraCandyXlChance: [2 => 0.1, 3 => 0.25, 4 => 0.3][$level->value] ?? 0.0,
        );
    }

    #[\Override]
    public function maxLevelFor(DexNumber $dex): ?MegaLevel
    {
        return null === $this->maxLevel ? null : new MegaLevel($this->maxLevel);
    }
}
