<?php

declare(strict_types=1);

namespace App\Domain\Pvp\Model;

/**
 * What a Mega Level grants.
 *
 * One thing matters to PvP: `movePowerMultiplier`, which lifts the base power of the
 * mega-exclusive Charged Attack. The CP boost of the last level does not: the game scales
 * a mega down to the cap of a Mega Edition, and leaves the boost out of Master League.
 * The rest is about how often you can evolve and what you get for catching.
 */
final readonly class MegaLevelEffects
{
    public function __construct(
        public int $cooldownDays,
        public int $extraCandy,
        public float $movePowerMultiplier = 1.0,
        public float $extraCandyXlChance = 0.0,
    ) {}

    /**
     * Whether the level actually lifts the exclusive move's power — Base Level does not.
     */
    public function boostsTheExclusiveMove(): bool
    {
        return $this->movePowerMultiplier > 1.0;
    }
}
