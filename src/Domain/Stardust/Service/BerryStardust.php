<?php

declare(strict_types=1);

namespace App\Domain\Stardust\Service;

use App\Domain\Stardust\Model\FedDefender;
use App\Domain\Stardust\Model\GymFeeding;
use App\Domain\Stardust\Model\Stardust;

/**
 * Stardust earned by feeding berries to the defenders of a gym.
 *
 * Each berry adds 30 to a counter that runs across defenders as long as the streak holds:
 * 30, 60, … 300 after the first defender, 600 after the second. The counter is not paid
 * berry by berry: the gym pays the last number shown, once, so a full gym pays 1 800 and
 * 2 700 under a Star Piece. A defender takes 10 berries at most.
 *
 * Provenance: the player's observations in the game, no upstream file — see specs/stardust.md.
 */
final readonly class BerryStardust
{
    public const int MAX_DEFENDERS = 6;
    public const int BERRIES_PER_DEFENDER = 10;

    private const int PER_BERRY = 30;

    /**
     * Every defender of a full gym, so a smaller one reads off its first rows.
     */
    public function feedFullGym(): GymFeeding
    {
        $fed = [];

        for ($position = 1; $position <= self::MAX_DEFENDERS; ++$position) {
            $berries = $position * self::BERRIES_PER_DEFENDER;
            $fed[] = new FedDefender(
                $position,
                self::BERRIES_PER_DEFENDER,
                Stardust::reward(self::PER_BERRY * $berries),
            );
        }

        return new GymFeeding($fed);
    }
}
