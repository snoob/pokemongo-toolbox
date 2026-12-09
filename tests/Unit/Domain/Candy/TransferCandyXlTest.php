<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Candy;

use App\Domain\Candy\Model\LevelBand;
use App\Domain\Candy\Service\TransferCandyXl;
use PHPUnit\Framework\TestCase;

final class TransferCandyXlTest extends TestCase
{
    public function testTheChanceGrowsWithTheLevel(): void
    {
        self::assertSame(
            ['1-14.5 1/40', '15-19.5 1/8', '20-22.5 1/4', '23-25.5 3/8', '26-30.5 1/2', '31-51 3/4'],
            array_map(static fn(LevelBand $band): string => \sprintf(
                '%s-%s %d/%d',
                $band->from,
                $band->to,
                $band->odds->numerator,
                $band->odds->denominator,
            ), new TransferCandyXl()->bands()),
        );
    }
}
