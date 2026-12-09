<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Candy;

use App\Domain\Candy\Service\LevelCp;
use App\Domain\Candy\Service\TransferCandyXl;
use App\Domain\Pokemon\Model\BaseStats;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Service\CpCalculator;
use App\Tests\Fake\RealCpMultiplierTable;
use PHPUnit\Framework\TestCase;

final class LevelCpTest extends TestCase
{
    private LevelCp $cp;

    #[\Override]
    protected function setUp(): void
    {
        $this->cp = new LevelCp(new CpCalculator(new RealCpMultiplierTable()));
    }

    public function testABandRunsFromItsWorstSpreadAtItsFirstLevelToItsBestAtItsLast(): void
    {
        $range = $this->cp->range(
            new BaseStats(261, 149, 155),
            new TransferCandyXl()->bands()[1] ?? self::fail('No second band.'),
        );

        self::assertSame([1061, 1603], [$range->min, $range->max]);
    }

    public function testTheSwitchLeavesTheCpsBothSidesOfTheLevelCanShow(): void
    {
        $switch = $this->cp->switchAt(new BaseStats(261, 149, 155), new PokemonLevel(15.0));

        self::assertSame([1060, 1193], [$switch->tradeAtMost, $switch->transferAtLeast]);
    }

    public function testNoCpIsSurelyUnderTheLevelWhenTheFloorCoversIt(): void
    {
        $switch = $this->cp->switchAt(new BaseStats(40, 40, 40), new PokemonLevel(2.0));

        self::assertNull($switch->tradeAtMost);
    }
}
