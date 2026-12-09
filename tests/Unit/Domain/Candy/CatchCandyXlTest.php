<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Candy;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Model\MegaBonus;
use App\Domain\Candy\Service\CatchCandyXl;
use App\Domain\Candy\Service\MegaCandyXl;
use App\Tests\Fake\FixedMegaLevelTable;
use PHPUnit\Framework\TestCase;

final class CatchCandyXlTest extends TestCase
{
    public function testEachRollGrowsWithTheLevel(): void
    {
        self::assertSame(
            ['1-14.5 1/100', '15-19.5 1/20', '20-22.5 1/10', '23-25.5 3/20', '26-30.5 1/5', '31-35 3/10'],
            array_map(static fn(LevelBand $band): string => \sprintf(
                '%s-%s %d/%d',
                $band->from,
                $band->to,
                $band->odds->numerator,
                $band->odds->denominator,
            ), new CatchCandyXl()->bands()),
        );
    }

    public function testAMegaRaisesEachRollUpToACertainty(): void
    {
        $catches = new CatchCandyXl();
        $top = $catches->bands()[5] ?? self::fail('No level 31 band.');

        self::assertEqualsWithDelta(30.0, $catches->rollPercent($top), 1e-9);
        self::assertEqualsWithDelta(55.0, $catches->rollPercent($top, 25), 1e-9, 'a Mega Level 3 adds 25 points');
        self::assertEqualsWithDelta(100.0, $catches->rollPercent($top, 90), 1e-9);
    }

    public function testTheMegaBonusComesFromTheMegaLevels(): void
    {
        self::assertSame(
            [0, 10, 25, 30],
            array_map(
                static fn(MegaBonus $bonus): int => $bonus->percent,
                new MegaCandyXl(new FixedMegaLevelTable())->bonuses(),
            ),
        );
    }
}
