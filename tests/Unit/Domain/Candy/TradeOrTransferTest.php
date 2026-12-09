<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Candy;

use App\Domain\Candy\Model\Better;
use App\Domain\Candy\Model\TradeDistance;
use App\Domain\Candy\Service\TradeCandyXl;
use App\Domain\Candy\Service\TradeOrTransfer;
use App\Domain\Candy\Service\TransferCandyXl;
use App\Domain\Pvp\Model\PokemonLevel;
use PHPUnit\Framework\TestCase;

final class TradeOrTransferTest extends TestCase
{
    public function testATransferPaysBetterFromTheFirstBandThatBeatsTheBestTradeChance(): void
    {
        $switch = new TradeOrTransfer(new TransferCandyXl());

        self::assertSame(
            [15.0, 23.0, null],
            array_map(
                static fn(TradeDistance $distance): ?float => $switch->transferFrom($distance)?->value,
                new TradeCandyXl()->distances(),
            ),
        );
    }

    public function testALevelAboveTheWildOnesTransfersAtTheTopChance(): void
    {
        $transfers = new TransferCandyXl();

        self::assertEqualsWithDelta(75.0, $transfers->bandAt(new PokemonLevel(50.0))->odds->percent(), 1e-9);
        self::assertEqualsWithDelta(2.5, $transfers->bandAt(new PokemonLevel(14.5))->odds->percent(), 1e-9);
        self::assertEqualsWithDelta(12.5, $transfers->bandAt(new PokemonLevel(15.0))->odds->percent(), 1e-9);
    }

    public function testTheBetterChanceWinsAtTheLevelInHand(): void
    {
        $switch = new TradeOrTransfer(new TransferCandyXl());
        $level19 = new TransferCandyXl()->bands()[1] ?? self::fail('No level 15 band.');

        self::assertSame(
            [Better::Transfer, Better::Trade, Better::Trade],
            array_map(static fn(TradeDistance $distance): ?Better => $switch->better(
                $distance,
                $level19,
            ), new TradeCandyXl()->distances()),
        );
    }
}
