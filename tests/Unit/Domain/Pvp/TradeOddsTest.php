<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Pvp;

use App\Domain\Pokemon\Model\IvSpread;
use App\Domain\Pvp\Model\Cp;
use App\Domain\Pvp\Model\PokemonLevel;
use App\Domain\Pvp\Model\RankedSpread;
use App\Domain\Pvp\Model\TradeOdds;
use PHPUnit\Framework\TestCase;

final class TradeOddsTest extends TestCase
{
    public function testUnbeatenIsNoLongShot(): void
    {
        self::assertFalse($this->odds(0)->isLongShot(), 'done, not a long shot');
    }

    public function testUnderOneInTenIsALongShot(): void
    {
        self::assertTrue($this->odds(1)->isLongShot());
        self::assertTrue($this->odds(132)->isLongShot(), '132 / 1331 is 9.9 %');
    }

    public function testFromOneInTenATradeIsWorthIt(): void
    {
        self::assertFalse($this->odds(134)->isLongShot(), '134 / 1331 is 10.07 %');
    }

    public function testTheChanceReadsAsOneTradeInHowMany(): void
    {
        self::assertSame(3, $this->odds(441)->oneIn(), '441 / 1331 is one in 3');
        self::assertSame(121, $this->odds(11)->oneIn());
        self::assertNull($this->odds(0)->oneIn(), 'no trade beats it');
    }

    private function odds(int $beatenBy): TradeOdds
    {
        return new TradeOdds(
            $beatenBy,
            1331,
            new RankedSpread(
                iv: new IvSpread(5, 15, 15),
                position: 1,
                total: IvSpread::COMBINATIONS,
                statProduct: 1_456_564.0,
                cp: new Cp(1498),
                level: new PokemonLevel(19.5),
            ),
        );
    }
}
