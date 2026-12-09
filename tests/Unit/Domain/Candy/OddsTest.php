<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Candy;

use App\Domain\Candy\Model\Odds;
use PHPUnit\Framework\TestCase;

final class OddsTest extends TestCase
{
    public function testOddsCompareAsFractions(): void
    {
        self::assertTrue(new Odds(3, 8)->beats(new Odds(1, 4)));
        self::assertFalse(new Odds(1, 4)->beats(new Odds(2, 8)));
        self::assertFalse(new Odds(1, 40)->beats(new Odds(1, 10)));
    }

    public function testOddsReadAsAPercent(): void
    {
        self::assertTrue(Odds::certain()->isCertain());
        self::assertEqualsWithDelta(37.5, new Odds(3, 8)->percent(), 1e-9);
    }

    public function testOddsStayBetweenZeroAndOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Odds(2, 1);
    }
}
