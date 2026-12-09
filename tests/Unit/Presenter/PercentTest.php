<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presenter;

use App\UI\Cli\Presenter\Percent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PercentTest extends TestCase
{
    #[DataProvider('chances')]
    public function testAChanceReadsAsAPercent(float $percent, string $expected): void
    {
        self::assertSame($expected, Percent::format($percent));
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function chances(): iterable
    {
        yield 'whole' => [25.0, '25 %'];
        yield 'one decimal' => [2.5, '2.5 %'];
        yield 'below one' => [1.0, '1 %'];
        yield 'certainty' => [100.0, '100 %'];
    }
}
