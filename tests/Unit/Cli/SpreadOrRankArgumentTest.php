<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cli;

use App\Domain\Pokemon\Model\IvSpread;
use App\UI\Cli\Input\SpreadOrRankArgument;
use PHPUnit\Framework\TestCase;

final class SpreadOrRankArgumentTest extends TestCase
{
    public function testTheCpFollowsTheIvsAfterAnAt(): void
    {
        [$ivs, $cp] = SpreadOrRankArgument::withCp('1/15/14@815');

        self::assertEquals(new IvSpread(1, 15, 14), $ivs);
        self::assertSame(815, $cp?->value);
    }

    public function testTheCpFollowsARankToo(): void
    {
        [$rank, $cp] = SpreadOrRankArgument::withCp('6@815');

        self::assertSame(6, $rank);
        self::assertSame(815, $cp?->value);
    }

    public function testTheCpMayBeTypedAfterCp(): void
    {
        self::assertSame(815, SpreadOrRankArgument::withCp('1/15/14@cp815')[1]?->value);
        self::assertSame(815, SpreadOrRankArgument::withCp('6@CP815')[1]?->value);
    }

    public function testCpWithoutANumberIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SpreadOrRankArgument::withCp('6@cp');
    }

    public function testWithoutAnAtThereIsNoCp(): void
    {
        self::assertNull(SpreadOrRankArgument::withCp('6')[1]);
    }
}
