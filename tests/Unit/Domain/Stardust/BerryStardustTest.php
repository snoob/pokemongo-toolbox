<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Stardust;

use App\Domain\Stardust\Model\FedDefender;
use App\Domain\Stardust\Service\BerryStardust;
use PHPUnit\Framework\TestCase;

final class BerryStardustTest extends TestCase
{
    public function testTheCounterClimbsByThreeHundredPerDefender(): void
    {
        $gym = new BerryStardust()->feedFullGym();

        self::assertSame(
            [300, 600, 900, 1200, 1500, 1800],
            array_map(static fn(FedDefender $defender): int => $defender->payout->amount, $gym->defenders),
        );
    }

    public function testAFullGymPaysTheLastNumberShownOnce(): void
    {
        $gym = new BerryStardust()->feedFullGym();

        self::assertSame(60, $gym->berries());
        self::assertSame(1800, $gym->stardust()->amount, '30 × 60, not 30 + 60 + … + 1 800');
        self::assertSame(2700, $gym->stardust()->withStarPiece);
    }

    public function testASmallerGymReadsOffTheFirstDefenders(): void
    {
        $gym = new BerryStardust()->feedFullGym();

        self::assertSame(900, $gym->stardustUpTo(3)->amount);
        self::assertSame(1350, $gym->stardustUpTo(3)->withStarPiece);
        self::assertSame(30, $gym->berriesUpTo(3));
    }
}
